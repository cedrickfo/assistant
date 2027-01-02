<?php

namespace App\Http\Controllers;

use App\Ai\Agents\CareerAssistant;
use App\Http\Requests\StoreConversationRequest;
use App\Http\Requests\StoreMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\ConversationLock;
use Generator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\StreamEnd;
use Laravel\Ai\Streaming\Events\TextDelta;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ChatController extends Controller
{
    public function show(Request $request, ?Conversation $conversation = null): Response
    {
        if ($conversation) {
            Gate::authorize('view', $conversation);
        }

        $messages = $conversation ? $this->messages($conversation) : [];
        $answers = collect($messages)->where('role', 'assistant')->where('status', 'completed');

        return Inertia::render('Chat', [
            'models' => config('ai.chat_models'),
            'defaultModel' => config('ai.chat_model'),
            'conversations' => Conversation::where('user_id', $request->user()->id)
                ->latest('updated_at')->orderByDesc('id')->get(['id', 'title'])->toArray(),
            'current' => $conversation?->only('id', 'title'),
            'messages' => $messages,
            'totalCostMicroUsd' => $answers->sum('cost_micro_usd'),
            'hasMissingCosts' => $answers->whereNull('cost_micro_usd')->isNotEmpty(),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function messages(Conversation $conversation): array
    {
        $query = $conversation->messages()->orderBy('id')->select([
            'id', 'role', 'content', 'status', 'model', 'reasoning',
            'input_tokens', 'output_tokens', 'cost_micro_usd',
        ]);
        $messages = $query->get();
        if ($messages->last()?->status === 'streaming' && ($lock = ConversationLock::acquire($conversation))) {
            // Recheck after acquiring the lock: the original stream may have just finished.
            $messages = $query->get();
            $last = $messages->last();
            if ($last?->status === 'streaming') {
                $last->status = 'failed';
            }
            $lock->release();
        }

        return $messages->toArray();
    }

    public function store(StoreConversationRequest $request): RedirectResponse
    {
        $conversation = Conversation::createFor($request->user());

        return to_route('conversations.show', $conversation);
    }

    public function ask(StoreMessageRequest $request, ?Conversation $conversation = null): RedirectResponse
    {
        $content = $request->validated('content');
        $lock = $conversation ? ConversationLock::acquire($conversation) : null;
        if ($conversation && ! $lock) {
            throw ValidationException::withMessages(['content' => 'Une réponse est déjà en cours.']);
        }

        $conversation = DB::transaction(function () use ($request, $conversation, $content): Conversation {
            $thread = $conversation
                ? Conversation::lockForUpdate()->findOrFail($conversation->id)
                : Conversation::createFor($request->user());
            Gate::authorize('create', [Message::class, $thread]);

            $last = $thread->messages()->latest('id')->first();
            if ($last?->status === 'pending') {
                throw ValidationException::withMessages(['content' => 'Une réponse est déjà en cours.']);
            }
            if ($last?->status === 'streaming') {
                $last->status = 'failed';
                $last->save();
            }

            if (! $last) {
                $thread->update(['title' => Str::limit(Str::squish($content), 60)]);
            } else {
                $thread->touch();
            }

            $question = new Message(['content' => $content]);
            $question->model = $request->validated('model', config('ai.chat_model'));
            $question->role = 'user';
            $question->status = 'pending';
            $thread->messages()->save($question);

            return $thread;
        });

        return to_route('conversations.show', $conversation);
    }

    public function stream(Request $request, Conversation $conversation, Message $message): StreamedResponse|JsonResponse
    {
        Gate::authorize('stream', [$message, $conversation]);

        $lock = ConversationLock::acquire($conversation);
        abort_if($lock === null, 409);

        $claimed = $conversation->messages()->whereKey($message->id)
            ->where('role', 'user')->whereIn('status', ['pending', 'rate_limited', 'failed', 'streaming'])
            ->where('id', $conversation->messages()->max('id'))
            ->update(['status' => 'streaming']);
        abort_unless($claimed === 1, 409);

        $model = $message->model ?? config('ai.chat_model');
        if (! isset(config('ai.chat_models')[$model])) {
            $conversation->messages()->whereKey($message->id)->update(['status' => 'failed']);

            return response()->json(['message' => 'Ce modèle n’est plus disponible. Choisissez un autre modèle.'], 422);
        }

        $key = 'chat:generations:'.$conversation->user_id;
        if (RateLimiter::hit($key, 60) > 5) {
            $conversation->messages()->whereKey($message->id)->update(['status' => 'rate_limited']);

            return response()->json([
                'message' => 'Limite de 5 réponses par minute atteinte. Réessayez dans une minute.',
            ], 429, ['Retry-After' => RateLimiter::availableIn($key)]);
        }

        $preferences = $request->user()->custom_instructions;

        return response()->stream(function () use ($conversation, $message, $lock, $preferences, $model): Generator {
            try {
                $previousMessages = $conversation->messages()->where('id', '<', $message->id)
                    ->where('status', 'completed')
                    ->orderBy('id')->get(['role', 'content']);
                $history = [];
                foreach ($previousMessages as $previous) {
                    $history[] = match ($previous->role) {
                        'user' => new UserMessage($previous->content),
                        'assistant' => new AssistantMessage($previous->content),
                        default => throw new RuntimeException('Rôle de message inconnu.'),
                    };
                }

                $stream = (new CareerAssistant($history, $preferences))->stream(
                    $message->content, provider: 'openrouter', model: $model
                )->then(function (StreamedAgentResponse $response) use ($conversation, $message, $model): void {
                    $end = $response->events->last();
                    if (! $end instanceof StreamEnd || $end->reason !== 'stop' || blank($response->text)) {
                        throw new RuntimeException('Réponse incomplète.');
                    }

                    DB::transaction(function () use ($conversation, $message, $response, $model): void {
                        if ($conversation->messages()->whereKey($message->id)->where('status', 'streaming')
                            ->update(['status' => 'completed'])) {
                            $answer = new Message(['content' => $response->text]);
                            $answer->model = $model;
                            $answer->recordUsage($response->usage->inputTokens, $response->usage->outputTokens);
                            $answer->reasoning = filled($response->reasoning) ? $response->reasoning : null;
                            $answer->role = 'assistant';
                            $answer->status = 'completed';
                            $conversation->messages()->save($answer);
                        }
                    });
                });

                foreach ($stream as $event) {
                    if ($event instanceof TextDelta || $event instanceof ReasoningDelta) {
                        yield json_encode([
                            'type' => $event instanceof TextDelta ? 'text' : 'reasoning',
                            'delta' => $event->delta,
                        ], JSON_THROW_ON_ERROR)."\n";
                    }
                }
            } catch (Throwable $error) {
                report($error);
            } finally {
                $conversation->messages()->whereKey($message->id)->where('status', 'streaming')
                    ->update(['status' => 'failed']);
                $lock->release();
            }
        }, 200, ['Content-Type' => 'application/x-ndjson; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}

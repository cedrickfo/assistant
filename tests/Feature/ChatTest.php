<?php

namespace Tests\Feature;

use App\Ai\Agents\CareerAssistant;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Events\StartingStep;
use Laravel\Ai\Events\StepCompleted;
use Laravel\Ai\Messages\Message as AiMessage;
use Laravel\Ai\Responses\AgentResponse;
use RuntimeException;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private function assertTextStream(TestResponse $response, string $expected): void
    {
        $text = '';
        foreach (explode("\n", trim($response->assertOk()->streamedContent())) as $line) {
            $event = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('text', $event['type']);
            $text .= $event['delta'];
        }
        $this->assertSame($expected, $text);
    }

    public function test_chat_model_rechecks_the_saved_choice_before_retry(): void
    {
        CareerAssistant::fake([fn () => throw new RuntimeException('Interruption')])->preventStrayPrompts();
        $this->actingAs(User::factory()->create());
        $this->post('/messages', ['content' => 'Salut', 'model' => 'qwen/qwen3.7-flash'])->assertRedirect();
        $this->post('/chat/1/reponse/1')->assertStreamedContent('');
        config(['ai.chat_models' => ['openai/gpt-6-luna' => 'GPT-6 Luna']]);
        $this->postJson('/chat/1/reponse/1', ['model' => 'openai/gpt-6-luna'])->assertUnprocessable();
        $this->assertDatabaseHas('messages', ['status' => 'failed', 'model' => 'qwen/qwen3.7-flash']);
        CareerAssistant::assertPromptedTimes(1);
    }

    public function test_chat_model_uses_the_selected_model(): void
    {
        CareerAssistant::fake(['Bonjour'])->preventStrayPrompts();
        $models = [];
        Event::listen(StartingStep::class, function (StartingStep $step) use (&$models): void {
            $models[] = $step->model;
        });
        $model = 'qwen/qwen3.7-flash';
        $this->actingAs(User::factory()->create());
        $this->post('/messages', ['content' => 'Bonjour', 'model' => $model])->assertRedirect();
        $this->post('/chat/1/reponse/1')->assertOk()->streamedContent();

        $this->assertSame([$model], $models);
        $this->assertDatabaseHas('messages', ['role' => 'assistant', 'model' => $model]);
    }

    public function test_chat_model_rejects_unknown_models(): void
    {
        CareerAssistant::fake()->preventStrayPrompts();
        $this->actingAs(User::factory()->create());
        $this->post('/messages', ['content' => 'Bonjour', 'model' => 'unknown'])->assertInvalid('model');
        $this->assertDatabaseCount('messages', 0);
        CareerAssistant::assertPromptedTimes(0);
    }

    public function test_chat_model_stores_reasoning_separately(): void
    {
        CareerAssistant::fake([AgentResponse::fakeWithReasoning('Deux fragments', 'Bonjour')])->preventStrayPrompts();
        $this->actingAs(User::factory()->create());
        $this->post('/messages', ['content' => 'Salut', 'model' => 'openai/gpt-6-luna'])->assertRedirect();
        $stream = $this->post('/chat/1/reponse/1')->assertOk()->streamedContent();
        $answer = Message::where('role', 'assistant')->sole();
        $this->assertSame('Deux fragments', $answer->reasoning);
        $this->assertSame('Bonjour', $answer->content);
        $events = collect(explode("\n", trim($stream)))->map(fn (string $line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame('Deux fragments', $events->where('type', 'reasoning')->implode('delta', ''));
        $this->assertSame('Bonjour', $events->where('type', 'text')->implode('delta', ''));
        $this->get('/chat/1')->assertInertia(fn ($page) => $page
            ->where('messages.1.reasoning', 'Deux fragments')
            ->where('messages.1.content', 'Bonjour'));
    }

    public function test_o3_la_seconde_question_transmet_le_premier_echange_dans_ordre(): void
    {
        $first = 'Je vise un stage chez Digital Solutions.';
        $answer = 'Quel poste visez-vous ?';
        $second = 'Développeur web. Quelle entreprise ai-je citée ?';
        CareerAssistant::fake([$answer, 'Autre réponse', 'Digital Solutions'])->preventStrayPrompts();
        $calls = [];
        Event::listen(StartingStep::class, function (StartingStep $step) use (&$calls): void {
            $calls[] = array_map(fn (AiMessage $message) => [$message->role->value, $message->content], $step->messages);
        });

        $user = User::factory()->create();
        $this->actingAs($user);
        $thread = Conversation::createFor($user);
        $this->sendQuestion($thread, $first, $answer);
        $this->sendQuestion(Conversation::createFor($user), 'Autre fil', 'Autre réponse');
        $this->sendQuestion($thread, $second, 'Digital Solutions');

        $this->assertSame([['user', $first]], $calls[0]);
        $this->assertSame([['user', $first], ['assistant', $answer], ['user', $second]], $calls[2]);
    }

    public function test_o3_exclut_les_questions_abandonnees_apres_echec_et_429(): void
    {
        $this->freezeTime();
        CareerAssistant::fake([
            'Quel poste ?',
            'Réponse interrompue',
            'Oui', 'Oui', 'Oui',
            'Voici une piste.',
        ])->preventStrayPrompts();
        Event::listen(StepCompleted::class, function (StepCompleted $event): void {
            if ($event->response->text === 'Réponse interrompue') {
                throw new RuntimeException('Interruption avant la fin du flux');
            }
        });
        $user = User::factory()->create();
        $this->actingAs($user);
        $thread = Conversation::createFor($user);
        $this->sendQuestion($thread, 'Je cherche un stage.', 'Quel poste ?');
        $this->sendQuestion($thread, 'Question interrompue', 'Réponse interrompue');
        $this->assertSame('failed', $thread->messages()->latest('id')->firstOrFail()->status);

        for ($i = 0; $i < 3; $i++) {
            $this->sendQuestion(Conversation::createFor($user), 'Autre fil', 'Oui');
        }
        $this->postJson($this->askForReply($thread->id))->assertStatus(429);
        $this->assertSame('rate_limited', $thread->messages()->latest('id')->firstOrFail()->status);
        $this->travel(61)->seconds();

        $received = [];
        Event::listen(StartingStep::class, function (StartingStep $step) use (&$received): void {
            $received = array_map(fn (AiMessage $message) => [$message->role->value, $message->content], $step->messages);
        });
        $this->sendQuestion($thread, 'Développeur web.', 'Voici une piste.');
        $this->assertSame([
            ['user', 'Je cherche un stage.'],
            ['assistant', 'Quel poste ?'],
            ['user', 'Développeur web.'],
        ], $received);
    }

    public function test_o3_la_consigne_inclut_uniquement_les_instructions_du_compte_actif(): void
    {
        CareerAssistant::fake(['Oui', 'Oui', 'Oui'])->preventStrayPrompts();
        $instructions = [];
        Event::listen(StartingStep::class, function (StartingStep $step) use (&$instructions): void {
            $instructions[] = (string) $step->agent->instructions();
        });
        $alice = User::factory()->create(['custom_instructions' => 'Répondez en deux puces.']);
        $bob = User::factory()->create(['custom_instructions' => 'Terminez par une question.']);

        foreach ([$alice, $alice, $bob] as $user) {
            $this->actingAs($user);
            $this->sendQuestion(Conversation::createFor($user), 'Bonjour', 'Oui');
        }

        foreach ([$alice, $alice, $bob] as $index => $user) {
            $other = $user === $alice ? $bob : $alice;
            $this->assertStringContainsString('conseiller de carrière', $instructions[$index]);
            $this->assertStringContainsString($user->custom_instructions, $instructions[$index]);
            $this->assertStringNotContainsString($other->custom_instructions, $instructions[$index]);
        }
    }

    public function test_instructions_are_private_and_can_be_cleared(): void
    {
        $this->get('/mes-instructions')->assertRedirect(route('login'));
        $this->put('/mes-instructions')->assertRedirect(route('login'));
        $owner = User::factory()->create();
        $other = User::factory()->create(['custom_instructions' => 'Faites court.']);
        $text = str_repeat('é', 500);

        $this->actingAs($owner);
        $this->assertFalse($owner->can('manageInstructions', $other));
        $this->put('/mes-instructions', ['instructions' => $text, 'user_id' => $other->id])
            ->assertRedirect('/mes-instructions');
        $this->assertSame($text, $owner->refresh()->custom_instructions);
        $this->get('/mes-instructions')->assertInertia(fn ($page) => $page
            ->component('Instructions')->where('instructions', $text)->missing('auth.user.custom_instructions'));

        $this->put('/mes-instructions', ['instructions' => $text.'é'])
            ->assertInvalid(['instructions' => 'Les instructions ne peuvent pas dépasser 500 caractères.']);
        $this->assertSame($text, $owner->refresh()->custom_instructions);
        $this->put('/mes-instructions', ['instructions' => ''])->assertRedirect('/mes-instructions');
        $this->assertNull($owner->refresh()->custom_instructions);
        $this->actingAs($other->refresh())->get('/mes-instructions?user_id='.$owner->id)
            ->assertInertia(fn ($page) => $page->where('instructions', 'Faites court.'));
    }

    private function sendQuestion(Conversation $thread, string $question, string $answer): void
    {
        $this->post(route('messages.store', $thread), ['content' => $question])->assertRedirect();
        $message = $thread->messages()->where('status', 'pending')->sole();
        $this->assertTextStream($this->post(route('messages.stream', [$thread, $message])), $answer);
    }

    public function test_mass_assignment_cannot_replace_the_owner_role_or_status(): void
    {
        $conversation = new Conversation;
        $conversation->user_id = 1;
        $conversation->fill(['title' => 'Stage', 'user_id' => 2]);
        $this->assertSame('Stage', $conversation->title);
        $this->assertSame(1, $conversation->user_id);

        $message = new Message;
        $message->role = 'user';
        $message->status = 'pending';
        $message->fill(['content' => 'Bonjour', 'role' => 'assistant', 'status' => 'completed']);
        $this->assertSame('Bonjour', $message->content);
        $this->assertSame('user', $message->role);
        $this->assertSame('pending', $message->status);
    }

    public function test_extra_fields_cannot_assign_a_conversation_to_another_account(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner)->post('/conversations', ['user_id' => $other->id])->assertRedirect();
        $this->post('/messages', ['user_id' => $other->id, 'content' => 'Mon stage'])->assertRedirect();

        $this->assertDatabaseCount('conversations', 2);
        $this->assertSame(2, Conversation::where('user_id', $owner->id)->count());
    }

    public function test_extra_fields_cannot_impersonate_the_assistant_or_complete_a_question(): void
    {
        CareerAssistant::fake(['Réponse du modèle'])->preventStrayPrompts();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($other)->post('/conversations')->assertRedirect();
        $foreign = Conversation::sole();
        $this->actingAs($owner)->post('/conversations')->assertRedirect();
        $thread = Conversation::where('user_id', $owner->id)->sole();

        $this->post(route('messages.store', $thread), [
            'content' => 'Ma question',
            'user_id' => $other->id,
            'conversation_id' => $foreign->id,
            'role' => 'assistant',
            'status' => 'completed',
        ])->assertRedirect();
        $question = Message::sole();
        $this->assertSame($thread->id, $question->conversation_id);
        $this->assertSame('user', $question->role);
        $this->assertSame('pending', $question->status);
        $this->assertSame($owner->id, $thread->refresh()->user_id);
        $response = $this->postJson(route('messages.stream', [$thread, $question]), [
            'role' => 'user', 'status' => 'failed', 'content' => 'Fausse réponse',
        ]);
        $this->assertTextStream($response, 'Réponse du modèle');
        CareerAssistant::assertPrompted('Ma question');
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $thread->id, 'role' => 'assistant',
            'status' => 'completed', 'content' => 'Réponse du modèle',
        ]);
    }

    private function askForReply(?int $conversationId = null): string
    {
        $this->post(route('messages.store', ['conversation' => $conversationId]), [
            'content' => 'Comment préparer mon entretien ?',
        ])->assertRedirect();

        $question = Message::latest('id')->firstOrFail();

        return route('messages.stream', [$question->conversation_id, $question]);
    }

    private function useFiveGenerations(): void
    {
        $this->freezeTime();
        CareerAssistant::fake(array_fill(0, 6, 'Réponse'))->preventStrayPrompts();
        $this->actingAs(User::factory()->create());

        for ($i = 0; $i < 5; $i++) {
            $this->assertTextStream($this->post($this->askForReply()), 'Réponse');
        }

        CareerAssistant::assertPromptedTimes(5);
    }

    public function test_generation_limit_is_shared_across_conversations_but_not_accounts(): void
    {
        $this->useFiveGenerations();
        $url = $this->askForReply();
        $this->postJson($url)->assertStatus(429)->assertHeader('Retry-After', '60')
            ->assertJsonPath('message', 'Limite de 5 réponses par minute atteinte. Réessayez dans une minute.');
        CareerAssistant::assertPromptedTimes(5);

        $this->actingAs(User::factory()->create());
        $this->assertTextStream($this->post($this->askForReply()), 'Réponse');
        CareerAssistant::assertPromptedTimes(6);
    }

    public function test_generation_limit_allows_retry_without_extending_the_wait(): void
    {
        $this->useFiveGenerations();
        $url = $this->askForReply(1);
        $this->postJson($url)->assertStatus(429);
        $this->get('/chat/1')->assertInertia(fn ($page) => $page
            ->has('messages', 3)->where('messages.2.status', 'rate_limited'));

        $this->travel(59)->seconds();
        $this->postJson($url)->assertStatus(429)->assertHeader('Retry-After', '1');
        CareerAssistant::assertPromptedTimes(5);

        $this->travel(1)->second();
        $this->assertTextStream($this->post($url), 'Réponse');
        CareerAssistant::assertPromptedTimes(6);
        $this->get('/chat/1')->assertInertia(fn ($page) => $page
            ->has('messages', 4)->where('messages.2.status', 'completed'));
    }

    public function test_reloading_an_orphaned_generation_allows_one_reply_to_the_original_question(): void
    {
        CareerAssistant::fake(['Réponse complète'])->preventStrayPrompts();
        $this->actingAs(User::factory()->create());
        $url = $this->askForReply();
        $question = Message::sole();
        $question->status = 'streaming';
        $question->save();

        $this->get('/chat/1')->assertInertia(fn ($page) => $page
            ->has('messages', 1)->where('messages.0.status', 'failed')
            ->where('messages.0.content', $question->content));
        CareerAssistant::assertPromptedTimes(0);
        $this->assertTextStream($this->post($url), 'Réponse complète');
        $this->post($url)->assertConflict();
        CareerAssistant::assertPromptedTimes(1);
        CareerAssistant::assertPrompted($question->content);
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseHas('messages', ['id' => $question->id, 'status' => 'completed']);
    }

    public function test_a_live_stream_remains_exclusive_even_after_five_minutes(): void
    {
        CareerAssistant::fake(['Réponse tardive'])->preventStrayPrompts();
        $this->actingAs(User::factory()->create());
        $url = $this->askForReply();
        $response = $this->post($url)->assertStreamed();
        $this->travel(6)->minutes();

        $this->get('/chat/1')->assertInertia(fn ($page) => $page
            ->where('messages.0.status', 'streaming'));
        $this->post($url)->assertConflict();
        $this->post('/messages/1', ['content' => 'Autre question'])->assertInvalid('content');
        $this->assertTextStream($response, 'Réponse tardive');
        $this->assertDatabaseCount('messages', 2);
        CareerAssistant::assertPromptedTimes(1);
    }

    public function test_text_received_before_a_stream_failure_is_never_saved_as_an_answer(): void
    {
        CareerAssistant::fake(['Début de réponse', 'Réponse complète'])->preventStrayPrompts();
        $this->actingAs(User::factory()->create());
        $url = $this->askForReply();
        Event::listen(StepCompleted::class, function (StepCompleted $event): void {
            if ($event->response->text === 'Début de réponse') {
                throw new RuntimeException('Interruption avant la fin du flux');
            }
        });

        $this->assertTextStream($this->post($url), 'Début de réponse');
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseHas('messages', ['role' => 'user', 'status' => 'failed']);
        $this->assertTextStream($this->post($url), 'Réponse complète');
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseHas('messages', ['role' => 'assistant', 'content' => 'Réponse complète']);
        CareerAssistant::assertPromptedTimes(2);
    }

    public function test_reloading_a_conversation_returns_the_original_markdown_to_the_protected_renderer(): void
    {
        $fragments = json_decode(file_get_contents(__DIR__.'/../Unit/ChatAnswer.fragments.json'), true, flags: JSON_THROW_ON_ERROR);
        $markdown = implode('', $fragments);
        CareerAssistant::fake([$markdown])->preventStrayPrompts();
        $this->actingAs(User::factory()->create());
        $url = $this->askForReply();
        $conversation = Conversation::sole();

        $this->assertTextStream($this->post($url), $markdown);
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $markdown,
            'status' => 'completed',
        ]);
        $this->get(route('conversations.show', $conversation))
            ->assertOk()
            ->assertDontSee('<script>window.markdownExecuted', false)
            ->assertDontSee('<img src="/favicon.svg?chat-image=html"', false)
            ->assertInertia(fn ($page) => $page->component('Chat')
                ->has('messages', 2)
                ->where('messages.1.role', 'assistant')
                ->where('messages.1.content', $markdown));
        CareerAssistant::assertPromptedTimes(1);
    }

    public function test_private_chat_streams_only_the_latest_question_once(): void
    {
        CareerAssistant::fake(['Un **stage** à Bruxelles.', 'Deuxième réponse.'])->preventStrayPrompts();
        $this->actingAs(User::factory()->unverified()->create());
        $this->post('/conversations')->assertRedirect('/chat/1');
        $this->post('/messages/1', ['content' => '   '])->assertInvalid('content');
        $this->post('/messages/1', ['content' => 'Où postuler ?'])->assertRedirect('/chat/1');
        $this->assertDatabaseHas('messages', ['content' => 'Où postuler ?', 'status' => 'pending']);
        $this->post('/messages/1', ['content' => 'Encore'])->assertInvalid('content');
        CareerAssistant::assertPromptedTimes(0);
        $this->assertTextStream($this->post('/chat/1/reponse/1'), 'Un **stage** à Bruxelles.');
        $this->assertDatabaseHas('messages', ['role' => 'assistant', 'content' => 'Un **stage** à Bruxelles.']);
        $this->post('/chat/1/reponse/1')->assertConflict();
        $this->post('/messages/1', ['content' => 'Comment relancer ?'])->assertRedirect();
        $this->assertTextStream($this->post('/chat/1/reponse/3'), 'Deuxième réponse.');
        CareerAssistant::assertPrompted('Comment relancer ?');
        CareerAssistant::assertPromptedTimes(2);
        $this->get('/chat/1')->assertInertia(fn ($page) => $page->component('Chat')
            ->where('current.title', 'Où postuler ?')->has('messages', 4)
            ->where('messages.3.content', 'Deuxième réponse.'));
    }

    public function test_another_account_cannot_read_write_or_generate(): void
    {
        CareerAssistant::fake()->preventStrayPrompts();
        $this->actingAs(User::factory()->create())->post('/messages', ['content' => 'Privé'])->assertRedirect('/chat/1');
        $this->actingAs(User::factory()->create())->get('/chat')->assertInertia(fn ($page) => $page->has('conversations', 0));
        $this->get('/chat/1')->assertForbidden();
        $this->post('/messages/1', ['content' => 'Non'])->assertForbidden();
        $this->post('/chat/1/reponse/1')->assertForbidden();
        $this->post('/conversations')->assertRedirect('/chat/2');
        $this->post('/chat/2/reponse/1')->assertForbidden();
        $this->assertDatabaseCount('messages', 1);
        CareerAssistant::assertPromptedTimes(0);
    }

    public function test_failure_preserves_the_question_and_allows_another_attempt(): void
    {
        CareerAssistant::fake([fn () => throw new RuntimeException('Interruption')])->preventStrayPrompts();
        $this->actingAs(User::factory()->create())->post('/messages', ['content' => 'Mon stage']);
        $this->post('/chat/1/reponse/1')->assertStreamedContent('');
        $this->assertDatabaseHas('messages', ['content' => 'Mon stage', 'status' => 'failed']);
        $this->assertDatabaseCount('messages', 1);
        $this->post('/messages/1', ['content' => 'Nouvel essai'])->assertRedirect();
    }
}

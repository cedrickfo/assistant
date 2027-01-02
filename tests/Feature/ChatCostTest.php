<?php

namespace Tests\Feature;

use App\Ai\Agents\CareerAssistant;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Tests\TestCase;

class ChatCostTest extends TestCase
{
    use RefreshDatabase;

    private function answer(string $model, ?int $conversationId = null): Message
    {
        $this->post($conversationId ? "/messages/{$conversationId}" : '/messages', [
            'content' => 'Bonjour',
            'model' => $model,
        ])->assertRedirect();

        $question = Message::latest('id')->firstOrFail();

        $this->post(route('messages.stream', [$question->conversation_id, $question]))
            ->assertOk()->streamedContent();

        return Message::where('role', 'assistant')->latest('id')->firstOrFail();
    }

    private function fakeResponse(int $input, int $output): AgentResponse
    {
        return new AgentResponse('fake', 'Bonjour', new TextUsage($input, $output), new Meta);
    }

    public function test_each_model_stores_usage_and_cost_in_microdollars(): void
    {
        $this->actingAs(User::factory()->create());

        CareerAssistant::fake(fn () => $this->fakeResponse(1000, 500))
            ->preventStrayPrompts();

        foreach ([
            'openai/gpt-6-luna' => 350,
            'deepseek/deepseek-v4.1-flash-1017' => 190,
            'qwen/qwen3.7-flash' => 95,
        ] as $model => $expected) {
            $answer = $this->answer($model);

            $this->assertSame($expected, $answer->cost_micro_usd, $model);
            $this->assertSame(1000, $answer->input_tokens);
            $this->assertSame(500, $answer->output_tokens);

            $this->get("/chat/{$answer->conversation_id}")
                ->assertInertia(fn ($page) => $page
                    ->where('messages.1.input_tokens', 1000)
                    ->where('messages.1.output_tokens', 500)
                    ->where('messages.1.cost_micro_usd', $expected));
        }
    }

    public function test_total_sums_only_answers_in_the_current_conversation(): void
    {
        $this->actingAs(User::factory()->create());

        CareerAssistant::fake([
            $this->fakeResponse(10000, 10000),
            $this->fakeResponse(2500, 2000),
            $this->fakeResponse(1000, 500),
        ])->preventStrayPrompts();

        $model = 'openai/gpt-6-luna';
        $conversationId = $this->answer($model)->conversation_id;

        $this->answer($model, $conversationId);
        $this->answer($model);

        $this->get("/chat/{$conversationId}")
            ->assertInertia(fn ($page) => $page
                ->where('totalCostMicroUsd', 7250)
                ->where('messages.1.cost_micro_usd', 6000)
                ->where('messages.3.cost_micro_usd', 1250));
    }

    public function test_ambiguous_usage_is_not_billed_as_free(): void
    {
        $this->actingAs(User::factory()->create());
        CareerAssistant::fake([
            $this->fakeResponse(0, 0),
            $this->fakeResponse(0, 500),
            $this->fakeResponse(1000, 0),
        ])->preventStrayPrompts();

        foreach ([[null, null], [null, 500], [1000, null]] as [$input, $output]) {
            $answer = $this->answer('openai/gpt-6-luna');
            $this->assertNull($answer->cost_micro_usd);
            $this->assertSame($input, $answer->input_tokens);
            $this->assertSame($output, $answer->output_tokens);
            $this->get("/chat/{$answer->conversation_id}")->assertInertia(fn ($page) => $page
                ->where('messages.1.cost_micro_usd', null)
                ->where('hasMissingCosts', true)
                ->where('totalCostMicroUsd', 0));
        }
    }

    public function test_incomplete_or_invalid_rates_preserve_the_answer_and_usage(): void
    {
        $this->actingAs(User::factory()->create());
        CareerAssistant::fake(fn () => $this->fakeResponse(1000, 500))->preventStrayPrompts();
        $model = 'openai/gpt-6-luna';

        foreach ([
            ['input' => '0.10'],
            ['output' => '0.50'],
            ['input' => '-0.01', 'output' => '0.50'],
            ['input' => '0.10', 'output' => 'invalid'],
            ['input' => null, 'output' => '0.50'],
        ] as $index => $rates) {
            config(['ai.chat_prices' => [$model => $rates]]);
            $answer = $this->answer($model);
            $this->assertSame($index + 1, Message::where('role', 'assistant')->count());
            $this->assertSame('Bonjour', $answer->content);
            $this->assertSame(1000, $answer->input_tokens);
            $this->assertSame(500, $answer->output_tokens);
            $this->assertNull($answer->cost_micro_usd);
            $this->get("/chat/{$answer->conversation_id}")->assertInertia(fn ($page) => $page
                ->where('hasMissingCosts', true));
        }
    }

    public function test_missing_price_keeps_usage_and_marks_the_saved_total_as_partial(): void
    {
        $this->actingAs(User::factory()->create());
        CareerAssistant::fake(fn () => $this->fakeResponse(10, 1))->preventStrayPrompts();
        $model = 'openai/gpt-6-luna';
        $id = $this->answer($model)->conversation_id;

        config(['ai.chat_prices' => []]);
        $this->answer($model, $id);

        $this->get("/chat/{$id}")->assertInertia(fn ($page) => $page
            ->where('messages.1.cost_micro_usd', 2)
            ->where('messages.3.input_tokens', 10)
            ->where('messages.3.output_tokens', 1)
            ->where('messages.3.cost_micro_usd', null)
            ->where('hasMissingCosts', true)
            ->where('totalCostMicroUsd', 2));
    }
}

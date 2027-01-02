<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use UnexpectedValueException;

class Message extends Model
{
    protected $fillable = ['content'];

    public function recordUsage(int $inputTokens, int $outputTokens): void
    {
        if ($inputTokens < 0 || $outputTokens < 0) {
            throw new UnexpectedValueException('Negative token count.');
        }

        // Laravel AI 1.6.0 maps missing OpenRouter counts to zero. For a completed
        // text answer, an explicit zero and an omitted count are indistinguishable.
        $this->input_tokens = $inputTokens ?: null;
        $this->output_tokens = $outputTokens ?: null;
        $this->cost_micro_usd = null;
        $prices = config('ai.chat_prices')[$this->model] ?? null;

        if ($inputTokens === 0 || $outputTokens === 0 || ! is_array($prices)
            || ! self::validRate($prices['input'] ?? null)
            || ! self::validRate($prices['output'] ?? null)) {
            return;
        }

        // USD per million tokens is numerically equal to microdollars per token.
        $cost = BigDecimal::of($prices['input'])
            ->multipliedBy($inputTokens)
            ->plus(BigDecimal::of($prices['output'])->multipliedBy($outputTokens))
            ->toScale(0, RoundingMode::HalfUp);

        if ($cost->isLessThanOrEqualTo(PHP_INT_MAX)) {
            $this->cost_micro_usd = max(0, $cost->toInt());
        }
    }

    private static function validRate(mixed $rate): bool
    {
        return is_numeric($rate) && preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', (string) $rate) === 1;
    }
}

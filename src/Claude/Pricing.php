<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Claude;

/**
 * Dollars per million tokens, which is the same number as microdollars per token.
 *
 * @see https://platform.claude.com/docs/en/about-claude/pricing (checked in December 2026)
 */
final class Pricing
{
    private const INPUT_OUTPUT = [
        'claude-fable-5-2' => [8.00, 40.00],
        'claude-opus-5-6' => [4.00, 20.00],
        'claude-opus-5-5' => [4.00, 20.00],
        'claude-opus-5' => [5.00, 25.00],
        'claude-opus-4-8' => [5.00, 25.00],
        'claude-sonnet-5-6' => [2.00, 10.00],
        'claude-sonnet-5-5' => [2.00, 10.00],
        'claude-sonnet-5' => [2.00, 10.00],
        'claude-haiku-5-5' => [0.10, 0.50],
    ];

    private const CACHE_WRITE = 1.25;

    // Some models charge less than this for reading the cache, none charges more.
    private const CACHE_READ = 0.10;

    public static function cost(\stdClass $usage, string $model): int
    {
        // One request can run on two models when the first one declines.
        $attempts = $usage->iterations ?? null ?: [$usage];

        $cost = 0.0;
        foreach ($attempts as $attempt) {
            [$input, $output] = self::of($attempt->model ?? $model);
            $cost += $input * ($attempt->input_tokens ?? 0)
                + $input * self::CACHE_WRITE * ($attempt->cache_creation_input_tokens ?? 0)
                + $input * self::CACHE_READ * ($attempt->cache_read_input_tokens ?? 0)
                + $output * ($attempt->output_tokens ?? 0);
        }

        return (int) ceil($cost);
    }

    public static function estimate(string $model, int $promptBytes, int $maxOutputTokens): int
    {
        [$input, $output] = self::of($model);

        // English needs about four bytes per token, other languages a little less.
        return (int) ceil($input * self::CACHE_WRITE * $promptBytes / 3 + $output * $maxOutputTokens);
    }

    /** @return array{float, float} */
    private static function of(string $model): array
    {
        // The budget should stop too early rather than too late, so a model we
        // do not know counts as the most expensive one.
        return self::INPUT_OUTPUT[$model] ?? self::INPUT_OUTPUT['claude-fable-5-2'];
    }
}

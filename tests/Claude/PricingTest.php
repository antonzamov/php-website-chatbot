<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Claude;

use AntonZamov\Chatbot\Claude\Pricing;
use PHPUnit\Framework\TestCase;

final class PricingTest extends TestCase
{
    public function testAddsUpAllKindsOfTokens(): void
    {
        $usage = (object) [
            'input_tokens' => 1000,
            'cache_creation_input_tokens' => 1000,
            'cache_read_input_tokens' => 1000,
            'output_tokens' => 100,
        ];

        // 4000 + 5000 + 400 for the input, 2000 for the output
        self::assertSame(11_400, Pricing::cost($usage, 'claude-opus-5-6'));
    }

    public function testCountsEveryModelThatWasTried(): void
    {
        $usage = (object) [
            'input_tokens' => 100,
            'output_tokens' => 10,
            'iterations' => [
                (object) ['type' => 'message', 'model' => 'claude-opus-5-6', 'input_tokens' => 100, 'output_tokens' => 0],
                (object) ['type' => 'fallback_message', 'model' => 'claude-opus-4-8', 'input_tokens' => 100, 'output_tokens' => 10],
            ],
        ];

        self::assertSame(400 + 500 + 250, Pricing::cost($usage, 'claude-opus-5-6'));
    }

    public function testTakesAnUnknownModelForAnExpensiveOne(): void
    {
        $usage = (object) ['input_tokens' => 1000, 'output_tokens' => 0];

        self::assertSame(8000, Pricing::cost($usage, 'claude-next'));
    }

    public function testEstimatesMoreThanAnOrdinaryRequestCosts(): void
    {
        $prompt = str_repeat('How long does the repair of a bicycle take? ', 100);
        $tokens = (int) (strlen($prompt) / 4);

        self::assertGreaterThan(
            Pricing::cost((object) ['cache_creation_input_tokens' => $tokens, 'output_tokens' => 4000], 'claude-opus-5-6'),
            Pricing::estimate('claude-opus-5-6', strlen($prompt), 4000),
        );
    }
}

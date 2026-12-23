<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Guard;

use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Database;
use AntonZamov\Chatbot\Guard\Budget;
use AntonZamov\Chatbot\Guard\MeteredModel;
use AntonZamov\Chatbot\Problem;
use AntonZamov\Chatbot\Prompt;
use AntonZamov\Chatbot\RejectedByApi;
use AntonZamov\Chatbot\Tests\Support\ScriptedModel;
use PHPUnit\Framework\TestCase;

final class BudgetTest extends TestCase
{
    public function testStopsBeforeTheLimitIsCrossed(): void
    {
        $budget = new Budget(new Database(':memory:'), 1.00);
        $budget->reserve(600_000);
        $budget->reserve(400_000);

        $this->expectExceptionObject(new CannotAnswer(Problem::BudgetSpent, 'The daily budget is spent'));
        $budget->reserve(1);
    }

    public function testChargesWhatARequestReallyCost(): void
    {
        [$model, $budget] = $this->metered(ScriptedModel::says('Hello', cost: 300));
        $this->complete($model);

        self::assertSame(0.0003, $budget->spentToday());
    }

    public function testDoesNotChargeForARejectedRequest(): void
    {
        [$model, $budget] = $this->metered(new RejectedByApi(529, 'overloaded'));
        $this->complete($model);

        self::assertSame(0.0, $budget->spentToday());
    }

    public function testKeepsTheReservationWhenAnAnswerBreaksOff(): void
    {
        [$model, $budget] = $this->metered(new CannotAnswer(Problem::Unavailable));
        $this->complete($model);

        self::assertSame(0.001, $budget->spentToday());
    }

    public function testDoesNotAskTheModelWithoutMoney(): void
    {
        $scripted = new ScriptedModel(ScriptedModel::says('Hello'));
        $this->complete(new MeteredModel($scripted, new Budget(new Database(':memory:'), 0.0)));

        self::assertSame([], $scripted->prompts);
    }

    public function testHoldsWhenManyVisitorsAskAtOnce(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'budget');

        $start = microtime(true) + 1.5;
        $processes = [];
        for ($i = 0; $i < 6; $i++) {
            $processes[] = popen(sprintf(
                '%s %s %s %F',
                escapeshellarg(PHP_BINARY),
                escapeshellarg(__DIR__ . '/../Support/reserve.php'),
                escapeshellarg($file),
                $start,
            ), 'r') ?: self::fail('Could not start a process');
        }
        $reserved = array_map(static fn($process) => (int) stream_get_contents($process), $processes);
        foreach ($processes as $process) {
            pclose($process);
        }
        unlink($file);

        self::assertSame(100, array_sum($reserved), 'A dollar has a hundred cents');
    }

    /** @return array{MeteredModel, Budget} */
    private function metered(mixed $script): array
    {
        $budget = new Budget(new Database(':memory:'), 1.00);

        return [new MeteredModel(new ScriptedModel($script), $budget), $budget];
    }

    private function complete(MeteredModel $model): void
    {
        try {
            $model->complete(new Prompt('', [], []), static function (string $text): void {});
        } catch (CannotAnswer) {
        }
    }
}

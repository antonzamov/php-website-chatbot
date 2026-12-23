<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Guard;

use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Database;
use AntonZamov\Chatbot\Problem;

/**
 * A daily limit in real money, shared by all visitors.
 *
 * The money is set aside before the request and corrected afterwards. Adding it
 * up only afterwards would let a hundred simultaneous questions through on the
 * last cent.
 */
final class Budget
{
    private readonly int $limit;

    public function __construct(private readonly Database $db, float $dollarsPerDay)
    {
        $this->limit = (int) round($dollarsPerDay * 1_000_000);
    }

    /** @return string the day on which the money was set aside, needed to settle */
    public function reserve(int $microdollars): string
    {
        $day = gmdate('Y-m-d');

        $this->db->exclusively(function () use ($day, $microdollars): void {
            if ($this->spentOn($day) + $microdollars > $this->limit) {
                throw new CannotAnswer(Problem::BudgetSpent, 'The daily budget is spent');
            }
            $this->db->run(
                'INSERT INTO spending (day, microdollars) VALUES (:day, :amount)
                 ON CONFLICT (day) DO UPDATE SET microdollars = microdollars + excluded.microdollars',
                ['day' => $day, 'amount' => $microdollars],
            );
        });

        return $day;
    }

    public function settle(string $day, int $reserved, int $actual): void
    {
        $this->db->run(
            'UPDATE spending SET microdollars = microdollars + :difference WHERE day = :day',
            ['difference' => $actual - $reserved, 'day' => $day],
        );
    }

    public function spentToday(): float
    {
        return $this->spentOn(gmdate('Y-m-d')) / 1_000_000;
    }

    private function spentOn(string $day): int
    {
        return (int) $this->db->run('SELECT microdollars FROM spending WHERE day = :day', ['day' => $day])->fetchColumn();
    }
}

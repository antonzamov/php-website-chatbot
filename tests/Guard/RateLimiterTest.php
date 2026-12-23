<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Guard;

use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Database;
use AntonZamov\Chatbot\Guard\RateLimiter;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    private const NOON = 1_800_014_400;

    private Database $db;
    private RateLimiter $limiter;

    protected function setUp(): void
    {
        $this->db = new Database(':memory:');
        $this->limiter = new RateLimiter($this->db, 2);
    }

    public function testCountsEveryVisitorSeparately(): void
    {
        self::assertTrue($this->mayAsk('192.0.2.1'));
        self::assertTrue($this->mayAsk('192.0.2.1'));
        self::assertFalse($this->mayAsk('192.0.2.1'));
        self::assertTrue($this->mayAsk('192.0.2.2'));
    }

    public function testForgetsAfterAnHour(): void
    {
        $this->mayAsk('192.0.2.1');
        $this->mayAsk('192.0.2.1', 1800);

        self::assertFalse($this->mayAsk('192.0.2.1', 3599));
        self::assertTrue($this->mayAsk('192.0.2.1', 3600));
        self::assertFalse($this->mayAsk('192.0.2.1', 3601));
    }

    public function testStoresNoAddressAndDropsTheSaltOfYesterday(): void
    {
        $this->mayAsk('192.0.2.1');
        $this->mayAsk('192.0.2.1', 24 * 3600);

        $stored = serialize($this->db->run('SELECT visitor FROM visits')->fetchAll());
        self::assertStringNotContainsString('192.0.2.1', $stored);
        self::assertStringNotContainsString(hash('sha256', '192.0.2.1'), $stored);
        self::assertSame(1, (int) $this->db->run('SELECT COUNT(*) FROM salts')->fetchColumn());
    }

    private function mayAsk(string $address, int $secondsLater = 0): bool
    {
        try {
            $this->limiter->count($address, self::NOON + $secondsLater);

            return true;
        } catch (CannotAnswer) {
            return false;
        }
    }
}

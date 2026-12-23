<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Guard;

use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Database;
use AntonZamov\Chatbot\Problem;

/** Limits the questions of one visitor without keeping anybody's IP address. */
final class RateLimiter
{
    private const HOUR = 3600;

    public function __construct(private readonly Database $db, private readonly int $questionsPerHour) {}

    public function count(string $address, ?int $now = null): void
    {
        $now ??= time();

        $this->db->exclusively(function () use ($address, $now): void {
            $this->db->run('DELETE FROM visits WHERE asked_at <= :expired', ['expired' => $now - self::HOUR]);

            $visitor = hash_hmac('sha256', $address, $this->saltOf(gmdate('Y-m-d', $now)));
            $asked = (int) $this->db->run(
                'SELECT COUNT(*) FROM visits WHERE visitor = :visitor',
                ['visitor' => $visitor],
            )->fetchColumn();

            if ($asked >= $this->questionsPerHour) {
                throw new CannotAnswer(Problem::TooManyQuestions, 'A visitor has reached the hourly limit');
            }

            $this->db->run(
                'INSERT INTO visits (visitor, asked_at) VALUES (:visitor, :now)',
                ['visitor' => $visitor, 'now' => $now],
            );
        });
    }

    /**
     * There are only four billion IPv4 addresses, so a plain hash of one can be
     * reversed by trying them all. Once the salt is deleted, that is over. The
     * price is that everybody starts from zero again at midnight UTC.
     */
    private function saltOf(string $day): string
    {
        $this->db->run('DELETE FROM salts WHERE day <> :day', ['day' => $day]);
        $this->db->run(
            'INSERT OR IGNORE INTO salts (day, salt) VALUES (:day, :salt)',
            ['day' => $day, 'salt' => bin2hex(random_bytes(32))],
        );

        return (string) $this->db->run('SELECT salt FROM salts WHERE day = :day', ['day' => $day])->fetchColumn();
    }
}

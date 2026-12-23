<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

use PDO;

/**
 * One SQLite file holds everything: the searchable pages, the running
 * conversations and the counters which protect the budget.
 */
final class Database
{
    private const VERSION = 1;

    public readonly PDO $pdo;

    public function __construct(string $file)
    {
        $this->pdo = new PDO('sqlite:' . $file, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA busy_timeout = 5000');

        if ($this->version() < self::VERSION) {
            $this->exclusively($this->createTables(...));
        }
    }

    /**
     * Runs $work with the write lock already taken, so nobody else can change
     * a counter between our reading it and our writing it.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function exclusively(callable $work): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');

        try {
            $result = $work();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');

            throw $e;
        }
    }

    /** @param array<string, scalar|null> $values */
    public function run(string $sql, array $values = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($values);

        return $statement;
    }

    private function version(): int
    {
        return (int) $this->run('PRAGMA user_version')->fetchColumn();
    }

    private function createTables(): void
    {
        // Another request may have been faster while we waited for the lock.
        if ($this->version() >= self::VERSION) {
            return;
        }

        $this->pdo->exec(<<<'SQL'
            CREATE VIRTUAL TABLE passages USING fts5(
                title, heading, body, url UNINDEXED,
                tokenize = 'unicode61 remove_diacritics 2'
            );

            CREATE TABLE conversations (
                id        TEXT PRIMARY KEY,
                setup     TEXT NOT NULL,
                messages  TEXT NOT NULL,
                questions INTEGER NOT NULL,
                last_used INTEGER NOT NULL
            );
            CREATE INDEX conversations_last_used ON conversations (last_used);

            CREATE TABLE visits (visitor TEXT NOT NULL, asked_at INTEGER NOT NULL);
            CREATE INDEX visits_visitor ON visits (visitor, asked_at);

            CREATE TABLE salts (day TEXT PRIMARY KEY, salt TEXT NOT NULL);
            CREATE TABLE spending (day TEXT PRIMARY KEY, microdollars INTEGER NOT NULL);
            SQL);
        $this->pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }
}

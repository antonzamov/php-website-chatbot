<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Search;

use AntonZamov\Chatbot\Database;

final class SiteIndex
{
    private const MAX_WORDS = 24;
    private const PER_PAGE = 2;

    public function __construct(private readonly Database $db) {}

    /**
     * Swaps the whole index in one transaction. Visitors who search in the
     * meantime still see the old pages.
     *
     * @param iterable<Passage> $passages
     */
    public function replaceWith(iterable $passages): int
    {
        return $this->db->exclusively(function () use ($passages): int {
            $this->db->run('DELETE FROM passages');
            $insert = $this->db->pdo->prepare(
                'INSERT INTO passages (title, heading, body, url) VALUES (?, ?, ?, ?)',
            );

            $count = 0;
            foreach ($passages as $passage) {
                $insert->execute([$passage->title, $passage->heading, $passage->body, $passage->url]);
                $count++;
            }

            return $count;
        });
    }

    /** @return list<Passage> the best matches first */
    public function search(string $words, int $limit = 6): array
    {
        $match = $this->matchExpression($words);
        if ($match === null) {
            return [];
        }

        // Words in a title or a heading say more about a passage than words in its text.
        $rows = $this->db->run(
            'SELECT url, title, heading, body FROM passages
              WHERE passages MATCH :match
              ORDER BY bm25(passages, 5.0, 3.0, 1.0)
              LIMIT :limit',
            ['match' => $match, 'limit' => $limit * 4],
        );

        $found = [];
        $perPage = [];
        foreach ($rows as $row) {
            $page = strtok($row['url'], '#');
            $perPage[$page] = ($perPage[$page] ?? 0) + 1;
            if ($perPage[$page] > self::PER_PAGE) {
                continue;
            }

            $found[] = new Passage($row['url'], $row['title'], $row['heading'], $row['body']);
            if (count($found) === $limit) {
                break;
            }
        }

        return $found;
    }

    /** The title of an address we have indexed, or null if it is not one of ours. */
    public function titleOf(string $url): ?string
    {
        $title = $this->db->run('SELECT title FROM passages WHERE url = :url LIMIT 1', ['url' => $url])->fetchColumn();

        return is_string($title) ? $title : null;
    }

    public function isEmpty(): bool
    {
        return $this->db->run('SELECT 1 FROM passages LIMIT 1')->fetchColumn() === false;
    }

    /**
     * FTS5 has a query language of its own (AND, NEAR, column filters), so the
     * text never goes in as it is. Only words survive, and each one is quoted.
     */
    private function matchExpression(string $text): ?string
    {
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), $found);
        $words = array_slice(array_unique($found[0]), 0, self::MAX_WORDS);

        $terms = [];
        foreach ($words as $word) {
            // "return*" also finds "returns" and "returned".
            $terms[] = '"' . $word . '"' . (mb_strlen($word) > 3 ? '*' : '');
        }

        return $terms === [] ? null : implode(' OR ', $terms);
    }
}

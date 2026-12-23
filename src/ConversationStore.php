<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

/**
 * Conversations stay on the server and the browser only knows their id. If the
 * browser sent the history along, a visitor could put words into the mouth of
 * the assistant.
 */
final class ConversationStore
{
    private const LIFETIME = 2 * 3600;

    public function __construct(private readonly Database $db) {}

    /**
     * An id which is unknown, expired or from before a change of the setup
     * starts a new conversation. The API does not accept a history that was
     * written under different instructions.
     */
    public function open(?string $id, string $setup, ?int $now = null): Conversation
    {
        $row = $this->db->run(
            'SELECT id, messages, questions FROM conversations
              WHERE id = :id AND setup = :setup AND last_used > :expired',
            ['id' => $id, 'setup' => $setup, 'expired' => ($now ?? time()) - self::LIFETIME],
        )->fetch();

        if ($row === false) {
            return new Conversation(bin2hex(random_bytes(16)));
        }

        return new Conversation(
            $row['id'],
            json_decode($row['messages'], flags: JSON_THROW_ON_ERROR),
            (int) $row['questions'],
        );
    }

    /** @param list<mixed> $newMessages */
    public function append(Conversation $conversation, array $newMessages, string $setup, ?int $now = null): void
    {
        $now ??= time();
        $messages = json_encode(
            [...$conversation->messages, ...$newMessages],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        // Two questions at once, from two tabs: the first answer is remembered.
        // Mixing both would give a history that never happened.
        $this->db->run(
            'INSERT INTO conversations (id, setup, messages, questions, last_used)
             VALUES (:id, :setup, :messages, :questions, :now)
             ON CONFLICT (id) DO UPDATE
                SET messages = excluded.messages, questions = excluded.questions, last_used = excluded.last_used
              WHERE questions = excluded.questions - 1',
            [
                'id' => $conversation->id,
                'setup' => $setup,
                'messages' => $messages,
                'questions' => $conversation->questions + 1,
                'now' => $now,
            ],
        );

        $this->db->run('DELETE FROM conversations WHERE last_used <= :expired', ['expired' => $now - self::LIFETIME]);
    }
}

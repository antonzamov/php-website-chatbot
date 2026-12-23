<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

final readonly class Conversation
{
    /** @param list<mixed> $messages */
    public function __construct(
        public string $id,
        public array $messages = [],
        public int $questions = 0,
    ) {}
}

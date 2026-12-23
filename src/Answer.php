<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

final readonly class Answer
{
    /**
     * @param list<array{url: string, title: string}> $sources    pages of the site which the answer quotes
     * @param bool                                     $isComplete false if the answer was cut off
     */
    public function __construct(
        public string $text,
        public array $sources,
        public bool $isComplete,
        public string $conversationId,
    ) {}
}

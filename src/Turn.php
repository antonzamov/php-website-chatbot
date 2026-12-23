<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

/** One question with everything that happened until it was answered. */
final readonly class Turn
{
    /**
     * @param list<mixed>                              $messages
     * @param list<array{url: string, title: string}> $sources
     */
    public function __construct(
        public array $messages,
        public string $text,
        public array $sources,
        public bool $isComplete,
    ) {}
}

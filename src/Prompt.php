<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

/** Everything the model gets to see for one request. */
final readonly class Prompt
{
    /**
     * @param list<array<string, mixed>> $tools
     * @param list<mixed>                $messages    in the format of the Messages API
     * @param bool                       $mayUseTools false forces an answer from what is already there
     */
    public function __construct(
        public string $system,
        public array $tools,
        public array $messages,
        public bool $mayUseTools = true,
    ) {}
}

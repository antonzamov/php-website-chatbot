<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

final readonly class Completion
{
    /**
     * @param list<\stdClass> $content      the blocks exactly as the API returned them; they go back
     *                                      with the next request, and the API rejects altered ones
     * @param int             $microdollars what the request has cost, in millionths of a dollar
     */
    public function __construct(
        public array $content,
        public string $stopReason,
        public int $microdollars = 0,
    ) {}

    /** @return list<\stdClass> */
    public function blocks(string $type): array
    {
        return array_values(array_filter($this->content, static fn(\stdClass $block) => $block->type === $type));
    }

    public function text(): string
    {
        return trim(implode('', array_column($this->blocks('text'), 'text')));
    }

    /** @return list<\stdClass> */
    public function citations(): array
    {
        $citations = [];
        foreach ($this->blocks('text') as $block) {
            array_push($citations, ...($block->citations ?? []));
        }

        return $citations;
    }
}

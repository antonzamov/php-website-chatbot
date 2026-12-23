<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Search;

/** A piece of a page, small enough to be quoted. */
final class Passage
{
    public function __construct(
        public readonly string $url,
        public readonly string $title,
        public readonly string $heading,
        public readonly string $body,
    ) {}

    /** @return array<string, mixed> a "search_result" block of the Messages API */
    public function toSearchResult(): array
    {
        $text = $this->heading === '' ? $this->body : $this->heading . "\n" . $this->body;

        return [
            'type' => 'search_result',
            'source' => $this->url,
            'title' => $this->title,
            'content' => [['type' => 'text', 'text' => $text]],
            'citations' => ['enabled' => true],
        ];
    }
}

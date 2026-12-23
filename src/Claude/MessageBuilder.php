<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Claude;

use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Completion;
use AntonZamov\Chatbot\Problem;

/** Puts a streamed message back together. */
final class MessageBuilder
{
    /** @var array<int, \stdClass> */
    private array $blocks = [];

    /** @var array<int, string> */
    private array $toolInput = [];

    private \stdClass $usage;
    private string $model = '';
    private string $stopReason = '';
    private bool $finished = false;

    /** @param \Closure(string): void $onText */
    public function __construct(private readonly \Closure $onText)
    {
        $this->usage = new \stdClass();
    }

    public function add(\stdClass $event): void
    {
        switch ($event->type) {
            case 'message_start':
                $this->model = $event->message->model;
                $this->count($event->message->usage ?? null);
                break;

            case 'content_block_start':
                $this->blocks[$event->index] = $event->content_block;
                break;

            case 'content_block_delta':
                $this->extend($this->blocks[$event->index], $event->index, $event->delta);
                break;

            case 'content_block_stop':
                if (isset($this->toolInput[$event->index])) {
                    $this->blocks[$event->index]->input = json_decode(
                        $this->toolInput[$event->index] ?: '{}',
                        flags: JSON_THROW_ON_ERROR,
                    );
                }
                break;

            case 'message_delta':
                $this->stopReason = $event->delta->stop_reason ?? $this->stopReason;
                $this->count($event->usage ?? null);
                break;

            case 'message_stop':
                $this->finished = true;
                break;

            case 'error':
                throw new CannotAnswer(Problem::Unavailable, 'API error in the stream: ' . $event->error->type);
        }
    }

    public function finish(): Completion
    {
        if (!$this->finished) {
            throw new CannotAnswer(Problem::Unavailable, 'The API connection closed in the middle of an answer');
        }

        return new Completion(
            $this->withoutAbandonedBlocks(),
            $this->stopReason,
            Pricing::cost($this->usage, $this->model),
        );
    }

    private function extend(\stdClass $block, int $index, \stdClass $delta): void
    {
        switch ($delta->type) {
            case 'text_delta':
                $block->text .= $delta->text;
                ($this->onText)($delta->text);
                break;
            case 'citations_delta':
                $block->citations = [...($block->citations ?? []), $delta->citation];
                break;
            case 'input_json_delta':
                $this->toolInput[$index] = ($this->toolInput[$index] ?? '') . $delta->partial_json;
                break;
            case 'thinking_delta':
                $block->thinking .= $delta->thinking;
                break;
            case 'signature_delta':
                $block->signature = $delta->signature;
                break;
        }
    }

    /**
     * When one model declines halfway and another continues the answer, the API
     * marks the spot with a "fallback" block. What the first model thought and
     * the tools it wanted to call must not be sent back.
     *
     * @return list<\stdClass>
     */
    private function withoutAbandonedBlocks(): array
    {
        $blocks = array_values($this->blocks);
        $types = array_column($blocks, 'type');
        $handovers = array_keys($types, 'fallback', true);
        $last = $handovers === [] ? -1 : max($handovers);

        return array_values(array_filter(
            $blocks,
            static fn(\stdClass $block, int $i) => $i >= $last || in_array($block->type, ['text', 'fallback'], true),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /** The counters are running totals, so the latest value is the right one. */
    private function count(?\stdClass $usage): void
    {
        foreach (get_object_vars($usage ?? new \stdClass()) as $name => $value) {
            $this->usage->{$name} = $value;
        }
    }
}

<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Claude;

use AntonZamov\Chatbot\Claude\MessageBuilder;
use PHPUnit\Framework\TestCase;

final class MessageBuilderTest extends TestCase
{
    public function testLeavesOutWhatAModelBeganBeforeAnotherTookOver(): void
    {
        $completion = $this->build([
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'first'],
            ['type' => 'text', 'text' => 'We are '],
            ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'search_site', 'input' => new \stdClass()],
            ['type' => 'fallback', 'from' => ['model' => 'a'], 'to' => ['model' => 'b']],
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'second'],
            ['type' => 'text', 'text' => 'open.'],
        ]);

        self::assertSame(
            ['text', 'fallback', 'thinking', 'text'],
            array_column($completion->content, 'type'),
        );
        self::assertSame('We are open.', $completion->text());
    }

    public function testIgnoresEventsAndDeltasFromTheFuture(): void
    {
        $builder = $this->builder();
        $builder->add($this->event(['type' => 'brand_new']));
        $builder->add($this->event(['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => 'Hi']]));
        $builder->add($this->event(['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'brand_new']]));
        $builder->add($this->event(['type' => 'message_stop']));

        self::assertSame('Hi', $builder->finish()->text());
    }

    /** @param list<array<string, mixed>> $blocks */
    private function build(array $blocks): \AntonZamov\Chatbot\Completion
    {
        $builder = $this->builder();
        foreach ($blocks as $i => $block) {
            $builder->add($this->event(['type' => 'content_block_start', 'index' => $i, 'content_block' => $block]));
            $builder->add($this->event(['type' => 'content_block_stop', 'index' => $i]));
        }
        $builder->add($this->event(['type' => 'message_stop']));

        return $builder->finish();
    }

    private function builder(): MessageBuilder
    {
        return new MessageBuilder(static function (string $text): void {});
    }

    /** @param array<string, mixed> $event */
    private function event(array $event): \stdClass
    {
        return json_decode((string) json_encode($event));
    }
}

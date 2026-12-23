<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Claude;

use AntonZamov\Chatbot\Claude\EventStream;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EventStreamTest extends TestCase
{
    #[TestWith(["\n"])]
    #[TestWith(["\r\n"])]
    public function testDoesNotCareHowTheBytesArrive(string $newline): void
    {
        $bytes = str_replace("\n", $newline, "event: a\ndata: {\"n\": 1}\n\n: comment\n\ndata: {\"n\": \"ü\"}\n\n");

        for ($size = 1; $size <= strlen($bytes); $size++) {
            $stream = new EventStream();
            $events = [];
            foreach (str_split($bytes, $size) as $piece) {
                array_push($events, ...$stream->push($piece));
            }

            self::assertEquals([(object) ['n' => 1], (object) ['n' => 'ü']], $events, "In pieces of $size bytes");
        }
    }

    public function testKeepsEmptyObjects(): void
    {
        [$event] = (new EventStream())->push("data: {\"input\":{},\"list\":[]}\n\n");

        self::assertSame('{"input":{},"list":[]}', json_encode($event));
    }

    public function testWaitsForTheEndOfAnEvent(): void
    {
        self::assertSame([], (new EventStream())->push("data: {\"n\": 1}\n"));
    }
}

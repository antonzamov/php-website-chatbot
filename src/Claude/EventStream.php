<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Claude;

/** Splits a text/event-stream into events. Network packets end wherever they like. */
final class EventStream
{
    private string $buffer = '';

    /** @return list<\stdClass> the events completed by these bytes */
    public function push(string $bytes): array
    {
        $this->buffer .= $bytes;
        $events = [];

        while (preg_match('/\r?\n\r?\n/', $this->buffer, $match, PREG_OFFSET_CAPTURE) === 1) {
            [$blankLine, $position] = $match[0];
            $data = $this->dataOf(substr($this->buffer, 0, $position));
            $this->buffer = substr($this->buffer, $position + strlen($blankLine));

            if ($data !== '') {
                // Objects, not arrays: PHP would send an empty {} back as [].
                $event = json_decode($data, flags: JSON_THROW_ON_ERROR);
                if ($event instanceof \stdClass) {
                    $events[] = $event;
                }
            }
        }

        return $events;
    }

    private function dataOf(string $event): string
    {
        $data = [];
        foreach (preg_split('/\r?\n/', $event) ?: [] as $line) {
            if (str_starts_with($line, 'data:')) {
                $data[] = ltrim(substr($line, 5), ' ');
            }
        }

        return implode("\n", $data);
    }
}

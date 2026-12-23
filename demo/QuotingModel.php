<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Demo;

use AntonZamov\Chatbot\Completion;
use AntonZamov\Chatbot\Model;
use AntonZamov\Chatbot\Prompt;

/** Stands in for Claude when there is no API key: searches once and quotes the best passage. */
final class QuotingModel implements Model
{
    public function complete(Prompt $prompt, \Closure $onText): Completion
    {
        $content = array_slice($prompt->messages, -1)[0]['content'];

        if ($content[0]['type'] !== 'tool_result') {
            [, $question] = $content;

            return new Completion([(object) [
                'type' => 'tool_use',
                'id' => 'demo_' . bin2hex(random_bytes(4)),
                'name' => 'search_site',
                'input' => (object) ['query' => $question['text']],
            ]], 'tool_use');
        }

        $passages = $content[0]['content'];
        if (!is_array($passages)) {
            return $this->say('I found nothing about that on our pages.', $onText);
        }

        $text = $passages[0]['content'][0]['text'];

        return $this->say(str_replace("\n", ': ', $text), $onText, (object) ['source' => $passages[0]['source']]);
    }

    public function estimateCost(Prompt $prompt): int
    {
        return 0;
    }

    public function name(): string
    {
        return 'demo';
    }

    /** @param \Closure(string): void $onText */
    private function say(string $text, \Closure $onText, ?\stdClass $citation = null): Completion
    {
        // Word by word with short pauses, to show what streaming looks like.
        foreach (preg_split('/(?<= )/', $text) ?: [] as $word) {
            $onText($word);
            usleep(25_000);
        }

        return new Completion(
            [(object) ['type' => 'text', 'text' => $text, 'citations' => $citation ? [$citation] : []]],
            'end_turn',
        );
    }
}

<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Support;

use AntonZamov\Chatbot\Completion;
use AntonZamov\Chatbot\Model;
use AntonZamov\Chatbot\Prompt;

/** Says what the test tells it to say, and keeps the prompts it was given. */
final class ScriptedModel implements Model
{
    /** @var list<Prompt> */
    public array $prompts = [];

    /** @var list<Completion|\Throwable> */
    private array $script;

    public function __construct(Completion|\Throwable ...$script)
    {
        $this->script = array_values($script);
    }

    public function complete(Prompt $prompt, \Closure $onText): Completion
    {
        $this->prompts[] = $prompt;
        $next = array_shift($this->script) ?? throw new \LogicException('The script has ended');
        if ($next instanceof \Throwable) {
            throw $next;
        }
        if ($next->text() !== '') {
            $onText($next->text());
        }

        return $next;
    }

    public function estimateCost(Prompt $prompt): int
    {
        return 1000;
    }

    public function name(): string
    {
        return 'scripted';
    }

    /** @param list<string> $sources */
    public static function says(string $text, array $sources = [], string $stopReason = 'end_turn', int $cost = 0): Completion
    {
        $citations = array_map(static fn(string $url) => (object) ['source' => $url], $sources);

        return new Completion(
            [(object) ['type' => 'text', 'text' => $text, 'citations' => $citations]],
            $stopReason,
            $cost,
        );
    }

    public static function searches(mixed $query, string $tool = 'search_site'): Completion
    {
        return new Completion([(object) [
            'type' => 'tool_use',
            'id' => 'toolu_1',
            'name' => $tool,
            'input' => (object) ['query' => $query],
        ]], 'tool_use');
    }
}

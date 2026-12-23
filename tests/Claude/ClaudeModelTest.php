<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Claude;

use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Claude\ClaudeModel;
use AntonZamov\Chatbot\Completion;
use AntonZamov\Chatbot\Prompt;
use AntonZamov\Chatbot\RejectedByApi;
use AntonZamov\Chatbot\Tests\Support\WebServer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Real HTTP requests, answered by tests/Support/fake-api.php. */
final class ClaudeModelTest extends TestCase
{
    private static WebServer $api;
    private static string $requests;

    /** @var list<string> */
    private array $pieces = [];

    public static function setUpBeforeClass(): void
    {
        self::$requests = (string) tempnam(sys_get_temp_dir(), 'requests');
        self::$api = new WebServer(__DIR__ . '/../Support/fake-api.php', ['REQUESTS' => self::$requests]);
    }

    public static function tearDownAfterClass(): void
    {
        unlink(self::$requests);
    }

    protected function setUp(): void
    {
        file_put_contents(self::$requests, '');
    }

    public function testReadsAStreamedAnswer(): void
    {
        $completion = $this->complete('answer');

        self::assertSame(['Wir öffnen ', 'um 10 Uhr für Sie. ☕'], $this->pieces);
        self::assertSame('Wir öffnen um 10 Uhr für Sie. ☕', $completion->text());
        self::assertSame('https://shop.example/hours', $completion->citations()[0]->source);
        self::assertSame('end_turn', $completion->stopReason);
        self::assertSame(1000 * 4 + 50 * 20, $completion->microdollars);
        self::assertSame(
            '{"type":"thinking","thinking":"","signature":"EqQBCgIYAhIM"}',
            json_encode($completion->content[0]),
        );
    }

    public function testReadsAToolCall(): void
    {
        $completion = $this->complete('tool-call');

        self::assertSame('tool_use', $completion->stopReason);
        self::assertEquals((object) ['query' => 'opening hours'], $completion->blocks('tool_use')[0]->input);
        self::assertSame([], $this->pieces);
    }

    public function testSendsWhatTheApiExpects(): void
    {
        $this->complete('answer', new Prompt('Be kind.', [['name' => 'search_site']], [['role' => 'user', 'content' => 'Grüße']]));
        $this->complete('answer', new Prompt('Be kind.', [], [], mayUseTools: false));

        [$first, $second] = $this->sentRequests();
        $body = json_decode($first->body);
        self::assertSame('test-key', $first->key);
        self::assertSame('2026-10-21', $first->version);
        self::assertSame('claude-opus-5-6', $body->model);
        self::assertSame('Be kind.', $body->system);
        self::assertSame('Grüße', $body->messages[0]->content);
        self::assertSame('auto', $body->tool_choice->type);
        self::assertSame('none', json_decode($second->body)->tool_choice->type);
        self::assertStringNotContainsString('test-key', $first->body);
    }

    #[TestWith([400, 1])]
    #[TestWith([401, 1])]
    #[TestWith([529, 2])]
    public function testRetriesOnlyWhatCanSucceedLater(int $status, int $expectedRequests): void
    {
        try {
            $this->complete((string) $status);
            self::fail('An HTTP error went unnoticed');
        } catch (RejectedByApi $e) {
            self::assertSame($status, $e->status);
            self::assertStringContainsString('some_error: Something is wrong', $e->getMessage());
        }

        self::assertCount($expectedRequests, $this->sentRequests());
    }

    #[TestWith(['broken-off', 'closed in the middle'])]
    #[TestWith(['error-halfway', 'overloaded_error'])]
    public function testNoticesAnAnswerThatBreaksOff(string $scenario, string $message): void
    {
        // Not a RejectedByApi: half an answer has to be paid for.
        try {
            $this->complete($scenario);
            self::fail('Half an answer passed for a whole one');
        } catch (CannotAnswer $e) {
            self::assertNotInstanceOf(RejectedByApi::class, $e);
            self::assertStringContainsString($message, $e->getMessage());
        }
    }

    public function testReportsAnApiThatCannotBeReached(): void
    {
        $model = new ClaudeModel('test-key', 'claude-opus-5-6', 'http://127.0.0.1:9');

        $this->expectException(RejectedByApi::class);
        $this->expectExceptionMessage('Connection to the API failed');
        $model->complete(new Prompt('', [], []), static function (string $text): void {});
    }

    private function complete(string $scenario, ?Prompt $prompt = null): Completion
    {
        $model = new ClaudeModel('test-key', 'claude-opus-5-6', self::$api->url . '/' . $scenario);

        return $model->complete($prompt ?? new Prompt('', [], []), function (string $text): void {
            $this->pieces[] = $text;
        });
    }

    /** @return list<\stdClass> */
    private function sentRequests(): array
    {
        return array_map(
            static fn(string $line) => json_decode($line),
            file(self::$requests, FILE_IGNORE_NEW_LINES) ?: [],
        );
    }
}

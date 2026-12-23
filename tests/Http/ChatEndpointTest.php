<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Http;

use AntonZamov\Chatbot\Tests\Support\WebServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChatEndpointTest extends TestCase
{
    private static string $folder;
    private static WebServer $server;

    public static function setUpBeforeClass(): void
    {
        self::$folder = sys_get_temp_dir() . '/chatbot-' . bin2hex(random_bytes(6));
        mkdir(self::$folder);
        self::$server = self::serve(self::$folder . '/chat.sqlite');
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
        array_map(unlink(...), glob(self::$folder . '/*') ?: []);
        rmdir(self::$folder);
    }

    public function testStreamsTheAnswerLineByLine(): void
    {
        [$status, $lines] = $this->post('{"question": "Hello <b>you</b>"}');

        self::assertSame(200, $status);
        self::assertSame(['text' => 'You said: '], $lines[0]);
        self::assertSame(['text' => 'Hello <b>you</b>'], $lines[1]);
        self::assertTrue($lines[2]['done']);
        self::assertTrue($lines[2]['complete']);
        self::assertSame([], $lines[2]['sources']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $lines[2]['conversation']);
    }

    /** @return iterable<string, array{list<string>}> */
    public static function foreignRequests(): iterable
    {
        $json = 'Content-Type: application/json';

        yield 'another website' => [[$json, 'Origin: https://evil.example']];
        yield 'another website over https' => [[$json, 'Origin: {own}', 'Sec-Fetch-Site: cross-site']];
        yield 'a subdomain' => [[$json, 'Origin: {own}', 'Sec-Fetch-Site: same-site']];
        yield 'an address that starts like ours' => [[$json, 'Origin: {own}.evil.example']];
        yield 'a sandboxed frame' => [[$json, 'Origin: null']];
        yield 'no origin' => [[$json]];
        yield 'a plain form' => [['Content-Type: text/plain', 'Origin: {own}']];
    }

    /** @param list<string> $headers */
    #[DataProvider('foreignRequests')]
    public function testRefusesRequestsFromOtherWebsites(array $headers): void
    {
        $headers = str_replace('{own}', self::$server->url, $headers);

        self::assertSame([400, [['error' => 'bad_request']]], $this->post('{"question": "Hello"}', $headers));
    }

    /** @return iterable<array{string, int, string}> */
    public static function badQuestions(): iterable
    {
        yield ['', 400, 'bad_request'];
        yield ['not json', 400, 'bad_request'];
        yield ['"a string"', 400, 'bad_request'];
        yield ['{"question": ["a"]}', 400, 'bad_request'];
        yield ['{"question": "a", "conversation": {"b": 1}}', 400, 'bad_request'];
        yield ['{"question": "' . str_repeat('a', 501) . '"}', 413, 'question_too_long'];
        yield ['{"question": "' . str_repeat('a', 20_000) . '"}', 413, 'question_too_long'];
    }

    #[DataProvider('badQuestions')]
    public function testRefusesBadQuestions(string $body, int $status, string $error): void
    {
        self::assertSame([$status, [['error' => $error]]], $this->post($body));
    }

    public function testDoesNotTellStrangersWhatWentWrong(): void
    {
        [, $lines] = $this->post('{"question": "crash"}');

        self::assertSame([['text' => 'You said: '], ['error' => 'unavailable']], $lines);
        self::assertStringContainsString('Secret path', (string) file_get_contents(self::$folder . '/error.log'));
    }

    public function testLimitsAVisitorWhateverTheHeadersSay(): void
    {
        $server = self::serve(self::$folder . '/limited.sqlite', limit: 1);
        $statuses = [];
        foreach (['1.1.1.1', '2.2.2.2'] as $claimed) {
            [$statuses[]] = $server->post('/', '{"question": "Hello"}', [
                'Content-Type: application/json',
                'Origin: ' . $server->url,
                'X-Forwarded-For: ' . $claimed,
            ]);
        }

        self::assertSame([200, 429], $statuses);
    }

    public function testRefusesADatabaseThatCouldBeDownloaded(): void
    {
        $server = self::serve(__DIR__ . '/../Support/inside.sqlite');
        [$status] = $server->post('/', '{"question": "Hello"}', [
            'Content-Type: application/json',
            'Origin: ' . $server->url,
        ]);

        self::assertSame(503, $status);
        self::assertFileDoesNotExist(__DIR__ . '/../Support/inside.sqlite');
    }

    private static function serve(string $database, int $limit = 1000): WebServer
    {
        return new WebServer(__DIR__ . '/../Support/chat-server.php', [
            'DATABASE' => $database,
            'LIMIT' => (string) $limit,
            'LOG' => self::$folder . '/error.log',
        ]);
    }

    /**
     * @param list<string>|null $headers
     *
     * @return array{int, list<array<string, mixed>>}
     */
    private function post(string $body, ?array $headers = null): array
    {
        [$status, $reply] = self::$server->post(
            '/',
            $body,
            $headers ?? ['Content-Type: application/json', 'Origin: ' . self::$server->url],
        );

        return [$status, array_map(
            static fn(string $line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            explode("\n", trim($reply)),
        )];
    }
}

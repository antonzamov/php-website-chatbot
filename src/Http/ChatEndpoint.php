<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Http;

use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Chatbot;
use AntonZamov\Chatbot\Config;
use AntonZamov\Chatbot\Guard\ClientAddress;
use AntonZamov\Chatbot\Model;
use AntonZamov\Chatbot\Problem;

/**
 * Answers the requests of public/widget.js.
 *
 * The reply is one JSON object per line, sent as soon as it is known:
 *
 *     {"searching":true}
 *     {"text":"We are open "}
 *     {"text":"on Saturdays."}
 *     {"done":true,"complete":true,"conversation":"5d41...","sources":[{"url":"...","title":"..."}]}
 *
 * or, at any point, {"error":"budget_spent"}. The codes are in Problem.
 */
final class ChatEndpoint
{
    private const MAX_BYTES = 10_000;

    /** @param array<string, mixed> $server usually $_SERVER */
    public function __construct(
        private readonly Config $config,
        private readonly array $server,
        private readonly ?Model $model = null,
    ) {}

    public function run(): void
    {
        // An error message in the middle of the reply would break it and could
        // show paths to a stranger.
        ini_set('display_errors', '0');
        set_time_limit(300);

        try {
            $this->refuseForeignRequests();
            [$question, $conversationId] = $this->read();
            $this->keepDatabasePrivate();

            $answer = Chatbot::create($this->config, $this->model)->ask(
                $question,
                ClientAddress::of($this->server, $this->config->trustedProxies),
                $conversationId,
                onText: fn(string $text) => $this->send(['text' => $text]),
                onSearch: fn() => $this->send(['searching' => true]),
            );

            $this->send([
                'done' => true,
                'complete' => $answer->isComplete,
                'conversation' => $answer->conversationId,
                'sources' => $answer->sources,
            ]);
        } catch (CannotAnswer $e) {
            if ($e->getMessage() !== '') {
                error_log('Chatbot: ' . $e->getMessage());
            }
            $this->fail($e->problem);
        } catch (\Throwable $e) {
            error_log('Chatbot: ' . $e);
            $this->fail(Problem::Unavailable);
        }
    }

    /** Other websites must not spend our budget from the browsers of their visitors. */
    private function refuseForeignRequests(): void
    {
        $fetchSite = $this->server['HTTP_SEC_FETCH_SITE'] ?? null;
        $origin = (string) ($this->server['HTTP_ORIGIN'] ?? '');

        // Browsers send Sec-Fetch-Site only over https.
        $isOurs = $fetchSite !== null
            ? $fetchSite === 'same-origin'
            : preg_replace('#^https?://#', '', $origin) === ($this->server['HTTP_HOST'] ?? null);

        $isJson = str_starts_with((string) ($this->server['CONTENT_TYPE'] ?? ''), 'application/json');

        if (($this->server['REQUEST_METHOD'] ?? '') !== 'POST' || !$isJson || !$isOurs) {
            throw new CannotAnswer(Problem::BadRequest);
        }
    }

    /** @return array{string, ?string} the question and the id of the conversation */
    private function read(): array
    {
        $body = (string) file_get_contents('php://input', length: self::MAX_BYTES + 1);
        if (strlen($body) > self::MAX_BYTES) {
            throw new CannotAnswer(Problem::QuestionTooLong);
        }

        $data = json_decode($body, true);
        $question = $data['question'] ?? null;
        $conversation = $data['conversation'] ?? null;
        if (!is_string($question) || !($conversation === null || is_string($conversation))) {
            throw new CannotAnswer(Problem::BadRequest);
        }

        return [$question, $conversation];
    }

    private function keepDatabasePrivate(): void
    {
        $webRoot = realpath((string) ($this->server['DOCUMENT_ROOT'] ?? ''));
        $folder = realpath(dirname($this->config->database));
        if ($folder === false) {
            throw new \RuntimeException('The folder of the database does not exist: ' . $this->config->database);
        }

        if ($webRoot !== false && str_starts_with($folder . DIRECTORY_SEPARATOR, rtrim($webRoot, '\\/') . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException(
                'The database is inside the web root, where anybody could download it. Move it out: ' . $this->config->database,
            );
        }
    }

    /** @param array<string, mixed> $line */
    private function send(array $line): void
    {
        if (!headers_sent()) {
            $this->sendHeaders(200);
        }
        echo json_encode($line, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
        flush();
    }

    private function fail(Problem $problem): void
    {
        if (!headers_sent()) {
            $this->sendHeaders($problem->httpStatus());
        }
        $this->send(['error' => $problem->value]);
    }

    private function sendHeaders(int $status): void
    {
        http_response_code($status);
        header('Content-Type: application/x-ndjson');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');

        // Buffers on the way would hold the answer back until it is complete.
        header('X-Accel-Buffering: no');
        ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        flush();
    }
}

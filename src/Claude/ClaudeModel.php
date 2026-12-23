<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Claude;

use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Completion;
use AntonZamov\Chatbot\Model;
use AntonZamov\Chatbot\Problem;
use AntonZamov\Chatbot\Prompt;
use AntonZamov\Chatbot\RejectedByApi;

/** Talks to the Claude API with nothing but the curl extension. */
final class ClaudeModel implements Model
{
    private const MAX_TOKENS = 4000;
    private const WORTH_A_RETRY = [429, 500, 502, 503, 529];

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl = 'https://api.anthropic.com',
    ) {}

    public function name(): string
    {
        return $this->model;
    }

    public function estimateCost(Prompt $prompt): int
    {
        return Pricing::estimate($this->model, strlen($this->body($prompt)), self::MAX_TOKENS);
    }

    public function complete(Prompt $prompt, \Closure $onText): Completion
    {
        $body = $this->body($prompt);

        try {
            return $this->send($body, $onText);
        } catch (RejectedByApi $e) {
            if (!in_array($e->status, self::WORTH_A_RETRY, true)) {
                throw $e;
            }
        }
        sleep(1);

        return $this->send($body, $onText);
    }

    private function body(Prompt $prompt): string
    {
        return json_encode([
            'model' => $this->model,
            'max_tokens' => self::MAX_TOKENS,
            'stream' => true,
            'system' => $prompt->system,
            'tools' => $prompt->tools,
            'tool_choice' => $prompt->mayUseTools
                ? ['type' => 'auto', 'disable_parallel_tool_use' => true]
                : ['type' => 'none'],
            'messages' => $prompt->messages,
            // Answers come from a few short passages. More thinking makes them slower, not better.
            'output_config' => ['effort' => 'low'],
            'cache_control' => ['type' => 'ephemeral'],
            // If a safety filter stops a harmless question, let another model try it.
            'fallbacks' => 'default',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param \Closure(string): void $onText */
    private function send(string $body, \Closure $onText): Completion
    {
        $stream = new EventStream();
        $message = new MessageBuilder($onText);
        $errorBody = '';

        $curl = curl_init($this->baseUrl . '/v1/messages');
        curl_setopt_array($curl, [
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'content-type: application/json',
                'x-api-key: ' . $this->apiKey,
                'anthropic-version: 2026-10-21',
                'anthropic-beta: server-side-fallback-2026-07-01',
            ],
            // PHP for Windows comes without root certificates, so take those of the system.
            CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => 30,
            CURLOPT_WRITEFUNCTION => static function (\CurlHandle $curl, string $bytes) use ($stream, $message, &$errorBody): int {
                if (curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
                    $errorBody .= $bytes;
                } else {
                    foreach ($stream->push($bytes) as $event) {
                        $message->add($event);
                    }
                }

                return strlen($bytes);
            },
        ]);

        $ok = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($status !== 0 && $status !== 200) {
            throw new RejectedByApi($status, $this->explain($errorBody));
        }
        if ($ok === false) {
            $reason = 'Connection to the API failed: ' . curl_error($curl);

            throw $status === 0
                ? new RejectedByApi(0, $reason)
                : new CannotAnswer(Problem::Unavailable, $reason);
        }

        return $message->finish();
    }

    private function explain(string $errorBody): string
    {
        $error = json_decode($errorBody, true)['error'] ?? null;

        return is_array($error)
            ? sprintf('%s: %s', $error['type'] ?? 'error', $error['message'] ?? '')
            : mb_strimwidth($errorBody, 0, 200, '...');
    }
}

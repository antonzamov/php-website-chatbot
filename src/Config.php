<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

/** The settings. See config.example.php for what they mean. */
final readonly class Config
{
    /** @param list<string> $trustedProxies */
    public function __construct(
        public string $siteName,
        public string $sitemap,
        public string $database,
        public string $apiKey,
        public string $model = 'claude-opus-5-6',
        public string $instructions = '',
        public float $dollarsPerDay = 2.0,
        public int $questionsPerHour = 20,
        public int $questionsPerConversation = 12,
        public int $maxQuestionLength = 500,
        public int $maxPages = 500,
        public array $trustedProxies = [],
    ) {}

    public static function load(string $file): self
    {
        if (!is_file($file)) {
            throw new \RuntimeException("There is no $file yet. Copy config.example.php and fill it in.");
        }

        $config = require $file;
        if (!$config instanceof self) {
            throw new \RuntimeException("$file must return a Config object, as config.example.php does.");
        }

        return $config;
    }
}

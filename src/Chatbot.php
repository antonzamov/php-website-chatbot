<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

use AntonZamov\Chatbot\Claude\ClaudeModel;
use AntonZamov\Chatbot\Guard\Budget;
use AntonZamov\Chatbot\Guard\MeteredModel;
use AntonZamov\Chatbot\Guard\RateLimiter;
use AntonZamov\Chatbot\Search\SiteIndex;

/** The way in: takes a question from a visitor and returns the answer. */
final class Chatbot
{
    private function __construct(
        private readonly Config $config,
        private readonly Assistant $assistant,
        private readonly ConversationStore $conversations,
        private readonly RateLimiter $limiter,
    ) {}

    /** @param Model|null $model instead of Claude, for tests and for other providers */
    public static function create(Config $config, ?Model $model = null): self
    {
        $db = new Database($config->database);
        $model ??= new ClaudeModel($config->apiKey, $config->model);

        return new self(
            $config,
            new Assistant(
                new MeteredModel($model, new Budget($db, $config->dollarsPerDay)),
                new SiteIndex($db),
                $config->siteName,
                $config->instructions,
            ),
            new ConversationStore($db),
            new RateLimiter($db, $config->questionsPerHour),
        );
    }

    /**
     * @param string                      $visitor        whom to count the question against, usually an IP address
     * @param string|null                 $conversationId from the previous answer
     * @param (\Closure(string): void)|null $onText       receives the answer piece by piece
     * @param (\Closure(): void)|null       $onSearch     called whenever the assistant looks something up
     *
     * @throws CannotAnswer
     */
    public function ask(
        string $question,
        string $visitor,
        ?string $conversationId = null,
        ?\Closure $onText = null,
        ?\Closure $onSearch = null,
    ): Answer {
        $question = trim(Text::visible($question));
        if ($question === '') {
            throw new CannotAnswer(Problem::BadRequest, 'The question is empty');
        }
        if (mb_strlen($question) > $this->config->maxQuestionLength) {
            throw new CannotAnswer(Problem::QuestionTooLong);
        }

        $setup = $this->assistant->setup();
        $conversation = $this->conversations->open($conversationId, $setup);
        if ($conversation->questions >= $this->config->questionsPerConversation) {
            throw new CannotAnswer(Problem::ConversationFull);
        }

        $this->limiter->count($visitor);

        $turn = $this->assistant->answer(
            $conversation->messages,
            $question,
            $onText ?? static function (string $text): void {},
            $onSearch ?? static function (): void {},
        );

        // An answer that was cut off cannot be continued, so it is not kept.
        if ($turn->isComplete) {
            $this->conversations->append($conversation, $turn->messages, $setup);
        }

        return new Answer($turn->text, $turn->sources, $turn->isComplete, $conversation->id);
    }
}

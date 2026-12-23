<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Guard;

use AntonZamov\Chatbot\Completion;
use AntonZamov\Chatbot\Model;
use AntonZamov\Chatbot\Prompt;
use AntonZamov\Chatbot\RejectedByApi;

/** Lets no request through to the model which the budget does not cover. */
final class MeteredModel implements Model
{
    public function __construct(private readonly Model $model, private readonly Budget $budget) {}

    public function complete(Prompt $prompt, \Closure $onText): Completion
    {
        $reserved = $this->model->estimateCost($prompt);
        $day = $this->budget->reserve($reserved);

        try {
            $completion = $this->model->complete($prompt, $onText);
        } catch (RejectedByApi $e) {
            $this->budget->settle($day, $reserved, 0);

            throw $e;
        }
        // After any other failure the reservation stays. An answer which broke
        // off halfway is billed, and nobody told us how much.

        $this->budget->settle($day, $reserved, $completion->microdollars);

        return $completion;
    }

    public function estimateCost(Prompt $prompt): int
    {
        return $this->model->estimateCost($prompt);
    }

    public function name(): string
    {
        return $this->model->name();
    }
}

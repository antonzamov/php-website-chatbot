<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

interface Model
{
    /**
     * @param \Closure(string): void $onText receives the answer piece by piece
     *
     * @throws CannotAnswer
     */
    public function complete(Prompt $prompt, \Closure $onText): Completion;

    /** A careful guess, in microdollars, made before the request is sent. */
    public function estimateCost(Prompt $prompt): int;

    /** Conversations continue only as long as this name stays the same. */
    public function name(): string;
}

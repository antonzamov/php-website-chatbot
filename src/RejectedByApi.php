<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

/** The API refused the request before any work was done, so it costs nothing. */
final class RejectedByApi extends CannotAnswer
{
    public function __construct(public readonly int $status, string $reason)
    {
        parent::__construct(Problem::Unavailable, sprintf('API request rejected (HTTP %d) %s', $status, $reason));
    }
}

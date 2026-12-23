<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

/** The visitor is told the problem. The message is for the error log. */
class CannotAnswer extends \RuntimeException
{
    public function __construct(
        public readonly Problem $problem,
        string $message = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

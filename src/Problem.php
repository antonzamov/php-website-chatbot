<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

/** The reasons a visitor may get no answer. The wording is in public/widget.js. */
enum Problem: string
{
    case BadRequest = 'bad_request';
    case QuestionTooLong = 'question_too_long';
    case TooManyQuestions = 'too_many_questions';
    case ConversationFull = 'conversation_full';
    case BudgetSpent = 'budget_spent';
    case Declined = 'declined';
    case Unavailable = 'unavailable';

    public function httpStatus(): int
    {
        return match ($this) {
            self::BadRequest => 400,
            self::QuestionTooLong => 413,
            self::TooManyQuestions => 429,
            self::ConversationFull => 409,
            self::BudgetSpent, self::Unavailable => 503,
            self::Declined => 200,
        };
    }
}

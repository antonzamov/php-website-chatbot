<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot;

final class Text
{
    /**
     * Drops the characters nobody can see: control codes, direction overrides,
     * zero-width spaces and the Unicode "tags", which can hide a whole sentence
     * inside a normal one. The two joiners stay, because Persian, Hindi and
     * most emoji need them.
     */
    public static function visible(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');

        return (string) preg_replace('/(?![\n\t\x{200C}\x{200D}])[\p{Cc}\p{Cf}\p{Co}\p{Cn}]/u', '', $text);
    }
}

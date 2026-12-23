<?php

declare(strict_types=1);

// Plays the Claude API. The first part of the path picks the reply:
// /answer/v1/messages sends Fixtures/answer.sse, /529/... an HTTP error.

$scenario = explode('/', $_SERVER['REQUEST_URI'])[1];

file_put_contents((string) getenv('REQUESTS'), json_encode([
    'key' => $_SERVER['HTTP_X_API_KEY'] ?? null,
    'version' => $_SERVER['HTTP_ANTHROPIC_VERSION'] ?? null,
    'body' => file_get_contents('php://input'),
]) . "\n", FILE_APPEND);

if (is_numeric($scenario)) {
    http_response_code((int) $scenario);
    header('Content-Type: application/json');
    echo '{"type":"error","error":{"type":"some_error","message":"Something is wrong"}}';

    return;
}

header('Content-Type: text/event-stream');

// Seven bytes at a time, so that every event and most umlauts get torn apart.
foreach (str_split((string) file_get_contents(__DIR__ . "/../Fixtures/$scenario.sse"), 7) as $piece) {
    echo $piece;
    flush();
}

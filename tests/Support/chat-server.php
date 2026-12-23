<?php

declare(strict_types=1);

// The endpoint with a model that repeats the question. A question that starts
// with "crash" makes it fail in the middle of the answer.

use AntonZamov\Chatbot\Completion;
use AntonZamov\Chatbot\Config;
use AntonZamov\Chatbot\Http\ChatEndpoint;
use AntonZamov\Chatbot\Model;
use AntonZamov\Chatbot\Prompt;

require __DIR__ . '/../../autoload.php';

$model = new class implements Model {
    public function complete(Prompt $prompt, \Closure $onText): Completion
    {
        $question = array_slice($prompt->messages, -1)[0]['content'][1]['text'];
        $onText('You said: ');
        if (str_starts_with($question, 'crash')) {
            throw new \RuntimeException('Secret path /home/anton');
        }
        $onText($question);

        return new Completion([(object) ['type' => 'text', 'text' => 'You said: ' . $question]], 'end_turn');
    }

    public function estimateCost(Prompt $prompt): int
    {
        return 0;
    }

    public function name(): string
    {
        return 'echo';
    }
};

$config = new Config('Example Bikes', '', (string) getenv('DATABASE'), '', questionsPerHour: (int) getenv('LIMIT'));
(new ChatEndpoint($config, $_SERVER, $model))->run();

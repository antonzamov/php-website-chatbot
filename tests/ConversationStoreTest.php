<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests;

use AntonZamov\Chatbot\ConversationStore;
use AntonZamov\Chatbot\Database;
use PHPUnit\Framework\TestCase;

final class ConversationStoreTest extends TestCase
{
    private ConversationStore $store;

    protected function setUp(): void
    {
        $this->store = new ConversationStore(new Database(':memory:'));
    }

    public function testRemembersTheFirstOfTwoSimultaneousAnswers(): void
    {
        $new = $this->store->open(null, 'setup');
        $this->store->append($new, ['question 1'], 'setup');

        $inOneTab = $this->store->open($new->id, 'setup');
        $inTheOther = $this->store->open($new->id, 'setup');
        $this->store->append($inOneTab, ['question 2'], 'setup');
        $this->store->append($inTheOther, ['question 3'], 'setup');

        $saved = $this->store->open($new->id, 'setup');
        self::assertSame(['question 1', 'question 2'], $saved->messages);
        self::assertSame(2, $saved->questions);
    }

    public function testForgetsOldConversations(): void
    {
        $new = $this->store->open(null, 'setup', now: 0);
        $this->store->append($new, ['question'], 'setup', now: 0);

        self::assertSame($new->id, $this->store->open($new->id, 'setup', now: 7199)->id);
        self::assertNotSame($new->id, $this->store->open($new->id, 'setup', now: 7200)->id);
    }

    public function testGivesBackExactlyWhatTheApiSent(): void
    {
        $message = json_decode('{"role":"assistant","content":[{"input":{},"citations":[],"text":"Grüße </b> \u2028","n":1.0}]}');
        $new = $this->store->open(null, 'setup');
        $this->store->append($new, [$message], 'setup');

        self::assertEquals([$message], $this->store->open($new->id, 'setup')->messages);
        self::assertSame(json_encode([$message]), json_encode($this->store->open($new->id, 'setup')->messages));
    }
}

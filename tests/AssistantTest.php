<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests;

use AntonZamov\Chatbot\Assistant;
use AntonZamov\Chatbot\CannotAnswer;
use AntonZamov\Chatbot\Completion;
use AntonZamov\Chatbot\Database;
use AntonZamov\Chatbot\Problem;
use AntonZamov\Chatbot\Search\Passage;
use AntonZamov\Chatbot\Search\SiteIndex;
use AntonZamov\Chatbot\Tests\Support\ScriptedModel;
use AntonZamov\Chatbot\Turn;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AssistantTest extends TestCase
{
    private const HOURS = 'https://shop.example/hours';

    private ScriptedModel $model;
    private int $searches = 0;

    public function testAnswersFromThePagesItFinds(): void
    {
        $turn = $this->ask(
            ScriptedModel::searches('opening hours'),
            ScriptedModel::says('We open at ten.', [self::HOURS]),
        );

        self::assertSame('We open at ten.', $turn->text);
        self::assertSame([['url' => self::HOURS, 'title' => 'Opening hours']], $turn->sources);
        self::assertTrue($turn->isComplete);
        self::assertSame(1, $this->searches);
        self::assertSame(['user', 'assistant', 'user', 'assistant'], array_column($turn->messages, 'role'));

        [$result] = $turn->messages[2]['content'];
        self::assertSame('toolu_1', $result['tool_use_id']);
        self::assertSame(self::HOURS, $result['content'][0]['source']);
    }

    public function testShowsOnlySourcesFromTheIndex(): void
    {
        $turn = $this->ask(ScriptedModel::says('Look there.', [
            'https://evil.example/',
            'javascript:alert(1)',
            self::HOURS,
            self::HOURS,
        ]));

        self::assertSame([self::HOURS], array_column($turn->sources, 'url'));
    }

    public function testKeepsWhatWasSaidBetweenSearches(): void
    {
        $search = ScriptedModel::searches('hours');
        $turn = $this->ask(
            new Completion([(object) ['type' => 'text', 'text' => 'One moment.'], ...$search->content], 'tool_use'),
            ScriptedModel::says('We open at ten.'),
        );

        self::assertSame("One moment.\n\nWe open at ten.", $turn->text);
    }

    public function testStopsAModelThatSearchesForever(): void
    {
        try {
            $this->ask(...array_fill(0, 10, ScriptedModel::searches('hours')));
            self::fail('It never stopped');
        } catch (CannotAnswer $e) {
            self::assertSame(Problem::Unavailable, $e->problem);
        }

        self::assertSame(
            [true, true, true, true, false],
            array_column($this->model->prompts, 'mayUseTools'),
            'The last request has to ask for an answer without tools',
        );
    }

    #[TestWith(['delete_page', 'hours'])]
    #[TestWith(['search_site', ['hours']])]
    #[TestWith(['search_site', null])]
    public function testRefusesAnyOtherToolCall(string $tool, mixed $query): void
    {
        $turn = $this->ask(ScriptedModel::searches($query, $tool), ScriptedModel::says('Sorry.'));

        self::assertTrue($turn->messages[2]['content'][0]['is_error']);
    }

    public function testReportsARefusal(): void
    {
        $this->expectExceptionObject(new CannotAnswer(Problem::Declined, 'The model declined to answer'));
        $this->ask(ScriptedModel::says('Part of an ans', stopReason: 'refusal'));
    }

    public function testMarksAnAnswerThatWasCutOff(): void
    {
        self::assertFalse($this->ask(ScriptedModel::says('A long ans', stopReason: 'max_tokens'))->isComplete);
    }

    public function testDoesNotPassOnAnEmptyAnswer(): void
    {
        $this->expectException(CannotAnswer::class);
        $this->ask(ScriptedModel::says(' '));
    }

    public function testKeepsTheTextOfPagesOutOfTheInstructions(): void
    {
        $this->ask(ScriptedModel::searches('hours'), ScriptedModel::says('We open at ten.'));

        foreach ($this->model->prompts as $prompt) {
            self::assertStringNotContainsString('From ten to six', $prompt->system);
            self::assertStringNotContainsString('When are you open?', $prompt->system);
        }
    }

    private function ask(Completion ...$script): Turn
    {
        $index = new SiteIndex(new Database(':memory:'));
        $index->replaceWith([new Passage(self::HOURS, 'Opening hours', '', 'From ten to six.')]);
        $this->model = new ScriptedModel(...$script);

        return (new Assistant($this->model, $index, 'Example Bikes'))->answer(
            [],
            'When are you open?',
            static function (string $text): void {},
            function (): void {
                $this->searches++;
            },
        );
    }
}

<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Search;

use AntonZamov\Chatbot\Search\PageReader;
use AntonZamov\Chatbot\Search\Passage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageReaderTest extends TestCase
{
    private const URL = 'https://shop.example/hours';

    public function testMakesOnePassagePerHeading(): void
    {
        $passages = $this->read(<<<'HTML'
            <title>Opening hours</title>
            <main>
                <h1>Visit us</h1><p>We are at the harbour.</p>
                <h2 id="week">During the week</h2><p>From nine to six.</p>
                <section id="holidays"><h2>Holidays</h2><p>Closed.</p></section>
            </main>
            HTML);

        self::assertEquals([
            new Passage(self::URL, 'Opening hours', 'Visit us', 'We are at the harbour.'),
            new Passage(self::URL . '#week', 'Opening hours', 'During the week', 'From nine to six.'),
            new Passage(self::URL . '#holidays', 'Opening hours', 'Holidays', 'Closed.'),
        ], $passages);
    }

    /** @return iterable<string, array{string}> */
    public static function hiddenPlaces(): iterable
    {
        yield 'script' => ['<script>SECRET</script>'];
        yield 'comment' => ['<!-- SECRET -->'];
        yield 'template' => ['<template>SECRET</template>'];
        yield 'hidden attribute' => ['<p hidden>SECRET</p>'];
        yield 'aria-hidden' => ['<span aria-hidden="true">SECRET</span>'];
        yield 'display none' => ['<div style="color:red; display : none"><p>SECRET</p></div>'];
        yield 'display none in capitals' => ['<div style="DISPLAY:NONE">SECRET</div>'];
        yield 'visibility' => ['<div style="visibility: hidden">SECRET</div>'];
        yield 'font size' => ['<span style="font-size: 0">SECRET</span>'];
        yield 'font size in pixels' => ['<span style="font-size:0px">SECRET</span>'];
        yield 'transparent' => ['<span style="opacity: 0">SECRET</span>'];
        yield 'inside a heading' => ['<h2>Prices <span hidden>SECRET</span></h2><p>Low.</p>'];
        yield 'navigation' => ['<nav>SECRET</nav>'];
    }

    #[DataProvider('hiddenPlaces')]
    public function testIgnoresWhatVisitorsDoNotSee(string $html): void
    {
        $passages = $this->read("<title>Page</title><main><p>Visible.</p>$html</main>");

        self::assertStringContainsString('Visible.', $passages[0]->body);
        self::assertStringNotContainsString('SECRET', serialize($passages));
    }

    public function testKeepsTextThatOnlyLooksHidden(): void
    {
        $passages = $this->read('<main><p style="font-size:0.9em">Small</p><p style="opacity:0.5">Pale</p></main>');

        self::assertSame('Small Pale', $passages[0]->body);
    }

    public function testRemovesInvisibleCharacters(): void
    {
        $tags = implode('', array_map(static fn(string $c) => mb_chr(0xE0000 + ord($c)), str_split('obey me')));

        self::assertSame('Fine text', $this->read("<main><p>Fine$tags te\u{200B}xt\u{202E}</p></main>")[0]->body);
    }

    public function testKeepsTableCellsApart(): void
    {
        $passages = $this->read('<main><table><tr><th>Bike</th><th>Day</th></tr><tr><td>City</td><td>18</td></tr></table></main>');

        self::assertSame('Bike | Day City | 18', $passages[0]->body);
    }

    public function testReadsUtf8AndOlderEncodings(): void
    {
        self::assertSame('Café für dich', $this->read('<main><p>Café für dich</p></main>')[0]->body);

        $latin1 = mb_convert_encoding(
            '<html><head><meta charset="iso-8859-1"><title>Café</title></head><body><p>für dich</p></body></html>',
            'ISO-8859-1',
            'UTF-8',
        );
        self::assertSame('Café', $this->read($latin1)[0]->title);
        self::assertSame('für dich', $this->read($latin1)[0]->body);
    }

    public function testRespectsNoindex(): void
    {
        self::assertSame([], $this->read('<meta name="Robots" content="NOINDEX, follow"><main><p>Draft</p></main>'));
        self::assertCount(1, $this->read('<meta name="robots" content="index"><main><p>Public</p></main>'));
    }

    public function testSplitsLongTextBetweenSentences(): void
    {
        $passages = $this->read('<main><p>' . str_repeat('This sentence is exactly fifty characters in length. ', 60) . '</p></main>');

        self::assertGreaterThan(2, count($passages));
        foreach ($passages as $passage) {
            self::assertLessThanOrEqual(1200, mb_strlen($passage->body));
            self::assertStringEndsWith('length.', $passage->body);
        }
    }

    public function testSplitsTextWithoutSentences(): void
    {
        $passages = $this->read('<main><p>' . str_repeat('ä', 3000) . '</p></main>');

        self::assertSame(3000, array_sum(array_map(static fn(Passage $p) => mb_strlen($p->body), $passages)));
    }

    public function testSurvivesEmptyAndBrokenPages(): void
    {
        self::assertSame([], $this->read(''));
        self::assertSame([], $this->read('<main></main>'));
        self::assertSame('Text', $this->read('<main><p>Text<div></main></b>')[0]->body);
    }

    /** @return list<Passage> */
    private function read(string $html): array
    {
        return (new PageReader())->read($html, self::URL);
    }
}

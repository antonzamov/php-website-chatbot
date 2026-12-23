<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Search;

use AntonZamov\Chatbot\Database;
use AntonZamov\Chatbot\Search\Passage;
use AntonZamov\Chatbot\Search\SiteIndex;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SiteIndexTest extends TestCase
{
    private SiteIndex $index;

    protected function setUp(): void
    {
        $this->index = new SiteIndex(new Database(':memory:'));
        $this->index->replaceWith([
            new Passage('https://shop.example/rental', 'Rental', '', 'An e-bike costs 39 euros a day.'),
            new Passage('https://shop.example/returns', 'Returns', 'Refunds', 'You can return a bicycle within 14 days.'),
            new Passage('https://shop.example/cafe', 'Café', '', 'We serve coffee and mention the word rental once.'),
        ]);
    }

    public function testPutsMatchesInTheTitleFirst(): void
    {
        self::assertSame(['Rental', 'Café'], $this->titles('rental'));
    }

    public function testFindsOtherFormsOfAWord(): void
    {
        self::assertSame(['Returns'], $this->titles('refund'));
    }

    public function testIgnoresAccentsAndCase(): void
    {
        self::assertSame(['Café'], $this->titles('CAFE'));
    }

    #[TestWith(['rental"'])]
    #[TestWith(['rental AND NOT'])]
    #[TestWith(['NEAR(rental, 5)'])]
    #[TestWith(['title:rental'])]
    #[TestWith(['rental*)'])]
    #[TestWith(['-rental ^'])]
    #[TestWith(["rental' OR 1=1 --"])]
    #[TestWith(["rental\0"])]
    public function testTreatsSearchSyntaxAsWords(string $query): void
    {
        self::assertContains('Rental', $this->titles($query));
    }

    public function testReturnsNothingWithoutWords(): void
    {
        self::assertSame([], $this->titles(''));
        self::assertSame([], $this->titles('"?! ...'));
    }

    public function testDoesNotFillTheResultWithOnePage(): void
    {
        $passages = [new Passage('https://shop.example/other', 'Other', '', 'One bicycle and a lot of other words around it.')];
        for ($i = 0; $i < 10; $i++) {
            $passages[] = new Passage("https://shop.example/bikes#$i", 'Bikes', '', 'bicycle bicycle');
        }
        $this->index->replaceWith($passages);

        self::assertSame(['Bikes', 'Bikes', 'Other'], $this->titles('bicycle'));
    }

    public function testReplacesTheWholeIndex(): void
    {
        $this->index->replaceWith([new Passage('https://shop.example/new', 'New', '', 'Fresh text')]);

        self::assertSame([], $this->titles('rental'));
        self::assertNull($this->index->titleOf('https://shop.example/rental'));
        self::assertSame('New', $this->index->titleOf('https://shop.example/new'));
    }

    /** @return list<string> */
    private function titles(string $query): array
    {
        return array_map(static fn(Passage $p) => $p->title, $this->index->search($query));
    }
}

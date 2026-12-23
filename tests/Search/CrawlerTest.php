<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Tests\Search;

use AntonZamov\Chatbot\Search\Crawler;
use AntonZamov\Chatbot\Search\Passage;
use AntonZamov\Chatbot\Tests\Support\WebServer;
use PHPUnit\Framework\TestCase;

final class CrawlerTest extends TestCase
{
    /** @var list<string> */
    private array $fetched = [];

    public function testReadsThePagesOfTheSitemap(): void
    {
        $urls = $this->crawl([
            'https://shop.example/sitemap.xml' => $this->sitemap('https://shop.example/a', 'https://shop.example/b'),
            'https://shop.example/a' => '<main>First</main>',
            'https://shop.example/b' => '<main>Second</main>',
        ]);

        self::assertSame(['https://shop.example/a', 'https://shop.example/b'], $urls);
    }

    public function testFollowsAListOfSitemapsOnlyOnce(): void
    {
        $urls = $this->crawl([
            'https://shop.example/sitemap.xml' => '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
                <sitemap><loc>https://shop.example/pages.xml</loc></sitemap>
                <sitemap><loc>https://shop.example/sitemap.xml</loc></sitemap></sitemapindex>',
            'https://shop.example/pages.xml' => $this->sitemap('https://shop.example/a'),
            'https://shop.example/a' => '<main>First</main>',
        ]);

        self::assertSame(['https://shop.example/a'], $urls);
    }

    public function testStaysOnTheHostOfTheSitemap(): void
    {
        $this->crawl([
            'https://shop.example/sitemap.xml' => $this->sitemap(
                'https://other.example/',
                'http://169.254.169.254/latest/meta-data/',
                'file:///etc/passwd',
                'https://shop.example@evil.example/',
                'https://shop.example.evil.example/',
            ),
        ]);

        self::assertSame(['https://shop.example/sitemap.xml'], $this->fetched);
    }

    public function testStopsAtTheLimitAndSkipsMissingPages(): void
    {
        $urls = $this->crawl([
            'https://shop.example/sitemap.xml' => $this->sitemap(
                'https://shop.example/gone',
                'https://shop.example/a',
                'https://shop.example/b',
            ),
            'https://shop.example/a' => '<main>First</main>',
            'https://shop.example/b' => '<main>Second</main>',
        ], maxPages: 2);

        self::assertSame(['https://shop.example/a'], $urls);
    }

    public function testDownloadsOverHttp(): void
    {
        $log = [];
        $server = new WebServer(__DIR__ . '/../Support/small-site.php');
        $crawler = new Crawler(report: static function (string $line) use (&$log): void {
            $log[] = $line;
        });

        $passages = iterator_to_array($crawler->crawl($server->url . '/sitemap.xml'), false);

        self::assertEquals([new Passage($server->url . '/page', 'Page', '', 'Hello')], $passages);
        self::assertStringContainsString('/moved (HTTP 302)', $log[1]);
        self::assertStringContainsString('/missing (HTTP 404)', $log[3]);
        self::assertStringContainsString('/huge', $log[5]);
        self::assertStringStartsWith('skip', $log[5]);
    }

    public function testDoesNotExpandXmlEntities(): void
    {
        $file = str_replace('\\', '/', __FILE__);

        self::assertSame([], $this->crawl([
            'https://shop.example/sitemap.xml' => "<!DOCTYPE x [<!ENTITY e SYSTEM \"file:///$file\">]>
                <urlset><url><loc>https://shop.example/&e;</loc></url></urlset>",
        ]));
        foreach ($this->fetched as $url) {
            self::assertStringNotContainsString('CrawlerTest', $url);
        }
    }

    /**
     * @param array<string, string> $web
     *
     * @return list<string>
     */
    private function crawl(array $web, int $maxPages = 100): array
    {
        $crawler = new Crawler(maxPages: $maxPages, fetch: function (string $url) use ($web): ?string {
            $this->fetched[] = $url;

            return $web[$url] ?? null;
        });

        return array_map(
            static fn(Passage $p) => $p->url,
            iterator_to_array($crawler->crawl('https://shop.example/sitemap.xml'), false),
        );
    }

    private function sitemap(string ...$urls): string
    {
        return '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'
            . implode("</loc></url>\n<url><loc> ", $urls) . ' </loc></url></urlset>';
    }
}

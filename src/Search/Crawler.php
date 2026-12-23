<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Search;

/** Reads the pages which the site itself lists in its sitemap, and no others. */
final class Crawler
{
    private const MAX_BYTES = 3_000_000;

    /** @var \Closure(string): ?string */
    private readonly \Closure $fetch;

    /**
     * @param (\Closure(string): ?string)|null $fetch  returns the body of a page, or null if it cannot be used
     * @param (\Closure(string): void)|null    $report told about every page, for the command line
     */
    public function __construct(
        private readonly PageReader $reader = new PageReader(),
        private readonly int $maxPages = 500,
        ?\Closure $fetch = null,
        private readonly ?\Closure $report = null,
    ) {
        $this->fetch = $fetch ?? $this->download(...);
    }

    /** @return \Generator<Passage> */
    public function crawl(string $sitemap): \Generator
    {
        foreach ($this->addresses($sitemap) as $url) {
            $html = ($this->fetch)($url);
            $passages = $html === null ? [] : $this->reader->read($html, $url);
            $this->say(sprintf('%4d  %s', count($passages), $url));

            yield from $passages;
        }
    }

    /** @return list<string> */
    private function addresses(string $sitemap): array
    {
        $host = parse_url($sitemap, PHP_URL_HOST);
        $sitemaps = [$sitemap];
        $seen = [$sitemap => true];
        $pages = [];

        while ($sitemaps !== [] && count($pages) < $this->maxPages) {
            $xml = ($this->fetch)(array_shift($sitemaps));
            $document = new \DOMDocument();
            if ($xml === null || $xml === '' || !@$document->loadXML($xml, LIBXML_NONET)) {
                continue;
            }

            $isList = $document->documentElement?->localName === 'sitemapindex';
            foreach ($document->getElementsByTagNameNS('*', 'loc') as $loc) {
                $url = trim($loc->textContent);
                if (isset($seen[$url]) || !$this->isOnHost($url, $host)) {
                    continue;
                }
                $seen[$url] = true;
                if ($isList) {
                    $sitemaps[] = $url;
                } else {
                    $pages[] = $url;
                }
            }
        }

        return array_slice($pages, 0, $this->maxPages);
    }

    private function isOnHost(string $url, mixed $host): bool
    {
        return parse_url($url, PHP_URL_HOST) === $host
            && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true);
    }

    private function download(string $url): ?string
    {
        $body = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            // A sitemap should list final addresses. Following redirects could
            // lead us to another host, or to an address inside the own network.
            CURLOPT_FOLLOWLOCATION => false,
            // PHP for Windows comes without root certificates, so take those of the system.
            CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'php-website-chatbot',
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
                $body .= $chunk;

                return strlen($body) > self::MAX_BYTES ? -1 : strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        if ($ok === false || $status !== 200) {
            $this->say(sprintf('skip  %s (%s)', $url, $ok === false ? curl_error($curl) : 'HTTP ' . $status));

            return null;
        }

        return $body;
    }

    private function say(string $line): void
    {
        if ($this->report !== null) {
            ($this->report)($line);
        }
    }
}

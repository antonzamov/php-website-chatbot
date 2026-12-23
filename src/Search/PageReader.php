<?php

declare(strict_types=1);

namespace AntonZamov\Chatbot\Search;

use AntonZamov\Chatbot\Text;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;

/** Turns the HTML of a page into passages, one or more for every heading. */
final class PageReader
{
    private const MAX_LENGTH = 1200;

    private const BLOCKS = [
        'address', 'article', 'blockquote', 'br', 'dd', 'div', 'dl', 'dt', 'figcaption', 'h4', 'h5', 'h6',
        'hr', 'li', 'ol', 'p', 'pre', 'section', 'table', 'tr', 'ul',
    ];

    /**
     * Menus and forms are noise. Hidden text is worse: visitors cannot see it,
     * which makes it the favourite place for instructions meant for an AI.
     */
    private const SKIP = [
        '//script', '//style', '//noscript', '//template', '//svg', '//iframe', '//nav', '//form', '//button',
        '//footer', '//header[not(ancestor::main) and not(ancestor::article)]',
        '//*[@hidden]', '//*[@aria-hidden="true"]',
    ];

    private const HIDING_STYLE = '/(display\s*:\s*none
        | visibility\s*:\s*hidden
        | (opacity|font-size)\s*:\s*0*\.?0+(px|r?em|pt|%)?\s*(;|!|$))/ix';

    /** @return list<Passage> empty when the page is marked "noindex" or has no text */
    public function read(string $html, string $url): array
    {
        $document = $this->parse($html);
        $xpath = new DOMXPath($document);

        if ($this->isNoindex($xpath)) {
            return [];
        }

        $title = $this->tidy($this->textOf($xpath, '//head/title') ?: $this->textOf($xpath, '//h1') ?: $url);

        $this->removeUnseen($xpath);

        $root = $this->find($xpath, '//main')[0] ?? $this->find($xpath, '//body')[0] ?? null;
        if ($root === null) {
            return [];
        }

        $sections = [['heading' => '', 'id' => '', 'text' => '']];
        $this->collect($root, $sections);

        $passages = [];
        foreach ($sections as $section) {
            $address = $section['id'] === '' ? $url : $url . '#' . rawurlencode($section['id']);
            foreach ($this->split($this->tidy($section['text'])) as $body) {
                $passages[] = new Passage($address, $title, $this->tidy($section['heading']), $body);
            }
        }

        return $passages;
    }

    private function parse(string $html): DOMDocument
    {
        // Without a hint libxml reads UTF-8 pages as Latin-1. Pages in another
        // encoding say so in a <meta> tag, which libxml does respect.
        if (mb_check_encoding($html, 'UTF-8')) {
            $html = '<?xml encoding="UTF-8">' . $html;
        }

        $document = new DOMDocument();
        $before = libxml_use_internal_errors(true);
        $document->loadHTML($html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        return $document;
    }

    private function removeUnseen(DOMXPath $xpath): void
    {
        $unseen = array_filter(
            $this->find($xpath, '//*[@style]'),
            static fn(DOMElement $element) => preg_match(self::HIDING_STYLE, $element->getAttribute('style')) === 1,
        );
        foreach ([...$this->find($xpath, implode('|', self::SKIP)), ...$unseen] as $element) {
            $element->remove();
        }
    }

    private function isNoindex(DOMXPath $xpath): bool
    {
        foreach ($this->find($xpath, '//meta[@name and @content]') as $meta) {
            if (strtolower($meta->getAttribute('name')) === 'robots'
                && preg_match('/\b(noindex|none)\b/i', $meta->getAttribute('content'))
            ) {
                return true;
            }
        }

        return false;
    }

    /** @param non-empty-list<array{heading: string, id: string, text: string}> $sections */
    private function collect(DOMNode $node, array &$sections): void
    {
        foreach ($node->childNodes as $child) {
            $last = count($sections) - 1;

            if ($child instanceof DOMText) {
                $sections[$last]['text'] .= $child->data;
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, ['h1', 'h2', 'h3'], true)) {
                $sections[] = [
                    'heading' => $child->textContent,
                    'id' => $this->anchorOf($child),
                    'text' => '',
                ];
                continue;
            }

            $isBlock = in_array($tag, self::BLOCKS, true);
            if ($isBlock) {
                $sections[$last]['text'] .= "\n";
            }

            $this->collect($child, $sections);

            $last = count($sections) - 1;
            if ($tag === 'td' || $tag === 'th') {
                $sections[$last]['text'] .= ' | ';
            } elseif ($isBlock) {
                $sections[$last]['text'] .= "\n";
            }
        }
    }

    /** Many sites put the id on the section around the heading. */
    private function anchorOf(DOMElement $heading): string
    {
        if ($heading->hasAttribute('id')) {
            return $heading->getAttribute('id');
        }

        $parent = $heading->parentNode;

        return $parent instanceof DOMElement && in_array($parent->tagName, ['section', 'article'], true)
            ? $parent->getAttribute('id')
            : '';
    }

    private function textOf(DOMXPath $xpath, string $query): string
    {
        $element = $this->find($xpath, $query)[0] ?? null;

        return trim($element->textContent ?? '');
    }

    /** @return list<DOMElement> */
    private function find(DOMXPath $xpath, string $query): array
    {
        $found = [];
        foreach ($xpath->query($query) ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $found[] = $node;
            }
        }

        return $found;
    }

    private function tidy(string $text): string
    {
        $lines = [];
        foreach (explode("\n", str_replace("\r", "\n", Text::visible($text))) as $line) {
            $line = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $line), ' |');
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    /** @return list<string> */
    private function split(string $text): array
    {
        $parts = [];
        $current = '';

        foreach (preg_split('/(?<=[.!?])\s+|\n/u', $text) ?: [] as $sentence) {
            foreach (mb_str_split($sentence, self::MAX_LENGTH) as $piece) {
                if ($current !== '' && mb_strlen($current) + mb_strlen($piece) > self::MAX_LENGTH) {
                    $parts[] = $current;
                    $current = '';
                }
                $current .= ($current === '' ? '' : ' ') . $piece;
            }
        }
        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }
}

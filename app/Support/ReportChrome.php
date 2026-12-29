<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class ReportChrome
{
    public const TOKEN_NAMES = 'generated_date_time|generated_date|site_coordinates|site_name|site_id|cover_title|po_number|contractor_logo|client_logo|completed|started|pages|scope|page|task|client|title';

    /**
     * @var list<string>
     */
    private const ALLOWED_TAGS = ['p', 'strong', 'em', 'u', 'span', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'colgroup', 'col', 'hr', 'h1', 'h2', 'h3', 'ul', 'ol', 'li'];

    /**
     * @param  array<string, mixed>  $values
     */
    public static function html(string $stored, array $values = []): string
    {
        $document = new DOMDocument;
        $wrapped = '<?xml encoding="UTF-8"><div>'.self::toEditorHtml($stored).'</div>';
        $document->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        $source = $document->documentElement;
        if (! $source instanceof DOMElement) {
            return '';
        }

        $clean = $document->createElement('div');
        self::appendSanitized($source, $clean, $values, $document);

        $html = '';
        foreach ($clean->childNodes as $child) {
            $html .= $document->saveHTML($child);
        }

        return $html;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function visible(string $stored, array $values = []): bool
    {
        $html = self::html($stored, $values);
        if (str_contains($html, '<img') || str_contains($html, '<table') || str_contains($html, '<hr')) {
            return true;
        }

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== '';
    }

    public static function toEditorHtml(string $stored): string
    {
        $raw = $stored;
        if (trim($raw) === '') {
            return '<p></p>';
        }

        if (self::isEditorHtml($raw)) {
            return self::replaceBraceTokens($raw);
        }

        return collect(preg_split("/\n/", $raw) ?: [])
            ->map(fn (string $line): string => '<p>'.self::replaceBraceTokens(e($line)).'</p>')
            ->implode('');
    }

    private static function isEditorHtml(string $text): bool
    {
        return preg_match('/^\s*<(p|table|h[1-3]|ul|ol|hr)[\s>]/i', $text) === 1 || str_contains($text, 'data-report-token');
    }

    private static function replaceBraceTokens(string $text): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*('.self::TOKEN_NAMES.')\s*\}\}/i',
            fn (array $match): string => '<span data-report-token="'.strtolower($match[1]).'"></span>',
            $text,
        );
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function appendSanitized(DOMNode $source, DOMNode $target, array $values, DOMDocument $document): void
    {
        foreach ($source->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                $target->appendChild($document->createTextNode($node->textContent ?? ''));

                continue;
            }

            if (! $node instanceof DOMElement) {
                continue;
            }

            $token = $node->getAttribute('data-report-token');
            if ($token !== '' && preg_match('/^('.self::TOKEN_NAMES.')$/i', $token) === 1) {
                self::appendToken($target, strtolower($token), $values, $document, $node);

                continue;
            }

            $tag = strtolower($node->tagName);
            if (in_array($tag, ['script', 'style'], true)) {
                continue;
            }

            if (in_array($tag, ['br', 'hr'], true)) {
                $target->appendChild($document->createElement($tag));

                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                self::appendSanitized($node, $target, $values, $document);

                continue;
            }

            $next = $document->createElement($tag);
            self::applyChromeStyle($node, $next);

            if ($tag === 'table') {
                $next->setAttribute('class', 'report-chrome-table');
                $next->setAttribute('data-borders', $node->getAttribute('data-borders') === 'off' ? 'off' : 'on');
            }

            if (in_array($tag, ['td', 'th'], true)) {
                self::copySpan($node, $next, 'colspan');
                self::copySpan($node, $next, 'rowspan');
            }

            if ($tag === 'col') {
                $span = (int) $node->getAttribute('span');
                if ($span > 0 && $span < 20) {
                    $next->setAttribute('span', (string) $span);
                }
            }

            self::appendSanitized($node, $next, $values, $document);
            if ($tag === 'p' && trim($next->textContent ?? '') === '' && $next->getElementsByTagName('*')->length === 0) {
                $next->appendChild($document->createTextNode("\u{00A0}"));
            }
            $target->appendChild($next);
        }
    }

    private static function applyChromeStyle(DOMElement $source, DOMElement $target): void
    {
        $tag = strtolower($source->tagName);
        $align = self::styleValue($source, 'text-align') ?: strtolower($source->getAttribute('align'));
        if (in_array($tag, ['p', 'h1', 'h2', 'h3', 'td', 'th'], true) && in_array($align, ['left', 'center', 'right'], true)) {
            $target->setAttribute('style', 'text-align: '.$align);
        }

        if ($tag === 'span') {
            $size = self::styleValue($source, 'font-size');
            if (in_array($size, ['0.875rem', '1rem', '1.125rem', '1.25rem', '1.5rem'], true)) {
                $target->setAttribute('style', 'font-size: '.$size);
            }
        }
    }

    private static function copySpan(DOMElement $source, DOMElement $target, string $name): void
    {
        $value = (int) $source->getAttribute($name);
        if ($value > 1 && $value < 20) {
            $target->setAttribute($name, (string) $value);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function appendToken(DOMNode $target, string $key, array $values, DOMDocument $document, ?DOMElement $source = null): void
    {
        if (str_ends_with($key, '_logo')) {
            $url = self::safeLogoUrl($values[$key] ?? '');
            if ($url !== '') {
                $image = $document->createElement('img');
                $image->setAttribute('src', $url);
                $image->setAttribute('alt', $key === 'contractor_logo' ? 'Contractor logo' : 'Client logo');
                $image->setAttribute('class', 'report-chrome-logo');
                $target->appendChild($image);

                return;
            }

            $missing = $document->createElement('span');
            $missing->setAttribute('class', 'report-chrome-logo-missing');
            $missing->appendChild($document->createTextNode($key === 'contractor_logo' ? 'Contractor logo' : 'Client logo'));
            $target->appendChild($missing);

            return;
        }

        $value = $values[$key] ?? '';
        $text = $document->createTextNode(is_scalar($value) || $value === null ? (string) $value : '');
        $size = $source instanceof DOMElement ? self::styleValue($source, 'font-size') : '';

        if (in_array($size, ['0.875rem', '1rem', '1.125rem', '1.25rem', '1.5rem'], true)) {
            $span = $document->createElement('span');
            $span->setAttribute('style', 'font-size: '.$size);
            $span->appendChild($text);
            $target->appendChild($span);

            return;
        }

        $target->appendChild($text);
    }

    private static function safeLogoUrl(mixed $value): string
    {
        $url = trim((string) $value);
        if (str_starts_with($url, 'https://') || str_starts_with($url, 'http://') || str_starts_with($url, '/') || str_starts_with($url, 'data:image/')) {
            return $url;
        }

        return '';
    }

    private static function styleValue(DOMElement $element, string $property): string
    {
        $style = $element->getAttribute('style');
        if ($style === '') {
            return '';
        }

        foreach (explode(';', $style) as $part) {
            [$name, $value] = array_pad(explode(':', $part, 2), 2, '');
            if (strtolower(trim($name)) === $property) {
                return trim($value);
            }
        }

        return '';
    }
}

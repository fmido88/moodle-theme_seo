<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace theme_seo\analysis;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * A page as a search engine gets it: its head (title, meta tags, canonical, structured data)
 * and its main content (text, headings, images, links).
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page {
    /** @var string the requested url */
    public string $url = '';

    /** @var string the url reached after redirects */
    public string $finalurl = '';

    /** @var int http status code */
    public int $code = 0;

    /** @var string The error of the request, if it failed. */
    public string $error = '';

    /** @var string language of the page (html lang attribute) */
    public string $lang = '';

    /** @var string text direction, ltr or rtl */
    public string $dir = 'ltr';

    /** @var string */
    public string $title = '';

    /** @var string */
    public string $description = '';

    /** @var string[] the keywords meta, the first is the focus keyword */
    public array $keywords = [];

    /** @var string content of the robots meta */
    public string $robots = '';

    /** @var string content of robots meta tags found in the body, from pasted html for example */
    public string $bodyrobots = '';

    /** @var string */
    public string $canonical = '';

    /** @var array<string, string> Open Graph and Twitter properties */
    public array $social = [];

    /** @var string[] hreflang codes */
    public array $hreflangs = [];

    /** @var string[] schema.org types found in the JSON-LD scripts */
    public array $schematypes = [];

    /** @var int number of JSON-LD scripts that are not valid JSON */
    public int $invalidschemas = 0;

    /** @var string plain text of the main content */
    public string $text = '';

    /** @var string[] paragraphs of the main content */
    public array $paragraphs = [];

    /** @var array<int, string[]> level => headings of the whole page */
    public array $headings = [1 => [], 2 => [], 3 => [], 4 => [], 5 => [], 6 => []];

    /** @var array[] images of the main content: src, alt */
    public array $images = [];

    /** @var array[] links of the main content: href, text, internal */
    public array $links = [];

    /** @var int size of the html in bytes */
    public int $size = 0;

    /** @var float seconds to get the page */
    public float $time = 0;

    /**
     * Parse the html of a page.
     *
     * @param string $html
     * @param string $url the requested url
     * @param string $finalurl the url reached after redirects, default the requested one
     * @return self
     */
    public static function from_html(string $html, string $url, string $finalurl = ''): self {
        $page = new self();
        $page->url = $url;
        $page->finalurl = $finalurl ?: $url;
        $page->size = \strlen($html);

        if (trim($html) === '') {
            return $page;
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // The xml declaration makes DOMDocument read the html as utf-8.
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($doc);

        $page->read_head($xpath);
        $page->read_content($xpath);
        return $page;
    }

    /**
     * Read the head of the page.
     *
     * @param DOMXPath $xpath
     * @return void
     */
    protected function read_head(DOMXPath $xpath): void {
        $html = $xpath->query('//html')->item(0);
        if ($html instanceof DOMElement) {
            $this->lang = trim($html->getAttribute('lang'));
            $this->dir = strtolower(trim($html->getAttribute('dir'))) === 'rtl' ? 'rtl' : 'ltr';
        }

        $this->title = self::clean($xpath->evaluate('string(//head/title)'));

        foreach ($xpath->query('//meta[@name or @property]') as $meta) {
            /** @var DOMElement $meta */
            $name = strtolower(trim($meta->getAttribute('name') ?: $meta->getAttribute('property')));
            $content = self::clean($meta->getAttribute('content'));
            if ($name === 'description' && $this->description === '') {
                $this->description = $content;
            } else if ($name === 'keywords' && empty($this->keywords)) {
                $this->keywords = array_values(array_filter(array_map('trim', explode(',', $content)), 'strlen'));
            } else if ($name === 'robots') {
                // Search engines add up all the robots tags of the head; a tag in the body is not a directive.
                $inhead = $xpath->query('ancestor::head', $meta)->length > 0;
                $property = $inhead ? 'robots' : 'bodyrobots';
                $this->$property = ltrim($this->$property . ', ' . strtolower($content), ', ');
            } else if (str_starts_with($name, 'og:') || str_starts_with($name, 'twitter:')) {
                $this->social[$name] = $this->social[$name] ?? $content;
            }
        }

        $this->canonical = trim($xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
        foreach ($xpath->query('//link[@rel="alternate"][@hreflang]') as $link) {
            /** @var DOMElement $link */
            $this->hreflangs[] = $link->getAttribute('hreflang');
        }

        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            $data = json_decode($script->textContent, true);
            if (!\is_array($data)) {
                $this->invalidschemas++;
                continue;
            }
            $this->collect_schema_types($data);
        }
        $this->schematypes = array_values(array_unique($this->schematypes));
    }

    /**
     * Collect the @type values of a JSON-LD document.
     *
     * @param array $data
     * @return void
     */
    protected function collect_schema_types(array $data): void {
        if (isset($data['@type'])) {
            foreach ((array)$data['@type'] as $type) {
                if (\is_string($type)) {
                    $this->schematypes[] = $type;
                }
            }
        }
        foreach ($data as $value) {
            if (\is_array($value)) {
                $this->collect_schema_types($value);
            }
        }
    }

    /**
     * Read the main content of the page.
     *
     * @param DOMXPath $xpath
     * @return void
     */
    protected function read_content(DOMXPath $xpath): void {
        for ($level = 1; $level <= 6; $level++) {
            foreach ($xpath->query("//body//h{$level}") as $heading) {
                $text = self::clean($heading->textContent);
                if ($text !== '') {
                    $this->headings[$level][] = $text;
                }
            }
        }

        // The main region of Moodle, else the body.
        $main = $xpath->query('//*[@id="region-main"]')->item(0)
            ?? $xpath->query('//*[@role="main"]')->item(0)
            ?? $xpath->query('//main')->item(0)
            ?? $xpath->query('//body')->item(0);
        if (!$main) {
            return;
        }

        // Scripts, styles and hidden helpers are not content.
        foreach (iterator_to_array($xpath->query('.//script|.//style|.//noscript|.//template|.//*[contains(concat(" ", @class, " "), " sr-only ")]'
                . '|.//*[contains(concat(" ", @class, " "), " visually-hidden ")]', $main)) as $node) {
            $node->parentNode?->removeChild($node);
        }

        foreach ($xpath->query('.//p|.//li|.//td|.//blockquote', $main) as $node) {
            $text = self::clean($node->textContent);
            if ($text !== '' && $node->nodeName === 'p') {
                $this->paragraphs[] = $text;
            }
        }

        foreach ($xpath->query('.//img', $main) as $img) {
            /** @var DOMElement $img */
            $this->images[] = [
                'src' => $this->absolute($img->getAttribute('src')),
                'alt' => $img->hasAttribute('alt') ? self::clean($img->getAttribute('alt')) : null,
            ];
        }

        $host = parse_url($this->finalurl, PHP_URL_HOST);
        foreach ($xpath->query('.//a[@href]', $main) as $a) {
            /** @var DOMElement $a */
            $href = trim($a->getAttribute('href'));
            if ($href === '' || $href === '#' || preg_match('/^(javascript|mailto|tel):/i', $href)) {
                continue;
            }
            // In-page anchors stay relative: the link checker looks for their target in the page.
            $absolute = str_starts_with($href, '#') ? $href : $this->absolute($href);
            $text = self::clean($a->textContent) ?: self::clean($a->getAttribute('aria-label') ?: $a->getAttribute('title'));
            if ($text === '') {
                foreach ($a->getElementsByTagName('img') as $img) {
                    $text = self::clean($img->getAttribute('alt'));
                    break;
                }
            }
            $this->links[] = [
                'href'     => $absolute,
                'text'     => $text,
                'internal' => str_starts_with($absolute, '#') || parse_url($absolute, PHP_URL_HOST) === $host,
            ];
        }

        // Block elements end with a space so that their words do not stick together.
        $text = '';
        $this->collect_text($main, $text);
        $this->text = self::clean($text);
    }

    /**
     * Collect the text of a node, with a separator after block elements.
     *
     * @param \DOMNode $node
     * @param string $text
     * @return void
     */
    protected function collect_text(\DOMNode $node, string &$text): void {
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text .= $child->textContent;
            } else if ($child->nodeType === XML_ELEMENT_NODE) {
                $this->collect_text($child, $text);
                if (preg_match('/^(p|div|li|td|th|tr|h[1-6]|br|section|article|header|footer|ul|ol|table|blockquote)$/', $child->nodeName)) {
                    $text .= "\n";
                }
            }
        }
    }

    /**
     * The absolute form of a url of the page.
     *
     * @param string $href
     * @return string
     */
    protected function absolute(string $href): string {
        $href = trim($href);
        if ($href === '' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $href)) {
            return $href;
        }
        $base = parse_url($this->finalurl);
        if (!isset($base['scheme'], $base['host'])) {
            return $href;
        }
        $root = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
        if (str_starts_with($href, '//')) {
            return $base['scheme'] . ':' . $href;
        }
        if (str_starts_with($href, '/')) {
            return $root . $href;
        }
        $path = $base['path'] ?? '/';
        $dir = substr($path, 0, strrpos($path, '/') + 1);
        return $root . $dir . $href;
    }

    /**
     * Text without extra spaces.
     *
     * @param string $text
     * @return string
     */
    protected static function clean(string $text): string {
        return trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', preg_replace('/\s*\n\s*/u', "\n", $text)));
    }

    /**
     * The focus keyword: the first keyword of the page.
     * @return string
     */
    public function get_focus_keyword(): string {
        return $this->keywords[0] ?? '';
    }

    /**
     * Whether the robots meta forbids indexing.
     * @return bool
     */
    public function is_noindex(): bool {
        return str_contains($this->robots, 'noindex') || str_contains($this->robots, 'none');
    }

    /**
     * Number of words of the main content.
     * @return int
     */
    public function count_words(): int {
        return text::count_words($this->text);
    }

    /**
     * Export for the client and the stored analysis.
     * @return array
     */
    public function to_array(): array {
        return [
            'url'         => $this->url,
            'finalurl'    => $this->finalurl,
            'code'        => $this->code,
            'lang'        => $this->lang,
            'dir'         => $this->dir,
            'title'       => $this->title,
            'description' => $this->description,
            'keywords'    => $this->keywords,
            'robots'      => $this->robots,
            'bodyrobots'  => $this->bodyrobots,
            'canonical'   => $this->canonical,
            'social'      => $this->social,
            'wordcount'   => $this->count_words(),
            'size'        => $this->size,
            'time'        => round($this->time, 3),
        ];
    }
}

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

namespace theme_seo;

use core_text;
use core_useragent;
use curl;
use moodle_url;

/**
 * Class utils
 *
 * @package    theme_seo
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class utils {

    /**
     * Clean text, Strip tags and links and escape html characters for a text content.
     *
     * @param ?string $text
     * @param string $type
     * @param int $textformat -1 means that the text already formatted just strip tags and minify the text.
     * @return string
     */
    public static function format_text_for_meta(?string $text, string $type = 'text', int $textformat = -1) {
        if ($text === null) {
            return '';
        }

        if ($textformat >= 0 || !\in_array($type, ['string', 'text'])) {
            $text = match($type) {
                'text'   => format_text($text, $textformat),
                'html'   => format_text($text, FORMAT_HTML),
                'string' => format_string($text),
                default  => $text,
            };
        }

        if ($text === null) {
            return '';
        }

        // Formatted texts already have entities (&amp;): decode them so the text is escaped once.
        $text = s(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        // Minify text.
        // Keep the case: search results and shared links show the description as written.
        $text = self::minify_text($text, false);

        return $text;
    }

    /**
     * Remove the shortcodes that filters render as forms ([registration id=5] of filter_registration),
     * before formatting a text that is only read as plain text.
     *
     * @param string $text
     * @return string
     */
    public static function strip_form_shortcodes(string $text): string {
        return preg_replace('/\[\s?registration\s+id\s?=\s?\d*\s?\]/i', '', $text);
    }

    /**
     * Shorten some text to certain length of characters and make sure to
     * not cut through a word.
     * @param string $text
     * @param int $round
     * @return string
     */
    public static function shorten_text(string $text, int $round = 70) {
        $text = self::minify_text($text, false);
        $words = explode(' ', $text);
        $result = '';
        $count = 0;
        foreach ($words as $word) {
            $result .= " $word";
            $count += core_text::strlen($word) + 1;
            if ($count >= $round + 1) {
                break;
            }
        }
        return trim($result);
    }

    /**
     * Minify the given text by removing new lines and extra spaces.
     * @param string $text
     * @param bool $lower convert to lowercase.
     * @return string
     */
    public static function minify_text(string $text, bool $lower = true): string {
        $text = fix_utf8($text);
        if ($lower) {
            $text = core_text::strtolower($text);
        }

        do {
            $length = core_text::strlen($text);
            $text = trim($text);
            // Replacing tab, new lines, double spaces... with single space.
            $text = str_replace(['  ', "\n", "\r", "\t", "\v", "\x00"], " ", $text);
            $newlength = core_text::strlen($text);
        } while ($length > $newlength);

        return $text;
    }

    /**
     * Format strings to be suitable for being add inside meta tags.
     * @param ?string $text
     * @return string
     */
    public static function format_string(?string $text) {
        return self::format_text_for_meta($text, 'string', 0);
    }

    /**
     * Get the page url path.
     * @return string
     */
    public static function get_page_url_path() {
        global $PAGE;
        if ($PAGE->has_set_url()) {
            return $PAGE->url->get_path();
        }
        return (new moodle_url(qualified_me()))->get_path();
    }

    /**
     * Extract the relative path for a given url.
     * @param string|moodle_url $url
     * @return string
     */
    public static function extract_url_path(string|moodle_url $url) {
        $path = (new moodle_url($url))->get_path(true);
        $homeurlpath = (new moodle_url('/'))->get_path(false);

        $path = trim($path, '/');
        $homeurlpath = trim($homeurlpath, '/');

        $path = "/$path";
        $homeurlpath = "/$homeurlpath";

        if (\strlen($homeurlpath) > 1) {
            // Only get the relative url path.
            if (strpos($path, $homeurlpath) === 0) {
                $path = substr($path, \strlen($homeurlpath));
                if (empty($path)) {
                    $path = "/"; // Only happen in home page.
                }
            }
        }

        if (str_ends_with($path, '/index.php')) {
            $path = substr($path, 0, -10);
        }

        return $path;
    }

    /**
     * Get url from page path.
     * @param string $path
     * @param array|string|null $params
     * @return moodle_url
     */
    public static function get_url_from_path(string $path, array|string|null $params = null) {

        if ($params !== null && \is_string($params)) {
            $decoded = @json_decode($params, true);
            if (\is_array($decoded)) {
                $params = $decoded;
            } else if (strpos($params, '=') !== false) {
                if (!str_starts_with($params, '?')) {
                    $params = "?{$params}";
                }
                $path .= $params;
                $params = null;
            } else {
                $params = [];
            }
        }

        return new moodle_url($path, $params);
    }

    /**
     * Normalise url parameters so that two urls with the same parameters compare equal:
     * keys sorted, values as strings, array values dropped.
     *
     * @param array $params
     * @return array
     */
    public static function normalise_params(array $params): array {
        $normalised = [];
        foreach ($params as $key => $value) {
            if (\is_array($value) || \is_object($value) || $value === null) {
                continue;
            }
            $normalised[(string)$key] = (string)$value;
        }
        ksort($normalised, SORT_STRING);
        return $normalised;
    }

    /**
     * Decode the stored page_params of a theme_seo record.
     *
     * @param ?string $json
     * @return array
     */
    public static function decode_record_params(?string $json): array {
        if ($json === null || trim($json) === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        return \is_array($decoded) ? self::normalise_params($decoded) : [];
    }

    /**
     * Find the theme_seo record that applies to a url among the records of its path.
     *
     * A record applies when all its stored parameters are present with the same values in the url.
     * The most specific record (most parameters) wins, a record without parameters is the fallback.
     * With $exact only a record with exactly the url parameters is returned (used when editing).
     *
     * @param \stdClass[] $records records having the same page_path
     * @param array $urlparams the url parameters
     * @param bool $exact
     * @return ?\stdClass
     */
    public static function match_record(array $records, array $urlparams, bool $exact = false): ?\stdClass {
        $urlparams = self::normalise_params($urlparams);
        $best = null;
        $bestcount = -1;
        foreach ($records as $record) {
            $params = self::decode_record_params($record->page_params ?? null);
            if ($exact) {
                if ($params == $urlparams) {
                    return $record;
                }
                continue;
            }
            if (array_intersect_assoc($params, $urlparams) != $params) {
                continue;
            }
            if (\count($params) > $bestcount) {
                $best = $record;
                $bestcount = \count($params);
            }
        }
        return $best;
    }

    /**
     * Validate a certain link is accessible.
     * @param string|moodle_url $url
     * @return bool
     */
    public static function validate_link(string|moodle_url $url): bool {
        if ($url instanceof moodle_url) {
            $url = $url->out(false);
        }
        return self::check_link($url)['valid'];
    }

    /** Link status: the link works. */
    public const LINK_OK = 'ok';
    /** Link status: the link works after one or more redirects. */
    public const LINK_REDIRECT = 'redirect';
    /** Link status: an internal link that ends on the login page. */
    public const LINK_LOGIN = 'login';
    /** Link status: the link is broken or unreachable. */
    public const LINK_BROKEN = 'broken';
    /** Link status: the link is malformed, like a mailto without a valid email. */
    public const LINK_INVALID = 'invalid';
    /** Link status: the link is well formed but cannot be checked over http (mailto, tel...). */
    public const LINK_UNCHECKED = 'unchecked';
    /** Link status: the link is not a navigation target (javascript:, data:...). */
    public const LINK_SKIPPED = 'skipped';

    /**
     * Get the kind of a link from its scheme.
     *
     * @param string $href
     * @return string one of http, mailto, tel, anchor, script, other, empty
     */
    public static function get_link_kind(string $href): string {
        $href = trim($href);
        if ($href === '') {
            return 'empty';
        }
        if ($href[0] === '#') {
            return 'anchor';
        }
        if (!preg_match('/^([a-z][a-z0-9+.\-]*):/i', $href, $matches)) {
            // Relative or protocol relative urls are resolved against the site.
            return 'http';
        }
        $scheme = strtolower($matches[1]);
        return match ($scheme) {
            'http', 'https'                 => 'http',
            'mailto'                        => 'mailto',
            'tel', 'sms', 'callto'          => 'tel',
            'javascript', 'data', 'blob', 'about' => 'script',
            default                         => 'other',
        };
    }

    /**
     * Check a link and tell what happens when it is followed.
     *
     * Only http(s) links are requested. Other schemes are validated by their syntax.
     *
     * @param string $href the link as found in the page, relative links are resolved against wwwroot
     * @param callable|null $fetch for tests: function(string $url, bool $head): array with keys
     *                             errno, code, url (the final url) and redirects
     * @return array with keys status (one of the LINK_ constants), valid (bool), code (int) and url (the final url)
     */
    public static function check_link(string $href, ?callable $fetch = null): array {
        $href = trim($href);
        $result = ['status' => self::LINK_BROKEN, 'valid' => false, 'code' => 0, 'url' => $href];

        switch (self::get_link_kind($href)) {
            case 'empty':
                $result['status'] = self::LINK_INVALID;
                return $result;
            case 'mailto':
                $address = rawurldecode(strtok(substr($href, 7), '?') ?: '');
                $addresses = array_filter(array_map('trim', explode(',', $address)));
                $valid = !empty($addresses);
                foreach ($addresses as $one) {
                    $valid = $valid && validate_email($one);
                }
                $result['status'] = $valid ? self::LINK_UNCHECKED : self::LINK_INVALID;
                $result['valid'] = $valid;
                return $result;
            case 'tel':
                $number = rawurldecode(substr($href, strpos($href, ':') + 1));
                $valid = (bool)preg_match('/^\+?[0-9\s().\-\/]{3,}$/', strtok($number, '?;') ?: '');
                $result['status'] = $valid ? self::LINK_UNCHECKED : self::LINK_INVALID;
                $result['valid'] = $valid;
                return $result;
            case 'script':
                $result['status'] = self::LINK_SKIPPED;
                $result['valid'] = true;
                return $result;
            case 'other':
                // Custom schemes such as whatsapp: or skype: open apps, they cannot be checked.
                $result['status'] = self::LINK_UNCHECKED;
                $result['valid'] = true;
                return $result;
        }

        // Anchors and http links: resolve against the site and drop the fragment.
        try {
            $url = new moodle_url(str_starts_with($href, '#') ? qualified_me() : $href);
        } catch (\Throwable $e) {
            $result['status'] = self::LINK_INVALID;
            return $result;
        }
        $url->set_anchor(null);
        $target = $url->out(false);
        $result['url'] = $target;

        $fetch ??= [self::class, 'fetch_link'];
        $response = $fetch($target, true);

        // Some servers refuse HEAD requests, try again with a GET before calling the link broken.
        if (empty($response['errno']) && \in_array((int)$response['code'], [403, 405, 501])) {
            $response = $fetch($target, false);
        }

        $code = (int)($response['code'] ?? 0);
        $result['code'] = $code;
        $result['url'] = $response['url'] ?? $target;

        if (!empty($response['errno']) || $code < 200 || $code >= 400) {
            return $result;
        }

        $result['valid'] = true;
        $result['status'] = self::LINK_OK;
        if (!empty($response['redirects'])) {
            $result['status'] = self::LINK_REDIRECT;
            $final = new moodle_url($result['url']);
            if ($url->is_local_url() && $final->compare(new moodle_url(get_login_url()), URL_MATCH_BASE)) {
                $result['status'] = self::LINK_LOGIN;
            }
        }
        return $result;
    }

    /**
     * Request a url and report the outcome.
     *
     * @param string $url
     * @param bool $head send a HEAD request (true) or a GET of the first byte (false)
     * @return array with keys errno, code, url and redirects
     */
    public static function fetch_link(string $url, bool $head = true): array {
        global $CFG;
        require_once("$CFG->libdir/filelib.php");

        $curl = new curl(['ignoresecurity' => (new moodle_url($url))->is_local_url()]);
        $options = [
            'CURLOPT_USERAGENT'      => core_useragent::get_moodlebot_useragent() . ' (Moodle SEO)',
            'CURLOPT_NOBODY'         => $head,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_TIMEOUT'        => 10,
        ];
        if (!$head) {
            $curl->setHeader('Range: bytes=0-0');
        }
        $curl->setopt($options);
        $curl->get($url);
        $info = $curl->get_info();

        return [
            'errno'     => $curl->get_errno() ?: (empty($info['http_code']) ? -1 : 0),
            'code'      => (int)($info['http_code'] ?? 0),
            'url'       => $info['url'] ?? $url,
            'redirects' => (int)($info['redirect_count'] ?? 0),
        ];
    }

    /**
     * Get the default country code.
     * @return ?string
     */
    public static function get_country(): ?string {
        global $CFG, $USER;
        $code = ($CFG->country ?? '') ?: ($USER->country ?? '');
        return $code ? core_text::strtolower($code) : null;
    }

    /**
     * Read the content of the current sitemap.
     * @return array<array>|null
     */
    public static function read_current_sitemap() {
        static $urls;

        if (isset($urls)) {
            return $urls;
        }

        // Built from the database, no request to the sitemap url.
        $urls = [];
        foreach ((new generator())->get_entries() as $entries) {
            array_push($urls, ...$entries);
        }

        return $urls;
    }
}

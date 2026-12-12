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

namespace theme_seo\analysis\checks;

use theme_seo\analysis\check;
use theme_seo\analysis\page;

/**
 * The page declares a canonical url, ideally its own.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class canonical extends check {
    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 3;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        if ($page->canonical === '') {
            return [self::WARNING, 'canonical_missing'];
        }
        $own = $page->finalurl !== '' ? $page->finalurl : $page->url;
        if (self::normalise_url($page->canonical) === self::normalise_url($own)) {
            return [self::GOOD, 'canonical_ok', $page->canonical];
        }
        return [self::INFO, 'canonical_other', $page->canonical];
    }

    /**
     * An url in a form to compare: no anchor, no trailing slash, sorted query parameters.
     *
     * @param string $url
     * @return string
     */
    protected static function normalise_url(string $url): string {
        $parts = parse_url(trim($url));
        if ($parts === false) {
            return trim($url);
        }
        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
            ksort($query);
        }
        return strtolower($parts['scheme'] ?? '') . '://'
            . strtolower($parts['host'] ?? '')
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . rtrim($parts['path'] ?? '', '/')
            . ($query ? '?' . http_build_query($query) : '');
    }
}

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
 * The address of the page is short and clean: no capital letters, underscores, session parameters or long
 * query strings.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class url_quality extends check {
    /** Longest address search results show well. */
    public const MAX_LENGTH = 115;

    /** Most query parameters of a clean address. */
    public const MAX_PARAMS = 2;

    #[\Override]
    public function get_weight(): int {
        return 2;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $url = $page->finalurl ?: $page->url;
        $parts = parse_url($url);
        $path = rawurldecode($parts['path'] ?? '/');
        $issues = [];
        if (\core_text::strlen($url) > self::MAX_LENGTH) {
            $issues[] = 'long';
        }
        if (preg_match('/\p{Lu}/u', $path)) {
            $issues[] = 'uppercase';
        }
        if (str_contains($path, '_')) {
            $issues[] = 'underscore';
        }
        if (str_contains($path, '//')) {
            $issues[] = 'doubleslash';
        }
        $query = [];
        parse_str($parts['query'] ?? '', $query);
        if (isset($query['sesskey']) || isset($query['PHPSESSID']) || isset($query['MoodleSession'])) {
            $issues[] = 'session';
        }
        if (\count($query) > self::MAX_PARAMS) {
            $issues[] = 'params';
        }
        if (empty($issues)) {
            return [self::GOOD, 'urlquality_ok'];
        }
        $names = array_map(fn($issue) => get_string('check_urlquality_' . $issue, 'theme_seo'), $issues);
        return [self::WARNING, 'urlquality_issues', implode(', ', $names)];
    }
}

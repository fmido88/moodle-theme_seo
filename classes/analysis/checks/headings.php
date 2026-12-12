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
 * The page has one h1 and, when it is long, subheadings.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class headings extends check {
    /** A text with more words than this should have subheadings. */
    public const SUBHEADING_WORDS = 300;

    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 4;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        $h1 = \count($page->headings[1] ?? []);
        if ($h1 === 0) {
            return [self::PROBLEM, 'headings_missing'];
        }
        if ($h1 > 1) {
            return [self::WARNING, 'headings_multiple', $h1];
        }
        $subheadings = \count($page->headings[2] ?? []) + \count($page->headings[3] ?? []);
        if ($subheadings === 0 && $page->count_words() > self::SUBHEADING_WORDS) {
            return [self::WARNING, 'headings_nosub'];
        }
        return [self::GOOD, 'headings_ok'];
    }
}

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
 * The page has enough text.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content_length extends check {
    /** Least number of words of a page that is not thin: Google has no preferred length. */
    public const MIN_WORDS = 150;

    /** Fewer words than this and the page is almost empty. */
    public const EMPTY_WORDS = 50;

    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 2;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        $words = $page->count_words();
        if ($words >= self::MIN_WORDS) {
            return [self::GOOD, 'contentlength_ok', $words];
        }
        if ($words >= self::EMPTY_WORDS) {
            return [self::WARNING, 'contentlength_short', $words];
        }
        return [self::PROBLEM, 'contentlength_veryshort', $words];
    }
}

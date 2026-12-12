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
use theme_seo\analysis\text;

/**
 * The focus keyword is in the title, better at its beginning.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class keyword_in_title extends check {
    /** The keyword is at the start when it begins within this number of words. */
    public const START_WORDS = 3;

    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 6;
    }

    /**
     * Whether the check is about the focus keyword.
     * @return bool
     */
    public function needs_keyword(): bool {
        return true;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        $keyword = $page->get_focus_keyword();
        $position = text::position($page->title, $keyword);
        if ($position === null) {
            return [self::PROBLEM, 'keywordintitle_missing', $keyword];
        }
        if ($position < self::START_WORDS) {
            return [self::GOOD, 'keywordintitle_start', $keyword];
        }
        return [self::GOOD, 'keywordintitle_ok', $keyword];
    }
}

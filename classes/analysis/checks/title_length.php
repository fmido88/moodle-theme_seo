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

use core_text;
use theme_seo\analysis\check;
use theme_seo\analysis\page;

/**
 * The title is neither missing, too short nor cut in the search results.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class title_length extends check {
    /** Shortest good title, in characters. */
    public const MIN = 30;

    /** Longest title shown whole in the search results, in characters. */
    public const MAX = 60;

    /** Width in pixels (20px font) search results show before cutting the title. */
    public const MAX_PIXELS = 600;

    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 6;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        $length = core_text::strlen($page->title);
        $a = ['length' => $length, 'min' => self::MIN, 'max' => self::MAX];
        if ($length === 0) {
            return [self::PROBLEM, 'title_missing'];
        }
        if ($length < self::MIN) {
            return [self::WARNING, 'title_short', $a];
        }
        if ($length > self::MAX) {
            return [self::WARNING, 'title_long', $a];
        }
        $pixels = \theme_seo\analysis\text::pixel_width($page->title);
        if ($pixels > self::MAX_PIXELS) {
            return [self::WARNING, 'title_wide', $a + ['pixels' => $pixels, 'maxpixels' => self::MAX_PIXELS]];
        }
        return [self::GOOD, 'title_ok', $a];
    }
}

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
 * The focus keyword is used often enough, but not too often.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class keyword_density extends check {
    /** Lowest good density, in percent. */
    public const MIN = 0.5;

    /** Highest good density, in percent. */
    public const MAX = 3.0;

    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 5;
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
        $total = text::count_words($page->text);
        if ($total === 0) {
            return [self::INFO, 'keyworddensity_notext'];
        }
        $keyword = $page->get_focus_keyword();
        $count = text::count_phrase($page->text, $keyword);
        $density = $count * max(1, text::count_words($keyword)) / $total * 100;
        $a = ['density' => round($density, 1), 'count' => $count];

        if ($density < self::MIN) {
            return [self::WARNING, 'keyworddensity_low', $a];
        }
        if ($density > self::MAX) {
            return [self::WARNING, 'keyworddensity_high', $a];
        }
        return [self::GOOD, 'keyworddensity_ok', $a];
    }
}

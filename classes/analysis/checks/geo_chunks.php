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
 * The content is in self contained sections under clear headings: AI engines retrieve passages, not whole pages,
 * so each section should make sense alone (up to 400 words).
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geo_chunks extends check {
    /** Words of the longest section. */
    public const MAX = 400;

    /** Pages shorter than this are one passage. */
    public const SHORT = 250;

    #[\Override]
    public function get_weight(): int {
        return 6;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        if ($page->count_words() < self::SHORT) {
            return [self::INFO, 'geo_chunks_short'];
        }
        $headed = 0;
        $long = 0;
        foreach ($page->sections as $section) {
            if ($section['level'] >= 2) {
                $headed++;
            }
            if ($section['words'] > self::MAX) {
                $long++;
            }
        }
        if ($headed === 0) {
            return [self::WARNING, 'geo_chunks_none'];
        }
        if ($long > 0) {
            return [self::WARNING, 'geo_chunks_long', ['long' => $long, 'max' => self::MAX]];
        }
        return [self::GOOD, 'geo_chunks_ok', $headed];
    }
}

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
 * Lists and tables are the formats answer engines show for "steps", "types" and "comparison" questions.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aeo_lists_tables extends check {
    /** Pages shorter than this do not need a list. */
    public const SHORT = 250;

    #[\Override]
    public function get_weight(): int {
        return 4;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $count = $page->lists + $page->tables;
        if ($count > 0) {
            return [self::GOOD, 'aeo_lists_ok', ['lists' => $page->lists, 'tables' => $page->tables]];
        }
        if ($page->count_words() < self::SHORT) {
            return [self::INFO, 'aeo_lists_short'];
        }
        return [self::WARNING, 'aeo_lists_none'];
    }
}

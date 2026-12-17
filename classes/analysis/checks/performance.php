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
 * The html is not too big and is served fast.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class performance extends check {
    /** Biggest good html, in bytes. */
    public const MAX_SIZE = 2097152;

    /** Slowest good response, in seconds. */
    public const MAX_TIME = 3.0;

    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 1;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        if ($page->time <= 0 && $page->size <= 0) {
            return [self::INFO, 'performance_unknown'];
        }
        if ($page->size > self::MAX_SIZE) {
            return [self::WARNING, 'performance_size', display_size($page->size)];
        }
        if ($page->time > self::MAX_TIME) {
            return [self::WARNING, 'performance_slow', round($page->time, 1)];
        }
        return [self::GOOD, 'performance_ok', ['time' => round($page->time, 1), 'size' => display_size($page->size)]];
    }
}

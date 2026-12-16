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
 * The page shows when it was published or updated, and it is not stale: AI engines prefer recent sources.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geo_freshness extends check {
    /** Days after which a page is old. */
    public const OLD = 365;

    /** Days after which a page is stale. */
    public const STALE = 730;

    #[\Override]
    public function get_weight(): int {
        return 5;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $time = $page->modified ?? $page->published;
        if ($time === null) {
            return [self::WARNING, 'geo_dates_none'];
        }
        $days = max(0, (int)floor((time() - $time) / DAYSECS));
        $a = ['days' => $days, 'date' => userdate($time, get_string('strftimedatefullshort', 'core_langconfig'))];
        if ($days > self::STALE) {
            return [self::WARNING, 'geo_dates_stale', $a];
        }
        if ($days > self::OLD) {
            return [self::WARNING, 'geo_dates_old', $a];
        }
        return [self::GOOD, 'geo_dates_ok', $a];
    }
}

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
 * The Core Web Vitals of real visitors: LCP 2.5 s, INP 200 ms and CLS 0.1 are the limits of Google's page experience.
 *
 * The data comes from the field data of PageSpeed Insights, so the check is informative until the page was measured.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class core_web_vitals extends check {
    /** The metrics of PageSpeed Insights that are Core Web Vitals, and their short names. */
    public const METRICS = [
        'largest_contentful_paint_ms'    => 'LCP',
        'interaction_to_next_paint'      => 'INP',
        'cumulative_layout_shift_score'  => 'CLS',
    ];

    #[\Override]
    public function get_weight(): int {
        return 5;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $measured = array_intersect_key($page->vitals, self::METRICS);
        if (empty($measured)) {
            return [self::INFO, 'cwv_unknown'];
        }
        $slow = [];
        $average = [];
        foreach ($measured as $metric => $category) {
            if ($category === 'SLOW') {
                $slow[] = self::METRICS[$metric];
            } else if ($category === 'AVERAGE') {
                $average[] = self::METRICS[$metric];
            }
        }
        if (!empty($slow)) {
            return [self::PROBLEM, 'cwv_slow', implode(', ', $slow)];
        }
        if (!empty($average)) {
            return [self::WARNING, 'cwv_average', implode(', ', $average)];
        }
        return [self::GOOD, 'cwv_ok', implode(', ', array_map(fn($metric) => self::METRICS[$metric], array_keys($measured)))];
    }
}

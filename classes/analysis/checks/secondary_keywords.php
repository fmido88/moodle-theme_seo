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
 * The other keywords of the page are used in its content.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class secondary_keywords extends check {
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
        $others = array_slice($page->keywords, 1);
        if (empty($others)) {
            return [self::INFO, 'secondarykeywords_none'];
        }
        $missing = [];
        foreach ($others as $keyword) {
            if (!text::contains($page->text, $keyword)) {
                $missing[] = $keyword;
            }
        }
        if ($missing) {
            return [self::WARNING, 'secondarykeywords_missing', implode(', ', $missing)];
        }
        return [self::GOOD, 'secondarykeywords_ok', implode(', ', $others)];
    }
}

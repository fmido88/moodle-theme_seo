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
 * The headings of the content follow each other in order (no h4 right after an h2) and the same heading is not
 * repeated: the outline of the page makes sense to a crawler and to a screen reader.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class heading_order extends check {
    #[\Override]
    public function get_weight(): int {
        return 3;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $previous = 1;
        $skips = 0;
        $seen = [];
        $duplicates = 0;
        foreach ($page->sections as $section) {
            if ($section['level'] < 2) {
                continue;
            }
            if ($section['level'] > $previous + 1) {
                $skips++;
            }
            $previous = $section['level'];
            $key = $section['level'] . ':' . \core_text::strtolower($section['heading']);
            if (isset($seen[$key])) {
                $duplicates++;
            }
            $seen[$key] = true;
        }
        if ($skips > 0) {
            return [self::WARNING, 'headingorder_skip', $skips];
        }
        if ($duplicates > 0) {
            return [self::WARNING, 'headingorder_duplicate', $duplicates];
        }
        return [self::GOOD, 'headingorder_ok'];
    }
}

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
 * The focus keyword is in a subheading (h2 or h3).
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class keyword_in_headings extends check {
    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 3;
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
        $subheadings = array_merge($page->headings[2] ?? [], $page->headings[3] ?? []);
        if (empty($subheadings)) {
            return [self::INFO, 'keywordinheadings_none'];
        }
        $keyword = $page->get_focus_keyword();
        foreach ($subheadings as $heading) {
            if (text::contains($heading, $keyword)) {
                return [self::GOOD, 'keywordinheadings_ok', $keyword];
            }
        }
        return [self::WARNING, 'keywordinheadings_missing', $keyword];
    }
}

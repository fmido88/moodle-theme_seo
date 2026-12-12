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
 * The images have an alternative text, one of them with the focus keyword.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class images_alt extends check {
    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 4;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        $total = \count($page->images);
        if ($total === 0) {
            return [self::INFO, 'imagesalt_none'];
        }

        $missing = 0;
        $keyword = $page->get_focus_keyword();
        $found = false;
        foreach ($page->images as $image) {
            $alt = (string)($image['alt'] ?? '');
            if ($alt === '') {
                $missing++;
            } else if ($keyword !== '' && text::contains($alt, $keyword)) {
                $found = true;
            }
        }

        if ($missing > 0) {
            return [self::WARNING, 'imagesalt_missing', ['missing' => $missing, 'total' => $total]];
        }
        if ($keyword !== '' && !$found) {
            return [self::WARNING, 'imagesalt_nokeyword', $keyword];
        }
        return [self::GOOD, 'imagesalt_ok', $total];
    }
}

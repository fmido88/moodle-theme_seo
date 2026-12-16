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
 * Images have their size in the html (the page does not jump while it loads) and the lower ones load lazily.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class images_performance extends check {
    /** Images after which lazy loading is expected. */
    public const MANY = 3;

    #[\Override]
    public function get_weight(): int {
        return 2;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $total = \count($page->images);
        if ($total === 0) {
            return [self::INFO, 'imagesperf_none'];
        }
        $unsized = \count(array_filter($page->images, fn($image) => empty($image['sized'])));
        if ($unsized > 0) {
            return [self::WARNING, 'imagesperf_unsized', ['unsized' => $unsized, 'total' => $total]];
        }
        $lazy = \count(array_filter($page->images, fn($image) => !empty($image['lazy'])));
        if ($total > self::MANY && $lazy === 0) {
            return [self::WARNING, 'imagesperf_nolazy', $total];
        }
        return [self::GOOD, 'imagesperf_ok', $total];
    }
}

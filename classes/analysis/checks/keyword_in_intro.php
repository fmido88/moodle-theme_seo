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
 * The focus keyword is in the introduction of the content.
 *
 * The introduction is the first paragraph, or the first 10% of the words (at least 50 words).
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class keyword_in_intro extends check {
    /** Share of the words of the content that is the introduction, in percent. */
    public const SHARE = 10;

    /** Least number of words of the introduction. */
    public const MIN_WORDS = 50;

    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 4;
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
        $keyword = $page->get_focus_keyword();
        $first = $page->paragraphs[0] ?? '';
        if ($first !== '' && text::contains($first, $keyword)) {
            return [self::GOOD, 'keywordinintro_ok', $keyword];
        }

        $words = text::count_words($page->text);
        $limit = max(self::MIN_WORDS, (int)ceil($words * self::SHARE / 100));
        $position = text::position($page->text, $keyword);
        if ($position !== null && $position < $limit) {
            return [self::GOOD, 'keywordinintro_ok', $keyword];
        }
        return [self::WARNING, 'keywordinintro_missing', $keyword];
    }
}

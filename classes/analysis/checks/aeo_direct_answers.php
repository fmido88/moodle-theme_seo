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
 * A question heading is followed by its answer in a short paragraph (up to 60 words): the length of a featured
 * snippet and of a spoken answer.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aeo_direct_answers extends check {
    /** Words of the longest direct answer. */
    public const MAX = 60;

    /** Words of the shortest paragraph that is an answer. */
    public const MIN = 8;

    #[\Override]
    public function get_weight(): int {
        return 8;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $total = 0;
        $good = 0;
        foreach ($page->sections as $section) {
            if ($section['level'] < 2 || $section['level'] > 4 || !\theme_seo\analysis\text::is_question($section['heading'])) {
                continue;
            }
            $total++;
            if ($section['lead'] >= self::MIN && $section['lead'] <= self::MAX) {
                $good++;
            }
        }
        if ($total === 0) {
            return [self::INFO, 'aeo_answers_noquestions'];
        }
        $a = ['good' => $good, 'total' => $total, 'max' => self::MAX];
        if ($good === $total) {
            return [self::GOOD, 'aeo_answers_ok', $a];
        }
        return [$good === 0 ? self::PROBLEM : self::WARNING, 'aeo_answers_some', $a];
    }
}

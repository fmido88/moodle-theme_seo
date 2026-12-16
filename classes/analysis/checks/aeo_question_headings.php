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
 * Answer engines pick the answer to a question: the headings of the page should be the questions people ask.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aeo_question_headings extends check {
    /** Pages shorter than this do not need question headings. */
    public const SHORT = 200;

    #[\Override]
    public function get_weight(): int {
        return 6;
    }

    /**
     * The headings of the content (h2 to h4) that are questions.
     *
     * @param page $page
     * @return string[]
     */
    public static function get_questions(page $page): array {
        $questions = [];
        foreach ([2, 3, 4] as $level) {
            foreach ($page->headings[$level] as $heading) {
                if (text::is_question($heading)) {
                    $questions[] = $heading;
                }
            }
        }
        return $questions;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $count = \count(self::get_questions($page));
        if ($count >= 2) {
            return [self::GOOD, 'aeo_questions_ok', $count];
        }
        if ($page->count_words() < self::SHORT) {
            return [self::INFO, 'aeo_questions_short'];
        }
        if ($count === 1) {
            return [self::WARNING, 'aeo_questions_one'];
        }
        return [self::WARNING, 'aeo_questions_none'];
    }
}

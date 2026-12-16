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
 * The text is easy to read: short sentences and paragraphs.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class readability extends check {
    /** Longest good average sentence, in words. */
    public const GOOD_SENTENCE = 20;

    /** Longest acceptable average sentence, in words. */
    public const MAX_SENTENCE = 25;

    /** Flesch reading ease (English) below which the text is very hard to read. */
    public const HARD = 30;

    /** Flesch reading ease (English) below which the text is difficult to read. */
    public const DIFFICULT = 50;

    /** A paragraph with more words than this is too long. */
    public const LONG_PARAGRAPH = 150;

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
        $sentences = text::sentences($page->text);
        $words = text::count_words($page->text);
        if (empty($sentences) || $words === 0) {
            return [self::INFO, 'readability_notext'];
        }

        $average = round($words / \count($sentences), 1);
        if ($average > self::MAX_SENTENCE) {
            return [self::PROBLEM, 'readability_verylong', $average];
        }
        if ($average > self::GOOD_SENTENCE) {
            return [self::WARNING, 'readability_long', $average];
        }

        $long = 0;
        foreach ($page->paragraphs as $paragraph) {
            if (text::count_words($paragraph) > self::LONG_PARAGRAPH) {
                $long++;
            }
        }
        if ($long > 0) {
            return [self::WARNING, 'readability_longparagraphs', $long];
        }
        $flesch = text::flesch($page->text);
        if ($flesch !== null && $flesch < self::HARD) {
            return [self::PROBLEM, 'readability_hard', $flesch];
        }
        if ($flesch !== null && $flesch < self::DIFFICULT) {
            return [self::WARNING, 'readability_difficult', $flesch];
        }
        return [self::GOOD, 'readability_ok', $average];
    }
}

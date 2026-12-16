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
 * The first paragraph answers the page: 15 to 60 words an answer engine can quote.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aeo_answer_first extends check {
    /** Words of the shortest lead. */
    public const MIN = 15;

    /** Words of the longest lead. */
    public const MAX = 60;

    #[\Override]
    public function get_weight(): int {
        return 5;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        if (empty($page->paragraphs)) {
            return [self::INFO, 'aeo_lead_none'];
        }
        $words = text::count_words($page->paragraphs[0]);
        if ($words > self::MAX) {
            return [self::WARNING, 'aeo_lead_long', ['words' => $words, 'max' => self::MAX]];
        }
        if ($words < self::MIN) {
            return [self::WARNING, 'aeo_lead_short', ['words' => $words, 'min' => self::MIN]];
        }
        return [self::GOOD, 'aeo_lead_ok', $words];
    }
}

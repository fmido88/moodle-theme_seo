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
 * Voice assistants read the answer aloud: short sentences (up to 20 words) in the opening of the page.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aeo_concise extends check {
    /** Words of the longest average sentence. */
    public const MAX = 20;

    /** Paragraphs looked at. */
    public const PARAGRAPHS = 3;

    #[\Override]
    public function get_weight(): int {
        return 3;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $intro = implode("\n", \array_slice($page->paragraphs, 0, self::PARAGRAPHS));
        $sentences = text::sentences($intro);
        if (empty($sentences)) {
            return [self::INFO, 'aeo_concise_none'];
        }
        $average = round(text::count_words($intro) / \count($sentences), 1);
        if ($average > self::MAX) {
            return [self::WARNING, 'aeo_concise_long', ['average' => $average, 'max' => self::MAX]];
        }
        return [self::GOOD, 'aeo_concise_ok', $average];
    }
}

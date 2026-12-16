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
 * The page has facts an answer can quote: statistics, numbers and quotations raise the chance of being cited.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geo_evidence extends check {
    /** Pages shorter than this do not need statistics. */
    public const SHORT = 200;

    /** Numbers that make the page rich in facts. */
    public const GOOD_FACTS = 3;

    #[\Override]
    public function get_weight(): int {
        return 5;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        if ($page->count_words() < self::SHORT) {
            return [self::INFO, 'geo_evidence_short'];
        }
        $facts = text::count_facts($page->text);
        $a = ['facts' => $facts, 'quotes' => $page->quotes];
        if ($facts >= self::GOOD_FACTS || ($facts >= 1 && $page->quotes >= 1)) {
            return [self::GOOD, 'geo_evidence_ok', $a];
        }
        return [self::WARNING, $facts + $page->quotes > 0 ? 'geo_evidence_some' : 'geo_evidence_none', $a];
    }
}

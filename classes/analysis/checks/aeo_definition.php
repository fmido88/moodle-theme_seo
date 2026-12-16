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
 * "What is X?" is the most common question: the focus keyword is defined at the start of the page.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aeo_definition extends check {
    /** Paragraphs looked at. */
    public const PARAGRAPHS = 3;

    #[\Override]
    public function get_weight(): int {
        return 3;
    }

    #[\Override]
    public function needs_keyword(): bool {
        return true;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $intro = implode(' ', \array_slice($page->paragraphs, 0, self::PARAGRAPHS));
        if (text::is_defined($intro, $page->get_focus_keyword())) {
            return [self::GOOD, 'aeo_definition_ok'];
        }
        return [self::WARNING, 'aeo_definition_missing', $page->get_focus_keyword()];
    }
}

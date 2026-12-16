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
 * The content is in the html the server sends: most AI crawlers do not run scripts, so a page that scripts fill
 * is empty for them.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geo_renderable extends check {
    /** Words below which a page with many scripts is probably filled by them. */
    public const MIN_WORDS = 50;

    /** Scripts of a page that is probably filled by them. */
    public const MANY_SCRIPTS = 15;

    #[\Override]
    public function get_weight(): int {
        return 5;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        if ($page->jsshell || ($page->count_words() < self::MIN_WORDS && $page->scripts >= self::MANY_SCRIPTS)) {
            return [self::PROBLEM, 'geo_render_shell'];
        }
        return [self::GOOD, 'geo_render_ok', $page->count_words()];
    }
}

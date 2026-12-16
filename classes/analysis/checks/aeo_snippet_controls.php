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
 * Nothing stops search and answer engines from quoting the page: nosnippet, max-snippet and data-nosnippet.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aeo_snippet_controls extends check {
    /** A max-snippet below this many characters is too short to quote an answer. */
    public const MIN_SNIPPET = 50;

    #[\Override]
    public function get_weight(): int {
        return 4;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $robots = $page->robots;
        if (preg_match('/(^|[\s,])nosnippet\b/', $robots)) {
            return [self::PROBLEM, 'aeo_snippet_blocked'];
        }
        if (preg_match('/max-snippet\s*:\s*(\d+)/', $robots, $matches)) {
            $max = (int)$matches[1];
            if ($max < self::MIN_SNIPPET) {
                return [self::PROBLEM, 'aeo_snippet_short', $max];
            }
        }
        if ($page->datanosnippet > 0) {
            return [self::WARNING, 'aeo_snippet_partial', $page->datanosnippet];
        }
        return [self::GOOD, 'aeo_snippet_ok'];
    }
}

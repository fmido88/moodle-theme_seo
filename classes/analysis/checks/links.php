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
 * The content links to other pages, with a text, and to the own site.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class links extends check {
    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 3;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        if (empty($page->links)) {
            return [self::WARNING, 'links_none'];
        }

        $internal = 0;
        $external = 0;
        $empty = 0;
        foreach ($page->links as $link) {
            if (trim((string)($link['text'] ?? '')) === '') {
                $empty++;
            }
            if (!empty($link['internal'])) {
                $internal++;
            } else {
                $external++;
            }
        }

        if ($empty > 0) {
            return [self::WARNING, 'links_emptytext', $empty];
        }
        if ($internal === 0) {
            return [self::WARNING, 'links_nointernal'];
        }
        return [self::GOOD, 'links_ok', ['internal' => $internal, 'external' => $external]];
    }
}

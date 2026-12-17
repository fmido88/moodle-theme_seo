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

use core_text;
use theme_seo\analysis\check;
use theme_seo\analysis\page;

/**
 * The title and the description are unique on the site: Google asks for descriptions and titles that are unique to the page.
 *
 * The other pages are the analyses already stored, so the check improves as more pages are analysed.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class duplicates extends check {
    /** Most stored analyses compared with the page. */
    public const LIMIT = 2000;

    #[\Override]
    public function get_weight(): int {
        return 3;
    }

    /**
     * Normalise a title or description to compare it.
     *
     * @param string $text
     * @return string
     */
    protected static function normalise(string $text): string {
        return trim(preg_replace('/\s+/u', ' ', core_text::strtolower($text)));
    }

    /**
     * The urls of the stored analyses that have the same title or description.
     *
     * @param page $page
     * @return array{title: string[], description: string[]}
     */
    public static function find(page $page): array {
        global $DB;

        $found = ['title' => [], 'description' => []];
        $title = self::normalise($page->title);
        $description = self::normalise($page->description);
        if ($title === '' && $description === '') {
            return $found;
        }
        $own = $page->finalurl ?: $page->url;
        $records = $DB->get_recordset_select('theme_seo_analysis', 'pagedata IS NOT NULL', [], 'timeanalysed DESC',
            'id, url, pagedata', 0, self::LIMIT);
        foreach ($records as $record) {
            if ($record->url === $page->url || $record->url === $own) {
                continue;
            }
            $data = json_decode((string)$record->pagedata, true);
            if (!\is_array($data)) {
                continue;
            }
            if ($title !== '' && self::normalise((string)($data['title'] ?? '')) === $title) {
                $found['title'][] = $record->url;
            }
            if ($description !== '' && self::normalise((string)($data['description'] ?? '')) === $description) {
                $found['description'][] = $record->url;
            }
        }
        $records->close();
        return $found;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        if ($page->url === '') {
            // A draft in the editor is not on the site yet.
            return [self::INFO, 'duplicates_unknown'];
        }
        $found = self::find($page);
        if (!empty($found['title'])) {
            return [self::WARNING, 'duplicates_title', ['count' => \count($found['title']), 'url' => $found['title'][0]]];
        }
        if (!empty($found['description'])) {
            return [self::WARNING, 'duplicates_description', ['count' => \count($found['description']), 'url' => $found['description'][0]]];
        }
        return [self::GOOD, 'duplicates_ok'];
    }
}

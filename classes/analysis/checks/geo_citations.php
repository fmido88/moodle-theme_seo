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
 * The page cites its sources with links to other sites: AI engines trust content that shows where facts come from.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geo_citations extends check {
    /** Pages shorter than this do not need sources. */
    public const SHORT = 200;

    /** Social sites: a link to them is a profile or a share button, not a source. */
    public const SOCIAL = [
        'facebook.com', 'twitter.com', 'x.com', 'instagram.com', 'linkedin.com', 'tiktok.com', 'wa.me', 't.me',
        'whatsapp.com', 'pinterest.com', 'snapchat.com',
    ];

    #[\Override]
    public function get_weight(): int {
        return 6;
    }

    /**
     * Number of links to sources in the content.
     *
     * @param page $page
     * @return int
     */
    public static function count_sources(page $page): int {
        $hosts = [];
        foreach ($page->links as $link) {
            if (!empty($link['internal']) || !preg_match('~^https?://~i', (string)$link['href'])) {
                continue;
            }
            $host = preg_replace('/^www\./', '', strtolower((string)parse_url($link['href'], PHP_URL_HOST)));
            $social = array_filter(self::SOCIAL, fn($site) => $host === $site || str_ends_with($host, '.' . $site));
            if ($host !== '' && empty($social)) {
                $hosts[$host] = true;
            }
        }
        // The sources listed in the structured data of the page (the sources of the SEO manager form).
        foreach ($page->schemas as $node) {
            $citations = $node['citation'] ?? [];
            foreach ((isset($citations['url']) || isset($citations['@type'])) ? [$citations] : (array)$citations as $citation) {
                $url = \is_array($citation) ? (string)($citation['url'] ?? '') : (string)$citation;
                $host = preg_replace('/^www\./', '', strtolower((string)parse_url($url, PHP_URL_HOST)));
                $social = array_filter(self::SOCIAL, fn($site) => $host === $site || str_ends_with($host, '.' . $site));
                if ($host !== '' && empty($social)) {
                    $hosts[$host] = true;
                }
            }
        }
        return \count($hosts);
    }

    #[\Override]
    protected function evaluate(page $page): array {
        if ($page->count_words() < self::SHORT) {
            return [self::INFO, 'geo_citations_short'];
        }
        $sources = self::count_sources($page);
        if ($sources >= 2) {
            return [self::GOOD, 'geo_citations_ok', $sources];
        }
        return [self::WARNING, $sources === 1 ? 'geo_citations_one' : 'geo_citations_none'];
    }
}

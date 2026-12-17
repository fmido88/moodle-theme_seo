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
use theme_seo\analysis\site;

/**
 * The site has a sitemap that robots.txt points to, or one at the default address.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sitemap extends check {
    #[\Override]
    public function get_weight(): int {
        return 3;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $site = $page->site ?? site::for_page($page);
        if (!empty($site->robots?->sitemaps)) {
            return [self::GOOD, 'sitemap_ok', $site->robots->sitemaps[0]];
        }
        if (trim($site->sitemap) !== '') {
            return [self::GOOD, 'sitemap_default'];
        }
        // A site that could not be read says nothing about its sitemap.
        if ($site->robots === null && $site->origin === '') {
            return [self::INFO, 'sitemap_unknown'];
        }
        return [self::WARNING, 'sitemap_missing'];
    }
}

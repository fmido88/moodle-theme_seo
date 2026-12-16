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
 * The site has an llms.txt file: a Markdown guide to the site for language models. No search engine promises
 * to use it yet, so a missing file is only reported.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geo_llms_txt extends check {
    #[\Override]
    public function get_weight(): int {
        return 3;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $site = $page->site ?? site::for_page($page);
        if (trim($site->llms) === '') {
            return [self::INFO, 'geo_llms_missing'];
        }
        // The format asks for a first level heading with the name of the site.
        if (!preg_match('/^\s*#\s+\S/', $site->llms)) {
            return [self::WARNING, 'geo_llms_invalid'];
        }
        return [self::GOOD, 'geo_llms_ok'];
    }
}

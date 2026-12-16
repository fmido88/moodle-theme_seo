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

namespace theme_seo\local\pagetypes;

use theme_seo\seo;
use theme_seo\utils;

/**
 * Class home
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class home extends course {
    #[\Override()]
    protected function schema_markup(): ?array {
        return null;
    }

    #[\Override()]
    protected function image(): ?string {
        // The default share image or the logo is used.
        return null;
    }

    #[\Override()]
    protected function extra_schema_nodes(): array {
        global $CFG;

        $organization = $this->organization_node();
        $name = $organization['name'];
        $home = $organization['url'];

        $website = [
            '@type'           => 'WebSite',
            '@id'             => $home . '#website',
            'name'            => $name,
            'url'             => $home,
            'publisher'       => ['@id' => $home . '#organization'],
            'potentialAction' => [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => $CFG->wwwroot . '/course/search.php?search={search_term_string}',
                ],
                'query-input' => 'required name=search_term_string',
            ],
        ];

        return [$organization, $website];
    }
    #[\Override()]
    public static function is_this_type(seo $seo): bool {
        $path = $seo->get_page_url_path();
        return empty(trim($path, " \n\r\t\v\x00\\/"));
    }
}

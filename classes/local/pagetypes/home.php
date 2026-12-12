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

    /**
     * The social profile urls of the site, one per line in the settings.
     * @return string[]
     */
    protected function get_social_profiles(): array {
        $lines = preg_split('/\R/', (string)get_config('theme_seo', 'socialprofiles'));
        $urls = [];
        foreach ($lines as $line) {
            $url = clean_param(trim($line), PARAM_URL);
            if ($url !== '') {
                $urls[] = $url;
            }
        }
        return array_values(array_unique($urls));
    }

    #[\Override()]
    protected function extra_schema_nodes(): array {
        global $CFG, $SITE;

        $name = self::plain(utils::format_string($SITE->fullname));
        $home = (new \moodle_url('/'))->out(false);

        $organization = [
            '@type' => 'Organization',
            '@id'   => $home . '#organization',
            'name'  => $name,
            'url'   => $home,
        ];
        $renderer = $this->seo->page->get_renderer('core');
        $logo = method_exists($renderer, 'get_logo_url') ? $renderer->get_logo_url() : false;
        if ($logo) {
            $organization['logo'] = $logo->out(false);
        }
        if ($profiles = $this->get_social_profiles()) {
            $organization['sameAs'] = $profiles;
        }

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

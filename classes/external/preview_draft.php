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

namespace theme_seo\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use theme_seo\analysis\analyzer;
use theme_seo\analysis\draft;
use theme_seo\analysis\fetcher;
use theme_seo\analysis\page;
use theme_seo\seo;

/**
 * The live preview of the SEO manager: the scores and the search result of a page with the settings being edited,
 * before they are saved.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview_draft extends external_api {
    /** Seconds the page fetched without the saved settings is kept, typing does not fetch it again. */
    public const BASE_TTL = 120;

    /**
     * Parameters.
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'url'    => new external_value(PARAM_LOCALURL, 'The url of the page being managed'),
            'fields' => new external_single_structure([
                'indexable'        => new external_value(PARAM_BOOL, 'The page can be indexed', VALUE_DEFAULT, true),
                'title'            => new external_value(PARAM_TEXT, 'Title', VALUE_DEFAULT, ''),
                'overridetitle'    => new external_value(PARAM_INT, 'How the title is used', VALUE_DEFAULT, seo::OVERRIDE_CONCAT),
                'meta_description' => new external_value(PARAM_TEXT, 'Description', VALUE_DEFAULT, ''),
                'overridedesc'     => new external_value(PARAM_INT, 'How the description is used', VALUE_DEFAULT, seo::OVERRIDE_CONCAT),
                'main_keyword'     => new external_value(PARAM_TEXT, 'Focus keyword', VALUE_DEFAULT, ''),
                'sub_keywords'     => new external_value(PARAM_TEXT, 'Other keywords, comma separated', VALUE_DEFAULT, ''),
                'overridekeys'     => new external_value(PARAM_INT, 'How the keywords are used', VALUE_DEFAULT, seo::OVERRIDE_CONCAT),
                'robots'           => new external_multiple_structure(new external_value(PARAM_TEXT, 'Robots directive'),
                    'Extra robots directives', VALUE_DEFAULT, []),
                'author'           => new external_value(PARAM_TEXT, 'Author', VALUE_DEFAULT, ''),
                'schema_data'      => new external_value(PARAM_RAW, 'Entries of the structured data form, json', VALUE_DEFAULT, ''),
                'schema_markup'    => new external_value(PARAM_RAW, 'Structured data written as json', VALUE_DEFAULT, ''),
            ]),
            'refresh' => new external_value(PARAM_BOOL, 'Fetch the page again', VALUE_DEFAULT, false),
            'contextid' => new external_value(PARAM_INT, 'The context of the page, for the fix buttons', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * The page without its saved settings, from the cache of the session when it is recent.
     *
     * @param string $url
     * @param bool $refresh
     * @return page
     */
    public static function get_base_page(string $url, bool $refresh): page {
        $cache = \cache::make('theme_seo', 'draftbase');
        $key = sha1($url);
        $stored = $refresh ? false : $cache->get($key);
        if (\is_array($stored) && $stored['time'] > time() - self::BASE_TTL && $stored['page'] instanceof page) {
            return $stored['page'];
        }
        $page = fetcher::fetch($url, true);
        $cache->set($key, ['time' => time(), 'page' => $page]);
        return $page;
    }

    /**
     * Score the page with the draft settings.
     *
     * @param string $url
     * @param array $fields
     * @param bool $refresh
     * @param int $contextid
     * @return array
     */
    public static function execute(string $url, array $fields, bool $refresh = false, int $contextid = 0): array {
        ['url' => $url, 'fields' => $fields, 'refresh' => $refresh, 'contextid' => $contextid] = self::validate_parameters(
            self::execute_parameters(),
            ['url' => $url, 'fields' => $fields, 'refresh' => $refresh, 'contextid' => $contextid]
        );
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        $base = self::get_base_page($url, $refresh);
        $page = draft::apply($base, $fields);
        $export = analyzer::export_page($page, $url, $contextid ?: null, false);

        return $export + [
            'title'       => $page->title,
            'description' => $page->description,
            'keyword'     => $page->get_focus_keyword(),
            'lang'        => $page->lang,
            'dir'         => $page->dir,
            'wordcount'   => $page->count_words(),
            'indexable'   => !$page->is_noindex(),
            'reachable'   => $base->code === 200 && $base->error === '',
        ];
    }

    /**
     * Description of the result.
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'score'       => new external_value(PARAM_INT, 'Score 0-100'),
            'scorelevel'  => new external_value(PARAM_ALPHA, 'good, average or poor'),
            'groups'      => analyze_page::groups_structure(),
            'results'     => new external_multiple_structure(analyze_page::result_structure()),
            'title'       => new external_value(PARAM_TEXT, 'Title of the page with the draft'),
            'description' => new external_value(PARAM_TEXT, 'Description of the page with the draft'),
            'keyword'     => new external_value(PARAM_TEXT, 'Focus keyword'),
            'lang'        => new external_value(PARAM_TEXT, 'Language of the page'),
            'dir'         => new external_value(PARAM_ALPHA, 'ltr or rtl'),
            'wordcount'   => new external_value(PARAM_INT, 'Words of the main content'),
            'indexable'   => new external_value(PARAM_BOOL, 'Search engines may index the page'),
            'reachable'   => new external_value(PARAM_BOOL, 'The page could be opened'),
        ]);
    }
}

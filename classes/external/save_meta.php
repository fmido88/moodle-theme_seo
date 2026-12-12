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

use context;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use moodle_url;
use theme_seo\seo;
use theme_seo\utils;

/**
 * Save the title and description edited in the search result preview: they replace
 * the generated ones in the SEO settings of exactly this url.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_meta extends external_api {
    /**
     * Parameters.
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'url'         => new external_value(PARAM_LOCALURL, 'The url of the page'),
            'contextid'   => new external_value(PARAM_INT, 'The context of the page'),
            'title'       => new external_value(PARAM_TEXT, 'The title'),
            'description' => new external_value(PARAM_TEXT, 'The meta description'),
        ]);
    }

    /**
     * Save the texts.
     *
     * @param string $url
     * @param int $contextid
     * @param string $title
     * @param string $description
     * @return array
     */
    public static function execute(string $url, int $contextid, string $title, string $description): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), compact('url', 'contextid', 'title', 'description'));
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);
        // The context must exist.
        $pagecontext = context::instance_by_id($params['contextid']);

        $pageurl = new moodle_url($params['url']);
        $pageurl->set_anchor(null);
        $pagepath = utils::extract_url_path($pageurl);
        $pageparams = utils::normalise_params($pageurl->params());
        $title = trim(preg_replace('/\s+/u', ' ', $params['title']));
        $description = trim(preg_replace('/\s+/u', ' ', $params['description']));

        $record = utils::match_record($DB->get_records('theme_seo', ['page_path' => $pagepath]), $pageparams, true);
        $now = time();
        $data = $record ? clone $record : (object)[
            'page_path'   => $pagepath,
            'page_params' => json_encode($pageparams),
            'contextid'   => $pagecontext->id,
            'indexable'   => 1,
            'insitemap'   => 1,
            'timecreated' => $now,
        ];
        // Empty texts go back to the generated ones.
        $data->title = $title === '' ? null : $title;
        $data->overridetitle = $title === '' ? seo::OVERRIDE_CONCAT : seo::OVERRIDE_REPLACE;
        $data->meta_description = $description === '' ? null : $description;
        $data->overridedesc = $description === '' ? seo::OVERRIDE_CONCAT : seo::OVERRIDE_REPLACE;
        $data->usermodified = $USER->id;
        $data->timemodified = $now;

        if ($record) {
            $DB->update_record('theme_seo', $data);
        } else {
            $data->id = $DB->insert_record('theme_seo', $data);
        }
        seo::purge_cache();

        return ['saved' => true];
    }

    /**
     * Description of the result.
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_BOOL, 'Whether the texts were saved'),
        ]);
    }
}

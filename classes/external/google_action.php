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
use theme_seo\google\service;

/**
 * Ask Google (or IndexNow) about a page of the site.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class google_action extends external_api {
    /**
     * Parameters.
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'url'    => new external_value(PARAM_LOCALURL, 'The url of a page of the site'),
            'action' => new external_value(PARAM_ALPHA, 'inspect, performance, analytics, indexingapi or indexnow'),
        ]);
    }

    /**
     * Run the action.
     *
     * @param string $url
     * @param string $action
     * @return array
     */
    public static function execute(string $url, string $action): array {
        ['url' => $url, 'action' => $action] = self::validate_parameters(self::execute_parameters(),
            ['url' => $url, 'action' => $action]);
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        // Google wants the whole address.
        $url = (new \moodle_url($url))->out(false);
        return service::run($action, $url);
    }

    /**
     * Returns.
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'title' => new external_value(PARAM_TEXT, 'What was asked'),
            'note'  => new external_value(PARAM_TEXT, 'What the answer means'),
            'rows'  => new external_multiple_structure(new external_single_structure([
                'name'  => new external_value(PARAM_TEXT, 'The name'),
                'value' => new external_value(PARAM_TEXT, 'The value'),
            ])),
        ]);
    }
}

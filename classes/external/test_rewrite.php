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
use theme_seo\generator;

/**
 * Test that the rewrite rules send robots.txt and the sitemap to the scripts of the theme.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class test_rewrite extends external_api {
    /**
     * No parameters.
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Request the urls and report which ones the scripts answered.
     *
     * @return array[]
     */
    public static function execute(): array {
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        $results = [];
        foreach (generator::test_rewrite() as $name => $result) {
            $results[] = ['name' => $name] + $result;
        }
        return $results;
    }

    /**
     * Description of the result.
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure([
                'name'  => new external_value(PARAM_ALPHA, 'robots, sitemap or part'),
                'url'   => new external_value(PARAM_URL, 'The requested url'),
                'ok'    => new external_value(PARAM_BOOL, 'Whether the script of the theme answered'),
                'code'  => new external_value(PARAM_INT, 'The http status code, 0 when the request failed'),
                'error' => new external_value(PARAM_TEXT, 'The request error'),
            ])
        );
    }
}

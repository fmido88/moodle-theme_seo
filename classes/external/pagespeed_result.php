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
use theme_seo\analysis\pagespeed;

/**
 * Run Google PageSpeed Insights on an analysed public page.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pagespeed_result extends external_api {
    /**
     * Parameters.
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'url'      => new external_value(PARAM_LOCALURL, 'The url of an analysed page'),
            'strategy' => new external_value(PARAM_ALPHA, 'mobile or desktop', VALUE_DEFAULT, 'mobile'),
        ]);
    }

    /**
     * Get the result.
     *
     * @param string $url
     * @param string $strategy
     * @return array
     */
    public static function execute(string $url, string $strategy = 'mobile'): array {
        ['url' => $url, 'strategy' => $strategy] = self::validate_parameters(self::execute_parameters(),
            ['url' => $url, 'strategy' => $strategy]);
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        return self::export($strategy, pagespeed::get($url, $strategy));
    }

    /**
     * Export a result for the templates.
     *
     * @param string $strategy
     * @param array $result see pagespeed::parse()
     * @return array
     */
    public static function export(string $strategy, array $result): array {
        $categories = [];
        foreach ($result['categories'] ?? [] as $name => $score) {
            $level = $score >= 90 ? 'good' : ($score >= 50 ? 'average' : 'poor');
            $categories[] = [
                'name'       => get_string('psi_' . str_replace('-', '', $name), 'theme_seo'),
                'score'      => (int)$score,
                'level'      => $level,
                'badgeclass' => ['good' => 'bg-success', 'average' => 'bg-warning text-dark', 'poor' => 'bg-danger'][$level],
            ];
        }
        $metrics = [];
        foreach ($result['metrics'] ?? [] as $name => $value) {
            $metrics[] = ['name' => get_string('psi_' . $name, 'theme_seo'), 'value' => (string)$value];
        }
        return [
            'strategy'   => $strategy,
            'time'       => (int)($result['time'] ?? 0),
            'categories' => $categories,
            'metrics'    => $metrics,
        ];
    }

    /**
     * Structure of one result.
     * @return external_single_structure
     */
    public static function result_structure(): external_single_structure {
        return new external_single_structure([
            'strategy'   => new external_value(PARAM_ALPHA, 'mobile or desktop'),
            'time'       => new external_value(PARAM_INT, 'Time of the test'),
            'categories' => new external_multiple_structure(new external_single_structure([
                'name'  => new external_value(PARAM_TEXT, 'Category'),
                'score' => new external_value(PARAM_INT, 'Score 0-100'),
                'level' => new external_value(PARAM_ALPHA, 'good, average or poor'),
                'badgeclass' => new external_value(PARAM_TEXT, 'CSS classes of the badge'),
            ])),
            'metrics'    => new external_multiple_structure(new external_single_structure([
                'name'  => new external_value(PARAM_TEXT, 'Metric'),
                'value' => new external_value(PARAM_TEXT, 'Value as shown by Lighthouse'),
            ])),
        ]);
    }

    /**
     * Description of the result.
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::result_structure();
    }
}

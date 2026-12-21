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
use theme_seo\analysis\pagespeed;
use theme_seo\google\service;

/**
 * Analyse a page of the site, or return its stored analysis.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analyze_page extends external_api {
    /**
     * Parameters.
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'url'     => new external_value(PARAM_LOCALURL, 'The url of a page of the site'),
            'refresh' => new external_value(PARAM_BOOL, 'Analyse again even when a stored analysis exists', VALUE_DEFAULT, true),
            'contextid' => new external_value(PARAM_INT, 'The context of the page, for the fix buttons', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Analyse the page.
     *
     * @param string $url
     * @param bool $refresh
     * @param int $contextid
     * @return array
     */
    public static function execute(string $url, bool $refresh = true, int $contextid = 0): array {
        ['url' => $url, 'refresh' => $refresh, 'contextid' => $contextid] = self::validate_parameters(
            self::execute_parameters(),
            ['url' => $url, 'refresh' => $refresh, 'contextid' => $contextid]
        );
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        $record = $refresh ? null : analyzer::get_stored($url);
        $record = $record ?? analyzer::analyse_url($url);

        $export = analyzer::export($record, $contextid ?: null);
        $export['psienabled'] = pagespeed::enabled() && pagespeed::is_public($record);
        $export['psi'] = self::export_psi($record->psi);
        $export['googleactions'] = self::google_actions($record);
        return $export;
    }

    /**
     * The Google actions for a page: none for a page closed to search engines.
     *
     * @param \stdClass $record
     * @return array[]
     */
    public static function google_actions(\stdClass $record): array {
        if (!pagespeed::is_public($record)) {
            return [];
        }
        return array_map(
            static fn(string $action) => ['action' => $action, 'label' => get_string('google_' . $action, 'theme_seo')],
            service::actions()
        );
    }

    /**
     * Export the stored PageSpeed results.
     *
     * @param ?array $psi
     * @return array[]
     */
    public static function export_psi(?array $psi): array {
        $export = [];
        foreach ($psi ?? [] as $strategy => $result) {
            $export[] = pagespeed_result::export($strategy, $result);
        }
        return $export;
    }

    /**
     * The structure of the result of a check.
     *
     * @return external_single_structure
     */
    public static function result_structure(): external_single_structure {
        return new external_single_structure([
            'check'     => new external_value(PARAM_ALPHANUMEXT, 'Check name'),
            'group'     => new external_value(PARAM_ALPHA, 'seo, aeo or geo'),
            'status'    => new external_value(PARAM_ALPHA, 'good, warning, problem or info'),
            'text'      => new external_value(PARAM_TEXT, 'Explanation'),
            'weight'    => new external_value(PARAM_INT, 'Weight in the score'),
            'isgood'    => new external_value(PARAM_BOOL, 'Status is good'),
            'iswarning' => new external_value(PARAM_BOOL, 'Status is warning'),
            'isproblem' => new external_value(PARAM_BOOL, 'Status is problem'),
            'isinfo'    => new external_value(PARAM_BOOL, 'Status is info'),
            'basis'     => new external_value(PARAM_ALPHA, 'official, research or heuristic', VALUE_DEFAULT, 'heuristic'),
            'basislabel' => new external_value(PARAM_TEXT, 'Label shown for results that are not official', VALUE_DEFAULT, ''),
            'basishelp' => new external_value(PARAM_TEXT, 'What the basis of the check means', VALUE_DEFAULT, ''),
            'hasfixes'  => new external_value(PARAM_BOOL, 'The result has fix buttons'),
            'fixes'     => new external_multiple_structure(new external_single_structure([
                'label' => new external_value(PARAM_TEXT, 'Text of the button'),
                'url'   => new external_value(PARAM_RAW, 'Page that fixes the result'),
                'type'  => new external_value(PARAM_ALPHA, 'manager, content or settings'),
            ]), 'Buttons that open the page where the result can be fixed', VALUE_DEFAULT, []),
        ]);
    }

    /**
     * The structure of the results split by group, with the score of each.
     *
     * @return external_multiple_structure
     */
    public static function groups_structure(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'key'          => new external_value(PARAM_ALPHA, 'seo, aeo or geo'),
            'name'         => new external_value(PARAM_TEXT, 'Name of the group'),
            'description'  => new external_value(PARAM_TEXT, 'What the group is about'),
            'active'       => new external_value(PARAM_BOOL, 'The group shown first'),
            'hasscore'     => new external_value(PARAM_BOOL, 'The group has a score'),
            'score'        => new external_value(PARAM_INT, 'Score 0-100'),
            'scorelevel'   => new external_value(PARAM_ALPHA, 'good, average or poor'),
            'scoregood'    => new external_value(PARAM_BOOL, 'Score is good'),
            'scoreaverage' => new external_value(PARAM_BOOL, 'Score is average'),
            'scorepoor'    => new external_value(PARAM_BOOL, 'Score is poor'),
            'hasresults'   => new external_value(PARAM_BOOL, 'The group has results'),
            'problems'     => new external_multiple_structure(self::result_structure()),
            'warnings'     => new external_multiple_structure(self::result_structure()),
            'goods'        => new external_multiple_structure(self::result_structure()),
            'infos'        => new external_multiple_structure(self::result_structure()),
        ]));
    }

    /**
     * Description of the result.
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id'           => new external_value(PARAM_INT, 'Analysis id'),
            'url'          => new external_value(PARAM_URL, 'Analysed url'),
            'score'        => new external_value(PARAM_INT, 'Score 0-100'),
            'scorelevel'   => new external_value(PARAM_ALPHA, 'good, average or poor'),
            'keyword'      => new external_value(PARAM_TEXT, 'Focus keyword'),
            'problems'     => new external_value(PARAM_INT, 'Number of problems'),
            'warnings'     => new external_value(PARAM_INT, 'Number of warnings'),
            'timeanalysed' => new external_value(PARAM_INT, 'Time of the analysis'),
            'title'        => new external_value(PARAM_TEXT, 'Title of the page'),
            'description'  => new external_value(PARAM_TEXT, 'Meta description'),
            'lang'         => new external_value(PARAM_TEXT, 'Language of the page'),
            'dir'          => new external_value(PARAM_ALPHA, 'ltr or rtl'),
            'wordcount'    => new external_value(PARAM_INT, 'Words of the main content'),
            'results'      => new external_multiple_structure(self::result_structure()),
            'groups'       => self::groups_structure(),
            'social'       => new external_multiple_structure(new external_single_structure([
                'name'  => new external_value(PARAM_TEXT, 'Property, like og:title'),
                'value' => new external_value(PARAM_TEXT, 'Value'),
            ])),
            'links'        => new external_multiple_structure(new external_single_structure([
                'href'     => new external_value(PARAM_RAW, 'Absolute link'),
                'text'     => new external_value(PARAM_TEXT, 'Link text'),
                'internal' => new external_value(PARAM_BOOL, 'Link to this site'),
            ])),
            'psienabled'   => new external_value(PARAM_BOOL, 'Whether PageSpeed Insights can be run for the page'),
            'psi'          => new external_multiple_structure(pagespeed_result::result_structure()),
            'googleactions' => new external_multiple_structure(new external_single_structure([
                'action' => new external_value(PARAM_ALPHA, 'The action'),
                'label'  => new external_value(PARAM_TEXT, 'The name of the button'),
            ]), 'Google actions available for the page'),
        ]);
    }
}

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

/*
 * External functions and service declaration for SEO
 *
 * Documentation: {@link https://moodledev.io/docs/apis/subsystems/external/description}
 *
 * @package    theme_seo
 * @category   webservice
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_seo\external\manager_footer;
use theme_seo\external\validate_links;

defined('MOODLE_INTERNAL') || die();

$functions = [
    'theme_seo_manage' => [
        'classname'    => manager_footer::class,
        'methodname'   => 'get_seo',
        'requirelogin' => true,
        'ajax'         => true,
        // Does not change the session: other requests of the page are not blocked meanwhile.
        'readonlysession' => true,
    ],
    'theme_seo_test_rewrite' => [
        'classname'    => \theme_seo\external\test_rewrite::class,
        'methodname'   => 'execute',
        'description'  => 'Test the rewrite rules of robots.txt and the sitemap.',
        'type'         => 'read',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'readonlysession' => true,
    ],
    'theme_seo_analyze_page' => [
        'classname'    => \theme_seo\external\analyze_page::class,
        'methodname'   => 'execute',
        'description'  => 'Analyse a page of the site as a search engine sees it.',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'readonlysession' => true,
    ],
    'theme_seo_preview_draft' => [
        'classname'    => \theme_seo\external\preview_draft::class,
        'methodname'   => 'execute',
        'description'  => 'Score a page and preview its search result with the settings being edited, nothing is saved.',
        'type'         => 'read',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'readonlysession' => true,
    ],
    'theme_seo_get_schema_catalogue' => [
        'classname'    => \theme_seo\external\get_schema_catalogue::class,
        'methodname'   => 'execute',
        'description'  => 'The vocabulary of schema.org the structured data editor is built from.',
        'type'         => 'read',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'readonlysession' => true,
    ],
    'theme_seo_pagespeed' => [
        'classname'    => \theme_seo\external\pagespeed_result::class,
        'methodname'   => 'execute',
        'description'  => 'Run Google PageSpeed Insights on an analysed public page.',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'readonlysession' => true,
    ],
    'theme_seo_google_action' => [
        'classname'    => \theme_seo\external\google_action::class,
        'methodname'   => 'execute',
        'description'  => 'Ask Google Search Console, Google Analytics, the Indexing API or IndexNow about a page.',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
        'readonlysession' => true,
    ],
    'theme_seo_save_meta' => [
        'classname'    => \theme_seo\external\save_meta::class,
        'methodname'   => 'execute',
        'description'  => 'Save the title and description of a page edited in the search result preview.',
        'type'         => 'write',
        'capabilities' => 'moodle/site:config',
        'ajax'         => true,
    ],
    'theme_seo_validate_link' => [
        'classname'    => validate_links::class,
        'methodname'   => 'validate_links',
        'requirelogin' => true,
        'ajax'         => true,
        // Does not change the session: other requests of the page are not blocked meanwhile.
        'readonlysession' => true,
    ],
];

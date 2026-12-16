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

/**
 * Form to manage the page seo, with a live preview of the search result and of the scores.
 *
 * @package    theme_seo
 * @copyright  2025 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use theme_seo\form\manager;
use theme_seo\seo;
use theme_seo\utils;

require('../../config.php');

require_admin();

if ($pageurl = optional_param('pageurl', null, PARAM_LOCALURL)) {
    $pageurl = new moodle_url($pageurl);
} else {
    $path = required_param('page_path', PARAM_PATH);
    $paramsstring = required_param('page_params', PARAM_TEXT);

    $pageurl = utils::get_url_from_path($path, $paramsstring);
}

$contextid = required_param('contextid', PARAM_INT);
$context = context::instance_by_id($contextid);

$url = new moodle_url('/theme/seo/manage.php', ['pageurl' => $pageurl->out(false), 'contextid' => $contextid]);

$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->add_body_class('theme-seo-manage');

$title = get_string('seomanage', 'theme_seo');
$PAGE->set_heading($title);
$PAGE->set_title($title);

$pagepath = utils::extract_url_path($pageurl);
$pageparams = utils::normalise_params($pageurl->params());

// The generated schema of the managed page, as a starting point for the admin.
$schemamarkup = null;
// It is generated without what was saved for the page, so the editor can tell what the form changes.
$_SERVER['HTTP_X_THEME_SEO_RAW'] = '1';
try {
    $targetpage = new moodle_page();
    $targetpage->set_context($context);
    $targetpage->set_url($pageurl);
    $schemamarkup = (new seo($targetpage, $pageurl))->get_default_schema_markup() ?: null;
} catch (\Throwable $e) {
    debugging('Cannot generate the default schema markup: ' . $e->getMessage(), DEBUG_DEVELOPER);
}
unset($_SERVER['HTTP_X_THEME_SEO_RAW']);

$form = new manager(null, [
    'pagepath'      => $pagepath,
    'pageparams'    => json_encode($pageparams),
    'contextid'     => $contextid,
    'schema_markup' => $schemamarkup,
]);

// Only the record of exactly this url is edited, records of other parameters stay untouched.
$records = $DB->get_records('theme_seo', ['page_path' => $pagepath]);
$record = utils::match_record($records, $pageparams, true);
if ($record) {
    $formdata = clone $record;
    $stored = seo::parse_robots($record->robots ?? '');
    foreach (seo::ROBOTS_OPTIONS as $key => $directive) {
        $formdata->{"robots_{$key}"} = \in_array($directive, $stored) ? 1 : 0;
    }
    $form->set_data($formdata);
}

if ($form->is_cancelled()) {
    redirect($pageurl);
} else if ($data = $form->get_data()) {
    $data->indexable = empty($data->indexable) ? 0 : 1;
    $data->page_path = $pagepath;
    $data->page_params = json_encode($pageparams);
    $data->contextid = $contextid;
    $data->usermodified = $USER->id;
    $data->timemodified = time();
    // When the editor of the form was used, its JSON is only a view of the entries and is not stored.
    if (isset($data->schema_markup) && (trim($data->schema_markup) === '' || optional_param('schema_synced', 0, PARAM_BOOL))) {
        $data->schema_markup = null;
    }
    // The entries of the structured data editor are cleaned before they are stored.
    $data->schema_data = manager::clean_schema_data($data->schema_data ?? null);
    $data->author = isset($data->author) && trim($data->author) !== '' ? trim($data->author) : null;
    // The chosen robots directives are stored as a comma list in one column.
    $chosen = [];
    foreach (seo::ROBOTS_OPTIONS as $key => $directive) {
        if (!empty($data->{"robots_{$key}"})) {
            $chosen[] = $directive;
        }
        unset($data->{"robots_{$key}"});
    }
    $data->robots = $chosen ? implode(',', $chosen) : null;

    if ($record) {
        $data->id = $record->id;
        $DB->update_record('theme_seo', $data);
    } else {
        unset($data->id);
        $data->timecreated = $data->timemodified;
        $DB->insert_record('theme_seo', $data);
    }

    seo::purge_cache();
    redirect($pageurl);
}

// The page the preview is about: its address as a search result shows it.
$host = (string)parse_url($pageurl->out(false), PHP_URL_HOST);
$crumbs = array_filter(explode('/', trim((string)parse_url($pageurl->out(false), PHP_URL_PATH), '/')));
$previewcontext = [
    'sitename'   => format_string($SITE->shortname, true, ['context' => context_system::instance()]),
    'displayurl' => $host . ($crumbs ? ' › ' . implode(' › ', $crumbs) : ''),
    'dir'        => right_to_left() ? 'rtl' : 'ltr',
    'pageurl'    => $pageurl->out(false),
];

$PAGE->requires->js_call_amd('theme_seo/manager_live', 'init', [[
    'url'    => $pageurl->out(false),
    'sitename' => $previewcontext['sitename'],
    'displayurl' => $previewcontext['displayurl'],
]]);
$PAGE->requires->js_call_amd('theme_seo/schema_editor', 'init', [[
    'selector' => '[data-region="schema-editor"]',
]]);

echo $OUTPUT->header();

echo $OUTPUT->render_from_template('theme_seo/manage_layout', $previewcontext + [
    'form' => $form->render(),
]);

echo $OUTPUT->footer();

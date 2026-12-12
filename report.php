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
 * Report of the SEO analyzer: the analysed pages with their score, and the details of one page.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use theme_seo\analysis\analyzer;
use theme_seo\external\analyze_page;
use theme_seo\output\analysis_table;

admin_externalpage_setup('theme_seo_report');

$id = optional_param('id', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$baseurl = new moodle_url('/theme/seo/report.php');

if ($action === 'analyse') {
    require_sesskey();
    $url = required_param('url', PARAM_LOCALURL);
    try {
        $record = analyzer::analyse_url($url);
        redirect(new moodle_url($baseurl, ['id' => $record->id]));
    } catch (moodle_exception $e) {
        redirect($baseurl, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
}

$title = get_string('analysisreport', 'theme_seo');
$PAGE->set_title($title);

if ($id) {
    $record = $DB->get_record('theme_seo_analysis', ['id' => $id], '*', MUST_EXIST);
    $record = analyzer::decode($record);
    $context = analyzer::export($record);
    $context['psi'] = analyze_page::export_psi($record->psi);
    $context['backurl'] = $baseurl->out(false);
    $context['analyseurl'] = (new moodle_url($baseurl, ['action' => 'analyse', 'url' => $record->url, 'sesskey' => sesskey()]))->out(false);
    foreach (['problem', 'warning', 'good', 'info'] as $status) {
        $context[$status . 's'] = array_values(array_filter($context['results'], fn($result) => $result['status'] === $status));
    }
    $context['analysedtime'] = userdate($record->timeanalysed);
    $context['score' . $context['scorelevel']] = true;

    $PAGE->set_url(new moodle_url($baseurl, ['id' => $id]));
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('theme_seo/analysis_details', $context);
    echo $OUTPUT->footer();
    die;
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);

echo $OUTPUT->render_from_template('theme_seo/analysis_form', [
    'action'  => $baseurl->out(false),
    'sesskey' => sesskey(),
    'wwwroot' => $CFG->wwwroot,
]);

$table = new analysis_table($baseurl);
$table->out(50, true);

echo $OUTPUT->footer();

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

namespace theme_seo\output;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/tablelib.php');

use html_writer;
use moodle_url;
use theme_seo\analysis\analyzer;

/**
 * Table of the analysed pages.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analysis_table extends \table_sql {
    /**
     * Constructor.
     *
     * @param moodle_url $baseurl
     */
    public function __construct(moodle_url $baseurl) {
        parent::__construct('theme_seo_analysis');
        $this->define_baseurl($baseurl);
        $columns = ['url', 'score', 'aeoscore', 'geoscore', 'keyword', 'problems', 'warnings', 'psiscore', 'timeanalysed', 'actions'];
        $this->define_columns($columns);
        $this->define_headers([
            get_string('pageurl', 'theme_seo'),
            get_string('seoscore', 'theme_seo'),
            get_string('aeoscore', 'theme_seo'),
            get_string('geoscore', 'theme_seo'),
            get_string('metakeyword', 'theme_seo'),
            get_string('problems', 'theme_seo'),
            get_string('warnings', 'theme_seo'),
            get_string('psi_performance', 'theme_seo'),
            get_string('analysedtime', 'theme_seo'),
            get_string('actions'),
        ]);
        $this->no_sorting('actions');
        $this->sortable(true, 'score', SORT_ASC);
        $this->set_attribute('class', 'generaltable theme-seo-analysis-table');
        $this->set_sql('id, url, score, aeoscore, geoscore, keyword, problems, warnings, psiscore, timeanalysed', '{theme_seo_analysis}', '1 = 1');
    }

    /**
     * The url, linked to the details.
     * @param \stdClass $row
     * @return string
     */
    public function col_url($row): string {
        $details = new moodle_url('/theme/seo/report.php', ['id' => $row->id]);
        return html_writer::link($details, s($row->url), ['class' => 'text-break']);
    }

    /**
     * The score as a badge.
     * @param \stdClass $row
     * @return string
     */
    public function col_score($row): string {
        return $this->score_badge($row->score);
    }

    /**
     * The AEO score of a row.
     *
     * @param stdClass $row
     * @return string
     */
    public function col_aeoscore($row): string {
        return $this->score_badge($row->aeoscore);
    }

    /**
     * The GEO score of a row.
     *
     * @param stdClass $row
     * @return string
     */
    public function col_geoscore($row): string {
        return $this->score_badge($row->geoscore);
    }

    /**
     * A score as a coloured badge, a dash when the page was analysed before the score existed.
     *
     * @param ?int $score
     * @return string
     */
    protected function score_badge(?int $score): string {
        if ($score === null) {
            return '-';
        }
        $classes = ['good' => 'bg-success', 'average' => 'bg-warning text-dark', 'poor' => 'bg-danger'];
        return html_writer::span((int)$score, 'badge ' . $classes[analyzer::score_level((int)$score)]);
    }

    /**
     * The PageSpeed score, if any.
     * @param \stdClass $row
     * @return string
     */
    public function col_psiscore($row): string {
        return $row->psiscore === null ? '-' : (string)(int)$row->psiscore;
    }

    /**
     * The time of the analysis.
     * @param \stdClass $row
     * @return string
     */
    public function col_timeanalysed($row): string {
        return userdate($row->timeanalysed, get_string('strftimedatetimeshort', 'core_langconfig'));
    }

    /**
     * Links to analyse again and to open the page.
     * @param \stdClass $row
     * @return string
     */
    public function col_actions($row): string {
        $analyse = new moodle_url('/theme/seo/report.php', ['action' => 'analyse', 'url' => $row->url, 'sesskey' => sesskey()]);
        return html_writer::link($analyse, get_string('reanalyse', 'theme_seo'), ['class' => 'btn btn-sm btn-outline-secondary me-1'])
            . html_writer::link($row->url, get_string('openpage', 'theme_seo'), ['class' => 'btn btn-sm btn-link', 'target' => '_blank']);
    }
}

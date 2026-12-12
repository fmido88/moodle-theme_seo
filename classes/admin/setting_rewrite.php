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

namespace theme_seo\admin;

use theme_seo\generator;

/**
 * Setup help for serving robots.txt and the sitemap: the rewrite rules in a modal,
 * a button testing them and the state of the files in the web root.
 *
 * It stores nothing.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_rewrite extends \admin_setting {
    /**
     * Constructor.
     *
     * @param string $name
     * @param string $visiblename
     * @param string $description
     */
    public function __construct($name, $visiblename, $description) {
        $this->nosave = true;
        parent::__construct($name, $visiblename, $description, '');
    }

    /**
     * Nothing is stored.
     * @return bool
     */
    public function get_setting() {
        return true;
    }

    /**
     * Nothing is stored.
     * @return string
     */
    public function get_defaultsetting() {
        return true;
    }

    /**
     * Nothing is stored.
     * @param mixed $data
     * @return string
     */
    public function write_setting($data) {
        return '';
    }

    /**
     * The context of the template.
     * @return array
     */
    public function export_for_template(): array {
        global $CFG;

        $rules = [];
        $hostroot = generator::get_rewrite_test_urls()['robots'];
        foreach (generator::get_rewrite_rules() as $rule) {
            $rules[] = [
                'server' => get_string('rewriteserver_' . $rule['server'], 'theme_seo'),
                'where'  => get_string('rewritewhere_' . $rule['where'], 'theme_seo',
                    ['dirroot' => $CFG->dirroot, 'host' => dirname($hostroot) . '/']),
                'rules'  => $rule['rules'],
            ];
        }

        $robotsfile = $CFG->dirroot . '/robots.txt';
        $sitemapfile = $CFG->dirroot . '/sitemap.xml';
        return [
            'uniqid'        => \html_writer::random_id('theme-seo-rewrite'),
            'rules'         => $rules,
            'enabled'       => generator::rewrite_enabled(),
            'athostroot'    => generator::is_at_host_root(),
            'dirroot'       => $CFG->dirroot,
            'files'         => [
                ['file' => $robotsfile, 'writable' => generator::can_write($robotsfile)],
                ['file' => $sitemapfile, 'writable' => generator::can_write($sitemapfile)],
            ],
            'testurls'      => array_values(generator::get_rewrite_test_urls()),
        ];
    }

    /**
     * Render the setup help.
     *
     * @param mixed $data
     * @param string $query
     * @return string
     */
    public function output_html($data, $query = '') {
        global $OUTPUT, $PAGE;
        $context = $this->export_for_template();
        $PAGE->requires->js_call_amd('theme_seo/rewrite', 'init', [$context['uniqid']]);
        $html = $OUTPUT->render_from_template('theme_seo/rewrite_setup', $context);
        return format_admin_setting($this, $this->visiblename, $html, $this->description, false, '', null, $query);
    }
}

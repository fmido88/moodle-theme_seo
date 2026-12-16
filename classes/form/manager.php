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

namespace theme_seo\form;

use theme_seo\local\schema_entries;
use theme_seo\seo;

defined('MOODLE_INTERNAL') || die();
require_once("$CFG->libdir/formslib.php");

/**
 * The form of the SEO manager of a page.
 *
 * The structured data is edited with inputs (theme_seo/schema_editor): the entries are kept in the hidden field
 * schema_data. The JSON field is for advanced users, it replaces all the structured data of the page.
 *
 * @package    theme_seo
 * @copyright  2025 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manager extends \moodleform {
    /**
     * Form definition.
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $data  = $this->_customdata;

        $overrideoptions = [
            seo::OVERRIDE_NOTEXIST => get_string('override_notexist', 'theme_seo'),
            seo::OVERRIDE_REPLACE  => get_string('override_replace', 'theme_seo'),
            seo::OVERRIDE_CONCAT   => get_string('override_concat', 'theme_seo'),
        ];

        // How the page looks in the search results.
        $mform->addElement('header', 'resultheader', get_string('resultheader', 'theme_seo'));
        $mform->setExpanded('resultheader', true);

        $mform->addElement('text', 'title', get_string('title', 'theme_seo'), ['size' => 60, 'data-seo-field' => 'title']);
        $mform->setType('title', PARAM_TEXT);
        $mform->addElement('select', 'overridetitle', get_string('overridetitle', 'theme_seo'), $overrideoptions);
        $mform->setDefault('overridetitle', seo::OVERRIDE_CONCAT);

        $mform->addElement('textarea', 'meta_description', get_string('meta_description', 'theme_seo'),
            ['rows' => 3, 'cols' => 60, 'data-seo-field' => 'meta_description']);
        $mform->setType('meta_description', PARAM_TEXT);
        $mform->addElement('select', 'overridedesc', get_string('descriptionoverride', 'theme_seo'), $overrideoptions);
        $mform->setDefault('overridedesc', seo::OVERRIDE_CONCAT);

        // The keywords: the first one is the focus keyword the checks look for.
        $mform->addElement('header', 'keywordsheader', get_string('keywordsheader', 'theme_seo'));
        $mform->setExpanded('keywordsheader', true);
        $mform->addElement('text', 'main_keyword', get_string('main_keyword', 'theme_seo'), ['size' => 40]);
        $mform->setType('main_keyword', PARAM_TEXT);
        $mform->addHelpButton('main_keyword', 'main_keyword', 'theme_seo');
        $mform->addElement('text', 'sub_keywords', get_string('sub_keywords', 'theme_seo'), ['size' => 60]);
        $mform->setType('sub_keywords', PARAM_TEXT);
        $mform->addElement('select', 'overridekeys', get_string('keywordsoverride', 'theme_seo'), $overrideoptions);
        $mform->setDefault('overridekeys', seo::OVERRIDE_CONCAT);

        // What search engines may do with the page.
        $mform->addElement('header', 'indexingheader', get_string('indexingheader', 'theme_seo'));
        $mform->setExpanded('indexingheader', false);
        $mform->addElement('checkbox', 'indexable', get_string('indexable', 'theme_seo'));
        $mform->setDefault('indexable', true);
        $mform->addElement('advcheckbox', 'insitemap', get_string('insitemap', 'theme_seo'));
        $mform->setDefault('insitemap', 1);
        foreach (array_keys(seo::ROBOTS_OPTIONS) as $key) {
            $mform->addElement('advcheckbox', "robots_{$key}", get_string("robots_{$key}", 'theme_seo'));
        }

        // The structured data: who wrote the page, and what it tells search engines and AI assistants.
        $mform->addElement('header', 'authorheader', get_string('structureddataheader', 'theme_seo'));
        $mform->setExpanded('authorheader', false);
        $mform->addElement('text', 'author', get_string('pageauthor', 'theme_seo'), ['size' => 40]);
        $mform->setType('author', PARAM_TEXT);
        $mform->addHelpButton('author', 'pageauthor', 'theme_seo');

        // The editor of the entries (questions, steps, events, sources) is built by javascript from this value.
        $mform->addElement('hidden', 'schema_data');
        $mform->setType('schema_data', PARAM_RAW);
        $mform->addElement('static', 'schema_editor', get_string('schemaentries', 'theme_seo'),
            \html_writer::div('', 'theme-seo-schema-editor', [
                'data-region' => 'schema-editor',
                'data-generated' => $data['schema_markup'] ?? '',
            ]));

        // The JSON of the whole markup, for advanced users: when it is not empty it replaces everything.
        $mform->addElement('header', 'advancedheader', get_string('advancedschemaheader', 'theme_seo'));
        $mform->setExpanded('advancedheader', false);
        $mform->addElement('textarea', 'schema_markup', get_string('schema_markup', 'theme_seo'),
            ['rows' => 12, 'cols' => 60, 'class' => 'font-monospace', 'data-region' => 'schema-json', 'dir' => 'ltr']);
        $mform->setType('schema_markup', PARAM_RAW);
        $mform->addHelpButton('schema_markup', 'schema_markup', 'theme_seo');

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('hidden', 'page_path');
        $mform->setType('page_path', PARAM_TEXT);
        $mform->setDefault('page_path', $data['pagepath']);

        $mform->addElement('hidden', 'page_params');
        $mform->setType('page_params', PARAM_TEXT);
        $mform->setDefault('page_params', $data['pageparams']);

        $mform->addElement('hidden', 'contextid');
        $mform->setType('contextid', PARAM_INT);
        $mform->setDefault('contextid', $data['contextid']);

        $this->add_action_buttons();
    }

    #[\Override()]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (isset($data['schema_markup']) && trim($data['schema_markup']) !== '') {
            $schema = json_decode($data['schema_markup'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $errors['schema_markup'] = get_string('invalidschema', 'theme_seo', json_last_error_msg());
            } else if (!\is_array($schema)) {
                $errors['schema_markup'] = get_string('invalidschema', 'theme_seo', 'not a JSON object');
            }
        }
        if (!empty($data['schema_data']) && !\is_array(json_decode($data['schema_data'], true))) {
            $errors['schema_editor'] = get_string('invalidschema', 'theme_seo', json_last_error_msg());
        }
        return $errors;
    }

    /**
     * The schema data to store: cleaned, null when the editor holds nothing.
     *
     * @param ?string $posted the json of the hidden field
     * @return ?string
     */
    public static function clean_schema_data(?string $posted): ?string {
        $clean = schema_entries::clean($posted);
        return $clean ? json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    }
}

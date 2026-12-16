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
 * Upgrade steps for SEO
 *
 * Documentation: {@link https://moodledev.io/docs/guides/upgrade}
 *
 * @package    theme_seo
 * @category   upgrade
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute the plugin upgrade steps from the given old version.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_theme_seo_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();
    if ($oldversion < 2026041201) {

        // Define field contextid to be added to theme_seo.
        $table = new xmldb_table('theme_seo');
        $field = new xmldb_field('contextid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'page_params');

        // Conditionally launch add field contextid.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('insitemap', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'overridetitle');

        // Conditionally launch add field insitemap.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('schema_markup', XMLDB_TYPE_TEXT, null, null, null, null, null, 'insitemap');

        // Conditionally launch add field schema_markup.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'schema_markup');

        // Conditionally launch add field usermodified.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'usermodified');

        // Conditionally launch add field timecreated.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated');

        // Conditionally launch add field timemodified.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $key = new xmldb_key('contextid', XMLDB_KEY_FOREIGN, ['contextid'], 'context', ['id']);

        // Launch add key contextid.
        $dbman->add_key($table, $key);

        $key = new xmldb_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);

        // Launch add key usermodified.
        $dbman->add_key($table, $key);

        // Seo savepoint reached.
        upgrade_plugin_savepoint(true, 2026041201, 'theme', 'seo');
    }

    if ($oldversion < 2026121000) {
        // The rules of robots.txt are now a setting: keep the ones written in the file, without the sitemap line.
        global $CFG;
        $file = $CFG->dirroot . '/robots.txt';
        if (get_config('theme_seo', 'robotstxt') === false && is_readable($file)) {
            $rules = preg_replace('/^[ \t]*Sitemap:.*(\r?\n)?/mi', '', (string)file_get_contents($file));
            set_config('robotstxt', trim($rules), 'theme_seo');
        }

        // Extra robots directives chosen per page.
        $table = new xmldb_table('theme_seo');
        $field = new xmldb_field('robots', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'schema_markup');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Results of the analyzer.
        $table = new xmldb_table('theme_seo_analysis');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('urlhash', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
        $table->add_field('url', XMLDB_TYPE_CHAR, '1333', null, XMLDB_NOTNULL, null, null);
        $table->add_field('score', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('keyword', XMLDB_TYPE_CHAR, '255', null, null, null, null);
        $table->add_field('problems', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('warnings', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('results', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('pagedata', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('psi', XMLDB_TYPE_TEXT, null, null, null, null, null);
        $table->add_field('psiscore', XMLDB_TYPE_INTEGER, '3', null, null, null, null);
        $table->add_field('timeanalysed', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('urlhash', XMLDB_INDEX_UNIQUE, ['urlhash']);
        $table->add_index('timeanalysed', XMLDB_INDEX_NOTUNIQUE, ['timeanalysed']);
        $table->add_index('score', XMLDB_INDEX_NOTUNIQUE, ['score']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026121000, 'theme', 'seo');
    }

    if ($oldversion < 2026121600) {
        // The scores of the answer engine (AEO) and generative engine (GEO) checks.
        $table = new xmldb_table('theme_seo_analysis');
        foreach (['aeoscore' => 'score', 'geoscore' => 'aeoscore'] as $name => $previous) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '3', null, null, null, null, $previous);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2026121600, 'theme', 'seo');
    }

    if ($oldversion < 2026121700) {
        // The author and the entries of the structured data form (questions, steps, sources) of a page.
        $table = new xmldb_table('theme_seo');
        $fields = [
            new xmldb_field('schema_data', XMLDB_TYPE_TEXT, null, null, null, null, null, 'schema_markup'),
            new xmldb_field('author', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'schema_data'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }

        upgrade_plugin_savepoint(true, 2026121700, 'theme', 'seo');
    }

    return true;
}

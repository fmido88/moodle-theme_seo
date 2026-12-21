<?php
// This file is part of Ranking block for Moodle - http://moodle.org/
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
 * Theme SEO block settings file
 *
 * @package    theme_seo
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// This line protects the file from being accessed by a URL directly.
defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/locallib.php');

// This is used for performance, we don't need to know about these settings on every page in Moodle, only when
// we are looking at the admin settings pages.
if ($ADMIN->fulltree) {
    $themes = get_list_of_themes();
    $options = [];

    foreach ($themes as $theme => $object) {
        if ($theme == 'seo') {
            continue;
        }
        $options[$theme] = $object->get_theme_name();
    }

    $settings = new admin_settingpage('themesettingseo', get_string('pluginname', 'theme_seo'));
    $select =new admin_setting_configselect(
        'theme_seo/parent',
        get_string('parenttheme', 'theme_seo'),
        get_string('parenttheme_help', 'theme_seo'),
        'boost',
        $options
    );

    $select->set_updatedcallback(function() {
        purge_caches(['theme' => true, 'other' => true, 'template' => true]);
    });

    $settings->add($select);

    // How search engines are treated by the site settings.
    $crawlernote = get_string('crawleraccess_note', 'theme_seo');
    if (!empty($CFG->autologinguests)) {
        $crawlernote .= ' ' . $OUTPUT->notification(get_string('crawleraccess_warning', 'theme_seo'), 'warning');
    }
    $settings->add(new admin_setting_heading(
        'theme_seo/crawleraccessheading',
        get_string('crawleraccessheading', 'theme_seo'),
        $crawlernote
    ));

    $settings->add(new admin_setting_configtextarea(
        'theme_seo/custompages',
        get_string('custompagessitemap', 'theme_seo'),
        get_string('custompagessitemap_desc', 'theme_seo'),
        '',
        PARAM_TEXT
    ));

    // Sharing and structured data.
    $settings->add(new admin_setting_heading(
        'theme_seo/sharingheading',
        get_string('sharingheading', 'theme_seo'),
        get_string('sharingheading_desc', 'theme_seo')
    ));

    $settings->add(new admin_setting_configtext(
        'theme_seo/twittersite',
        get_string('twittersite', 'theme_seo'),
        get_string('twittersite_desc', 'theme_seo'),
        '',
        '/^(@[A-Za-z0-9_]{1,15})?$/'
    ));

    $settings->add(new admin_setting_configstoredfile(
        'theme_seo/shareimage',
        get_string('shareimage', 'theme_seo'),
        get_string('shareimage_desc', 'theme_seo'),
        'shareimage',
        0,
        ['maxfiles' => 1, 'accepted_types' => ['web_image']]
    ));

    $settings->add(new class (
        'theme_seo/socialprofiles',
        get_string('socialprofiles', 'theme_seo'),
        get_string('socialprofiles_desc', 'theme_seo'),
        '',
        PARAM_RAW
    ) extends admin_setting_configtextarea {
        #[\Override]
        public function validate($data) {
            foreach (preg_split('/\R/', (string)$data) as $line) {
                $line = trim($line);
                if ($line !== '' && (!preg_match('#^https?://#i', $line) || clean_param($line, PARAM_URL) === '')) {
                    return get_string('socialprofiles_invalid', 'theme_seo', s($line));
                }
            }
            return true;
        }
    });

    $settings->add(new admin_setting_configtext(
        'theme_seo/defaultauthor',
        get_string('defaultauthor', 'theme_seo'),
        get_string('defaultauthor_desc', 'theme_seo'),
        '',
        PARAM_TEXT
    ));

    // Robots.txt and the sitemap.
    $settings->add(new admin_setting_heading(
        'theme_seo/robotsheading',
        get_string('robotsheading', 'theme_seo'),
        get_string('robotsheading_desc', 'theme_seo')
    ));

    $settings->add(new admin_setting_configtextarea(
        'theme_seo/robotstxt',
        get_string('robotstxt', 'theme_seo'),
        get_string('robotstxt_desc', 'theme_seo'),
        '',
        PARAM_RAW
    ));

    $settings->add(new admin_setting_configcheckbox(
        'theme_seo/rewrite',
        get_string('rewrite', 'theme_seo'),
        get_string('rewrite_desc', 'theme_seo'),
        0
    ));

    $settings->add(new \theme_seo\admin\setting_rewrite(
        'theme_seo/rewritesetup',
        get_string('rewritesetup', 'theme_seo'),
        get_string('rewritesetup_desc', 'theme_seo')
    ));

    // The analyzer.
    $settings->add(new admin_setting_heading(
        'theme_seo/analyzerheading',
        get_string('analyzerheading', 'theme_seo'),
        get_string('analyzerheading_desc', 'theme_seo', (new moodle_url('/theme/seo/report.php'))->out(false))
    ));

    $settings->add(new admin_setting_configtext(
        'theme_seo/crawlbatch',
        get_string('crawlbatch', 'theme_seo'),
        get_string('crawlbatch_desc', 'theme_seo'),
        5,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configduration(
        'theme_seo/crawlinterval',
        get_string('crawlinterval', 'theme_seo'),
        get_string('crawlinterval_desc', 'theme_seo'),
        7 * DAYSECS,
        DAYSECS
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'theme_seo/psiapikey',
        get_string('psiapikey', 'theme_seo'),
        get_string('psiapikey_desc', 'theme_seo'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'theme_seo/psidailylimit',
        get_string('psidailylimit', 'theme_seo'),
        get_string('psidailylimit_desc', 'theme_seo'),
        100,
        PARAM_INT
    ));

    // Google and the other search engines.
    $settings->add(new admin_setting_heading(
        'theme_seo/googleheading',
        get_string('googleheading', 'theme_seo'),
        ''
    ));

    $settings->add(new \theme_seo\admin\setting_serviceaccount(
        'theme_seo/googlecredentials',
        get_string('googlecredentials', 'theme_seo'),
        get_string('googlecredentials_desc', 'theme_seo'),
        ''
    ));

    $settings->add(new admin_setting_configtext(
        'theme_seo/googleproperty',
        get_string('googleproperty', 'theme_seo'),
        get_string('googleproperty_desc', 'theme_seo'),
        '',
        PARAM_RAW_TRIMMED
    ));

    $settings->add(new admin_setting_configtext(
        'theme_seo/googlega4',
        get_string('googlega4', 'theme_seo'),
        get_string('googlega4_desc', 'theme_seo'),
        '',
        PARAM_RAW_TRIMMED
    ));

    $settings->add(new admin_setting_configcheckbox(
        'theme_seo/googleindexingapi',
        get_string('googleindexingapi', 'theme_seo'),
        get_string('googleindexingapi_desc', 'theme_seo'),
        0
    ));

    $settings->add(new admin_setting_configtext(
        'theme_seo/googleindexingdaily',
        get_string('googleindexingdaily', 'theme_seo'),
        get_string('googleindexingdaily_desc', 'theme_seo'),
        200,
        PARAM_INT
    ));

    $settings->add(new admin_setting_configcheckbox(
        'theme_seo/indexnow',
        get_string('indexnow', 'theme_seo'),
        get_string('indexnow_desc', 'theme_seo', \theme_seo\google\indexnow::key_location()),
        0
    ));
}

// The report of the analyzer, next to the settings of the theme.
$ADMIN->add('themes', new admin_externalpage('theme_seo_report', get_string('analysisreport', 'theme_seo'),
    new moodle_url('/theme/seo/report.php'), 'moodle/site:config'));

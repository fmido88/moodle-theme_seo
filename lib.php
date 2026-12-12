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
 * Library functions of the SEO theme.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Serve the files of the theme: the default share image, which must be public.
 *
 * @param stdClass $course
 * @param stdClass|null $cm
 * @param context $context
 * @param string $filearea
 * @param array $args the revision, then the file name
 * @param bool $forcedownload
 * @param array $options
 * @return bool false when the file is not found (a found file is sent and the script ends)
 */
function theme_seo_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($context->contextlevel != CONTEXT_SYSTEM || $filearea !== 'shareimage') {
        send_file_not_found();
    }

    array_shift($args); // The revision only busts the browser cache.
    $filename = array_pop($args);

    $file = get_file_storage()->get_file($context->id, 'theme_seo', 'shareimage', 0, '/', $filename);
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }

    // The share image is meant for crawlers and social networks: cache it publicly.
    $options['cacheability'] = 'public';
    send_stored_file($file, DAYSECS * 60, 0, $forcedownload, $options);
}

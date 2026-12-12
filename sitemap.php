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
 * Serve the sitemap index and its parts, the web server rewrites /sitemap.xml and
 * /sitemap-seo-{part}.xml to this script.
 *
 * The files are built by the scheduled task, not on each request.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Public file for crawlers.
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require_once(__DIR__ . '/../../config.php');

use theme_seo\generator;

$part = optional_param('part', '', PARAM_RAW);
$file = generator::get_stored_file((string)$part);

if ($file === null) {
    // The header tells the rewrite test that this script answered.
    generator::send_headers('text/plain; charset=utf-8', time());
    http_response_code(404);
    echo 'Not found';
    die;
}

generator::send_headers('application/xml; charset=utf-8', (int)filemtime($file));
header('Content-Length: ' . filesize($file));
readfile($file);

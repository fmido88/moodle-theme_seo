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
 * Cache definitions for SEO
 *
 * Documentation: {@link https://docs.moodle.org/dev/Cache_API}
 *
 * @package    theme_seo
 * @category   cache
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    // Meta data computed for anonymous visitors and crawlers, keyed by md5(normalised url | language).
    // Purged when an SEO record is saved; the ttl picks up course and category edits.
    'seo' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'ttl' => 3600,
    ],
    // The page without the settings of the SEO manager, fetched once for the live preview of the manager.
    'draftbase' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'ttl' => 300,
    ],
    // Access tokens of the service account of Google.
    'googletokens' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'ttl' => 3300,
    ],
    'validlinks' => [
        'mode' => cache_store::MODE_SESSION,
    ],
];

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

namespace theme_seo\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use theme_seo\utils;

/**
 * Class validate_links.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class validate_links extends external_api {
    /**
     * Check results of this request keyed by the link without its fragment.
     * @var array[]
     */
    protected static array $validated = [];

    /**
     * Description for validate_links() parameters.
     *
     * Links are raw: a page holds mailto:, tel: or javascript: links that PARAM_URL rejects,
     * and one rejected link used to fail the whole request.
     *
     * @return external_function_parameters
     */
    public static function validate_links_parameters(): external_function_parameters {
        return new external_function_parameters([
            'links' => new external_multiple_structure(
                new external_single_structure([
                    'href' => new external_value(PARAM_RAW),
                    'text' => new external_value(PARAM_TEXT),
                ])
            ),
        ]);
    }

    /**
     * Validate a list of links.
     * @param array $links
     * @return array
     */
    public static function validate_links(array $links) {
        $links = self::validate_parameters(self::validate_links_parameters(), compact('links'))['links'];
        self::validate_context(context_system::instance());
        require_admin();

        $cache = \core_cache\cache::make('theme_seo', 'validlinks');
        foreach ($links as $i => $link) {
            $href = trim($link['href']);
            $key = sha1(preg_replace('/#.*$/', '', $href));

            if (!isset(self::$validated[$key])) {
                $cached = $cache->get($key);
                // A cached false is a broken link too, only skip entries left by older versions.
                if (\is_array($cached)) {
                    self::$validated[$key] = $cached;
                } else {
                    self::$validated[$key] = utils::check_link($href);
                    $cache->set($key, self::$validated[$key]);
                }
            }

            $result = self::$validated[$key];
            $links[$i] = [
                'href'      => $href,
                'text'      => $link['text'],
                'valid'     => $result['valid'],
                'status'    => $result['status'],
                'code'      => $result['code'],
                'finalurl'  => $result['url'],
                'clickable' => $result['status'] !== utils::LINK_SKIPPED,
            ];
        }

        return $links;
    }

    /**
     * Returns value description of validate_links().
     * @return external_multiple_structure
     */
    public static function validate_links_returns() {
        return new external_multiple_structure(
            new external_single_structure([
                'href'      => new external_value(PARAM_RAW, 'The link as found in the page'),
                'text'      => new external_value(PARAM_TEXT, 'The link text'),
                'valid'     => new external_value(PARAM_BOOL, 'Whether the link works'),
                'status'    => new external_value(PARAM_ALPHA, 'ok, redirect, login, broken, invalid, unchecked or skipped'),
                'code'      => new external_value(PARAM_INT, 'The http status code, 0 when not requested'),
                'finalurl'  => new external_value(PARAM_RAW, 'The url reached after redirects'),
                'clickable' => new external_value(PARAM_BOOL, 'Whether the link can be shown as a link'),
            ])
        );
    }
}

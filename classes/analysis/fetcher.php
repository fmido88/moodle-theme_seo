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

namespace theme_seo\analysis;

use moodle_url;

/**
 * Get a page of this site the way a search engine does: no cookie, a crawler user agent,
 * so that the site settings for crawlers (opentowebcrawlers, guest access) apply.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fetcher {
    /** Maximum size of the html read, in bytes. */
    public const MAX_SIZE = 5 * 1024 * 1024;

    /**
     * The user agent of the analyzer. MoodleBot is a crawler for Moodle; the user agents of the
     * internal requests of the theme ("(Moodle SEO)") are not used, they get a reduced head.
     * @return string
     */
    public static function get_useragent(): string {
        return \core_useragent::get_moodlebot_useragent() . ' SEOAnalyzer';
    }

    /**
     * Get a page of this site.
     *
     * @param string|moodle_url $url
     * @param bool $raw ask for the meta data without the settings saved in the SEO manager
     * @return page
     * @throws \moodle_exception when the url is not a url of this site
     */
    public static function fetch(string|moodle_url $url, bool $raw = false): page {
        global $CFG;
        require_once("$CFG->libdir/filelib.php");

        $url = new moodle_url($url);
        if (!$url->is_local_url()) {
            throw new \moodle_exception('notlocalurl', 'theme_seo');
        }
        $url = $url->out(false);

        // The built-in server of PHP serves one request at a time: asking it for a page from inside a request
        // waits for ourselves until the time out, and blocks every other request meanwhile.
        if (PHP_SAPI === 'cli-server' && !(int)getenv('PHP_CLI_SERVER_WORKERS')) {
            $page = page::from_html('', $url, $url);
            $page->code = 0;
            $page->error = get_string('fetchselfserver', 'theme_seo');
            return $page;
        }

        // The url is of this site: curl security would block a site on a local address.
        $curl = new \curl(['ignoresecurity' => true]);
        $curl->setopt([
            'CURLOPT_USERAGENT'      => self::get_useragent(),
            'CURLOPT_FOLLOWLOCATION' => true,
            'CURLOPT_MAXREDIRS'      => 5,
            'CURLOPT_CONNECTTIMEOUT' => 10,
            'CURLOPT_TIMEOUT'        => 30,
            'CURLOPT_MAXFILESIZE'    => self::MAX_SIZE,
        ]);
        if ($raw) {
            $curl->setHeader(['X-Theme-SEO-Raw: 1']);
        }
        $start = microtime(true);
        $html = (string)$curl->get($url);
        $info = $curl->get_info();

        $errno = $curl->get_errno();
        $page = page::from_html($errno ? '' : $html, $url, (string)($info['url'] ?? $url));
        // A request that failed (time out, too big...) is not a page search engines can read, whatever the status.
        $page->code = $errno ? 0 : (int)($info['http_code'] ?? 0);
        $page->error = $errno ? (string)$curl->error : '';
        $page->time = microtime(true) - $start;
        return $page;
    }
}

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

namespace theme_seo\google;

use moodle_exception;

/**
 * IndexNow: tells Bing, Yandex, Naver, Seznam and the others which pages changed. Google does not take part.
 *
 * The key proves the site is the owner of the pages: the same key is in a text file in the web root.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class indexnow {
    /** The endpoint that shares the pages with all the search engines. */
    public const ENDPOINT = 'https://api.indexnow.org/IndexNow';

    /** Most urls of one request. */
    public const MAX = 10000;

    /**
     * Whether IndexNow is turned on.
     * @return bool
     */
    public static function enabled(): bool {
        return (bool)get_config('theme_seo', 'indexnow') && self::key() !== '';
    }

    /**
     * The key, made when first needed.
     * @return string
     */
    public static function key(): string {
        $key = (string)get_config('theme_seo', 'indexnowkey');
        if (!preg_match('/^[a-f0-9]{32}$/', $key)) {
            $key = bin2hex(random_bytes(16));
            set_config('indexnowkey', $key, 'theme_seo');
        }
        return $key;
    }

    /**
     * The address of the key file.
     * @return string
     */
    public static function key_location(): string {
        global $CFG;
        return $CFG->wwwroot . '/' . self::key() . '.txt';
    }

    /**
     * Write the key file in the web root.
     *
     * @return bool false when the folder cannot be written: the admin makes the file by hand
     */
    public static function write_key_file(): bool {
        global $CFG;
        $file = $CFG->dirroot . '/' . self::key() . '.txt';
        if (file_exists($file) && trim((string)file_get_contents($file)) === self::key()) {
            return true;
        }
        return is_writable(\dirname($file)) && file_put_contents($file, self::key()) !== false;
    }

    /**
     * Submit pages.
     *
     * @param string[] $urls pages of this site
     * @return array rows for the manager
     * @throws moodle_exception
     */
    public static function submit(array $urls): array {
        global $CFG;
        if (!self::enabled()) {
            throw new moodle_exception('googlenotenabled', 'theme_seo');
        }
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST);
        $urls = array_values(array_unique(array_filter($urls, static fn($url) => parse_url($url, PHP_URL_HOST) === $host)));
        if (!$urls) {
            throw new moodle_exception('googleerror', 'theme_seo', '', 'no page of this site');
        }
        if (!self::write_key_file()) {
            throw new moodle_exception('indexnowkeyfile', 'theme_seo', '', self::key() . '.txt');
        }

        $body = json_encode([
            'host'        => $host,
            'key'         => self::key(),
            'keyLocation' => self::key_location(),
            'urlList'     => \array_slice($urls, 0, self::MAX),
        ]);
        $code = self::post($body);
        // 200 and 202 are accepted. 202: the key is being checked.
        if (!\in_array($code, [200, 202], true)) {
            throw new moodle_exception('googleerror', 'theme_seo', '', 'IndexNow answered ' . $code);
        }
        return [
            ['name' => get_string('google_sent', 'theme_seo'), 'value' => get_string('yes')],
            ['name' => get_string('google_pages', 'theme_seo'), 'value' => (string)\count($urls)],
        ];
    }

    /** @var ?callable function(string $body): int, for tests */
    protected static $transport = null;

    /**
     * Replace the transport, for tests.
     * @param ?callable $transport
     * @return void
     */
    public static function set_transport(?callable $transport): void {
        self::$transport = $transport;
    }

    /**
     * Send the request.
     *
     * @param string $body
     * @return int the http code
     */
    protected static function post(string $body): int {
        if (self::$transport) {
            return (self::$transport)($body);
        }
        global $CFG;
        require_once("$CFG->libdir/filelib.php");
        $curl = new \curl();
        $curl->setopt(['CURLOPT_CONNECTTIMEOUT' => 10, 'CURLOPT_TIMEOUT' => 30]);
        $curl->setHeader(['Content-Type: application/json; charset=utf-8']);
        $curl->post(self::ENDPOINT, $body);
        return (int)($curl->get_info()['http_code'] ?? 0);
    }
}

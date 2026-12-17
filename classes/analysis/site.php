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

/**
 * What the site says to crawlers outside of its pages: robots.txt and llms.txt, read once per site and kept for an hour.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site {
    /** @var ?callable function(string $url): array{code: int, body: string}, set by the tests */
    protected static $fetcher = null;

    /** @var site[] sites already read in this request, by origin */
    protected static array $sites = [];

    /** @var string the origin of the site: scheme, host and port */
    public string $origin = '';

    /** @var ?robots the robots.txt, null when the site has none */
    public ?robots $robots = null;

    /** @var string the content of llms.txt, empty when the site has none */
    public string $llms = '';

    /** @var string the content of sitemap.xml, empty when the site has none at the default address */
    public string $sitemap = '';

    /**
     * Replace the way files are fetched (tests).
     *
     * @param ?callable $fetcher null to fetch for real
     */
    public static function set_fetcher(?callable $fetcher): void {
        self::$fetcher = $fetcher;
        self::$sites = [];
    }

    /**
     * The site of a page.
     *
     * @param page $page
     * @return self
     */
    public static function for_page(page $page): self {
        $parts = parse_url($page->finalurl ?: $page->url);
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        return self::get($origin);
    }

    /**
     * The site of an origin.
     *
     * @param string $origin like https://example.com
     * @return self
     */
    public static function get(string $origin): self {
        if (isset(self::$sites[$origin])) {
            return self::$sites[$origin];
        }

        // Only this site is read: a redirect must not make the server fetch other addresses.
        if (self::$fetcher === null && $origin !== self::local_origin()) {
            $site = new self();
            $site->origin = $origin;
            return self::$sites[$origin] = $site;
        }

        $cache = self::$fetcher === null ? \cache::make('theme_seo', 'seo') : null;
        $key = 'site_' . sha1($origin);
        $data = $cache?->get($key);
        if (!\is_array($data)) {
            $data = [
                'robots' => self::fetch($origin . '/robots.txt'),
                'llms'   => self::fetch($origin . '/llms.txt', true),
                'sitemap' => self::fetch($origin . '/sitemap.xml', true),
            ];
            $cache?->set($key, $data);
        }

        $site = new self();
        $site->origin = $origin;
        $site->robots = $data['robots'] === null ? null : new robots($data['robots']);
        $site->llms = (string)$data['llms'];
        $site->sitemap = (string)($data['sitemap'] ?? '');
        self::$sites[$origin] = $site;
        return $site;
    }

    /**
     * The origin of this Moodle site.
     *
     * @return string
     */
    protected static function local_origin(): string {
        global $CFG;
        $parts = parse_url($CFG->wwwroot);
        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * Fetch a text file of the site.
     *
     * @param string $url
     * @param bool $text return an empty string instead of null when it is missing
     * @return ?string the content, null (or an empty string) when the file does not exist
     */
    protected static function fetch(string $url, bool $text = false): ?string {
        global $CFG;

        if (self::$fetcher !== null) {
            $result = (self::$fetcher)($url);
        } else {
            require_once("$CFG->libdir/filelib.php");
            $curl = new \curl(['ignoresecurity' => true]);
            $curl->setopt([
                'CURLOPT_USERAGENT'      => fetcher::get_useragent(),
                'CURLOPT_FOLLOWLOCATION' => true,
                'CURLOPT_MAXREDIRS'      => 3,
                'CURLOPT_CONNECTTIMEOUT' => 5,
                'CURLOPT_TIMEOUT'        => 10,
                'CURLOPT_MAXFILESIZE'    => 512 * 1024,
            ]);
            $body = (string)$curl->get($url);
            $info = $curl->get_info();
            $result = ['code' => $curl->get_errno() ? 0 : (int)($info['http_code'] ?? 0), 'body' => $body];
        }

        $found = $result['code'] >= 200 && $result['code'] < 300 && trim($result['body']) !== ''
            // A page that answers every address (a soft 404) is not a text file.
            && !preg_match('/<\s*(html|body|head)\b/i', substr($result['body'], 0, 2048));
        if (!$found) {
            return $text ? '' : null;
        }
        return $result['body'];
    }
}

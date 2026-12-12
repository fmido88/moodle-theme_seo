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

namespace theme_seo;

use moodle_url;
use XMLWriter;

/**
 * Sitemap and robots.txt generator.
 *
 * The sitemap is built from the database only, no url is requested: what a crawler may see is
 * decided from the site settings (forcelogin, opentowebcrawlers...), the course enrolment methods,
 * the blog level and the local_pg page visibility.
 *
 * Crawlers only read robots.txt at the root of the host and a sitemap may only list urls below
 * its own folder: /sitemap.xml is an index of the parts /sitemap-seo-{type}-{n}.xml.
 * The scheduled task stores them in the data folder. With the rewrite rules of the web server,
 * robots.php and sitemap.php answer these urls; without them the files are copied to $CFG->dirroot
 * when it is writable.
 *
 * @package    theme_seo
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class generator {
    /** Maximum number of urls in one sitemap part (the protocol allows 50000). */
    public const PART_SIZE = 10000;

    /** Prefix of the sitemap part files. */
    public const PART_PREFIX = 'sitemap-seo-';

    /** Header sent by robots.php and sitemap.php, to tell them from static files. */
    public const MARKER_HEADER = 'X-Theme-SEO';

    /** Sitemap protocol namespace. */
    protected const XMLNS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    /**
     * Whether a crawler is logged in as guest when it reaches a page needing login.
     * @return bool
     */
    public static function crawler_gets_guest(): bool {
        global $CFG;
        return !empty($CFG->opentowebcrawlers) || !empty($CFG->autologinguests);
    }

    /**
     * Whether pages needing no more than a guest login (front page, categories) are public.
     * @return bool
     */
    public static function site_is_public(): bool {
        global $CFG;
        return empty($CFG->forcelogin) || self::crawler_gets_guest();
    }

    /**
     * Whether search engines may index the site at all.
     * @return bool
     */
    public static function indexing_allowed(): bool {
        global $CFG;
        return (int)($CFG->allowindexing ?? 0) !== 2;
    }

    /**
     * Format one url entry.
     *
     * @param string|moodle_url $url
     * @param ?int              $lastmodified
     * @param ?string           $changefreq   daily, weekly, monthly or yearly
     * @param ?float            $priority     [0 - 1]
     * @return array{loc: string, lastmod: string, changefreq: string, priority: string}
     */
    protected function format_url(
        string|moodle_url $url,
        ?int $lastmodified = null,
        ?string $changefreq = null,
        ?float $priority = null,
    ): array {
        if ($url instanceof moodle_url) {
            $url = $url->out(false);
        }

        // Google ignores <priority> and <changefreq>, and uses <lastmod> when it is accurate.
        return [
            'loc'        => $url,
            // W3C date in UTC, independent of the server timezone.
            'lastmod'    => gmdate('Y-m-d', $lastmodified ?: time()),
            'changefreq' => $changefreq ?: 'weekly',
            'priority'   => number_format($priority ?? 0.5, 1, '.', ''),
        ];
    }

    /**
     * Get all the sitemap entries grouped by type.
     *
     * @return array<string, array[]> type => list of entries (see format_url())
     */
    public function get_entries(): array {
        if (!self::indexing_allowed()) {
            return [];
        }

        $groups = [
            'site'       => $this->get_home_entries(),
            'categories' => $this->get_category_entries(),
            'courses'    => $this->get_course_entries(),
            'blogs'      => $this->get_blog_entries(),
            'pages'      => $this->get_local_pg_entries(),
            'custom'     => $this->get_custom_entries(),
        ];

        return $this->apply_records($groups);
    }

    /**
     * The front page.
     * @return array[]
     */
    protected function get_home_entries(): array {
        global $CFG, $DB;
        if (!self::site_is_public()) {
            return [];
        }
        $home = $DB->get_field('course', 'timemodified', ['id' => SITEID]);
        return [$this->format_url($CFG->wwwroot . '/', (int)$home, 'monthly', 1.0)];
    }

    /**
     * Visible course categories.
     * @return array[]
     */
    protected function get_category_entries(): array {
        global $DB;
        if (!self::site_is_public()) {
            return [];
        }
        $entries = [];
        $categories = $DB->get_records('course_categories', ['visible' => 1], 'id', 'id, timemodified');
        foreach ($categories as $category) {
            $url = new moodle_url('/course/index.php', ['categoryid' => $category->id]);
            $entries[] = $this->format_url($url, (int)$category->timemodified, 'monthly', 0.5);
        }
        return $entries;
    }

    /**
     * Visible courses a crawler can open: with guest access (the course page) or with
     * self enrolment (the enrolment page, where course/view.php sends guests).
     * @return array[]
     */
    protected function get_course_entries(): array {
        global $DB;
        if (!self::crawler_gets_guest()) {
            // Course pages need a login, a crawler only gets the login page.
            return [];
        }

        $methods = [];
        if (enrol_is_enabled('guest')) {
            $methods[] = 'guest';
        }
        if (enrol_is_enabled('self')) {
            $methods[] = 'self';
        }
        if (empty($methods)) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($methods, SQL_PARAMS_NAMED);
        $params['siteid'] = SITEID;
        $params['enabled'] = ENROL_INSTANCE_ENABLED;

        $sql = "SELECT e.id, e.courseid, e.enrol, e.password, e.enrolstartdate, e.enrolenddate, c.timemodified
                  FROM {enrol} e
                  JOIN {course} c ON c.id = e.courseid
                 WHERE c.visible = 1 AND c.id <> :siteid
                   AND e.status = :enabled AND e.enrol $insql
              ORDER BY c.id, e.id";
        $now = time();
        $courses = [];
        $rs = $DB->get_recordset_sql($sql, $params);
        foreach ($rs as $instance) {
            if ($instance->enrol === 'guest') {
                // Guest access with a password is not open to crawlers.
                if ($instance->password !== null && $instance->password !== '') {
                    continue;
                }
            } else if (($instance->enrolstartdate && $instance->enrolstartdate > $now)
                    || ($instance->enrolenddate && $instance->enrolenddate <= $now)) {
                continue;
            }
            // Guest access wins: the course page itself is shown.
            if (!isset($courses[$instance->courseid]) || $instance->enrol === 'guest') {
                $courses[$instance->courseid] = $instance;
            }
        }
        $rs->close();

        $entries = [];
        foreach ($courses as $courseid => $instance) {
            $url = $instance->enrol === 'guest'
                ? new moodle_url('/course/view.php', ['id' => $courseid])
                : new moodle_url('/enrol/index.php', ['id' => $courseid]);
            $entries[] = $this->format_url($url, (int)$instance->timemodified, 'monthly', 0.6);
        }
        return $entries;
    }

    /**
     * Public blog entries, only when blogs are visible to the whole world.
     * @return array[]
     */
    protected function get_blog_entries(): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/blog/lib.php');
        if (empty($CFG->enableblogs) || (int)($CFG->bloglevel ?? 0) !== BLOG_GLOBAL_LEVEL || !self::site_is_public()) {
            return [];
        }
        $entries = [];
        $posts = $DB->get_records('post', ['module' => 'blog', 'publishstate' => 'public'], 'id', 'id, lastmodified');
        foreach ($posts as $post) {
            $url = new moodle_url('/blog/index.php', ['entryid' => $post->id]);
            $entries[] = $this->format_url($url, (int)$post->lastmodified, 'yearly', 0.8);
        }
        return $entries;
    }

    /**
     * Pages of local_pg that are public or open to guests.
     * @return array[]
     */
    protected function get_local_pg_entries(): array {
        global $DB;
        if (!class_exists('\local_pg\serve') || !$DB->get_manager()->table_exists('local_pg_pages')) {
            return [];
        }

        $visibility = [\local_pg\helper::PUBLIC];
        if (self::site_is_public()) {
            $visibility[] = \local_pg\helper::ALLOW_GUEST;
        }
        [$insql, $params] = $DB->get_in_or_equal($visibility, SQL_PARAMS_NAMED);
        $pages = $DB->get_records_select('local_pg_pages', "visible $insql", $params, 'parent ASC, id ASC', 'id, timemodified');

        $entries = [];
        foreach ($pages as $page) {
            try {
                $url = \local_pg\serve::make((int)$page->id, false)->get_page_url();
            } catch (\Throwable $e) {
                continue;
            }
            $entries[] = $this->format_url($url, (int)$page->timemodified, 'monthly', 0.7);
        }
        return $entries;
    }

    /**
     * The urls listed by the admin in the custompages setting.
     * @return array[]
     */
    protected function get_custom_entries(): array {
        global $CFG;
        $custompages = get_config('theme_seo', 'custompages');
        if (empty($custompages)) {
            return [];
        }

        $entries = [];
        foreach (preg_split('/\R/', $custompages) as $rawentry) {
            $page = clean_param(trim($rawentry), PARAM_LOCALURL);
            if (empty($page)) {
                continue;
            }
            try {
                $url = new moodle_url($page);
            } catch (\Throwable $e) {
                continue;
            }
            if (!$url->is_local_url()) {
                continue;
            }
            $file = $CFG->dirroot . utils::extract_url_path($url);
            if (is_dir($file)) {
                $file = rtrim($file, '/') . '/index.php';
            }
            $lastmodified = is_file($file) ? filemtime($file) : null;
            $entries[] = $this->format_url($url, $lastmodified ?: null, 'yearly');
        }
        return $entries;
    }

    /**
     * Apply the admin records: drop urls excluded from the sitemap or not indexable,
     * add the other managed urls that are not listed yet.
     *
     * @param array<string, array[]> $groups
     * @return array<string, array[]>
     */
    protected function apply_records(array $groups): array {
        global $DB;

        $records = [];
        foreach ($DB->get_records('theme_seo', null, 'id') as $record) {
            $url = utils::get_url_from_path($record->page_path, utils::decode_record_params($record->page_params));
            $records[self::url_key($url)] = ['url' => $url, 'record' => $record];
        }

        $seen = [];
        foreach ($groups as $type => $entries) {
            $kept = [];
            foreach ($entries as $entry) {
                $key = self::url_key($entry['loc']);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $record = $records[$key]['record'] ?? null;
                if ($record && (empty($record->insitemap) || empty($record->indexable))) {
                    continue;
                }
                $kept[] = $entry;
            }
            $groups[$type] = $kept;
        }

        // Pages managed by the admin that are not listed yet.
        $groups['managed'] = [];
        foreach ($records as $key => $info) {
            $record = $info['record'];
            if (isset($seen[$key]) || empty($record->insitemap) || empty($record->indexable)) {
                continue;
            }
            $seen[$key] = true;
            $groups['managed'][] = $this->format_url($info['url'], (int)$record->timemodified ?: null);
        }

        return array_filter($groups);
    }

    /**
     * A comparable key for a url: path relative to wwwroot without index.php and sorted parameters.
     *
     * @param string|moodle_url $url
     * @return string
     */
    public static function url_key(string|moodle_url $url): string {
        $url = new moodle_url($url);
        $params = utils::normalise_params($url->params());
        return utils::extract_url_path($url) . '?' . http_build_query($params);
    }

    /**
     * Split the entries into named sitemap parts.
     *
     * @param array<string, array[]> $groups as returned by get_entries()
     * @return array<string, array[]> part name (like courses-1) => entries
     */
    public function get_parts(array $groups): array {
        $parts = [];
        foreach ($groups as $type => $entries) {
            foreach (array_chunk($entries, self::PART_SIZE) as $i => $chunk) {
                $parts[$type . '-' . ($i + 1)] = $chunk;
            }
        }
        return $parts;
    }

    /**
     * The url of a sitemap part.
     * @param string $name
     * @return string
     */
    public static function get_part_url(string $name): string {
        global $CFG;
        return "{$CFG->wwwroot}/" . self::PART_PREFIX . "{$name}.xml";
    }

    /**
     * Xml document of a list of urls.
     *
     * @param array[] $entries
     * @return string
     */
    public function get_urlset_xml(array $entries): string {
        $xml = $this->start_xml('urlset');
        foreach ($entries as $entry) {
            $xml->startElement('url');
            foreach (['loc', 'lastmod', 'changefreq', 'priority'] as $field) {
                $xml->writeElement($field, (string)$entry[$field]);
            }
            $xml->endElement();
        }
        return $this->end_xml($xml);
    }

    /**
     * Xml document of the sitemap index.
     *
     * @param array<string, array[]> $parts
     * @return string
     */
    public function get_index_xml(array $parts): string {
        $xml = $this->start_xml('sitemapindex');
        foreach ($parts as $name => $entries) {
            $lastmod = max(array_map(fn($entry) => $entry['lastmod'], $entries));
            $xml->startElement('sitemap');
            $xml->writeElement('loc', self::get_part_url($name));
            $xml->writeElement('lastmod', $lastmod);
            $xml->endElement();
        }
        return $this->end_xml($xml);
    }

    /**
     * Start an xml document with the sitemap namespace.
     * @param string $root
     * @return XMLWriter
     */
    protected function start_xml(string $root): XMLWriter {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->setIndentString('  ');
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement($root);
        $xml->writeAttribute('xmlns', self::XMLNS);
        return $xml;
    }

    /**
     * Close an xml document.
     * @param XMLWriter $xml
     * @return string
     */
    protected function end_xml(XMLWriter $xml): string {
        $xml->endElement();
        $xml->endDocument();
        return $xml->outputMemory();
    }

    /**
     * Build the sitemap and store it in the data folder, where sitemap.php serves it from.
     *
     * @return array{urls: int, parts: int} counts of what was stored
     */
    public function store_sitemap(): array {
        $parts = $this->get_parts($this->get_entries());
        $dir = self::get_store_dir();

        $files = ['sitemap.xml' => $this->get_index_xml($parts)];
        foreach ($parts as $name => $entries) {
            $files[self::PART_PREFIX . $name . '.xml'] = $this->get_urlset_xml($entries);
        }
        self::replace_files($dir, $files);

        return ['urls' => array_sum(array_map('count', $parts)), 'parts' => \count($parts)];
    }

    /**
     * Folder of the stored sitemap files.
     * @return string
     */
    public static function get_store_dir(): string {
        global $CFG;
        return make_writable_directory($CFG->dataroot . '/theme_seo/sitemap');
    }

    /**
     * Whether a sitemap part name is valid, like courses-1.
     *
     * @param string $name
     * @return bool
     */
    public static function is_valid_part_name(string $name): bool {
        return (bool)preg_match('/^[a-z]+-[1-9][0-9]*$/', $name);
    }

    /**
     * Path of a stored sitemap file, building the sitemap when it was never stored.
     *
     * @param string $part empty for the index, else a part name like courses-1
     * @return ?string null when there is no such part
     */
    public static function get_stored_file(string $part = ''): ?string {
        if ($part !== '' && !self::is_valid_part_name($part)) {
            return null;
        }
        $dir = self::get_store_dir();
        if (!is_file("$dir/sitemap.xml")) {
            (new self())->store_sitemap();
        }
        $file = $part === '' ? "$dir/sitemap.xml" : $dir . '/' . self::PART_PREFIX . $part . '.xml';
        return is_file($file) ? $file : null;
    }

    /**
     * Generate the sitemap index.
     *
     * @param bool $contentonly true to only return the index, without storing anything
     * @return string the sitemap index xml
     */
    public function generate_sitemap(bool $contentonly = false): string {
        if ($contentonly) {
            return $this->get_index_xml($this->get_parts($this->get_entries()));
        }
        $this->store_sitemap();
        return file_get_contents(self::get_store_dir() . '/sitemap.xml');
    }

    /**
     * Copy the stored sitemap to a web folder, for servers without the rewrite rules.
     *
     * Only the files of this plugin are touched: sitemap.xml and sitemap-seo-*.xml.
     *
     * @param ?string $webdir defaults to $CFG->dirroot
     * @return string[] problems met, empty when all was written
     */
    public static function publish_sitemap_files(?string $webdir = null): array {
        global $CFG;
        $webdir = $webdir ?? $CFG->dirroot;
        $store = self::get_store_dir();

        $files = [];
        foreach (array_merge(["$store/sitemap.xml"], glob($store . '/' . self::PART_PREFIX . '*.xml') ?: []) as $file) {
            $files[basename($file)] = file_get_contents($file);
        }
        return self::replace_files($webdir, $files);
    }

    /**
     * Remove the sitemap files of this plugin from a web folder, when the rewrite rules serve them.
     *
     * @param ?string $webdir defaults to $CFG->dirroot
     * @return void
     */
    public static function unpublish_sitemap_files(?string $webdir = null): void {
        global $CFG;
        $webdir = $webdir ?? $CFG->dirroot;
        $files = glob($webdir . '/' . self::PART_PREFIX . '*.xml') ?: [];
        $index = "$webdir/sitemap.xml";
        // Only an index written by this plugin.
        if (is_file($index) && str_contains((string)file_get_contents($index, false, null, 0, 1024), '<sitemapindex')) {
            $files[] = $index;
        }
        foreach ($files as $file) {
            if (is_writable($file)) {
                @unlink($file);
            }
        }
    }

    /**
     * Write files to a folder, remove the sitemap parts that are gone.
     *
     * @param string $dir
     * @param array<string, string> $files file name => content
     * @return string[] problems met
     */
    protected static function replace_files(string $dir, array $files): array {
        $problems = [];
        foreach ($files as $name => $content) {
            if (!self::write_if_changed("$dir/$name", $content)) {
                $problems[] = "$dir/$name";
            }
        }
        foreach (glob($dir . '/' . self::PART_PREFIX . '*.xml') ?: [] as $old) {
            if (!isset($files[basename($old)]) && is_writable($old)) {
                @unlink($old);
            }
        }
        return $problems;
    }

    /**
     * Whether a file can be written: the file itself when it exists, else its folder.
     *
     * @param string $file
     * @return bool
     */
    public static function can_write(string $file): bool {
        return file_exists($file) ? is_writable($file) : is_dir(dirname($file)) && is_writable(dirname($file));
    }

    /**
     * Write a file only when its content changed.
     *
     * @param string $file
     * @param string $content
     * @return bool whether the file now has the content
     */
    protected static function write_if_changed(string $file, string $content): bool {
        if (is_file($file) && file_get_contents($file) === $content) {
            return true;
        }
        if (!self::can_write($file)) {
            return false;
        }
        return @file_put_contents($file, $content) !== false;
    }

    /**
     * Return the url to the sitemap.
     * @return string
     */
    public static function get_site_map_url(): string {
        global $CFG;
        return "$CFG->wwwroot/sitemap.xml";
    }

    /**
     * Whether Moodle is at the root of its host, the only place where robots.txt is read.
     * @return bool
     */
    public static function is_at_host_root(): bool {
        global $CFG;
        $path = parse_url($CFG->wwwroot, PHP_URL_PATH);
        return $path === null || $path === false || $path === '' || $path === '/';
    }

    /**
     * The path of the site below its host, like /moodle, empty at the root of the host.
     * @return string
     */
    public static function get_site_path(): string {
        global $CFG;
        return rtrim((string)parse_url($CFG->wwwroot, PHP_URL_PATH), '/');
    }

    /**
     * The rules of robots.txt without the sitemap line: the admin setting, or the default rules.
     * @return string
     */
    public static function get_robots_rules(): string {
        $rules = (string)get_config('theme_seo', 'robotstxt');
        if (trim($rules) !== '') {
            return $rules;
        }
        $path = self::get_site_path();
        $disallow = self::indexing_allowed() ? "Disallow: {$path}/admin/" : 'Disallow: /';
        return "User-agent: *\n{$disallow}";
    }

    /**
     * Build the content of robots.txt from the rules, with the sitemap line updated.
     *
     * @param ?string $rules the rules, null for get_robots_rules()
     * @return string
     */
    public static function get_robots_content(?string $rules = null): string {
        $rules = $rules ?? self::get_robots_rules();
        if (trim($rules) === '') {
            $rules = "User-agent: *\n" . (self::indexing_allowed() ? 'Disallow:' : 'Disallow: /');
        }
        $rules = str_replace("\r\n", "\n", $rules);
        $sitemapline = 'Sitemap: ' . self::get_site_map_url();

        if (preg_match('/^[ \t]*Sitemap:.*$/mi', $rules)) {
            $content = preg_replace('/^[ \t]*Sitemap:.*$/mi', $sitemapline, $rules, 1);
            return rtrim($content) . "\n";
        }

        return rtrim($rules) . "\n\n{$sitemapline}\n";
    }

    /**
     * Write robots.txt to a web folder, for servers without the rewrite rules.
     *
     * @param ?string $webdir defaults to $CFG->dirroot
     * @return bool whether the file has the content
     */
    public static function write_robots_txt(?string $webdir = null): bool {
        global $CFG;
        $webdir = $webdir ?? $CFG->dirroot;
        return self::write_if_changed("$webdir/robots.txt", self::get_robots_content());
    }

    /**
     * Get the content of robots.txt.
     *
     * Kept for the old callers: the file is written by the scheduled task only.
     *
     * @param bool $contentonly unused
     * @return string
     */
    public static function update_robots_txt(bool $contentonly = false): string {
        return self::get_robots_content();
    }

    /**
     * Whether the admin asked to serve robots.txt and the sitemap through the rewrite rules.
     * @return bool
     */
    public static function rewrite_enabled(): bool {
        return (bool)get_config('theme_seo', 'rewrite');
    }

    /**
     * The urls the rewrite rules must serve: robots.txt at the root of the host, the sitemap index and one part.
     *
     * @return array<string, string> name => url
     */
    public static function get_rewrite_test_urls(): array {
        global $CFG;
        $parts = parse_url($CFG->wwwroot);
        $host = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        return [
            'robots'  => $host . '/robots.txt',
            'sitemap' => self::get_site_map_url(),
            'part'    => self::get_part_url('site-1'),
        ];
    }

    /**
     * Check that the rewrite rules send the urls to the scripts of this plugin.
     *
     * A url passes when its response carries the header set by robots.php and sitemap.php,
     * a static file left in the web root does not have it.
     *
     * @param ?callable $fetch function(string $url): array{code: int, headers: array, error: string}, for tests
     * @return array<string, array{url: string, ok: bool, code: int, error: string}>
     */
    public static function test_rewrite(?callable $fetch = null): array {
        $fetch = $fetch ?? [self::class, 'fetch_headers'];
        $results = [];
        foreach (self::get_rewrite_test_urls() as $name => $url) {
            $response = $fetch($url);
            $headers = array_change_key_case($response['headers'] ?? [], CASE_LOWER);
            $marked = isset($headers[strtolower(self::MARKER_HEADER)]);
            // A missing part is answered by sitemap.php too, with the header and a 404.
            $ok = $marked && ($name === 'part' || (int)$response['code'] === 200);
            $results[$name] = [
                'url'   => $url,
                'ok'    => $ok,
                'code'  => (int)$response['code'],
                'error' => (string)($response['error'] ?? ''),
            ];
        }
        return $results;
    }

    /**
     * Whether all the urls of test_rewrite() pass.
     *
     * @param array $results of test_rewrite()
     * @return bool
     */
    public static function rewrite_works(array $results): bool {
        return !empty($results) && !\in_array(false, array_column($results, 'ok'), true);
    }

    /**
     * Request a url of this site and return its status and headers.
     *
     * @param string $url
     * @return array{code: int, headers: array, error: string}
     */
    public static function fetch_headers(string $url): array {
        global $CFG;
        require_once("$CFG->libdir/filelib.php");

        // The urls are built from wwwroot, curl security would block a site on a local address.
        $samehost = parse_url($url, PHP_URL_HOST) === parse_url($CFG->wwwroot, PHP_URL_HOST);
        $curl = new \curl(['ignoresecurity' => $samehost]);
        $curl->setopt([
            'CURLOPT_USERAGENT'      => \core_useragent::get_moodlebot_useragent() . ' (Moodle SEO)',
            'CURLOPT_NOBODY'         => false,
            'CURLOPT_CONNECTTIMEOUT' => 5,
            'CURLOPT_TIMEOUT'        => 15,
            'CURLOPT_FOLLOWLOCATION' => false,
        ]);
        $curl->get($url);
        $info = $curl->get_info();
        $headers = [];
        foreach ((array)$curl->getResponse() as $name => $value) {
            $headers[(string)$name] = $value;
        }
        return [
            'code'    => (int)($info['http_code'] ?? 0),
            'headers' => $headers,
            'error'   => (string)$curl->error,
        ];
    }

    /**
     * The rewrite rules for the common web servers, built from the paths of this site.
     *
     * With Apache the robots.txt rule goes to the root of the host and the sitemap rule to the folder
     * of Moodle ($CFG->dirroot): a site in an aliased folder never goes through the .htaccess of the host root.
     *
     * @return array[] list of [server, where, rules]
     */
    public static function get_rewrite_rules(): array {
        $path = self::get_site_path();
        $relpath = ltrim($path, '/');
        $relprefix = $relpath === '' ? '' : $relpath . '/';
        $sitemap = 'sitemap(?:-seo-([a-z]+-[0-9]+))?\.xml$';

        $apacherobots = "RewriteRule ^robots\\.txt\$ {$path}/theme/seo/robots.php [L]\n";
        $apachesitemap = "RewriteRule ^{$sitemap} {$path}/theme/seo/sitemap.php?part=\$1 [L]\n";

        $nginx = "rewrite ^/robots\\.txt\$ {$path}/theme/seo/robots.php last;\n"
            . "rewrite ^{$path}/{$sitemap} {$path}/theme/seo/sitemap.php?part=\$1 last;\n";

        $iis = "<rewrite>\n  <rules>\n"
            . "    <rule name=\"theme_seo robots\" stopProcessing=\"true\">\n"
            . "      <match url=\"^robots\\.txt\$\" />\n"
            . "      <action type=\"Rewrite\" url=\"{$relprefix}theme/seo/robots.php\" />\n"
            . "    </rule>\n"
            . "    <rule name=\"theme_seo sitemap\" stopProcessing=\"true\">\n"
            . "      <match url=\"^{$relprefix}{$sitemap}\" />\n"
            . "      <action type=\"Rewrite\" url=\"{$relprefix}theme/seo/sitemap.php?part={R:1}\" />\n"
            . "    </rule>\n"
            . "  </rules>\n</rewrite>\n";

        $rules = [];
        if ($path === '') {
            // One .htaccess: the root of the host is the folder of Moodle.
            $rules[] = ['server' => 'apache', 'where' => 'apache_root', 'rules' => "RewriteEngine On\n{$apacherobots}{$apachesitemap}"];
        } else {
            $rules[] = ['server' => 'apache', 'where' => 'apache_host', 'rules' => "RewriteEngine On\n{$apacherobots}"];
            $rules[] = ['server' => 'apache', 'where' => 'apache_site', 'rules' => "RewriteEngine On\n{$apachesitemap}"];
        }
        $rules[] = ['server' => 'nginx', 'where' => 'nginx', 'rules' => $nginx];
        $rules[] = ['server' => 'iis', 'where' => 'iis', 'rules' => $iis];
        return $rules;
    }

    /**
     * Send the headers shared by robots.php and sitemap.php.
     *
     * @param string $contenttype
     * @param int $lastmodified
     * @return void
     */
    public static function send_headers(string $contenttype, int $lastmodified): void {
        header('Content-Type: ' . $contenttype);
        header(self::MARKER_HEADER . ': 1');
        header('X-Robots-Tag: noindex');
        header('Cache-Control: public, max-age=3600');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastmodified) . ' GMT');
    }

    /**
     * Update the sitemap and robots.txt: store the sitemap, then either rely on the rewrite rules
     * or copy the files to the web root.
     *
     * @param ?string $webdir defaults to $CFG->dirroot
     * @param ?callable $fetch see test_rewrite(), for tests
     * @return string[] lines to report
     */
    public function update(?string $webdir = null, ?callable $fetch = null): array {
        global $CFG;
        $webdir = $webdir ?? $CFG->dirroot;

        $counts = $this->store_sitemap();
        $report = [get_string('sitemapwritten', 'theme_seo', $counts)];

        if (self::rewrite_enabled()) {
            $results = self::test_rewrite($fetch);
            if (self::rewrite_works($results)) {
                // The scripts answer, the copies in the web root would only get stale.
                self::unpublish_sitemap_files($webdir);
                $report[] = get_string('rewriteworking', 'theme_seo');
                return $report;
            }
            $failed = array_column(array_filter($results, fn($result) => !$result['ok']), 'url');
            $report[] = get_string('rewritefailed', 'theme_seo', implode(', ', $failed));
        }

        foreach (self::publish_sitemap_files($webdir) as $file) {
            $report[] = get_string('sitemapnotwritten', 'theme_seo', get_string('notwritable', 'theme_seo', $file));
        }
        if (!self::write_robots_txt($webdir)) {
            $report[] = get_string('robotsnotwritten', 'theme_seo', get_string('notwritable', 'theme_seo', "$webdir/robots.txt"));
        }
        return $report;
    }
}

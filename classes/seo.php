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

use cache;
use context;
use core\output\renderer_base;
use core_cache\cacheable_object_interface;
use core_collator;
use core_renderer;
use core_useragent;
use curl;
use html_writer;
use moodle_page;
use moodle_url;
use stdClass;
use theme_seo\local\pagetypes\base;

/**
 * SEO main class to format meta tags, title and other SEO related elements
 * Also to add.
 *
 * @package    theme_seo
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class seo implements cacheable_object_interface {
    /**
     * Moodle page instance.
     * @var moodle_page
     */
    public moodle_page $page;

    /**
     * Current page url.
     * @var moodle_url
     */
    protected moodle_url $pageurl;

    /**
     * SEO record for the current page.
     * @var object{
     *      id:              int,
     *      page_path:       string,
     *      page_params:     string,
     *      title:           string,
     *      overridetitle:   int,
     *      meta_description:string,
     *      overridedesc:    int,
     *      main_keyword:    string,
     *      sub_keywords:    string,
     *      overridekeys:    int,
     *      indexable:       int|bool
     * }
     */
    protected ?stdClass $record = null;

    /**
     * Whether the record lookup already happened (the record may still be null).
     * @var bool
     */
    protected bool $recordloaded = false;

    /**
     * Properties restored from the application cache.
     * @var string[]
     */
    protected const CACHED_PROPERTIES = [
        'record', 'recordloaded', 'indexable', 'keywords', 'description', 'schemamarkup', 'title', 'image', 'ogtype',
        'author', 'published', 'modified',
    ];

    /**
     * Extra robots directives the admin can choose per page: form field key => directive.
     * index/noindex is driven by the indexable flag, follow is the default.
     * @var string[]
     */
    public const ROBOTS_OPTIONS = [
        'nofollow'        => 'nofollow',
        'noarchive'       => 'noarchive',
        'nosnippet'       => 'nosnippet',
        'noimageindex'    => 'noimageindex',
        'notranslate'     => 'notranslate',
        'maximagepreview' => 'max-image-preview:large',
    ];

    /**
     * Url parameters that never change the content of a page, so they are not part of its canonical url.
     * @var string[]
     */
    protected const NON_CANONICAL_PARAMS = [
        'sesskey', 'lang', 'redirect', 'ignore_seo_check', 'utm_source', 'utm_medium', 'utm_campaign',
        'utm_term', 'utm_content', 'fbclid', 'gclid',
    ];

    /**
     * The image of the page (absolute or site relative url), empty to use the default image.
     * @var string
     */
    protected string $image = '';

    /**
     * The Open Graph type of the page.
     * @var string
     */
    protected string $ogtype = 'website';

    /**
     * Who wrote the page, for the meta tag of the page.
     * @var string
     */
    protected string $author = '';

    /**
     * Publication time of the page, 0 when unknown.
     * @var int
     */
    protected int $published = 0;

    /**
     * Last modification time of the page, 0 when unknown.
     * @var int
     */
    protected int $modified = 0;

    /**
     * Is the page public or not.
     * @var ?bool
     */
    protected ?bool $ispublic;

    /**
     * Is the page is indixable or not.
     * @var bool
     */
    protected bool $indexable;

    /**
     * Is the page redirect to another url for guests or not.
     * @var bool
     */
    public bool $redirect = false;

    /**
     * The meta description of the page.
     * @var string
     */
    protected string $description;

    /**
     * The meta keywords of the page.
     * @var array
     */
    protected array $keywords;

    /**
     * The schema markup as associative array.
     * @var array
     */
    protected array $schemamarkup;

    /**
     * The page title.
     * @var string
     */
    protected string $title;

    /**
     * Is the meta tags added to the page or not.
     * @var bool
     */
    protected bool $metaadded = false;

    /**
     * Redirected url for the page in case of guest.
     * @var moodle_url|null
     */
    public ?moodle_url $redirecturl = null;

    /**
     * The curl info returned from the test page.
     * @var stdClass|array
     */
    public stdClass|array $curlinfo;

    /**
     * The page context.
     * @var context
     */
    protected context $context;

    /**
     * Override only if no automatic meta generated.
     * @var int
     */
    public const OVERRIDE_NOTEXIST = 0;

    /**
     * Override the existing meta tags with the specified one.
     * @var int
     */
    public const OVERRIDE_REPLACE = 1;

    /**
     * Append the specified meta tags to the existing ones.
     * @var int
     */
    public const OVERRIDE_CONCAT = 2;

    /**
     * Cache the SEO instance for multiple calls in the same request.
     * @var self[]
     */
    protected static $cached = [];

    /**
     * User agent string.
     * @var string
     */
    protected static $useragent;

    /**
     * The content of the page as appeared to the search engine (guests).
     * @var string
     */
    protected string $content = '';

    /**
     * SEO constructor.
     * @param moodle_page|null       $page
     * @param string|moodle_url|null $pageurl
     * @param ?stdClass               $cacheddata
     * @return void
     */
    public function __construct(
        ?moodle_page $page = null,
        string|moodle_url|null $pageurl = null,
        ?stdClass $cacheddata = null,
    ) {
        global $PAGE, $DB;

        $this->page = $page ?? $PAGE;

        $this->context = $this->page->context;

        if (empty($pageurl)) {
            $pageurl = $this->page->has_set_url() ? $this->page->url : qualified_me();
        }

        // A clone keeps the slash argument, new moodle_url($url) drops it.
        $this->pageurl = $pageurl instanceof moodle_url ? clone $pageurl : new moodle_url($pageurl);

        if (self::is_testing()) {
            // Don't load cached data or perform another curl request
            // during testing to avoid infinite loop.
            return;
        }

        if (!empty($cacheddata)) {
            foreach (self::CACHED_PROPERTIES as $key) {
                if (isset($cacheddata->$key)) {
                    $this->$key = $cacheddata->$key;
                }
            }
        }

        try {
            $this->ispublic ??= $this->is_public_page();
        } catch (\Throwable $e) {
            if (AJAX_SCRIPT) {
                throw $e;
            }
            if (error_reporting() >= DEBUG_ALL) {
                $exception = get_exception_info($e);
                $exception->backtrace = format_backtrace((array)($exception->backtrace));
                $debug = '';

                foreach ($exception as $key => $value) {
                    $debug .= "$key: $value<br>";
                }
                debugging($debug, DEBUG_ALL);
            }
        }

        if (!$this->recordloaded) {
            $this->load_record();
        }
    }

    /**
     * Prepare the class to cache: only the computed meta data, never page or user state.
     * @return stdClass
     */
    public function prepare_to_cache() {
        $data = new stdClass();
        foreach (self::CACHED_PROPERTIES as $property) {
            if (isset($this->$property)) {
                $data->$property = $this->$property;
            }
        }
        return $data;
    }

    /**
     * Restore the class from the cache, for the page being rendered.
     * @param  stdClass $data
     * @return seo
     */
    public static function wake_from_cache($data) {
        return new self(null, null, $data);
    }

    /**
     * Whether the application cache may be used in this request.
     *
     * Only anonymous visitors and guests (which is what crawlers are) read or fill the cache:
     * their meta tags are the same for everyone, while the formatted text of a logged in user
     * may depend on their permissions.
     *
     * @return bool
     */
    public static function can_use_cache(): bool {
        if (AJAX_SCRIPT || CLI_SCRIPT || self::is_testing() || self::is_raw_request()) {
            return false;
        }
        return !isloggedin() || isguestuser();
    }

    /**
     * The cache key of a url: its normalised form and the current language.
     * @param  moodle_url|string $url
     * @return string
     */
    public static function get_cache_key(moodle_url|string $url): string {
        // Keep the slash argument: /local/pg/p.php/about and /local/pg/p.php/contact are different pages.
        // (new moodle_url($url) and remove_all_params() both drop it.)
        $url = $url instanceof moodle_url ? clone $url : new moodle_url($url);
        $params = utils::normalise_params($url->params());
        $url->remove_params(array_keys($url->params()));
        $url->set_anchor(null);
        $url->params($params);
        return md5($url->out(false) . '|' . current_language());
    }

    /**
     * Forget every cached SEO instance (after a record changed).
     * @return void
     */
    public static function purge_cache(): void {
        self::$cached = [];
        cache::make('theme_seo', 'seo')->purge();
    }

    /**
     * The stored SEO record applying to this page, if any.
     * @return ?stdClass
     */
    public function get_record(): ?stdClass {
        return $this->record;
    }

    /**
     * Check if the page is belonging to seo theme which probably manage page.
     * @return bool
     */
    public static function is_seo_page(): bool {
        $path = utils::extract_url_path(qualified_me());
        return strpos($path, '/theme/seo') === 0;
    }
    /**
     * Get the context of the page.
     * @return context
     */
    public function get_context(): context {
        return $this->context;
    }

    /**
     * Get the SEO instance for the specified page.
     * @param  \moodle_url|string $url
     * @param  ?moodle_page       $page
     * @return seo
     */
    public static function get(moodle_url|string $url, ?moodle_page $page = null): self {
        $key = self::get_cache_key($url);

        if (isset(self::$cached[$key])) {
            return self::$cached[$key];
        }

        if (self::can_use_cache() && ($page === null || $page === $GLOBALS['PAGE'])) {
            $seo = cache::make('theme_seo', 'seo')->get($key);
            if ($seo instanceof self) {
                self::$cached[$key] = $seo;
                return $seo;
            }
        }

        $seo = new self($page, $url);
        self::$cached[$key] = $seo;

        return $seo;
    }

    /**
     * Store the computed meta data in the application cache, for the next anonymous visitors.
     * @return void
     */
    public function update_cached(): void {
        if (!self::can_use_cache() || $this->page !== $GLOBALS['PAGE']) {
            return;
        }
        $key = self::get_cache_key($this->pageurl);
        self::$cached[$key] = $this;
        cache::make('theme_seo', 'seo')->set($key, $this);
    }

    /**
     * Set the context to extract the data from.
     * @param  context $context
     * @return void
     */
    public function set_context(context $context) {
        $this->context = $context;
    }

    /**
     * Load the SEO record for the current page.
     * @return void
     */
    private function load_record(): void {
        global $DB;

        $this->recordloaded = true;
        if (during_initial_install() || !$DB->get_manager()->table_exists('theme_seo') || self::is_raw_request()) {
            return;
        }
        $records =$DB->get_records('theme_seo', ['page_path' => $this->get_page_url_path()]);
        $this->record = utils::match_record($records, $this->get_url_params());
    }

    /**
     * Whether the request asks for the meta data without the settings saved in the SEO manager. The live preview of
     * the manager compares them with the page as it would be without them. Harmless for anyone: it only shows the
     * generated meta data, and nothing of it is cached.
     * @return bool
     */
    public static function is_raw_request(): bool {
        return !empty($_SERVER['HTTP_X_THEME_SEO_RAW']);
    }

    /**
     * Check if we are during testing request.
     * @return bool
     */
    public static function is_testing(): bool {
        if (!isset(self::$useragent)) {
            self::$useragent = core_useragent::get_user_agent_string();
        }

        return strstr(self::$useragent, '(Moodle SEO)')
            || strstr(self::$useragent, 'MoodleThemeSEO')
            || optional_param('ignore_seo_check', false, PARAM_BOOL);
    }

    /**
     * Check if this page is indexable.
     * @return bool
     */
    public function is_indexable(): bool {
        global $CFG;

        if (isset($this->indexable)) {
            return $this->indexable;
        }
        // Check if indexing is disabled in the website.
        $allowindexing = $CFG->allowindexing ?? 0;
        $loginpages = ['login-index', 'login-signup'];

        if ($allowindexing == 2 || ($allowindexing == 0 && \in_array($this->page->pagetype, $loginpages))) {
            $this->indexable = false;

            return false;
        }

        if (!empty($this->record) && isset($this->record->indexable) && !$this->record->indexable) {
            $this->indexable = false;

            return false;
        }

        $this->indexable = true;

        return true;
    }

    /**
     * Get the response that contains the page content as the crawler suppose
     * to see it.
     * @param  bool      $forpreview
     * @return ?stdClass
     */
    public function get_crawler_page_content(bool $forpreview = false): ?stdClass {
        global $CFG;
        require_once("$CFG->libdir/filelib.php");
        $curl = new curl(['ignoresecurity' => true]);
        $curl->setopt(['CURLOPT_USERAGENT' => core_useragent::get_moodlebot_useragent() . ' (Moodle SEO)']);

        $params = [
            'url'     => $this->pageurl->out(false),
            'preview' => $forpreview,
            'debug'   => false,
        ];

        $rawresponse = $curl->post((new moodle_url('/theme/seo/testpage.php', $params))->out(false));
        $curlerrno = $curl->get_errno();
        $info = $curl->get_info();

        if (!empty($curlerrno) || $info['http_code'] != 200) {
            $this->ispublic = false;

            return null;
        }

        if (!$response = json_decode($rawresponse)) {
            // Wrong response and this may be internal error
            // don't initialize $ispublic.
            // Todo: debug this if happen.
            $this->curlinfo = []; // Avoid endless loop.
            return null;
        }

        $this->ispublic = !(bool)$response->error;

        if (!$this->ispublic) {
            return $response;
        }

        $this->curlinfo = $response->info;

        $curlurl = new moodle_url($response->info->url);

        if ($curlurl->compare($this->get_url(), URL_MATCH_BASE)) {
            if (empty($response->info->redirect_url)) {
                $this->redirect = false;
            } else {
                $this->redirect = true;
                $this->redirecturl = new moodle_url($response->info->redirect_url);
            }
        } else {
            $this->redirect = true;
            $this->redirecturl = $curlurl;
        }

        $this->content = $response->cleanedcontent;

        return $response;
    }

    /**
     * Check if the page is public or not.
     * @return bool
     */
    public function is_public_page(): ?bool {
        if (isset($this->ispublic)) {
            return $this->ispublic;
        }

        if (self::is_testing()) {
            // Already reached by test page.
            return true;
        }

        if (!isloggedin() || isguestuser()) {
            // Already accessed by guest user no need to check.
            return true;
        }

        if (!AJAX_SCRIPT) {
            // Don't initialize properties unless this is Ajax.
            return null;
        }

        $this->get_crawler_page_content();

        return $this->ispublic;
    }

    /**
     * Get the preview url for the page.
     * @return \core\url
     */
    public function get_preview_url(): moodle_url {
        return new moodle_url('/theme/seo/preview.php', [
            'url'              => $this->get_url()->out(false),
            'contextid'        => $this->get_context()->id,
            'page[title]'      => $this->page->title,
            'page[heading]'    => $this->page->heading,
            'page[pagelayout]' => $this->page->pagelayout,
            'page[pagetype]'   => $this->page->pagetype,
        ]);
    }

    /**
     * Get the content of the page as appeared to the search engine.
     * @return string
     */
    public function get_content_as_guest() {
        return html_writer::div($this->content, 'seo-page-content d-none hidden', ['data-purpose' => 'seo-page-content']);
    }

    /**
     * Check if the page is redirected for guests.
     * @return bool
     */
    public function is_redirected(): ?bool {
        if (!isset($this->curlinfo) && AJAX_SCRIPT) {
            $this->is_public_page();
        }

        return $this->redirect ?? null;
    }

    /**
     * Check if the page is manageable by the SEO manager.
     * @return bool
     */
    public function is_manageable(): bool {
        return $this->is_public_page() && !$this->is_redirected();
    }

    /**
     * Check if the page is allowed to be crawled by search engines
     * and not throw error or redirect to login page.
     * @return bool
     */
    public function is_crawler_allowed(): bool {
        return $this->is_indexable() && $this->is_public_page();
    }

    /**
     * Get the page url path.
     * @return string
     */
    public function get_page_url_path(): string {
        // This is a problem if the moodle installation is in sub-path.
        // for example if the home page is like (http://example.com/moodle).
        return utils::extract_url_path($this->get_url());
    }

    /**
     * Get the page url params.
     * @return array
     */
    public function get_url_params(): array {
        $params = $this->get_url()->params();
        core_collator::ksort($params);

        return $params;
    }

    /**
     * Get the page url.
     * @return ?moodle_url
     */
    public function get_url(): ?moodle_url {
        $url = ($this->is_redirected() && !empty($this->redirecturl)) ? $this->redirecturl : $this->pageurl;

        if ($url === null) {
            return $url;
        }
        // Keep the slash argument (/local/pg/p.php/about): new moodle_url($url) and remove_all_params() drop it.
        $url = clone $url;
        $params = $url->params();
        $url->remove_params(array_keys($params));
        core_collator::ksort($params);
        $url->params($params);

        // Todo: we actully should exclude some non-important parameter like 'redirect'
        // in the homepage and other to avoid multiple instances for the same page.
        return $url;
    }

    /**
     * Get the page title.
     * @param  string $original
     * @return string
     */
    public function page_title(string $original = ''): string {
        global $SITE;

        if (isset($this->title)) {
            return $this->title;
        }

        if (empty($original)) {
            $original = $this->page->title;
        }

        $hasrecordtitle = isset($this->record->overridetitle) && !empty($this->record->title);

        if ($hasrecordtitle) {
            if ((int)($this->record->overridetitle) === self::OVERRIDE_REPLACE) {
                $this->title = utils::shorten_text(utils::format_string($this->record->title));

                return $this->title;
            }
        }

        if (!empty($original) && str_word_count($original) > 3) {
            // Already had a title.
            $pagetitle = $original;
        } else {
            if ($hasrecordtitle && (int)($this->record->overridetitle) === self::OVERRIDE_NOTEXIST) {
                $this->title = utils::shorten_text(utils::format_string($this->record->title));

                return $this->title;
            }

            $sitename = utils::format_string($SITE->fullname);

            $heading = empty($original) ? $this->page->heading : $original;

            // Override title by heading and append sitename.
            if (!empty($heading)) {
                $heading = utils::format_string($heading);
                $pagetitle = "{$heading} | {$sitename}";
            } else {
                $pagetitle = $sitename;
            }
        }

        if ($hasrecordtitle && (int)($this->record->overridetitle) === self::OVERRIDE_CONCAT) {
            $pagetitle .= ' ' . utils::format_string($this->record->title);
        }

        // Recommended charachters is 70.
        $this->title = utils::shorten_text($pagetitle);

        return $this->title;
    }

    /**
     * Parse a stored list of robots directives, dropping everything that is not an allowed option.
     * @param  ?string  $stored comma separated directives
     * @return string[] the valid directives, in the order of ROBOTS_OPTIONS
     */
    public static function parse_robots(?string $stored): array {
        $given = array_map(fn ($item) => strtolower(trim($item)), explode(',', (string)$stored));
        return array_values(array_intersect(array_values(self::ROBOTS_OPTIONS), $given));
    }

    /**
     * Convert a Moodle language code to a BCP 47 tag (pt_br becomes pt-BR).
     * @param  string $code
     * @return string
     */
    public static function to_bcp47(string $code): string {
        $code = strtolower(str_replace('-', '_', $code));
        $special = ['sr_lt' => 'sr-Latn', 'sr_cr' => 'sr-Cyrl', 'ca_valencia' => 'ca-valencia'];
        if (isset($special[$code])) {
            return $special[$code];
        }
        $parts = explode('_', $code);
        if (\count($parts) > 1 && \strlen($parts[1]) === 2 && !\in_array($code, ['de_du'])) {
            return $parts[0] . '-' . strtoupper($parts[1]);
        }
        // Informal variants such as de_du and de_kids are plain language tags.
        return $parts[0];
    }

    /**
     * Convert a Moodle language code to an Open Graph locale (ll_CC when the country is known).
     * @param  string $code
     * @return string
     */
    public static function to_og_locale(string $code): string {
        global $CFG;
        $tag = self::to_bcp47($code);
        if (str_contains($tag, '-')) {
            return str_replace('-', '_', $tag);
        }
        if (!empty($CFG->country) && preg_match('/^[A-Za-z]{2}$/', $CFG->country)) {
            return $tag . '_' . strtoupper($CFG->country);
        }
        return $tag;
    }

    /**
     * Set the page specific image (used by og:image and twitter:image).
     * @param  string $url
     * @return void
     */
    public function set_image(string $url): void {
        $this->image = $url;
    }

    /**
     * Set the Open Graph type of the page.
     * @param  string $type website, article or profile
     * @return void
     */
    public function set_og_type(string $type): void {
        $this->ogtype = $type;
    }

    /**
     * Get the absolute image url of the page: its own image, then the default share image, then the site logo.
     * @return string empty when the site has no image at all
     */
    public function get_image_url(): string {
        global $CFG;

        $image = $this->image;

        if ($image === '') {
            $file = get_config('theme_seo', 'shareimage');
            if (!empty($file)) {
                $image = moodle_url::make_pluginfile_url(
                    \context_system::instance()->id,
                    'theme_seo',
                    'shareimage',
                    theme_get_revision(),
                    '/',
                    ltrim($file, '/')
                )->out(false);
            }
        }

        if ($image === '') {
            $renderer = $this->page->get_renderer('core');
            $logo = method_exists($renderer, 'get_logo_url') ? $renderer->get_logo_url() : false;
            $image = $logo ? $logo->out(false) : '';
        }

        if ($image === '') {
            return '';
        }

        return (new moodle_url($image))->out(false);
    }

    /**
     * The clean url of the page: without session or tracking parameters and anchor.
     * @return moodle_url
     */
    public function get_canonical_url(): moodle_url {
        $url = clone $this->get_url();
        $url->remove_params(self::NON_CANONICAL_PARAMS);
        $url->set_anchor(null);
        return $url;
    }

    /**
     * Build a meta tag with escaped content.
     * @param  string $attribute name or property
     * @param  string $key
     * @param  string $content
     * @return string
     */
    protected static function meta_tag(string $attribute, string $key, string $content): string {
        return "<meta {$attribute}=\"" . s($key) . "\" content=\"" . s($content) . "\">\n";
    }

    /**
     * Turn an escaped text back to plain text, to escape it once in a tag.
     * @param  string $text
     * @return string
     */
    protected static function unescape(string $text): string {
        return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Get the canonical link and the hreflang alternates.
     * @return string
     */
    protected function get_canonical_tags(): string {
        global $CFG;

        $canonical = $this->get_canonical_url();
        $href = $canonical->out(false);
        $output = '<link rel="canonical" href="' . s($href) . "\">\n";

        if (empty($CFG->langmenu)) {
            return $output;
        }

        $languages = array_keys(get_string_manager()->get_list_of_translations());
        if (\count($languages) < 2) {
            return $output;
        }

        $seen = [];
        foreach ($languages as $code) {
            $tag = self::to_bcp47($code);
            if (isset($seen[$tag])) {
                continue;
            }
            $seen[$tag] = true;
            $alternate = clone $canonical;
            $alternate->param('lang', $code);
            $output .= '<link rel="alternate" hreflang="' . s($tag) . '" href="' . s($alternate->out(false)) . "\">\n";
        }
        $output .= '<link rel="alternate" hreflang="x-default" href="' . s($href) . "\">\n";

        return $output;
    }

    /**
     * Set who wrote the page and when, for its meta tags.
     *
     * @param string $author
     * @param int $published time, 0 when unknown
     * @param int $modified time, 0 when unknown
     * @return void
     */
    public function set_article_meta(string $author, int $published = 0, int $modified = 0): void {
        $this->author = $author;
        $this->published = $published;
        $this->modified = $modified ?: $published;
    }

    /**
     * The meta tags of the writer and the dates of the page.
     * @return string
     */
    protected function get_article_tags(): string {
        $output = '';
        if ($this->author !== '') {
            $output .= self::meta_tag('name', 'author', $this->author);
        }
        if ($this->published > 0) {
            $output .= self::meta_tag('property', 'article:published_time', date('c', $this->published));
        }
        if ($this->modified > 0) {
            $output .= self::meta_tag('property', 'article:modified_time', date('c', $this->modified));
        }
        return $output;
    }

    /**
     * Get the Open Graph and Twitter card tags.
     * @return string
     */
    protected function get_social_tags(): string {
        global $SITE;

        // The title and description are already escaped, meta_tag() escapes them.
        $title = self::unescape(strip_tags($this->page_title()));
        $description = self::unescape($this->get_description_text());
        $image = $this->get_image_url();
        $url = $this->get_canonical_url()->out(false);

        $output = self::meta_tag('property', 'og:title', $title);
        if ($description !== '') {
            $output .= self::meta_tag('property', 'og:description', $description);
        }
        $output .= self::meta_tag('property', 'og:url', $url);
        $output .= self::meta_tag('property', 'og:type', $this->ogtype);
        $output .= self::meta_tag('property', 'og:site_name', self::unescape(strip_tags(utils::format_string($SITE->fullname))));
        $output .= self::meta_tag('property', 'og:locale', self::to_og_locale(current_language()));
        if ($image !== '') {
            $output .= self::meta_tag('property', 'og:image', $image);
        }

        $output .= self::meta_tag('name', 'twitter:card', $image !== '' ? 'summary_large_image' : 'summary');
        $output .= self::meta_tag('name', 'twitter:title', $title);
        if ($description !== '') {
            $output .= self::meta_tag('name', 'twitter:description', $description);
        }
        if ($image !== '') {
            $output .= self::meta_tag('name', 'twitter:image', $image);
        }
        $handle = trim((string)get_config('theme_seo', 'twittersite'));
        if ($handle !== '') {
            $output .= self::meta_tag('name', 'twitter:site', $handle);
        }

        return $output;
    }

    /**
     * Get the robots meta tag to be added.
     * @return string
     */
    protected function get_robots_meta(): string {
        $instructions = [];
        $instructions[] = $this->is_indexable() ? 'index' : 'noindex';
        $extra = self::parse_robots($this->record->robots ?? '');
        $instructions[] = \in_array('nofollow', $extra) ? 'nofollow' : 'follow';
        foreach ($extra as $directive) {
            if ($directive !== 'nofollow') {
                $instructions[] = $directive;
            }
        }
        $content = implode(', ', $instructions);

        return "<meta name=\"robots\" content=\"$content\" />";
    }

    /**
     * Get meta tags to be added to the html head.
     * @param  mixed  $origdescritpion
     * @param  mixed  $origkeywords
     * @return string
     */
    public function pre_head_html($origdescritpion = '', $origkeywords = ''): string {
        $output = '';

        if ($this->metaadded) {
            return $output;
        }

        try {
            $output .= $this->get_robots_meta();

            // If URL should not be indexed, add the noindex meta tag to page.
            if (!$this->is_indexable()) {
                $this->metaadded = true;

                return $output;
            }

            if (self::is_testing()) {
                $this->metaadded = true;

                return $output;
            }

            if (!$this->is_loaded()) {
                $this->load_keywords($origkeywords);

                // Load schema markup and description according to page type.
                $pagetype = base::get_page_type_class($this);
                $pagetype->load($origdescritpion);

                $this->update_cached();
            }

            $output .= $this->get_keywords_meta();
            $output .= $this->get_description_meta();
            $output .= $this->get_canonical_tags();
            $output .= $this->get_social_tags();
            $output .= $this->get_article_tags();
            $output .= $this->get_schema_markup_tag();

            $this->metaadded = true;
        } catch (\Throwable $e) {
            $exception = get_exception_info($e);
            $exception->backtrace = format_backtrace($exception->backtrace, true);
            $debug = '<pre>';

            foreach ($exception as $key => $value) {
                $debug .= "$key: $value<br>\n";
            }
            $debug .= '</pre>';
            debugging($debug, DEBUG_ALL);
        }

        return $output;
    }

    /**
     * Setter for markup schema.
     * @param  array $schema
     * @return void
     */
    public function set_schema_markup(array $schema): void {
        $this->schemamarkup = $schema;
    }

    /**
     * Get the default generated markup schema for this page.
     * This is tended to be used from outside the class only.
     * @return false|string|null null if not exist and false for invalid schema
     */
    public function get_default_schema_markup(): string|false|null {
        if (!isset($this->description)) {
            // Load schema markup from a cloned instance to avoid messing with description.
            $cloned = clone $this;

            $pagetype = base::get_page_type_class($cloned);
            $pagetype->load('');
            return $cloned->get_default_schema_markup();
        }

        if (empty($this->schemamarkup)) {
            return null;
        }

        return @json_encode($this->schemamarkup, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
    /**
     * Return the meta tag of markup schema.
     * @return string
     */
    protected function get_schema_markup_tag(): string {
        if (empty($this->schemamarkup)) {
            return '';
        }

        $schema = @json_encode($this->schemamarkup, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (empty($schema)) {
            ob_start();
            var_dump($this->schemamarkup);
            $debug = ob_get_clean();
            $debug .= json_last_error_msg();
            debugging("The schema markup provided <pre>{$debug}</pre> is not valid", DEBUG_DEVELOPER);

            return '';
        }

        return "<script type=\"application/ld+json\">$schema</script>\n";
    }

    /**
     * Load the keywords.
     * @param  array|string $default
     * @return void
     */
    protected function load_keywords(array|string $default = ''): void {
        $behaviour = (int)($this->record->overridekeys ?? self::OVERRIDE_CONCAT);
        $storedkeys = $this->get_stored_keywords();

        if (!empty($storedkeys) && $behaviour === self::OVERRIDE_REPLACE) {
            $this->keywords = $storedkeys;

            return;
        }

        $defaultkeys = $this->get_default_keywords();
        $existedkeys = [];

        if (!empty($default)) {
            if (\is_string($default)) {
                $default = explode(',', $default);
            }
            $existedkeys = array_filter(array_map('trim', $default));
        }

        $keywords = array_unique([...$existedkeys, ...$defaultkeys]);

        if ($behaviour === self::OVERRIDE_NOTEXIST && \count($keywords) > 2) {
            $this->keywords = $keywords;

            return;
        }

        $this->keywords = array_unique([...$storedkeys, ...$keywords]);
    }

    /**
     * Add the keywords chosen by the author of the page (a local_pg page for example).
     *
     * They come after the keywords of the SEO record, which wins when it replaces them all,
     * and before the generated ones, so the first of them is the focus keyword.
     *
     * @param string[] $keywords
     * @return void
     */
    public function add_page_keywords(array $keywords): void {
        // Escaped like the stored keywords, the meta tag puts them in an attribute.
        $keywords = array_values(array_filter(array_map(fn($keyword) => trim(utils::format_string($keyword)), $keywords), 'strlen'));
        if (empty($keywords)) {
            return;
        }
        $storedkeys = $this->get_stored_keywords();
        if (!empty($storedkeys) && (int)($this->record->overridekeys ?? self::OVERRIDE_CONCAT) === self::OVERRIDE_REPLACE) {
            return;
        }
        $this->keywords = array_values(array_unique([...$storedkeys, ...$keywords, ...($this->keywords ?? [])]));
    }

    /**
     * Add keywords meta tag to the page.
     * @return string
     */
    protected function get_keywords_meta(): string {
        $keywords = $this->get_keywords();
        // Max recomended 10 keywords.
        $keywords = \array_slice($keywords, 0, 10);
        $keywords = array_map([utils::class, 'minify_text'], $keywords);

        return "<meta name='keywords' content='" . implode(', ', $keywords) . "'/>";
    }

    /**
     * Generate and return default keywords for this page
     * check for tags in this context and parent contexts
     * and the page title and header.
     * @return array
     */
    public function get_default_keywords() {
        $tags = self::get_tags();
        $keywords = [];

        if (\count($tags) < 5) {
            $pagetitle = $this->page->title;
            $heading = $this->page->heading;

            if (!empty($heading)) {
                $keywords = [...$keywords, ...explode('|', $heading)];
            } else if (!empty($pagetitle)) {
                $keywords = [...$keywords, ...explode('|', $pagetitle)];
            }
        }

        return array_unique(array_filter(array_map('trim', [...$keywords, ...$tags])));
    }

    /**
     * Get the keywords stored in record.
     * @return array
     */
    public function get_stored_keywords() {
        $keywords = [];

        if (isset($this->record->overridekeys)) {
            if (!empty($this->record->main_keyword)) {
                $keywords[] = trim($this->record->main_keyword);
            }

            if (!empty($this->record->sub_keywords)) {
                $subkeywords = array_filter(array_map([utils::class, 'format_string'], explode(',', $this->record->sub_keywords)));
                $keywords = array_unique([...$keywords, ...$subkeywords]);
            }
        }

        return $keywords;
    }

    /**
     * Get the keywords for the page.
     * @return array
     */
    public function get_keywords() {
        if (!empty($this->keywords)) {
            return array_unique(array_filter(array_map([utils::class, 'format_string'], $this->keywords)));
        }

        return [];
    }

    /**
     * Get the tags for the page.
     * @return array
     */
    private function get_tags() {
        global $DB;
        $keywords = [];

        // Add tags as keywords.
        if (!empty($this->context->id) && $this->context instanceof \core\context) {
            $contextsids = array_map(fn (\core\context $cont) => $cont->id, $this->context->get_parent_contexts(true));
            [$contextsql, $contextsqlparams] = $DB->get_in_or_equal($contextsids, SQL_PARAMS_NAMED);

            $subsql = "SELECT DISTINCT t.id
                        FROM {tag} t
                        JOIN {tag_instance} ti ON t.id = ti.tagid
                        JOIN {context} ctx ON ti.contextid = ctx.id
                        WHERE contextid {$contextsql}";

            $sql = "SELECT tt.id, tt.name
                    FROM ($subsql) tv
                    JOIN {tag} tt ON tt.id = tv.id";
            $tags = $DB->get_records_sql($sql, $contextsqlparams);

            foreach ($tags as $tag) {
                $keywords[] = $tag->name;
            }
        }

        return array_unique(array_filter($keywords));
    }

    /**
     * Setter for page description.
     * @param  string $generated
     * @param  string $original
     * @return void
     */
    public function set_description(string $generated, string $original = ''): void {
        $behaviour = (int)($this->record->overridedesc ?? self::OVERRIDE_CONCAT);
        $stored = '';

        if (!empty($this->record->meta_description)) {
            $stored = utils::format_text_for_meta($this->record->meta_description, 'text', FORMAT_MOODLE);
        }

        $original = !empty($original) ? utils::format_text_for_meta($original, 'text', FORMAT_MOODLE) : '';
        $generated = !empty($generated) ? utils::format_text_for_meta($generated) : '';

        $description = match(true) {
            $behaviour === self::OVERRIDE_NOTEXIST && !empty($original)   => $original,
            $behaviour === self::OVERRIDE_NOTEXIST && !empty($generated)  => $generated,
            $behaviour === self::OVERRIDE_NOTEXIST && !empty($stored)     => $stored,
            $behaviour === self::OVERRIDE_REPLACE && !empty($stored)      => $stored,
            $behaviour === self::OVERRIDE_CONCAT                          => implode(' ', [$original, $generated, $stored]),
            default                                                       => $original ?: $generated,
        };
        $this->description = $description;
    }

    /**
     * Get the description meta tag for this page.
     * @return string
     */
    protected function get_description_meta(): string {
        $description = $this->get_description_text();
        $tag = '';

        if ($description !== '') {
            $tag = "<meta name=\"description\" content=\"{$description}\">";
        }

        return $tag;
    }

    /**
     * Get the final plain (already escaped) description text of the page.
     * @return string
     */
    protected function get_description_text(): string {
        $description = $this->description ?? '';

        if (empty($description)) {
            return '';
        }

        $description = utils::format_text_for_meta($description, 'text', FORMAT_HTML);
        // Recommended 150 - 160 char.
        return utils::shorten_text($description, 160);
    }

    /**
     * Check if the description and keywords is loaded of not.
     * @return bool
     */
    protected function is_loaded(): bool {
        return isset($this->description) && !empty($this->keywords);
    }
}

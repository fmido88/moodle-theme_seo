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

/**
 * Tests of the meta tags and the structured data of the html head.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(seo::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\theme_seo\local\pagetypes\base::class)]
final class head_tags_test extends \advanced_testcase {
    /**
     * Build the head of a course page.
     *
     * @param \stdClass $course
     * @param array $extraparams parameters added to the url the seo object is built for
     * @param string $title
     * @return string
     */
    protected function course_head(\stdClass $course, array $extraparams = [], string $title = 'Physics for all learners today'): string {
        global $PAGE;
        // A new page each time: the course of a page can not change once its theme is set up.
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_title($title);
        $url = new \moodle_url('/course/view.php', ['id' => $course->id] + $extraparams);
        return (new seo($PAGE, $url))->pre_head_html();
    }

    /**
     * Find the schema nodes of a head as a list, whether a single node or a graph.
     *
     * @param string $head
     * @return array[]
     */
    protected function schema_nodes(string $head): array {
        if (!preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $head, $matches)) {
            return [];
        }
        $data = json_decode($matches[1], true);
        $this->assertIsArray($data);
        $this->assertSame('https://schema.org', $data['@context']);
        return $data['@graph'] ?? [$data];
    }

    /**
     * Find a schema node by type.
     *
     * @param string $head
     * @param string $type
     * @return array|null
     */
    protected function schema_node(string $head, string $type): ?array {
        foreach ($this->schema_nodes($head) as $node) {
            if (($node['@type'] ?? '') === $type) {
                return $node;
            }
        }
        return null;
    }

    /**
     * The canonical url drops the session key, language and anchor but keeps the content parameters.
     */
    public function test_canonical_url(): void {
        global $CFG;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $head = $this->course_head($course, ['sesskey' => 'abc123', 'lang' => 'en', 'redirect' => 0, 'section' => 2]);
        $expected = $CFG->wwwroot . '/course/view.php?id=' . $course->id . '&amp;section=2';
        $this->assertStringContainsString('<link rel="canonical" href="' . $expected . '">', $head);
        $this->assertStringNotContainsString('sesskey', $head);
        $this->assertStringContainsString('<meta property="og:url" content="' . $expected . '">', $head);
    }

    /**
     * Pages addressed by a slash argument keep it in the canonical url and in the cache key.
     */
    public function test_canonical_url_slash_argument(): void {
        global $PAGE, $CFG;
        $this->resetAfterTest();

        $PAGE->set_url(new \moodle_url('/local/pg/p.php/about', ['lang' => 'en']));
        $PAGE->set_context(\context_system::instance());
        $head = (new seo($PAGE))->pre_head_html();
        $this->assertStringContainsString('<link rel="canonical" href="' . $CFG->wwwroot . '/local/pg/p.php/about">', $head);

        $this->assertNotSame(seo::get_cache_key(new \moodle_url('/local/pg/p.php/about')),
            seo::get_cache_key(new \moodle_url('/local/pg/p.php/contact')));
    }

    /**
     * Pages that must not be indexed get only the robots tag.
     */
    public function test_noindex_page_has_only_robots(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $DB->insert_record('theme_seo', [
            'page_path' => '/course/view.php',
            'page_params' => json_encode(['id' => (string)$course->id]),
            'indexable' => 0,
            'robots' => 'noarchive',
        ]);

        $head = $this->course_head($course);
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow, noarchive" />', $head);
        $this->assertStringNotContainsString('canonical', $head);
        $this->assertStringNotContainsString('og:title', $head);
        $this->assertStringNotContainsString('application/ld+json', $head);
    }

    /**
     * Language codes become BCP 47 tags and Open Graph locales.
     */
    public function test_language_codes(): void {
        $this->resetAfterTest();
        $this->assertSame('ar', seo::to_bcp47('ar'));
        $this->assertSame('pt-BR', seo::to_bcp47('pt_br'));
        $this->assertSame('en-US', seo::to_bcp47('en_us'));
        $this->assertSame('de', seo::to_bcp47('de_du'));
        $this->assertSame('sr-Latn', seo::to_bcp47('sr_lt'));
        $this->assertSame('pt_BR', seo::to_og_locale('pt_br'));
        $this->assertSame('ar', seo::to_og_locale('ar'));
        set_config('country', 'EG');
        $this->assertSame('ar_EG', seo::to_og_locale('ar'));
    }

    /**
     * Alternates only exist when there are several languages and the language menu is on.
     */
    public function test_hreflang_alternates(): void {
        global $CFG;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        // One language: nothing.
        $CFG->langmenu = 1;
        $this->assertStringNotContainsString('hreflang', $this->course_head($course));

        // Install a minimal second language.
        make_writable_directory($CFG->langotherroot . '/ar');
        file_put_contents($CFG->langotherroot . '/ar/langconfig.php',
            "<?php\n\$string['thislanguage'] = 'Arabic';\n\$string['parentlanguage'] = '';\n");
        try {
            // The list of languages is cached.
            get_string_manager(true)->reset_caches();

            $head = $this->course_head($course);
            $base = $CFG->wwwroot . '/course/view.php?id=' . $course->id;
            $this->assertStringContainsString('<link rel="alternate" hreflang="en" href="' . $base . '&amp;lang=en">', $head);
            $this->assertStringContainsString('<link rel="alternate" hreflang="ar" href="' . $base . '&amp;lang=ar">', $head);
            $this->assertStringContainsString('<link rel="alternate" hreflang="x-default" href="' . $base . '">', $head);

            // The language menu is off.
            $CFG->langmenu = 0;
            $this->assertStringNotContainsString('hreflang', $this->course_head($course));
        } finally {
            remove_dir($CFG->langotherroot . '/ar');
            get_string_manager(true)->reset_caches();
        }
    }

    /**
     * Open Graph and Twitter tags carry the escaped title and the site data.
     */
    public function test_social_tags_are_escaped(): void {
        global $SITE;
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        $course = $this->getDataGenerator()->create_course(['summary' => 'Waves <b>and</b> "particles" explained']);
        set_config('twittersite', '@mysite', 'theme_seo');

        $head = $this->course_head($course, [], 'Fish & "Chips" course');
        $this->assertStringContainsString('<meta property="og:title" content="Fish &amp; &quot;Chips&quot; course', $head);
        $this->assertStringContainsString('<meta name="twitter:title" content="Fish &amp; &quot;Chips&quot; course', $head);
        $this->assertStringNotContainsString('content="Fish & "', $head);
        $this->assertStringContainsString('<meta property="og:type" content="website">', $head);
        $this->assertStringContainsString('<meta property="og:locale" content="en">', $head);
        $this->assertStringContainsString('property="og:site_name"', $head);
        $this->assertStringContainsString('<meta property="og:description" content="Waves and &quot;particles&quot; explained">', $head);
        $this->assertStringContainsString('<meta name="twitter:description" content="Waves and &quot;particles&quot; explained">', $head);
        $this->assertStringContainsString('<meta name="twitter:site" content="@mysite">', $head);
        // No image anywhere: a small card.
        $this->assertStringContainsString('<meta name="twitter:card" content="summary">', $head);
        $this->assertStringNotContainsString('og:image', $head);
        $this->assertStringNotContainsString('twitter:image', $head);
    }

    /**
     * The image is the page image, then the default share image, then the site logo.
     */
    public function test_image_fallback_order(): void {
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        $course = $this->getDataGenerator()->create_course();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $fs = get_file_storage();
        $syscontext = \context_system::instance();

        // The site logo comes last.
        set_config('logo', '/logo.png', 'core_admin');
        $head = $this->course_head($course);
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="[^"]*/core_admin/logo/[^"]*logo\.png">#', $head);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $head);

        // The default share image replaces the logo.
        $fs->create_file_from_string([
            'contextid' => $syscontext->id, 'component' => 'theme_seo', 'filearea' => 'shareimage',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'share.png',
        ], $png);
        set_config('shareimage', '/share.png', 'theme_seo');
        $head = $this->course_head($course);
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="[^"]*/theme_seo/shareimage/[^"]*share\.png">#', $head);
        $this->assertStringContainsString('<meta name="twitter:image" content="', $head);
        // The logo still belongs to the organisation node of the markup, but not to the share image.
        $this->assertDoesNotMatchRegularExpression('#<meta (property="og:image"|name="twitter:image") content="[^"]*core_admin/logo#', $head);

        // The course image comes first.
        $fs->create_file_from_string([
            'contextid' => \context_course::instance($course->id)->id, 'component' => 'course', 'filearea' => 'overviewfiles',
            'itemid' => 0, 'filepath' => '/', 'filename' => 'cover.png',
        ], $png);
        $head = $this->course_head($course);
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="[^"]*/course/overviewfiles/cover\.png">#', $head);
        $this->assertStringNotContainsString('shareimage', $head);
    }

    /**
     * Extra robots directives of the record are added, unknown ones are dropped.
     */
    public function test_robots_directives(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $this->assertSame(['noarchive', 'nosnippet'], seo::parse_robots(' NoSnippet, bogus ,noarchive,,index'));
        $this->assertSame([], seo::parse_robots(null));

        $this->assertStringContainsString('<meta name="robots" content="index, follow" />', $this->course_head($course));
        seo::purge_cache();

        $DB->insert_record('theme_seo', [
            'page_path' => '/course/view.php',
            'page_params' => json_encode(['id' => (string)$course->id]),
            'robots' => 'noarchive,bogus,nofollow,max-image-preview:large,noindex',
        ]);
        $head = $this->course_head($course);
        $this->assertStringContainsString(
            '<meta name="robots" content="index, nofollow, noarchive, max-image-preview:large" />',
            $head
        );
        $this->assertStringNotContainsString('bogus', $head);
        $this->assertStringNotContainsString('noindex', $head);
    }

    /**
     * A course category is a collection page and has a breadcrumb.
     */
    public function test_coursecat_schema(): void {
        global $CFG, $PAGE;
        $this->resetAfterTest();
        // Visitors who are not logged in see the category only when the site does not force the login.
        $CFG->forcelogin = 0;
        $category = $this->getDataGenerator()->create_category(['name' => 'Sciences']);

        $PAGE->set_context(\context_coursecat::instance($category->id));
        $PAGE->set_url('/course/index.php', ['categoryid' => $category->id]);
        $PAGE->set_title('Sciences courses for everyone');
        $PAGE->navbar->add('Courses', new \moodle_url('/course/index.php'));
        $PAGE->navbar->add('Sciences', new \moodle_url('/course/index.php', ['categoryid' => $category->id]));
        $head = (new seo($PAGE, $PAGE->url))->pre_head_html();

        $node = $this->schema_node($head, 'CollectionPage');
        $this->assertNotNull($node);
        $this->assertSame('Sciences', $node['name']);
        $this->assertStringContainsString('categoryid=' . $category->id, $node['url']);

        $crumbs = $this->schema_node($head, 'BreadcrumbList');
        $this->assertNotNull($crumbs);
        $this->assertGreaterThanOrEqual(2, count($crumbs['itemListElement']));
        $this->assertSame(1, $crumbs['itemListElement'][0]['position']);
        foreach ($crumbs['itemListElement'] as $element) {
            $this->assertSame('ListItem', $element['@type']);
            $this->assertStringStartsWith('http', $element['item']);
        }
    }

    /**
     * A profile is a profile page of a person, without private data.
     */
    public function test_profile_schema(): void {
        global $CFG, $PAGE;
        $this->resetAfterTest();
        // Profiles are public only when the site does not force the login, for profiles too.
        $CFG->forcelogin = 0;
        $CFG->forceloginforprofiles = 0;
        $this->setAdminUser();
        $user = $this->getDataGenerator()->create_user([
            'firstname' => 'Ada', 'lastname' => 'Lovelace', 'email' => 'ada.private@example.com',
            'description' => 'Mathematician and writer', 'phone1' => '0123456789',
        ]);

        $PAGE->set_context(\context_user::instance($user->id));
        $PAGE->set_url('/user/profile.php', ['id' => $user->id]);
        $PAGE->set_title('Ada Lovelace profile page here');
        $head = (new seo($PAGE, $PAGE->url))->pre_head_html();

        $profile = $this->schema_node($head, 'ProfilePage');
        $this->assertNotNull($profile);
        $this->assertSame('Person', $profile['mainEntity']['@type']);
        $this->assertSame('Ada Lovelace', $profile['mainEntity']['name']);
        $this->assertStringContainsString('<meta property="og:type" content="profile">', $head);
        $this->assertStringNotContainsString('ada.private@example.com', $head);
        $this->assertStringNotContainsString('0123456789', $head);

        // Profiles are not public: no profile markup.
        $CFG->forceloginforprofiles = 1;
        $PAGE->set_title('Ada Lovelace profile again here');
        $head = (new seo($PAGE, new \moodle_url($PAGE->url, ['x' => 1])))->pre_head_html();
        $this->assertNull($this->schema_node($head, 'ProfilePage'));
        $this->assertStringNotContainsString('"Person"', $head);
        $this->assertStringNotContainsString('ada.private@example.com', $head);
    }

    /**
     * A public blog entry is a blog posting by its author.
     */
    public function test_blog_schema(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/blog/lib.php');
        $this->resetAfterTest();
        // Nobody is signed in: blogs have to be open to the world.
        set_config('forcelogin', 0);
        set_config('bloglevel', BLOG_GLOBAL_LEVEL);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Grace', 'lastname' => 'Hopper']);
        $entry = $this->getDataGenerator()->get_plugin_generator('core_blog')->create_entry([
            'userid' => $user->id,
            'subject' => 'Compilers explained',
            'body' => 'How compilers turn code into programs',
            'publishstate' => 'public',
        ]);

        $PAGE->set_context(\context_system::instance());
        $url = new \moodle_url('/blog/index.php', ['entryid' => $entry->id]);
        $PAGE->set_url($url);
        $PAGE->set_title('Compilers explained entry here');
        $head = (new seo($PAGE, $url))->pre_head_html();

        $node = $this->schema_node($head, 'BlogPosting');
        $this->assertNotNull($node);
        $this->assertSame('Compilers explained', $node['headline']);
        $this->assertSame('Grace Hopper', $node['author']['name']);
        $this->assertSame('Person', $node['author']['@type']);
        $this->assertNotEmpty($node['datePublished']);
        $this->assertNotEmpty($node['dateModified']);
        $this->assertStringContainsString('entryid=' . $entry->id, $node['url']);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $head);
    }

    /**
     * A page of local_pg is a web page.
     */
    public function test_local_pg_schema(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        if (!class_exists('\local_pg\context\page') || !$DB->get_manager()->table_exists('local_pg_pages')) {
            $this->markTestSkipped('local_pg is not installed');
        }

        $id = $DB->insert_record('local_pg_pages', [
            'shortname' => 'about-us',
            'header' => 'About us',
            'layout' => 'frontpage',
            'content' => '<p>We teach physics.</p><img src="https://example.com/team.png" alt="">',
            'contentformat' => FORMAT_HTML,
            'visible' => \local_pg\helper::PUBLIC,
            'timecreated' => time(),
            'timemodified' => 1700000000,
        ]);

        if (method_exists(\local_pg\helper::class, 'purge_caches')) {
            // Ids are reused between tests, forget the pages served by the previous ones.
            \local_pg\helper::purge_caches();
        }

        $PAGE->set_context(\local_pg\context\page::instance($id));
        $url = new \moodle_url('/local/pg/p.php', ['id' => $id]);
        $PAGE->set_url($url);
        $PAGE->set_title('About us page of the site');
        $head = (new seo($PAGE, $url))->pre_head_html();

        $node = $this->schema_node($head, 'WebPage');
        $this->assertNotNull($node);
        $this->assertSame('About us', $node['name']);
        $this->assertSame(date('c', 1700000000), $node['dateModified']);
        $this->assertSame('https://example.com/team.png', $node['image']);
        $this->assertStringContainsString('<meta property="og:image" content="https://example.com/team.png">', $head);
    }

    /**
     * The meta data written by the author of a local_pg page wins over the generated ones.
     */
    public function test_local_pg_meta(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        if (!class_exists('\local_pg\context\page') || !method_exists('\local_pg\serve', 'get_meta')) {
            $this->markTestSkipped('local_pg 1.5 is not installed');
        }

        $id = $DB->insert_record('local_pg_pages', [
            'shortname' => 'courses-page',
            'header' => 'Our courses',
            'layout' => 'frontpage',
            'content' => '<p>Generated text of the page.</p><img src="https://example.com/content.png" alt="">',
            'contentformat' => FORMAT_HTML,
            'visible' => \local_pg\helper::PUBLIC,
            'metadescription' => 'Online physics courses for every level.',
            'metakeywords' => 'physics courses, online learning',
            'metaimage' => 'https://example.com/share.png',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        // Ids are reused between tests, forget the pages served by the previous ones.
        \local_pg\helper::purge_caches();

        $PAGE->set_context(\local_pg\context\page::instance($id));
        $url = new \moodle_url('/local/pg/p.php', ['id' => $id]);
        $PAGE->set_url($url);
        $PAGE->set_title('Our courses');
        $head = (new seo($PAGE, $url))->pre_head_html();

        $this->assertStringContainsString('<meta name="description" content="Online physics courses for every level.">', $head);
        $this->assertStringNotContainsString('Generated text', $head);
        $this->assertMatchesRegularExpression("/<meta name='keywords' content='physics courses, online learning/", $head);
        $this->assertStringContainsString('<meta property="og:image" content="https://example.com/share.png">', $head);

        // Without a share image, the first image of the content is used, even with a written description.
        $DB->set_field('local_pg_pages', 'metaimage', null, ['id' => $id]);
        $DB->set_field('local_pg_pages', 'metakeywords', "children's courses", ['id' => $id]);
        \local_pg\helper::purge_caches('courses-page');
        $head = (new seo($PAGE, $url))->pre_head_html();
        $this->assertStringContainsString('<meta property="og:image" content="https://example.com/content.png">', $head);
        $this->assertStringContainsString('<meta name="description" content="Online physics courses for every level.">', $head);
        $this->assertStringContainsString('children&#039;s courses', $head);
    }

    /**
     * The front page has the organization and the website with its search action.
     */
    public function test_front_page_schema(): void {
        global $CFG, $PAGE;
        $this->resetAfterTest();
        set_config('socialprofiles', "https://example.org/mysite\nnot a url\n\nhttps://example.net/mysite", 'theme_seo');

        $PAGE->set_context(\context_system::instance());
        $PAGE->set_url('/');
        $PAGE->set_title('Front page of the site');
        $head = (new seo($PAGE, new \moodle_url('/', ['redirect' => 0])))->pre_head_html();

        $types = array_column($this->schema_nodes($head), '@type');
        $this->assertContains('Organization', $types);
        $this->assertContains('WebSite', $types);
        $this->assertNotContains('BreadcrumbList', $types);

        $organization = $this->schema_node($head, 'Organization');
        $this->assertSame(['https://example.org/mysite', 'https://example.net/mysite'], $organization['sameAs']);

        $website = $this->schema_node($head, 'WebSite');
        $this->assertSame('SearchAction', $website['potentialAction']['@type']);
        $this->assertSame(
            $CFG->wwwroot . '/course/search.php?search={search_term_string}',
            $website['potentialAction']['target']['urlTemplate']
        );
        $this->assertStringNotContainsString('redirect', $head);
    }

    /**
     * A schema markup stored for the page still replaces everything generated.
     */
    public function test_stored_schema_wins(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $DB->insert_record('theme_seo', [
            'page_path' => '/course/view.php',
            'page_params' => json_encode(['id' => (string)$course->id]),
            'schema_markup' => '{"@context":"https://schema.org","@type":"Course","name":"Custom name"}',
        ]);

        $head = $this->course_head($course);
        $nodes = $this->schema_nodes($head);
        $this->assertCount(1, $nodes);
        $this->assertSame('Custom name', $nodes[0]['name']);
        $this->assertStringNotContainsString('BreadcrumbList', $head);
    }
}

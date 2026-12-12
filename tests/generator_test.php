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
 * Tests of the sitemap and robots.txt generator. Nothing is requested over http and no file is written.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(generator::class)]
final class generator_test extends \advanced_testcase {
    /**
     * All the urls of the sitemap.
     *
     * @return string[]
     */
    private function get_locs(): array {
        $locs = [];
        foreach ((new generator())->get_entries() as $entries) {
            foreach ($entries as $entry) {
                $locs[] = $entry['loc'];
            }
        }
        return $locs;
    }

    /**
     * Set the status of an enrolment method of a course.
     *
     * @param int $courseid
     * @param string $enrol
     * @param int $status
     * @param array $extra other fields to set
     */
    private function set_enrol(int $courseid, string $enrol, int $status, array $extra = []): void {
        global $DB;
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => $enrol]);
        if (!$instance) {
            $plugin = enrol_get_plugin($enrol);
            $plugin->add_instance(get_course($courseid), ['status' => $status] + $extra);
            return;
        }
        $DB->update_record('enrol', (object)(['id' => $instance->id, 'status' => $status] + $extra));
    }

    /**
     * Courses are listed when a crawler can open them: guest access shows the course page,
     * self enrolment the enrolment page. Hidden courses and guest access with a password are left out.
     */
    public function test_courses(): void {
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        set_config('opentowebcrawlers', 1);

        $gen = $this->getDataGenerator();
        $guest = $gen->create_course();
        $self = $gen->create_course();
        $hidden = $gen->create_course(['visible' => 0]);
        $password = $gen->create_course();
        $closed = $gen->create_course();
        $both = $gen->create_course();

        $this->set_enrol($guest->id, 'guest', ENROL_INSTANCE_ENABLED);
        $this->set_enrol($self->id, 'self', ENROL_INSTANCE_ENABLED);
        $this->set_enrol($hidden->id, 'guest', ENROL_INSTANCE_ENABLED);
        $this->set_enrol($password->id, 'guest', ENROL_INSTANCE_ENABLED, ['password' => 'secret']);
        $this->set_enrol($both->id, 'guest', ENROL_INSTANCE_ENABLED);
        $this->set_enrol($both->id, 'self', ENROL_INSTANCE_ENABLED);

        $locs = $this->get_locs();
        $this->assertContains((new \moodle_url('/course/view.php', ['id' => $guest->id]))->out(false), $locs);
        $this->assertContains((new \moodle_url('/enrol/index.php', ['id' => $self->id]))->out(false), $locs);
        $this->assertContains((new \moodle_url('/course/view.php', ['id' => $both->id]))->out(false), $locs);
        $this->assertNotContains((new \moodle_url('/enrol/index.php', ['id' => $both->id]))->out(false), $locs);
        foreach ([$hidden, $password, $closed] as $course) {
            $this->assertNotContains((new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false), $locs);
            $this->assertNotContains((new \moodle_url('/enrol/index.php', ['id' => $course->id]))->out(false), $locs);
        }

        // Without a guest session for crawlers the course pages are behind the login page.
        set_config('opentowebcrawlers', 0);
        set_config('autologinguests', 0);
        $locs = $this->get_locs();
        $this->assertNotContains((new \moodle_url('/course/view.php', ['id' => $guest->id]))->out(false), $locs);
        $this->assertContains((new \moodle_url('/'))->out(false), $locs);
    }

    /**
     * With forcelogin and no guest session for crawlers nothing needing a login is listed.
     */
    public function test_forcelogin(): void {
        $this->resetAfterTest();
        set_config('forcelogin', 1);
        set_config('opentowebcrawlers', 0);
        set_config('autologinguests', 0);
        $category = $this->getDataGenerator()->create_category();

        $locs = $this->get_locs();
        $this->assertNotContains((new \moodle_url('/'))->out(false), $locs);
        $this->assertNotContains((new \moodle_url('/course/index.php', ['categoryid' => $category->id]))->out(false), $locs);

        set_config('opentowebcrawlers', 1);
        $locs = $this->get_locs();
        $this->assertContains((new \moodle_url('/course/index.php', ['categoryid' => $category->id]))->out(false), $locs);
    }

    /**
     * Nothing is listed when indexing is disabled.
     */
    public function test_indexing_disabled(): void {
        $this->resetAfterTest();
        set_config('allowindexing', 2);
        $this->assertSame([], (new generator())->get_entries());
    }

    /**
     * Public blog entries are listed with their entryid only when blogs are open to the world.
     */
    public function test_blogs(): void {
        global $CFG;
        require_once($CFG->dirroot . '/blog/lib.php');
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();
        $blog = $this->getDataGenerator()->get_plugin_generator('core_blog');
        $public = $blog->create_entry(['userid' => $user->id, 'subject' => 'Public', 'body' => 'Text', 'publishstate' => 'public']);
        $site = $blog->create_entry(['userid' => $user->id, 'subject' => 'Site', 'body' => 'Text', 'publishstate' => 'site']);

        set_config('forcelogin', 0);
        set_config('enableblogs', 1);
        set_config('bloglevel', BLOG_GLOBAL_LEVEL);
        $locs = $this->get_locs();
        $this->assertContains((new \moodle_url('/blog/index.php', ['entryid' => $public->id]))->out(false), $locs);
        $this->assertNotContains((new \moodle_url('/blog/index.php', ['entryid' => $site->id]))->out(false), $locs);

        set_config('bloglevel', BLOG_SITE_LEVEL);
        $this->assertNotContains((new \moodle_url('/blog/index.php', ['entryid' => $public->id]))->out(false), $this->get_locs());
    }

    /**
     * Admin records remove urls (excluded from the sitemap or not indexable) and add their own urls.
     */
    public function test_records(): void {
        global $DB;
        $this->resetAfterTest();

        $category = $this->getDataGenerator()->create_category();
        $other = $this->getDataGenerator()->create_category();
        $DB->insert_record('theme_seo', [
            'page_path' => '/course/index.php',
            'page_params' => json_encode(['categoryid' => (string)$category->id]),
            'insitemap' => 0,
        ]);
        $DB->insert_record('theme_seo', [
            'page_path' => '/course/index.php',
            'page_params' => json_encode(['categoryid' => (string)$other->id]),
            'indexable' => 0,
        ]);
        $DB->insert_record('theme_seo', ['page_path' => '/local/landing.php', 'page_params' => '[]', 'timemodified' => 1700000000]);
        $DB->insert_record('theme_seo', ['page_path' => '/local/hidden.php', 'page_params' => '[]', 'insitemap' => 0]);

        $entries = (new generator())->get_entries();
        $locs = array_column(array_merge(...array_values($entries)), 'loc');

        $this->assertNotContains((new \moodle_url('/course/index.php', ['categoryid' => $category->id]))->out(false), $locs);
        $this->assertNotContains((new \moodle_url('/course/index.php', ['categoryid' => $other->id]))->out(false), $locs);
        $this->assertNotContains((new \moodle_url('/local/hidden.php'))->out(false), $locs);
        $this->assertSame((new \moodle_url('/local/landing.php'))->out(false), $entries['managed'][0]['loc']);
        $this->assertSame('2023-11-14', $entries['managed'][0]['lastmod']);
        $this->assertSame(\count($locs), \count(array_unique($locs)), 'No url is listed twice');
    }

    /**
     * The custom pages setting adds local urls only.
     */
    public function test_custom_pages(): void {
        $this->resetAfterTest();
        set_config('custompages', "/login/index.php\r\n\r\nhttps://elsewhere.example.com/page\n/mod/page/view.php?id=3", 'theme_seo');

        $entries = (new generator())->get_entries();
        $this->assertSame([
            (new \moodle_url('/login/index.php'))->out(false),
            (new \moodle_url('/mod/page/view.php', ['id' => 3]))->out(false),
        ], array_column($entries['custom'], 'loc'));
    }

    /**
     * The index lists one sitemap per part and each part is a valid urlset.
     */
    public function test_xml(): void {
        global $CFG;
        $this->resetAfterTest();

        $gen = new generator();
        $groups = [
            'site' => [['loc' => "$CFG->wwwroot/", 'lastmod' => '2026-01-02', 'changefreq' => 'monthly', 'priority' => '1.0']],
            'courses' => array_fill(0, generator::PART_SIZE + 1,
                ['loc' => "$CFG->wwwroot/course/view.php?id=2&a=<b>", 'lastmod' => '2026-02-03', 'changefreq' => 'monthly',
                    'priority' => '0.6']),
        ];
        $parts = $gen->get_parts($groups);
        $this->assertSame(['site-1', 'courses-1', 'courses-2'], array_keys($parts));

        $index = simplexml_load_string($gen->get_index_xml($parts));
        $this->assertSame('sitemapindex', $index->getName());
        $this->assertCount(3, $index->sitemap);
        $this->assertSame(generator::get_part_url('courses-2'), (string)$index->sitemap[2]->loc);
        $this->assertSame('2026-02-03', (string)$index->sitemap[1]->lastmod);

        $urlset = simplexml_load_string($gen->get_urlset_xml($parts['courses-2']));
        $this->assertSame('urlset', $urlset->getName());
        $this->assertCount(1, $urlset->url);
        $this->assertSame("$CFG->wwwroot/course/view.php?id=2&a=<b>", (string)$urlset->url[0]->loc);
        $this->assertContains('http://www.sitemaps.org/schemas/sitemap/0.9', $urlset->getNamespaces());
    }

    /**
     * robots.txt has the rules of the setting (or the default ones) and one sitemap line pointing to the index.
     */
    public function test_robots_content(): void {
        $this->resetAfterTest();
        $line = 'Sitemap: ' . generator::get_site_map_url();

        // The default rules know the folder of the site.
        $new = generator::get_robots_content();
        $this->assertSame("User-agent: *\nDisallow: /moodle/admin/\n\n$line\n", $new);

        set_config('robotstxt', "User-agent: *\r\nDisallow: /private\r\nSitemap: https://old.example.com/sitemap.xml\r\n", 'theme_seo');
        $updated = generator::get_robots_content();
        $this->assertSame("User-agent: *\nDisallow: /private\n$line\n", $updated);

        $appended = generator::get_robots_content("User-agent: *\nDisallow: /private");
        $this->assertSame("User-agent: *\nDisallow: /private\n\n$line\n", $appended);

        set_config('robotstxt', '', 'theme_seo');
        set_config('allowindexing', 2);
        $this->assertStringContainsString("Disallow: /\n", generator::get_robots_content());
    }

    /**
     * The sitemap is stored in the data folder and served by part name, unknown or unsafe names are refused.
     */
    public function test_stored_sitemap(): void {
        $this->resetAfterTest();
        set_config('forcelogin', 0);

        // Built on first use.
        $index = generator::get_stored_file();
        $this->assertNotNull($index);
        $this->assertStringContainsString('<sitemapindex', file_get_contents($index));
        $this->assertNotNull(generator::get_stored_file('site-1'));
        $this->assertStringContainsString('<urlset', file_get_contents(generator::get_stored_file('site-1')));

        foreach (['../sitemap', 'site-0', 'Site-1', 'site-1.xml', 'site', 'courses-99'] as $name) {
            $this->assertNull(generator::get_stored_file($name), $name);
        }

        // A part that is gone is removed from the store.
        set_config('forcelogin', 1);
        set_config('opentowebcrawlers', 0);
        set_config('autologinguests', 0);
        (new generator())->store_sitemap();
        $this->assertNull(generator::get_stored_file('site-1'));
    }

    /**
     * Without the rewrite rules the files are copied to the web folder, only the files of the plugin are removed.
     */
    public function test_publish_files(): void {
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        $webdir = make_request_directory();
        file_put_contents("$webdir/sitemap-seo-old-1.xml", 'old');
        file_put_contents("$webdir/index.php", 'other');

        (new generator())->store_sitemap();
        $this->assertSame([], generator::publish_sitemap_files($webdir));
        $this->assertFileExists("$webdir/sitemap.xml");
        $this->assertFileExists("$webdir/sitemap-seo-site-1.xml");
        $this->assertFileDoesNotExist("$webdir/sitemap-seo-old-1.xml");

        $this->assertTrue(generator::write_robots_txt($webdir));
        $this->assertSame(generator::get_robots_content(), file_get_contents("$webdir/robots.txt"));

        generator::unpublish_sitemap_files($webdir);
        $this->assertFileDoesNotExist("$webdir/sitemap.xml");
        $this->assertFileDoesNotExist("$webdir/sitemap-seo-site-1.xml");
        $this->assertFileExists("$webdir/index.php");
        $this->assertFileExists("$webdir/robots.txt");

        // A sitemap.xml that is not an index of this plugin is kept.
        file_put_contents("$webdir/sitemap.xml", '<urlset></urlset>');
        generator::unpublish_sitemap_files($webdir);
        $this->assertFileExists("$webdir/sitemap.xml");
    }

    /**
     * A folder that can not be written is reported, without warnings.
     */
    public function test_publish_not_writable(): void {
        $this->resetAfterTest();
        $webdir = make_request_directory() . '/missing';

        (new generator())->store_sitemap();
        $problems = generator::publish_sitemap_files($webdir);
        $this->assertContains("$webdir/sitemap.xml", $problems);
        $this->assertFalse(generator::write_robots_txt($webdir));
        $this->assertFalse(generator::can_write("$webdir/robots.txt"));
        $this->assertTrue(generator::can_write(make_request_directory() . '/robots.txt'));
    }

    /**
     * A fake request answering like the web server would.
     *
     * @param array<string, array{0: int, 1: bool}> $answers url name => [status code, marker header sent]
     * @return callable
     */
    private function fake_fetch(array $answers): callable {
        $urls = array_flip(generator::get_rewrite_test_urls());
        return function(string $url) use ($answers, $urls): array {
            [$code, $marked] = $answers[$urls[$url]];
            return ['code' => $code, 'headers' => $marked ? [generator::MARKER_HEADER => '1'] : [], 'error' => ''];
        };
    }

    /**
     * The rewrite rules work when the scripts of the plugin answer all the urls.
     */
    public function test_rewrite_test(): void {
        $this->resetAfterTest();

        $urls = generator::get_rewrite_test_urls();
        $this->assertSame('https://www.example.com/robots.txt', $urls['robots']);
        $this->assertSame('https://www.example.com/moodle/sitemap.xml', $urls['sitemap']);
        $this->assertSame('https://www.example.com/moodle/sitemap-seo-site-1.xml', $urls['part']);

        // A missing part is fine when sitemap.php answers it.
        $results = generator::test_rewrite($this->fake_fetch(['robots' => [200, true], 'sitemap' => [200, true], 'part' => [404, true]]));
        $this->assertTrue(generator::rewrite_works($results));

        // A static robots.txt has no marker.
        $results = generator::test_rewrite($this->fake_fetch(['robots' => [200, false], 'sitemap' => [200, true], 'part' => [200, true]]));
        $this->assertFalse($results['robots']['ok']);
        $this->assertFalse(generator::rewrite_works($results));

        $results = generator::test_rewrite($this->fake_fetch(['robots' => [200, true], 'sitemap' => [404, true], 'part' => [200, true]]));
        $this->assertFalse($results['sitemap']['ok']);
    }

    /**
     * The task relies on the rewrite rules when they work, otherwise it writes the files.
     */
    public function test_update(): void {
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        $webdir = make_request_directory();
        $works = $this->fake_fetch(['robots' => [200, true], 'sitemap' => [200, true], 'part' => [200, true]]);
        $fails = $this->fake_fetch(['robots' => [404, false], 'sitemap' => [200, true], 'part' => [200, true]]);

        // Files by default.
        $report = (new generator())->update($webdir, $works);
        $this->assertFileExists("$webdir/sitemap.xml");
        $this->assertFileExists("$webdir/robots.txt");
        $this->assertCount(1, $report);

        // Rewrite rules that work: the copies are removed.
        set_config('rewrite', 1, 'theme_seo');
        $report = (new generator())->update($webdir, $works);
        $this->assertFileDoesNotExist("$webdir/sitemap.xml");
        $this->assertContains(get_string('rewriteworking', 'theme_seo'), $report);

        // Rewrite rules that fail: back to files.
        $report = (new generator())->update($webdir, $fails);
        $this->assertFileExists("$webdir/sitemap.xml");
        $this->assertContains(get_string('rewritefailed', 'theme_seo', 'https://www.example.com/robots.txt'), $report);
    }

    /**
     * The rewrite rules use the paths of the site.
     */
    public function test_rewrite_rules(): void {
        global $CFG;
        $this->resetAfterTest();

        $rules = generator::get_rewrite_rules();
        $this->assertSame(['apache_host', 'apache_site', 'nginx', 'iis'], array_column($rules, 'where'));
        $this->assertStringContainsString('RewriteRule ^robots\.txt$ /moodle/theme/seo/robots.php [L]', $rules[0]['rules']);
        $this->assertStringContainsString('/moodle/theme/seo/sitemap.php?part=$1 [L]', $rules[1]['rules']);
        $this->assertStringContainsString('rewrite ^/moodle/sitemap(?:-seo-', $rules[2]['rules']);
        $this->assertStringContainsString('url="moodle/theme/seo/sitemap.php?part={R:1}"', $rules[3]['rules']);

        // The pattern matches the urls of the index and gives the part name.
        $this->assertSame(1, preg_match('~^sitemap(?:-seo-([a-z]+-[0-9]+))?\.xml$~', 'sitemap-seo-courses-2.xml', $match));
        $this->assertSame('courses-2', $match[1]);

        $CFG->wwwroot = 'https://example.com';
        $rules = generator::get_rewrite_rules();
        $this->assertSame('apache_root', $rules[0]['where']);
        $this->assertStringContainsString("RewriteRule ^robots\.txt$ /theme/seo/robots.php [L]\n"
            . 'RewriteRule ^sitemap', $rules[0]['rules']);
    }

    /**
     * robots.txt is only read at the root of a host.
     */
    public function test_is_at_host_root(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->wwwroot = 'https://example.com';
        $this->assertTrue(generator::is_at_host_root());
        $CFG->wwwroot = 'https://example.com/moodle';
        $this->assertFalse(generator::is_at_host_root());
    }
}

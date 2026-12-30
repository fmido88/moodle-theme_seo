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
 * Tests of the meta data cache, the page types and the manage form.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(seo::class)]
final class seo_cache_test extends \advanced_testcase {
    /**
     * The key does not depend on the order of the parameters or the anchor, but on the language.
     */
    public function test_cache_key(): void {
        $this->resetAfterTest();

        $a = seo::get_cache_key('/course/view.php?id=2&section=1');
        $this->assertSame($a, seo::get_cache_key(new \moodle_url('/course/view.php', ['section' => 1, 'id' => 2])));
        $this->assertSame($a, seo::get_cache_key('/course/view.php?section=1&id=2#top'));
        $this->assertNotSame($a, seo::get_cache_key('/course/view.php?id=3&section=1'));

        // Another language gives another key, the meta tags are formatted in the current language.
        // Only installed languages are used, so install a minimal language pack.
        global $CFG;
        make_writable_directory($CFG->langotherroot . '/ar');
        file_put_contents($CFG->langotherroot . '/ar/langconfig.php',
            "<?php\n\$string['thislanguage'] = 'Arabic';\n\$string['parentlanguage'] = '';\n");
        get_string_manager(true);
        force_current_language('ar');
        $this->assertSame('ar', current_language());
        $this->assertNotSame($a, seo::get_cache_key('/course/view.php?id=2&section=1'));
        force_current_language('');
        remove_dir($CFG->langotherroot . '/ar');
        get_string_manager(true);
    }

    /**
     * Only anonymous visitors and guests use the application cache.
     */
    public function test_can_use_cache(): void {
        $this->resetAfterTest();

        // CLI scripts never use it.
        $this->assertFalse(seo::can_use_cache());
    }

    /**
     * The cached data only holds the computed meta data, which is restored, never page state.
     */
    public function test_prepare_and_wake(): void {
        global $PAGE;
        $this->resetAfterTest();
        set_config('forcelogin', 0);

        $course = $this->getDataGenerator()->create_course(['fullname' => 'Physics for all', 'summary' => 'Learn physics']);
        $PAGE->set_context(\context_course::instance($course->id));
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_title('Physics for all');

        $seo = new seo($PAGE, $PAGE->url);
        $head = $seo->pre_head_html();
        $this->assertStringContainsString('<meta name="description"', $head);

        $data = $seo->prepare_to_cache();
        $this->assertObjectNotHasProperty('page', $data);
        $this->assertObjectNotHasProperty('pageurl', $data);
        $this->assertObjectHasProperty('description', $data);
        $this->assertTrue($data->recordloaded);

        $woken = seo::wake_from_cache(unserialize(serialize($data)));
        $this->assertSame($head, $woken->pre_head_html());
    }

    /**
     * Purging empties the application cache.
     */
    public function test_purge_cache(): void {
        $this->resetAfterTest();
        $cache = \cache::make('theme_seo', 'seo');
        $cache->set('key', 'value');
        seo::purge_cache();
        $this->assertFalse($cache->get('key'));
    }

    /**
     * A blog entry page is found from its entryid parameter.
     */
    public function test_blog_entry_description(): void {
        global $PAGE;
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        set_config('bloglevel', 5); // BLOG_GLOBAL_LEVEL: a visitor reads the entry.

        $user = $this->getDataGenerator()->create_user();
        $entry = $this->getDataGenerator()->get_plugin_generator('core_blog')->create_entry([
            'userid' => $user->id,
            'subject' => 'Entry',
            'body' => 'Waves and particles explained',
            'publishstate' => 'public',
        ]);

        $PAGE->set_context(\context_system::instance());
        $url = new \moodle_url('/blog/index.php', ['entryid' => $entry->id]);
        $PAGE->set_url($url);
        $seo = new seo($PAGE, $url);
        $this->assertStringContainsString('Waves and particles explained', $seo->pre_head_html());
    }

    /**
     * A schema markup saved by the admin replaces the generated one.
     */
    public function test_stored_schema_markup(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $DB->insert_record('theme_seo', [
            'page_path' => '/course/view.php',
            'page_params' => json_encode(['id' => (string)$course->id]),
            'schema_markup' => '{"@context":"https://schema.org","@type":"Course","name":"Custom name"}',
        ]);

        $PAGE->set_context(\context_course::instance($course->id));
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $head = (new seo($PAGE, $PAGE->url))->pre_head_html();
        $this->assertStringContainsString('"name": "Custom name"', $head);
    }

    /**
     * The manage form saves the description behaviour in its column and rejects invalid schema markup.
     */
    public function test_manage_form(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $customdata = ['pagepath' => '/', 'pageparams' => '[]', 'contextid' => \context_system::instance()->id];

        $submit = [
            'title' => 'Home',
            'overridetitle' => seo::OVERRIDE_REPLACE,
            'meta_description' => 'About us',
            'overridedesc' => seo::OVERRIDE_REPLACE,
            'overridekeys' => seo::OVERRIDE_CONCAT,
            'insitemap' => 1,
            'schema_markup' => '{"@type":"WebSite"}',
        ];
        \theme_seo\form\manager::mock_submit($submit);
        $form = new \theme_seo\form\manager(null, $customdata);
        $data = $form->get_data();
        $this->assertNotNull($data);
        $this->assertEquals(seo::OVERRIDE_REPLACE, $data->overridedesc);
        $this->assertObjectNotHasProperty('descriptionoverride', $data);

        foreach (['{not json', '"just a string"'] as $invalid) {
            \theme_seo\form\manager::mock_submit(['schema_markup' => $invalid] + $submit);
            $form = new \theme_seo\form\manager(null, $customdata);
            $this->assertNull($form->get_data(), $invalid);
        }
    }
}

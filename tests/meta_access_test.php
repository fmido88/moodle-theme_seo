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
 * Tests that the meta data of a page only holds what may be shown.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(local\pagetypes\blog::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\pagetypes\module::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(local\pagetypes\course::class)]
final class meta_access_test extends \advanced_testcase {
    /**
     * A row of the post table with a marker text.
     *
     * @param string $module
     * @param string $publishstate
     * @return int the id of the post
     */
    private function create_post(string $module, string $publishstate): int {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        return $DB->insert_record('post', (object)[
            'module' => $module,
            'userid' => $user->id,
            'subject' => 'Marker subject',
            'summary' => '',
            'content' => 'Marker text of the post',
            'uniquehash' => '',
            'publishstate' => $publishstate,
            'format' => FORMAT_HTML,
            'summaryformat' => FORMAT_HTML,
            'created' => time(),
            'lastmodified' => time(),
        ]);
    }

    /**
     * Everything the page type of a single blog entry puts in the head of the page.
     *
     * @param int $entryid
     * @return string
     */
    private function blog_head(int $entryid): string {
        global $PAGE;
        $url = new \core\url('/blog/index.php', ['entryid' => $entryid]);
        $PAGE = new \moodle_page();
        $PAGE->set_context(\core\context\system::instance());
        $PAGE->set_url($url);
        $seo = new seo($PAGE, $url);
        (new local\pagetypes\blog($seo))->load();

        $head = '';
        foreach (['get_description_meta', 'get_article_tags', 'get_schema_markup_tag'] as $name) {
            $head .= (new \ReflectionMethod($seo, $name))->invoke($seo);
        }
        return $head;
    }

    /**
     * Only blog entries are read from the post table.
     */
    public function test_other_posts_not_described(): void {
        global $CFG;
        require_once($CFG->dirroot . '/blog/lib.php');
        $this->resetAfterTest();
        // Visitors must be able to read the site, or nothing is described to them anyway.
        set_config('forcelogin', 0);
        set_config('bloglevel', BLOG_GLOBAL_LEVEL);

        foreach (['public', 'site', 'draft'] as $state) {
            $this->assertStringNotContainsStringIgnoringCase('marker', $this->blog_head($this->create_post('notes', $state)));
        }
    }

    /**
     * Only public blog entries are described.
     */
    public function test_blog_entry_states(): void {
        global $CFG;
        require_once($CFG->dirroot . '/blog/lib.php');
        $this->resetAfterTest();
        // Visitors must be able to read the site, or nothing is described to them anyway.
        set_config('forcelogin', 0);
        set_config('bloglevel', BLOG_GLOBAL_LEVEL);

        foreach (['site', 'draft'] as $state) {
            $this->assertStringNotContainsStringIgnoringCase('marker', $this->blog_head($this->create_post('blog', $state)));
        }
        $public = $this->create_post('blog', 'public');
        $this->assertStringContainsStringIgnoringCase('marker', $this->blog_head($public));

        set_config('enableblogs', 0);
        $this->assertStringNotContainsStringIgnoringCase('marker', $this->blog_head($public));
    }

    /**
     * A description hidden by the site settings is not described.
     */
    public function test_hidden_profile_description(): void {
        global $PAGE;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['description' => 'Marker bio']);
        $this->setUser($this->getDataGenerator()->create_user());
        $PAGE->set_context(\core\context\user::instance($user->id));
        $url = new \core\url('/user/profile.php', ['id' => $user->id]);
        $description = function () use ($PAGE, $url): string {
            $type = new local\pagetypes\profile(new seo($PAGE, $url));
            return (new \ReflectionMethod($type, 'description'))->invoke($type);
        };

        set_config('profilesforenrolledusersonly', 0);
        $this->assertStringContainsStringIgnoringCase('marker', $description());
        set_config('hiddenuserfields', 'description');
        $this->assertStringNotContainsStringIgnoringCase('marker', $description());
    }

    /**
     * What is open to the viewer is still described.
     */
    public function test_visible_course_and_activity(): void {
        global $PAGE, $DB;
        $this->resetAfterTest();
        // Visitors must be able to read the site, or nothing is described to them anyway.
        set_config('forcelogin', 0);
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => 'Marker summary']);
        $page = $generator->create_module('page', ['course' => $course->id, 'intro' => 'Marker intro']);
        $moduledescription = function () use ($page): string {
            global $PAGE;
            $PAGE = new \moodle_page();
            $PAGE->set_context(\core\context\module::instance($page->cmid));
            $url = new \core\url('/mod/page/view.php', ['id' => $page->cmid]);
            $type = new local\pagetypes\module(new seo($PAGE, $url));
            return (new \ReflectionMethod($type, 'description'))->invoke($type);
        };

        // A visitor who is not logged in reads the course summary.
        $PAGE = new \moodle_page();
        $PAGE->set_context(\core\context\course::instance($course->id));
        $PAGE->set_course($course);
        $url = new \core\url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_url($url);
        $type = new local\pagetypes\course(new seo($PAGE, $url));
        $this->assertStringContainsStringIgnoringCase('marker', (new \ReflectionMethod($type, 'description'))->invoke($type));

        // A student of the course reads the intro of the activity.
        $this->setUser($generator->create_and_enrol($course, 'student'));
        $this->assertStringContainsStringIgnoringCase('marker', $moduledescription());

        // So does a guest where the course lets guests in.
        $guest = enrol_get_plugin('guest');
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'guest'], '*', MUST_EXIST);
        $guest->update_status($instance, ENROL_INSTANCE_ENABLED);
        $this->setGuestUser();
        $this->assertStringContainsStringIgnoringCase('marker', $moduledescription());
    }

    /**
     * The intro of a hidden activity is not described to a student.
     */
    public function test_hidden_activity(): void {
        global $PAGE;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id, 'intro' => 'Marker intro', 'visible' => 0]);
        $this->setUser($generator->create_and_enrol($course, 'student'));

        $context = \core\context\module::instance($page->cmid);
        $PAGE->set_context($context);
        $url = new \core\url('/mod/page/view.php', ['id' => $page->cmid]);
        $type = new local\pagetypes\module(new seo($PAGE, $url));

        $this->assertSame('', (new \ReflectionMethod($type, 'description'))->invoke($type));
    }

    /**
     * The summary of a hidden course is not described to a visitor.
     */
    public function test_hidden_course(): void {
        global $PAGE;
        $this->resetAfterTest();
        // Visitors must be able to read the site, or nothing is described to them anyway.
        set_config('forcelogin', 0);
        $course = $this->getDataGenerator()->create_course(['summary' => 'Marker summary', 'visible' => 0]);
        $PAGE = new \moodle_page();
        $PAGE->set_context(\core\context\course::instance($course->id));
        $PAGE->set_course($course);
        $url = new \core\url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_url($url);
        $type = new local\pagetypes\course(new seo($PAGE, $url));

        $this->assertSame('', (new \ReflectionMethod($type, 'description'))->invoke($type));
    }
}

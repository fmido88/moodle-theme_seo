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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the fix buttons of the analyzer results.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(local\fixes::class)]
final class fixes_test extends \advanced_testcase {
    /**
     * An administrator gets the SEO manager and the course edit page for a title problem.
     */
    public function test_admin_sees_manager_and_content_links(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $url = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);

        $targets = local\fixes::for_url($url);
        $links = local\fixes::links('title_length', $targets);

        $this->assertCount(2, $links);
        $types = array_column($links, 'type');
        $this->assertSame(['manager', 'content'], $types);
        $this->assertStringContainsString('/theme/seo/manage.php', $links[0]['url']);
        $this->assertStringContainsString('focus=id_title', $links[0]['url']);
        $this->assertStringContainsString('/course/edit.php?id=' . $course->id, $links[1]['url']);
        $this->assertStringEndsWith('#id_fullname', $links[1]['url']);

        // The context given is the same as the one derived.
        $context = \context_course::instance($course->id);
        $this->assertSame($links, local\fixes::links('title_length', local\fixes::for_url($url, $context->id)));
    }

    /**
     * A teacher who cannot update the course gets no button.
     */
    public function test_teacher_without_update_sees_nothing(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->setUser($teacher);
        $url = (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false);

        $this->assertFalse(has_capability('moodle/course:update', \context_course::instance($course->id)));
        $targets = local\fixes::for_url($url);
        $this->assertSame([], local\fixes::links('title_length', $targets));
        $this->assertSame([], local\fixes::links('content_length', $targets));
        $this->assertSame([], local\fixes::links('crawler_access', $targets));
    }

    /**
     * Checks that have no place to be fixed get no button, the settings page is for site administrators.
     */
    public function test_checks_without_mapping(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $targets = local\fixes::for_url((new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false));

        $this->assertSame([], local\fixes::links('accessible', $targets));
        $this->assertSame([], local\fixes::links('performance', $targets));
        $this->assertSame([], local\fixes::links('no_such_check', $targets));

        $links = local\fixes::links('geo_llms_txt', $targets);
        $this->assertCount(1, $links);
        $this->assertSame('settings', $links[0]['type']);
        $this->assertStringContainsString('section=themesettingseo', $links[0]['url']);
    }
}

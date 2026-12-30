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
 * Tests of the text helpers of the SEO theme.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(utils::class)]
final class utils_test extends \advanced_testcase {
    /**
     * The shortcodes that render forms are removed from texts read as plain text, the rest stays.
     */
    public function test_strip_form_shortcodes(): void {
        $this->assertSame('Join us. ', utils::strip_form_shortcodes('Join us. [registration id=5]'));
        $this->assertSame('Join us.', utils::strip_form_shortcodes('Join us.[ registration id = ]'));
        $this->assertSame('[note] stays', utils::strip_form_shortcodes('[note] stays'));
    }

    /**
     * The meta description is the plain text in lower case, without tags and spaces in excess.
     */
    public function test_format_text_for_meta(): void {
        // The case is kept: search results show the description as written.
        $this->assertSame('Forces and motion.', utils::format_text_for_meta('<p>Forces   and <b>motion</b>.</p>'));
        $this->assertSame('', utils::format_text_for_meta(null));
    }

    /**
     * The description of a course page leaves out the registration form of its summary.
     */
    public function test_course_description(): void {
        global $PAGE;
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        $course = $this->getDataGenerator()->create_course(['summary' => '<p>Forces and motion.</p>[registration id=]']);
        $PAGE->set_course($course);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $type = new local\pagetypes\course(new seo($PAGE, new \core\url('/course/view.php', ['id' => $course->id])));
        $method = new \ReflectionMethod($type, 'description');
        $this->assertSame('Forces and motion.', trim($method->invoke($type)));
    }
}

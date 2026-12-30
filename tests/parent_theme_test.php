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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/theme/seo/locallib.php');
require_once($CFG->dirroot . '/theme/seo/lib.php');
require_once($CFG->libdir . '/filelib.php');

/**
 * Tests of what the SEO theme takes from its parent theme.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('theme_seo_get_parent_function')]
#[\PHPUnit\Framework\Attributes\CoversFunction('theme_seo_pluginfile')]
final class parent_theme_test extends \advanced_testcase {
    /**
     * The callbacks are those of the selected parent theme.
     */
    public function test_parent_function(): void {
        $this->resetAfterTest();

        set_config('parent', 'boost', 'theme_seo');
        $this->assertSame('theme_boost_pluginfile', theme_seo_get_parent_function('pluginfile'));
        $this->assertNull(theme_seo_get_parent_function('page_init'));

        // Classic is not part of every Moodle version.
        if (array_key_exists('classic', \core_component::get_plugin_list('theme'))) {
            set_config('parent', 'classic', 'theme_seo');
            $this->assertSame('theme_classic_pluginfile', theme_seo_get_parent_function('pluginfile'));
        }
    }

    /**
     * A parent theme that is not installed is replaced by Boost.
     */
    public function test_parent_function_of_missing_theme(): void {
        $this->resetAfterTest();
        set_config('parent', 'notinstalled', 'theme_seo');

        $this->assertSame('theme_boost_pluginfile', theme_seo_get_parent_function('pluginfile'));
        $this->assertDebuggingCalled();
    }

    /**
     * A file area the parent theme does not serve is not found.
     */
    public function test_pluginfile_unknown_area(): void {
        $this->resetAfterTest();
        set_config('parent', 'boost', 'theme_seo');

        $this->expectException(\core\exception\moodle_exception::class);
        // The 404 header cannot be sent in a test run.
        @theme_seo_pluginfile(null, null, \core\context\system::instance(), 'preset', [1, 'default.scss'], false);
    }

    /**
     * Theme files are only served from the system context.
     */
    public function test_pluginfile_other_context(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $this->expectException(\core\exception\moodle_exception::class);
        // The 404 header cannot be sent in a test run.
        @theme_seo_pluginfile($course, null, \core\context\course::instance($course->id), 'logo', [1, 'logo.png'], false);
    }
}

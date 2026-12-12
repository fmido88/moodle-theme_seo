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
 * Tests of the matching between a page url and the stored SEO records.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(utils::class)]
final class record_match_test extends \advanced_testcase {
    /**
     * Make a record as stored in theme_seo.
     *
     * @param int $id
     * @param ?array $params
     * @return \stdClass
     */
    private function record(int $id, ?array $params): \stdClass {
        return (object)['id' => $id, 'page_params' => $params === null ? null : json_encode($params)];
    }

    /**
     * Parameters are sorted, stringified and arrays dropped.
     */
    public function test_normalise_params(): void {
        $this->assertSame(
            ['a' => '1', 'b' => '2'],
            utils::normalise_params(['b' => 2, 'a' => '1', 'c' => ['x'], 'd' => null])
        );
        $this->assertSame([], utils::decode_record_params(null));
        $this->assertSame([], utils::decode_record_params('not json'));
        $this->assertSame(['id' => '5'], utils::decode_record_params('{"id":5}'));
    }

    /**
     * The most specific record wins, a record without parameters is only the fallback.
     */
    public function test_most_specific_record_wins(): void {
        $records = [
            $this->record(1, null),
            $this->record(2, ['id' => '5']),
            $this->record(3, ['id' => '5', 'section' => '2']),
            $this->record(4, ['id' => '6']),
        ];

        $this->assertSame(2, utils::match_record($records, ['id' => 5])->id);
        $this->assertSame(3, utils::match_record($records, ['section' => '2', 'id' => '5'])->id);
        $this->assertSame(1, utils::match_record($records, ['id' => '7'])->id);
        $this->assertSame(1, utils::match_record($records, [])->id);

        // The order of the records does not matter.
        $this->assertSame(2, utils::match_record(array_reverse($records), ['id' => '5'])->id);
    }

    /**
     * Values are compared with their keys, not only the values.
     */
    public function test_values_compared_with_keys(): void {
        $records = [$this->record(1, ['id' => '5'])];
        $this->assertNull(utils::match_record($records, ['category' => '5']));
    }

    /**
     * Editing only uses the record of exactly the same parameters.
     */
    public function test_exact_match(): void {
        $records = [
            $this->record(1, []),
            $this->record(2, ['id' => '5']),
        ];
        $this->assertSame(2, utils::match_record($records, ['id' => '5'], true)->id);
        $this->assertSame(1, utils::match_record($records, [], true)->id);
        $this->assertNull(utils::match_record($records, ['id' => '5', 'section' => '1'], true));
    }

    /**
     * The seo object loads the record that applies to its url.
     */
    public function test_seo_loads_matching_record(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $DB->insert_record('theme_seo', ['page_path' => '/course/view.php', 'page_params' => '[]', 'title' => 'All courses']);
        $DB->insert_record('theme_seo', [
            'page_path' => '/course/view.php',
            'page_params' => json_encode(['id' => (string)$course->id]),
            'title' => 'This course',
        ]);

        $page = new \moodle_page();
        $page->set_context(\context_course::instance($course->id));
        $url = new \moodle_url('/course/view.php', ['id' => $course->id]);
        $page->set_url($url);
        $this->assertSame('This course', (new seo($page, $url))->get_record()->title);

        $other = $this->getDataGenerator()->create_course();
        $page = new \moodle_page();
        $page->set_context(\context_course::instance($other->id));
        $url = new \moodle_url('/course/view.php', ['id' => $other->id]);
        $page->set_url($url);
        $this->assertSame('All courses', (new seo($page, $url))->get_record()->title);
    }
}

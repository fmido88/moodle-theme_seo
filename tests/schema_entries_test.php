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
use theme_seo\form\manager;
use theme_seo\local\schema_catalogue;
use theme_seo\local\schema_entries;

/**
 * Tests of the cleaning of the entries posted by the structured data editor.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(schema_entries::class)]
#[CoversClass(schema_catalogue::class)]
#[CoversClass(manager::class)]
final class schema_entries_test extends \advanced_testcase {
    /**
     * Unknown types and properties, incomplete nodes, unsafe addresses and empty entries are dropped.
     */
    public function test_clean_drops_what_is_not_valid(): void {
        $clean = schema_entries::clean(json_encode([
            'nodes' => [
                ['@type' => 'Script', 'name' => 'x'],
                ['@type' => 'Event', 'name' => 'Open day'],
                ['@type' => 'Event', 'name' => 'Open day', 'startDate' => '2027-01-05T10:00', 'location' => [
                    '@type' => 'Place', 'name' => 'Hall', 'address' => '1 Main St', 'url' => 'javascript:alert(1)', 'bogus' => 'x',
                ], 'eventAttendanceMode' => 'OnlineEventAttendanceMode'],
                ['@type' => 'FAQPage', 'mainEntity' => [
                    ['@type' => 'Question', 'name' => 'Why?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => '']],
                ]],
            ],
            'sources' => [['title' => 'Bad', 'url' => 'javascript:alert(1)'], ['title' => 'Good', 'url' => 'https://who.int/x']],
        ]));

        $this->assertCount(1, $clean['nodes']);
        $event = $clean['nodes'][0];
        $this->assertSame('Event', $event['@type']);
        $this->assertSame('https://schema.org/OnlineEventAttendanceMode', $event['eventAttendanceMode']);
        $this->assertSame(['@type' => 'Place', 'name' => 'Hall', 'address' => '1 Main St'], $event['location']);
        $this->assertSame([['title' => 'Good', 'url' => 'https://who.int/x']], $clean['sources']);
    }

    /**
     * Values are checked by the kind of their property: dates, numbers, enumerations and nested types.
     */
    public function test_values_follow_the_vocabulary(): void {
        $clean = schema_entries::clean([
            'nodes' => [[
                '@type' => 'Course', 'name' => 'Physics', 'description' => 'Learn <b>physics</b>',
                'provider' => ['@type' => 'Organization', 'name' => 'Academy'],
                'educationalLevel' => 'Beginner', 'numberOfCredits' => '3',
                'hasCourseInstance' => ['@type' => 'CourseInstance', 'courseMode' => 'online', 'startDate' => 'tomorrow'],
                'author' => ['@type' => 'Recipe', 'name' => 'not a person'],
            ]],
            'main' => ['inLanguage' => 'ar', 'bogus' => 'x', 'image' => null],
        ]);

        $course = $clean['nodes'][0];
        $this->assertSame('Learn physics', $course['description']);
        $this->assertSame('Academy', $course['provider']['name']);
        $this->assertSame(3, $course['numberOfCredits']);
        $this->assertSame(['@type' => 'CourseInstance', 'courseMode' => 'online'], $course['hasCourseInstance']);
        $this->assertArrayNotHasKey('author', $course);
        $this->assertSame(['inLanguage' => 'ar', 'image' => null], $clean['main']);
    }

    /**
     * The catalogue knows the types, their inherited properties and what Google requires.
     */
    public function test_catalogue(): void {
        $this->assertTrue(local\schema_catalogue::has_type('Course'));
        $this->assertFalse(local\schema_catalogue::has_type('EventAttendanceModeEnumeration'));
        $this->assertContains('name', local\schema_catalogue::properties('Course'));
        $this->assertContains('courseCode', local\schema_catalogue::properties('Course'));
        $this->assertSame(['name', 'description'], local\schema_catalogue::requirements('Course')['required']);
        $this->assertContains('provider', local\schema_catalogue::requirements('Course')['recommended']);
        $this->assertSame(local\schema_catalogue::KIND_ENUM, local\schema_catalogue::kind('eventAttendanceMode'));
        $this->assertSame(local\schema_catalogue::KIND_DATETIME, local\schema_catalogue::kind('startDate'));
        $this->assertTrue(local\schema_catalogue::accepts('provider', 'EducationalOrganization'));
        $this->assertFalse(local\schema_catalogue::accepts('provider', 'Recipe'));
    }
    /**
     * Nothing, or something that is not JSON, gives nothing to store.
     */
    public function test_nothing_to_store(): void {
        $this->assertSame([], schema_entries::clean(null));
        $this->assertSame([], schema_entries::clean('not json'));
        $this->assertNull(manager::clean_schema_data(''));
        $this->assertNull(manager::clean_schema_data('{"nodes":[]}'));
        $stored = manager::clean_schema_data('{"sources":[{"title":"WHO","url":"https://who.int/x"}]}');
        $this->assertSame('WHO', json_decode($stored, true)['sources'][0]['title']);
    }
}

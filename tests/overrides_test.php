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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests that the "use only if nothing generated / replace / append" settings of the SEO manager work on the page, and that
 * the live preview (analysis\draft) gives the same result as the page itself.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(seo::class)]
#[CoversClass(analysis\draft::class)]
final class overrides_test extends \advanced_testcase {
    /**
     * The head of a course page.
     *
     * @param \stdClass $course
     * @return string
     */
    protected function course_seo(\stdClass $course): seo {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_title('Physics for all learners today');
        $url = new \moodle_url('/course/view.php', ['id' => $course->id]);
        return new seo($PAGE, $url);
    }

    /**
     * The head of a course page.
     *
     * @param \stdClass $course
     * @return string
     */
    protected function course_head(\stdClass $course): string {
        return $this->course_seo($course)->pre_head_html();
    }

    /**
     * The keywords the page ends up with.
     *
     * @param \stdClass $course
     * @return string[]
     */
    protected function course_keywords(\stdClass $course): array {
        $seo = $this->course_seo($course);
        $seo->pre_head_html();
        return array_values($seo->get_keywords());
    }
    /**
     * The values of the head the manager changes.
     *
     * @param string $head
     * @return array{title: string, description: string, keywords: string}
     */
    protected function read_head(string $head): array {
        preg_match('#<title>(.*?)</title>#s', $head, $title);
        preg_match('#<meta name="description" content="([^"]*)"#', $head, $description);
        preg_match('#<meta name="keywords" content="([^"]*)"#', $head, $keywords);
        return [
            'title' => html_entity_decode($title[1] ?? ''),
            'description' => html_entity_decode($description[1] ?? ''),
            'keywords' => html_entity_decode($keywords[1] ?? ''),
        ];
    }

    /**
     * The three ways the stored values are used.
     * @return array
     */
    public static function modes_provider(): array {
        return [
            'only if nothing generated' => [seo::OVERRIDE_NOTEXIST],
            'replace' => [seo::OVERRIDE_REPLACE],
            'append' => [seo::OVERRIDE_CONCAT],
        ];
    }

    /**
     * The description stored in the manager is used as the mode says, on the page and in the preview.
     *
     * @param int $mode
     */
    #[DataProvider('modes_provider')]
    public function test_description_override(int $mode): void {
        global $DB;
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        $course = $this->getDataGenerator()->create_course(['summary' => 'A generated summary about physics for all learners.']);
        $withoutrecord = $this->read_head($this->course_head($course));
        $this->assertNotSame('', $withoutrecord['description']);

        $DB->insert_record('theme_seo', (object)[
            'page_path' => '/course/view.php', 'page_params' => json_encode(['id' => (string)$course->id]),
            'contextid' => \context_course::instance($course->id)->id, 'indexable' => 1, 'usermodified' => 0,
            'timecreated' => time(), 'timemodified' => time(),
            'meta_description' => 'Stored words for the description', 'overridedesc' => $mode,
        ]);
        seo::purge_cache();
        $real = $this->read_head($this->course_head($course))['description'];

        $stored = 'Stored words for the description';
        match ($mode) {
            seo::OVERRIDE_REPLACE => $this->assertSame($stored, $real),
            seo::OVERRIDE_NOTEXIST => $this->assertSame($withoutrecord['description'], $real),
            default => $this->assertStringContainsString($stored, $real),
        };
        if ($mode === seo::OVERRIDE_CONCAT) {
            $this->assertStringContainsString('A generated summary', $real);
        }

        // The preview gives the same description.
        $raw = new analysis\page();
        $raw->description = $withoutrecord['description'];
        $draft = analysis\draft::apply($raw, ['meta_description' => $stored, 'overridedesc' => $mode]);
        $this->assertSame($real, $draft->description);
    }

    /**
     * A description stored for a page that has nothing generated is used in every mode.
     *
     * @param int $mode
     */
    #[DataProvider('modes_provider')]
    public function test_description_override_without_generated_text(int $mode): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $DB->insert_record('theme_seo', (object)[
            'page_path' => '/course/view.php', 'page_params' => json_encode(['id' => (string)$course->id]),
            'contextid' => \context_course::instance($course->id)->id, 'indexable' => 1, 'usermodified' => 0,
            'timecreated' => time(), 'timemodified' => time(),
            'meta_description' => 'Stored words for the description', 'overridedesc' => $mode,
        ]);
        seo::purge_cache();
        $real = $this->read_head($this->course_head($course))['description'];
        $this->assertStringContainsString('Stored words for the description', $real);
    }

    /**
     * The title stored in the manager is used as the mode says, on the page and in the preview.
     *
     * @param int $mode
     */
    #[DataProvider('modes_provider')]
    public function test_title_override(int $mode): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $withoutrecord = $this->course_seo($course)->page_title();

        $DB->insert_record('theme_seo', (object)[
            'page_path' => '/course/view.php', 'page_params' => json_encode(['id' => (string)$course->id]),
            'contextid' => \context_course::instance($course->id)->id, 'indexable' => 1, 'usermodified' => 0,
            'timecreated' => time(), 'timemodified' => time(), 'title' => 'Stored', 'overridetitle' => $mode,
        ]);
        seo::purge_cache();
        $real = $this->course_seo($course)->page_title();

        if ($mode === seo::OVERRIDE_REPLACE) {
            $this->assertSame('Stored', $real);
        } else if ($mode === seo::OVERRIDE_CONCAT) {
            $this->assertStringContainsString('Stored', $real);
            $this->assertStringContainsString(trim(explode('|', $withoutrecord)[0]), $real);
        } else {
            $this->assertSame($withoutrecord, $real);
        }

        $raw = new analysis\page();
        $raw->title = $withoutrecord;
        $this->assertSame($real, analysis\draft::apply($raw, ['title' => 'Stored', 'overridetitle' => $mode])->title);
    }

    /**
     * The keywords stored in the manager are used as the mode says, on the page and in the preview, and the main keyword
     * is the first.
     *
     * @param int $mode
     */
    #[DataProvider('modes_provider')]
    public function test_keywords_override(int $mode): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Quantum mechanics for beginners']);
        $generated = $this->course_keywords($course);
        $this->assertNotEmpty($generated);

        $DB->insert_record('theme_seo', (object)[
            'page_path' => '/course/view.php', 'page_params' => json_encode(['id' => (string)$course->id]),
            'contextid' => \context_course::instance($course->id)->id, 'indexable' => 1, 'usermodified' => 0,
            'timecreated' => time(), 'timemodified' => time(),
            'main_keyword' => 'storedmain', 'sub_keywords' => 'storedsub1,storedsub2', 'overridekeys' => $mode,
        ]);
        seo::purge_cache();
        $real = $this->course_keywords($course);
        $stored = ['storedmain', 'storedsub1', 'storedsub2'];

        if ($mode === seo::OVERRIDE_REPLACE) {
            $this->assertSame($stored, $real);
        } else if ($mode === seo::OVERRIDE_CONCAT) {
            $this->assertSame($stored, \array_slice($real, 0, 3));
            $this->assertSame(array_values(array_unique([...$stored, ...$generated])), $real);
        } else if (\count($generated) > 2) {
            // Enough generated keywords: the stored ones are not needed.
            $this->assertSame($generated, $real);
        } else {
            $this->assertSame(array_values(array_unique([...$stored, ...$generated])), $real);
        }

        // The preview gives the same keywords, and the same focus keyword.
        $raw = new analysis\page();
        $raw->keywords = $generated;
        $draft = analysis\draft::apply($raw, [
            'main_keyword' => 'storedmain', 'sub_keywords' => 'storedsub1,storedsub2', 'overridekeys' => $mode,
        ]);
        $this->assertSame($real, array_values($draft->keywords));
        $this->assertSame($real[0], $draft->get_focus_keyword());
    }

    /**
     * Without a stored keyword the generated ones stay in every mode.
     *
     * @param int $mode
     */
    #[DataProvider('modes_provider')]
    public function test_keywords_override_without_stored_keywords(int $mode): void {
        $raw = new analysis\page();
        $raw->keywords = ['physics', 'course'];
        $draft = analysis\draft::apply($raw, ['overridekeys' => $mode]);
        $this->assertSame(['physics', 'course'], $draft->keywords);
    }
}

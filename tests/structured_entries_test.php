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
 * Tests of the data the theme adds for search engines and AI assistants: author, dates, organisation, and the
 * entries (questions, steps, sources) of the SEO manager form.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(seo::class)]
#[CoversClass(local\pagetypes\base::class)]
#[CoversClass(local\pagetypes\course::class)]
final class structured_entries_test extends \advanced_testcase {
    /**
     * Build the head of a course page.
     *
     * @param \stdClass $course
     * @return string
     */
    protected function course_head(\stdClass $course): string {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);
        $PAGE->set_title('Physics for all learners today');
        $url = new \moodle_url('/course/view.php', ['id' => $course->id]);
        return (new seo($PAGE, $url))->pre_head_html();
    }

    /**
     * The nodes of the structured data of a head.
     *
     * @param string $head
     * @return array[]
     */
    protected function nodes(string $head): array {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $head, $matches));
        $data = json_decode($matches[1], true);
        return $data['@graph'] ?? [$data];
    }

    /**
     * Find a node by type.
     *
     * @param string $head
     * @param string $type
     * @return array|null
     */
    protected function node(string $head, string $type): ?array {
        foreach ($this->nodes($head) as $node) {
            if (($node['@type'] ?? '') === $type) {
                return $node;
            }
        }
        return null;
    }

    /**
     * Store the settings of the SEO manager for a course page.
     *
     * @param \stdClass $course
     * @param array $fields columns of theme_seo
     */
    protected function save_record(\stdClass $course, array $fields): void {
        global $DB;
        $DB->insert_record('theme_seo', (object)($fields + [
            'page_path'    => '/course/view.php',
            'page_params'  => json_encode(['id' => (string)$course->id]),
            'contextid'    => \context_course::instance($course->id)->id,
            'indexable'    => 1,
            'usermodified' => 0,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]));
        seo::purge_cache();
    }

    /**
     * Every page names who wrote it (the site when nobody else did) and when it was published and changed.
     */
    public function test_author_and_dates(): void {
        global $SITE;
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        $course = $this->getDataGenerator()->create_course(['summary' => 'A course about physics for all learners.']);

        $head = $this->course_head($course);
        $this->assertStringContainsString('<meta name="author" content="' . s($SITE->fullname) . '">', $head);
        $this->assertStringContainsString('<meta property="article:published_time" content="' . date('c', $course->timecreated) . '">',
            $head);
        $this->assertStringContainsString('<meta property="article:modified_time"', $head);
        $node = $this->node($head, 'Course');
        $this->assertSame('Organization', $node['author']['@type']);
        $this->assertSame(date('c', $course->timecreated), $node['datePublished']);

        // The default author of the settings, then the author of the page.
        set_config('defaultauthor', 'Dr Sara', 'theme_seo');
        seo::purge_cache();
        $head = $this->course_head($course);
        $this->assertStringContainsString('<meta name="author" content="Dr Sara">', $head);
        $this->assertSame(['@type' => 'Person', 'name' => 'Dr Sara'], $this->node($head, 'Course')['author']);

        $this->save_record($course, ['author' => 'Prof Ali']);
        $head = $this->course_head($course);
        $this->assertStringContainsString('<meta name="author" content="Prof Ali">', $head);
    }

    /**
     * The organisation with its official profiles is on every page, not only on the front page.
     */
    public function test_organization_on_every_page(): void {
        $this->resetAfterTest();
        set_config('socialprofiles', "https://x.com/edu\nhttps://www.linkedin.com/company/edu", 'theme_seo');
        $course = $this->getDataGenerator()->create_course();

        $organization = $this->node($this->course_head($course), 'Organization');
        $this->assertNotNull($organization);
        $this->assertSame(['https://x.com/edu', 'https://www.linkedin.com/company/edu'], $organization['sameAs']);
    }

    /**
     * Questions, steps and sources written in the form become FAQ, how-to and citation data.
     */
    public function test_entries_of_the_form(): void {
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        $course = $this->getDataGenerator()->create_course(['summary' => 'A course about physics for all learners.']);
        $this->save_record($course, ['schema_data' => json_encode([
            'nodes'   => [
                ['@type' => 'FAQPage', 'mainEntity' => [
                    ['@type' => 'Question', 'name' => 'Who is it for?',
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Every learner.']],
                    ['@type' => 'Question', 'name' => '', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'ignored']],
                ]],
                ['@type' => 'HowTo', 'name' => 'Join', 'step' => [
                    ['@type' => 'HowToStep', 'name' => 'Enrol', 'text' => 'Press enrol.'],
                    ['@type' => 'HowToStep', 'name' => 'Start learning.', 'text' => 'Start learning.'],
                ]],
            ],
            'sources' => [
                ['title' => 'Nature', 'url' => 'https://www.nature.com/articles/x'],
                ['title' => '', 'url' => 'https://who.int/a'],
            ],
        ])]);

        $head = $this->course_head($course);
        $faq = $this->node($head, 'FAQPage');
        $this->assertCount(1, $faq['mainEntity']);
        $this->assertSame('Who is it for?', $faq['mainEntity'][0]['name']);
        $this->assertSame('Every learner.', $faq['mainEntity'][0]['acceptedAnswer']['text']);

        $howto = $this->node($head, 'HowTo');
        $this->assertCount(2, $howto['step']);
        $this->assertSame('Enrol', $howto['step'][0]['name']);
        $this->assertSame('Start learning.', $howto['step'][1]['name']);

        $citations = $this->node($head, 'Course')['citation'];
        $this->assertSame(['Nature', 'https://who.int/a'], array_column($citations, 'name'));

        // The analyzer counts them as sources.
        $page = analysis\page::from_html('<html><body><div id="region-main"><p>' . str_repeat('word ', 250)
            . '</p></div></body></html>', 'https://example.com/x');
        $page->schemas = [['@type' => 'Course', 'citation' => $citations]];
        $this->assertSame(2, analysis\checks\geo_citations::count_sources($page));
    }

    /**
     * A markup written as JSON replaces the generated one, entries or not.
     */
    public function test_custom_markup_replaces_generated(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->save_record($course, [
            'schema_markup' => json_encode(['@context' => 'https://schema.org', '@type' => 'Event', 'name' => 'Open day']),
            'schema_data'   => json_encode(['nodes' => [['@type' => 'FAQPage', 'mainEntity' => [['@type' => 'Question',
                'name' => 'Q?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'A.']]]]]]),
        ]);

        $head = $this->course_head($course);
        $this->assertSame('Event', $this->nodes($head)[0]['@type']);
        $this->assertNull($this->node($head, 'FAQPage'));
    }
}

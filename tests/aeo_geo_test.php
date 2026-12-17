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

namespace theme_seo\analysis;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use theme_seo\analysis\checks\aeo_answer_first;
use theme_seo\analysis\checks\aeo_concise;
use theme_seo\analysis\checks\aeo_definition;
use theme_seo\analysis\checks\aeo_direct_answers;
use theme_seo\analysis\checks\aeo_faq_schema;
use theme_seo\analysis\checks\aeo_lists_tables;
use theme_seo\analysis\checks\aeo_question_headings;
use theme_seo\analysis\checks\accessible;
use theme_seo\analysis\checks\aeo_snippet_controls;
use theme_seo\analysis\checks\crawler_access;
use theme_seo\analysis\checks\geo_ai_crawlers;
use theme_seo\analysis\checks\geo_authorship;
use theme_seo\analysis\checks\geo_chunks;
use theme_seo\analysis\checks\geo_citations;
use theme_seo\analysis\checks\geo_entity;
use theme_seo\analysis\checks\geo_evidence;
use theme_seo\analysis\checks\geo_freshness;
use theme_seo\analysis\checks\geo_llms_txt;
use theme_seo\analysis\checks\geo_renderable;
use theme_seo\analysis\checks\heading_order;
use theme_seo\analysis\checks\hreflang;
use theme_seo\analysis\checks\images_performance;
use theme_seo\analysis\checks\language;
use theme_seo\analysis\checks\links;
use theme_seo\analysis\checks\readability;
use theme_seo\analysis\checks\structured_data;
use theme_seo\analysis\checks\title_length;
use theme_seo\analysis\checks\url_quality;
use theme_seo\analysis\checks\viewport;

/**
 * Tests of the answer engine (AEO) and generative engine (GEO) checks, the groups and scores, robots.txt, the site
 * files and the new data the page parser reads.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(page::class)]
#[CoversClass(text::class)]
#[CoversClass(robots::class)]
#[CoversClass(site::class)]
#[CoversClass(analyzer::class)]
#[CoversClass(check::class)]
#[CoversClass(accessible::class)]
#[CoversClass(crawler_access::class)]
#[CoversClass(aeo_question_headings::class)]
#[CoversClass(aeo_direct_answers::class)]
#[CoversClass(aeo_answer_first::class)]
#[CoversClass(aeo_definition::class)]
#[CoversClass(aeo_concise::class)]
#[CoversClass(aeo_lists_tables::class)]
#[CoversClass(aeo_faq_schema::class)]
#[CoversClass(aeo_snippet_controls::class)]
#[CoversClass(geo_ai_crawlers::class)]
#[CoversClass(geo_llms_txt::class)]
#[CoversClass(geo_authorship::class)]
#[CoversClass(geo_freshness::class)]
#[CoversClass(geo_entity::class)]
#[CoversClass(geo_citations::class)]
#[CoversClass(geo_evidence::class)]
#[CoversClass(geo_chunks::class)]
#[CoversClass(geo_renderable::class)]
final class aeo_geo_test extends \advanced_testcase {
    /** @var string a paragraph of exactly 30 words */
    protected const THIRTY = 'One two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen '
        . 'seventeen eighteen nineteen twenty twentyone twentytwo twentythree twentyfour twentyfive twentysix '
        . 'twentyseven twentyeight twentynine thirty.';

    #[\Override]
    protected function tearDown(): void {
        site::set_fetcher(null);
        parent::tearDown();
    }

    /**
     * Build a page from the body of an html document.
     *
     * @param string $body html of the body (the content is inside #region-main)
     * @param string $head html of the head
     * @param string $url address of the page
     * @return page
     */
    protected function make_page(string $body, string $head = '', string $url = 'https://example.com/page/'): page {
        $html = '<!DOCTYPE html><html lang="en"><head><title>T</title>' . $head . '</head><body>'
            . '<h1>Main</h1><div id="region-main">' . $body . '</div></body></html>';
        $page = page::from_html($html, $url);
        $page->code = 200;
        return $page;
    }

    /**
     * Run a check on a page and return its status and string.
     *
     * @param check $check
     * @param page $page
     * @return string "status:string"
     */
    protected function run_check(check $check, page $page): string {
        $result = $check->run($page);
        return $result['status'] . ':' . $result['string'];
    }

    /**
     * Fetch the files of a site from an array of url suffix => [code, body].
     *
     * @param array $files
     */
    protected function set_site_files(array $files): void {
        site::set_fetcher(function (string $url) use ($files): array {
            foreach ($files as $suffix => [$code, $body]) {
                if (str_ends_with($url, $suffix)) {
                    return ['code' => $code, 'body' => $body];
                }
            }
            return ['code' => 404, 'body' => ''];
        });
    }

    /**
     * Words of a text of n words.
     *
     * @param int $count
     * @return string
     */
    protected function words(int $count): string {
        return trim(str_repeat('word ', $count));
    }

    /**
     * Checks are of the group in their name.
     */
    public function test_groups_of_the_checks(): void {
        $this->assertSame('seo', check::group_of('title_length'));
        $this->assertSame('aeo', check::group_of('aeo_faq_schema'));
        $this->assertSame('geo', check::group_of('geo_ai_crawlers'));
        $groups = [];
        foreach (analyzer::get_checks() as $check) {
            $groups[$check->get_group()][] = $check->get_name();
        }
        $this->assertCount(3, $groups);
        $this->assertGreaterThanOrEqual(8, \count($groups['aeo']));
        $this->assertGreaterThanOrEqual(8, \count($groups['geo']));
        // All the checks of the list exist, and every result tells its group.
        $this->assertCount(\count(analyzer::CHECKS), analyzer::get_checks());
    }

    /**
     * Every check has its strings for every outcome it can return.
     */
    public function test_strings_exist(): void {
        $this->set_site_files([]);
        $pages = [
            $this->make_page('<h2>What is it?</h2><p>' . self::THIRTY . '</p>'),
            $this->make_page('<p>' . $this->words(400) . '</p>'),
            $this->make_page(''),
        ];
        foreach ($pages as $page) {
            foreach (analyzer::get_checks() as $check) {
                $result = $check->run($page);
                $this->assertTrue(get_string_manager()->string_exists('check_' . $result['string'], 'theme_seo'),
                    'Missing string check_' . $result['string']);
            }
        }
    }

    /**
     * Scores are per group, and a page that cannot be opened scores nothing in every group.
     */
    public function test_scores_per_group(): void {
        $results = [
            ['check' => 'title_length', 'status' => check::GOOD, 'weight' => 6],
            ['check' => 'aeo_faq_schema', 'status' => check::WARNING, 'weight' => 6],
            ['check' => 'geo_authorship', 'status' => check::PROBLEM, 'weight' => 6],
            ['check' => 'geo_chunks', 'status' => check::INFO, 'weight' => 6],
        ];
        $this->assertSame(['seo' => 100, 'aeo' => 50, 'geo' => 0], analyzer::scores($results));
        $this->assertSame(100, analyzer::score($results));
        $this->assertSame(50, analyzer::score($results, check::AEO));

        // A group without scored results has no score.
        $this->assertSame(['seo' => 100, 'aeo' => null, 'geo' => null], analyzer::scores([$results[0], $results[3]]));

        $results[] = ['check' => 'indexable', 'status' => check::PROBLEM, 'weight' => 10];
        $this->assertSame(['seo' => 0, 'aeo' => 0, 'geo' => 0], analyzer::scores($results));
    }

    /**
     * Results stored before the groups existed belong to SEO.
     */
    public function test_old_results_are_seo(): void {
        $this->assertSame('seo', analyzer::result_group(['check' => 'canonical']));
        $this->assertSame('geo', analyzer::result_group(['check' => 'geo_entity']));
        $this->assertSame('aeo', analyzer::result_group(['check' => 'canonical', 'group' => 'aeo']));
    }

    /**
     * Store an analysis with its group scores and export it in groups.
     */
    public function test_store_and_export_groups(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_site_files([]);

        $page = $this->make_page('<h2>What is x?</h2><p>' . self::THIRTY . '</p>');
        $record = analyzer::analyse_url('https://example.com/page/', fn() => $page);
        $stored = $DB->get_record('theme_seo_analysis', ['id' => $record->id]);
        $this->assertNotNull($stored->aeoscore);
        $this->assertNotNull($stored->geoscore);

        $export = analyzer::export(analyzer::decode($stored));
        $this->assertSame(['seo', 'aeo', 'geo'], array_column($export['groups'], 'key'));
        $this->assertTrue($export['groups'][0]['active']);
        $this->assertTrue($export['groups'][1]['hasscore']);
        $groupchecks = array_merge(...array_map(fn($group) => array_column(
            array_merge($group['problems'], $group['warnings'], $group['goods'], $group['infos']), 'check'), $export['groups']));
        $this->assertCount(\count($export['results']), $groupchecks);

        // An analysis stored before AEO and GEO had no such results: no score, not zero.
        $old = clone $stored;
        $old->results = json_encode(array_values(array_filter(json_decode($stored->results, true),
            fn($result) => !str_starts_with($result['check'], 'aeo_') && !str_starts_with($result['check'], 'geo_'))));
        $old->aeoscore = null;
        $old->geoscore = null;
        $export = analyzer::export(analyzer::decode($old));
        $this->assertFalse($export['groups'][1]['hasscore']);
        $this->assertFalse($export['groups'][2]['hasscore']);
    }

    /**
     * A page the crawler cannot open is not scored in any group.
     */
    public function test_blocked_page_scores_zero(): void {
        $page = page::from_html('', 'https://example.com/x');
        $page->code = 404;
        $results = analyzer::run_checks($page);
        $this->assertSame(['seo' => 0, 'aeo' => 0, 'geo' => 0], analyzer::scores($results));
    }

    /**
     * Question headings are recognised in English and Arabic.
     *
     * @param string $heading
     * @param bool $expected
     */
    #[DataProvider('question_provider')]
    public function test_is_question(string $heading, bool $expected): void {
        $this->assertSame($expected, text::is_question($heading));
    }

    /**
     * Headings and whether they are questions.
     *
     * @return array
     */
    public static function question_provider(): array {
        return [
            'mark' => ['Photosynthesis explained?', true],
            'english word' => ['How do plants make food', true],
            'english not' => ['Plants and light', false],
            'one word' => ['How', false],
            'arabic mark' => ['البناء الضوئي؟', true],
            'arabic word' => ['ما هو البناء الضوئي', true],
            'arabic how' => ['كيف تصنع النباتات غذاءها', true],
            'arabic who we are' => ['من نحن', false],
            'arabic not' => ['أنواع النباتات', false],
            'empty' => ['', false],
        ];
    }

    /**
     * A phrase is defined when it is followed closely by is, means, هو...
     */
    public function test_is_defined(): void {
        $this->assertTrue(text::is_defined('Photosynthesis is the process of making food.', 'photosynthesis'));
        $this->assertTrue(text::is_defined('The word entropy usually means disorder.', 'entropy'));
        $this->assertFalse(text::is_defined('Plants need photosynthesis. The sun is bright.', 'photosynthesis'));
        $this->assertTrue(text::is_defined('البناء الضوئي هو عملية تصنع بها النباتات غذاءها', 'البناء الضوئي'));
        $this->assertFalse(text::is_defined('البناء الضوئي مهم جدا للحياة على الارض والنباتات والاشجار', 'البناء الضوئي'));
    }

    /**
     * Reading ease, syllables, widths and facts.
     */
    public function test_text_measures(): void {
        $this->assertSame(1, text::syllables('cat'));
        $this->assertSame(3, text::syllables('banana'));
        $this->assertGreaterThanOrEqual(4, text::syllables('photosynthesis'));

        $easy = str_repeat('The cat sat on the mat. The dog ran to the log. ', 6);
        $this->assertGreaterThan(80, text::flesch($easy));
        $hard = str_repeat('Intercontinental telecommunications infrastructure necessitates comprehensive organisational '
            . 'standardisation, notwithstanding considerable bureaucratic disagreements. ', 4);
        $this->assertLessThan(20, text::flesch($hard));
        $this->assertNull(text::flesch('Too short.'));

        $this->assertGreaterThan(text::pixel_width('iiiiiiiiii'), text::pixel_width('WWWWWWWWWW'));
        $this->assertSame(0, text::pixel_width(''));
        $this->assertGreaterThan(text::pixel_width('Short title'), text::pixel_width('A much longer title for the same page'));

        // Years and single digits are not facts, percentages and larger numbers are.
        $this->assertSame(0, text::count_facts('In 2024 there were 3 steps.'));
        $this->assertSame(3, text::count_facts('About 70% of 250 students scored 8.5 points.'));
        $this->assertSame(1, text::count_facts('نسبة ٧٥٪ من الطلاب'));

        $this->assertEqualsWithDelta(1.0, text::arabic_ratio('البناء الضوئي'), 0.01);
        $this->assertEqualsWithDelta(0.0, text::arabic_ratio('Photosynthesis'), 0.01);
        $this->assertEqualsWithDelta(0.0, text::arabic_ratio('123'), 0.01);
    }

    /**
     * What the parser reads from the content: sections, lists, quotes, scripts and the author.
     */
    public function test_parser_reads_structure(): void {
        $head = '<meta name="viewport" content="width=device-width"><meta name="author" content="Dr Sara">'
            . '<meta property="article:published_time" content="2026-01-02T10:00:00Z">'
            . '<meta property="article:modified_time" content="2026-06-02T10:00:00Z">';
        $page = $this->make_page(
            '<p>Intro words here.</p><h2>First</h2><p>' . self::THIRTY . '</p><p>More.</p>'
            . '<h3>Nested</h3><ul><li>a</li><li>b</li><li>c</li></ul><ul class="nav"><li>1</li><li>2</li><li>3</li></ul>'
            . '<table><tr><td>1</td></tr></table><blockquote>Said</blockquote>'
            . '<img src="a.png" alt="a" width="10" height="10"><img src="b.png" alt="b" loading="lazy">',
            $head
        );
        $this->assertTrue($page->viewport);
        $this->assertSame('Dr Sara', $page->author);
        $this->assertSame(strtotime('2026-01-02T10:00:00Z'), $page->published);
        $this->assertSame(strtotime('2026-06-02T10:00:00Z'), $page->modified);
        $this->assertSame(1, $page->lists);
        $this->assertSame(1, $page->tables);
        $this->assertSame(1, $page->quotes);
        $this->assertSame([true, false], array_column($page->images, 'sized'));
        $this->assertSame([false, true], array_column($page->images, 'lazy'));

        $this->assertSame(['', 'First', 'Nested'], array_column($page->sections, 'heading'));
        $this->assertSame([0, 2, 3], array_column($page->sections, 'level'));
        $this->assertSame(30, $page->sections[1]['lead']);
        $this->assertSame(self::THIRTY, $page->sections[1]['leadtext']);
        $this->assertGreaterThan(30, $page->sections[1]['words']);
    }

    /**
     * Structured data is kept as nodes and gives the author and dates when the meta tags have none.
     */
    public function test_parser_reads_schemas(): void {
        $json = json_encode([
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'Article', 'headline' => 'H', 'author' => ['@type' => 'Person', 'name' => 'Ali'],
                    'datePublished' => '2026-02-03', 'dateModified' => '2026-03-04'],
                ['@type' => ['Organization', 'EducationalOrganization'], 'name' => 'Edu'],
            ],
        ]);
        $page = $this->make_page('<p>x</p>', '<script type="application/ld+json">' . $json . '</script>');
        $this->assertSame('Ali', $page->author);
        $this->assertSame(strtotime('2026-03-04'), $page->modified);
        $this->assertCount(1, $page->get_schemas('Article'));
        $this->assertCount(1, $page->get_schemas(['organization']));
        $this->assertSame([], $page->get_schemas('Course'));
    }

    /**
     * An author and a date written in the page are found.
     */
    public function test_parser_reads_byline(): void {
        $page = $this->make_page('<p class="byline">By Dr Mona</p><time datetime="2026-04-05">5 April</time><p>x</p>');
        $this->assertSame('Dr Mona', $page->author);
        $this->assertSame(strtotime('2026-04-05'), $page->published);
    }

    /**
     * Pages scripts fill are detected.
     */
    public function test_parser_detects_js_shell(): void {
        $shell = page::from_html('<html><body><div id="root"></div><noscript>Enable JavaScript</noscript></body></html>',
            'https://example.com/');
        $this->assertTrue($shell->jsshell);
        $normal = $this->make_page('<p>Words</p>');
        $this->assertFalse($normal->jsshell);
    }

    /**
     * Question headings: none, one or several.
     */
    public function test_aeo_question_headings(): void {
        $check = new aeo_question_headings();
        $long = '<p>' . $this->words(300) . '</p>';
        $this->assertSame('warning:aeo_questions_none', $this->run_check($check, $this->make_page($long . '<h2>Plants</h2>')));
        $this->assertSame('warning:aeo_questions_one', $this->run_check($check, $this->make_page($long . '<h2>What is it?</h2>')));
        $this->assertSame('good:aeo_questions_ok', $this->run_check($check,
            $this->make_page($long . '<h2>What is it?</h2><h3>How does it work?</h3>')));
        $this->assertSame('info:aeo_questions_short', $this->run_check($check, $this->make_page('<p>Short.</p>')));
    }

    /**
     * Answers right under a question: short enough, missing or too long.
     */
    public function test_aeo_direct_answers(): void {
        $check = new aeo_direct_answers();
        $good = $this->make_page('<h2>What is it?</h2><p>' . self::THIRTY . '</p><h2>Why?</h2><p>' . self::THIRTY . '</p>');
        $this->assertSame('good:aeo_answers_ok', $this->run_check($check, $good));

        $some = $this->make_page('<h2>What is it?</h2><p>' . self::THIRTY . '</p><h2>Why?</h2><p>' . $this->words(90) . '</p>');
        $this->assertSame('warning:aeo_answers_some', $this->run_check($check, $some));

        $none = $this->make_page('<h2>What is it?</h2><p>' . $this->words(90) . '</p><h2>Why?</h2><p>Yes.</p>');
        $this->assertSame('problem:aeo_answers_some', $this->run_check($check, $none));

        $this->assertSame('info:aeo_answers_noquestions', $this->run_check($check, $this->make_page('<h2>Plants</h2><p>x</p>')));
    }

    /**
     * The first paragraph is a quotable answer.
     */
    public function test_aeo_answer_first(): void {
        $check = new aeo_answer_first();
        $this->assertSame('good:aeo_lead_ok', $this->run_check($check, $this->make_page('<p>' . self::THIRTY . '</p>')));
        $this->assertSame('warning:aeo_lead_short', $this->run_check($check, $this->make_page('<p>Only a few words.</p>')));
        $this->assertSame('warning:aeo_lead_long', $this->run_check($check, $this->make_page('<p>' . $this->words(80) . '</p>')));
        $this->assertSame('info:aeo_lead_none', $this->run_check($check, $this->make_page('<div>No paragraph</div>')));
    }

    /**
     * Lists and tables.
     */
    public function test_aeo_lists_tables(): void {
        $check = new aeo_lists_tables();
        $text = '<p>' . $this->words(300) . '</p>';
        $this->assertSame('warning:aeo_lists_none', $this->run_check($check, $this->make_page($text)));
        $this->assertSame('good:aeo_lists_ok', $this->run_check($check,
            $this->make_page($text . '<ol><li>a</li><li>b</li><li>c</li></ol>')));
        $this->assertSame('good:aeo_lists_ok', $this->run_check($check,
            $this->make_page($text . '<table><tr><td>a</td></tr></table>')));
        $this->assertSame('info:aeo_lists_short', $this->run_check($check, $this->make_page('<p>Short</p>')));
    }

    /**
     * FAQ structured data: valid, invalid, missing or not needed.
     */
    public function test_aeo_faq_schema(): void {
        $check = new aeo_faq_schema();
        $questions = '<h2>What is it?</h2><p>A.</p><h2>How does it work?</h2><p>B.</p>';
        $valid = json_encode(['@type' => 'FAQPage', 'mainEntity' => [
            ['@type' => 'Question', 'name' => 'Q', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'A']],
        ]]);
        $invalid = json_encode(['@type' => 'FAQPage', 'mainEntity' => [['@type' => 'Question', 'name' => 'Q']]]);

        $this->assertSame('good:aeo_faq_ok', $this->run_check($check,
            $this->make_page($questions, '<script type="application/ld+json">' . $valid . '</script>')));
        $this->assertSame('warning:aeo_faq_invalid', $this->run_check($check,
            $this->make_page($questions, '<script type="application/ld+json">' . $invalid . '</script>')));
        $this->assertSame('info:aeo_faq_missing', $this->run_check($check, $this->make_page($questions)));
        $this->assertSame('info:aeo_faq_na', $this->run_check($check, $this->make_page('<p>x</p>')));
        $howto = json_encode(['@type' => 'HowTo', 'name' => 'Steps']);
        $this->assertSame('good:aeo_faq_ok', $this->run_check($check,
            $this->make_page('<p>x</p>', '<script type="application/ld+json">' . $howto . '</script>')));
    }

    /**
     * The focus keyword is defined at the start.
     */
    public function test_aeo_definition(): void {
        $check = new aeo_definition();
        $head = '<meta name="keywords" content="photosynthesis">';
        $this->assertSame('good:aeo_definition_ok', $this->run_check($check,
            $this->make_page('<p>Photosynthesis is how plants make food from light.</p>', $head)));
        $this->assertSame('warning:aeo_definition_missing', $this->run_check($check,
            $this->make_page('<p>Plants like light and photosynthesis. Water helps.</p>', $head)));
        $this->assertSame('info:nokeyword', $this->run_check($check, $this->make_page('<p>Photosynthesis is good.</p>')));
    }

    /**
     * Short sentences at the start.
     */
    public function test_aeo_concise(): void {
        $check = new aeo_concise();
        $this->assertSame('good:aeo_concise_ok', $this->run_check($check, $this->make_page('<p>Short one. Another short one.</p>')));
        $this->assertSame('warning:aeo_concise_long', $this->run_check($check, $this->make_page('<p>' . $this->words(45) . '.</p>')));
        $this->assertSame('info:aeo_concise_none', $this->run_check($check, $this->make_page('<div>x</div>')));
    }

    /**
     * Snippet controls.
     */
    public function test_aeo_snippet_controls(): void {
        $check = new aeo_snippet_controls();
        $this->assertSame('good:aeo_snippet_ok', $this->run_check($check, $this->make_page('<p>x</p>')));
        $this->assertSame('problem:aeo_snippet_blocked', $this->run_check($check,
            $this->make_page('<p>x</p>', '<meta name="robots" content="index, nosnippet">')));
        $this->assertSame('problem:aeo_snippet_short', $this->run_check($check,
            $this->make_page('<p>x</p>', '<meta name="robots" content="max-snippet:0">')));
        $this->assertSame('good:aeo_snippet_ok', $this->run_check($check,
            $this->make_page('<p>x</p>', '<meta name="robots" content="max-snippet:-1">')));
        $this->assertSame('warning:aeo_snippet_partial', $this->run_check($check,
            $this->make_page('<p data-nosnippet>private</p><p>x</p>')));
    }

    /**
     * Robots.txt rules: groups, the longest rule wins, wildcards and the end anchor.
     */
    public function test_robots_rules(): void {
        $robots = new robots("# comment\nUser-agent: *\nDisallow: /admin/\nAllow: /admin/public/\n\n"
            . "User-agent: GPTBot\nUser-agent: CCBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow:\n\n"
            . "User-agent: PerplexityBot\nDisallow: /*.pdf$\nDisallow: /private\n");

        $this->assertTrue($robots->is_allowed('Googlebot', '/'));
        $this->assertFalse($robots->is_allowed('Googlebot', '/admin/x'));
        $this->assertTrue($robots->is_allowed('Googlebot', '/admin/public/x'));
        $this->assertFalse($robots->is_allowed('GPTBot', '/anything'));
        $this->assertFalse($robots->is_allowed('ccbot', '/'));
        $this->assertTrue($robots->is_allowed('ClaudeBot', '/admin/x'), 'An empty Disallow allows everything');
        $this->assertFalse($robots->is_allowed('PerplexityBot', '/files/a.pdf'));
        $this->assertTrue($robots->is_allowed('PerplexityBot', '/files/a.pdf?x=1'), '$ anchors the end of the path');
        $this->assertFalse($robots->is_allowed('PerplexityBot', '/private/page'));
        $this->assertTrue($robots->is_allowed('PerplexityBot', '/admin/x'), 'A crawler with its own group ignores *');
        $this->assertTrue($robots->has_group('GPTBot'));
        $this->assertFalse($robots->has_group('Bingbot'));

        $this->assertTrue((new robots(''))->is_allowed('GPTBot', '/'));
        // The same length: allow wins.
        $this->assertTrue((new robots("User-agent: *\nDisallow: /a\nAllow: /a\n"))->is_allowed('x', '/a'));
    }

    /**
     * The site files are read once and robots.txt or llms.txt that are really web pages are ignored.
     */
    public function test_site_files(): void {
        $calls = 0;
        site::set_fetcher(function (string $url) use (&$calls): array {
            $calls++;
            if (str_ends_with($url, '/robots.txt')) {
                return ['code' => 200, 'body' => "User-agent: *\nDisallow: /x\n"];
            }
            return ['code' => 200, 'body' => '<html><body>Soft 404</body></html>'];
        });
        $page = $this->make_page('<p>x</p>');
        $site = site::for_page($page);
        $this->assertNotNull($site->robots);
        $this->assertSame('', $site->llms);
        $this->assertSame('https://example.com', $site->origin);
        site::for_page($page);
        $this->assertSame(3, $calls);

        site::set_fetcher(fn() => ['code' => 404, 'body' => '']);
        $this->assertNull(site::for_page($page)->robots);
    }

    /**
     * AI crawlers: blocked answer bots are a problem, blocked training bots are only information.
     */
    public function test_geo_ai_crawlers(): void {
        $check = new geo_ai_crawlers();
        $page = $this->make_page('<p>x</p>', '', 'https://example.com/course/view.php?id=2');

        $this->set_site_files([]);
        $this->assertSame('good:geo_crawlers_ok', $this->run_check($check, $page));

        $this->set_site_files(['robots.txt' => [200, "User-agent: GPTBot\nDisallow: /\nUser-agent: CCBot\nDisallow: /\n"]]);
        $result = $check->run($page);
        $this->assertSame('info:geo_crawlers_training', $result['status'] . ':' . $result['string']);
        $this->assertStringContainsString('GPTBot', $result['a']);

        $this->set_site_files(['robots.txt' => [200, "User-agent: OAI-SearchBot\nDisallow: /\n"]]);
        $result = $check->run($page);
        $this->assertSame('problem:geo_crawlers_blocked', $result['status'] . ':' . $result['string']);
        $this->assertSame('OAI-SearchBot', $result['a']);

        // Fetchers that act for a user are only information: vendors say robots.txt may not apply to them.
        $this->set_site_files(['robots.txt' => [200, "User-agent: ChatGPT-User
Disallow: /
User-agent: Perplexity-User
Disallow: /
"]]);
        $result = $check->run($page);
        $this->assertSame('info:geo_crawlers_user', $result['status'] . ':' . $result['string']);
        $this->assertStringContainsString('ChatGPT-User', $result['a']);

        // Only the path of the page matters.
        $this->set_site_files(['robots.txt' => [200, "User-agent: PerplexityBot\nDisallow: /admin/\n"]]);
        $this->assertSame('good:geo_crawlers_ok', $this->run_check($check, $page));
        $this->set_site_files(['robots.txt' => [200, "User-agent: *\nDisallow: /course/\n"]]);
        $this->assertSame('problem:geo_crawlers_blocked', $this->run_check($check, $page));
    }

    /**
     * The llms.txt file.
     */
    public function test_geo_llms_txt(): void {
        $check = new geo_llms_txt();
        $page = $this->make_page('<p>x</p>');
        $this->set_site_files([]);
        $this->assertSame('info:geo_llms_missing', $this->run_check($check, $page));
        $this->set_site_files(['llms.txt' => [200, "# Example\n\n> A school\n"]]);
        $this->assertSame('good:geo_llms_ok', $this->run_check($check, $page));
        $this->set_site_files(['llms.txt' => [200, "Just text"]]);
        $this->assertSame('info:geo_llms_invalid', $this->run_check($check, $page));
    }

    /**
     * Authorship.
     */
    public function test_geo_authorship(): void {
        $check = new geo_authorship();
        $this->assertSame('warning:geo_author_missing', $this->run_check($check, $this->make_page('<p>x</p>')));
        $this->assertSame('good:geo_author_ok', $this->run_check($check,
            $this->make_page('<p>x</p>', '<meta name="author" content="Dr Sara">')));
    }

    /**
     * Freshness of the page.
     */
    public function test_geo_freshness(): void {
        $this->resetAfterTest();
        $check = new geo_freshness();
        $date = fn(int $days) => '<meta property="article:modified_time" content="' . gmdate('c', time() - $days * DAYSECS) . '">';
        $this->assertSame('warning:geo_dates_none', $this->run_check($check, $this->make_page('<p>x</p>')));
        $this->assertSame('good:geo_dates_ok', $this->run_check($check, $this->make_page('<p>x</p>', $date(30))));
        $this->assertSame('info:geo_dates_old', $this->run_check($check, $this->make_page('<p>x</p>', $date(500))));
        $this->assertSame('warning:geo_dates_stale', $this->run_check($check, $this->make_page('<p>x</p>', $date(1000))));
        // The modification date wins over the publication date.
        $both = $date(10) . '<meta property="article:published_time" content="' . gmdate('c', time() - 2000 * DAYSECS) . '">';
        $this->assertSame('good:geo_dates_ok', $this->run_check($check, $this->make_page('<p>x</p>', $both)));
    }

    /**
     * The publisher entity.
     */
    public function test_geo_entity(): void {
        $check = new geo_entity();
        $schema = fn(array $node) => '<script type="application/ld+json">' . json_encode($node + ['@type' => 'Organization']) . '</script>';
        $this->assertSame('warning:geo_entity_none', $this->run_check($check, $this->make_page('<p>x</p>')));
        $this->assertSame('warning:geo_entity_noname', $this->run_check($check, $this->make_page('<p>x</p>', $schema(['url' => 'u']))));
        $this->assertSame('warning:geo_entity_nosameas', $this->run_check($check,
            $this->make_page('<p>x</p>', $schema(['name' => 'Edu']))));
        $this->assertSame('good:geo_entity_ok', $this->run_check($check,
            $this->make_page('<p>x</p>', $schema(['name' => 'Edu', 'sameAs' => ['https://x.com/edu']]))));
    }

    /**
     * Outside sources are counted by site, without social profiles.
     */
    public function test_geo_citations(): void {
        $check = new geo_citations();
        $text = '<p>' . $this->words(250) . '</p>';
        $this->assertSame('warning:geo_citations_none', $this->run_check($check, $this->make_page($text)));
        $this->assertSame('warning:geo_citations_none', $this->run_check($check, $this->make_page($text
            . '<a href="https://twitter.com/x">t</a><a href="https://example.com/b">internal</a>')));
        $this->assertSame('warning:geo_citations_one', $this->run_check($check, $this->make_page($text
            . '<a href="https://www.nature.com/a">a</a><a href="https://nature.com/b">b</a>')));
        $this->assertSame('good:geo_citations_ok', $this->run_check($check, $this->make_page($text
            . '<a href="https://nature.com/a">a</a><a href="https://who.int/b">b</a>')));
        $this->assertSame('info:geo_citations_short', $this->run_check($check, $this->make_page('<p>Short</p>')));
    }

    /**
     * Facts and quotations.
     */
    public function test_geo_evidence(): void {
        $check = new geo_evidence();
        $text = '<p>' . $this->words(250) . '</p>';
        $this->assertSame('warning:geo_evidence_none', $this->run_check($check, $this->make_page($text)));
        $this->assertSame('warning:geo_evidence_some', $this->run_check($check, $this->make_page($text . '<p>About 70% agree.</p>')));
        $this->assertSame('good:geo_evidence_ok', $this->run_check($check,
            $this->make_page($text . '<p>70% of 250 students gained 12 points.</p>')));
        $this->assertSame('good:geo_evidence_ok', $this->run_check($check,
            $this->make_page($text . '<p>70% agree.</p><blockquote>Quote</blockquote>')));
        $this->assertSame('info:geo_evidence_short', $this->run_check($check, $this->make_page('<p>Short</p>')));
    }

    /**
     * Sections of a size passages can be taken from.
     */
    public function test_geo_chunks(): void {
        $check = new geo_chunks();
        $this->assertSame('info:geo_chunks_short', $this->run_check($check, $this->make_page('<p>Short</p>')));
        $this->assertSame('warning:geo_chunks_none', $this->run_check($check, $this->make_page('<p>' . $this->words(300) . '</p>')));
        $this->assertSame('good:geo_chunks_ok', $this->run_check($check,
            $this->make_page('<h2>A</h2><p>' . $this->words(150) . '</p><h2>B</h2><p>' . $this->words(150) . '</p>')));
        $this->assertSame('warning:geo_chunks_long', $this->run_check($check,
            $this->make_page('<h2>A</h2><p>' . $this->words(500) . '</p>')));
    }

    /**
     * Content that scripts fill.
     */
    public function test_geo_renderable(): void {
        $check = new geo_renderable();
        $this->assertSame('good:geo_render_ok', $this->run_check($check, $this->make_page('<p>' . $this->words(100) . '</p>')));
        $shell = page::from_html('<html><body><div id="app"></div></body></html>', 'https://example.com/');
        $this->assertSame('problem:geo_render_shell', $this->run_check($check, $shell));
        $scripts = $this->make_page('<p>Few words</p>' . str_repeat('<script>var a;</script>', 16));
        $this->assertSame('problem:geo_render_shell', $this->run_check($check, $scripts));
    }

    /**
     * Heading levels in order and not repeated.
     */
    public function test_heading_order(): void {
        $check = new heading_order();
        $this->assertSame('good:headingorder_ok', $this->run_check($check, $this->make_page('<h2>A</h2><h3>B</h3><h2>C</h2>')));
        $this->assertSame('warning:headingorder_skip', $this->run_check($check, $this->make_page('<h2>A</h2><h4>B</h4>')));
        $this->assertSame('warning:headingorder_skip', $this->run_check($check, $this->make_page('<h3>A</h3>')));
        $this->assertSame('warning:headingorder_duplicate', $this->run_check($check, $this->make_page('<h2>Same</h2><h2>same</h2>')));
    }

    /**
     * The language of the page and of its text.
     */
    public function test_language(): void {
        $check = new language();
        $arabic = '<p>' . str_repeat('البناء الضوئي عملية مهمة للنباتات ', 8) . '</p>';
        $this->assertSame('good:language_ok', $this->run_check($check, $this->make_page('<p>' . $this->words(50) . '</p>')));
        $this->assertSame('warning:language_mismatch', $this->run_check($check, $this->make_page($arabic)));

        $page = page::from_html('<html lang="ar" dir="rtl"><body><div id="region-main">' . $arabic . '</div></body></html>',
            'https://example.com/');
        $this->assertSame('good:language_ok', $this->run_check($check, $page));
        $wrong = page::from_html('<html lang="ar"><body><div id="region-main"><p>' . $this->words(50) . '</p></div></body></html>',
            'https://example.com/');
        $this->assertSame('warning:language_mismatch', $this->run_check($check, $wrong));
        $none = page::from_html('<html><body><div id="region-main"><p>x</p></div></body></html>', 'https://example.com/');
        $this->assertSame('warning:language_missing', $this->run_check($check, $none));
    }

    /**
     * The viewport meta tag.
     */
    public function test_viewport(): void {
        $check = new viewport();
        $this->assertSame('problem:viewport_missing', $this->run_check($check, $this->make_page('<p>x</p>')));
        $this->assertSame('good:viewport_ok', $this->run_check($check,
            $this->make_page('<p>x</p>', '<meta name="viewport" content="width=device-width, initial-scale=1">')));
    }

    /**
     * Clean addresses.
     */
    public function test_url_quality(): void {
        $check = new url_quality();
        $this->assertSame('good:urlquality_ok', $this->run_check($check,
            $this->make_page('<p>x</p>', '', 'https://example.com/course/view.php?id=2')));
        foreach ([
            'https://example.com/My_Page',
            'https://example.com/a/b?x=1&y=2&z=3',
            'https://example.com/a?sesskey=abc',
            'https://example.com/' . str_repeat('long-', 30),
        ] as $url) {
            $this->assertSame('warning:urlquality_issues', $this->run_check($check, $this->make_page('<p>x</p>', '', $url)), $url);
        }
    }

    /**
     * Image sizes and lazy loading.
     */
    public function test_images_performance(): void {
        $check = new images_performance();
        $sized = '<img src="a.png" alt="a" width="1" height="1">';
        $this->assertSame('info:imagesperf_none', $this->run_check($check, $this->make_page('<p>x</p>')));
        $this->assertSame('good:imagesperf_ok', $this->run_check($check, $this->make_page($sized)));
        $this->assertSame('warning:imagesperf_unsized', $this->run_check($check, $this->make_page('<img src="a.png" alt="a">')));
        $this->assertSame('warning:imagesperf_nolazy', $this->run_check($check, $this->make_page(str_repeat($sized, 4))));
        $this->assertSame('good:imagesperf_ok', $this->run_check($check,
            $this->make_page(str_repeat('<img src="a.png" alt="a" width="1" height="1" loading="lazy">', 4))));
    }

    /**
     * Language versions.
     */
    public function test_hreflang(): void {
        $check = new hreflang();
        $link = fn(string $code) => '<link rel="alternate" hreflang="' . $code . '" href="https://example.com/' . $code . '">';
        $this->assertSame('info:hreflang_none', $this->run_check($check, $this->make_page('<p>x</p>')));
        $this->assertSame('good:hreflang_ok', $this->run_check($check, $this->make_page('<p>x</p>', $link('en') . $link('ar'))));
        $this->assertSame('good:hreflang_ok', $this->run_check($check, $this->make_page('<p>x</p>', $link('en-GB') . $link('x-default'))));
        $this->assertSame('warning:hreflang_noself', $this->run_check($check, $this->make_page('<p>x</p>', $link('ar') . $link('fr'))));
        $this->assertSame('problem:hreflang_invalid', $this->run_check($check, $this->make_page('<p>x</p>', $link('english'))));
        // Only an ISO 639-1 language, an optional script and an optional region are valid.
        $this->assertSame('problem:hreflang_invalid', $this->run_check($check, $this->make_page('<p>x</p>', $link('eng'))));
        $this->assertSame('good:hreflang_ok', $this->run_check($check, $this->make_page('<p>x</p>', $link('en') . $link('zh-Hans') . $link('zh-Hans-CN'))));
        // The alternates are fully qualified urls.
        $this->assertSame('warning:hreflang_relative', $this->run_check($check, $this->make_page('<p>x</p>',
            '<link rel="alternate" hreflang="en" href="/en/page">')));
    }

    /**
     * The title is cut by its width in pixels, not only by its length.
     */
    public function test_title_width(): void {
        $check = new title_length();
        $page = $this->make_page('<p>x</p>');
        $page->title = str_repeat('W', 40);
        $this->assertSame('warning:title_wide', $this->run_check($check, $page));
        $page->title = 'A good title for a page about plants';
        $this->assertSame('good:title_ok', $this->run_check($check, $page));
    }

    /**
     * Reading ease: very hard English text is a problem even when the sentences are short.
     */
    public function test_readability_flesch(): void {
        $check = new readability();
        $hard = str_repeat('Multidisciplinary organisational telecommunications. ', 20);
        $this->assertSame('problem:readability_hard', $this->run_check($check, $this->make_page('<p>' . $hard . '</p>')));
        $easy = str_repeat('The cat sat on the mat. ', 10);
        $this->assertSame('good:readability_ok', $this->run_check($check, $this->make_page('<p>' . $easy . '</p>')));
    }

    /**
     * Links with a text that says nothing.
     */
    public function test_links_generic(): void {
        $check = new links();
        $page = $this->make_page('<a href="/a">Physics course</a><a href="/b">Click here</a><a href="/c">اضغط هنا</a>');
        $result = $check->run($page);
        $this->assertSame('warning:links_generic', $result['status'] . ':' . $result['string']);
        $this->assertSame(2, $result['a']);
        $this->assertSame('good:links_ok', $this->run_check($check, $this->make_page('<a href="/a">Physics course</a>')));
    }

    /**
     * Structured data without what Google asks for.
     */
    public function test_structured_data_required_properties(): void {
        $check = new structured_data();
        $article = fn(array $node) => '<script type="application/ld+json">' . json_encode($node + ['@type' => 'Article']) . '</script>';
        $result = $check->run($this->make_page('<p>x</p>', $article(['headline' => 'H'])));
        $this->assertSame('warning:structureddata_missing', $result['status'] . ':' . $result['string']);
        $this->assertSame('author, datePublished', $result['a']['properties']);
        $this->assertSame('good:structureddata_ok', $this->run_check($check, $this->make_page('<p>x</p>',
            $article(['headline' => 'H', 'author' => 'A', 'datePublished' => '2026-01-01']))));
    }
    /**
     * A page that shows the login form or the enrolment page to a crawler is not accessible, whatever its status.
     */
    public function test_accessible_login_and_enrol(): void {
        $this->resetAfterTest();
        global $CFG;
        $check = new accessible();
        $login = page::from_html('<html><body class="pagelayout-login path-login"><p>Log in</p></body></html>',
            $CFG->wwwroot . '/local/pg/index.php?shortname=x', $CFG->wwwroot . '/local/pg/index.php?shortname=x');
        $login->code = 200;
        $this->assertSame('problem:accessible_login', $this->run_check($check, $login));

        $redirected = page::from_html('<html><body><p>Log in</p></body></html>', $CFG->wwwroot . '/course/view.php?id=2',
            get_login_url());
        $redirected->code = 200;
        $this->assertSame('problem:accessible_login', $this->run_check($check, $redirected));

        $enrol = page::from_html('<html><body><p>Enrolment options</p></body></html>', $CFG->wwwroot . '/course/view.php?id=2',
            $CFG->wwwroot . '/enrol/index.php?id=2');
        $enrol->code = 200;
        $this->assertSame('problem:accessible_enrol', $this->run_check($check, $enrol));

        $forbidden = $this->make_page('<p>x</p>');
        $forbidden->code = 403;
        $this->assertSame('problem:accessible_error', $this->run_check($check, $forbidden));
    }

    /**
     * How the site treats crawlers follows its settings.
     */
    public function test_crawler_access(): void {
        $this->resetAfterTest();
        $check = new crawler_access();
        $page = $this->make_page('<p>x</p>');
        set_config('forcelogin', 0);
        set_config('opentowebcrawlers', 0);
        set_config('autologinguests', 0);
        $this->assertSame('info:crawler_open', $this->run_check($check, $page));
        set_config('autologinguests', 1);
        $this->assertSame('info:crawler_open_auto', $this->run_check($check, $page));
        set_config('forcelogin', 1);
        $this->assertSame('warning:crawler_autologin', $this->run_check($check, $page));
        set_config('opentowebcrawlers', 1);
        $this->assertSame('info:crawler_guest', $this->run_check($check, $page));
        set_config('opentowebcrawlers', 0);
        set_config('autologinguests', 0);
        $this->assertSame('problem:crawler_login', $this->run_check($check, $page));
        // It only informs: the weight keeps it out of the scores.
        $this->assertSame(0, $check->get_weight());
    }
}
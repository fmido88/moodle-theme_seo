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
use theme_seo\analysis\checks\canonical;
use theme_seo\analysis\checks\content_length;
use theme_seo\analysis\checks\focus_keyword;
use theme_seo\analysis\checks\headings;
use theme_seo\analysis\checks\images_alt;
use theme_seo\analysis\checks\keyword_density;
use theme_seo\analysis\checks\keyword_in_description;
use theme_seo\analysis\checks\keyword_in_headings;
use theme_seo\analysis\checks\keyword_in_intro;
use theme_seo\analysis\checks\keyword_in_title;
use theme_seo\analysis\checks\links;
use theme_seo\analysis\checks\performance;
use theme_seo\analysis\checks\readability;
use theme_seo\analysis\checks\secondary_keywords;
use theme_seo\analysis\checks\social;
use theme_seo\analysis\checks\structured_data;

/**
 * Tests of the text helpers, the page parser and the content checks of the analyzer.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(page::class)]
#[CoversClass(text::class)]
#[CoversClass(check::class)]
#[CoversClass(focus_keyword::class)]
#[CoversClass(keyword_in_title::class)]
#[CoversClass(keyword_in_description::class)]
#[CoversClass(keyword_in_intro::class)]
#[CoversClass(keyword_density::class)]
#[CoversClass(keyword_in_headings::class)]
#[CoversClass(secondary_keywords::class)]
#[CoversClass(content_length::class)]
#[CoversClass(headings::class)]
#[CoversClass(images_alt::class)]
#[CoversClass(links::class)]
#[CoversClass(readability::class)]
#[CoversClass(canonical::class)]
#[CoversClass(social::class)]
#[CoversClass(structured_data::class)]
#[CoversClass(performance::class)]
final class analysis_checks_test extends \advanced_testcase {
    /**
     * Build a page from properties.
     *
     * @param array $props property => value; headings may list only some levels
     * @return page
     */
    protected function make_page(array $props = []): page {
        $page = new page();
        foreach ($props as $name => $value) {
            if ($name === 'headings') {
                $value = $value + $page->headings;
            }
            $page->$name = $value;
        }
        return $page;
    }

    /**
     * A text of a number of identical words.
     *
     * @param int $count
     * @return string
     */
    protected function words(int $count): string {
        return implode(' ', array_fill(0, $count, 'word'));
    }

    /**
     * Run a check on a page.
     *
     * @param check $check
     * @param page $page
     * @param string $status expected status
     * @param string $string expected string name
     * @return array the result
     */
    protected function assert_result(check $check, page $page, string $status, string $string): array {
        $result = $check->run($page);
        $this->assertSame($status, $result['status']);
        $this->assertSame($string, $result['string']);
        $this->assertSame($check->get_weight(), $result['weight']);
        return $result;
    }

    // Text helpers.

    /**
     * Arabic normalisation.
     */
    public function test_normalise(): void {
        $this->assertSame('مدرسه', text::normalise('مَدْرَسَةٌ'));
        $this->assertSame('مدرسه', text::normalise('مـــدرسـة'));
        $this->assertSame('احمد ابراهيم امن', text::normalise('أحمد إبراهيم آمن'));
        $this->assertSame('علي', text::normalise('على'));
        $this->assertSame('year 2026', text::normalise('Year ٢٠٢٦'));
        $this->assertSame('a b', text::normalise("  A \n B "));
    }

    /**
     * Words of a text.
     */
    public function test_words(): void {
        $this->assertSame(['hello', 'world', "it's"], text::words('Hello, World! It\'s'));
        $this->assertSame(3, text::count_words('دورة البرمجة الجديدة'));
        $this->assertSame(0, text::count_words(' ... '));
    }

    /**
     * The forms of an Arabic word share a stem.
     */
    public function test_stem_arabic(): void {
        $forms = ['الدورات', 'بالدورة', 'دورة'];
        $stems = array_map(fn($form) => text::stem(text::normalise($form)), $forms);
        $this->assertSame([$stems[0], $stems[0], $stems[0]], $stems);
        $this->assertSame(['دور'], array_unique($stems));
    }

    /**
     * English plurals are stemmed.
     */
    public function test_stem_english(): void {
        $this->assertSame('cat', text::stem('cats'));
        $this->assertSame('category', text::stem('categories'));
        $this->assertSame('lesson', text::stem('lessons'));
        $this->assertSame('lesson', text::stem('lesson'));
        $this->assertSame(['learn', 'lesson'], text::stems('Learning Lessons'));
    }

    /**
     * A phrase of two Arabic words is counted.
     */
    public function test_count_phrase_arabic(): void {
        $text = 'تعلم البرمجة بسهولة مع دورة تعلم البرمجة من الصفر';
        $this->assertSame(2, text::count_phrase($text, 'تعلم البرمجة'));
        $this->assertSame(2, text::count_phrase($text, 'تعلّم البرمجه'));
        $this->assertSame(0, text::count_phrase($text, 'البرمجة تعلم'));
        $this->assertSame(0, text::count_phrase($text, ''));
        $this->assertTrue(text::contains($text, 'دورات'));
        $this->assertSame(0, text::position($text, 'تعلم'));
        $this->assertSame(5, text::position($text, 'تعلم البرمجة من'));
        $this->assertNull(text::position($text, 'python'));
    }

    /**
     * Sentences are split on the latin and Arabic marks.
     */
    public function test_sentences(): void {
        $sentences = text::sentences('جملة أولى. هل هذا سؤال؟ نعم! النهاية');
        $this->assertSame(['جملة أولى.', 'هل هذا سؤال؟', 'نعم!', 'النهاية'], $sentences);
        $this->assertSame([], text::sentences('   '));
    }

    // Page parser.

    /**
     * A page is read from its html.
     */
    public function test_page_from_html(): void {
        $html = '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
            . '<title>دورات البرمجة للمبتدئين</title>'
            . '<meta name="description" content="تعلم البرمجة خطوة بخطوة">'
            . '<meta name="keywords" content="دورات البرمجة, تعلم بايثون">'
            . '<meta name="robots" content="NOINDEX, Follow">'
            . '<link rel="canonical" href="https://example.com/course">'
            . '<link rel="alternate" hreflang="en" href="https://example.com/en/course">'
            . '<meta property="og:title" content="OG title">'
            . '<meta property="og:image" content="https://example.com/i.png">'
            . '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Course",'
            . '"provider":{"@type":"Organization"}}</script>'
            . '<script type="application/ld+json">{ broken json</script>'
            . '</head><body>'
            . '<header><h1>اسم الموقع</h1></header>'
            . '<div id="region-main">'
            . '<h1>عنوان الدورة</h1><h2>محتوى الدورة</h2>'
            . '<p>أول فقرة عن دورات البرمجة.</p><p>فقرة ثانية.</p>'
            . '<img src="a.png" alt="صورة الدورة"><img src="/b.png">'
            . '<a href="/mod/page/view.php?id=1">درس</a> <a href="https://other.org/x">خارجي</a>'
            . '<script>var tracking = 1;</script>'
            . '</div></body></html>';
        $page = page::from_html($html, 'https://example.com/course');

        $this->assertSame('ar', $page->lang);
        $this->assertSame('rtl', $page->dir);
        $this->assertSame('دورات البرمجة للمبتدئين', $page->title);
        $this->assertSame('تعلم البرمجة خطوة بخطوة', $page->description);
        $this->assertSame(['دورات البرمجة', 'تعلم بايثون'], $page->keywords);
        $this->assertSame('دورات البرمجة', $page->get_focus_keyword());
        $this->assertSame('noindex, follow', $page->robots);
        $this->assertTrue($page->is_noindex());
        $this->assertSame('https://example.com/course', $page->canonical);
        $this->assertSame('https://example.com/course', $page->finalurl);
        $this->assertSame(['en'], $page->hreflangs);
        $this->assertSame('OG title', $page->social['og:title']);
        $this->assertSame('https://example.com/i.png', $page->social['og:image']);
        $this->assertArrayNotHasKey('og:description', $page->social);
        $this->assertSame(['Course', 'Organization'], $page->schematypes);
        $this->assertSame(1, $page->invalidschemas);
        $this->assertSame(\strlen($html), $page->size);

        // The headings are read from the whole body.
        $this->assertSame(['اسم الموقع', 'عنوان الدورة'], $page->headings[1]);
        $this->assertSame(['محتوى الدورة'], $page->headings[2]);

        // The text is the one of the main region, without scripts.
        $this->assertStringContainsString('أول فقرة عن دورات البرمجة', $page->text);
        $this->assertStringNotContainsString('tracking', $page->text);
        $this->assertStringNotContainsString('اسم الموقع', $page->text);
        $this->assertSame(['أول فقرة عن دورات البرمجة.', 'فقرة ثانية.'], $page->paragraphs);

        $this->assertCount(2, $page->images);
        $this->assertSame('https://example.com/a.png', $page->images[0]['src']);
        $this->assertSame('صورة الدورة', $page->images[0]['alt']);
        $this->assertSame('https://example.com/b.png', $page->images[1]['src']);
        $this->assertNull($page->images[1]['alt']);

        $this->assertCount(2, $page->links);
        $this->assertSame('https://example.com/mod/page/view.php?id=1', $page->links[0]['href']);
        $this->assertSame('درس', $page->links[0]['text']);
        $this->assertTrue($page->links[0]['internal']);
        $this->assertSame('https://other.org/x', $page->links[1]['href']);
        $this->assertFalse($page->links[1]['internal']);
        $this->assertSame($page->count_words(), text::count_words($page->text));
        $this->assertSame($page->count_words(), $page->to_array()['wordcount']);
    }

    /**
     * An empty html gives an empty page, the final url defaults to the url.
     */
    public function test_page_from_empty_html(): void {
        $page = page::from_html('  ', 'https://example.com/', 'https://example.com/home');
        $this->assertSame('https://example.com/home', $page->finalurl);
        $this->assertSame('', $page->title);
        $this->assertSame('', $page->get_focus_keyword());
        $this->assertSame(0, $page->count_words());
    }

    // The checks.

    /**
     * The focus keyword check.
     */
    public function test_focus_keyword(): void {
        $check = new focus_keyword();
        $this->assertFalse($check->needs_keyword());
        $this->assertSame(4, $check->get_weight());
        $this->assert_result($check, $this->make_page(), check::WARNING, 'focuskeyword_missing');
        $result = $this->assert_result($check, $this->make_page(['keywords' => ['php', 'moodle']]), check::GOOD, 'focuskeyword_ok');
        $this->assertSame('php', $result['a']);
    }

    /**
     * Checks about the keyword say so when there is none.
     */
    public function test_needs_keyword_checks_without_keyword(): void {
        $page = $this->make_page(['title' => 'A title', 'text' => $this->words(100)]);
        $checks = [
            new keyword_in_title(), new keyword_in_description(), new keyword_in_intro(),
            new keyword_density(), new keyword_in_headings(),
        ];
        foreach ($checks as $check) {
            $this->assertTrue($check->needs_keyword());
            $this->assert_result($check, $page, check::INFO, 'nokeyword');
        }
    }

    /**
     * Data for the title check.
     * @return array
     */
    public static function keyword_in_title_provider(): array {
        return [
            'start' => ['Learn PHP programming today', 'php', check::GOOD, 'keywordintitle_start'],
            'elsewhere' => ['A very long title about PHP', 'php', check::GOOD, 'keywordintitle_ok'],
            'absent' => ['Nothing here', 'php', check::PROBLEM, 'keywordintitle_missing'],
            'arabic form' => ['دورات برمجة للمبتدئين', 'دورة برمجة', check::GOOD, 'keywordintitle_start'],
            'empty title' => ['', 'php', check::PROBLEM, 'keywordintitle_missing'],
        ];
    }

    /**
     * The keyword in the title.
     *
     * @param string $title
     * @param string $keyword
     * @param string $status
     * @param string $string
     */
    #[DataProvider('keyword_in_title_provider')]
    public function test_keyword_in_title(string $title, string $keyword, string $status, string $string): void {
        $page = $this->make_page(['title' => $title, 'keywords' => [$keyword]]);
        $this->assert_result(new keyword_in_title(), $page, $status, $string);
    }

    /**
     * The keyword in the description.
     */
    public function test_keyword_in_description(): void {
        $check = new keyword_in_description();
        $page = $this->make_page(['description' => 'All about the PHP language', 'keywords' => ['php']]);
        $this->assert_result($check, $page, check::GOOD, 'keywordindescription_ok');
        $page = $this->make_page(['description' => 'All about languages', 'keywords' => ['php']]);
        $this->assert_result($check, $page, check::WARNING, 'keywordindescription_missing');
        $page = $this->make_page(['description' => 'تعلم الدورات', 'keywords' => ['دورة']]);
        $this->assert_result($check, $page, check::GOOD, 'keywordindescription_ok');
    }

    /**
     * Data for the introduction check.
     * @return array
     */
    public static function keyword_in_intro_provider(): array {
        $filler = implode(' ', array_fill(0, 100, 'word'));
        return [
            'first paragraph' => [['Learn php here'], 'Learn php here', check::GOOD, 'keywordinintro_ok'],
            'in the first words' => [[], 'php ' . $filler, check::GOOD, 'keywordinintro_ok'],
            'too late' => [['Intro paragraph'], $filler . ' php', check::WARNING, 'keywordinintro_missing'],
            'no text' => [[], '', check::WARNING, 'keywordinintro_missing'],
        ];
    }

    /**
     * The keyword in the introduction.
     *
     * @param array $paragraphs
     * @param string $text
     * @param string $status
     * @param string $string
     */
    #[DataProvider('keyword_in_intro_provider')]
    public function test_keyword_in_intro(array $paragraphs, string $text, string $status, string $string): void {
        $page = $this->make_page(['paragraphs' => $paragraphs, 'text' => $text, 'keywords' => ['php']]);
        $this->assert_result(new keyword_in_intro(), $page, $status, $string);
    }

    /**
     * Data for the density check.
     * @return array
     */
    public static function keyword_density_provider(): array {
        $filler = static fn(int $count) => implode(' ', array_fill(0, $count, 'word'));
        return [
            'good' => ['php ' . $filler(99), 'php', check::GOOD, 'keyworddensity_ok', 1.0, 1],
            'rare is fine' => ['php ' . $filler(399), 'php', check::GOOD, 'keyworddensity_ok', 0.3, 1],
            'high' => [str_repeat('php ', 10) . $filler(90), 'php', check::WARNING, 'keyworddensity_high', 10.0, 10],
            'phrase counts all its words' => ['learn php ' . $filler(98), 'learn php', check::GOOD, 'keyworddensity_ok', 2.0, 1],
            'absent' => [$filler(100), 'php', check::WARNING, 'keyworddensity_low', 0.0, 0],
            'no text' => ['', 'php', check::INFO, 'keyworddensity_notext', null, null],
        ];
    }

    /**
     * The keyword density.
     *
     * @param string $text
     * @param string $keyword
     * @param string $status
     * @param string $string
     * @param float|null $density
     * @param int|null $count
     */
    #[DataProvider('keyword_density_provider')]
    public function test_keyword_density(
        string $text,
        string $keyword,
        string $status,
        string $string,
        ?float $density,
        ?int $count
    ): void {
        $page = $this->make_page(['text' => $text, 'keywords' => [$keyword]]);
        $result = $this->assert_result(new keyword_density(), $page, $status, $string);
        if ($density !== null) {
            $this->assertEqualsWithDelta($density, $result['a']['density'], 0.001);
            $this->assertSame($count, $result['a']['count']);
        }
    }

    /**
     * The keyword in the subheadings.
     */
    public function test_keyword_in_headings(): void {
        $check = new keyword_in_headings();
        $page = $this->make_page(['keywords' => ['php'], 'headings' => [2 => ['Why PHP?']]]);
        $this->assert_result($check, $page, check::GOOD, 'keywordinheadings_ok');
        $page = $this->make_page(['keywords' => ['php'], 'headings' => [3 => ['Other', 'Using php']]]);
        $this->assert_result($check, $page, check::GOOD, 'keywordinheadings_ok');
        $page = $this->make_page(['keywords' => ['php'], 'headings' => [2 => ['Other']]]);
        $this->assert_result($check, $page, check::WARNING, 'keywordinheadings_missing');
        $page = $this->make_page(['keywords' => ['php'], 'headings' => [1 => ['PHP']]]);
        $this->assert_result($check, $page, check::INFO, 'keywordinheadings_none');
    }

    /**
     * The secondary keywords.
     */
    public function test_secondary_keywords(): void {
        $check = new secondary_keywords();
        $text = 'Alpha and beta are here';
        $this->assert_result($check, $this->make_page(['keywords' => ['php'], 'text' => $text]), check::INFO, 'secondarykeywords_none');
        $page = $this->make_page(['keywords' => ['php', 'alpha', 'beta'], 'text' => $text]);
        $this->assert_result($check, $page, check::GOOD, 'secondarykeywords_ok');
        $page = $this->make_page(['keywords' => ['php', 'alpha', 'gamma', 'delta'], 'text' => $text]);
        $result = $this->assert_result($check, $page, check::WARNING, 'secondarykeywords_missing');
        $this->assertSame('gamma, delta', $result['a']);
    }

    /**
     * Data for the content length check.
     * @return array
     */
    public static function content_length_provider(): array {
        return [
            'long' => [300, check::GOOD, 'contentlength_ok'],
            'very long' => [1200, check::GOOD, 'contentlength_ok'],
            'not thin' => [150, check::GOOD, 'contentlength_ok'],
            'short' => [149, check::WARNING, 'contentlength_short'],
            'lower limit' => [50, check::WARNING, 'contentlength_short'],
            'almost empty' => [49, check::PROBLEM, 'contentlength_veryshort'],
            'empty' => [0, check::PROBLEM, 'contentlength_veryshort'],
        ];
    }

    /**
     * The content length.
     *
     * @param int $words
     * @param string $status
     * @param string $string
     */
    #[DataProvider('content_length_provider')]
    public function test_content_length(int $words, string $status, string $string): void {
        $page = $this->make_page(['text' => $this->words($words)]);
        $result = $this->assert_result(new content_length(), $page, $status, $string);
        $this->assertSame($words, $result['a']);
    }

    /**
     * Data for the headings check.
     * @return array
     */
    public static function headings_provider(): array {
        return [
            'one h1' => [1, 0, 50, check::GOOD, 'headings_ok'],
            'no h1' => [0, 1, 50, check::PROBLEM, 'headings_missing'],
            'two h1' => [2, 1, 50, check::WARNING, 'headings_multiple'],
            'long without subheadings' => [1, 0, 301, check::WARNING, 'headings_nosub'],
            'long with subheadings' => [1, 1, 301, check::GOOD, 'headings_ok'],
            'h1 problem wins' => [0, 0, 301, check::PROBLEM, 'headings_missing'],
        ];
    }

    /**
     * The headings.
     *
     * @param int $h1
     * @param int $h2
     * @param int $words
     * @param string $status
     * @param string $string
     */
    #[DataProvider('headings_provider')]
    public function test_headings(int $h1, int $h2, int $words, string $status, string $string): void {
        $page = $this->make_page([
            'text' => $this->words($words),
            'headings' => [1 => array_fill(0, $h1, 'H1'), 2 => array_fill(0, $h2, 'H2')],
        ]);
        $result = $this->assert_result(new headings(), $page, $status, $string);
        if ($string === 'headings_multiple') {
            $this->assertSame($h1, $result['a']);
        }
    }

    /**
     * The images alternative texts.
     */
    public function test_images_alt(): void {
        $check = new images_alt();
        $this->assert_result($check, $this->make_page(['keywords' => ['php']]), check::INFO, 'imagesalt_none');

        $images = [['src' => 'a.png', 'alt' => 'The PHP logo'], ['src' => 'b.png', 'alt' => 'Other']];
        $page = $this->make_page(['keywords' => ['php'], 'images' => $images]);
        $this->assert_result($check, $page, check::GOOD, 'imagesalt_ok');

        $images = [['src' => 'a.png', 'alt' => 'The PHP logo'], ['src' => 'b.png', 'alt' => null], ['src' => 'c.png', 'alt' => '']];
        $page = $this->make_page(['keywords' => ['php'], 'images' => $images]);
        $result = $this->assert_result($check, $page, check::WARNING, 'imagesalt_missing');
        $this->assertSame(['missing' => 2, 'total' => 3], $result['a']);

        $images = [['src' => 'a.png', 'alt' => 'A logo']];
        $page = $this->make_page(['keywords' => ['php'], 'images' => $images]);
        $this->assert_result($check, $page, check::WARNING, 'imagesalt_nokeyword');

        // Without a keyword, alternative texts are enough.
        $page = $this->make_page(['images' => $images]);
        $this->assert_result($check, $page, check::GOOD, 'imagesalt_ok');
    }

    /**
     * The links.
     */
    public function test_links(): void {
        $check = new links();
        $this->assert_result($check, $this->make_page(), check::WARNING, 'links_none');

        $links = [['href' => 'https://a.org/', 'text' => 'A', 'internal' => false], ['href' => 'https://s.org/x', 'text' => '', 'internal' => true]];
        $result = $this->assert_result($check, $this->make_page(['links' => $links]), check::WARNING, 'links_emptytext');
        $this->assertSame(1, $result['a']);

        $links = [['href' => 'https://a.org/', 'text' => 'A', 'internal' => false]];
        $this->assert_result($check, $this->make_page(['links' => $links]), check::WARNING, 'links_nointernal');

        $links[] = ['href' => 'https://s.org/x', 'text' => 'Local', 'internal' => true];
        $result = $this->assert_result($check, $this->make_page(['links' => $links]), check::GOOD, 'links_ok');
        $this->assertSame(['internal' => 1, 'external' => 1], $result['a']);
    }

    /**
     * Data for the readability check.
     * @return array
     */
    public static function readability_provider(): array {
        $sentences = static fn(int $length, int $count) => implode(' ', array_fill(
            0,
            $count,
            implode(' ', array_fill(0, $length, 'word')) . '.'
        ));
        return [
            'short sentences' => [$sentences(20, 3), [], check::GOOD, 'readability_ok', 20.0],
            'a bit long' => [$sentences(25, 3), [], check::WARNING, 'readability_long', 25.0],
            'too long' => [$sentences(26, 3), [], check::PROBLEM, 'readability_verylong', 26.0],
            'long paragraph' => [$sentences(10, 16), [$sentences(10, 16)], check::WARNING, 'readability_longparagraphs', 1],
            'short paragraph' => [$sentences(10, 5), [$sentences(10, 5)], check::GOOD, 'readability_ok', 10.0],
            'no text' => ['', [], check::INFO, 'readability_notext', null],
        ];
    }

    /**
     * The readability.
     *
     * @param string $text
     * @param array $paragraphs
     * @param string $status
     * @param string $string
     * @param float|int|null $a
     */
    #[DataProvider('readability_provider')]
    public function test_readability(string $text, array $paragraphs, string $status, string $string, $a): void {
        $page = $this->make_page(['text' => $text, 'paragraphs' => $paragraphs]);
        $result = $this->assert_result(new readability(), $page, $status, $string);
        if ($a !== null) {
            $this->assertEquals($a, $result['a']);
        }
    }

    /**
     * Data for the canonical check.
     * @return array
     */
    public static function canonical_provider(): array {
        return [
            'missing' => ['', 'https://example.com/a', check::WARNING, 'canonical_missing'],
            'same' => ['https://example.com/a', 'https://example.com/a', check::GOOD, 'canonical_ok'],
            'trailing slash and anchor' => ['https://example.com/a/#top', 'https://example.com/a', check::GOOD, 'canonical_ok'],
            'sorted query' => ['https://example.com/a?b=2&a=1', 'https://example.com/a?a=1&b=2', check::GOOD, 'canonical_ok'],
            'other query' => ['https://example.com/a', 'https://example.com/a?id=2', check::INFO, 'canonical_other'],
            'other page' => ['https://example.com/b', 'https://example.com/a', check::INFO, 'canonical_other'],
        ];
    }

    /**
     * The canonical url.
     *
     * @param string $canonical
     * @param string $finalurl
     * @param string $status
     * @param string $string
     */
    #[DataProvider('canonical_provider')]
    public function test_canonical(string $canonical, string $finalurl, string $status, string $string): void {
        $page = $this->make_page(['canonical' => $canonical, 'url' => $finalurl, 'finalurl' => $finalurl]);
        $result = $this->assert_result(new canonical(), $page, $status, $string);
        if ($string === 'canonical_other') {
            $this->assertSame($canonical, $result['a']);
        }
    }

    /**
     * The social tags.
     */
    public function test_social(): void {
        $check = new social();
        $this->assert_result($check, $this->make_page(), check::WARNING, 'social_missing');
        $page = $this->make_page(['social' => ['og:title' => 'T', 'og:image' => 'i.png']]);
        $this->assert_result($check, $page, check::WARNING, 'social_missing');
        $page = $this->make_page(['social' => ['og:title' => 'T', 'og:description' => 'D']]);
        $this->assert_result($check, $page, check::WARNING, 'social_noimage');
        $page = $this->make_page(['social' => ['og:title' => 'T', 'og:description' => 'D', 'og:image' => 'i.png']]);
        $this->assert_result($check, $page, check::GOOD, 'social_ok');
    }

    /**
     * The structured data.
     */
    public function test_structured_data(): void {
        $check = new structured_data();
        $this->assert_result($check, $this->make_page(), check::WARNING, 'structureddata_none');
        $page = $this->make_page(['schematypes' => ['Course'], 'invalidschemas' => 1]);
        $this->assert_result($check, $page, check::PROBLEM, 'structureddata_invalid');
        $page = $this->make_page(['schematypes' => ['Course', 'Organization']]);
        $result = $this->assert_result($check, $page, check::GOOD, 'structureddata_ok');
        $this->assertSame('Course, Organization', $result['a']);
    }

    /**
     * The performance.
     */
    public function test_performance(): void {
        $this->resetAfterTest();
        $check = new performance();
        $this->assert_result($check, $this->make_page(), check::INFO, 'performance_unknown');

        $page = $this->make_page(['size' => 3 * 1024 * 1024, 'time' => 0.5]);
        $this->assert_result($check, $page, check::WARNING, 'performance_size');

        $page = $this->make_page(['size' => 1000, 'time' => 4.26]);
        $result = $this->assert_result($check, $page, check::WARNING, 'performance_slow');
        $this->assertEquals(4.3, $result['a']);

        $page = $this->make_page(['size' => 100 * 1024, 'time' => 0.44]);
        $result = $this->assert_result($check, $page, check::GOOD, 'performance_ok');
        $this->assertEquals(0.4, $result['a']['time']);
        $this->assertSame(display_size(100 * 1024), $result['a']['size']);
    }
}

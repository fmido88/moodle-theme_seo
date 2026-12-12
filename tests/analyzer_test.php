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

use theme_seo\analysis\analyzer;
use theme_seo\analysis\check;
use theme_seo\analysis\page;
use theme_seo\analysis\pagespeed;
use theme_seo\tasks\crawl;

/**
 * Tests of the analyzer: score, storage, PageSpeed Insights, the crawl task and the preview editing.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(analyzer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(pagespeed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(crawl::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\save_meta::class)]
final class analyzer_test extends \advanced_testcase {
    /**
     * A fake fetch returning a parsed page.
     *
     * @param string $html
     * @param int $code
     * @param string $finalurl
     * @return callable
     */
    private function fake_fetch(string $html, int $code = 200, string $finalurl = ''): callable {
        return function(string $url) use ($html, $code, $finalurl): page {
            $page = page::from_html($html, $url, $finalurl);
            $page->code = $code;
            $page->time = 0.5;
            return $page;
        };
    }

    /**
     * A page with most things right.
     * @return string
     */
    private function good_html(): string {
        global $CFG;
        $words = str_repeat('Physics explains how forces move things around us every day. ', 40);
        return '<!DOCTYPE html><html lang="en" dir="ltr"><head><title>Physics for beginners: forces and motion</title>'
            . '<meta name="description" content="Learn physics from the start: forces, motion and energy explained with videos and '
            . 'exercises for beginners.">'
            . '<meta name="keywords" content="physics, forces">'
            . '<link rel="canonical" href="' . $CFG->wwwroot . '/course/view.php?id=2">'
            . '<meta property="og:title" content="Physics"><meta property="og:description" content="Learn physics">'
            . '<meta property="og:image" content="' . $CFG->wwwroot . '/image.png">'
            . '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Course","name":"Physics"}</script>'
            . '</head><body><div id="region-main"><h1>Physics</h1><p>Physics is fun. ' . $words . '</p>'
            . '<h2>Physics and forces</h2><p>More about forces.</p>'
            . '<img src="a.png" alt="Physics lab"><a href="' . $CFG->wwwroot . '/course/view.php?id=3">Next course</a>'
            . '</div></body></html>';
    }

    /**
     * The score is the weighted average of the statuses, information does not count,
     * a page that can not be opened or indexed scores 0.
     */
    public function test_score(): void {
        $results = [
            ['check' => 'a', 'status' => check::GOOD, 'weight' => 2],
            ['check' => 'b', 'status' => check::WARNING, 'weight' => 2],
            ['check' => 'c', 'status' => check::PROBLEM, 'weight' => 4],
            ['check' => 'd', 'status' => check::INFO, 'weight' => 10],
        ];
        // (2 + 1 + 0) / 8.
        $this->assertSame(38, analyzer::score($results));
        $this->assertSame(0, analyzer::score([]));

        $results[] = ['check' => 'indexable', 'status' => check::PROBLEM, 'weight' => 10];
        $this->assertSame(0, analyzer::score($results));
    }

    /**
     * A page is analysed, stored once per url and exported with texts.
     */
    public function test_analyse_and_store(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $url = $CFG->wwwroot . '/course/view.php?id=2';
        $record = analyzer::analyse_url($url, $this->fake_fetch($this->good_html()));
        $this->assertSame('physics', $record->keyword);
        $this->assertGreaterThanOrEqual(70, $record->score);
        $this->assertSame(\count(analyzer::CHECKS), \count($record->results));
        $statuses = array_column($record->results, 'status', 'check');
        $this->assertSame(check::GOOD, $statuses['accessible']);
        $this->assertSame(check::GOOD, $statuses['keyword_in_title']);
        $this->assertSame(check::GOOD, $statuses['canonical']);

        // The same url with the parameters in another order is the same row.
        analyzer::analyse_url($url . '&', $this->fake_fetch($this->good_html()));
        $this->assertSame(1, $DB->count_records('theme_seo_analysis'));
        $this->assertNotNull(analyzer::get_stored($url));

        $export = analyzer::export(analyzer::get_stored($url));
        $this->assertSame($record->score, $export['score']);
        $this->assertNotEmpty($export['results'][0]['text']);
        $this->assertTrue($export['results'][0]['isgood']);
        $this->assertContains(['href' => $CFG->wwwroot . '/course/view.php?id=3', 'text' => 'Next course', 'internal' => true],
            $export['links']);
    }

    /**
     * A page sending search engines to the login page stops the analysis with a score of 0.
     */
    public function test_login_page(): void {
        global $CFG;
        $this->resetAfterTest();

        $record = analyzer::analyse_url($CFG->wwwroot . '/course/view.php?id=2',
            $this->fake_fetch('<html><head><title>Log in</title></head><body></body></html>', 200, get_login_url()));
        $this->assertSame(0, $record->score);
        $this->assertCount(1, $record->results);
        $this->assertSame('accessible_login', $record->results[0]['string']);
        $this->assertSame(1, (int)$record->problems);
    }

    /**
     * Robots tags of the head add up; a robots tag in the content (pasted html) is only a warning.
     */
    public function test_robots_tags(): void {
        $page = page::from_html('<html><head><meta name="robots" content="index, follow"><meta name="robots" content="noarchive">'
            . '</head><body><div id="region-main"><p>Text</p><meta name="robots" content="noindex,nofollow"></div></body></html>',
            'https://example.com/');
        $this->assertSame('index, follow, noarchive', $page->robots);
        $this->assertSame('noindex,nofollow', $page->bodyrobots);
        $this->assertFalse($page->is_noindex());
        $result = (new analysis\checks\indexable())->run($page);
        $this->assertSame(check::WARNING, $result['status']);
        $this->assertSame('indexable_body', $result['string']);
    }

    /**
     * A request that failed is a problem, even when a status was received.
     */
    public function test_failed_request(): void {
        $page = page::from_html('', 'https://example.com/');
        $page->code = 0;
        $page->error = 'Operation timed out';
        $result = (new analysis\checks\accessible())->run($page);
        $this->assertSame(check::PROBLEM, $result['status']);
        $this->assertSame('accessible_failed', $result['string']);
    }

    /**
     * A sample response of PageSpeed Insights.
     * @return string
     */
    private function psi_response(): string {
        return json_encode([
            'lighthouseResult' => [
                'categories' => [
                    'performance' => ['score' => 0.87],
                    'accessibility' => ['score' => 0.95],
                    'best-practices' => ['score' => 1],
                    'seo' => ['score' => 0.9],
                ],
                'audits' => [
                    'largest-contentful-paint' => ['displayValue' => '2.1 s'],
                    'cumulative-layout-shift' => ['displayValue' => '0.01'],
                ],
            ],
            'loadingExperience' => ['metrics' => ['LARGEST_CONTENTFUL_PAINT_MS' => ['category' => 'FAST']]],
        ]);
    }

    /**
     * PageSpeed Insights needs a key and a public analysed page, keeps results a day and has a daily limit.
     */
    public function test_pagespeed(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $url = $CFG->wwwroot . '/course/view.php?id=2';
        $requests = 0;
        $request = function(string $apiurl) use (&$requests, $url): string {
            $requests++;
            $this->assertStringContainsString('url=' . rawurlencode($url), $apiurl);
            $this->assertStringContainsString('category=SEO', $apiurl);
            return $this->psi_response();
        };

        try {
            pagespeed::get($url, 'mobile', $request);
            $this->fail('An API key is needed');
        } catch (\moodle_exception $e) {
            $this->assertSame('psinotenabled', $e->errorcode);
        }

        set_config('psiapikey', 'testkey', 'theme_seo');
        try {
            pagespeed::get($url, 'mobile', $request);
            $this->fail('Only analysed pages');
        } catch (\moodle_exception $e) {
            $this->assertSame('psinotpublic', $e->errorcode);
        }

        analyzer::analyse_url($url, $this->fake_fetch($this->good_html()));
        $result = pagespeed::get($url, 'mobile', $request);
        $this->assertSame(['performance' => 87, 'accessibility' => 95, 'best-practices' => 100, 'seo' => 90], $result['categories']);
        $this->assertSame('2.1 s', $result['metrics']['lcp']);
        $this->assertSame('FAST', $result['field']['largest_contentful_paint_ms']);
        $this->assertSame(87, (int)$DB->get_field('theme_seo_analysis', 'psiscore', []));

        // Kept for a day.
        pagespeed::get($url, 'mobile', $request);
        $this->assertSame(1, $requests);

        // The daily limit.
        set_config('psidailylimit', 1, 'theme_seo');
        $this->assertSame(0, pagespeed::remaining_today());
        try {
            pagespeed::get($url, 'desktop', $request);
            $this->fail('Daily limit');
        } catch (\moodle_exception $e) {
            $this->assertSame('psilimit', $e->errorcode);
        }

        // Errors of the API are reported.
        $this->expectException(\moodle_exception::class);
        pagespeed::parse(json_encode(['error' => ['message' => 'API key not valid']]));
    }

    /**
     * A page the analyzer found closed to search engines is not sent to PageSpeed Insights.
     */
    public function test_pagespeed_not_public(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('psiapikey', 'testkey', 'theme_seo');
        $url = $CFG->wwwroot . '/course/view.php?id=2';
        analyzer::analyse_url($url, $this->fake_fetch('', 404));

        $this->expectExceptionMessage(get_string('psinotpublic', 'theme_seo'));
        pagespeed::get($url, 'mobile', fn() => $this->psi_response());
    }

    /**
     * The crawl task takes the pages never analysed first, then the oldest analyses.
     */
    public function test_crawl_due_urls(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        set_config('forcelogin', 0);
        $category = $this->getDataGenerator()->create_category();
        (new generator())->store_sitemap();

        $urls = crawl::get_sitemap_urls();
        $home = $CFG->wwwroot . '/';
        $categoryurl = (new \moodle_url('/course/index.php', ['categoryid' => $category->id]))->out(false);
        $this->assertContains($home, $urls);
        $this->assertContains($categoryurl, $urls);

        $this->assertSame([], crawl::get_due_urls(0, WEEKSECS));
        $this->assertCount(1, crawl::get_due_urls(1, WEEKSECS));

        // Analysed recently: not due.
        analyzer::analyse_url($home, $this->fake_fetch($this->good_html()));
        $this->assertNotContains($home, crawl::get_due_urls(100, WEEKSECS));

        // Analysed long ago: due after the pages never analysed.
        $DB->set_field('theme_seo_analysis', 'timeanalysed', time() - 2 * WEEKSECS);
        $due = crawl::get_due_urls(100, WEEKSECS);
        $this->assertSame($home, end($due));
    }

    /**
     * The texts edited in the preview replace the generated ones of exactly that url, empty texts reset them.
     */
    public function test_save_meta(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $url = $CFG->wwwroot . '/course/view.php?id=' . $course->id;

        $result = external\save_meta::execute($url, $context->id, ' A  better title ', 'A better description');
        $this->assertTrue($result['saved']);
        $record = $DB->get_record('theme_seo', ['page_path' => '/course/view.php']);
        $this->assertSame('A better title', $record->title);
        $this->assertSame('A better description', $record->meta_description);
        $this->assertEquals(seo::OVERRIDE_REPLACE, $record->overridetitle);
        $this->assertEquals(seo::OVERRIDE_REPLACE, $record->overridedesc);
        $this->assertSame(['id' => (string)$course->id], json_decode($record->page_params, true));

        external\save_meta::execute($url, $context->id, '', 'Other description');
        $this->assertSame(1, $DB->count_records('theme_seo'));
        $record = $DB->get_record('theme_seo', ['id' => $record->id]);
        $this->assertNull($record->title);
        $this->assertEquals(seo::OVERRIDE_CONCAT, $record->overridetitle);
        $this->assertSame('Other description', $record->meta_description);

        // Only admins.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        external\save_meta::execute($url, $context->id, 'x', 'y');
    }
}

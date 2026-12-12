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

use moodle_url;
use stdClass;
use theme_seo\generator;

/**
 * The SEO analyzer: runs the checks on a page as a search engine gets it, scores it
 * and stores the result in theme_seo_analysis.
 *
 * It runs on demand (the SEO panel, the report page) and in the crawl task, never on normal page views.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analyzer {
    /** The checks, in the order they are shown. */
    public const CHECKS = [
        'accessible', 'indexable',
        'title_length', 'description_length',
        'focus_keyword', 'keyword_in_title', 'keyword_in_description', 'keyword_in_intro',
        'keyword_density', 'keyword_in_headings', 'secondary_keywords',
        'content_length', 'headings', 'readability', 'images_alt', 'links',
        'canonical', 'social', 'structured_data', 'performance',
    ];

    /** Points of each status, the score is their weighted average. */
    protected const POINTS = [check::GOOD => 1.0, check::WARNING => 0.5, check::PROBLEM => 0.0];

    /**
     * The check objects.
     * @return check[]
     */
    public static function get_checks(): array {
        $checks = [];
        foreach (self::CHECKS as $name) {
            $class = '\\theme_seo\\analysis\\checks\\' . $name;
            if (class_exists($class)) {
                $checks[] = new $class();
            }
        }
        return $checks;
    }

    /**
     * Run the checks on a page.
     *
     * @param page $page
     * @return array[] results, see check::run()
     */
    public static function run_checks(page $page): array {
        $results = [];
        foreach (self::get_checks() as $check) {
            $result = $check->run($page);
            $results[] = $result;
            if ($result['check'] === 'accessible' && $result['status'] === check::PROBLEM) {
                // Nothing else to check on an error or login page.
                break;
            }
        }
        return $results;
    }

    /**
     * The score of results, from 0 to 100. Information results do not count.
     *
     * @param array[] $results
     * @return int
     */
    public static function score(array $results): int {
        $total = 0;
        $points = 0;
        foreach ($results as $result) {
            if (!isset(self::POINTS[$result['status']])) {
                continue;
            }
            $total += $result['weight'];
            $points += $result['weight'] * self::POINTS[$result['status']];
        }
        if ($total === 0) {
            return 0;
        }
        // A page search engines can not open or index scores nothing.
        foreach ($results as $result) {
            if (\in_array($result['check'], ['accessible', 'indexable']) && $result['status'] === check::PROBLEM) {
                return 0;
            }
        }
        return (int)round($points / $total * 100);
    }

    /**
     * The text of a result in the current language.
     *
     * @param array $result
     * @return string
     */
    public static function get_result_text(array $result): string {
        $a = $result['a'] ?? null;
        if (\is_array($a)) {
            $a = (object)$a;
        }
        return get_string('check_' . $result['string'], 'theme_seo', $a);
    }

    /**
     * The key of a url in theme_seo_analysis.
     *
     * @param string|moodle_url $url
     * @return string
     */
    public static function url_hash(string|moodle_url $url): string {
        return sha1(generator::url_key($url));
    }

    /**
     * Get, analyse and store a page of the site.
     *
     * @param string|moodle_url $url
     * @param ?callable $fetch function(string $url): page, for tests
     * @return stdClass the stored record, with the decoded results and page
     */
    public static function analyse_url(string|moodle_url $url, ?callable $fetch = null): stdClass {
        $url = (new moodle_url($url))->out(false);
        $page = $fetch ? $fetch($url) : fetcher::fetch($url);
        $results = self::run_checks($page);
        return self::store($url, $page, $results, self::score($results));
    }

    /**
     * Store an analysis.
     *
     * @param string $url
     * @param page $page
     * @param array[] $results
     * @param int $score
     * @return stdClass the record, with the decoded results and page
     */
    public static function store(string $url, page $page, array $results, int $score): stdClass {
        global $DB, $USER;

        $now = time();
        $hash = self::url_hash($url);
        $record = $DB->get_record('theme_seo_analysis', ['urlhash' => $hash]) ?: new stdClass();
        $record->urlhash = $hash;
        $record->url = $url;
        $record->score = $score;
        $record->keyword = \core_text::substr($page->get_focus_keyword(), 0, 255);
        $record->problems = \count(array_filter($results, fn($result) => $result['status'] === check::PROBLEM));
        $record->warnings = \count(array_filter($results, fn($result) => $result['status'] === check::WARNING));
        $record->results = json_encode($results);
        $record->pagedata = json_encode(self::page_data($page));
        $record->timeanalysed = $now;
        $record->timemodified = $now;
        $record->usermodified = (int)($USER->id ?? 0);
        if (empty($record->id)) {
            $record->timecreated = $now;
            $record->id = $DB->insert_record('theme_seo_analysis', $record);
        } else {
            $DB->update_record('theme_seo_analysis', $record);
        }
        return self::decode($record);
    }

    /**
     * What is kept of the page: its head, counts and links (for the link checker).
     *
     * @param page $page
     * @return array
     */
    protected static function page_data(page $page): array {
        $data = $page->to_array();
        $data['links'] = $page->links;
        $data['images'] = \count($page->images);
        $data['headings'] = array_map('count', $page->headings);
        $data['h1'] = $page->headings[1];
        return $data;
    }

    /**
     * Get the stored analysis of a url.
     *
     * @param string|moodle_url $url
     * @return ?stdClass with the decoded results and page
     */
    public static function get_stored(string|moodle_url $url): ?stdClass {
        global $DB;
        $record = $DB->get_record('theme_seo_analysis', ['urlhash' => self::url_hash($url)]);
        return $record ? self::decode($record) : null;
    }

    /**
     * Decode the json fields of a record.
     *
     * @param stdClass $record
     * @return stdClass
     */
    public static function decode(stdClass $record): stdClass {
        $record = clone $record;
        $record->results = json_decode((string)$record->results, true) ?: [];
        $record->pagedata = json_decode((string)$record->pagedata, true) ?: [];
        $record->psi = empty($record->psi) ? null : json_decode($record->psi, true);
        return $record;
    }

    /**
     * Export a stored analysis for the templates and the web services.
     *
     * @param stdClass $record decoded record
     * @return array
     */
    public static function export(stdClass $record): array {
        $results = [];
        foreach ($record->results as $result) {
            $results[] = [
                'check'  => $result['check'],
                'status' => $result['status'],
                'text'   => self::get_result_text($result),
                'weight' => (int)$result['weight'],
                'isgood'    => $result['status'] === check::GOOD,
                'iswarning' => $result['status'] === check::WARNING,
                'isproblem' => $result['status'] === check::PROBLEM,
                'isinfo'    => $result['status'] === check::INFO,
            ];
        }
        $page = $record->pagedata;
        return [
            'id'           => (int)$record->id,
            'url'          => $record->url,
            'score'        => (int)$record->score,
            'scorelevel'   => self::score_level((int)$record->score),
            'keyword'      => (string)$record->keyword,
            'problems'     => (int)$record->problems,
            'warnings'     => (int)$record->warnings,
            'timeanalysed' => (int)$record->timeanalysed,
            'results'      => $results,
            'title'        => (string)($page['title'] ?? ''),
            'description'  => (string)($page['description'] ?? ''),
            'lang'         => (string)($page['lang'] ?? ''),
            'dir'          => (string)($page['dir'] ?? 'ltr'),
            'wordcount'    => (int)($page['wordcount'] ?? 0),
            'social'       => array_map(fn($name, $value) => ['name' => $name, 'value' => $value],
                array_keys($page['social'] ?? []), array_values($page['social'] ?? [])),
            'links'        => array_map(fn($link) => [
                'href'     => (string)$link['href'],
                'text'     => (string)$link['text'],
                'internal' => (bool)$link['internal'],
            ], $page['links'] ?? []),
        ];
    }

    /**
     * The level of a score: good, average or poor.
     *
     * @param int $score
     * @return string
     */
    public static function score_level(int $score): string {
        if ($score >= 80) {
            return 'good';
        }
        return $score >= 50 ? 'average' : 'poor';
    }
}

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
use theme_seo\local\fixes;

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
        'accessible', 'indexable', 'crawler_access',
        'title_length', 'description_length',
        'focus_keyword', 'keyword_in_title', 'keyword_in_description', 'keyword_in_intro',
        'keyword_density', 'keyword_in_headings', 'secondary_keywords',
        'content_length', 'headings', 'heading_order', 'readability', 'images_alt', 'images_performance', 'links',
        'images_files', 'language', 'viewport', 'url_quality', 'hreflang',
        'canonical', 'social', 'structured_data', 'sitemap', 'duplicates', 'core_web_vitals', 'performance',
        // Answer engine optimisation.
        'aeo_question_headings', 'aeo_direct_answers', 'aeo_answer_first', 'aeo_definition', 'aeo_concise',
        'aeo_lists_tables', 'aeo_faq_schema', 'aeo_snippet_controls',
        // Generative engine optimisation.
        'geo_ai_crawlers', 'geo_renderable', 'geo_authorship', 'geo_freshness', 'geo_entity', 'geo_citations',
        'geo_evidence', 'geo_chunks', 'geo_hidden_text', 'geo_llms_txt',
    ];

    /**
     * Where each check can be fixed: the field of the SEO manager form (or schema-editor), the content field of the
     * edit page of the page, and whether the settings of the theme are the place.
     */
    public const FIXES = [
        'indexable'             => ['manager' => 'id_indexable', 'content' => null, 'settings' => false],
        'title_length'          => ['manager' => 'id_title', 'content' => 'title', 'settings' => false],
        'keyword_in_title'      => ['manager' => 'id_title', 'content' => 'title', 'settings' => false],
        'description_length'    => ['manager' => 'id_meta_description', 'content' => 'summary', 'settings' => false],
        'keyword_in_description' => ['manager' => 'id_meta_description', 'content' => 'summary', 'settings' => false],
        'focus_keyword'         => ['manager' => 'id_main_keyword', 'content' => null, 'settings' => false],
        'secondary_keywords'    => ['manager' => 'id_sub_keywords', 'content' => null, 'settings' => false],
        'social'                => ['manager' => 'id_title', 'content' => null, 'settings' => false],
        'structured_data'       => ['manager' => 'schema-editor', 'content' => null, 'settings' => false],
        'aeo_faq_schema'        => ['manager' => 'schema-editor', 'content' => null, 'settings' => false],
        'geo_entity'            => ['manager' => 'schema-editor', 'content' => null, 'settings' => false],
        'geo_citations'         => ['manager' => 'schema-editor', 'content' => 'content', 'settings' => false],
        'geo_authorship'        => ['manager' => 'id_author', 'content' => null, 'settings' => false],
        'aeo_snippet_controls'  => ['manager' => 'id_robots_nosnippet', 'content' => null, 'settings' => false],
        'keyword_in_intro'      => ['manager' => null, 'content' => 'content', 'settings' => false],
        'keyword_density'       => ['manager' => null, 'content' => 'content', 'settings' => false],
        'keyword_in_headings'   => ['manager' => null, 'content' => 'content', 'settings' => false],
        'content_length'        => ['manager' => null, 'content' => 'content', 'settings' => false],
        'headings'              => ['manager' => null, 'content' => 'content', 'settings' => false],
        'heading_order'         => ['manager' => null, 'content' => 'content', 'settings' => false],
        'readability'           => ['manager' => null, 'content' => 'content', 'settings' => false],
        'images_alt'            => ['manager' => null, 'content' => 'content', 'settings' => false],
        'images_performance'    => ['manager' => null, 'content' => 'content', 'settings' => false],
        'links'                 => ['manager' => null, 'content' => 'content', 'settings' => false],
        'aeo_question_headings' => ['manager' => null, 'content' => 'content', 'settings' => false],
        'aeo_direct_answers'    => ['manager' => null, 'content' => 'content', 'settings' => false],
        'aeo_answer_first'      => ['manager' => null, 'content' => 'content', 'settings' => false],
        'aeo_definition'        => ['manager' => null, 'content' => 'content', 'settings' => false],
        'aeo_concise'           => ['manager' => null, 'content' => 'content', 'settings' => false],
        'aeo_lists_tables'      => ['manager' => null, 'content' => 'content', 'settings' => false],
        'geo_freshness'         => ['manager' => null, 'content' => 'content', 'settings' => false],
        'geo_evidence'          => ['manager' => null, 'content' => 'content', 'settings' => false],
        'geo_chunks'            => ['manager' => null, 'content' => 'content', 'settings' => false],
        'images_files'          => ['manager' => null, 'content' => 'content', 'settings' => false],
        'duplicates'            => ['manager' => 'id_title', 'content' => 'title', 'settings' => false],
        'geo_hidden_text'       => ['manager' => null, 'content' => 'content', 'settings' => false],
        'sitemap'               => ['manager' => null, 'content' => null, 'settings' => true],
        'geo_ai_crawlers'       => ['manager' => null, 'content' => null, 'settings' => true],
        'geo_llms_txt'          => ['manager' => null, 'content' => null, 'settings' => true],
        'crawler_access'        => ['manager' => null, 'content' => null, 'settings' => true],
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
     * The group of a result: results stored before the groups existed are SEO.
     *
     * @param array $result
     * @return string
     */
    public static function result_group(array $result): string {
        return $result['group'] ?? check::group_of($result['check']);
    }

    /**
     * The scores of the groups of checks (seo, aeo and geo); null for a group that has no scored result.
     *
     * @param array[] $results
     * @return array<string, ?int>
     */
    public static function scores(array $results): array {
        $scores = [];
        $blocked = self::is_blocked($results);
        foreach (check::GROUPS as $group) {
            $scored = array_filter($results, fn($result) => self::result_group($result) === $group
                && isset(self::POINTS[$result['status']]));
            $scores[$group] = (empty($scored) && !$blocked) ? null : self::score($results, $group);
        }
        return $scores;
    }

    /**
     * Whether a page cannot be opened or indexed, so that nothing else matters.
     *
     * @param array[] $results
     * @return bool
     */
    protected static function is_blocked(array $results): bool {
        foreach ($results as $result) {
            if (\in_array($result['check'], ['accessible', 'indexable']) && $result['status'] === check::PROBLEM) {
                return true;
            }
        }
        return false;
    }

    /**
     * The score of results, from 0 to 100. Information results do not count.
     *
     * @param array[] $results
     * @param string $group the group of checks, the score of the SEO checks by default
     * @return int
     */
    public static function score(array $results, string $group = check::SEO): int {
        $total = 0;
        $points = 0;
        foreach ($results as $result) {
            if (!isset(self::POINTS[$result['status']]) || self::result_group($result) !== $group) {
                continue;
            }
            $total += $result['weight'];
            $points += $result['weight'] * self::POINTS[$result['status']];
        }
        // A page search engines can not open or index scores nothing, in any group.
        if ($total === 0 || self::is_blocked($results)) {
            return 0;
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
        $page->vitals = self::stored_vitals($url);
        $results = self::run_checks($page);
        return self::store($url, $page, $results, self::score($results));
    }

    /**
     * The Core Web Vitals of real visitors that PageSpeed Insights found for a url, when it was measured.
     *
     * @param string $url
     * @return array<string, string> metric => FAST, AVERAGE or SLOW
     */
    protected static function stored_vitals(string $url): array {
        global $DB;
        $psi = $DB->get_field('theme_seo_analysis', 'psi', ['urlhash' => self::url_hash($url)]);
        $psi = empty($psi) ? [] : json_decode($psi, true);
        $field = [];
        foreach ($psi as $strategy) {
            foreach ($strategy['field'] ?? [] as $metric => $category) {
                // The worst of mobile and desktop counts.
                $order = ['FAST' => 1, 'AVERAGE' => 2, 'SLOW' => 3];
                if (($order[$category] ?? 0) > ($order[$field[$metric] ?? ''] ?? 0)) {
                    $field[$metric] = $category;
                }
            }
        }
        return $field;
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
        $scores = self::scores($results);
        $record->aeoscore = $scores[check::AEO];
        $record->geoscore = $scores[check::GEO];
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
     * @param ?int $contextid context of the page, for the fix buttons (derived from the url when not given)
     * @return array
     */
    public static function export(stdClass $record, ?int $contextid = null): array {
        $results = self::export_results($record->results, $record->url, $contextid);
        $page = $record->pagedata;
        $scores = self::scores($record->results);
        $scores[check::SEO] = (int)$record->score;
        return [
            'groups'       => self::export_groups($results, $scores),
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
     * The results of the checks as the report and the services show them, with their text.
     *
     * @param array[] $results
     * @param ?string $url address of the page, the problems and warnings get fix buttons when given
     * @param ?int $contextid context of the page
     * @param bool $manager whether the buttons may open the SEO manager (not when the manager is already open)
     * @return array[]
     */
    public static function export_results(array $results, ?string $url = null, ?int $contextid = null,
            bool $manager = true): array {
        $export = [];
        $targets = null;
        foreach ($results as $result) {
            $fixes = [];
            if ($url !== null && \in_array($result['status'], [check::PROBLEM, check::WARNING]) && isset(self::FIXES[$result['check']])) {
                $targets ??= fixes::for_url($url, $contextid);
                $fixes = fixes::links($result['check'], $manager ? $targets : ['manager' => null] + $targets);
            }
            $export[] = [
                'check'  => $result['check'],
                'group'  => self::result_group($result),
                'status' => $result['status'],
                'text'   => self::get_result_text($result),
                'weight' => (int)$result['weight'],
                'isgood'    => $result['status'] === check::GOOD,
                'iswarning' => $result['status'] === check::WARNING,
                'isproblem' => $result['status'] === check::PROBLEM,
                'isinfo'    => $result['status'] === check::INFO,
                'basis'      => check::basis_of($result['check']),
                // Only what is not documented by the engines is labelled.
                'basislabel' => check::basis_of($result['check']) === check::OFFICIAL ? ''
                    : get_string('basis_' . check::basis_of($result['check']), 'theme_seo'),
                'basishelp'  => check::basis_of($result['check']) === check::OFFICIAL ? ''
                    : get_string('basis_' . check::basis_of($result['check']) . '_help', 'theme_seo'),
                'fixes'     => $fixes,
                'hasfixes'  => !empty($fixes),
            ];
        }
        return $export;
    }

    /**
     * The scores and the results of a page that is not stored, split by group.
     *
     * @param page $page
     * @param ?string $url address of the page, for the fix buttons (none when not given)
     * @param ?int $contextid context of the page
     * @param bool $manager whether the fix buttons may open the SEO manager
     * @return array{score: int, scorelevel: string, groups: array[], results: array[]}
     */
    public static function export_page(page $page, ?string $url = null, ?int $contextid = null, bool $manager = true): array {
        $results = self::run_checks($page);
        $scores = self::scores($results);
        $exported = self::export_results($results, $url, $contextid, $manager);
        return [
            'score'      => (int)$scores[check::SEO],
            'scorelevel' => self::score_level((int)$scores[check::SEO]),
            'groups'     => self::export_groups($exported, $scores),
            'results'    => $exported,
        ];
    }

    /**
     * The results split by group, each with its score, for the report and the SEO panel.
     *
     * @param array[] $results exported results, with their group
     * @param array<string, ?int> $scores score of each group
     * @return array[]
     */
    public static function export_groups(array $results, array $scores): array {
        $groups = [];
        foreach (check::GROUPS as $group) {
            $items = array_values(array_filter($results, fn($result) => $result['group'] === $group));
            $score = $scores[$group] ?? null;
            $level = self::score_level((int)$score);
            $groups[] = [
                'key'          => $group,
                'name'         => get_string('group_' . $group, 'theme_seo'),
                'description'  => get_string('group_' . $group . '_desc', 'theme_seo'),
                'active'       => $group === check::SEO,
                'hasscore'     => $score !== null,
                'score'        => (int)$score,
                'scorelevel'   => $level,
                'scoregood'    => $score !== null && $level === 'good',
                'scoreaverage' => $score !== null && $level === 'average',
                'scorepoor'    => $score !== null && $level === 'poor',
                'problems'     => array_values(array_filter($items, fn($result) => $result['isproblem'])),
                'warnings'     => array_values(array_filter($items, fn($result) => $result['iswarning'])),
                'goods'        => array_values(array_filter($items, fn($result) => $result['isgood'])),
                'infos'        => array_values(array_filter($items, fn($result) => $result['isinfo'])),
                'hasresults'   => !empty($items),
            ];
        }
        return $groups;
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

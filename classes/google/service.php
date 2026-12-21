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

namespace theme_seo\google;

use moodle_exception;
use moodle_url;

/**
 * What the site asks Google about one of its pages: index status, search results, visits, and the request to crawl.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class service {
    /** The actions the manager offers. */
    public const ACTIONS = ['inspect', 'performance', 'analytics', 'indexingapi', 'indexnow'];

    /** Days of search and visit data. */
    public const DAYS = 28;

    /**
     * Whether an action can be offered.
     *
     * @param string $action
     * @return bool
     */
    public static function available(string $action): bool {
        return match ($action) {
            'inspect', 'performance' => client::enabled() && self::property() !== '',
            'analytics'   => client::enabled() && self::ga4property() !== '',
            'indexingapi' => client::enabled() && (bool)get_config('theme_seo', 'googleindexingapi'),
            'indexnow'    => indexnow::enabled(),
            default       => false,
        };
    }

    /**
     * Which actions are offered.
     * @return string[]
     */
    public static function actions(): array {
        return array_values(array_filter(self::ACTIONS, [self::class, 'available']));
    }

    /**
     * The property of Search Console: a domain property (sc-domain:example.com) or a url prefix.
     * @return string
     */
    public static function property(): string {
        return trim((string)get_config('theme_seo', 'googleproperty'));
    }

    /**
     * The id of the property of Google Analytics 4, digits only.
     * @return string
     */
    public static function ga4property(): string {
        return preg_replace('/\D/', '', (string)get_config('theme_seo', 'googlega4'));
    }

    /**
     * Run an action for a page.
     *
     * @param string $action one of ACTIONS
     * @param string $url the address of the page
     * @return array{title: string, rows: array<array{name: string, value: string}>, note: string}
     * @throws moodle_exception
     */
    public static function run(string $action, string $url): array {
        if (!\in_array($action, self::ACTIONS, true) || !self::available($action)) {
            throw new moodle_exception('googlenotenabled', 'theme_seo');
        }
        $rows = match ($action) {
            'inspect'     => self::inspect($url),
            'performance' => self::performance($url),
            'analytics'   => self::analytics($url),
            'indexingapi' => self::queue_indexing($url),
            'indexnow'    => indexnow::submit([$url]),
        };
        return [
            'title' => get_string('google_' . $action, 'theme_seo'),
            'rows'  => $rows,
            'note'  => get_string('google_' . $action . '_note', 'theme_seo'),
        ];
    }

    /**
     * A row of a result.
     *
     * @param string $name a string of the plugin
     * @param mixed $value
     * @return array{name: string, value: string}
     */
    protected static function row(string $name, mixed $value): array {
        return ['name' => get_string($name, 'theme_seo'), 'value' => (string)$value];
    }

    /**
     * The index status of Google for a page (URL Inspection API).
     *
     * @param string $url
     * @return array
     */
    public static function inspect(string $url): array {
        $data = client::post('https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', [
            'inspectionUrl' => $url,
            'siteUrl'       => self::property(),
            'languageCode'  => current_language(),
        ], client::SCOPE_SEARCHCONSOLE);
        return self::parse_inspection($data);
    }

    /**
     * Read the answer of the URL Inspection API.
     *
     * @param array $data
     * @return array
     */
    public static function parse_inspection(array $data): array {
        $status = $data['inspectionResult']['indexStatusResult'] ?? [];
        if (!$status) {
            throw new moodle_exception('googleerror', 'theme_seo', '', 'no index status');
        }
        $rows = [
            self::row('google_verdict', $status['verdict'] ?? ''),
            self::row('google_coverage', $status['coverageState'] ?? ''),
            self::row('google_indexing', $status['indexingState'] ?? ''),
            self::row('google_robots', $status['robotsTxtState'] ?? ''),
            self::row('google_fetch', $status['pageFetchState'] ?? ''),
            self::row('google_crawledas', $status['crawledAs'] ?? ''),
        ];
        if (!empty($status['lastCrawlTime'])) {
            $rows[] = self::row('google_lastcrawl', userdate(strtotime($status['lastCrawlTime'])));
        }
        if (!empty($status['googleCanonical'])) {
            $rows[] = self::row('google_canonical', $status['googleCanonical']);
        }
        if (!empty($status['userCanonical']) && ($status['userCanonical'] !== ($status['googleCanonical'] ?? ''))) {
            $rows[] = self::row('google_usercanonical', $status['userCanonical']);
        }
        return array_values(array_filter($rows, static fn($row) => $row['value'] !== ''));
    }

    /**
     * The date range of the data.
     * @return array{string, string}
     */
    protected static function range(): array {
        // Search Console is two days late.
        return [gmdate('Y-m-d', time() - (self::DAYS + 2) * DAYSECS), gmdate('Y-m-d', time() - 2 * DAYSECS)];
    }

    /**
     * Clicks, impressions, position and the top queries of a page in Google Search (Search Console).
     *
     * @param string $url
     * @return array
     */
    public static function performance(string $url): array {
        [$start, $end] = self::range();
        $endpoint = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode(self::property()) .
            '/searchAnalytics/query';
        $base = [
            'startDate' => $start,
            'endDate'   => $end,
            'dimensionFilterGroups' => [['filters' => [['dimension' => 'page', 'operator' => 'equals', 'expression' => $url]]]],
        ];
        $totals = client::post($endpoint, $base, client::SCOPE_SEARCHCONSOLE);
        $queries = client::post($endpoint, $base + ['dimensions' => ['query'], 'rowLimit' => 10], client::SCOPE_SEARCHCONSOLE);
        return self::parse_performance($totals, $queries);
    }

    /**
     * Read the answers of the search analytics.
     *
     * @param array $totals the answer without dimensions
     * @param array $queries the answer by query
     * @return array
     */
    public static function parse_performance(array $totals, array $queries): array {
        $total = $totals['rows'][0] ?? null;
        if (!$total) {
            return [self::row('google_nodata', get_string('google_nodata_value', 'theme_seo', self::DAYS))];
        }
        $rows = [
            self::row('google_clicks', (int)$total['clicks']),
            self::row('google_impressions', (int)$total['impressions']),
            self::row('google_ctr', round($total['ctr'] * 100, 1) . '%'),
            self::row('google_position', round($total['position'], 1)),
        ];
        foreach ($queries['rows'] ?? [] as $query) {
            $rows[] = ['name' => $query['keys'][0], 'value' => (int)$query['clicks'] . ' / ' . (int)$query['impressions']];
        }
        return $rows;
    }

    /**
     * Visits of a page in Google Analytics 4.
     *
     * @param string $url
     * @return array
     */
    public static function analytics(string $url): array {
        $path = (string)(new moodle_url($url))->get_path(true);
        $query = parse_url($url, PHP_URL_QUERY);
        $path .= $query ? '?' . $query : '';
        $data = client::post('https://analyticsdata.googleapis.com/v1beta/properties/' . self::ga4property() . ':runReport', [
            'dateRanges' => [['startDate' => self::DAYS . 'daysAgo', 'endDate' => 'today']],
            'metrics'    => [
                ['name' => 'screenPageViews'],
                ['name' => 'activeUsers'],
                ['name' => 'averageSessionDuration'],
                ['name' => 'bounceRate'],
            ],
            'dimensionFilter' => ['filter' => [
                'fieldName'    => 'pagePathPlusQueryString',
                'stringFilter' => ['matchType' => 'EXACT', 'value' => $path],
            ]],
        ], client::SCOPE_ANALYTICS);
        return self::parse_analytics($data);
    }

    /**
     * Read the answer of the Analytics Data API.
     *
     * @param array $data
     * @return array
     */
    public static function parse_analytics(array $data): array {
        $values = array_column($data['rows'][0]['metricValues'] ?? [], 'value');
        if (!$values) {
            return [self::row('google_nodata', get_string('google_nodata_value', 'theme_seo', self::DAYS))];
        }
        return [
            self::row('google_views', (int)$values[0]),
            self::row('google_users', (int)$values[1]),
            self::row('google_duration', format_time((int)round((float)$values[2]))),
            self::row('google_bounce', round((float)$values[3] * 100, 1) . '%'),
        ];
    }

    /**
     * Put the page in the queue of the Indexing API: a task sends the queue within the daily quota of Google.
     *
     * @param string $url
     * @return array
     */
    public static function queue_indexing(string $url): array {
        $place = queue::add([$url]);
        return [
            self::row('google_queued', get_string('yes')),
            self::row('google_queueplace', $place),
            self::row('google_quotaleft', queue::remaining_today()),
        ];
    }

    /**
     * Tell Google the page changed (Indexing API). Google supports it for job postings and live streams.
     *
     * @param string $url
     * @return array
     */
    public static function indexing_api(string $url): array {
        $data = client::post('https://indexing.googleapis.com/v3/urlNotifications:publish', [
            'url'  => $url,
            'type' => 'URL_UPDATED',
        ], client::SCOPE_INDEXING);
        $time = $data['urlNotificationMetadata']['latestUpdate']['notifyTime'] ?? '';
        return [
            self::row('google_sent', get_string('yes')),
            self::row('google_senttime', $time ? userdate(strtotime($time)) : userdate(time())),
        ];
    }
}

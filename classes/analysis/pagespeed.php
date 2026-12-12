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

use moodle_exception;
use stdClass;

/**
 * Google PageSpeed Insights for the public pages of the site.
 *
 * Optional: it needs an API key. Only pages the analyzer found open to search engines are sent,
 * results are kept for a day and the number of requests per day is limited.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pagespeed {
    /** The API endpoint. */
    public const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    /** How long a result is kept, in seconds. */
    public const TTL = DAYSECS;

    /** The strategies of the API. */
    public const STRATEGIES = ['mobile', 'desktop'];

    /** The categories reported, as named in the result. */
    protected const CATEGORIES = ['performance', 'accessibility', 'best-practices', 'seo'];

    /** The lab metrics reported, audit name => short name. */
    protected const AUDITS = [
        'first-contentful-paint'   => 'fcp',
        'largest-contentful-paint' => 'lcp',
        'total-blocking-time'      => 'tbt',
        'cumulative-layout-shift'  => 'cls',
        'speed-index'              => 'si',
    ];

    /**
     * Whether PageSpeed Insights is set up.
     * @return bool
     */
    public static function enabled(): bool {
        return trim((string)get_config('theme_seo', 'psiapikey')) !== '';
    }

    /**
     * Requests left today.
     * @return int
     */
    public static function remaining_today(): int {
        $limit = (int)(get_config('theme_seo', 'psidailylimit') ?: 100);
        if (get_config('theme_seo', 'psiday') !== date('Ymd')) {
            return $limit;
        }
        return max(0, $limit - (int)get_config('theme_seo', 'psicount'));
    }

    /**
     * Count one request.
     * @return void
     */
    protected static function count_request(): void {
        $today = date('Ymd');
        $count = get_config('theme_seo', 'psiday') === $today ? (int)get_config('theme_seo', 'psicount') : 0;
        set_config('psiday', $today, 'theme_seo');
        set_config('psicount', $count + 1, 'theme_seo');
    }

    /**
     * Get the PageSpeed result of a url, from the stored analysis when it is recent.
     *
     * @param string $url
     * @param string $strategy mobile or desktop
     * @param ?callable $request function(string $apiurl): string, for tests
     * @return array the result, see parse()
     * @throws moodle_exception when not set up, the page is not public, the daily limit is reached or the API fails
     */
    public static function get(string $url, string $strategy = 'mobile', ?callable $request = null): array {
        global $DB;

        if (!\in_array($strategy, self::STRATEGIES, true)) {
            throw new moodle_exception('invalidparameter', 'debug');
        }
        if (!self::enabled()) {
            throw new moodle_exception('psinotenabled', 'theme_seo');
        }

        $record = analyzer::get_stored($url);
        if (!$record || !self::is_public($record)) {
            throw new moodle_exception('psinotpublic', 'theme_seo');
        }

        $stored = $record->psi[$strategy] ?? null;
        if ($stored && $stored['time'] > time() - self::TTL) {
            return $stored;
        }

        if (self::remaining_today() <= 0) {
            throw new moodle_exception('psilimit', 'theme_seo');
        }

        $apiurl = new \moodle_url(self::ENDPOINT, [
            'url'      => $record->url,
            'key'      => trim((string)get_config('theme_seo', 'psiapikey')),
            'strategy' => $strategy,
            'locale'   => current_language(),
        ]);
        // The API takes the category parameter several times.
        $apiurl = $apiurl->out(false) . '&category=PERFORMANCE&category=ACCESSIBILITY&category=BEST_PRACTICES&category=SEO';

        self::count_request();
        $response = $request ? $request($apiurl) : self::request($apiurl);
        $result = self::parse($response);

        $psi = $record->psi ?? [];
        $psi[$strategy] = $result;
        $update = new stdClass();
        $update->id = $record->id;
        $update->psi = json_encode($psi);
        if ($strategy === 'mobile') {
            $update->psiscore = $result['categories']['performance'] ?? null;
        }
        $update->timemodified = time();
        $DB->update_record('theme_seo_analysis', $update);

        return $result;
    }

    /**
     * Whether the analyzer found the page open to search engines.
     *
     * @param stdClass $record decoded analysis
     * @return bool
     */
    public static function is_public(stdClass $record): bool {
        foreach ($record->results as $result) {
            if (\in_array($result['check'], ['accessible', 'indexable']) && $result['status'] === check::PROBLEM) {
                return false;
            }
        }
        return !empty($record->results);
    }

    /**
     * Request the API.
     *
     * @param string $apiurl
     * @return string
     */
    protected static function request(string $apiurl): string {
        global $CFG;
        require_once("$CFG->libdir/filelib.php");
        $curl = new \curl();
        $curl->setopt(['CURLOPT_CONNECTTIMEOUT' => 10, 'CURLOPT_TIMEOUT' => 90]);
        $response = (string)$curl->get($apiurl);
        if ($curl->get_errno()) {
            throw new moodle_exception('psierror', 'theme_seo', '', s($curl->error));
        }
        return $response;
    }

    /**
     * Read the scores and metrics of an API response.
     *
     * @param string $response
     * @return array{time: int, categories: array<string, int>, metrics: array<string, string>, field: array<string, string>}
     */
    public static function parse(string $response): array {
        $data = json_decode($response, true);
        if (!\is_array($data)) {
            throw new moodle_exception('psierror', 'theme_seo', '', 'invalid response');
        }
        if (isset($data['error'])) {
            throw new moodle_exception('psierror', 'theme_seo', '', s($data['error']['message'] ?? 'error'));
        }

        $lighthouse = $data['lighthouseResult'] ?? [];
        $categories = [];
        foreach (self::CATEGORIES as $category) {
            $score = $lighthouse['categories'][$category]['score'] ?? null;
            if ($score !== null) {
                $categories[$category] = (int)round($score * 100);
            }
        }

        $metrics = [];
        foreach (self::AUDITS as $audit => $name) {
            if (isset($lighthouse['audits'][$audit]['displayValue'])) {
                $metrics[$name] = (string)$lighthouse['audits'][$audit]['displayValue'];
            }
        }

        // Field data of real visitors, when Chrome has enough of it.
        $field = [];
        foreach ($data['loadingExperience']['metrics'] ?? [] as $name => $metric) {
            $field[strtolower($name)] = (string)($metric['category'] ?? '');
        }

        return ['time' => time(), 'categories' => $categories, 'metrics' => $metrics, 'field' => $field];
    }
}

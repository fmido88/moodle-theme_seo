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

/**
 * The pages waiting to be sent to the Indexing API of Google.
 *
 * Google gives a project a small number of requests a day (200 by default), so a page is queued and a
 * scheduled task sends the queue slowly instead of at once. The request tells Google the page changed, Google
 * decides whether and when to crawl it.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class queue {
    /** Most pages waiting. */
    public const MAX = 2000;

    /** Requests a day when the setting is empty: the default of Google. */
    public const DEFAULT_DAILY = 200;

    /**
     * The waiting pages, oldest first.
     * @return string[]
     */
    public static function all(): array {
        $list = json_decode((string)get_config('theme_seo', 'googleindexingqueue'), true);
        return \is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    /**
     * Save the waiting pages.
     * @param string[] $list
     * @return void
     */
    protected static function save(array $list): void {
        set_config('googleindexingqueue', json_encode(array_values($list)), 'theme_seo');
    }

    /**
     * Put pages in the queue.
     *
     * @param string[] $urls
     * @return int the place of the last page in the queue
     */
    public static function add(array $urls): int {
        $list = self::all();
        foreach ($urls as $url) {
            if (!\in_array($url, $list, true) && \count($list) < self::MAX) {
                $list[] = $url;
            }
        }
        self::save($list);
        $place = array_search(end($urls), $list, true);
        return $place === false ? \count($list) : $place + 1;
    }

    /**
     * Requests left today.
     * @return int
     */
    public static function remaining_today(): int {
        $limit = (int)(get_config('theme_seo', 'googleindexingdaily') ?: self::DEFAULT_DAILY);
        if (get_config('theme_seo', 'googleindexingday') !== gmdate('Ymd')) {
            return $limit;
        }
        return max(0, $limit - (int)get_config('theme_seo', 'googleindexingcount'));
    }

    /**
     * Send the pages the quota of today allows.
     *
     * @param ?callable $send function(string $url): void, for tests, throws when Google refuses
     * @return int pages sent
     */
    public static function process(?callable $send = null): int {
        $send ??= static fn(string $url) => service::indexing_api($url);
        $list = self::all();
        $sent = 0;
        while ($list && self::remaining_today() > 0) {
            $url = $list[0];
            $today = gmdate('Ymd');
            $count = get_config('theme_seo', 'googleindexingday') === $today ? (int)get_config('theme_seo', 'googleindexingcount') : 0;
            set_config('googleindexingday', $today, 'theme_seo');
            set_config('googleindexingcount', $count + 1, 'theme_seo');
            try {
                $send($url);
                $sent++;
            } catch (\moodle_exception $e) {
                // A page Google refuses would block the others forever: drop it and tell the admin in the log.
                mtrace("Google refused $url: " . $e->getMessage());
            }
            array_shift($list);
            self::save($list);
        }
        return $sent;
    }
}

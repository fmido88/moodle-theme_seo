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

namespace theme_seo\tasks;

use theme_seo\analysis\analyzer;
use theme_seo\generator;

/**
 * Analyse the pages of the sitemap a few at a time: the pages never analysed first,
 * then the oldest analyses.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class crawl extends \core\task\scheduled_task {
    /**
     * Name of the task.
     * @return string
     */
    public function get_name() {
        return get_string('crawltask', 'theme_seo');
    }

    /**
     * The urls of the stored sitemap.
     * @return string[]
     */
    public static function get_sitemap_urls(): array {
        $urls = [];
        $index = generator::get_stored_file();
        if ($index === null) {
            return $urls;
        }
        $dir = dirname($index);
        foreach (glob($dir . '/' . generator::PART_PREFIX . '*.xml') ?: [] as $part) {
            $xml = @simplexml_load_file($part);
            if (!$xml) {
                continue;
            }
            foreach ($xml->url as $url) {
                $urls[] = (string)$url->loc;
            }
        }
        return array_values(array_unique($urls));
    }

    /**
     * The urls to analyse now.
     *
     * @param int $batch how many
     * @param int $interval seconds before an analysis is renewed
     * @return string[]
     */
    public static function get_due_urls(int $batch, int $interval): array {
        global $DB;
        if ($batch <= 0) {
            return [];
        }
        $analysed = $DB->get_records_menu('theme_seo_analysis', null, '', 'urlhash, timeanalysed');
        $due = [];
        foreach (self::get_sitemap_urls() as $url) {
            $time = $analysed[analyzer::url_hash($url)] ?? 0;
            if ($time <= time() - $interval) {
                $due[$url] = (int)$time;
            }
        }
        asort($due);
        return \array_slice(array_keys($due), 0, $batch);
    }

    /**
     * Run the task.
     * @return void
     */
    public function execute() {
        $batch = get_config('theme_seo', 'crawlbatch');
        $batch = $batch === false ? 5 : (int)$batch;
        $interval = (int)(get_config('theme_seo', 'crawlinterval') ?: 7 * DAYSECS);
        foreach (self::get_due_urls($batch, $interval) as $url) {
            try {
                $record = analyzer::analyse_url($url);
                mtrace("{$url}: {$record->score}");
            } catch (\Throwable $e) {
                mtrace("{$url}: " . $e->getMessage());
            }
        }
    }
}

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

namespace theme_seo\analysis\checks;

use theme_seo\analysis\check;
use theme_seo\analysis\page;
use theme_seo\analysis\site;

/**
 * The crawlers of AI search engines may read the page: robots.txt does not block the bots that fetch pages to answer
 * (and to cite them). Blocking the bots that collect training data is a choice, it is reported but not scored.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geo_ai_crawlers extends check {
    /** Bots that fetch pages to answer a question or to build a search index: blocking them hides the page from answers. */
    public const ANSWER_BOTS = [
        'Googlebot', 'Bingbot', 'OAI-SearchBot', 'PerplexityBot', 'Claude-SearchBot',
    ];

    /** Fetchers that act for a user who asked for the page: vendors say robots.txt may not apply to them. */
    public const USER_BOTS = ['ChatGPT-User', 'Perplexity-User', 'Claude-User'];

    /** Bots that collect text to train models. */
    public const TRAINING_BOTS = [
        'GPTBot', 'ClaudeBot', 'anthropic-ai', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Bytespider',
        'meta-externalagent',
    ];

    #[\Override]
    public function get_weight(): int {
        return 8;
    }

    /**
     * The bots that may not fetch the page.
     *
     * @param page $page
     * @param string[] $bots
     * @return string[]
     */
    protected static function blocked(page $page, array $bots): array {
        $site = $page->site ?? site::for_page($page);
        if ($site->robots === null) {
            return [];
        }
        $parts = parse_url($page->finalurl ?: $page->url);
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        return array_values(array_filter($bots, fn($bot) => !$site->robots->is_allowed($bot, $path)));
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $answer = self::blocked($page, self::ANSWER_BOTS);
        if (!empty($answer)) {
            return [self::PROBLEM, 'geo_crawlers_blocked', implode(', ', $answer)];
        }
        $user = self::blocked($page, self::USER_BOTS);
        if (!empty($user)) {
            return [self::INFO, 'geo_crawlers_user', implode(', ', $user)];
        }
        $training = self::blocked($page, self::TRAINING_BOTS);
        if (!empty($training)) {
            return [self::INFO, 'geo_crawlers_training', implode(', ', $training)];
        }
        return [self::GOOD, 'geo_crawlers_ok'];
    }
}

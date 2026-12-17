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

/**
 * One check of the analyzer.
 *
 * A check returns a status and the name of the string explaining it. The strings are
 * stored, not their text, so a stored analysis is shown in the language of the reader:
 * the text of a result is get_string('check_' . $string, 'theme_seo', $a).
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class check {
    /** The check passed. */
    public const GOOD = 'good';

    /** Something can be improved. */
    public const WARNING = 'warning';

    /** Something is wrong. */
    public const PROBLEM = 'problem';

    /** For information, not part of the score. */
    public const INFO = 'info';

    /** Search engine optimisation: ranking in the results of search engines. */
    public const SEO = 'seo';

    /** Answer engine optimisation: being picked as the answer, a featured snippet or a spoken answer. */
    public const AEO = 'aeo';

    /** Generative engine optimisation: being cited by the answers of AI engines. */
    public const GEO = 'geo';

    /** The groups of checks, each has its own score. */
    public const GROUPS = [self::SEO, self::AEO, self::GEO];

    /**
     * Name of the check, the class name without namespace.
     * @return string
     */
    public function get_name(): string {
        $parts = explode('\\', static::class);
        return end($parts);
    }

    /** The check follows what a search engine or an AI vendor documents. */
    public const OFFICIAL = 'official';

    /** The check is backed by research, not by the documentation of an engine. */
    public const RESEARCH = 'research';

    /** The check is a rule of thumb of the industry, no engine documents it. */
    public const HEURISTIC = 'heuristic';

    /** Checks that follow the official documentation of Google, Bing and the AI vendors. */
    protected const OFFICIAL_CHECKS = [
        'accessible', 'indexable', 'crawler_access', 'images_alt', 'images_files', 'links', 'canonical', 'hreflang',
        'viewport', 'structured_data', 'core_web_vitals', 'sitemap', 'duplicates', 'aeo_snippet_controls',
        'geo_ai_crawlers', 'geo_authorship', 'geo_hidden_text',
    ];

    /** Checks whose advice comes from research on generative engines. */
    protected const RESEARCH_CHECKS = ['geo_evidence', 'geo_citations'];

    /**
     * What a check stands on: the documentation of the engines, research, or a rule of thumb.
     *
     * @param string $name name of the check
     * @return string one of the OFFICIAL, RESEARCH and HEURISTIC constants
     */
    public static function basis_of(string $name): string {
        if (\in_array($name, self::OFFICIAL_CHECKS, true)) {
            return self::OFFICIAL;
        }
        return \in_array($name, self::RESEARCH_CHECKS, true) ? self::RESEARCH : self::HEURISTIC;
    }

    /**
     * The group of a check by its name: aeo_* and geo_* checks are of their groups, the others are SEO.
     *
     * @param string $name name of the check
     * @return string
     */
    public static function group_of(string $name): string {
        foreach ([self::AEO, self::GEO] as $group) {
            if (str_starts_with($name, $group . '_')) {
                return $group;
            }
        }
        return self::SEO;
    }

    /**
     * The group of the check.
     * @return string
     */
    public function get_group(): string {
        return self::group_of($this->get_name());
    }

    /**
     * Weight of the check in the score.
     * @return int
     */
    abstract public function get_weight(): int;

    /**
     * Whether the check is about the focus keyword.
     * @return bool
     */
    public function needs_keyword(): bool {
        return false;
    }

    /**
     * Run the check.
     *
     * @param page $page
     * @return array{0: string, 1: string, 2: mixed} status, string name, string parameter
     */
    abstract protected function evaluate(page $page): array;

    /**
     * Run the check and return its result.
     *
     * @param page $page
     * @return array{check: string, group: string, status: string, string: string, a: mixed, weight: int}
     */
    public function run(page $page): array {
        if ($this->needs_keyword() && $page->get_focus_keyword() === '') {
            [$status, $string, $a] = [self::INFO, 'nokeyword', null];
        } else {
            [$status, $string, $a] = $this->evaluate($page) + [2 => null];
        }
        return [
            'check'  => $this->get_name(),
            'group'  => $this->get_group(),
            'status' => $status,
            'string' => $string,
            'a'      => $a,
            'weight' => $this->get_weight(),
        ];
    }
}

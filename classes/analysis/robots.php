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
 * A robots.txt file: which crawlers may fetch which paths (the rules of RFC 9309, as Google reads them:
 * the longest matching rule wins, allow wins a tie, * and $ are wildcards).
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class robots {
    /** @var array[] groups: ['agents' => string[], 'rules' => [[bool allow, string path]]] */
    protected array $groups = [];

    /** @var string[] the sitemaps the file points to */
    public array $sitemaps = [];

    /**
     * Parse the content of a robots.txt file.
     *
     * @param string $content
     */
    public function __construct(string $content) {
        $agents = [];
        $rules = [];
        $inrules = false;
        $groups = [];
        foreach (preg_split('/\R/', $content) as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line));
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$field, $value] = array_map('trim', explode(':', $line, 2));
            $field = strtolower($field);
            if ($field === 'sitemap') {
                // The value was split at the first colon only, the address keeps its own.
                if ($value !== '') {
                    $this->sitemaps[] = $value;
                }
            } else if ($field === 'user-agent') {
                if ($inrules) {
                    $groups[] = ['agents' => $agents, 'rules' => $rules];
                    $agents = [];
                    $rules = [];
                    $inrules = false;
                }
                $agents[] = strtolower($value);
            } else if ($field === 'allow' || $field === 'disallow') {
                $inrules = true;
                // An empty disallow allows everything: it adds no rule.
                if ($value !== '') {
                    $rules[] = [$field === 'allow', $value];
                }
            }
        }
        if (!empty($agents)) {
            $groups[] = ['agents' => $agents, 'rules' => $rules];
        }
        $this->groups = $groups;
    }

    /**
     * Whether the file has rules for a crawler (its own group, not the * group).
     *
     * @param string $agent product token, like GPTBot
     * @return bool
     */
    public function has_group(string $agent): bool {
        return $this->find_rules($agent, false) !== null;
    }

    /**
     * Whether a crawler may fetch a path.
     *
     * @param string $agent product token, like GPTBot
     * @param string $path path with the query string, like /local/pg/index.php?id=2
     * @return bool
     */
    public function is_allowed(string $agent, string $path = '/'): bool {
        $rules = $this->find_rules($agent, true) ?? [];
        $path = $path === '' ? '/' : $path;
        $best = null;
        $bestlength = -1;
        foreach ($rules as [$allow, $pattern]) {
            if (!self::matches($pattern, $path)) {
                continue;
            }
            $length = \strlen($pattern);
            if ($length > $bestlength || ($length === $bestlength && $allow)) {
                $best = $allow;
                $bestlength = $length;
            }
        }
        return $best ?? true;
    }

    /**
     * The rules that apply to a crawler: its own group, else the group of *.
     *
     * @param string $agent
     * @param bool $fallback use the * group when the crawler has none
     * @return ?array
     */
    protected function find_rules(string $agent, bool $fallback): ?array {
        $agent = strtolower($agent);
        $rules = null;
        $star = null;
        foreach ($this->groups as $group) {
            foreach ($group['agents'] as $name) {
                if ($name === '*') {
                    $star = array_merge($star ?? [], $group['rules']);
                } else if ($name === $agent || ($name !== '' && str_starts_with($agent, $name))) {
                    $rules = array_merge($rules ?? [], $group['rules']);
                }
            }
        }
        return $rules ?? ($fallback ? $star : null);
    }

    /**
     * Whether a robots.txt path pattern matches a path.
     *
     * @param string $pattern
     * @param string $path
     * @return bool
     */
    protected static function matches(string $pattern, string $path): bool {
        $anchored = str_ends_with($pattern, '$');
        $pattern = $anchored ? substr($pattern, 0, -1) : $pattern;
        $regex = '/^' . str_replace('\*', '.*', preg_quote($pattern, '/')) . ($anchored ? '$' : '') . '/';
        return (bool)preg_match($regex, $path);
    }
}

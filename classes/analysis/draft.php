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

use theme_seo\local\schema_entries;
use theme_seo\seo;
use theme_seo\utils;

/**
 * A page as it would be once the settings being edited in the SEO manager are saved.
 *
 * The page is fetched without the saved settings (see {@see seo::is_raw_request()}) and the draft settings are
 * applied to it with the rules of {@see seo}: replace, add to or keep what the page has. The live preview of the
 * manager scores this page, nothing is saved.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class draft {
    /**
     * Apply the draft settings to a page.
     *
     * @param page $raw the page without the saved settings
     * @param array $fields title, overridetitle, meta_description, overridedesc, main_keyword, sub_keywords,
     *      overridekeys, indexable, robots (directives), author, schema_data (json or array), schema_markup (json)
     * @return page a changed copy
     */
    public static function apply(page $raw, array $fields): page {
        $page = clone $raw;

        // The title, the same rules as the SEO class.
        $title = trim((string)($fields['title'] ?? ''));
        if ($title !== '') {
            $original = $raw->title;
            $title = match ((int)($fields['overridetitle'] ?? seo::OVERRIDE_CONCAT)) {
                seo::OVERRIDE_REPLACE => $title,
                seo::OVERRIDE_NOTEXIST => str_word_count($original) > 3 ? $original : $title,
                default => trim($original . ' ' . $title),
            };
            $page->title = utils::shorten_text($title);
        }

        // The description.
        $description = trim((string)($fields['meta_description'] ?? ''));
        if ($description !== '') {
            $original = $raw->description;
            $description = match ((int)($fields['overridedesc'] ?? seo::OVERRIDE_CONCAT)) {
                seo::OVERRIDE_REPLACE => $description,
                seo::OVERRIDE_NOTEXIST => $original !== '' ? $original : $description,
                default => trim($original . ' ' . $description),
            };
            $page->description = utils::shorten_text($description, 160);
        }

        // The keywords: the first one is the focus keyword.
        $keywords = array_filter(array_map('trim', array_merge(
            [(string)($fields['main_keyword'] ?? '')],
            explode(',', (string)($fields['sub_keywords'] ?? ''))
        )), 'strlen');
        if ($keywords) {
            $mode = (int)($fields['overridekeys'] ?? seo::OVERRIDE_CONCAT);
            if ($mode === seo::OVERRIDE_REPLACE) {
                $page->keywords = array_values(array_unique($keywords));
            } else if ($mode === seo::OVERRIDE_NOTEXIST && \count($raw->keywords) > 2) {
                $page->keywords = $raw->keywords;
            } else {
                $page->keywords = array_values(array_unique([...$keywords, ...$raw->keywords]));
            }
        }

        // The robots meta: indexing, and the extra directives that are allowed.
        $extra = array_values(array_intersect((array)($fields['robots'] ?? []), array_values(seo::ROBOTS_OPTIONS)));
        $directives = [!empty($fields['indexable']) ? 'index' : 'noindex', \in_array('nofollow', $extra) ? 'nofollow' : 'follow'];
        foreach ($extra as $directive) {
            if ($directive !== 'nofollow') {
                $directives[] = $directive;
            }
        }
        $page->robots = implode(', ', $directives);

        if (($author = trim((string)($fields['author'] ?? ''))) !== '') {
            $page->author = $author;
        }

        self::apply_schema($page, $fields);

        return $page;
    }

    /**
     * Apply the structured data of the draft: the markup written as JSON replaces everything, the entries of the
     * form are added to what the page has.
     *
     * @param page $page
     * @param array $fields
     * @return void
     */
    protected static function apply_schema(page $page, array $fields): void {
        $custom = json_decode((string)($fields['schema_markup'] ?? ''), true);
        if (\is_array($custom) && $custom) {
            $nodes = $custom['@graph'] ?? [$custom];
            $page->schemas = array_values(array_filter($nodes, 'is_array'));
            return;
        }

        $data = schema_entries::clean($fields['schema_data'] ?? null);
        // The properties replaced in the generated main node, the first node that is not a helper of the page.
        $helpers = ['BreadcrumbList', 'Organization', 'WebSite'];
        foreach ($page->schemas as $index => $node) {
            if (\is_array($node) && !\in_array($node['@type'] ?? '', $helpers, true)) {
                foreach (schema_entries::overrides($data) as $property => $value) {
                    if ($value === null) {
                        unset($page->schemas[$index][$property]);
                    } else {
                        $page->schemas[$index][$property] = $value;
                    }
                }
                break;
            }
        }
        foreach (schema_entries::nodes($data) as $node) {
            $page->schemas[] = $node;
        }
        if ($citations = schema_entries::citations($data)) {
            $page->schemas[] = ['@type' => 'CreativeWork', 'citation' => $citations];
        }
    }
}

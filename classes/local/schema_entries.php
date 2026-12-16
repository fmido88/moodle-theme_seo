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

namespace theme_seo\local;

/**
 * The structured data entries of the SEO manager form.
 *
 * The form (theme_seo/schema_editor) lets normal users add any type of schema.org with inputs, no JSON.
 * What it saves, the "schema data" of a page, is untrusted input from the browser: this class checks it against
 * the vocabulary of schema.org (see schema_catalogue), drops what is invalid or incomplete and turns it into nodes.
 *
 * Schema data:
 * {"nodes": [{"@type": "Event", ...}], "sources": [{"title": "", "url": ""}], "main": {"inLanguage": "ar"}}
 *
 * nodes are added to the markup of the page, sources become citations, main holds the properties that replace
 * those of the main node generated for the page (null removes the property).
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schema_entries {
    /** The most nodes, items of a list and levels the data may have. */
    protected const MAX_NODES = 20;
    protected const MAX_LIST = 100;
    protected const MAX_DEPTH = 6;

    /** The longest text. */
    protected const MAX_TEXT = 5000;

    /** The schemes a web address may have. */
    protected const SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * Clean the schema data posted by the form.
     *
     * @param array|string|null $data the decoded data or its json
     * @return array{nodes?: array[], sources?: array[], main?: array} only what is valid, empty groups removed
     */
    public static function clean(array|string|null $data): array {
        if (\is_string($data)) {
            $data = json_decode($data, true);
        }
        $data = \is_array($data) ? $data : [];

        $nodes = [];
        foreach (\array_slice(array_values((array)($data['nodes'] ?? [])), 0, self::MAX_NODES) as $node) {
            if (\is_array($node) && ($clean = self::clean_node($node, 0))) {
                $nodes[] = $clean;
            }
        }

        $sources = [];
        foreach (\array_slice(array_values((array)($data['sources'] ?? [])), 0, self::MAX_LIST) as $source) {
            $url = self::clean_url((string)($source['url'] ?? ''));
            if ($url !== '') {
                $sources[] = ['title' => self::clean_text((string)($source['title'] ?? '')), 'url' => $url];
            }
        }

        $main = [];
        foreach ((array)($data['main'] ?? []) as $property => $value) {
            if (!\is_string($property) || !isset(schema_catalogue::get()['props'][$property])) {
                continue;
            }
            if ($value === null) {
                $main[$property] = null;
                continue;
            }
            $value = self::clean_value($property, $value, 1);
            if ($value !== null && $value !== '' && $value !== []) {
                $main[$property] = $value;
            }
        }

        return array_filter(['nodes' => $nodes, 'sources' => $sources, 'main' => $main], fn($group) => $group !== []);
    }

    /**
     * What a node of a type must have to be worth publishing: the properties Google requires.
     *
     * @param array $node a clean node
     * @return string[] the missing properties, a group of alternatives is written "a|b"
     */
    public static function missing(array $node): array {
        $missing = [];
        $requirements = schema_catalogue::requirements((string)($node['@type'] ?? ''));
        foreach ($requirements['required'] as $property) {
            if (empty($node[$property])) {
                $missing[] = $property;
            }
        }
        foreach ($requirements['any'] as $group) {
            if (!array_filter($group, fn($property) => !empty($node[$property]))) {
                $missing[] = implode('|', $group);
            }
        }
        return $missing;
    }

    /**
     * Whether a clean node has what is required.
     *
     * @param array $node
     * @return bool
     */
    public static function is_complete(array $node): bool {
        return !self::missing($node);
    }

    /**
     * Clean a node.
     *
     * @param array $node
     * @param int $depth
     * @return array|null null when the type is unknown or the node lacks what it requires
     */
    protected static function clean_node(array $node, int $depth): ?array {
        $type = (string)($node['@type'] ?? '');
        if ($depth > self::MAX_DEPTH || !schema_catalogue::has_type($type)) {
            return null;
        }
        $allowed = array_flip(schema_catalogue::properties($type));
        $clean = ['@type' => $type];
        foreach ($node as $key => $value) {
            if (!\is_string($key) || !isset($allowed[$key])) {
                continue;
            }
            $value = self::clean_value($key, $value, $depth + 1);
            if ($value !== null && $value !== '' && $value !== []) {
                $clean[$key] = $value;
            }
        }
        return self::is_complete($clean) && \count($clean) > 1 ? $clean : null;
    }

    /**
     * Clean the value of a property.
     *
     * @param string $property
     * @param mixed $value
     * @param int $depth
     * @return mixed null when nothing valid is left
     */
    protected static function clean_value(string $property, mixed $value, int $depth): mixed {
        if (\is_array($value)) {
            if (isset($value['@type'])) {
                $type = (string)$value['@type'];
                return schema_catalogue::accepts($property, $type) ? self::clean_node($value, $depth) : null;
            }
            $list = [];
            foreach (\array_slice(array_values($value), 0, self::MAX_LIST) as $item) {
                $item = self::clean_value($property, $item, $depth);
                if ($item !== null && $item !== '' && $item !== []) {
                    $list[] = $item;
                }
            }
            return $list;
        }
        if ($value === null) {
            return null;
        }
        $kind = schema_catalogue::kind($property);
        if (\is_bool($value)) {
            return $kind === schema_catalogue::KIND_BOOLEAN ? $value : null;
        }
        if (\is_int($value) || \is_float($value)) {
            return \in_array($kind, [schema_catalogue::KIND_NUMBER, schema_catalogue::KIND_TEXT], true) ? $value : null;
        }
        $value = trim((string)$value);
        switch ($kind) {
            case schema_catalogue::KIND_ENUM:
                $short = preg_replace('#^https?://schema\.org/#', '', $value);
                return \in_array($short, schema_catalogue::options($property), true) ? 'https://schema.org/' . $short : null;
            case schema_catalogue::KIND_BOOLEAN:
                return \in_array(strtolower($value), ['true', 'false'], true) ? strtolower($value) === 'true' : null;
            case schema_catalogue::KIND_NUMBER:
                return is_numeric($value) ? $value + 0 : null;
            case schema_catalogue::KIND_DATE:
                return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
            case schema_catalogue::KIND_DATETIME:
                $pattern = '/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/';
                return preg_match($pattern, $value) ? $value : null;
            case schema_catalogue::KIND_TIME:
                return preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $value) ? $value : null;
            case schema_catalogue::KIND_URL:
                return self::clean_url($value) ?: null;
        }
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $value, $matches) && !\in_array(strtolower($matches[1]), self::SCHEMES, true)
                && \in_array('URL', schema_catalogue::get()['props'][$property]['r'] ?? [], true)) {
            // A value that may be an address but is a script or another scheme.
            return null;
        }
        return self::clean_text($value);
    }

    /**
     * A text without tags.
     *
     * @param string $text
     * @return string
     */
    protected static function clean_text(string $text): string {
        return mb_substr(trim(clean_param(strip_tags($text), PARAM_TEXT)), 0, self::MAX_TEXT);
    }

    /**
     * A web address with a scheme that can be followed, empty when it is not one.
     *
     * @param string $url
     * @return string
     */
    protected static function clean_url(string $url): string {
        $url = trim($url);
        if (preg_match('#^https?://#i', $url)) {
            return clean_param($url, PARAM_URL);
        }
        return preg_match('/^(mailto|tel):\S+$/i', $url) ? clean_param($url, PARAM_NOTAGS) : '';
    }

    /**
     * The nodes of the page: the entries of the form.
     *
     * @param array $data clean schema data
     * @return array[]
     */
    public static function nodes(array $data): array {
        return array_values($data['nodes'] ?? []);
    }

    /**
     * The properties of the main node of the page that the form replaces.
     *
     * @param array $data clean schema data
     * @return array property => value, null removes the property
     */
    public static function overrides(array $data): array {
        return $data['main'] ?? [];
    }

    /**
     * The sources of the page as schema.org citations.
     *
     * @param array $data clean schema data
     * @return array[]
     */
    public static function citations(array $data): array {
        $citations = [];
        foreach ($data['sources'] ?? [] as $source) {
            $name = trim((string)($source['title'] ?? ''));
            $citations[] = ['@type' => 'CreativeWork', 'name' => $name !== '' ? $name : $source['url'], 'url' => $source['url']];
        }
        return $citations;
    }
}

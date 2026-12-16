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
 * The vocabulary of schema.org: types, their properties, the values a property takes, and what Google requires.
 *
 * data/schema_catalogue.json is generated from the release files of schema.org by devtools/build_schema_catalogue.php,
 * data/schema_google.json is the list of properties Google requires or recommends for the rich results of a type.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schema_catalogue {
    /** Kinds of input a property is edited with. */
    public const KIND_TEXT = 'text';
    public const KIND_LONGTEXT = 'textarea';
    public const KIND_URL = 'url';
    public const KIND_NUMBER = 'number';
    public const KIND_BOOLEAN = 'boolean';
    public const KIND_DATE = 'date';
    public const KIND_DATETIME = 'datetime';
    public const KIND_TIME = 'time';
    public const KIND_ENUM = 'enum';

    /** Properties whose text is long. */
    protected const LONGTEXT = ['description', 'text', 'articleBody', 'reviewBody', 'abstract', 'disambiguatingDescription',
        'recipeInstructions', 'claimReviewed', 'about'];

    /** @var ?array the catalogue */
    protected static ?array $catalogue = null;

    /** @var ?array the requirements of Google */
    protected static ?array $google = null;

    /**
     * The catalogue.
     * @return array{version: string, types: array, props: array, enums: array}
     */
    public static function get(): array {
        if (self::$catalogue === null) {
            $file = __DIR__ . '/../../data/schema_catalogue.json';
            self::$catalogue = is_readable($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
            self::$catalogue += ['version' => '', 'types' => [], 'props' => [], 'enums' => []];
        }
        return self::$catalogue;
    }

    /**
     * What Google requires.
     * @return array
     */
    public static function google(): array {
        if (self::$google === null) {
            $file = __DIR__ . '/../../data/schema_google.json';
            self::$google = is_readable($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
            unset(self::$google['_note']);
        }
        return self::$google;
    }

    /**
     * Whether a type exists and can be used as a node.
     * @param string $type
     * @return bool
     */
    public static function has_type(string $type): bool {
        return isset(self::get()['types'][$type]);
    }

    /**
     * The type and all its ancestors, nearest first.
     *
     * @param string $type
     * @return string[]
     */
    public static function lineage(string $type): array {
        $types = self::get()['types'];
        $lineage = [];
        $queue = [$type];
        while ($queue) {
            $current = array_shift($queue);
            if (isset($lineage[$current]) || !isset($types[$current])) {
                continue;
            }
            $lineage[$current] = $current;
            foreach ($types[$current]['p'] as $parent) {
                $queue[] = $parent;
            }
        }
        return array_values($lineage);
    }

    /**
     * Whether a type is, or descends from, another.
     *
     * @param string $type
     * @param string $ancestor
     * @return bool
     */
    public static function is_a(string $type, string $ancestor): bool {
        return \in_array($ancestor, self::lineage($type), true);
    }

    /**
     * The properties of a type, with those of its ancestors.
     *
     * @param string $type
     * @return string[]
     */
    public static function properties(string $type): array {
        $types = self::get()['types'];
        $properties = [];
        foreach (self::lineage($type) as $name) {
            foreach ($types[$name]['f'] as $property) {
                $properties[$property] = $property;
            }
        }
        return array_values($properties);
    }

    /**
     * What Google asks for a type: its own list, else the one of its nearest ancestor that has one.
     *
     * @param string $type
     * @return array{required: string[], any: array, recommended: string[]}
     */
    public static function requirements(string $type): array {
        $google = self::google();
        foreach (self::lineage($type) as $name) {
            if (isset($google[$name])) {
                return $google[$name] + ['required' => [], 'any' => [], 'recommended' => []];
            }
        }
        return ['required' => [], 'any' => [], 'recommended' => []];
    }

    /**
     * The kind of input of a property, from the types of value it takes.
     *
     * @param string $property
     * @return string
     */
    public static function kind(string $property): string {
        $catalogue = self::get();
        $ranges = $catalogue['props'][$property]['r'] ?? [];
        foreach ($ranges as $range) {
            if (isset($catalogue['enums'][$range])) {
                return self::KIND_ENUM;
            }
        }
        $order = [
            'DateTime' => self::KIND_DATETIME, 'Date' => self::KIND_DATE, 'Time' => self::KIND_TIME,
            'Boolean' => self::KIND_BOOLEAN, 'Integer' => self::KIND_NUMBER, 'Number' => self::KIND_NUMBER,
            'Float' => self::KIND_NUMBER, 'URL' => self::KIND_URL,
        ];
        foreach ($order as $range => $kind) {
            if (\in_array($range, $ranges, true) && !\in_array('Text', $ranges, true)) {
                return $kind;
            }
        }
        if (\in_array('Text', $ranges, true)) {
            return \in_array($property, self::LONGTEXT, true) ? self::KIND_LONGTEXT : self::KIND_TEXT;
        }
        foreach ($order as $range => $kind) {
            if (\in_array($range, $ranges, true)) {
                return $kind;
            }
        }
        return self::KIND_TEXT;
    }

    /**
     * The types of node a property can hold.
     *
     * @param string $property
     * @return string[]
     */
    public static function node_types(string $property): array {
        $types = self::get()['types'];
        return array_values(array_filter(self::get()['props'][$property]['r'] ?? [], fn($range) => isset($types[$range])));
    }

    /**
     * Whether a type can be the value of a property.
     *
     * @param string $property
     * @param string $type
     * @return bool
     */
    public static function accepts(string $property, string $type): bool {
        foreach (self::node_types($property) as $range) {
            if (self::is_a($type, $range)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The values of the enumeration of a property.
     *
     * @param string $property
     * @return string[]
     */
    public static function options(string $property): array {
        $enums = self::get()['enums'];
        $options = [];
        foreach (self::get()['props'][$property]['r'] ?? [] as $range) {
            $options = array_merge($options, $enums[$range] ?? []);
        }
        return $options;
    }

    /**
     * The catalogue the editor needs, with what Google requires.
     *
     * @return array
     */
    public static function export(): array {
        return self::get() + ['google' => self::google()];
    }
}

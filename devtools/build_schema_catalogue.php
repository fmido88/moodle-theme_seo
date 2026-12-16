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

/**
 * Build data/schema_catalogue.json from the vocabulary of schema.org.
 *
 * Usage: php devtools/build_schema_catalogue.php <schemaorg-current-https.jsonld> [output]
 *
 * The file is published with every release of schema.org:
 * https://github.com/schemaorg/schemaorg/tree/main/data/releases
 *
 * The catalogue lists the types with their parents and own properties, the properties with the types of value they
 * take, and the values of the enumerations. The editor of the structured data and the server use it to know which
 * properties a type has, which input fits a property, and what is valid.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

if ($argc < 2 || !is_readable($argv[1])) {
    fwrite(STDERR, "Usage: php build_schema_catalogue.php <schemaorg-current-https.jsonld> [output]\n");
    exit(1);
}
$output = $argv[2] ?? dirname(__DIR__) . '/data/schema_catalogue.json';

$source = json_decode(file_get_contents($argv[1]), true);
$graph = $source['@graph'] ?? [];

/**
 * The name of a schema.org id.
 * @param string $id
 * @return string
 */
function schema_name(string $id): string {
    return preg_replace('#^(schema:|https?://schema.org/)#', '', $id);
}

/**
 * The list of ids of a reference or a list of references.
 * @param mixed $value
 * @return string[]
 */
function schema_ids(mixed $value): array {
    if ($value === null) {
        return [];
    }
    if (\is_string($value)) {
        return [schema_name($value)];
    }
    if (isset($value['@id'])) {
        return [schema_name($value['@id'])];
    }
    $ids = [];
    foreach ($value as $item) {
        $ids = array_merge($ids, schema_ids($item));
    }
    return $ids;
}

/**
 * A short description: the first sentence.
 * @param mixed $comment
 * @return string
 */
function schema_short($comment): string {
    if (\is_array($comment)) {
        $comment = $comment['@value'] ?? reset($comment);
    }
    $text = trim(strip_tags(html_entity_decode((string)$comment)));
    $text = preg_replace('/\s+/', ' ', $text);
    $protected = str_replace(['e.g.', 'i.e.', 'etc.'], ['e~g~', 'i~e~', 'etc~'], $text);
    if (preg_match('/^(.{20,}?[.!?])(\s|$)/u', $protected, $matches)) {
        $text = str_replace(['e~g~', 'i~e~', 'etc~'], ['e.g.', 'i.e.', 'etc.'], $matches[1]);
    }
    return mb_strlen($text) > 150 ? mb_substr($text, 0, 147) . '...' : $text;
}

$classes = [];
$properties = [];
$members = [];
foreach ($graph as $node) {
    $types = schema_ids($node['@type'] ?? []);
    $id = schema_name($node['@id'] ?? '');
    if (isset($node['schema:supersededBy']) || !str_starts_with($node['@id'] ?? '', 'schema:')) {
        continue;
    }
    if (\in_array('rdfs:Class', $types) || \in_array('rdfs:Class', (array)($node['@type'] ?? []))) {
        $classes[$id] = [
            'parents' => schema_ids($node['rdfs:subClassOf'] ?? []),
            'comment' => schema_short($node['rdfs:comment'] ?? ''),
        ];
    } else if (\in_array('rdf:Property', (array)($node['@type'] ?? []))) {
        $properties[$id] = [
            'domains' => schema_ids($node['schema:domainIncludes'] ?? []),
            'ranges' => schema_ids($node['schema:rangeIncludes'] ?? []),
            'comment' => schema_short($node['rdfs:comment'] ?? ''),
        ];
    } else {
        foreach ((array)($node['@type'] ?? []) as $type) {
            $members[schema_name($type)][] = $id;
        }
    }
}

$datatypes = ['Text', 'Number', 'Integer', 'Float', 'Boolean', 'Date', 'DateTime', 'Time', 'URL', 'CssSelectorType',
    'XPathType', 'PronounceableText'];

/**
 * Whether a class descends from another.
 * @param array $classes
 * @param string $name
 * @param string $ancestor
 * @return bool
 */
function schema_descends(array $classes, string $name, string $ancestor): bool {
    if ($name === $ancestor) {
        return true;
    }
    foreach ($classes[$name]['parents'] ?? [] as $parent) {
        if (schema_descends($classes, $parent, $ancestor)) {
            return true;
        }
    }
    return false;
}

$catalogue = ['version' => basename($argv[1]), 'types' => [], 'props' => [], 'enums' => []];
foreach ($classes as $name => $class) {
    if (\in_array($name, $datatypes) || $name === 'DataType') {
        continue;
    }
    if ($name === 'Enumeration' || schema_descends($classes, $name, 'Enumeration')) {
        if (!empty($members[$name])) {
            sort($members[$name]);
            $catalogue['enums'][$name] = $members[$name];
        }
        continue;
    }
    $catalogue['types'][$name] = ['p' => array_values(array_filter($class['parents'], fn($p) => !\in_array($p, $datatypes))),
        'f' => [], 'c' => $class['comment']];
}
ksort($catalogue['types']);

foreach ($properties as $name => $property) {
    $ranges = array_values(array_filter($property['ranges'], fn($range) => isset($catalogue['types'][$range])
        || isset($catalogue['enums'][$range]) || \in_array($range, $datatypes)));
    $catalogue['props'][$name] = ['r' => $ranges, 'c' => $property['comment']];
    foreach ($property['domains'] as $domain) {
        if (isset($catalogue['types'][$domain])) {
            $catalogue['types'][$domain]['f'][] = $name;
        }
    }
}
ksort($catalogue['props']);
foreach ($catalogue['types'] as &$type) {
    sort($type['f']);
}
unset($type);

if (!is_dir(\dirname($output))) {
    mkdir(\dirname($output), 0777, true);
}
file_put_contents($output, json_encode($catalogue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
printf("%d types, %d properties, %d enumerations, %d KB\n", \count($catalogue['types']), \count($catalogue['props']),
    \count($catalogue['enums']), filesize($output) / 1024);

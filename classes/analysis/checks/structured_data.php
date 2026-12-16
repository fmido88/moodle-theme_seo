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

/**
 * The page has valid structured data (JSON-LD).
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class structured_data extends check {
    /**
     * Weight of the check.
     * @return int
     */
    /** Properties Google asks for, by type. */
    public const REQUIRED = [
        'Article' => ['headline', 'author', 'datePublished'],
        'NewsArticle' => ['headline', 'author', 'datePublished'],
        'BlogPosting' => ['headline', 'author', 'datePublished'],
        'Course' => ['name', 'description', 'provider'],
        'FAQPage' => ['mainEntity'],
        'Organization' => ['name'],
        'LocalBusiness' => ['name', 'address'],
        'Product' => ['name'],
        'BreadcrumbList' => ['itemListElement'],
    ];

    public function get_weight(): int {
        return 3;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        if ($page->invalidschemas > 0) {
            return [self::PROBLEM, 'structureddata_invalid', $page->invalidschemas];
        }
        if (empty($page->schematypes)) {
            return [self::WARNING, 'structureddata_none'];
        }
        foreach (self::REQUIRED as $type => $properties) {
            foreach ($page->get_schemas($type) as $node) {
                $missing = array_filter($properties, fn($property) => empty($node[$property]));
                if (!empty($missing)) {
                    return [self::WARNING, 'structureddata_missing', ['type' => $type, 'properties' => implode(', ', $missing)]];
                }
            }
        }
        return [self::GOOD, 'structureddata_ok', implode(', ', $page->schematypes)];
    }
}

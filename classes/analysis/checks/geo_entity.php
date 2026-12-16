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
 * The publisher is a clear entity: structured data of the organisation (or person) with its name and the
 * profiles that prove it (sameAs), so AI engines connect the page to the brand.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geo_entity extends check {
    /** Types of structured data that describe the publisher. */
    public const TYPES = [
        'Organization', 'EducationalOrganization', 'LocalBusiness', 'Corporation', 'NGO', 'CollegeOrUniversity',
        'School', 'OnlineBusiness', 'Person',
    ];

    #[\Override]
    public function get_weight(): int {
        return 5;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $nodes = $page->get_schemas(self::TYPES);
        if (empty($nodes)) {
            return [self::WARNING, 'geo_entity_none'];
        }
        $named = false;
        foreach ($nodes as $node) {
            if (empty($node['name'])) {
                continue;
            }
            $named = true;
            $profiles = $node['sameAs'] ?? [];
            if (!empty($profiles)) {
                return [self::GOOD, 'geo_entity_ok', $node['name']];
            }
        }
        return [self::WARNING, $named ? 'geo_entity_nosameas' : 'geo_entity_noname'];
    }
}

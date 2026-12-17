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
 * The language versions of the page (hreflang) are valid and include the page itself.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hreflang extends check {
    #[\Override]
    public function get_weight(): int {
        return 2;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        if (empty($page->hreflangs)) {
            return [self::INFO, 'hreflang_none'];
        }
        $invalid = array_filter($page->hreflangs,
            fn($code) => !preg_match('/^(x-default|[a-z]{2}(-[a-z]{4})?(-([a-z]{2}|\d{3}))?)$/i', $code));
        if (!empty($invalid)) {
            return [self::PROBLEM, 'hreflang_invalid', implode(', ', $invalid)];
        }
        // Google asks for fully qualified urls in the alternates.
        $relative = array_keys(array_filter($page->hreflanghrefs, fn($href) => !preg_match('#^https?://#i', $href)));
        if (!empty($relative)) {
            return [self::WARNING, 'hreflang_relative', implode(', ', $relative)];
        }
        $own = strtolower(strtok(str_replace('_', '-', $page->lang), '-') ?: '');
        $codes = array_map(fn($code) => strtolower(strtok($code, '-')), $page->hreflangs);
        if ($own !== '' && !\in_array($own, $codes)) {
            return [self::WARNING, 'hreflang_noself', $page->lang];
        }
        return [self::GOOD, 'hreflang_ok', \count($page->hreflangs)];
    }
}

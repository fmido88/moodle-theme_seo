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
 * Search engines can open the page: no error, no login page, no redirect.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class accessible extends check {
    /**
     * Weight of the check.
     * @return int
     */
    public function get_weight(): int {
        return 10;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        if ($page->error !== '' || $page->code === 0) {
            return [self::PROBLEM, 'accessible_failed', $page->error];
        }
        if ($page->code !== 200) {
            return [self::PROBLEM, 'accessible_error', $page->code];
        }
        $loginpath = parse_url(get_login_url(), PHP_URL_PATH);
        if (parse_url($page->finalurl, PHP_URL_PATH) === $loginpath && parse_url($page->url, PHP_URL_PATH) !== $loginpath) {
            return [self::PROBLEM, 'accessible_login'];
        }
        // A login form shown at the address (a custom login url, or a page that does not redirect) is the same.
        // The pages of the login folder (login, sign up, forgotten password) are made to be public.
        $requested = (string)parse_url($page->url, PHP_URL_PATH);
        if (!str_contains($requested, '/login/') && str_contains($page->bodyclass, ' pagelayout-login ')) {
            return [self::PROBLEM, 'accessible_login'];
        }
        // A guest can not enter a course: the enrolment page is shown in place of the course.
        if (str_ends_with((string)parse_url($page->finalurl, PHP_URL_PATH), '/enrol/index.php')
                && !str_contains((string)parse_url($page->url, PHP_URL_PATH), '/enrol/')) {
            return [self::PROBLEM, 'accessible_enrol'];
        }
        if (self::strip($page->finalurl) !== self::strip($page->url)) {
            return [self::WARNING, 'accessible_redirect', $page->finalurl];
        }
        return [self::GOOD, 'accessible_ok'];
    }

    /**
     * A url without its anchor and trailing slash, for comparison.
     * @param string $url
     * @return string
     */
    protected static function strip(string $url): string {
        return rtrim(preg_replace('/#.*$/', '', $url), '/');
    }
}

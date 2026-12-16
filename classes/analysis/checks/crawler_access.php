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
 * How the site treats search engines: as the guest user, or sends them to the login page.
 *
 * The analyzer requests the page the way a crawler does (a MoodleBot user agent and no cookie), so it gets the
 * same page: the guest user when the site is open to web crawlers or logs guests in automatically.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class crawler_access extends check {
    /**
     * Weight of the check, it only informs.
     * @return int
     */
    public function get_weight(): int {
        return 0;
    }

    /**
     * Run the check.
     * @param page $page
     * @return array
     */
    protected function evaluate(page $page): array {
        global $CFG;
        $crawlers = !empty($CFG->opentowebcrawlers);
        $auto = !empty($CFG->autologinguests);
        if (empty($CFG->forcelogin)) {
            return [self::INFO, $auto ? 'crawler_open_auto' : 'crawler_open'];
        }
        if ($crawlers) {
            return [self::INFO, 'crawler_guest'];
        }
        if ($auto) {
            return [self::WARNING, 'crawler_autologin'];
        }
        return [self::PROBLEM, 'crawler_login'];
    }
}

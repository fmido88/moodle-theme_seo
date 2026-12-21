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

namespace theme_seo\admin;

use theme_seo\google\client;

/**
 * The JSON key of a service account of Google: a text area that only takes a valid key.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_serviceaccount extends \admin_setting_configtextarea {
    /**
     * Validate the key.
     *
     * @param string $data
     * @return true|string true, or the error
     */
    public function validate($data) {
        if (trim($data) === '') {
            return true;
        }
        return client::parse_credentials($data) ? true : get_string('googlecredentialsinvalid', 'theme_seo');
    }
}

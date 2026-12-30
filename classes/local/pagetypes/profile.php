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

namespace theme_seo\local\pagetypes;

use stdClass;
use theme_seo\seo;
use theme_seo\utils;

/**
 * Class profile
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profile extends base {

    /**
     * Get the user.
     * @return stdClass|false
     */
    protected function get_user(): stdClass|false {
        global $DB;
        $id = $this->seo->get_context()->instanceid;
        $fields = [
            'id', 'description', 'descriptionformat', 'deleted', 'picture', 'imagealt', 'email',
            ...\core_user\fields::get_name_fields(),
        ];
        return $DB->get_record('user', ['id' => $id], implode(', ', array_unique($fields)));
    }

    /**
     * Whether visitors who are not logged in can see profiles on this site.
     * @return bool
     */
    protected function profiles_are_public(): bool {
        global $CFG;
        return empty($CFG->forceloginforprofiles) && empty($CFG->forcelogin);
    }

    /**
     * Whether the profile page would show the description of the user to this viewer.
     *
     * @param stdClass $user
     * @return bool
     */
    protected function can_view_description(stdClass $user): bool {
        global $CFG, $DB, $USER;
        if ((!isloggedin() || isguestuser()) && !$this->profiles_are_public()) {
            return false;
        }
        $hidden = \in_array('description', explode(',', (string)($CFG->hiddenuserfields ?? '')));
        if ($hidden && !has_capability('moodle/user:viewhiddendetails', \core\context\user::instance($user->id))) {
            return false;
        }
        return empty($CFG->profilesforenrolledusersonly) || $user->id == $USER->id
            || $DB->record_exists('role_assignments', ['userid' => $user->id]);
    }

    #[\Override()]
    protected function og_type(): string {
        return 'profile';
    }

    #[\Override()]
    protected function image(): ?string {
        global $PAGE;
        $user = $this->get_user();
        if (!$user || !empty($user->deleted) || empty($user->picture) || !$this->profiles_are_public()) {
            return null;
        }
        $picture = new \core\output\user_picture($user);
        $picture->size = 1;
        return $picture->get_url($PAGE)->out(false);
    }

    #[\Override()]
    protected function description(): string {
        $user = $this->get_user();
        if (!empty($user->description) && $this->can_view_description($user)) {
            return utils::format_text_for_meta($user->description, 'text', $user->descriptionformat);
        }
        return utils::format_text_for_meta(fullname($user));
    }

    #[\Override()]
    protected function schema_markup(): ?array {
        $user = $this->get_user();
        if (!$user || !empty($user->deleted) || !$this->profiles_are_public()) {
            return null;
        }

        // Only the public name, picture and description: never the email or other private fields.
        $person = [
            '@type' => 'Person',
            'name'  => self::plain(fullname($user)),
        ];
        if ($image = $this->image()) {
            $person['image'] = $image;
        }
        if (!empty($this->description) && $this->description !== utils::format_text_for_meta(fullname($user))) {
            $person['description'] = self::plain($this->description);
        }

        return [
            '@type'      => 'ProfilePage',
            'url'        => $this->seo->get_canonical_url()->out(false),
            'mainEntity' => $person,
        ];
    }
    #[\Override()]
    public static function is_this_type(seo $seo): bool {
        global $CFG;
        $context = $seo->get_context();
        $ismyprofile = ($context->contextlevel == CONTEXT_USER);

        if ($ismyprofile) {
            require_once("{$CFG->dirroot}/user/lib.php");
            $profileuser = \core_user::get_user($context->instanceid);

            // The function was deprecated in Moodle 5.3 for a method of the same arguments.
            $canview = $profileuser && (method_exists(\core\user::class, 'can_view_profile')
                ? \core\user::can_view_profile($profileuser, $seo->page->course ?? null, $context)
                : user_can_view_profile($profileuser, $seo->page->course ?? null, $context));
            if (!$canview) {
                $ismyprofile = false;
            }
        }
        return $ismyprofile;
    }
}

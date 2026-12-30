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

use core_course_list_element;
use theme_seo\seo;
use theme_seo\utils;

/**
 * Class course.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course extends base {
    /**
     * Course object.
     * @var core_course_list_element
     */
    protected core_course_list_element $course;

    /**
     * Get the course from the page context.
     * @return core_course_list_element|null
     */
    protected function get_course(): ?core_course_list_element {
        global $COURSE;

        if (isset($this->course)) {
            return $this->course;
        }

        $page = $this->seo->page;
        $context = $this->seo->get_context();
        // The course of the context: $COURSE and the course of the page may still be the site.
        $courseid = $context->contextlevel == CONTEXT_COURSE ? (int)$context->instanceid : 0;
        if (!$courseid) {
            $course = null;
        } else if (!empty($COURSE->id) && (int)$COURSE->id === $courseid) {
            $course = fullclone($COURSE);
        } else if (!empty($page->course->id) && (int)$page->course->id === $courseid) {
            $course = fullclone($page->course);
        } else {
            $course = get_course($courseid);
        }

        // A hidden course keeps its summary and image to those who may see it.
        if (!$course || ($course->id != SITEID && !\core_course_category::can_view_course_info($course))) {
            return null;
        }

        $this->course = new core_course_list_element($course);

        return $this->course;
    }

    #[\Override()]
    protected function description(): string {
        if (isset($this->description)) {
            return $this->description;
        }

        $course = $this->get_course();

        if (!$course) {
            return '';
        }
        if (!$course->has_summary()) {
            $this->description = '';
            return '';
        }
        // The description is plain text: shortcodes that render forms (filter_registration) would only leave
        // orphan forms behind, and their scripts fail on the page.
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $context = \core\context\course::instance($course->id);
        $summary = utils::strip_form_shortcodes($course->summary);
        $summary = file_rewrite_pluginfile_urls($summary, 'pluginfile.php', $context->id, 'course', 'summary', null);
        $summary = format_text($summary, $course->summaryformat, ['context' => $context]);
        $this->description = utils::format_text_for_meta($summary);

        return $this->description;
    }

    #[\Override()]
    protected function dates(): array {
        $course = $this->get_course();
        if (!$course || $course->id == SITEID) {
            return [0, 0];
        }
        return [(int)$course->timecreated, (int)$course->timemodified];
    }

    #[\Override()]
    protected function image(): ?string {
        $course = $this->get_course();
        if (!$course || $course->id == SITEID) {
            return null;
        }
        foreach ($course->get_course_overviewfiles() as $file) {
            if ($file->is_valid_image()) {
                return \moodle_url::make_pluginfile_url(
                    $file->get_contextid(),
                    $file->get_component(),
                    $file->get_filearea(),
                    null,
                    $file->get_filepath(),
                    $file->get_filename()
                )->out(false);
            }
        }
        return null;
    }

    #[\Override()]
    protected function schema_markup(): ?array {
        global $CFG, $SITE;

        $summary = $this->description;
        $course = $this->get_course();

        if (!$course || $course->id == SITEID) {
            return parent::schema_markup();
        }

        // Course Schema Markup.
        $courseschema = [
            '@context'    => 'https://schema.org',
            '@type'       => 'Course',
            'name'        => utils::format_text_for_meta($course->get_formatted_fullname()),
            'description' => $summary,
            'provider'    => [
                '@type' => 'EducationalOrganization',
                'name'  => utils::format_string($SITE->fullname),
                'url'   => $CFG->wwwroot,
            ],
            'url'              => $this->seo->get_canonical_url()->out(false),
            'courseMode'       => 'online',
            'educationalLevel' => 'Intermediate',
            'inLanguage'       => current_language(),
        ];

        // If the course has a start date.
        if (!empty($course->startdate)) {
            $courseschema['hasCourseInstance'] = [
                '@type'      => 'CourseInstance',
                'startDate'  => date('Y-m-d', $course->startdate),
                'courseMode' => 'online',
                'inLanguage' => current_language(),
            ];
        }

        $this->schema = $courseschema;
        return $this->schema;
    }

    #[\Override()]
    public static function is_this_type(seo $seo): bool {
        $pageurlpath = $seo->get_page_url_path();
        $context = $seo->get_context();

        $iscoursepage = $context->contextlevel == CONTEXT_COURSE;

        $isenrolpage = \in_array($pageurlpath, ['/enrol/index.php', '/enrol', '/enrol/']) && $context->contextlevel == CONTEXT_COURSECAT;
        $iscoursepage = $iscoursepage || $isenrolpage;

        if ($iscoursepage && $context->contextlevel != CONTEXT_COURSE) {
            $id = $seo->get_url_params()['id'] ?? 0;
            if ($id) {
                $seo->set_context(\context_course::instance($id));
            }
        }

        return $iscoursepage;
    }
}

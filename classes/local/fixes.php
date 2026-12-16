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

use context;
use context_system;
use moodle_url;
use theme_seo\analysis\analyzer;

/**
 * The "Fix" buttons of the analyzer results: where a problem of a page can be fixed, for the users who may open it.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fixes {
    /** The button that opens the SEO settings of the page. */
    public const MANAGER = 'manager';

    /** The button that opens the edit page of the content. */
    public const CONTENT = 'content';

    /** The button that opens the settings page of the theme. */
    public const SETTINGS = 'settings';

    /**
     * The places where the analysed page can be fixed by the current user.
     *
     * @param string $url address of the analysed page
     * @param ?int $contextid context of the page, derived from the address when not given
     * @return array{manager: ?array, content: array<string, string>, settings: ?string}
     *         manager: pageurl and contextid of the SEO manager, content: edit page of each content field key
     *         (title, summary and content), settings: address of the theme settings
     */
    public static function for_url(string $url, ?int $contextid = null): array {
        $targets = ['manager' => null, 'content' => [], 'settings' => null];

        $systemcontext = context_system::instance();
        if (has_capability('moodle/site:config', $systemcontext)) {
            $targets['settings'] = (new moodle_url('/admin/settings.php', ['section' => 'themesettingseo']))->out(false);
        }

        $path = '';
        $query = [];
        $local = '';
        try {
            $local = (new moodle_url($url))->out_as_local_url(false);
            $path = (string)parse_url($local, PHP_URL_PATH);
            parse_str((string)parse_url($local, PHP_URL_QUERY), $query);
        } catch (\Throwable $e) {
            return $targets;
        }

        $context = null;
        if ($contextid) {
            $context = context::instance_by_id($contextid, IGNORE_MISSING) ?: null;
        }
        [$kind, $instanceid, $found] = self::identify($path, $query, $context);
        $context = $context ?? $found;
        if (!$context) {
            return $targets;
        }

        if (is_siteadmin()) {
            $targets['manager'] = ['pageurl' => $local, 'contextid' => (int)$context->id];
        }
        $targets['content'] = self::content_urls($kind, $instanceid, $context);
        return $targets;
    }

    /**
     * The kind of the page, its instance and its context.
     *
     * @param string $path local path of the page
     * @param array $query parameters of the address
     * @param ?context $context the known context, if any
     * @return array{0: string, 1: int, 2: ?context} kind (course, category, module, user, page, blog, home or ''),
     *         id of the instance and the context found from the address
     */
    protected static function identify(string $path, array $query, ?context $context): array {
        global $DB;

        $pagelevel = class_exists('\local_pg\context\page') ? \local_pg\context\page::LEVEL : null;
        if ($context) {
            $level = $context->contextlevel;
            if ($level == CONTEXT_COURSE) {
                return $context->instanceid == SITEID ? ['home', 0, $context] : ['course', (int)$context->instanceid, $context];
            } else if ($level == CONTEXT_COURSECAT) {
                return ['category', (int)$context->instanceid, $context];
            } else if ($level == CONTEXT_MODULE) {
                return ['module', (int)$context->instanceid, $context];
            } else if ($level == CONTEXT_USER) {
                return ['user', (int)$context->instanceid, $context];
            } else if ($pagelevel !== null && $level == $pagelevel) {
                return ['page', (int)$context->instanceid, $context];
            }
            // The system context: the address tells which page it is.
        }

        $trimmed = trim($path, '/');
        if ($trimmed === '' || $trimmed === 'index.php') {
            return ['home', 0, context_system::instance()];
        }

        if ($path === '/course/view.php' && !empty($query['id']) && (int)$query['id'] != SITEID) {
            return ['course', (int)$query['id'], \context_course::instance((int)$query['id'], IGNORE_MISSING) ?: null];
        }
        if ($path === '/course/index.php' && !empty($query['categoryid'])) {
            return ['category', (int)$query['categoryid'],
                \context_coursecat::instance((int)$query['categoryid'], IGNORE_MISSING) ?: null];
        }
        if (preg_match('~^/mod/[a-z0-9_]+/view\.php$~', $path) && !empty($query['id'])) {
            return ['module', (int)$query['id'], \context_module::instance((int)$query['id'], IGNORE_MISSING) ?: null];
        }
        if ($path === '/user/profile.php' && !empty($query['id'])) {
            return ['user', (int)$query['id'], \context_user::instance((int)$query['id'], IGNORE_MISSING) ?: null];
        }
        if (str_starts_with($path, '/blog/')) {
            $entryid = (int)($query['entryid'] ?? 0);
            return ['blog', $entryid, context_system::instance()];
        }
        if ($pagelevel !== null) {
            $id = 0;
            if (preg_match('~^/(?:local/pg/(?:index|p)\.php/|local_pg/|r\.php/local_pg/)(?:.*/)?([^/]+)$~', $path, $matches)) {
                $id = (int)$DB->get_field('local_pg_pages', 'id', ['shortname' => $matches[1]]);
            } else if ($path === '/local/pg/index.php' || $path === '/local/pg/p.php') {
                if (!empty($query['shortname'])) {
                    $id = (int)$DB->get_field('local_pg_pages', 'id', ['shortname' => (string)$query['shortname']]);
                } else {
                    $id = (int)($query['page'] ?? $query['id'] ?? 0);
                }
            }
            if ($id) {
                $pagecontext = \local_pg\context\page::instance($id, IGNORE_MISSING) ?: null;
                return ['page', $id, $pagecontext];
            }
        }
        return ['', 0, null];
    }

    /**
     * The edit pages of the content of a page the current user may open, by content field key.
     *
     * @param string $kind
     * @param int $instanceid
     * @param context $context
     * @return array<string, string>
     */
    protected static function content_urls(string $kind, int $instanceid, context $context): array {
        global $DB, $USER;

        $systemcontext = context_system::instance();
        $urls = [];
        // The fragment of each field in the edit form, an empty one when it is not known.
        $fields = ['title' => '', 'summary' => '', 'content' => ''];
        $base = null;
        $contentbase = null;

        switch ($kind) {
            case 'course':
                if (has_capability('moodle/course:update', $context)) {
                    $base = new moodle_url('/course/edit.php', ['id' => $instanceid]);
                    $fields = ['title' => 'id_fullname', 'summary' => 'id_summary_editor', 'content' => 'id_summary_editor'];
                }
                break;
            case 'category':
                if (has_capability('moodle/category:manage', $context)) {
                    $base = new moodle_url('/course/editcategory.php', ['id' => $instanceid]);
                    $fields = ['title' => 'id_name', 'summary' => 'id_description_editor', 'content' => 'id_description_editor'];
                }
                break;
            case 'module':
                if (has_capability('moodle/course:manageactivities', $context)) {
                    $base = new moodle_url('/course/modedit.php', ['update' => $instanceid]);
                    $fields = ['title' => 'id_name', 'summary' => 'id_introeditor', 'content' => 'id_introeditor'];
                }
                break;
            case 'user':
                $canedit = has_capability('moodle/user:update', $context)
                    || ((int)$USER->id === $instanceid && has_capability('moodle/user:editownprofile', $systemcontext));
                if ($canedit) {
                    $base = new moodle_url('/user/edit.php', ['id' => $instanceid]);
                    $fields = ['title' => '', 'summary' => 'id_description_editor', 'content' => 'id_description_editor'];
                }
                break;
            case 'page':
                if (has_capability('local/pg:edit', $context)) {
                    $base = new moodle_url('/local/pg/edit.php', ['id' => $instanceid]);
                    $contentbase = new moodle_url('/local/pg/design.php', ['id' => $instanceid]);
                }
                break;
            case 'home':
                if (has_capability('moodle/site:config', $systemcontext)) {
                    $base = new moodle_url('/admin/settings.php', ['section' => 'frontpagesettings']);
                }
                break;
            case 'blog':
                if ($instanceid) {
                    $entry = $DB->get_record('post', ['id' => $instanceid, 'module' => 'blog'], 'id, userid');
                    $canedit = $entry && (has_capability('moodle/blog:manageentries', $systemcontext)
                        || ((int)$entry->userid === (int)$USER->id && has_capability('moodle/blog:create', $systemcontext)));
                    if ($canedit) {
                        $base = new moodle_url('/blog/edit.php', ['action' => 'edit', 'entryid' => $instanceid]);
                    }
                }
                break;
        }

        if (!$base) {
            return $urls;
        }
        foreach ($fields as $key => $fragment) {
            $url = ($key === 'content' && $contentbase) ? clone $contentbase : clone $base;
            if ($fragment !== '') {
                $url->set_anchor($fragment);
            }
            $urls[$key] = $url->out(false);
        }
        return $urls;
    }

    /**
     * The buttons that fix a check.
     *
     * @param string $check name of the check
     * @param array $targets see for_url()
     * @return array[] list of label, url and type (manager, content or settings)
     */
    public static function links(string $check, array $targets): array {
        $fix = analyzer::FIXES[$check] ?? null;
        if (!$fix) {
            return [];
        }
        $links = [];
        if (!empty($fix['manager']) && !empty($targets['manager'])) {
            $params = $targets['manager'] + ['focus' => $fix['manager']];
            $links[] = [
                'label' => get_string('fixmanager', 'theme_seo'),
                'url'   => (new moodle_url('/theme/seo/manage.php', $params))->out(false),
                'type'  => self::MANAGER,
            ];
        }
        if (!empty($fix['content']) && !empty($targets['content'][$fix['content']])) {
            $links[] = [
                'label' => get_string('fixcontent', 'theme_seo'),
                'url'   => $targets['content'][$fix['content']],
                'type'  => self::CONTENT,
            ];
        }
        if (!empty($fix['settings']) && !empty($targets['settings'])) {
            $links[] = [
                'label' => get_string('fixsettings', 'theme_seo'),
                'url'   => $targets['settings'],
                'type'  => self::SETTINGS,
            ];
        }
        return $links;
    }
}

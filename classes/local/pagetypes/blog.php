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

use blog_entry;
use theme_seo\seo;
use theme_seo\utils;

/**
 * Class blog
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class blog extends base {
    /**
     * The blog entry shown on the page.
     * @var blog_entry|null
     */
    protected ?blog_entry $entry;
    /**
     * Get post entry.
     * @return blog_entry|null
     */
    protected function get_entry(): ?blog_entry {
        global $DB, $CFG;
        if (isset($this->entry)) {
            return $this->entry;
        }

        // A single blog entry is shown by /blog/index.php?entryid=X.
        $id = (int)($this->seo->get_url_params()['entryid'] ?? 0);
        if (!$id) {
            return null;
        }

        // Only a public blog entry may be read into the meta data.
        $record = $DB->get_record('post', ['id' => $id], 'id, module, publishstate');
        if (!$record || !\in_array($record->module, ['blog', 'blog_external']) || $record->publishstate !== 'public') {
            return null;
        }

        require_once("{$CFG->dirroot}/blog/locallib.php");
        $entry = new blog_entry($id);
        // Blogs can be off or closed to this viewer: the error page has a head too.
        if (!$entry->can_user_view($entry->userid)) {
            return null;
        }
        $this->entry = $entry;
        return $this->entry;
    }

    #[\Override()]
    protected function description(): string {
        if (!$entry = $this->get_entry()) {
            return '';
        }
        if ($entry->publishstate != 'public') {
            return '';
        }

        $description = $entry->summary ?: $entry->content;
        $format = !empty($entry->summary) ? $entry->summaryformat : $entry->format;

        return utils::format_text_for_meta($description, 'text', $format);
    }

    /**
     * The entry when it is a public single entry page, null otherwise.
     * @return blog_entry|null
     */
    protected function get_public_entry(): ?blog_entry {
        $entry = $this->get_entry();
        return ($entry && $entry->publishstate == 'public') ? $entry : null;
    }

    #[\Override()]
    protected function dates(): array {
        $entry = $this->get_public_entry();
        if (!$entry) {
            return [0, 0];
        }
        return [(int)$entry->created, (int)($entry->lastmodified ?: $entry->created)];
    }

    #[\Override()]
    protected function default_author(): string {
        global $DB;
        $entry = $this->get_public_entry();
        if (!$entry) {
            return '';
        }
        $fields = implode(', ', ['id', ...\core_user\fields::get_name_fields()]);
        $author = $DB->get_record('user', ['id' => $entry->userid, 'deleted' => 0], $fields);
        return $author ? self::plain(fullname($author)) : '';
    }

    #[\Override()]
    protected function og_type(): string {
        return $this->get_public_entry() ? 'article' : 'website';
    }

    #[\Override()]
    protected function image(): ?string {
        global $CFG;
        $entry = $this->get_public_entry();
        if (!$entry) {
            return null;
        }
        require_once($CFG->libdir . '/filelib.php');
        $context = \context_system::instance();
        $files = get_file_storage()->get_area_files($context->id, 'blog', 'attachment', $entry->id, 'filename', false);
        foreach ($files as $file) {
            if ($file->is_valid_image()) {
                return \moodle_url::make_pluginfile_url(
                    $context->id,
                    'blog',
                    'attachment',
                    $entry->id,
                    $file->get_filepath(),
                    $file->get_filename()
                )->out(false);
            }
        }
        return null;
    }

    #[\Override()]
    protected function schema_markup(): ?array {
        global $DB;

        $entry = $this->get_public_entry();
        if (!$entry) {
            return null;
        }

        $node = [
            '@type'         => 'BlogPosting',
            'headline'      => self::plain(utils::shorten_text(utils::format_string($entry->subject), 110)),
            'url'           => $this->seo->get_canonical_url()->out(false),
            'datePublished' => date('c', (int)$entry->created),
            'dateModified'  => date('c', (int)($entry->lastmodified ?: $entry->created)),
        ];

        $fields = implode(', ', ['id', ...\core_user\fields::get_name_fields()]);
        $author = $DB->get_record('user', ['id' => $entry->userid, 'deleted' => 0], $fields);
        if ($author) {
            $node['author'] = ['@type' => 'Person', 'name' => self::plain(fullname($author))];
        }
        if (!empty($this->description)) {
            $node['description'] = self::plain($this->description);
        }
        if ($image = $this->image()) {
            $node['image'] = $image;
        }

        return $node;
    }
    #[\Override()]
    public static function is_this_type(seo $seo): bool {
        $pageurlpath = $seo->get_page_url_path();
        return strpos($pageurlpath, '/blog') === 0;
    }
}

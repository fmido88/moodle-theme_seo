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

use local_pg\serve;
use theme_seo\seo;
use theme_seo\utils;

/**
 * Class page
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page extends base {
    /**
     * Get server class for page.
     * @return serve
     */
    protected function get_page(): serve {
        global $DB;
        $params = $this->seo->get_url_params();
        $id = $params['id'] ?? $params['page'] ?? null;
        $shortname = $params['shortname'] ?? null;

        if (!$id && $shortname) {
            $id = $DB->get_field('local_pg_pages', 'id', ['shortname' => $shortname]);
        }

        return serve::make($id, true, $shortname);
    }
    #[\Override()]
    protected function description(): string {
        $serve = $this->get_page();
        if (!$serve->page_exists() || !$serve->is_visible()) {
            return '';
        }
        $meta = $this->get_meta($serve);
        if ($meta['description'] !== '') {
            // Set by the author, no need to render the whole content.
            return $meta['description'];
        }
        $content = $serve->get_formatted_content();
        $this->content = $content;
        return utils::format_text_for_meta($content);
    }

    /**
     * The meta data the author set for the page (local_pg 1.5 and later).
     * @param serve $serve
     * @return array{description: string, keywords: string[], image: ?string}
     */
    protected function get_meta(serve $serve): array {
        if (!method_exists($serve, 'get_meta') || !$serve->page_exists()) {
            return ['description' => '', 'keywords' => [], 'image' => null];
        }
        return $serve->get_meta();
    }

    #[\Override()]
    protected function dates(): array {
        global $DB;
        $serve = $this->get_page();
        if (!$serve->page_exists() || !$serve->is_visible()) {
            return [0, 0];
        }
        $record = $DB->get_record('local_pg_pages', ['shortname' => $serve->get_page_shortname()], 'id, timecreated, timemodified');
        return $record ? [(int)$record->timecreated, (int)$record->timemodified] : [0, 0];
    }

    #[\Override()]
    protected function keywords(): array {
        $serve = $this->get_page();
        if (!$serve->page_exists() || !$serve->is_visible()) {
            return [];
        }
        return $this->get_meta($serve)['keywords'];
    }

    /**
     * The formatted content of the page, set when the description is generated.
     * @var string
     */
    protected string $content = '';

    #[\Override()]
    protected function image(): ?string {
        $serve = $this->get_page();
        if ($serve->page_exists() && $serve->is_visible() && ($image = $this->get_meta($serve)['image'])) {
            return $image;
        }
        if ($this->content === '' && $serve->page_exists() && $serve->is_visible()) {
            // The description was written by the author, the content was not loaded for it.
            $this->content = $serve->get_formatted_content();
        }
        if ($this->content === '') {
            return null;
        }
        // The first real image: generated placeholders (course cards without an image) are data urls.
        preg_match_all('/<img\b[^>]*?\bsrc\s*=\s*(["\'])(.*?)\1/is', $this->content, $matches);
        foreach ($matches[2] as $src) {
            $src = trim(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($src !== '' && !str_starts_with($src, 'data:')) {
                return (new \moodle_url($src))->out(false);
            }
        }
        return null;
    }

    #[\Override()]
    protected function schema_markup(): ?array {
        global $DB;

        $serve = $this->get_page();
        if (!$serve->page_exists() || !$serve->is_visible()) {
            return null;
        }
        $record = $DB->get_record('local_pg_pages', ['shortname' => $serve->get_page_shortname()], 'id, timemodified');

        $node = [
            '@type' => 'WebPage',
            'name'  => self::plain($serve->get_title()),
            'url'   => $this->seo->get_canonical_url()->out(false),
        ];
        if (!empty($this->description)) {
            $node['description'] = self::plain($this->description);
        }
        if ($record && $record->timemodified) {
            $node['dateModified'] = date('c', (int)$record->timemodified);
        }
        if ($image = $this->image()) {
            $node['image'] = $image;
        }

        return $node;
    }
    #[\Override()]
    public static function is_this_type(seo $seo): bool {
        return (class_exists('\local_pg\context\page')
                        && $seo->get_context()->contextlevel == \local_pg\context\page::LEVEL);
    }
}

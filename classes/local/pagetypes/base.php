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

use core\exception\coding_exception;
use theme_seo\local\schema_entries;
use theme_seo\seo;
use theme_seo\utils;

/**
 * Class base.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base {
    /**
     * The loaded description for this page type.
     * @var string
     */
    protected string $description;

    /**
     * Schema markup for this page type.
     * @var array
     */
    protected array $schema;

    /**
     * Prepare the meta tags according to the type
     * of the page.
     * @param seo $seo
     */
    final public function __construct(
        /** @var seo */
        protected seo $seo,
    ) {
    }

    /**
     * Generate and return description.
     * @return string
     */
    abstract protected function description(): string;

    /**
     * Generate and return the schema markup.
     * @return ?array
     */
    protected function schema_markup(): ?array {
        return null;
    }

    /**
     * Load description and markup schema to the seo object.
     * @param  string $originaldesc
     * @return void
     */
    final public function load(string $originaldesc = ''): void {
        $description = $this->description();
        $this->description = $description;
        $this->seo->set_description($description, $originaldesc);
        $this->seo->set_og_type($this->og_type());
        if ($image = $this->image()) {
            $this->seo->set_image($image);
        }
        if ($keywords = $this->keywords()) {
            $this->seo->add_page_keywords($keywords);
        }

        // Who wrote the page and when: search engines and AI assistants look for both.
        [$published, $modified] = $this->dates();
        $this->seo->set_article_meta($this->resolve_author(), $published, $modified);

        // A schema markup saved by the admin for this page replaces the generated one.
        $record = $this->seo->get_record();
        $stored = !empty($record->schema_markup) ? json_decode($record->schema_markup, true) : null;

        if (\is_array($stored) && !empty($stored)) {
            $this->seo->set_schema_markup($stored);
            return;
        }

        $nodes = [];
        if ($schema = $this->schema_markup()) {
            $nodes[] = $this->enrich_main_node($schema, $published, $modified);
        }
        foreach ($this->extra_schema_nodes() as $node) {
            $nodes[] = $node;
        }
        foreach ($this->entry_nodes() as $node) {
            $nodes[] = $node;
        }

        if (empty($nodes)) {
            return;
        }

        if (\count($nodes) === 1) {
            $this->seo->set_schema_markup(['@context' => 'https://schema.org'] + $nodes[0]);
            return;
        }

        foreach ($nodes as &$node) {
            unset($node['@context']);
        }
        unset($node);
        $this->seo->set_schema_markup(['@context' => 'https://schema.org', '@graph' => $nodes]);
    }

    /**
     * The Open Graph type of the page.
     * @return string
     */
    protected function og_type(): string {
        return 'website';
    }

    /**
     * The image of the page, if it has a natural one.
     * @return ?string absolute url
     */
    protected function image(): ?string {
        return null;
    }

    /**
     * Keywords chosen for the page by its author, the first one is the focus keyword.
     * @return string[]
     */
    protected function keywords(): array {
        return [];
    }

    /**
     * Schema nodes that every page type gets: the breadcrumb and the organisation that publishes the site.
     * @return array[]
     */
    protected function extra_schema_nodes(): array {
        $nodes = [];
        if ($breadcrumb = $this->breadcrumb_schema()) {
            $nodes[] = $breadcrumb;
        }
        $nodes[] = $this->organization_node();
        return $nodes;
    }

    /**
     * When the page was published and last modified, null when unknown.
     * @return array{0: int, 1: int} times, 0 when unknown
     */
    protected function dates(): array {
        return [0, 0];
    }

    /**
     * The author the page type knows (the writer of a blog entry...), empty when it knows none.
     * @return string
     */
    protected function default_author(): string {
        return '';
    }

    /**
     * Who wrote the page: the author set for the page, the one of the page type, the default author of the site
     * (settings), then the site itself.
     * @return string
     */
    protected function resolve_author(): string {
        global $SITE;
        $record = $this->seo->get_record();
        $candidates = [
            (string)($record->author ?? ''),
            $this->default_author(),
            (string)get_config('theme_seo', 'defaultauthor'),
        ];
        foreach ($candidates as $name) {
            $name = trim($name);
            if ($name !== '') {
                return $name;
            }
        }
        return self::plain(utils::format_string($SITE->fullname));
    }

    /**
     * The entries of the structured data form of the page (questions, steps, events, sources), cleaned.
     * @return array{nodes?: array[], sources?: array[]}
     */
    protected function get_entries(): array {
        $record = $this->seo->get_record();
        return schema_entries::clean($record->schema_data ?? null);
    }

    /**
     * Add the author, the dates and the sources of the page to its main schema node.
     *
     * @param array $node
     * @param int $published
     * @param int $modified
     * @return array
     */
    protected function enrich_main_node(array $node, int $published, int $modified): array {
        global $SITE;
        if (!isset($node['author'])) {
            $author = $this->resolve_author();
            $isorg = $author === self::plain(utils::format_string($SITE->fullname));
            $node['author'] = ['@type' => $isorg ? 'Organization' : 'Person', 'name' => $author];
        }
        if ($published > 0 && !isset($node['datePublished'])) {
            $node['datePublished'] = date('c', $published);
        }
        if ($modified > 0 && !isset($node['dateModified'])) {
            $node['dateModified'] = date('c', $modified);
        }
        $citations = schema_entries::citations($this->get_entries());
        if ($citations && !isset($node['citation'])) {
            $node['citation'] = $citations;
        }
        // The properties the form replaces in the generated node.
        foreach (schema_entries::overrides($this->get_entries()) as $property => $value) {
            if ($value === null) {
                unset($node[$property]);
            } else {
                $node[$property] = $value;
            }
        }
        return $node;
    }

    /**
     * The nodes the editor of the page added with the form (FAQ, how-to, event...).
     * @return array[]
     */
    protected function entry_nodes(): array {
        return schema_entries::nodes($this->get_entries());
    }

    /**
     * The social profile urls of the site, one per line in the settings.
     * @return string[]
     */
    protected function get_social_profiles(): array {
        $lines = preg_split('/\R/', (string)get_config('theme_seo', 'socialprofiles'));
        $urls = [];
        foreach ($lines as $line) {
            $url = clean_param(trim($line), PARAM_URL);
            if ($url !== '') {
                $urls[] = $url;
            }
        }
        return array_values(array_unique($urls));
    }

    /**
     * The organisation that publishes the site, with its logo and its official profiles (sameAs).
     * @return array
     */
    protected function organization_node(): array {
        global $SITE;

        $home = (new \moodle_url('/'))->out(false);
        $organization = [
            '@type' => 'Organization',
            '@id'   => $home . '#organization',
            'name'  => self::plain(utils::format_string($SITE->fullname)),
            'url'   => $home,
        ];
        $renderer = $this->seo->page->get_renderer('core');
        $logo = method_exists($renderer, 'get_logo_url') ? $renderer->get_logo_url() : false;
        if ($logo) {
            $organization['logo'] = $logo->out(false);
        }
        if ($profiles = $this->get_social_profiles()) {
            $organization['sameAs'] = $profiles;
        }
        return $organization;
    }

    /**
     * Plain text version of a description or name for the structured data.
     * @param  ?string $text
     * @return string
     */
    protected static function plain(?string $text): string {
        return trim(html_entity_decode(strip_tags((string)$text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Build a BreadcrumbList from the navbar items that have a url.
     * @return ?array null when there are fewer than two such items
     */
    protected function breadcrumb_schema(): ?array {
        try {
            $items = $this->seo->page->navbar->get_items();
        } catch (\Throwable $e) {
            return null;
        }

        $elements = [];
        $seen = [];
        foreach ($items as $item) {
            $action = $item->action ?? null;
            $text = self::plain(is_string($item->text ?? null) ? $item->text : '');
            if ($action === null || $action === false || $text === '') {
                continue;
            }
            $url = ($action instanceof \action_link) ? $action->url : $action;
            if (!($url instanceof \moodle_url)) {
                continue;
            }
            $href = (new \moodle_url($url))->out(false);
            if (isset($seen[$href])) {
                continue;
            }
            $seen[$href] = true;
            $elements[] = [
                '@type'    => 'ListItem',
                'position' => \count($elements) + 1,
                'name'     => $text,
                'item'     => $href,
            ];
        }

        if (\count($elements) < 2) {
            return null;
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $elements];
    }

    /**
     * Lazy way to load.
     * @param  seo    $seo
     * @param  string $originaldesc
     * @return void
     */
    final public static function load_all(seo $seo, string $originaldesc = ''): void {
        $type = new static($seo);
        $type->load($originaldesc);
    }

    /**
     * Return class names of page types classes.
     * @return base[]|string[]
     */
    final public static function get_type_classes(): array {
        $types = [
            'home',
            'course',
            'coursecat',
            'module',
            'page',
            // Blog pages use the context of the author: ask for them before the profile.
            'blog',
            'profile',
            'null_type',
        ];
        $classes = array_map(fn ($type) => __NAMESPACE__ . "\\$type", $types);

        // Todo: add a hook to get page type classes from other plugins with ordering options.
        return array_filter($classes, fn ($class) => class_exists($class) && is_subclass_of($class, self::class));
    }

    /**
     * Get instance of the page type class for the current page.
     * @param  seo              $seo
     * @throws coding_exception
     * @return base
     */
    final public static function get_page_type_class(seo $seo): self {
        $classnames = self::get_type_classes();

        foreach ($classnames as $class) {
            if ($class::is_this_type($seo)) {
                return new $class($seo);
            }
        }

        // Should never reached as null_type always there and always return true.
        throw new coding_exception('Cannot specify the page type for the current page.');
    }

    /**
     * Check if the current page is belong to this type.
     * @param  seo  $seo
     * @return void
     */
    abstract public static function is_this_type(seo $seo): bool;
}

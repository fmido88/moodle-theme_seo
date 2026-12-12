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
use theme_seo\seo;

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

        // A schema markup saved by the admin for this page replaces the generated one.
        $record = $this->seo->get_record();
        $stored = !empty($record->schema_markup) ? json_decode($record->schema_markup, true) : null;

        if (\is_array($stored) && !empty($stored)) {
            $this->seo->set_schema_markup($stored);
            return;
        }

        $nodes = [];
        if ($schema = $this->schema_markup()) {
            $nodes[] = $schema;
        }
        foreach ($this->extra_schema_nodes() as $node) {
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
     * Schema nodes that every page type gets: the breadcrumb.
     * @return array[]
     */
    protected function extra_schema_nodes(): array {
        $breadcrumb = $this->breadcrumb_schema();
        return $breadcrumb ? [$breadcrumb] : [];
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
            'profile',
            'blog',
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

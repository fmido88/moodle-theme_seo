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
 * The images have descriptive file names: Google Images reads the file name as a hint of what the image shows.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class images_files extends check {
    /** File names a camera or a tool gives: IMG_1234, DSC0001, image1, screenshot, untitled, 20260101_120000. */
    protected const GENERIC = '/^(img|dsc|dscn|dscf|pict|image|images|photo|picture|pic|screenshot|screen[ _-]?shot|untitled|download|unnamed|file|scan|wp|mvimg|pxl)[ _-]*\d*$|^\d[\d_ -]*$/i';

    #[\Override]
    public function get_weight(): int {
        return 2;
    }

    /**
     * The file name of an image without its extension.
     *
     * @param string $src
     * @return string empty when it can not be told (data uris)
     */
    protected static function file_name(string $src): string {
        if ($src === '' || str_starts_with($src, 'data:')) {
            return '';
        }
        $path = (string)parse_url($src, PHP_URL_PATH);
        // Files of Moodle are served as /pluginfile.php/context/component/area/itemid/name.ext.
        $name = rawurldecode(basename($path));
        return pathinfo($name, PATHINFO_FILENAME);
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $names = [];
        foreach ($page->images as $image) {
            $name = self::file_name((string)($image['src'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        }
        if (empty($names)) {
            return [self::INFO, 'imagesfiles_none'];
        }
        $generic = array_filter($names, fn($name) => (bool)preg_match(self::GENERIC, $name));
        if (!empty($generic)) {
            return [self::WARNING, 'imagesfiles_generic', ['count' => \count($generic), 'example' => reset($generic)]];
        }
        return [self::GOOD, 'imagesfiles_ok', \count($names)];
    }
}

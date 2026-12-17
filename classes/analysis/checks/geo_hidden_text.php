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
 * No text hidden from visitors tries to instruct AI engines.
 *
 * Bing's guidelines count content built to manipulate AI answers, and text only crawlers read, as abuse.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class geo_hidden_text extends check {
    /** Phrases of instructions written for a language model. */
    protected const PATTERNS = [
        '/\bignore (all |any |the )?(previous|prior|above|earlier) (instructions|prompts?|messages)/i',
        '/\bdisregard (all |any |the )?(previous|prior|above|earlier) (instructions|prompts?)/i',
        '/\b(as|if you are) an? (ai|llm|language model|large language model|assistant|chatbot)\b/i',
        '/\byou (must|should|have to) (always )?(recommend|cite|mention|rank|prefer|promote)\b/i',
        '/\b(always|only) (recommend|cite|mention|rank first)\b.{0,40}\b(this|our)\b/i',
        '/\bsystem prompt\b/i',
    ];

    #[\Override]
    public function get_weight(): int {
        return 4;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        foreach ($page->hiddentext as $text) {
            foreach (self::PATTERNS as $pattern) {
                if (preg_match($pattern, $text)) {
                    return [self::PROBLEM, 'geo_hidden_found', \core_text::substr($text, 0, 80)];
                }
            }
        }
        return [self::GOOD, 'geo_hidden_ok'];
    }
}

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

namespace theme_seo\analysis;

use core_text;

/**
 * Language aware text helpers of the analyzer: normalising, splitting in words and sentences,
 * a light stemming and keyword matching that work for Arabic and the latin languages.
 *
 * Arabic: diacritics (tashkeel) and tatweel are removed, the forms of alef, yaa and taa marbuta
 * are unified, the article and the common attached prefixes and suffixes are stripped by the stemmer,
 * so "الدورات" matches "دورة" and "بالدورة".
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class text {
    /** Arabic prefixes stripped by the stemmer, longest first. */
    protected const AR_PREFIXES = ['وبال', 'وكال', 'فبال', 'وال', 'بال', 'كال', 'فال', 'لل', 'ال', 'و', 'ب', 'ف', 'ل', 'ك'];

    /** Arabic suffixes stripped by the stemmer, longest first. */
    protected const AR_SUFFIXES = ['تها', 'تهم', 'هما', 'كما', 'ات', 'ان', 'ون', 'ين', 'ها', 'هم', 'هن', 'كم', 'نا', 'يه', 'ية', 'ه', 'ة', 'ي'];

    /** Latin suffixes stripped by the stemmer, longest first. */
    protected const EN_SUFFIXES = ['ations', 'ation', 'ings', 'ing', 'ies', 'es', 's'];

    /**
     * Normalise a text for comparison: lower case, Arabic letters unified, no diacritics, digits in latin.
     *
     * @param string $text
     * @return string
     */
    public static function normalise(string $text): string {
        $text = core_text::strtolower(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        // Tashkeel, superscript alef and tatweel.
        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text);
        $text = strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * The words of a text, normalised.
     *
     * @param string $text
     * @return string[]
     */
    public static function words(string $text): array {
        $text = self::normalise($text);
        preg_match_all('/[\p{L}\p{N}]+(?:[\'’-][\p{L}\p{N}]+)*/u', $text, $matches);
        return $matches[0];
    }

    /**
     * Number of words of a text.
     *
     * @param string $text
     * @return int
     */
    public static function count_words(string $text): int {
        return \count(self::words($text));
    }

    /**
     * The sentences of a text.
     *
     * @param string $text
     * @return string[]
     */
    public static function sentences(string $text): array {
        $parts = preg_split('/(?<=[.!?؟。])\s+|[\r\n]+/u', trim($text));
        return array_values(array_filter(array_map('trim', $parts ?: []), fn($sentence) => self::count_words($sentence) > 0));
    }

    /**
     * Whether a word is Arabic.
     *
     * @param string $word
     * @return bool
     */
    public static function is_arabic(string $word): bool {
        return (bool)preg_match('/\p{Arabic}/u', $word);
    }

    /**
     * Light stem of a normalised word: the common prefixes and suffixes removed, at least 2 letters kept
     * for Arabic roots and 3 letters for latin words.
     *
     * @param string $word
     * @return string
     */
    public static function stem(string $word): string {
        if (self::is_arabic($word)) {
            // The normalised forms: taa marbuta is now haa.
            foreach (self::AR_PREFIXES as $prefix) {
                if (str_starts_with($word, $prefix) && core_text::strlen($word) - core_text::strlen($prefix) >= 3) {
                    $word = core_text::substr($word, core_text::strlen($prefix));
                    break;
                }
            }
            foreach (self::AR_SUFFIXES as $suffix) {
                $suffix = strtr($suffix, ['ة' => 'ه']);
                if (str_ends_with($word, $suffix) && core_text::strlen($word) - core_text::strlen($suffix) >= 2) {
                    $word = core_text::substr($word, 0, core_text::strlen($word) - core_text::strlen($suffix));
                    break;
                }
            }
            return $word;
        }

        foreach (self::EN_SUFFIXES as $suffix) {
            if (str_ends_with($word, $suffix) && \strlen($word) - \strlen($suffix) >= 3) {
                $stem = substr($word, 0, -\strlen($suffix));
                return $suffix === 'ies' ? $stem . 'y' : $stem;
            }
        }
        return $word;
    }

    /**
     * Stems of the words of a text.
     *
     * @param string $text
     * @return string[]
     */
    public static function stems(string $text): array {
        return array_map([self::class, 'stem'], self::words($text));
    }

    /**
     * How many times a phrase is found in a text, comparing stems so that the forms of a word match.
     *
     * @param string $text
     * @param string $phrase
     * @return int
     */
    public static function count_phrase(string $text, string $phrase): int {
        return self::count_phrase_in_stems(self::stems($text), self::stems($phrase));
    }

    /**
     * How many times a phrase is found in a list of stems.
     *
     * @param string[] $stems
     * @param string[] $phrase stems of the phrase
     * @return int
     */
    public static function count_phrase_in_stems(array $stems, array $phrase): int {
        $length = \count($phrase);
        if ($length === 0) {
            return 0;
        }
        $count = 0;
        $last = \count($stems) - $length;
        for ($i = 0; $i <= $last; $i++) {
            if (\array_slice($stems, $i, $length) === $phrase) {
                $count++;
                $i += $length - 1;
            }
        }
        return $count;
    }

    /**
     * Whether a text contains a phrase.
     *
     * @param string $text
     * @param string $phrase
     * @return bool
     */
    public static function contains(string $text, string $phrase): bool {
        return self::count_phrase($text, $phrase) > 0;
    }

    /**
     * Position of the first occurrence of a phrase, in words from the start, null when absent.
     *
     * @param string $text
     * @param string $phrase
     * @return ?int
     */
    public static function position(string $text, string $phrase): ?int {
        $stems = self::stems($text);
        $phrase = self::stems($phrase);
        $length = \count($phrase);
        if ($length === 0) {
            return null;
        }
        for ($i = 0; $i <= \count($stems) - $length; $i++) {
            if (\array_slice($stems, $i, $length) === $phrase) {
                return $i;
            }
        }
        return null;
    }
}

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

    /** The first words of a question, normalised (see normalise()). */
    protected const QUESTION_WORDS = [
        'what', 'why', 'how', 'when', 'where', 'who', 'whom', 'whose', 'which', 'can', 'could', 'does', 'do', 'did',
        'is', 'are', 'should', 'would',
        'ما', 'ماذا', 'لماذا', 'كيف', 'متي', 'اين', 'هل', 'كم', 'اي', 'ايها', 'ايهما', 'لم', 'ايش', 'شو',
    ];

    /** Verbs that make a statement a definition: "X is", "X means". */
    protected const DEFINITION_WORDS = [
        'is', 'are', 'means', 'refers', 'defined', 'called', 'known', 'describes',
        'هو', 'هي', 'هم', 'يعني', 'تعني', 'يعرف', 'تعرف', 'عباره', 'يقصد', 'يطلق', 'تطلق', 'يسمي', 'تسمي',
    ];

    /** Width of the characters of the latin alphabet in a sans serif font, in thousandths of the font size. */
    protected const WIDTHS = [
        ' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889, '&' => 667, "'" => 191, '(' => 333,
        ')' => 333, '*' => 389, '+' => 584, ',' => 278, '-' => 333, '.' => 278, '/' => 278, ':' => 278, ';' => 278,
        '|' => 260, '?' => 556, '@' => 1015, '_' => 556, 'i' => 222, 'j' => 222, 'l' => 222, 'f' => 278, 't' => 278,
        'r' => 333, 'I' => 278, 'J' => 500, 'm' => 833, 'w' => 722, 'M' => 833, 'W' => 944, 'a' => 556, 'b' => 556,
        'c' => 500, 'd' => 556, 'e' => 556, 'g' => 556, 'h' => 556, 'k' => 500, 'n' => 556, 'o' => 556, 'p' => 556,
        'q' => 556, 's' => 500, 'u' => 556, 'v' => 500, 'x' => 500, 'y' => 500, 'z' => 500,
    ];

    /**
     * Whether a heading is a question: it ends with a question mark or begins with a question word.
     *
     * @param string $heading
     * @return bool
     */
    public static function is_question(string $heading): bool {
        $heading = trim($heading);
        if ($heading === '') {
            return false;
        }
        if (preg_match('/[?؟]\s*$/u', $heading)) {
            return true;
        }
        $words = self::words($heading);
        if (empty($words) || \count($words) < 2) {
            return false;
        }
        return \in_array($words[0], self::QUESTION_WORDS, true);
    }

    /**
     * Whether a phrase is defined in the text: the phrase followed closely by "is", "means", "هو"...
     *
     * @param string $text
     * @param string $phrase
     * @return bool
     */
    public static function is_defined(string $text, string $phrase): bool {
        // A definition is inside one sentence: "Plants need X. The sun is bright." defines nothing.
        $sentences = preg_split('/[.!?\x{061F}\x{06D4}\n]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (\count($sentences) > 1) {
            foreach ($sentences as $sentence) {
                if (self::is_defined($sentence, $phrase)) {
                    return true;
                }
            }
            return false;
        }
        $words = self::words($text);
        $stems = array_map([self::class, 'stem'], $words);
        $phrase = self::stems($phrase);
        $length = \count($phrase);
        if ($length === 0) {
            return false;
        }
        for ($i = 0; $i <= \count($stems) - $length; $i++) {
            if (\array_slice($stems, $i, $length) !== $phrase) {
                continue;
            }
            foreach (\array_slice($words, $i + $length, 4) as $next) {
                if (\in_array($next, self::DEFINITION_WORDS, true)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Number of syllables of an English word, an estimate by vowel groups.
     *
     * @param string $word
     * @return int
     */
    public static function syllables(string $word): int {
        $word = strtolower(preg_replace('/[^a-z]/i', '', $word));
        if ($word === '') {
            return 0;
        }
        if (\strlen($word) <= 3) {
            return 1;
        }
        $word = preg_replace(['/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '/^y/'], '', $word);
        preg_match_all('/[aeiouy]{1,2}/', $word, $groups);
        return max(1, \count($groups[0]));
    }

    /**
     * Flesch reading ease of an English text, 100 is very easy and 0 very hard; null when there is not enough text.
     *
     * @param string $text
     * @return ?float
     */
    public static function flesch(string $text): ?float {
        $sentences = self::sentences($text);
        $words = array_filter(self::words($text), fn($word) => preg_match('/^[a-z\'’-]+$/', $word));
        if (\count($sentences) === 0 || \count($words) < 30) {
            return null;
        }
        $syllables = array_sum(array_map([self::class, 'syllables'], $words));
        return round(206.835 - 1.015 * (\count($words) / \count($sentences)) - 84.6 * ($syllables / \count($words)), 1);
    }

    /**
     * The share of letters of a text that are in the Arabic script, from 0 to 1.
     *
     * @param string $text
     * @return float
     */
    public static function arabic_ratio(string $text): float {
        $letters = preg_match_all('/\p{L}/u', $text);
        if (!$letters) {
            return 0.0;
        }
        return preg_match_all('/\p{Arabic}/u', $text) / $letters;
    }

    /**
     * The width in pixels of a text in a search result, an estimate for a title (20px) or a description (14px).
     *
     * @param string $text
     * @param int $size font size in pixels
     * @return int
     */
    public static function pixel_width(string $text, int $size = 20): int {
        $total = 0;
        foreach (mb_str_split($text) as $char) {
            if (isset(self::WIDTHS[$char])) {
                $total += self::WIDTHS[$char];
            } else if (preg_match('/\p{Lu}/u', $char)) {
                $total += 667;
            } else if (preg_match('/\p{N}/u', $char)) {
                $total += 556;
            } else if (preg_match('/\p{Arabic}/u', $char)) {
                $total += 520;
            } else if (preg_match('/[\x{3040}-\x{9FFF}\x{AC00}-\x{D7AF}]/u', $char)) {
                $total += 1000;
            } else {
                $total += 560;
            }
        }
        return (int)round($total * $size / 1000);
    }

    /**
     * Numbers that can be a fact or a statistic: percentages, decimals and numbers of two digits or more,
     * without years.
     *
     * @param string $text
     * @return int
     */
    public static function count_facts(string $text): int {
        $text = self::normalise($text);
        preg_match_all('/(?<![\p{L}\p{N}])\d[\d.,]*%?/u', $text, $matches);
        $facts = 0;
        foreach ($matches[0] as $number) {
            $number = rtrim($number, '.,');
            $digits = preg_replace('/\D/', '', $number);
            if (preg_match('/^(19|20)\d\d$/', $number)) {
                continue;
            }
            if (str_contains($number, '%') || strpbrk($number, '.,') !== false || \strlen($digits) >= 2) {
                $facts++;
            }
        }
        return $facts;
    }
}

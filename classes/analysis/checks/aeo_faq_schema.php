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
 * Questions and answers in the page are also written in structured data (FAQPage, QAPage or HowTo).
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class aeo_faq_schema extends check {
    #[\Override]
    public function get_weight(): int {
        return 6;
    }

    /**
     * Whether a FAQPage or QAPage node has questions with answers.
     *
     * @param array $node
     * @return bool
     */
    protected static function has_answers(array $node): bool {
        $entities = $node['mainEntity'] ?? [];
        $entities = isset($entities['@type']) ? [$entities] : $entities;
        $valid = 0;
        foreach ($entities as $entity) {
            $answer = \is_array($entity) ? ($entity['acceptedAnswer'] ?? $entity['suggestedAnswer'] ?? null) : null;
            $answer = isset($answer[0]) ? $answer[0] : $answer;
            if (\is_array($answer) && !empty($answer['text'])) {
                $valid++;
            }
        }
        return $valid > 0;
    }

    #[\Override]
    protected function evaluate(page $page): array {
        $faq = $page->get_schemas(['FAQPage', 'QAPage']);
        foreach ($faq as $node) {
            if (!self::has_answers($node)) {
                return [self::PROBLEM, 'aeo_faq_invalid'];
            }
        }
        if (!empty($faq) || !empty($page->get_schemas('HowTo'))) {
            return [self::GOOD, 'aeo_faq_ok', implode(', ', array_intersect($page->schematypes, ['FAQPage', 'QAPage', 'HowTo']))];
        }
        if (\count(aeo_question_headings::get_questions($page)) >= 2) {
            return [self::WARNING, 'aeo_faq_missing'];
        }
        return [self::INFO, 'aeo_faq_na'];
    }
}

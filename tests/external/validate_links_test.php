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

namespace theme_seo\external;

use core_external\external_api;
use theme_seo\utils;

/**
 * Tests of the link validation web service.
 *
 * Only links that are not requested over http are used, so no network is needed.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(validate_links::class)]
final class validate_links_test extends \core_external\tests\externallib_testcase {
    /**
     * Call the web service like the ajax layer does: validate the parameters and clean the result.
     *
     * @param array $links
     * @return array
     */
    protected function call(array $links): array {
        $result = validate_links::validate_links($links);
        return external_api::clean_returnvalue(validate_links::validate_links_returns(), $result);
    }

    /**
     * A mailto link in the list used to fail the whole request, now each link gets its own result.
     */
    public function test_mixed_links_in_one_request(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $result = $this->call([
            ['href' => 'mailto:info@example.com', 'text' => 'Mail us'],
            ['href' => 'tel:+201234567890', 'text' => 'Call us'],
            ['href' => 'javascript:void(0)', 'text' => 'Menu'],
            ['href' => 'mailto:broken', 'text' => 'Broken mail'],
            ['href' => 'whatsapp://send?phone=20123', 'text' => 'WhatsApp'],
        ]);

        $this->assertCount(5, $result);
        $this->assertSame(
            [utils::LINK_UNCHECKED, utils::LINK_UNCHECKED, utils::LINK_SKIPPED, utils::LINK_INVALID, utils::LINK_UNCHECKED],
            array_column($result, 'status')
        );
        $this->assertSame([true, true, true, false, true], array_column($result, 'valid'));
        $this->assertSame('mailto:info@example.com', $result[0]['href']);
        // A javascript: link is not rendered as a link in the report.
        $this->assertFalse($result[2]['clickable']);
        $this->assertTrue($result[0]['clickable']);
    }

    /**
     * Broken results are cached too, the same link in a later request is not checked again.
     */
    public function test_results_are_cached(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $cache = \core_cache\cache::make('theme_seo', 'validlinks');
        $key = sha1('mailto:cached@example.com');
        // Pretend an earlier request found this link broken.
        $cache->set($key, ['status' => utils::LINK_BROKEN, 'valid' => false, 'code' => 0, 'url' => 'mailto:cached@example.com']);

        $result = $this->call([['href' => 'mailto:cached@example.com#x', 'text' => 'Cached']]);
        $this->assertSame(utils::LINK_BROKEN, $result[0]['status']);
        $this->assertFalse($result[0]['valid']);
    }

    /**
     * Only site admins can check links.
     */
    public function test_requires_admin(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\core\exception\required_capability_exception::class);
        validate_links::validate_links([['href' => 'mailto:info@example.com', 'text' => 'Mail']]);
    }
}

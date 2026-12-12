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

namespace theme_seo;

/**
 * Tests of the link checker of the SEO theme.
 *
 * Http requests are replaced by a fake fetcher, so no network is used.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(utils::class)]
final class link_check_test extends \advanced_testcase {
    /**
     * The kind of a link comes from its scheme.
     *
     * @param string $href
     * @param string $kind
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('kind_provider')]
    public function test_get_link_kind(string $href, string $kind): void {
        $this->assertSame($kind, utils::get_link_kind($href));
    }

    /**
     * Links and their kinds.
     * @return array
     */
    public static function kind_provider(): array {
        return [
            ['https://moodle.org/', 'http'],
            ['HTTP://MOODLE.ORG', 'http'],
            ['/course/view.php?id=2', 'http'],
            ['//cdn.example.com/a.js', 'http'],
            ['page.php', 'http'],
            ['#top', 'anchor'],
            ['mailto:info@example.com', 'mailto'],
            ['MailTo:info@example.com', 'mailto'],
            ['tel:+201234567890', 'tel'],
            ['sms:+201234567890', 'tel'],
            ['javascript:void(0)', 'script'],
            ['data:text/plain,hi', 'script'],
            ['whatsapp://send?phone=20123', 'other'],
            ['', 'empty'],
            ['   ', 'empty'],
        ];
    }

    /**
     * Links that are not http are checked by their syntax and never requested.
     *
     * @param string $href
     * @param string $status
     * @param bool $valid
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('non_http_provider')]
    public function test_check_link_without_request(string $href, string $status, bool $valid): void {
        $fetch = function () {
            throw new \coding_exception('A non http link was requested.');
        };
        $result = utils::check_link($href, $fetch);
        $this->assertSame($status, $result['status']);
        $this->assertSame($valid, $result['valid']);
        $this->assertSame(0, $result['code']);
    }

    /**
     * Non http links and their expected result.
     * @return array
     */
    public static function non_http_provider(): array {
        return [
            'mailto'                => ['mailto:info@example.com', utils::LINK_UNCHECKED, true],
            'mailto with subject'   => ['mailto:info@example.com?subject=Hi%20there', utils::LINK_UNCHECKED, true],
            'mailto two addresses'  => ['mailto:a@example.com,b@example.com', utils::LINK_UNCHECKED, true],
            'mailto encoded'        => ['mailto:info%40example.com', utils::LINK_UNCHECKED, true],
            'mailto without email'  => ['mailto:', utils::LINK_INVALID, false],
            'mailto broken email'   => ['mailto:not-an-email', utils::LINK_INVALID, false],
            'tel'                   => ['tel:+20 (123) 456-7890', utils::LINK_UNCHECKED, true],
            'tel letters'           => ['tel:call-me', utils::LINK_INVALID, false],
            'javascript'            => ['javascript:void(0)', utils::LINK_SKIPPED, true],
            'app scheme'            => ['whatsapp://send?phone=20123', utils::LINK_UNCHECKED, true],
            'empty'                 => ['', utils::LINK_INVALID, false],
        ];
    }

    /**
     * Http links are requested and their result follows the response.
     */
    public function test_check_link_http_responses(): void {
        $this->resetAfterTest();
        $respond = fn (int $code, int $errno = 0, int $redirects = 0, ?string $url = null) =>
            fn (string $target, bool $head) => ['errno' => $errno, 'code' => $code, 'url' => $url ?? $target,
                'redirects' => $redirects];

        $result = utils::check_link('https://example.com/page', $respond(200));
        $this->assertSame(utils::LINK_OK, $result['status']);
        $this->assertTrue($result['valid']);
        $this->assertSame(200, $result['code']);

        $result = utils::check_link('https://example.com/missing', $respond(404));
        $this->assertSame(utils::LINK_BROKEN, $result['status']);
        $this->assertFalse($result['valid']);
        $this->assertSame(404, $result['code']);

        $result = utils::check_link('https://unreachable.example', $respond(0, 6));
        $this->assertSame(utils::LINK_BROKEN, $result['status']);

        $result = utils::check_link('https://example.com/old', $respond(200, 0, 1, 'https://example.com/new'));
        $this->assertSame(utils::LINK_REDIRECT, $result['status']);
        $this->assertTrue($result['valid']);
        $this->assertSame('https://example.com/new', $result['url']);
    }

    /**
     * A server that refuses HEAD is asked again with a GET before the link is called broken.
     */
    public function test_check_link_retries_head_refusals(): void {
        $calls = [];
        $fetch = function (string $url, bool $head) use (&$calls) {
            $calls[] = $head;
            return ['errno' => 0, 'code' => $head ? 405 : 206, 'url' => $url, 'redirects' => 0];
        };
        $result = utils::check_link('https://example.com/no-head', $fetch);
        $this->assertSame([true, false], $calls);
        $this->assertSame(utils::LINK_OK, $result['status']);
        $this->assertSame(206, $result['code']);
    }

    /**
     * Fragments are not sent, and an internal link that ends on the login page is reported.
     */
    public function test_check_link_internal_login(): void {
        global $CFG;
        $this->resetAfterTest();
        $requested = null;
        $fetch = function (string $url, bool $head) use (&$requested) {
            $requested = $url;
            return ['errno' => 0, 'code' => 200, 'url' => get_login_url(), 'redirects' => 1];
        };
        $result = utils::check_link($CFG->wwwroot . '/course/view.php?id=5#section-2', $fetch);
        $this->assertSame($CFG->wwwroot . '/course/view.php?id=5', $requested);
        $this->assertSame(utils::LINK_LOGIN, $result['status']);
        $this->assertTrue($result['valid']);
    }

    /**
     * Relative links are resolved against the site.
     */
    public function test_check_link_relative(): void {
        global $CFG;
        $this->resetAfterTest();
        $requested = null;
        $fetch = function (string $url) use (&$requested) {
            $requested = $url;
            return ['errno' => 0, 'code' => 200, 'url' => $url, 'redirects' => 0];
        };
        utils::check_link('/course/index.php', $fetch);
        $this->assertSame($CFG->wwwroot . '/course/index.php', $requested);
    }
}

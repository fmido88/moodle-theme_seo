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

use theme_seo\google\client;
use theme_seo\google\indexnow;
use theme_seo\google\service;

/**
 * Tests of the connection to Google and IndexNow: no request leaves the tests, a fake transport answers.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(service::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(indexnow::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\google_action::class)]
final class google_test extends \advanced_testcase {
    /** @var array the requests the fake transport got */
    protected array $requests = [];

    /**
     * Make a private key for the test service account.
     *
     * Windows builds of PHP often have no openssl.cnf in the default place, then the config next to the binary is used.
     *
     * @return string
     */
    protected function make_private_key(): string {
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key = @openssl_pkey_new($options);
        if ($key === false) {
            $cnf = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
            if (is_readable($cnf)) {
                $options['config'] = $cnf;
                $key = openssl_pkey_new($options);
            }
        }
        if ($key === false) {
            $this->markTestSkipped('OpenSSL cannot make a key here.');
        }
        openssl_pkey_export($key, $private, null, isset($options['config']) ? ['config' => $options['config']] : []);
        return $private;
    }

    /**
     * Set up a service account made for the test and a transport that answers each API.
     *
     * @param array $answers api address part => answer
     * @return void
     */
    protected function setup_google(array $answers): void {
        $this->resetAfterTest();
        $private = $this->make_private_key();
        set_config('googlecredentials', json_encode([
            'client_email' => 'robot@project.iam.gserviceaccount.com',
            'private_key'  => $private,
        ]), 'theme_seo');
        set_config('googleproperty', 'sc-domain:example.com', 'theme_seo');
        set_config('googlega4', 'properties/123456', 'theme_seo');
        set_config('googleindexingapi', 1, 'theme_seo');
        \cache::make('theme_seo', 'googletokens')->purge();

        $this->requests = [];
        client::set_transport(function (string $method, string $url, array $headers, ?string $body) use ($answers): string {
            $this->requests[] = ['url' => $url, 'headers' => $headers, 'body' => $body];
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return json_encode(['access_token' => 'token-1', 'expires_in' => 3600]);
            }
            foreach ($answers as $part => $answer) {
                if (str_contains($url, $part)) {
                    return json_encode($answer);
                }
            }
            return json_encode(['error' => ['message' => 'unexpected ' . $url]]);
        });
    }

    protected function tearDown(): void {
        client::set_transport(null);
        indexnow::set_transport(null);
        parent::tearDown();
    }

    /**
     * Only a service account key is accepted.
     */
    public function test_credentials_are_validated(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->assertNull(client::parse_credentials('not json'));
        $this->assertNull(client::parse_credentials('{"client_email":"a@b"}'));
        $this->assertNotNull(client::parse_credentials('{"client_email":"a@b","private_key":"k"}'));
        $this->assertFalse(client::enabled());
        require_once($CFG->libdir . '/adminlib.php');
        $setting = new \theme_seo\admin\setting_serviceaccount('theme_seo/googlecredentials', 'n', 'd', '');
        $this->assertTrue($setting->validate(''));
        $this->assertNotTrue($setting->validate('{}'));
    }

    /**
     * The assertion is a signed JWT Google can verify with the public key.
     */
    public function test_assertion_is_signed(): void {
        $this->setup_google([]);
        $assertion = client::assertion(client::credentials(), client::SCOPE_SEARCHCONSOLE, 1000);
        [$header, $claims, $signature] = explode('.', $assertion);
        $decode = static fn(string $part) => base64_decode(strtr($part, '-_', '+/'));
        $this->assertSame('RS256', json_decode($decode($header), true)['alg']);
        $data = json_decode($decode($claims), true);
        $this->assertSame('robot@project.iam.gserviceaccount.com', $data['iss']);
        $this->assertSame(client::SCOPE_SEARCHCONSOLE, $data['scope']);
        $this->assertSame(1000 + HOURSECS, $data['exp']);

        $public = openssl_pkey_get_details(openssl_pkey_get_private(client::credentials()['private_key']))['key'];
        $this->assertSame(1, openssl_verify("$header.$claims", $decode($signature), $public, OPENSSL_ALGO_SHA256));
    }

    /**
     * A token is asked once and reused.
     */
    public function test_token_is_cached(): void {
        $this->setup_google(['urlInspection' => ['inspectionResult' => ['indexStatusResult' => ['verdict' => 'PASS']]]]);
        service::inspect('https://example.com/a');
        service::inspect('https://example.com/b');
        $tokenrequests = array_filter($this->requests, static fn($r) => str_contains($r['url'], 'oauth2'));
        $this->assertCount(1, $tokenrequests);
        $this->assertContains('Authorization: Bearer token-1', end($this->requests)['headers']);
    }

    /**
     * The index status.
     */
    public function test_inspect(): void {
        $this->setup_google(['urlInspection' => ['inspectionResult' => ['indexStatusResult' => [
            'verdict'         => 'PASS',
            'coverageState'   => 'Submitted and indexed',
            'robotsTxtState'  => 'ALLOWED',
            'lastCrawlTime'   => '2026-12-01T10:00:00Z',
            'googleCanonical' => 'https://example.com/a',
            'userCanonical'   => 'https://example.com/a/',
        ]]]]);
        $rows = service::inspect('https://example.com/a');
        $values = array_column($rows, 'value', 'name');
        $this->assertSame('PASS', $values[get_string('google_verdict', 'theme_seo')]);
        $this->assertSame('https://example.com/a/', $values[get_string('google_usercanonical', 'theme_seo')]);
        $body = json_decode(end($this->requests)['body'], true);
        $this->assertSame('sc-domain:example.com', $body['siteUrl']);
        $this->assertSame('https://example.com/a', $body['inspectionUrl']);
    }

    /**
     * A page without status is an error, not an empty answer.
     */
    public function test_inspect_without_status(): void {
        $this->setup_google(['urlInspection' => ['inspectionResult' => []]]);
        $this->expectException(\moodle_exception::class);
        service::inspect('https://example.com/a');
    }

    /**
     * Clicks, impressions and queries.
     */
    public function test_performance(): void {
        $this->setup_google(['searchAnalytics' => ['rows' => [
            ['keys' => ['moodle seo'], 'clicks' => 12, 'impressions' => 340, 'ctr' => 0.0353, 'position' => 4.26],
        ]]]);
        $rows = service::performance('https://example.com/a');
        $values = array_column($rows, 'value', 'name');
        $this->assertSame('12', $values[get_string('google_clicks', 'theme_seo')]);
        $this->assertSame('3.5%', $values[get_string('google_ctr', 'theme_seo')]);
        $this->assertSame('4.3', $values[get_string('google_position', 'theme_seo')]);
        $this->assertSame('12 / 340', $values['moodle seo']);
        $this->assertStringContainsString('sites/sc-domain%3Aexample.com/searchAnalytics', end($this->requests)['url']);
    }

    /**
     * A page Google has no data for says so.
     */
    public function test_performance_without_data(): void {
        $rows = service::parse_performance([], []);
        $this->assertSame(get_string('google_nodata', 'theme_seo'), $rows[0]['name']);
    }

    /**
     * Visits of a page.
     */
    public function test_analytics(): void {
        $this->setup_google(['analyticsdata' => ['rows' => [['metricValues' => [
            ['value' => '120'], ['value' => '80'], ['value' => '65.4'], ['value' => '0.42'],
        ]]]]]);
        $rows = service::analytics('https://example.com/course/view.php?id=2');
        $values = array_column($rows, 'value', 'name');
        $this->assertSame('120', $values[get_string('google_views', 'theme_seo')]);
        $this->assertSame('42%', $values[get_string('google_bounce', 'theme_seo')]);
        $request = end($this->requests);
        $this->assertStringContainsString('properties/123456:runReport', $request['url']);
        $body = json_decode($request['body'], true);
        $this->assertSame('/course/view.php?id=2', $body['dimensionFilter']['filter']['stringFilter']['value']);
    }

    /**
     * The Indexing API request, as the queue sends it.
     */
    public function test_indexing_api(): void {
        $this->setup_google(['urlNotifications' => ['urlNotificationMetadata' => [
            'latestUpdate' => ['notifyTime' => '2026-12-21T10:00:00Z'],
        ]]]);
        $rows = service::indexing_api('https://example.com/job');
        $this->assertSame(get_string('yes'), $rows[0]['value']);
        $body = json_decode(end($this->requests)['body'], true);
        $this->assertSame('URL_UPDATED', $body['type']);
    }

    /**
     * The queue sends within the daily quota and keeps the rest for the next day.
     */
    public function test_indexing_queue(): void {
        $this->setup_google([]);
        set_config('googleindexingdaily', 2, 'theme_seo');
        $this->assertSame(1, \theme_seo\google\queue::add(['https://example.com/1']));
        $this->assertSame(3, \theme_seo\google\queue::add(['https://example.com/2', 'https://example.com/3']));
        $this->assertSame(3, \theme_seo\google\queue::add(['https://example.com/3']));

        $sent = [];
        $this->assertSame(2, \theme_seo\google\queue::process(function (string $url) use (&$sent) {
            $sent[] = $url;
        }));
        $this->assertSame(['https://example.com/1', 'https://example.com/2'], $sent);
        $this->assertSame(['https://example.com/3'], \theme_seo\google\queue::all());
        $this->assertSame(0, \theme_seo\google\queue::remaining_today());
        $this->assertSame(0, \theme_seo\google\queue::process(function (string $url) {
            $this->fail('The quota is used.');
        }));

        // The action of the manager queues, it does not call Google.
        $rows = service::queue_indexing('https://example.com/4');
        $this->assertSame(get_string('yes'), $rows[0]['value']);
        $this->assertSame(['https://example.com/3', 'https://example.com/4'], \theme_seo\google\queue::all());
    }

    /**
     * An error of the API reaches the admin.
     */
    public function test_api_error(): void {
        $this->setup_google(['urlInspection' => ['error' => ['message' => 'No access to the property']]]);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('No access to the property');
        service::inspect('https://example.com/a');
    }

    /**
     * Which actions are offered depends on what is set up.
     */
    public function test_actions_follow_the_settings(): void {
        $this->resetAfterTest();
        $this->assertSame([], service::actions());

        $this->setup_google([]);
        $this->assertSame(['inspect', 'performance', 'analytics', 'indexingapi'], service::actions());

        set_config('googleproperty', '', 'theme_seo');
        set_config('googleindexingapi', 0, 'theme_seo');
        $this->assertSame(['analytics'], service::actions());

        set_config('indexnow', 1, 'theme_seo');
        $this->assertSame(['analytics', 'indexnow'], service::actions());

        $this->expectException(\moodle_exception::class);
        service::run('inspect', 'https://example.com/a');
    }

    /**
     * IndexNow sends only pages of the site with the key of the site, and writes the key file.
     */
    public function test_indexnow(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('indexnow', 1, 'theme_seo');
        $key = indexnow::key();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $key);
        $this->assertSame($key, indexnow::key());

        $sent = null;
        indexnow::set_transport(function (string $body) use (&$sent): int {
            $sent = json_decode($body, true);
            return 202;
        });
        $page = $CFG->wwwroot . '/course/index.php';
        $rows = indexnow::submit([$page, $page, 'https://other.example.org/page']);
        $file = $CFG->dirroot . "/$key.txt";
        try {
            $this->assertSame([$page], $sent['urlList']);
            $this->assertSame($key, $sent['key']);
            $this->assertSame(indexnow::key_location(), $sent['keyLocation']);
            $this->assertSame('1', $rows[1]['value']);
            $this->assertSame($key, trim(file_get_contents($file)));
        } finally {
            @unlink($file);
        }

        indexnow::set_transport(static fn(string $body): int => 403);
        $this->expectException(\moodle_exception::class);
        try {
            indexnow::submit([$page]);
        } finally {
            @unlink($file);
        }
    }

    /**
     * Only a site administrator can ask, and the answer has the shape of the template.
     */
    public function test_external_function(): void {
        global $CFG;
        $this->setup_google(['urlInspection' => ['inspectionResult' => ['indexStatusResult' => ['verdict' => 'PASS']]]]);

        $this->setUser($this->getDataGenerator()->create_user());
        try {
            external\google_action::execute('/course/index.php', 'inspect');
            $this->fail('A normal user must not ask Google.');
        } catch (\required_capability_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->setAdminUser();
        $result = external\google_action::execute('/course/index.php', 'inspect');
        $result = \core_external\external_api::clean_returnvalue(external\google_action::execute_returns(), $result);
        $this->assertSame(get_string('google_inspect', 'theme_seo'), $result['title']);
        $this->assertSame('PASS', $result['rows'][0]['value']);
        $body = json_decode(end($this->requests)['body'], true);
        $this->assertSame($CFG->wwwroot . '/course/index.php', $body['inspectionUrl']);
    }
}

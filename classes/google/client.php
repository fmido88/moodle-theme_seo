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

namespace theme_seo\google;

use moodle_exception;

/**
 * Calls to the APIs of Google with a service account.
 *
 * The service account is a robot user of Google Cloud. Its email is added as a user in Search Console and in
 * Google Analytics, so the site reads its own data without anyone signing in.
 *
 * @package    theme_seo
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** Scope: read the data of Search Console. */
    public const SCOPE_SEARCHCONSOLE = 'https://www.googleapis.com/auth/webmasters.readonly';

    /** Scope: read the data of Google Analytics. */
    public const SCOPE_ANALYTICS = 'https://www.googleapis.com/auth/analytics.readonly';

    /** Scope: tell Google a page changed (job postings and live streams only). */
    public const SCOPE_INDEXING = 'https://www.googleapis.com/auth/indexing';

    /** The place tokens are asked. */
    protected const TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /** @var ?callable function(string $method, string $url, array $headers, ?string $body): string, for tests */
    protected static $transport = null;

    /**
     * Replace the transport, for tests. Null restores the real one.
     * @param ?callable $transport
     * @return void
     */
    public static function set_transport(?callable $transport): void {
        self::$transport = $transport;
    }

    /**
     * The service account of the settings.
     *
     * @return ?array with client_email and private_key, null when not set up or not valid
     */
    public static function credentials(): ?array {
        return self::parse_credentials((string)get_config('theme_seo', 'googlecredentials'));
    }

    /**
     * Read the JSON key file of a service account.
     *
     * @param string $json
     * @return ?array
     */
    public static function parse_credentials(string $json): ?array {
        $data = json_decode(trim($json), true);
        if (!\is_array($data) || empty($data['client_email']) || empty($data['private_key'])) {
            return null;
        }
        return ['client_email' => (string)$data['client_email'], 'private_key' => (string)$data['private_key']];
    }

    /**
     * Whether a service account is set up.
     * @return bool
     */
    public static function enabled(): bool {
        return self::credentials() !== null;
    }

    /**
     * The signed assertion Google exchanges for a token.
     *
     * @param array $credentials
     * @param string $scope
     * @param int $now
     * @return string
     */
    public static function assertion(array $credentials, string $scope, int $now): string {
        $encode = static fn(string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $input = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $encode(json_encode([
            'iss'   => $credentials['client_email'],
            'scope' => $scope,
            'aud'   => self::TOKEN_URI,
            'iat'   => $now,
            'exp'   => $now + HOURSECS,
        ]));
        $signature = '';
        if (!openssl_sign($input, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new moodle_exception('googleerror', 'theme_seo', '', 'the private key cannot sign');
        }
        return $input . '.' . $encode($signature);
    }

    /**
     * An access token for a scope, kept until shortly before it expires.
     *
     * @param string $scope
     * @return string
     */
    protected static function token(string $scope): string {
        $credentials = self::credentials();
        if (!$credentials) {
            throw new moodle_exception('googlenotenabled', 'theme_seo');
        }

        $cache = \cache::make('theme_seo', 'googletokens');
        $key = sha1($credentials['client_email'] . $scope);
        $stored = $cache->get($key);
        if ($stored && $stored['expires'] > time() + MINSECS) {
            return $stored['token'];
        }

        $response = self::send('POST', self::TOKEN_URI, ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => self::assertion($credentials, $scope, time()),
        ]));
        $data = json_decode($response, true);
        if (!\is_array($data) || empty($data['access_token'])) {
            throw new moodle_exception('googleerror', 'theme_seo', '', s($data['error_description'] ?? 'no token'));
        }
        $cache->set($key, ['token' => $data['access_token'], 'expires' => time() + (int)($data['expires_in'] ?? HOURSECS)]);
        return $data['access_token'];
    }

    /**
     * Call a JSON API.
     *
     * @param string $url
     * @param array $body the JSON body
     * @param string $scope
     * @return array the decoded answer
     * @throws moodle_exception when the API refuses
     */
    public static function post(string $url, array $body, string $scope): array {
        $response = self::send('POST', $url, [
            'Authorization: Bearer ' . self::token($scope),
            'Content-Type: application/json',
        ], json_encode($body));

        $data = json_decode($response, true);
        if (!\is_array($data)) {
            throw new moodle_exception('googleerror', 'theme_seo', '', 'invalid response');
        }
        if (isset($data['error'])) {
            $message = \is_array($data['error']) ? ($data['error']['message'] ?? 'error') : (string)$data['error'];
            throw new moodle_exception('googleerror', 'theme_seo', '', s($message));
        }
        return $data;
    }

    /**
     * Send a request.
     *
     * @param string $method
     * @param string $url
     * @param string[] $headers
     * @param ?string $body
     * @return string
     */
    protected static function send(string $method, string $url, array $headers, ?string $body): string {
        if (self::$transport) {
            return (self::$transport)($method, $url, $headers, $body);
        }
        global $CFG;
        require_once("$CFG->libdir/filelib.php");
        $curl = new \curl();
        $curl->setopt(['CURLOPT_CONNECTTIMEOUT' => 10, 'CURLOPT_TIMEOUT' => 60]);
        $curl->setHeader($headers);
        $response = (string)$curl->post($url, $body ?? '');
        if ($curl->get_errno()) {
            throw new moodle_exception('googleerror', 'theme_seo', '', s($curl->error));
        }
        return $response;
    }
}

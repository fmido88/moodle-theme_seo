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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps of the SEO manager that need to read or write the value of the structured data JSON.
 *
 * @package    theme_seo
 * @category   test
 * @copyright  2026 Mohammad Farouk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_theme_seo extends behat_base {
    /** The textarea of the structured data JSON of the manager. */
    protected const JSON = "document.querySelector('[data-region=\"schema-json\"]')";

    /**
     * Wait until the JSON of the structured data has, or has not, a text.
     *
     * @param string $text
     * @param bool $contains
     * @return void
     */
    protected function wait_for_json(string $text, bool $contains): void {
        $js = '(function() { var json = ' . self::JSON . '; return json ? json.value : null; })()';
        $this->spin(function ($context) use ($js, $text, $contains) {
            $value = $context->evaluate_script($js);
            if ($value !== null && (str_contains((string)$value, $text) === $contains)) {
                return true;
            }
            throw new ExpectationException(
                'The structured data JSON ' . ($contains ? 'does not contain' : 'still contains') . ' "' . $text . '"',
                $context->getSession()->getDriver()
            );
        }, [], behat_base::get_extended_timeout());
    }

    /**
     * The scenario needs the server to read one of its own pages, which the one request at a time server of
     * the continuous integration (php -S) cannot do: the scenario is left pending there.
     *
     * @Given /^the site can read its own pages$/
     * @return void
     */
    public function the_site_can_read_its_own_pages(): void {
        if (getenv('GITHUB_ACTIONS') && !(int)getenv('PHP_CLI_SERVER_WORKERS')) {
            throw new \Behat\Behat\Tester\Exception\PendingException(
                'The built-in PHP server handles one request at a time and cannot analyse its own pages.'
            );
        }
    }

    /**
     * Bring an element to the middle of the window: at the edge of a small window the footer or the sticky bars
     * of the page cover it and the click is intercepted.
     *
     * @Given /^I scroll "(?P<selector_string>(?:[^"]|\\")*)" "css_element" to the middle of the window$/
     * @param string $selector
     * @return void
     */
    public function i_scroll_to_the_middle_of_the_window(string $selector): void {
        $node = $this->get_selected_node('css_element', $selector);
        $this->execute_js_on_node($node, '{{ELEMENT}}.scrollIntoView({behavior: "auto", block: "center"});');
    }

    /**
     * Wait until the result of a check of the analysis can be seen: the tab panes fade in.
     *
     * @Then /^I wait until the SEO check "(?P<check_string>[a-z0-9_]+)" is visible$/
     * @param string $check
     * @return void
     */
    public function i_wait_until_the_seo_check_is_visible(string $check): void {
        $js = '(function() { var node = document.querySelector("[data-check=\"' . $check . '\"]");'
            . ' return !!node && node.offsetParent !== null; })()';
        $this->spin(function ($context) use ($js) {
            if ($context->evaluate_script($js)) {
                return true;
            }
            throw new ExpectationException('The SEO check is not visible.', $context->getSession()->getDriver());
        }, [], behat_base::get_extended_timeout());
    }

    /**
     * The JSON of the structured data contains a text, the fields write it as they are changed.
     *
     * @Then /^the structured data JSON should contain "(?P<text_string>(?:[^"]|\\")*)"$/
     * @param string $text
     * @return void
     */
    public function the_structured_data_json_should_contain(string $text): void {
        $this->wait_for_json($text, true);
    }

    /**
     * The JSON of the structured data does not contain a text.
     *
     * @Then /^the structured data JSON should not contain "(?P<text_string>(?:[^"]|\\")*)"$/
     * @param string $text
     * @return void
     */
    public function the_structured_data_json_should_not_contain(string $text): void {
        $this->wait_for_json($text, false);
    }

    /**
     * Replace the JSON of the structured data, as an advanced user typing in it.
     *
     * @When /^I set the structured data JSON to "(?P<json_string>(?:[^"]|\\")*)"$/
     * @param string $json
     * @return void
     */
    public function i_set_the_structured_data_json_to(string $json): void {
        $js = '(function() { var json = ' . self::JSON . '; json.value = ' . json_encode($json)
            . '; json.dispatchEvent(new Event("input", {bubbles: true})); })()';
        $this->execute_script($js);
    }

    /**
     * The page has structured data (JSON-LD) that contains a text.
     *
     * @Then /^the page should have structured data containing "(?P<text_string>(?:[^"]|\\")*)"$/
     * @param string $text
     * @return void
     */
    public function the_page_should_have_structured_data_containing(string $text): void {
        $js = '(function() { return Array.prototype.map.call(document.querySelectorAll("script[type=\"application/ld+json\"]"), '
            . 'function(script) { return script.textContent; }).join(" "); })()';
        $found = (string)$this->evaluate_script($js);
        if (!str_contains($found, $text)) {
            throw new ExpectationException('The structured data of the page does not contain "' . $text . '"',
                $this->getSession()->getDriver());
        }
    }

    /**
     * The raw response of the page contains a text, for pages that are not html (robots.txt).
     *
     * @Then /^the response should contain "(?P<text_string>(?:[^"]|\\")*)"$/
     * @param string $text
     * @return void
     */
    public function the_response_should_contain(string $text): void {
        $content = (string)$this->getSession()->getPage()->getContent();
        if (!str_contains($content, $text)) {
            throw new ExpectationException('The response does not contain "' . $text . '"', $this->getSession()->getDriver());
        }
    }
}

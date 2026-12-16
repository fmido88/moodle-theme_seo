@theme @theme_seo
Feature: Admins manage the SEO of a page from its footer
  In order to control how search engines see the site
  As a site administrator
  I need an SEO manager on the pages that other users never get

  Background:
    Given the following config values are set as admin:
      | theme | seo |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |

  @javascript
  Scenario: The admin opens the SEO manager on demand
    Given I log in as "admin"
    And I am on site homepage
    And I should not see "SEO info"
    When I click on "[data-action='theme-seo-load-manager']" "css_element"
    Then I should see "SEO info"
    And "SEO manage" "button" should exist
    # The server-side analysis of the page.
    And I should see "Search result preview"
    And I should see "Shared link preview"
    And "[data-region='seo-score']" "css_element" should exist
    And "[data-region='serp-title']" "css_element" should exist
    # The three groups of checks, each with its tab and score.
    And "#theme-seo-tab-seo" "css_element" should exist
    And "#theme-seo-tab-aeo [data-region='group-score']" "css_element" should exist
    And "#theme-seo-tab-geo [data-region='group-score']" "css_element" should exist
    When I click on "#theme-seo-tab-aeo" "css_element"
    Then I should see "Answer engine optimisation"
    And "[data-check='aeo_question_headings']" "css_element" should be visible
    When I click on "#theme-seo-tab-geo" "css_element"
    Then "[data-check='geo_ai_crawlers']" "css_element" should be visible

  Scenario: The admin analyses a page from the report
    Given the following config values are set as admin:
      | forcelogin | 0 |
    And I log in as "admin"
    And I navigate to "Appearance > Custom theme settings > SEO analysis report" in site administration
    And I set the field "Page of the site" to "/login/index.php"
    When I press "Analyse"
    Then I should see "SEO score"
    And I should see "Search engines can open the page."
    And "#theme-seo-tab-aeo" "css_element" should exist
    And "#theme-seo-tab-geo" "css_element" should exist
    And I should see "Generative engine optimisation"
    And I follow "Back to the report"
    And I should see "/login/index.php" in the ".theme-seo-analysis-table" "css_element"

  @javascript
  Scenario: The admin reads the rewrite rules and tests them
    Given I log in as "admin"
    And I visit "/admin/settings.php?section=themesettingseo"
    When I click on "Rewrite rules" "button"
    Then I should see "RewriteRule" in the ".modal-dialog" "css_element"
    And I click on "Close" "button" in the ".modal-dialog" "css_element"
    And I click on "Test the rewrite rules" "button"
    And I should see "The rewrite rules do not work yet"

  Scenario: The admin replaces the title of the front page
    Given I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I set the following fields to these values:
      | Title          | Behat front page title    |
      | overridetitle  | Replace with these values |
    And I press "Save changes"
    # The site home is used as home page, without it / redirects to the dashboard.
    And the following config values are set as admin:
      | enablemyhome    | 1 |
      | defaulthomepage | 0 |
    When I visit "/"
    Then the page title should contain "Behat front page title"

  Scenario: The admin adds a robots directive to the front page
    Given I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I set the field "Robots: do not show a cached copy (noarchive)" to "1"
    And I press "Save changes"
    # The site home is used as home page, without it / redirects to the dashboard.
    And the following config values are set as admin:
      | enablemyhome    | 1 |
      | defaulthomepage | 0 |
    When I visit "/"
    Then "meta[name='robots'][content*='noarchive']" "css_element" should exist
    And "link[rel='canonical']" "css_element" should exist
    And "meta[property='og:title']" "css_element" should exist

  Scenario: Other users get no SEO manager
    Given I log in as "student1"
    When I am on site homepage
    Then "[data-for='theme-seo-manager-place-holder']" "css_element" should not exist

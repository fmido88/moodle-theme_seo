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
    Given the site can read its own pages
    # The site home is used as home page, without it / redirects visitors to the login page and nothing can be analysed.
    Given the following config values are set as admin:
      | enablemyhome    | 1 |
      | defaulthomepage | 0 |
      | forcelogin      | 0 |
    And I log in as "admin"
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
    When I scroll "#theme-seo-tab-aeo" "css_element" to the middle of the window
    And I click on "#theme-seo-tab-aeo" "css_element"
    Then I should see "Answer engine optimisation"
    And "[data-check='aeo_question_headings'] [data-region='check-basis']" "css_element" should exist
    And "[data-check='aeo_question_headings']" "css_element" should be visible
    When I scroll "#theme-seo-tab-geo" "css_element" to the middle of the window
    And I click on "#theme-seo-tab-geo" "css_element"
    Then I wait until the SEO check "geo_ai_crawlers" is visible

  Scenario: The admin analyses a page from the report
    Given the site can read its own pages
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
    Given the site can read its own pages
    And I log in as "admin"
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

  @javascript
  Scenario: The admin adds structured data with inputs and the JSON stays hidden
    Given I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I expand all fieldsets
    And "[data-region='schema-editor'] [data-action='se-add-node']" "css_element" should be visible
    And "[data-region='schema-json']" "css_element" should not be visible
    When I set the field with xpath "//div[@data-region='schema-editor']//select[@aria-label='Type of entry to add']" to "Course"
    And I click on "[data-region='schema-editor'] [data-action='se-add-node']" "css_element"
    Then "[data-region='se-added'] [data-type='Course']" "css_element" should be visible
    And "[data-region='se-added'] [data-region='se-missing']" "css_element" should be visible
    And I should see "Required" in the "[data-region='se-added']" "css_element"
    And I click on "[data-region='schema-editor'] [data-action='se-advanced']" "css_element"
    And "[data-region='schema-json']" "css_element" should be visible

  @javascript
  Scenario: Changing the fields writes the JSON at once
    Given I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I expand all fieldsets
    And I set the field with xpath "//div[@data-region='schema-editor']//select[@aria-label='Type of entry to add']" to "Course"
    And I click on "[data-region='schema-editor'] [data-action='se-add-node']" "css_element"
    When I set the field with xpath "//div[@data-region='se-added']//div[@data-property='name']//input" to "Fields write the JSON"
    And I click on "[data-region='schema-editor'] [data-action='se-advanced']" "css_element"
    Then the structured data JSON should contain "Fields write the JSON"
    And the structured data JSON should contain "\"@type\": \"Course\""

  @javascript
  Scenario: Changing the JSON fills the fields
    Given I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I expand all fieldsets
    And I click on "[data-region='schema-editor'] [data-action='se-advanced']" "css_element"
    When I set the structured data JSON to "{\"@context\":\"https://schema.org\",\"@graph\":[{\"@type\":\"Course\",\"name\":\"From the JSON\",\"description\":\"Written by an advanced user\"}]}"
    Then "[data-region='se-added'] [data-type='Course']" "css_element" should be visible
    And the field with xpath "//div[@data-region='se-added']//div[@data-property='name']//input" matches value "From the JSON"
    And the field with xpath "//div[@data-region='se-added']//div[@data-property='description']//*[self::input or self::textarea]" matches value "Written by an advanced user"

  @javascript
  Scenario: Invalid JSON keeps the fields working and hiding the JSON leaves them editable
    Given I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I expand all fieldsets
    And I set the field with xpath "//div[@data-region='schema-editor']//select[@aria-label='Type of entry to add']" to "Course"
    And I click on "[data-region='schema-editor'] [data-action='se-add-node']" "css_element"
    And I click on "[data-region='schema-editor'] [data-action='se-advanced']" "css_element"
    When I set the structured data JSON to "{this is not json"
    Then I should see "The fields keep the last valid markup until this is fixed."
    And "[data-region='se-added'] [data-type='Course']" "css_element" should be visible
    # The JSON is fixed, the message goes away.
    And I set the structured data JSON to "{\"@context\":\"https://schema.org\",\"@graph\":[{\"@type\":\"Course\",\"name\":\"Fixed JSON\"}]}"
    And I should not see "The fields keep the last valid markup until this is fixed."
    And the field with xpath "//div[@data-region='se-added']//div[@data-property='name']//input" matches value "Fixed JSON"
    # Hiding the JSON leaves the fields editable and the JSON follows them.
    And I click on "[data-region='schema-editor'] [data-action='se-advanced']" "css_element"
    And I set the field with xpath "//div[@data-region='se-added']//div[@data-property='name']//input" to "Edited with the JSON hidden"
    And I click on "[data-region='schema-editor'] [data-action='se-advanced']" "css_element"
    And the structured data JSON should contain "Edited with the JSON hidden"

  @javascript
  Scenario: The reset button goes back to the generated markup
    Given I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I expand all fieldsets
    And I set the field with xpath "//div[@data-region='schema-editor']//select[@aria-label='Type of entry to add']" to "Course"
    And I click on "[data-region='schema-editor'] [data-action='se-add-node']" "css_element"
    And I click on "[data-region='schema-editor'] [data-action='se-advanced']" "css_element"
    When I click on "[data-action='se-use-automatic']" "css_element"
    Then "[data-region='se-added'] [data-type='Course']" "css_element" should not exist
    And the structured data JSON should not contain "\"@type\": \"Course\""

  @javascript
  Scenario: Structured data written with the fields is saved and published on the page
    Given the following config values are set as admin:
      | enablemyhome    | 1 |
      | defaulthomepage | 0 |
      | forcelogin      | 0 |
    And I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I expand all fieldsets
    And I set the field with xpath "//div[@data-region='schema-editor']//select[@aria-label='Type of entry to add']" to "Course"
    And I click on "[data-region='schema-editor'] [data-action='se-add-node']" "css_element"
    And I set the field with xpath "//div[@data-region='se-added']//div[@data-property='name']//input" to "Published by the editor"
    And I set the field with xpath "//div[@data-region='se-added']//div[@data-property='description']//*[self::input or self::textarea]" to "A course written in the SEO manager"
    And I press "Save changes"
    When I visit "/"
    Then the page should have structured data containing "Published by the editor"
    # The fields are filled again when the manager is opened.
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I expand all fieldsets
    And the field with xpath "//div[@data-region='se-added']//div[@data-property='name']//input" matches value "Published by the editor"

  @javascript
  Scenario: The live preview follows the title and shows the score and the groups
    Given the site can read its own pages
    Given the following config values are set as admin:
      | enablemyhome    | 1 |
      | defaulthomepage | 0 |
      | forcelogin      | 0 |
    And I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I expand all fieldsets
    And "[data-region='live-preview']" "css_element" should be visible
    When I set the field "Title" to "A title typed in the manager"
    Then I should see "A title typed in the manager" in the "[data-region='live-title']" "css_element"
    And "[data-region='live-scores'] *" "css_element" should exist
    And "[data-region='live-groups'] #theme-seo-tab-aeo" "css_element" should exist
    And "[data-region='live-groups'] #theme-seo-tab-geo" "css_element" should exist
    # What no search engine documents is labelled as a rule of thumb.
    And "[data-region='live-groups'] [data-region='check-basis']" "css_element" should exist

  @javascript
  Scenario: The live preview lists the GEO checks in their own tab
    Given the site can read its own pages
    Given the following config values are set as admin:
      | enablemyhome    | 1 |
      | defaulthomepage | 0 |
      | forcelogin      | 0 |
    And I log in as "admin"
    And I visit "/theme/seo/manage.php?pageurl=/&contextid=1"
    And I expand all fieldsets
    When I click on "[data-region='live-groups'] #theme-seo-tab-geo" "css_element"
    Then "[data-region='live-groups'] [data-check='geo_ai_crawlers']" "css_element" should be visible

  Scenario: The site serves a sitemap for crawlers
    When I visit "/theme/seo/sitemap.php"
    Then the response should contain "sitemaps.org/schemas/sitemap/0.9"

  @javascript
  Scenario: The manager offers the Google actions that are set up
    Given the site can read its own pages
    And the following config values are set as admin:
      | enablemyhome      | 1                                                              |                |
      | defaulthomepage   | 0                                                              |                |
      | forcelogin        | 0                                                              |                |
      | googlecredentials | {"client_email":"robot@example.com","private_key":"not-used"} | theme_seo      |
      | googleproperty    | sc-domain:example.com                                          | theme_seo      |
      | indexnow          | 1                                                              | theme_seo      |
    And I log in as "admin"
    And I am on site homepage
    When I click on "[data-action='theme-seo-load-manager']" "css_element"
    Then I should see "Google and search engines"
    And "Index status in Google" "button" should exist
    And "Search results in Google" "button" should exist
    And "Submit to Bing and others" "button" should exist
    And "Visits in Google Analytics" "button" should not exist
    And "Ask Google to crawl" "button" should not exist

  @javascript
  Scenario: The manager offers no Google action when nothing is set up
    Given the site can read its own pages
    And the following config values are set as admin:
      | enablemyhome    | 1 |
      | defaulthomepage | 0 |
      | forcelogin      | 0 |
    And I log in as "admin"
    And I am on site homepage
    When I click on "[data-action='theme-seo-load-manager']" "css_element"
    Then I should see "Search result preview"
    And I should not see "Google and search engines"

  @javascript
  Scenario: A fix button of the analysis opens the SEO manager of the page
    Given the site can read its own pages
    And the following config values are set as admin:
      | enablemyhome    | 1 |
      | defaulthomepage | 0 |
      | forcelogin      | 0 |
    And I log in as "admin"
    And I am on site homepage
    When I click on "[data-action='theme-seo-load-manager']" "css_element"
    And I wait until ".tab-pane.show.active [data-action='seo-fix'][data-type='manager']" "css_element" exists
    And I scroll ".tab-pane.show.active [data-action='seo-fix'][data-type='manager']" "css_element" to the middle of the window
    And I click on ".tab-pane.show.active [data-action='seo-fix'][data-type='manager']" "css_element"
    Then I should see "SEO manage"

  Scenario: The site serves robots.txt for crawlers
    When I visit "/theme/seo/robots.php"
    Then the response should contain "User-agent"
    And the response should contain "Sitemap:"

  Scenario: Other users get no SEO manager
    Given I log in as "student1"
    When I am on site homepage
    Then "[data-for='theme-seo-manager-place-holder']" "css_element" should not exist

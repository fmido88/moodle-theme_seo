@theme @theme_seo
Feature: The crawler test page never changes the session of the admin
  In order to debug what crawlers see without being signed out
  As a site administrator
  I need the debug mode of the crawler test page to keep my session

  Scenario: The admin is still an admin after using the debug mode
    Given the site can read its own pages
    And I log in as "admin"
    When I visit "/theme/seo/testpage.php?debug=1&url=/course/index.php"
    And I am on site homepage
    And I navigate to "Users > Accounts > Browse list of users" in site administration
    Then I should see "Browse list of users"
    And I should see "Admin User"

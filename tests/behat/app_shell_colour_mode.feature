@local @local_moodesk
Feature: mooDesk pages keep their light palette
  In order to read mooDesk pages without dark controls on a light canvas
  As a user of mooDesk
  I need the mooDesk shell to pin Bootstrap to its light colour mode

  # Moodle 5.3 Boost can switch the whole page to data-bs-theme="dark"
  # (experimental setting enablecolourmodes). The mooDesk shell has its own light
  # palette, so it sets data-bs-theme="light" on its root and Bootstrap 5.3 scopes
  # every component inside it to the light variables. The attribute is plain
  # markup, so this check needs no browser.

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | agent1   | Alba      | Agente   | agent1@example.com |
    And the following "role assigns" exist:
      | user   | role      | contextlevel | reference |
      | agent1 | mhd_agent | System       |           |

  Scenario: The mooDesk shell asks Bootstrap for the light colour mode
    Given I am on the "local_moodesk > Tickets" page logged in as "agent1"
    Then the "data-bs-theme" attribute of "[data-region=\"moodesk-app\"]" "css_element" should contain "light"

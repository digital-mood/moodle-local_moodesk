@local @local_moodesk
Feature: mooDesk pages follow Moodle's colour mode
  In order to read mooDesk in the colour mode I picked in Moodle
  As a user of mooDesk
  I need the mooDesk shell to follow the page instead of pinning a mode of its own

  # Moodle 5.3 Boost can switch the whole page to data-bs-theme="dark"
  # (experimental setting enablecolourmodes). Since 3.4 the mooDesk shell has a
  # dark palette keyed on that attribute of <html>, so its root must not carry a
  # data-bs-theme of its own: 3.3.0 pinned "light" there, which kept Bootstrap
  # light inside a dark page. The attribute is plain markup, so this check needs
  # no browser.

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | agent1   | Alba      | Agente   | agent1@example.com |
    And the following "role assigns" exist:
      | user   | role      | contextlevel | reference |
      | agent1 | mhd_agent | System       |           |

  Scenario: The mooDesk shell does not pin a colour mode
    Given I am on the "local_moodesk > Tickets" page logged in as "agent1"
    Then "[data-region=\"moodesk-app\"]" "css_element" should exist
    And "[data-region=\"moodesk-app\"][data-bs-theme]" "css_element" should not exist

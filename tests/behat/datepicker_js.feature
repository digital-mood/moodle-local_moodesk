@local @local_moodesk @javascript
Feature: Date fields open mooDesk's own calendar
  In order to pick a date in a calendar that looks like the rest of mooDesk
  As an agent
  I need a date field's calendar button to open mooDesk's panel instead of the browser's

  # The browser draws its own date picker, which no stylesheet can match to the
  # filter dropdowns (roadmap 3.4). amd/src/datepicker.js keeps the native field
  # and replaces only its popup. These steps drive the panel the way a person
  # does: the button, the keyboard and the footer actions.

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email              |
      | agent1   | Alba      | Agente   | agent1@example.com |
    And the following "role assigns" exist:
      | user   | role      | contextlevel | reference |
      | agent1 | mhd_agent | System       |           |

  Scenario: The calendar opens, closes with Escape and fills the field
    Given I am on the "local_moodesk > Tickets" page logged in as "agent1"
    # The date range sits behind "More filters" since redesign 3.1.
    And I click on ".mhd-filter-more-summary" "css_element"
    And I click on "Date range" "button"
    When I click on "Choose date" "button" in the "#mhd-daterange-block" "css_element"
    Then ".mhd-datepicker__panel[role=\"dialog\"]" "css_element" should be visible
    And I press the escape key
    And ".mhd-datepicker__panel" "css_element" should not be visible
    When I click on "Choose date" "button" in the "#mhd-daterange-block" "css_element"
    And I click on "Today" "button" in the ".mhd-datepicker__panel" "css_element"
    Then ".mhd-datepicker__panel" "css_element" should not be visible
    And the field "created_from" does not match value ""
    When I click on "Choose date" "button" in the "#mhd-daterange-block" "css_element"
    And I click on "Clear" "button" in the ".mhd-datepicker__panel" "css_element"
    Then the field "created_from" matches value ""

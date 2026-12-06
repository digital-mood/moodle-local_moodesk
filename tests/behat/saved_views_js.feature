@local @local_moodesk @javascript
Feature: An agent saves and deletes views of the ticket list
  In order to come back to the queues I work on
  As an agent
  I need to save the filters I am using under a name, and delete a view I no longer want

  # Run by the "Behat JavaScript" job in .github/workflows/behat.yml.
  #
  # Saving and deleting go through the web service functions
  # local_moodesk_save_filter_view and local_moodesk_delete_filter_view, called
  # by filters.js through core/ajax. saved_views.feature seeds a view as a user
  # preference and needs no JavaScript; this one drives the buttons.

  Background:
    Given the following "users" exist:
      | username   | firstname | lastname | email                  |
      | requester1 | Rita      | Requena  | requester1@example.com |
      | agent1     | Alba      | Agente   | agent1@example.com     |
    And the following "role assigns" exist:
      | user   | role      | contextlevel | reference |
      | agent1 | mhd_agent | System       |           |
    And the following "local_moodesk > tickets" exist:
      | subject           | message          | user       | priority |
      | Printer is jammed | Paper everywhere | requester1 | high     |

  Scenario: A view is saved under a name and is listed after the page reloads
    Given I am on the "local_moodesk > Tickets" page logged in as "agent1"
    When I click on "Save view" "button"
    And I set the field with xpath "//input[@id='mhd-saveview-name']" to "Morning queue"
    And I click on "#mhd-saveview-confirm" "css_element"
    Then I should see "Morning queue" in the ".mhd-savedviews-list" "css_element"
    And I reload the page
    And I should see "Morning queue" in the ".mhd-savedviews-list" "css_element"

  Scenario: A saved view is deleted and stays deleted
    Given the following "user preferences" exist:
      | user   | preference                       | value                                                 |
      | agent1 | local_mhd_savedview_morning      | {"name":"Morning queue","params":{"status":["open"]}} |
      | agent1 | local_mhd_savedview_escalations  | {"name":"Escalations","params":{"priority":"4"}}      |
    And I am on the "local_moodesk > Tickets" page logged in as "agent1"
    When I click on "Delete view Morning queue" "button"
    Then I should not see "Morning queue" in the ".mhd-savedviews-list" "css_element"
    And I reload the page
    And I should not see "Morning queue" in the ".mhd-savedviews-list" "css_element"
    And I should see "Escalations" in the ".mhd-savedviews-list" "css_element"

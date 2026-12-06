@local @local_moodesk @javascript
Feature: A file attached in a composer can be seen and removed before sending
  In order to send only the files I mean to
  As a person writing a reply or a new ticket
  I need the composer to show what my draft holds and let me remove a file from it

  # Run by the "Behat JavaScript" job in .github/workflows/behat.yml.
  #
  # The composer lists and removes draft files through the web service functions
  # local_moodesk_list_draft_files and local_moodesk_delete_draft_file, called by
  # composer_attachments.js through core/ajax. Moodle's file picker is core's
  # and is not under test, so "the mooDesk composer draft holds the file" writes
  # the file where the picker would and lets the composer read the draft again.

  Background:
    Given the following "users" exist:
      | username   | firstname | lastname | email                  |
      | requester1 | Rita      | Requena  | requester1@example.com |
      | agent1     | Alba      | Agente   | agent1@example.com     |
    And the following "role assigns" exist:
      | user   | role      | contextlevel | reference |
      | agent1 | mhd_agent | System       |           |
    And the following "local_moodesk > tickets" exist:
      | subject           | message          | user       | status |
      | Printer is jammed | Paper everywhere | requester1 | open   |
    And the following config values are set as admin:
      | attachments_enabled | 1 | local_moodesk |

  Scenario: A file in the reply composer of the drawer is shown and removed
    Given I am on the "local_moodesk > Tickets" page logged in as "agent1"
    And I open the mooDesk ticket "Printer is jammed"
    When the mooDesk composer draft holds the file "error-log.txt"
    Then I should see "error-log.txt" in the ".mhd-detail-drawer [data-region='mhd-attach-list']" "css_element"
    When I click on "Remove error-log.txt" "button"
    Then I should not see "error-log.txt" in the ".mhd-detail-drawer [data-region='mhd-composer-attachments']" "css_element"
    And the mooDesk composer draft should be empty
    And ".mhd-detail-drawer" "css_element" should be visible

  Scenario: A file in the New ticket composer is shown and removed
    Given I am on the "local_moodesk > New ticket" page logged in as "requester1"
    When the mooDesk composer draft holds the file "screenshot.png"
    Then I should see "screenshot.png" in the "[data-region='mhd-attach-list']" "css_element"
    When I click on "Remove screenshot.png" "button"
    Then I should not see "screenshot.png" in the "[data-region='mhd-composer-attachments']" "css_element"
    And the mooDesk composer draft should be empty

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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Tests for the draft attachment functions.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_api;
use local_moodesk\domain\ticket;

/**
 * Listing and removing composer attachments through the web service layer.
 *
 * @covers \local_moodesk\external\list_draft_files
 * @covers \local_moodesk\external\delete_draft_file
 * @covers \local_moodesk\external\draft_access
 */
final class draft_file_functions_test extends \advanced_testcase {
    /** @var \stdClass Who raised the ticket, and so may reply to it. */
    private \stdClass $requester;

    /** @var int The requester's ticket. */
    private int $ticketid;

    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        set_config('attachments_enabled', 1, 'local_moodesk');

        // The default category ticket creation needs.
        $categoryid = (int) $DB->insert_record('local_moodesk_category', (object) [
            'parentid' => null, 'name' => 'General', 'sortorder' => 0, 'visible' => 1,
            'timecreated' => time(), 'usermodified' => 0,
        ]);
        set_config('defaultcategoryid', $categoryid, 'local_moodesk');

        $this->requester = $this->getDataGenerator()->create_user();
        $this->ticketid = (int) $this->getDataGenerator()->get_plugin_generator('local_moodesk')
            ->create_ticket(['userid' => $this->requester->id])->id;
        $this->setUser($this->requester);
    }

    protected function tearDown(): void {
        action_guard::set_token_call_for_testing(null);
        parent::tearDown();
    }

    /**
     * Put a file into the current user's draft area.
     *
     * @param int    $draftitemid Draft area to write into.
     * @param string $filename    Name of the file.
     * @return void
     */
    private function add_draft_file(int $draftitemid, string $filename): void {
        global $USER;

        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea'  => 'draft',
            'itemid'    => $draftitemid,
            'filepath'  => '/',
            'filename'  => $filename,
        ], 'content of ' . $filename);
    }

    /**
     * Call one of the two functions as the composer does.
     *
     * @param string $function 'list' or 'delete'.
     * @param int    $draftitemid The draft area.
     * @param int    $ticketid    The reply's ticket, or 0.
     * @param string $filename    For delete, the file to remove.
     * @return array The cleaned return value.
     */
    private function call(string $function, int $draftitemid, int $ticketid, string $filename = 'a.txt'): array {
        if ($function === 'list') {
            return external_api::clean_returnvalue(
                list_draft_files::execute_returns(),
                list_draft_files::execute($draftitemid, $ticketid)
            );
        }
        return external_api::clean_returnvalue(
            delete_draft_file::execute_returns(),
            delete_draft_file::execute($draftitemid, $filename, '/', $ticketid)
        );
    }

    /**
     * Assert that both functions refuse with the one "no permission" answer.
     *
     * @param int $draftitemid The draft area.
     * @param int $ticketid    The reply's ticket, or 0.
     * @return void
     */
    private function assert_both_refused(int $draftitemid, int $ticketid): void {
        foreach (['list', 'delete'] as $function) {
            try {
                $this->call($function, $draftitemid, $ticketid);
                $this->fail("$function should have been refused.");
            } catch (\moodle_exception $e) {
                $this->assertSame('ajax_permission_denied', $e->errorcode, $function);
            }
        }
    }

    /**
     * Each way of calling: the reply composer of a ticket, and the New ticket composer.
     *
     * @return array<string, array{bool}>
     */
    public static function composer_provider(): array {
        return ['reply composer' => [true], 'new ticket composer' => [false]];
    }

    /**
     * The listing is what the draft holds, in the shape the chips are drawn from.
     *
     * @dataProvider composer_provider
     * @param bool $reply Whether to call for the reply composer of the ticket.
     */
    public function test_list_reports_the_draft(bool $reply): void {
        $draftitemid = file_get_unused_draft_itemid();
        $this->add_draft_file($draftitemid, 'report.pdf');
        $this->add_draft_file($draftitemid, 'screenshot.png');

        $files = $this->call('list', $draftitemid, $reply ? $this->ticketid : 0)['files'];

        $this->assertSame(['report.pdf', 'screenshot.png'], array_column($files, 'filename'));
        $this->assertSame('/', $files[0]['filepath']);
        $this->assertSame(strlen('content of report.pdf'), $files[0]['size']);
        $this->assertStringContainsString('/draftfile.php/', $files[0]['url']);
    }

    /**
     * Delete removes the named file and answers with what is left.
     *
     * @dataProvider composer_provider
     * @param bool $reply Whether to call for the reply composer of the ticket.
     */
    public function test_delete_removes_one_file_and_answers_with_the_rest(bool $reply): void {
        $draftitemid = file_get_unused_draft_itemid();
        $this->add_draft_file($draftitemid, 'keep.txt');
        $this->add_draft_file($draftitemid, 'drop.txt');

        $files = $this->call('delete', $draftitemid, $reply ? $this->ticketid : 0, 'drop.txt')['files'];

        $this->assertSame(['keep.txt'], array_column($files, 'filename'));
        $this->assertSame(['keep.txt'], array_column($this->call('list', $draftitemid, 0)['files'], 'filename'));
    }

    /**
     * A guest has no composer.
     */
    public function test_a_guest_is_refused(): void {
        $this->setGuestUser();
        // Core gives a guest no draft area, so the id is any number.
        $this->assert_both_refused(123456, 0);
    }

    /**
     * With attachments off for the site, there is no draft to read.
     */
    public function test_attachments_disabled_refuses(): void {
        set_config('attachments_enabled', 0, 'local_moodesk');
        $this->assert_both_refused(file_get_unused_draft_itemid(), $this->ticketid);
        $this->assert_both_refused(file_get_unused_draft_itemid(), 0);
    }

    /**
     * A ticket out of reach and one that does not exist get the same answer.
     */
    public function test_a_ticket_out_of_reach_or_missing_is_refused_alike(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $draftitemid = file_get_unused_draft_itemid();

        $this->assert_both_refused($draftitemid, $this->ticketid);
        $this->assert_both_refused($draftitemid, $this->ticketid + 1000);
    }

    /**
     * A closed ticket has no composer, so its draft is not reachable through it.
     */
    public function test_a_ticket_without_a_composer_is_refused(): void {
        global $DB;

        $DB->set_field('local_moodesk_ticket', 'status', ticket::STATUS_CLOSED, ['id' => $this->ticketid]);
        $this->assert_both_refused(file_get_unused_draft_itemid(), $this->ticketid);
    }

    /**
     * The New ticket composer needs :submit.
     */
    public function test_the_new_ticket_composer_needs_submit(): void {
        global $DB;

        $userrole = $DB->get_field('role', 'id', ['shortname' => 'user'], MUST_EXIST);
        assign_capability('local/moodesk:submit', CAP_PROHIBIT, $userrole, \context_system::instance(), true);

        $this->assert_both_refused(file_get_unused_draft_itemid(), 0);
    }

    /**
     * Another user's draft does not resolve: nothing to see, nothing to delete.
     */
    public function test_another_users_draft_is_out_of_reach(): void {
        $draftitemid = file_get_unused_draft_itemid();
        $this->add_draft_file($draftitemid, 'a.txt');

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertSame([], $this->call('list', $draftitemid, 0)['files']);
        $this->assertSame([], $this->call('delete', $draftitemid, 0, 'a.txt')['files']);

        $this->setUser($this->requester);
        $this->assertSame(['a.txt'], array_column($this->call('list', $draftitemid, 0)['files'], 'filename'));
    }

    /**
     * Neither can be called with a token: they are not an API.
     */
    public function test_both_refuse_a_token_call(): void {
        $draftitemid = file_get_unused_draft_itemid();
        $this->add_draft_file($draftitemid, 'a.txt');

        action_guard::set_token_call_for_testing(true);
        $this->assert_both_refused($draftitemid, $this->ticketid);

        action_guard::set_token_call_for_testing(null);
        $this->assertSame(['a.txt'], array_column($this->call('list', $draftitemid, 0)['files'], 'filename'));
    }
}

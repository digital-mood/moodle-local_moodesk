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

/**
 * Tests for local_moodesk_submit_reply.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_api;
use local_moodesk\domain\reply;
use local_moodesk\domain\ticket;

/**
 * Sending a reply or a note from the drawer's composer through the web service layer.
 *
 * The function receives the composer form serialised, as the drawer sends it, and
 * must save exactly what the page POST of the same form saves, and refuse what it
 * refuses.
 *
 * @covers \local_moodesk\external\submit_reply
 */
final class submit_reply_test extends \advanced_testcase {
    /** @var int A ticket raised by a requester, status open. */
    private int $ticketid;

    /** @var \stdClass The requester. */
    private \stdClass $requester;

    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();

        $categoryid = (int) $DB->insert_record('local_moodesk_category', (object) [
            'parentid' => null, 'name' => 'General', 'sortorder' => 0, 'visible' => 1,
            'timecreated' => time(), 'usermodified' => 0,
        ]);
        set_config('defaultcategoryid', $categoryid, 'local_moodesk');

        $this->requester = $this->getDataGenerator()->create_user();
        $this->ticketid = (int) $this->getDataGenerator()->get_plugin_generator('local_moodesk')
            ->create_ticket(['userid' => $this->requester->id, 'status' => ticket::STATUS_OPEN])->id;

        $this->setAdminUser();
        // The session key travels in the URL of core/ajax's request, which the
        // composer form checks; a test request has to carry it the same way.
        $_GET['sesskey'] = sesskey();
    }

    protected function tearDown(): void {
        action_guard::set_token_call_for_testing(null);
        unset($_GET['sesskey']);
        $_POST = [];
        parent::tearDown();
    }

    /**
     * The composer form as the drawer serialises it.
     *
     * @param array $fields Fields to set or override; a null value removes the field.
     * @return string URL-encoded, as jsonformdata.
     */
    private function form(array $fields = []): string {
        $form = array_merge([
            '_qf__local_moodesk_form_reply_form' => '1',
            'ticketid'      => (string) $this->ticketid,
            'replytype'     => (string) reply::TYPE_PUBLIC_REPLY,
            'submissionkey' => random_string(32),
            'message'       => 'The key was rotated this morning.',
        ], $fields);
        // An explicit separator: Moodle 4.5 sets arg_separator.output to "&amp;".
        return http_build_query(array_filter($form, static fn($v) => $v !== null), '', '&');
    }

    /**
     * Call the function as the drawer does.
     *
     * @param string   $jsonformdata
     * @param int|null $ticketid Defaults to the setup's ticket.
     * @return array The cleaned return value.
     */
    private function call(string $jsonformdata, ?int $ticketid = null): array {
        return external_api::clean_returnvalue(
            submit_reply::execute_returns(),
            submit_reply::execute($ticketid ?? $this->ticketid, $jsonformdata)
        );
    }

    /**
     * Call the function and return the error code it refused with.
     *
     * @param string   $jsonformdata
     * @param int|null $ticketid
     * @return string
     */
    private function refusal(string $jsonformdata, ?int $ticketid = null): string {
        try {
            $this->call($jsonformdata, $ticketid);
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        $this->fail('The send was accepted.');
    }

    /**
     * The replies of the ticket, newest last.
     *
     * @return \stdClass[]
     */
    private function replies(): array {
        global $DB;
        return array_values($DB->get_records('local_moodesk_reply', ['ticketid' => $this->ticketid], 'id ASC'));
    }

    /**
     * A user holding the given capabilities in the system context, and no others of mooDesk.
     *
     * @param string[] $capabilities
     * @return \stdClass
     */
    private function user_with(array $capabilities): \stdClass {
        $user   = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, \context_system::instance()->id);
        }
        role_assign($roleid, $user->id, \context_system::instance()->id);
        return $user;
    }

    public function test_a_public_reply_is_saved_and_confirmed(): void {
        $before = count($this->replies());

        $result = $this->call($this->form());

        $this->assertSame(reply::TYPE_PUBLIC_REPLY, $result['replytype']);
        $this->assertNotEmpty($result['message']);
        $replies = $this->replies();
        $this->assertCount($before + 1, $replies);
        $last = end($replies);
        $this->assertSame('The key was rotated this morning.', $last->message);
        $this->assertEquals(reply::TYPE_PUBLIC_REPLY, $last->type);
        $this->assertEquals(FORMAT_PLAIN, $last->messageformat);
    }

    public function test_an_internal_note_is_saved_as_a_note(): void {
        $result = $this->call($this->form(['replytype' => (string) reply::TYPE_INTERNAL_NOTE]));

        $this->assertSame(reply::TYPE_INTERNAL_NOTE, $result['replytype']);
        $replies = $this->replies();
        $this->assertEquals(reply::TYPE_INTERNAL_NOTE, end($replies)->type);
    }

    public function test_a_note_without_the_note_permission_goes_out_as_a_public_reply(): void {
        // As on the page: the toggle's value is a request, the permission decides.
        $this->setUser($this->user_with(['local/moodesk:viewall', 'local/moodesk:reply']));
        $_GET['sesskey'] = sesskey();

        $result = $this->call($this->form(['replytype' => (string) reply::TYPE_INTERNAL_NOTE]));

        $this->assertSame(reply::TYPE_PUBLIC_REPLY, $result['replytype']);
        $replies = $this->replies();
        $this->assertEquals(reply::TYPE_PUBLIC_REPLY, end($replies)->type);
    }

    public function test_the_draft_attachments_are_saved_with_the_reply(): void {
        global $USER;

        set_config('attachments_enabled', 1, 'local_moodesk');
        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea'  => 'draft',
            'itemid'    => $draftitemid,
            'filepath'  => '/',
            'filename'  => 'screenshot.txt',
        ], 'what the agent saw');

        $this->call($this->form(['attachments' => (string) $draftitemid]));

        $replies = $this->replies();
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_moodesk',
            'reply_attachment',
            (int) end($replies)->id,
            'filename',
            false
        );
        $this->assertSame(['screenshot.txt'], array_values(array_map(static fn($f) => $f->get_filename(), $files)));
    }

    public function test_a_message_array_is_refused_and_nothing_saved(): void {
        $before = count($this->replies());
        $form = $this->form(['message' => null]) . '&message%5B%5D=Split&message%5B%5D=message';

        try {
            $this->call($form);
            $this->fail('A message array was accepted.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringContainsString('message', $e->getMessage());
        }
        $this->assertCount($before, $this->replies());
    }

    public function test_an_empty_message_is_refused_and_nothing_saved(): void {
        $before = count($this->replies());

        $this->assertSame('detail_save_failed', $this->refusal($this->form(['message' => '   '])));
        $this->assertCount($before, $this->replies());
    }

    public function test_an_empty_form_is_refused(): void {
        $this->assertSame('detail_save_failed', $this->refusal(''));
    }

    public function test_a_ticket_out_of_reach_or_missing_is_refused_as_on_the_page(): void {
        $before = count($this->replies());

        // The check view.php makes, ticket_service::get_ticket(): a ticket that
        // does not exist is not found, one the user may not see is refused.
        $this->assertSame('ticketnotfound', $this->refusal($this->form(), $this->ticketid + 1000));

        $this->setUser($this->getDataGenerator()->create_user());
        $_GET['sesskey'] = sesskey();
        $this->assertSame('nopermissions', $this->refusal($this->form()));

        $this->assertCount($before, $this->replies());
    }

    public function test_a_closed_ticket_has_no_composer(): void {
        global $DB;

        $DB->set_field('local_moodesk_ticket', 'status', ticket::STATUS_CLOSED, ['id' => $this->ticketid]);
        $before = count($this->replies());

        $this->assertSame('ajax_permission_denied', $this->refusal($this->form()));
        $this->assertCount($before, $this->replies());
    }

    public function test_a_viewer_without_the_composer_is_refused(): void {
        // Sees every ticket, may neither reply nor add notes.
        $this->setUser($this->user_with(['local/moodesk:viewall']));
        $_GET['sesskey'] = sesskey();

        $this->assertSame('ajax_permission_denied', $this->refusal($this->form()));
    }

    public function test_a_missing_or_foreign_session_key_is_refused(): void {
        $before = count($this->replies());

        // Core's AJAX entry point refuses a request without one before the
        // function runs; the form's own check refuses it too.
        unset($_GET['sesskey']);
        $this->assertSame('missingparam', $this->refusal($this->form()));

        $_GET['sesskey'] = 'not-the-session-key';
        $this->assertSame('invalidsesskey', $this->refusal($this->form()));

        $this->assertCount($before, $this->replies());
    }

    public function test_a_token_call_is_refused_before_the_body(): void {
        $before = count($this->replies());
        action_guard::set_token_call_for_testing(true);

        $this->assertSame('ajax_permission_denied', $this->refusal($this->form()));
        $this->assertCount($before, $this->replies());
    }

    /**
     * The ticket's status as stored.
     *
     * @return int
     */
    private function ticket_status(): int {
        global $DB;
        return (int) $DB->get_field('local_moodesk_ticket', 'status', ['id' => $this->ticketid]);
    }

    public function test_send_and_set_pending_saves_the_reply_then_moves_the_ticket(): void {
        $before = count($this->replies());

        $result = $this->call($this->form(['setpending' => '1']));

        $this->assertCount($before + 1, $this->replies());
        $this->assertSame(ticket::STATUS_PENDING, $this->ticket_status());
        $this->assertSame(
            get_string('detail_toast_reply_sent_pending', 'local_moodesk', $this->ticketid),
            $result['message']
        );
    }

    public function test_a_plain_send_leaves_the_status_alone(): void {
        $this->call($this->form());

        $this->assertSame(ticket::STATUS_OPEN, $this->ticket_status());
    }

    public function test_set_pending_is_ignored_on_an_internal_note(): void {
        $this->call($this->form(['replytype' => (string) reply::TYPE_INTERNAL_NOTE, 'setpending' => '1']));

        $this->assertSame(ticket::STATUS_OPEN, $this->ticket_status());
    }

    public function test_set_pending_is_ignored_without_the_manage_permission(): void {
        $this->setUser($this->user_with(['local/moodesk:viewall', 'local/moodesk:reply']));
        $_GET['sesskey'] = sesskey();
        $before = count($this->replies());

        $this->call($this->form(['setpending' => '1']));

        // The reply still goes out; only the status change is refused.
        $this->assertCount($before + 1, $this->replies());
        $this->assertSame(ticket::STATUS_OPEN, $this->ticket_status());
    }
}

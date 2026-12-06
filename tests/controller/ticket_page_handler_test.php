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
 * Unit tests for the ticket detail's action bodies.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\controller;

use local_moodesk\domain\reply;
use local_moodesk\domain\ticket;
use local_moodesk\service\edition_service;
use local_moodesk\service\reply_service;
use local_moodesk\service\ticket_service;
use local_moodesk\util\ajax_error;

/**
 * Guards the half of the controller both mounts share.
 *
 * view.php wraps these in a redirect and the drawer's web service function in
 * its answer, so what they do — and what they refuse — has to be true before
 * either wrapper is involved. The drawer sends the same form the page posts,
 * which is why these tests build the fields the composer actually submits rather
 * than calling the services underneath it, by both of the ways they reach the
 * handler.
 *
 * @covers \local_moodesk\controller\ticket_page_handler
 */
final class ticket_page_handler_test extends \advanced_testcase {
    /** @var int Ticket under test. */
    private int $ticketid;

    /** @var \stdClass The user who raised it. */
    private \stdClass $requester;

    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();

        $categoryid = (int) ($DB->get_field('local_moodesk_category', 'id', ['visible' => 1], IGNORE_MULTIPLE) ?: 0);
        if (!$categoryid) {
            $categoryid = (int) $DB->insert_record('local_moodesk_category', (object) [
                'parentid'     => null,
                'name'         => 'General',
                'sortorder'    => 0,
                'visible'      => 1,
                'timecreated'  => time(),
                'usermodified' => 0,
            ]);
        }
        set_config('defaultcategoryid', $categoryid, 'local_moodesk');

        $this->requester = $this->getDataGenerator()->create_user();

        $data                = new \stdClass();
        $data->userid        = $this->requester->id;
        $data->subject       = 'Cannot access my course';
        $data->message       = 'Body.';
        $data->messageformat = FORMAT_PLAIN;

        $result         = ticket_service::create()->create_ticket($data, $this->requester->id);
        $this->ticketid = (int) $result['ticketid'];

        $this->resetDebugging();
    }

    protected function tearDown(): void {
        $_POST = [];
        unset($_GET['sesskey']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        edition_service::set_edition_for_testing(null);
        parent::tearDown();
    }

    /**
     * The composer's fields, exactly as a browser submits them.
     *
     * The hidden fields are moodleform's own: the form identifier it tracks
     * submissions with, the session key, and the type the reply toggle sets.
     *
     * @param mixed $message A string; an array to play a hand-built `message[]=`.
     * @param int   $type
     * @return array
     */
    private function composer_fields($message, int $type = reply::TYPE_PUBLIC_REPLY): array {
        return [
            '_qf__local_moodesk_form_reply_form' => '1',
            'sesskey'      => sesskey(),
            'ticketid'     => (string) $this->ticketid,
            'replytype'    => (string) $type,
            'message'      => $message,
            'submitbutton' => 'Send reply',
        ];
    }

    /**
     * Submit the composer by one of its two sources, as each endpoint does.
     *
     * 'post' is view.php: the fields are the request's POST. 'ajax' is the web
     * service function: the request has no POST body, the session key travels
     * in the URL, and the fields reach the handler parsed, as $ajaxformdata.
     *
     * @param string $source 'post' or 'ajax'.
     * @param mixed  $message
     * @param int    $type
     * @return array|null What submit_reply() returns.
     */
    private function submit(string $source, $message, int $type = reply::TYPE_PUBLIC_REPLY): ?array {
        $fields = $this->composer_fields($message, $type);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        if ($source === 'post') {
            $_POST = $fields;
            return $this->handler_for_admin()->submit_reply();
        }
        $_POST = [];
        $_GET['sesskey'] = sesskey();
        return $this->handler_for_admin()->submit_reply($fields);
    }

    /**
     * The two sources of the composer's fields.
     *
     * @return array
     */
    public static function source_provider(): array {
        return [
            'page POST'               => ['post'],
            'web service form data'   => ['ajax'],
        ];
    }

    /**
     * The handler as the endpoints build it, for an agent who can do everything.
     *
     * @return ticket_page_handler
     */
    private function handler_for_admin(): ticket_page_handler {
        return new ticket_page_handler(
            $this->ticketid,
            (int) get_admin()->id,
            ticket_service::create(),
            reply_service::create(),
            true,
            true
        );
    }

    /**
     * The bodies of the ticket's thread.
     *
     * @return string[]
     */
    private function thread_bodies(): array {
        $thread = reply_service::create()->get_thread($this->ticketid, (int) get_admin()->id);
        return array_column($thread, 'message');
    }

    /**
     * A public reply is saved and reported, from either source.
     *
     * @dataProvider source_provider
     * @param string $source
     */
    public function test_a_public_reply_is_saved_and_reported(string $source): void {
        $this->setAdminUser();

        $result = $this->submit($source, 'The key was rotated this morning.');

        $this->assertNotNull($result, 'The composer was refused by the form.');
        $this->assertSame(reply::TYPE_PUBLIC_REPLY, $result['replytype']);
        $this->assertNotEmpty($result['message']);
        $this->assertContains('The key was rotated this morning.', $this->thread_bodies());
    }

    /**
     * An internal note is saved as a note, from either source.
     *
     * @dataProvider source_provider
     * @param string $source
     */
    public function test_an_internal_note_is_saved_as_a_note(string $source): void {
        $this->setAdminUser();

        $result = $this->submit($source, 'Escalating to the enrolment team.', reply::TYPE_INTERNAL_NOTE);

        $this->assertNotNull($result);
        $this->assertSame(reply::TYPE_INTERNAL_NOTE, $result['replytype']);
    }

    /**
     * An empty message saves nothing, from either source.
     *
     * @dataProvider source_provider
     * @param string $source
     */
    public function test_an_empty_message_saves_nothing(string $source): void {
        $this->setAdminUser();
        $before = count($this->thread_bodies());

        $this->assertNull($this->submit($source, '   '));
        $this->assertCount($before, $this->thread_bodies());
    }

    /**
     * A message sent as an array is refused before the form, from either source.
     *
     * Not cast to the literal "Array" and saved: refused, and nothing written.
     *
     * @dataProvider source_provider
     * @param string $source
     */
    public function test_a_message_array_is_refused(string $source): void {
        $this->setAdminUser();
        $before = count($this->thread_bodies());

        try {
            $this->submit($source, ['Split', 'message']);
            $this->fail('A message array was accepted.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringContainsString('message', $e->getMessage());
        }
        $this->assertCount($before, $this->thread_bodies());
    }

    public function test_nothing_submitted_saves_nothing(): void {
        $this->setAdminUser();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = [];

        $this->assertNull($this->handler_for_admin()->submit_reply());
    }
}

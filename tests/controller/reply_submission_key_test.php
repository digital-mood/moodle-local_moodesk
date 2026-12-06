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
 * Tests for the composer's submission key.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\controller;

use local_moodesk\domain\reply;
use local_moodesk\domain\ticket;
use local_moodesk\service\reply_service;
use local_moodesk\service\ticket_service;

/**
 * One send of the composer saves one reply, however many times it arrives.
 *
 * The drawer sends the composer through a web service function and, when no
 * answer comes back, sends the same form again as the page POST. The server may
 * have saved the reply before the answer was lost, so the second arrival must be
 * recognised: the composer carries a key per render, and submit_reply() answers a
 * key it has seen with the reply it saved, without saving or notifying again.
 *
 * @covers \local_moodesk\controller\ticket_page_handler
 * @covers \local_moodesk\service\reply_service
 */
final class reply_submission_key_test extends \advanced_testcase {
    /** @var int Ticket under test. */
    private int $ticketid;

    /** @var \stdClass The user who raised it. */
    private \stdClass $requester;

    /** @var bool|null What the probe observer found: whether the key was recorded when the event ran. */
    private static ?bool $keyrecordedatevent = null;

    /** @var string The cache key the probe looks for. */
    private static string $probekey = '';

    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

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
        set_config('notify_requester_reply', 1, 'local_moodesk');

        $this->requester = $this->getDataGenerator()->create_user();

        $data                = new \stdClass();
        $data->userid        = $this->requester->id;
        $data->subject       = 'Cannot access my course';
        $data->message       = 'Body.';
        $data->messageformat = FORMAT_PLAIN;

        $result         = ticket_service::create()->create_ticket($data, $this->requester->id);
        $this->ticketid = (int) $result['ticketid'];

        self::$keyrecordedatevent = null;
        self::$probekey = '';
    }

    protected function tearDown(): void {
        $_POST = [];
        unset($_GET['sesskey']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        parent::tearDown();
    }

    /**
     * Send the composer once, by the page POST or by the web service function.
     *
     * @param string $source 'post' or 'ajax'.
     * @param string $key    The composer's submission key; '' for a form that has none.
     * @param string $message
     * @param int    $type
     * @return array|null What submit_reply() returns.
     */
    private function send(string $source, string $key, string $message, int $type = reply::TYPE_PUBLIC_REPLY): ?array {
        $fields = [
            '_qf__local_moodesk_form_reply_form' => '1',
            'sesskey'      => sesskey(),
            'ticketid'     => (string) $this->ticketid,
            'replytype'    => (string) $type,
            'message'      => $message,
            'submitbutton' => 'Send reply',
        ];
        if ($key !== '') {
            $fields['submissionkey'] = $key;
        }

        $handler = new ticket_page_handler(
            $this->ticketid,
            (int) get_admin()->id,
            ticket_service::create(),
            reply_service::create(),
            true,
            true
        );

        $_SERVER['REQUEST_METHOD'] = 'POST';
        if ($source === 'post') {
            $_POST = $fields;
            unset($_GET['sesskey']);
            return $handler->submit_reply();
        }
        $_POST = [];
        $_GET['sesskey'] = sesskey();
        return $handler->submit_reply($fields);
    }

    /**
     * How many replies and notes the ticket holds.
     *
     * @return int
     */
    private function reply_count(): int {
        global $DB;
        return $DB->count_records('local_moodesk_reply', ['ticketid' => $this->ticketid]);
    }

    /**
     * The two orders a send and its retry can arrive in.
     *
     * @return array
     */
    public static function order_provider(): array {
        return [
            'function, then the page POST' => ['ajax', 'post'],
            'page POST, then the function' => ['post', 'ajax'],
            'page POST twice'              => ['post', 'post'],
            'function twice'               => ['ajax', 'ajax'],
        ];
    }

    /**
     * The same key twice saves one reply, sends one notification, and answers the same.
     *
     * @dataProvider order_provider
     * @param string $first
     * @param string $second
     */
    public function test_a_repeated_send_saves_and_notifies_once(string $first, string $second): void {
        $before = $this->reply_count();
        $sink = $this->redirectMessages();

        $one = $this->send($first, 'k1', 'The key was rotated this morning.');
        $sentafterone = $sink->count();
        $two = $this->send($second, 'k1', 'The key was rotated this morning.');

        $this->assertNotNull($one);
        $this->assertSame($one, $two, 'The retry was not answered as the first send was.');
        $this->assertSame($before + 1, $this->reply_count());
        $this->assertGreaterThan(0, $sentafterone, 'The first send notified nobody: the test proves nothing.');
        $this->assertSame($sentafterone, $sink->count(), 'The retry sent another notification.');
        $sink->close();
    }

    /**
     * A note retried is a note once, and is answered as a note.
     */
    public function test_a_repeated_note_is_saved_once(): void {
        $before = $this->reply_count();

        $one = $this->send('ajax', 'n1', 'Escalating.', reply::TYPE_INTERNAL_NOTE);
        $two = $this->send('post', 'n1', 'Escalating.', reply::TYPE_INTERNAL_NOTE);

        $this->assertSame(reply::TYPE_INTERNAL_NOTE, $two['replytype']);
        $this->assertSame($one, $two);
        $this->assertSame($before + 1, $this->reply_count());
    }

    public function test_different_keys_save_two_replies(): void {
        $before = $this->reply_count();

        $this->send('ajax', 'k1', 'First.');
        $this->send('ajax', 'k2', 'Second.');

        $this->assertSame($before + 2, $this->reply_count());
    }

    public function test_a_form_without_a_key_saves_every_time(): void {
        $before = $this->reply_count();

        // A tab rendered before the key existed: saved as before, each time.
        $this->send('post', '', 'Same words.');
        $this->send('post', '', 'Same words.');

        $this->assertSame($before + 2, $this->reply_count());
    }

    public function test_the_key_belongs_to_its_ticket(): void {
        // A key seen on another ticket says nothing about this one.
        $cache = \cache::make('local_moodesk', 'reply_submission');
        $cache->set(($this->ticketid + 1000) . '_k1', ['replyid' => 1, 'replytype' => 1, 'message' => 'x']);
        $before = $this->reply_count();

        $this->send('ajax', 'k1', 'For this ticket.');

        $this->assertSame($before + 1, $this->reply_count());
    }

    /**
     * Probe observer: notes whether the key was already recorded, then kills the request.
     *
     * An \Error, not an \Exception: core's event manager catches exceptions thrown
     * by an observer and reports them as debugging, but lets an \Error through,
     * so this ends the send after the reply is saved, the way a fatal error or a
     * timeout in a notification would.
     *
     * @param \local_moodesk\event\ticket_replied $event
     */
    public static function probe(\local_moodesk\event\ticket_replied $event): void {
        $cache = \cache::make('local_moodesk', 'reply_submission');
        self::$keyrecordedatevent = $cache->get(self::$probekey) !== false;
        throw new \Error('Simulated failure after the reply was saved.');
    }

    /**
     * A failure after the save does not let a retry save the reply again.
     *
     * The key is recorded as soon as the reply is committed, before its events:
     * when ticket_replied reaches its observers the key is already there, and the
     * retry that follows the failure is answered without a second reply or a
     * second notification.
     */
    public function test_a_failure_after_the_save_does_not_let_a_retry_save_again(): void {
        \core\event\manager::phpunit_replace_observers([
            [
                'eventname' => '\local_moodesk\event\ticket_replied',
                'callback'  => '\local_moodesk\observer::ticket_replied',
                'priority'  => 200,
            ],
            [
                'eventname' => '\local_moodesk\event\ticket_replied',
                'callback'  => '\\' . self::class . '::probe',
                'priority'  => 100,
            ],
        ]);
        self::$probekey = $this->ticketid . '_k1';
        $before = $this->reply_count();
        $sink = $this->redirectMessages();

        try {
            $this->send('ajax', 'k1', 'Saved, then the request dies.');
            $this->fail('The simulated failure did not reach the caller.');
        } catch (\Error $e) {
            $this->assertSame('Simulated failure after the reply was saved.', $e->getMessage());
        }

        $this->assertTrue(self::$keyrecordedatevent, 'The key was not recorded before the event ran.');
        $this->assertSame($before + 1, $this->reply_count(), 'The reply was not saved before the failure.');
        $notified = $sink->count();
        $this->assertGreaterThan(0, $notified, 'The notification did not go before the failure.');

        // The browser never got an answer and sends the same form as a page POST.
        \core\event\manager::phpunit_replace_observers([
            [
                'eventname' => '\local_moodesk\event\ticket_replied',
                'callback'  => '\local_moodesk\observer::ticket_replied',
            ],
        ]);
        $retry = $this->send('post', 'k1', 'Saved, then the request dies.');

        $this->assertNotNull($retry);
        $this->assertSame(reply::TYPE_PUBLIC_REPLY, $retry['replytype']);
        $this->assertSame($before + 1, $this->reply_count(), 'The retry saved the reply a second time.');
        $this->assertSame($notified, $sink->count(), 'The retry notified again.');
        $sink->close();
    }

    /**
     * A send the service refused records nothing, so the corrected send is saved.
     */
    public function test_a_refused_send_does_not_record_the_key(): void {
        global $DB;

        $DB->set_field('local_moodesk_ticket', 'status', ticket::STATUS_CLOSED, ['id' => $this->ticketid]);
        $before = $this->reply_count();

        try {
            $this->send('ajax', 'k1', 'Too late.');
            $this->fail('A reply to a closed ticket was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('ticketclosed', $e->errorcode);
        }
        $this->assertSame($before, $this->reply_count());

        $DB->set_field('local_moodesk_ticket', 'status', ticket::STATUS_OPEN, ['id' => $this->ticketid]);
        $this->send('ajax', 'k1', 'Too late.');

        $this->assertSame($before + 1, $this->reply_count(), 'The key of a refused send blocked the next one.');
    }
}

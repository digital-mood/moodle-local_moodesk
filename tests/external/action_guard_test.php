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
 * Tests for action_guard.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use local_moodesk\domain\incident;
use local_moodesk\service\incident_service;

/**
 * The frame of the UI's web service functions: token calls refused, failure detail kept on the server.
 *
 * @covers \local_moodesk\external\action_guard
 */
final class action_guard_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        incident_service::reset_deferred_for_testing();
        $this->setAdminUser();
    }

    protected function tearDown(): void {
        action_guard::set_token_call_for_testing(null);
        incident_service::reset_deferred_for_testing();
        parent::tearDown();
    }

    /**
     * Through the session, the body runs and its result comes back unchanged.
     */
    public function test_the_body_runs_and_its_result_is_returned(): void {
        $this->assertSame(['key' => 'mine'], action_guard::run('save_filter_view', fn() => ['key' => 'mine']));
    }

    /**
     * A refusal written to be read passes through as it is, and is not an incident.
     */
    public function test_a_moodle_exception_passes_unchanged_and_is_not_recorded(): void {
        global $DB;

        $thrown = new \required_capability_exception(\context_system::instance(), 'local/moodesk:viewall', 'nopermissions', '');
        try {
            action_guard::run('save_filter_view', function () use ($thrown) {
                throw $thrown;
            });
            $this->fail('The exception should have passed through.');
        } catch (\moodle_exception $e) {
            $this->assertSame($thrown, $e);
        }

        incident_service::flush_deferred();
        $this->assertSame(0, $DB->count_records('local_moodesk_incident'));
    }

    /**
     * Anything else reaches the browser as one generic message, and its detail becomes an incident.
     */
    public function test_an_unexpected_throwable_is_generic_and_recorded(): void {
        global $DB;

        $detail = 'SQLSTATE[42S02]: Base table not found in /var/www/secret/lib.php';
        try {
            action_guard::run('list_draft_files', function () use ($detail) {
                throw new \RuntimeException($detail);
            });
            $this->fail('An exception should have been thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('ajax_unexpected_error', $e->errorcode);
            $this->assertSame('local_moodesk', $e->module);
            $this->assertStringNotContainsString('42S02', $e->getMessage());
            $this->assertStringNotContainsString('/var/www', $e->getMessage());
            $this->assertNull($e->debuginfo);
        }

        incident_service::flush_deferred();
        $row = $DB->get_record('local_moodesk_incident', ['code' => 'external.list_draft_files.unexpected']);
        $this->assertNotEmpty($row);
        $this->assertSame(incident::SOURCE_UI, $row->source);
        $this->assertSame(incident::SEVERITY_ERROR, $row->severity);
        $this->assertStringContainsString('RuntimeException', $row->message);
        $this->assertStringContainsString($detail, $row->message);
    }

    /**
     * A coding or a database error is a moodle_exception, but not one written for the user.
     *
     * @return array<string, array{\Closure, string}>
     */
    public static function fault_provider(): array {
        return [
            'coding_exception' => [fn() => new \coding_exception('Unknown ticket status: 99 in ticket_service'), 'ticket_service'],
            'dml_write_exception' => [
                fn() => new \dml_write_exception('Duplicate entry', 'INSERT INTO {local_moodesk_ticket} (x) VALUES (?)', [1]),
                'local_moodesk_ticket',
            ],
        ];
    }

    /**
     * Such an error reaches the browser as the generic message, and its detail becomes an incident.
     *
     * @dataProvider fault_provider
     * @param \Closure $make   Builds the fault.
     * @param string   $detail Text of the fault that must stay on the server.
     */
    public function test_a_coding_or_database_error_is_generic_and_recorded(\Closure $make, string $detail): void {
        global $DB;

        $fault = $make();

        try {
            action_guard::run('set_ticket_status', function () use ($fault) {
                throw $fault;
            });
            $this->fail('An exception should have been thrown.');
        } catch (\moodle_exception $e) {
            $this->assertNotSame($fault, $e);
            $this->assertSame('ajax_unexpected_error', $e->errorcode);
            $this->assertStringNotContainsString($detail, $e->getMessage());
            $this->assertNull($e->debuginfo);
        }

        incident_service::flush_deferred();
        $row = $DB->get_record('local_moodesk_incident', ['code' => 'external.set_ticket_status.unexpected']);
        $this->assertNotEmpty($row);
        $this->assertStringContainsString(get_class($fault), $row->message);
    }

    /**
     * A parameter refusal, the one validate_parameters() raises, still passes unchanged.
     */
    public function test_an_invalid_parameter_passes_unchanged(): void {
        $thrown = new \invalid_parameter_exception('Missing required key in single structure: assigneeid');
        try {
            action_guard::run('set_ticket_assignee', function () use ($thrown) {
                throw $thrown;
            });
            $this->fail('The exception should have passed through.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertSame($thrown, $e);
        }
    }

    /**
     * Through the web service server, nothing runs: these functions are not an API.
     */
    public function test_a_token_call_is_refused_before_the_body_runs(): void {
        action_guard::set_token_call_for_testing(true);
        $ran = false;

        try {
            action_guard::run('save_filter_view', function () use (&$ran) {
                $ran = true;
            });
            $this->fail('A token call should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('ajax_permission_denied', $e->errorcode);
        }
        $this->assertFalse($ran);
    }
}

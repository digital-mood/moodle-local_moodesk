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
 * Tests for failure_policy.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use local_moodesk\domain\incident;
use local_moodesk\service\incident_service;

/**
 * Which failures the browser may read, and what is kept on the server (audit H7).
 *
 * @covers \local_moodesk\external\failure_policy
 */
final class failure_policy_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        incident_service::reset_deferred_for_testing();
        $this->setAdminUser();
    }

    protected function tearDown(): void {
        incident_service::reset_deferred_for_testing();
        parent::tearDown();
    }

    /**
     * The moodle_exception families that report a fault, not a decision.
     *
     * @return array<string, array{\Closure}>
     */
    public static function fault_provider(): array {
        return [
            'coding_exception, hint in its message' => [
                fn() => new \coding_exception('reply_token key id 7 is not above the 2.x keys'),
            ],
            'dml_read_exception, SQL in its debug info' => [
                fn() => new \dml_read_exception('Table mdl_secret doesn\'t exist', 'SELECT * FROM {secret} WHERE id = ?', [1]),
            ],
            'dml_missing_record_exception, table name' => [
                fn() => new \dml_missing_record_exception(
                    'local_moodesk_ticket',
                    'SELECT * FROM {local_moodesk_ticket} WHERE id = ?',
                    [9]
                ),
            ],
            'any other throwable' => [fn() => new \RuntimeException('SQLSTATE[42S02] in /var/www/secret/lib.php')],
        ];
    }

    /**
     * A coding or database error is a moodle_exception, but not one written for the user.
     *
     * @dataProvider fault_provider
     * @param \Closure $make Builds the fault.
     */
    public function test_a_fault_is_unexpected(\Closure $make): void {
        $this->assertFalse(failure_policy::is_expected($make()));
    }

    /**
     * The refusals written for the user, each with the check that raises it.
     *
     * @return array<string, array{\Closure}>
     */
    public static function refusal_provider(): array {
        return [
            'capability' => [
                fn() => new \required_capability_exception(
                    \context_system::instance(),
                    'local/moodesk:manage',
                    'nopermissions',
                    ''
                ),
            ],
            'parameter' => [fn() => new \invalid_parameter_exception('Invalid status value: 99')],
            'login' => [fn() => new \require_login_exception('Sessions expired')],
            'plugin rule' => [fn() => new \moodle_exception('ticketnotfound', 'local_moodesk')],
        ];
    }

    /**
     * A refusal written for the user is expected: its message is shown as it is.
     *
     * @dataProvider refusal_provider
     * @param \Closure $make Builds the refusal.
     */
    public function test_a_refusal_written_for_the_user_is_expected(\Closure $make): void {
        $this->assertTrue(failure_policy::is_expected($make()));
    }

    /**
     * An unexpected failure becomes an incident with its class and detail.
     */
    public function test_an_unexpected_failure_is_recorded(): void {
        global $DB;

        $detail = 'SQLSTATE[42S02]: Base table not found in /var/www/secret/lib.php';
        failure_policy::record_unexpected(new \RuntimeException($detail), 'save_filter_view');

        incident_service::flush_deferred();
        $row = $DB->get_record('local_moodesk_incident', ['code' => 'external.save_filter_view.unexpected']);
        $this->assertNotEmpty($row);
        $this->assertSame(incident::SOURCE_UI, $row->source);
        $this->assertSame(incident::SEVERITY_ERROR, $row->severity);
        $this->assertStringContainsString('RuntimeException', $row->message);
        $this->assertStringContainsString($detail, $row->message);
    }

    /**
     * The function name is sanitised into the incident code, never trusted.
     */
    public function test_the_function_is_sanitised_in_the_code(): void {
        global $DB;

        failure_policy::record_unexpected(new \TypeError('boom'), 'Weird Action/../x');
        incident_service::flush_deferred();

        $this->assertTrue($DB->record_exists('local_moodesk_incident', ['code' => 'external.weird_action____x.unexpected']));
    }
}

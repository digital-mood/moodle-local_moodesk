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
 * Tests for the functions behind the ticket rail.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_api;
use local_moodesk\domain\ticket;

/**
 * Changing status, priority, assignee, department and category through the web service layer.
 *
 * @covers \local_moodesk\external\ticket_property_base
 * @covers \local_moodesk\external\set_ticket_status
 * @covers \local_moodesk\external\set_ticket_priority
 * @covers \local_moodesk\external\set_ticket_assignee
 * @covers \local_moodesk\external\set_ticket_department
 * @covers \local_moodesk\external\set_ticket_category
 */
final class rail_property_functions_test extends \advanced_testcase {
    /** @var int A ticket raised by a requester, status open. */
    private int $ticketid;

    /** @var int The category tickets are created in. */
    private int $categoryid;

    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();

        $this->categoryid = $this->create_category('General');
        set_config('defaultcategoryid', $this->categoryid, 'local_moodesk');

        $requester = $this->getDataGenerator()->create_user();
        $this->ticketid = (int) $this->getDataGenerator()->get_plugin_generator('local_moodesk')
            ->create_ticket(['userid' => $requester->id, 'status' => ticket::STATUS_OPEN])->id;

        $this->setAdminUser();
    }

    protected function tearDown(): void {
        action_guard::set_token_call_for_testing(null);
        parent::tearDown();
    }

    /**
     * Create a category.
     *
     * @param string $name
     * @return int Its id.
     */
    private function create_category(string $name): int {
        global $DB;
        return (int) $DB->insert_record('local_moodesk_category', (object) [
            'parentid' => null, 'name' => $name, 'sortorder' => 0, 'visible' => 1,
            'timecreated' => time(), 'usermodified' => 0,
        ]);
    }

    /**
     * Create an active department.
     *
     * @param string $name
     * @return int Its id.
     */
    private function create_department(string $name): int {
        global $DB;
        return (int) $DB->insert_record('local_moodesk_department', (object) [
            'name' => $name, 'description' => '', 'isactive' => 1,
            'timecreated' => time(), 'timemodified' => time(), 'usermodified' => 0,
        ]);
    }

    /**
     * Create a user holding local/moodesk:agent in the system context.
     *
     * @return \stdClass
     */
    private function create_agent(): \stdClass {
        $agent  = $this->getDataGenerator()->create_user(['firstname' => 'Ada', 'lastname' => 'Agent']);
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/moodesk:agent', CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $agent->id, \context_system::instance()->id);
        return $agent;
    }

    /**
     * The ticket's row as stored.
     *
     * @return \stdClass
     */
    private function stored(): \stdClass {
        global $DB;
        return $DB->get_record('local_moodesk_ticket', ['id' => $this->ticketid], '*', MUST_EXIST);
    }

    /**
     * Each function, the property it takes, and a value it accepts for the setup's ticket.
     *
     * @return array<string, array{string, string}>
     */
    public static function function_provider(): array {
        return [
            'status'     => ['set_ticket_status', 'newstatus'],
            'priority'   => ['set_ticket_priority', 'newpriority'],
            'assignee'   => ['set_ticket_assignee', 'assigneeid'],
            'department' => ['set_ticket_department', 'departmentid'],
            'category'   => ['set_ticket_category', 'categoryid'],
        ];
    }

    /**
     * A value each property accepts on the setup's ticket.
     *
     * @param string $param
     * @return int
     */
    private function accepted_value(string $param): int {
        return match ($param) {
            'newstatus'    => ticket::STATUS_INPROGRESS,
            'newpriority'  => ticket::PRIORITY_HIGH,
            'assigneeid'   => (int) $this->create_agent()->id,
            'departmentid' => $this->create_department('Support'),
            'categoryid'   => $this->create_category('Billing'),
        };
    }

    /**
     * Call one of the functions directly, as core does once the parameters are validated.
     *
     * @param string $function Short class name.
     * @param int    $ticketid
     * @param int    $value
     * @return array The cleaned return value.
     */
    private function call(string $function, int $ticketid, int $value): array {
        $class = '\\local_moodesk\\external\\' . $function;
        return external_api::clean_returnvalue($class::execute_returns(), $class::execute($ticketid, $value));
    }

    public function test_status_moves_and_returns_the_transitions_from_the_new_state(): void {
        $result = $this->call('set_ticket_status', $this->ticketid, ticket::STATUS_PENDING);

        $labels = ticket::status_labels();
        $this->assertSame(ticket::STATUS_PENDING, $result['newstatus']);
        $this->assertSame((string) $labels[ticket::STATUS_PENDING], $result['statuslabel']);
        $this->assertSame(
            ticket::VALID_TRANSITIONS[ticket::STATUS_PENDING],
            array_column($result['transitions'], 'value')
        );
        foreach ($result['transitions'] as $transition) {
            $this->assertSame((string) $labels[$transition['value']], $transition['label']);
        }
        $this->assertSame(ticket::STATUS_PENDING, (int) $this->stored()->status);
    }

    public function test_status_refuses_a_transition_the_state_does_not_allow(): void {
        $this->call('set_ticket_status', $this->ticketid, ticket::STATUS_CLOSED);

        try {
            $this->call('set_ticket_status', $this->ticketid, ticket::STATUS_PENDING);
            $this->fail('A closed ticket cannot go back to pending.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidstatustransition', $e->errorcode);
        }
        $this->assertSame(ticket::STATUS_CLOSED, (int) $this->stored()->status);
    }

    public function test_status_refuses_a_value_that_is_not_a_status(): void {
        $this->expectException(\invalid_parameter_exception::class);
        $this->call('set_ticket_status', $this->ticketid, 99);
    }

    public function test_priority_changes_and_returns_its_label(): void {
        $result = $this->call('set_ticket_priority', $this->ticketid, ticket::PRIORITY_URGENT);

        $this->assertSame(ticket::PRIORITY_URGENT, $result['newpriority']);
        $this->assertSame((string) ticket::priority_labels()[ticket::PRIORITY_URGENT], $result['prioritylabel']);
        $this->assertSame(ticket::PRIORITY_URGENT, (int) $this->stored()->priority);
    }

    public function test_priority_refuses_a_value_out_of_range(): void {
        $before = (int) $this->stored()->priority;
        try {
            $this->call('set_ticket_priority', $this->ticketid, 99);
            $this->fail('99 is not a priority.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertSame($before, (int) $this->stored()->priority);
        }
    }

    public function test_assignee_assigns_and_an_explicit_zero_unassigns(): void {
        $agent = $this->create_agent();

        $result = $this->call('set_ticket_assignee', $this->ticketid, (int) $agent->id);
        $this->assertSame((int) $agent->id, $result['assigneeid']);
        $this->assertSame(fullname($agent), $result['assigneename']);
        $this->assertSame((int) $agent->id, (int) $this->stored()->assigneeid);

        $result = $this->call('set_ticket_assignee', $this->ticketid, 0);
        $this->assertNull($result['assigneeid']);
        $this->assertSame(get_string('unassigned', 'local_moodesk'), $result['assigneename']);
        $this->assertNull($this->stored()->assigneeid);
    }

    public function test_assignee_refuses_a_user_who_is_not_an_agent(): void {
        $user = $this->getDataGenerator()->create_user();
        try {
            $this->call('set_ticket_assignee', $this->ticketid, (int) $user->id);
            $this->fail('Only an agent can be assigned.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidassignee', $e->errorcode);
        }
        $this->assertNull($this->stored()->assigneeid);
    }

    public function test_department_moves_and_an_explicit_zero_clears_it(): void {
        $departmentid = $this->create_department('Support <b>desk</b>');

        $result = $this->call('set_ticket_department', $this->ticketid, $departmentid);
        $this->assertSame($departmentid, $result['departmentid']);
        $this->assertSame(format_string('Support <b>desk</b>'), $result['departmentname']);
        $this->assertSame($departmentid, (int) $this->stored()->departmentid);

        $result = $this->call('set_ticket_department', $this->ticketid, 0);
        $this->assertNull($result['departmentid']);
        $this->assertSame('', $result['departmentname']);
        $this->assertNull($this->stored()->departmentid);
    }

    public function test_department_refuses_one_that_does_not_exist(): void {
        try {
            $this->call('set_ticket_department', $this->ticketid, 987654);
            $this->fail('An unknown department should be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('departmentnotfound', $e->errorcode);
        }
        $this->assertNull($this->stored()->departmentid);
    }

    public function test_category_moves_and_returns_its_name(): void {
        $categoryid = $this->create_category('Billing');

        $result = $this->call('set_ticket_category', $this->ticketid, $categoryid);
        $this->assertSame($categoryid, $result['categoryid']);
        $this->assertSame('Billing', $result['categoryname']);
        $this->assertSame($categoryid, (int) $this->stored()->categoryid);
    }

    public function test_category_refuses_one_that_does_not_exist(): void {
        try {
            $this->call('set_ticket_category', $this->ticketid, 987654);
            $this->fail('An unknown category should be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidcategory', $e->errorcode);
        }
        $this->assertSame($this->categoryid, (int) $this->stored()->categoryid);
    }

    public function test_category_refuses_zero(): void {
        $this->expectException(\invalid_parameter_exception::class);
        $this->call('set_ticket_category', $this->ticketid, 0);
    }

    /**
     * Without local/moodesk:manage nothing changes.
     *
     * @dataProvider function_provider
     * @param string $function
     * @param string $param
     */
    public function test_without_manage_it_is_refused(string $function, string $param): void {
        $value = $this->accepted_value($param);
        $before = $this->stored();
        $this->setUser($this->getDataGenerator()->create_user());

        try {
            $this->call($function, $this->ticketid, $value);
            $this->fail('A user without :manage should be refused.');
        } catch (\required_capability_exception $e) {
            $this->assertSame(get_capability_string('local/moodesk:manage'), $e->a);
        }
        $this->assertEquals($before, $this->stored());
    }

    /**
     * A ticket that does not exist is refused with the reach check's own answer.
     *
     * @dataProvider function_provider
     * @param string $function
     * @param string $param
     */
    public function test_a_ticket_that_does_not_exist_is_refused(string $function, string $param): void {
        $value = $this->accepted_value($param);
        try {
            $this->call($function, $this->ticketid + 1000, $value);
            $this->fail('An unknown ticket should be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('ticketnotfound', $e->errorcode);
        }
    }

    /**
     * Through the web service server, nothing runs.
     *
     * @dataProvider function_provider
     * @param string $function
     * @param string $param
     */
    public function test_a_token_call_is_refused(string $function, string $param): void {
        $value = $this->accepted_value($param);
        $before = $this->stored();
        action_guard::set_token_call_for_testing(true);

        try {
            $this->call($function, $this->ticketid, $value);
            $this->fail('A token call should have been refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('ajax_permission_denied', $e->errorcode);
        }
        $this->assertEquals($before, $this->stored());
    }

    /**
     * The value is required: a call that leaves it out fails validation and changes nothing.
     *
     * Through core's own entry point, which validates the parameters before execute()
     * runs. For the assignee and the department this is what keeps an omitted value
     * from unassigning or clearing: "none" has to be sent as an explicit 0.
     *
     * @dataProvider function_provider
     * @param string $function
     * @param string $param
     */
    public function test_leaving_the_value_out_fails_validation(string $function, string $param): void {
        $agent = $this->create_agent();
        $departmentid = $this->create_department('Support');
        $this->call('set_ticket_assignee', $this->ticketid, (int) $agent->id);
        $this->call('set_ticket_department', $this->ticketid, $departmentid);
        $before = $this->stored();

        // A write function checks the sesskey before anything else, as it does for the browser.
        $_POST['sesskey'] = sesskey();
        $response = external_api::call_external_function('local_moodesk_' . $function, ['ticketid' => $this->ticketid], true);

        $this->assertTrue($response['error']);
        $this->assertSame('invalidparameter', $response['exception']->errorcode, $response['exception']->message);
        $this->assertStringContainsString($param, $response['exception']->debuginfo ?? $response['exception']->message);
        $this->assertEquals($before, $this->stored());

        // The same call with the value goes through: the refusal was the missing value, nothing
        // else. For the assignee and the department the value is the explicit 0, which clears what
        // leaving it out did not.
        $explicitnone = in_array($param, ['assigneeid', 'departmentid'], true);
        $response = external_api::call_external_function(
            'local_moodesk_' . $function,
            ['ticketid' => $this->ticketid, $param => $explicitnone ? 0 : $this->accepted_value($param)],
            true
        );
        $this->assertFalse($response['error'], $response['exception']->message ?? '');
        if ($explicitnone) {
            $this->assertNull($this->stored()->$param);
        }
    }
}

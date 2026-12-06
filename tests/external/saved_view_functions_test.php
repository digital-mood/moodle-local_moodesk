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
 * Tests for the saved view functions.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_api;
use local_moodesk\service\saved_view_service;

/**
 * Saving and deleting saved views through the web service layer.
 *
 * @covers \local_moodesk\external\save_filter_view
 * @covers \local_moodesk\external\delete_filter_view
 */
final class saved_view_functions_test extends \advanced_testcase {
    /** @var \stdClass An agent: may work the queue. */
    private \stdClass $agent;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->agent = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/moodesk:viewall', CAP_ALLOW, $roleid, \context_system::instance());
        role_assign($roleid, $this->agent->id, \context_system::instance());
        $this->setUser($this->agent);
    }

    protected function tearDown(): void {
        action_guard::set_token_call_for_testing(null);
        parent::tearDown();
    }

    /**
     * Save, as the filter bar sends it: the view is stored for the agent, under the key returned.
     */
    public function test_save_stores_the_view_and_returns_its_key(): void {
        $result = save_filter_view::execute('My urgent', json_encode(['priority' => '4', 'status[]' => ['1']]));
        $result = external_api::clean_returnvalue(save_filter_view::execute_returns(), $result);

        $this->assertSame('my_urgent', $result['key']);
        $views = saved_view_service::all_for((int) $this->agent->id);
        $this->assertCount(1, $views);
        $this->assertSame('My urgent', $views[0]['name']);
        $this->assertSame('my_urgent', $views[0]['key']);
    }

    /**
     * Parameters that are not a JSON object are refused with the message the browser shows today.
     */
    public function test_save_refuses_params_that_are_not_an_object(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('ajax_invalid_json', 'local_moodesk'));
        save_filter_view::execute('Broken', 'not json');
    }

    /**
     * Delete removes the view, returns its key, and leaves the agent's other views alone.
     */
    public function test_delete_removes_only_that_view(): void {
        $keep = saved_view_service::save((int) $this->agent->id, 'Keep', ['status[]' => ['1']]);
        $drop = saved_view_service::save((int) $this->agent->id, 'Drop', ['status[]' => ['2']]);

        $result = delete_filter_view::execute($drop);
        $result = external_api::clean_returnvalue(delete_filter_view::execute_returns(), $result);

        $this->assertSame($drop, $result['key']);
        $this->assertSame([$keep], array_column(saved_view_service::all_for((int) $this->agent->id), 'key'));
    }

    /**
     * Without :viewall neither function runs.
     */
    public function test_both_need_viewall(): void {
        $this->setUser($this->getDataGenerator()->create_user());

        try {
            save_filter_view::execute('Mine', '{}');
            $this->fail('save_filter_view should need :viewall.');
        } catch (\required_capability_exception $e) {
            $this->assertSame(get_capability_string('local/moodesk:viewall'), $e->a);
        }

        $this->expectException(\required_capability_exception::class);
        delete_filter_view::execute('mine');
    }

    /**
     * Neither can be called with a token: they are not an API.
     */
    public function test_both_refuse_a_token_call(): void {
        action_guard::set_token_call_for_testing(true);

        foreach ([fn() => save_filter_view::execute('Mine', '{}'), fn() => delete_filter_view::execute('mine')] as $call) {
            try {
                $call();
                $this->fail('A token call should have been refused.');
            } catch (\moodle_exception $e) {
                $this->assertSame('ajax_permission_denied', $e->errorcode);
            }
        }
        $this->assertSame([], saved_view_service::all_for((int) $this->agent->id));
    }
}

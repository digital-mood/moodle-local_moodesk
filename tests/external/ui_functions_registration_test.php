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
 * Tests for how the UI's web service functions are declared.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_api;

/**
 * The functions that replaced actions of ajax.php: registered, callable over AJAX, in no service.
 *
 * @coversNothing
 */
final class ui_functions_registration_test extends \advanced_testcase {
    /**
     * Each function, its class and its type.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function function_provider(): array {
        return [
            'save view'   => ['local_moodesk_save_filter_view', save_filter_view::class, 'write'],
            'delete view' => ['local_moodesk_delete_filter_view', delete_filter_view::class, 'write'],
            'list draft'  => ['local_moodesk_list_draft_files', list_draft_files::class, 'read'],
            'delete file' => ['local_moodesk_delete_draft_file', delete_draft_file::class, 'write'],
            'set status'     => ['local_moodesk_set_ticket_status', set_ticket_status::class, 'write'],
            'set priority'   => ['local_moodesk_set_ticket_priority', set_ticket_priority::class, 'write'],
            'set assignee'   => ['local_moodesk_set_ticket_assignee', set_ticket_assignee::class, 'write'],
            'set department' => ['local_moodesk_set_ticket_department', set_ticket_department::class, 'write'],
            'set category'   => ['local_moodesk_set_ticket_category', set_ticket_category::class, 'write'],
            'submit reply'   => ['local_moodesk_submit_reply', submit_reply::class, 'write'],
        ];
    }

    /**
     * Registered by the install, callable through core/ajax with a session, and in no service.
     *
     * @dataProvider function_provider
     * @param string $name      The function.
     * @param string $classname Its class.
     * @param string $type      read or write.
     */
    public function test_registered_for_ajax_and_in_no_service(string $name, string $classname, string $type): void {
        global $DB;

        $this->assertTrue($DB->record_exists('external_functions', ['name' => $name, 'component' => 'local_moodesk']));

        $info = external_api::external_function_info($name);
        $this->assertSame(ltrim($classname, '\\'), ltrim($info->classname, '\\'));
        $this->assertSame($type, $info->type);
        $this->assertTrue($info->allowed_from_ajax);
        $this->assertTrue($info->loginrequired);

        $this->assertFalse($DB->record_exists('external_services_functions', ['functionname' => $name]));
    }
}

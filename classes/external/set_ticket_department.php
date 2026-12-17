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
 * Move a ticket to a department, or out of any, from its rail.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Move a ticket to a department, or out of any, from its rail.
 *
 * Called from the ticket rail (sidebar_actions.js); see ticket_property_base for the
 * checks every rail function makes.
 */
class set_ticket_department extends ticket_property_base {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'ticketid' => new external_value(PARAM_INT, 'The ticket'),
            'departmentid' => new external_value(PARAM_INT, 'The department, or 0 for none'),
        ]);
    }

    /**
     * Change the property.
     *
     * @param int $ticketid The ticket.
     * @param int $departmentid The department, or 0 for none.
     * @return array{departmentid: ?int, departmentname: string}
     */
    public static function execute(int $ticketid, int $departmentid): array {
        $p = self::validate_parameters(self::execute_parameters(), ['ticketid' => $ticketid, 'departmentid' => $departmentid]);

        return self::change('set_ticket_department', $p, static function ($service, int $ticketid, int $userid) use ($p): array {
            global $DB;

            // Required, with no default: an explicit 0 means none, and a call that
            // leaves the department out fails validation instead of clearing it.
            $departmentid = $p['departmentid'] ?: null;
            $service->set_department($ticketid, $departmentid, $userid);

            $name = '';
            if ($departmentid) {
                $name = $DB->get_field('local_moodesk_department', 'name', ['id' => $departmentid]) ?: '';
            }
            return ['departmentid' => $departmentid, 'departmentname' => format_string($name, true, ['escape' => false])];
        });
    }

    /**
     * Return definition for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'departmentid'   => new external_value(PARAM_INT, 'The department, or null', VALUE_REQUIRED, null, NULL_ALLOWED),
            'departmentname' => new external_value(PARAM_TEXT, 'Its name, or empty'),
        ]);
    }
}

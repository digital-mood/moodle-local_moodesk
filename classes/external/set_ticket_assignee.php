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
 * Assign a ticket to an agent, or unassign it, from its rail.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_moodesk\util\user_fields;

/**
 * Assign a ticket to an agent, or unassign it, from its rail.
 *
 * Called from the ticket rail (sidebar_actions.js); see ticket_property_base for the
 * checks every rail function makes.
 */
class set_ticket_assignee extends ticket_property_base {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'ticketid' => new external_value(PARAM_INT, 'The ticket'),
            'assigneeid' => new external_value(PARAM_INT, 'The agent to assign, or 0 to unassign'),
        ]);
    }

    /**
     * Change the property.
     *
     * @param int $ticketid The ticket.
     * @param int $assigneeid The agent to assign, or 0 to unassign.
     * @return array{assigneeid: ?int, assigneename: string}
     */
    public static function execute(int $ticketid, int $assigneeid): array {
        $p = self::validate_parameters(self::execute_parameters(), ['ticketid' => $ticketid, 'assigneeid' => $assigneeid]);

        return self::change('set_ticket_assignee', $p, static function ($service, int $ticketid, int $userid) use ($p): array {
            global $DB;

            // Required, with no default: an explicit 0 unassigns, and a call that
            // leaves the agent out fails validation instead of unassigning.
            $assigneeid = $p['assigneeid'] ?: null;
            $service->assign($ticketid, $assigneeid, $userid);

            $name = get_string('unassigned', 'local_moodesk');
            if ($assigneeid) {
                $agent = $DB->get_record('user', ['id' => $assigneeid], user_fields::for_fullname());
                if ($agent) {
                    $name = fullname($agent);
                }
            }
            return ['assigneeid' => $assigneeid, 'assigneename' => $name];
        });
    }

    /**
     * Return definition for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'assigneeid'   => new external_value(PARAM_INT, 'The assigned agent, or null', VALUE_REQUIRED, null, NULL_ALLOWED),
            'assigneename' => new external_value(PARAM_TEXT, 'Their full name, or the label for unassigned'),
        ]);
    }
}

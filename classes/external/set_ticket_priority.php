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
 * Change the priority of a ticket from its rail.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_moodesk\domain\ticket;
use local_moodesk\validator\ticket_action_validator;

/**
 * Change the priority of a ticket from its rail.
 *
 * Called from the ticket rail (sidebar_actions.js); see ticket_property_base for the
 * checks every rail function makes.
 */
class set_ticket_priority extends ticket_property_base {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'ticketid' => new external_value(PARAM_INT, 'The ticket'),
            'newpriority' => new external_value(PARAM_INT, 'The new priority'),
        ]);
    }

    /**
     * Change the property.
     *
     * @param int $ticketid The ticket.
     * @param int $newpriority The new priority.
     * @return array{newpriority: int, prioritylabel: string}
     */
    public static function execute(int $ticketid, int $newpriority): array {
        $p = self::validate_parameters(self::execute_parameters(), ['ticketid' => $ticketid, 'newpriority' => $newpriority]);

        return self::change('set_ticket_priority', $p, static function ($service, int $ticketid, int $userid) use ($p): array {
            ticket_action_validator::require_valid_priority($p['newpriority']);
            $service->set_priority($ticketid, $p['newpriority'], $userid);

            $labels = ticket::priority_labels();
            return [
                'newpriority'   => $p['newpriority'],
                'prioritylabel' => (string) ($labels[$p['newpriority']] ?? $p['newpriority']),
            ];
        });
    }

    /**
     * Return definition for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'newpriority'   => new external_value(PARAM_INT, 'The priority of the ticket now'),
            'prioritylabel' => new external_value(PARAM_TEXT, 'Its label'),
        ]);
    }
}

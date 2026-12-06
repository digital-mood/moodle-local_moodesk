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
 * Move a ticket to another status from its rail.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_moodesk\domain\ticket;
use local_moodesk\validator\ticket_action_validator;

/**
 * Move a ticket to another status from its rail.
 *
 * Called from the ticket rail (sidebar_actions.js); see ticket_property_base for the
 * checks every rail function makes.
 */
class set_ticket_status extends ticket_property_base {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'ticketid' => new external_value(PARAM_INT, 'The ticket'),
            'newstatus' => new external_value(PARAM_INT, 'The status to move the ticket to'),
        ]);
    }

    /**
     * Change the property.
     *
     * @param int $ticketid The ticket.
     * @param int $newstatus The status to move the ticket to.
     * @return array{newstatus: int, statuslabel: string, transitions: array}
     */
    public static function execute(int $ticketid, int $newstatus): array {
        $p = self::validate_parameters(self::execute_parameters(), ['ticketid' => $ticketid, 'newstatus' => $newstatus]);

        return self::change('set_ticket_status', $p, static function ($service, int $ticketid, int $userid) use ($p): array {
            ticket_action_validator::require_valid_status($p['newstatus']);
            $service->transition_status($ticketid, $p['newstatus'], $userid);

            // Where the ticket can go from its new state. The rail saves on
            // selection, so a select still offering the old state's transitions
            // would hand the user a move the service is about to refuse.
            $labels = ticket::status_labels();
            $transitions = [];
            foreach ((ticket::VALID_TRANSITIONS[$p['newstatus']] ?? []) as $next) {
                $transitions[] = ['value' => $next, 'label' => (string) ($labels[$next] ?? $next)];
            }

            return [
                'newstatus'   => $p['newstatus'],
                'statuslabel' => (string) ($labels[$p['newstatus']] ?? $p['newstatus']),
                'transitions' => $transitions,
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
            'newstatus'   => new external_value(PARAM_INT, 'The status of the ticket now'),
            'statuslabel' => new external_value(PARAM_TEXT, 'Its label'),
            'transitions' => new external_multiple_structure(
                new external_single_structure([
                    'value' => new external_value(PARAM_INT, 'A status the ticket can move to from here'),
                    'label' => new external_value(PARAM_TEXT, 'Its label'),
                ]),
                'The statuses the ticket can move to from its new one'
            ),
        ]);
    }
}

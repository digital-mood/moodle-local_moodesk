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
 * The common frame of the functions that change one property of a ticket from its rail.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_api;
use local_moodesk\service\ticket_service;
use local_moodesk\validator\ticket_action_validator;

/**
 * Runs the change of one rail property: the same checks for all five.
 *
 * The rail of the ticket detail (sidebar_actions.js) saves a property as soon as
 * it is chosen, through core/ajax and the session. Each function is declared for
 * AJAX only, belongs to no service and is refused with a token (action_guard).
 *
 * Before the body runs: the system context is validated, the user must hold
 * local/moodesk:manage, and the ticket must be within the user's reach through
 * ticket_service::get_ticket(), the same check view.php makes. Today :manage
 * reaches every ticket, so the last check refuses nothing more; it is there so
 * that visibility by department, if it comes, has no forgotten path. The
 * edition gates (categories, multi_department) and the rules of each change stay
 * in ticket_service, which the body calls.
 *
 * Internal to the plugin: not an API, and free to change.
 */
abstract class ticket_property_base extends external_api {
    /**
     * Check the caller and the ticket, then run the body.
     *
     * @param string   $function The function's short name, for the incident code.
     * @param array    $params   The validated parameters; 'ticketid' is required.
     * @param callable $body     fn(ticket_service $service, int $ticketid, int $userid): array.
     * @return array What the body returns.
     */
    protected static function change(string $function, array $params, callable $body): array {
        return action_guard::run($function, static function () use ($params, $body): array {
            global $USER;

            $context = \context_system::instance();
            self::validate_context($context);
            ticket_action_validator::require_manage_capability();

            $service  = ticket_service::create();
            $ticketid = (int) $params['ticketid'];
            $service->get_ticket($ticketid, (int) $USER->id);

            return $body($service, $ticketid, (int) $USER->id);
        });
    }
}

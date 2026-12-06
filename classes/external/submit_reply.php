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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Send a reply or an internal note from the ticket drawer.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_moodesk\controller\ticket_page_handler;
use local_moodesk\output\ticket_detail;
use local_moodesk\policy\ticket_access_policy;
use local_moodesk\service\reply_service;
use local_moodesk\service\ticket_service;

/**
 * Send a reply or an internal note from the ticket drawer.
 *
 * The composer is a moodleform posting to view.php, and stays one: it is the
 * path without JavaScript and the fallback of the drawer. In the drawer
 * (reply_submit.js) the same form travels whole, serialised as
 * application/x-www-form-urlencoded (jsonformdata, the name core gives it), and
 * ticket_page_handler::submit_reply() builds the same form from it. One body for
 * both ways in, so the drawer cannot save what the page would refuse, and the
 * composer's submission key works across them: a send the drawer retries as a
 * page POST is saved once.
 *
 * Declared for AJAX only and in no service; refused with a token (action_guard).
 * Before the body: the system context is validated, the ticket must be within the
 * user's reach (ticket_service::get_ticket(), as view.php asks), and the user must
 * have the composer on it (ticket_detail::has_composer(): may reply or add notes,
 * and the ticket is neither closed nor merged away).
 *
 * Internal to the plugin: not an API, and free to change.
 */
class submit_reply extends external_api {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'ticketid'     => new external_value(PARAM_INT, 'The ticket'),
            'jsonformdata' => new external_value(PARAM_RAW, 'The composer form, URL-encoded'),
        ]);
    }

    /**
     * Save the reply or the note.
     *
     * @param int    $ticketid
     * @param string $jsonformdata
     * @return array{replytype: int, message: string}
     */
    public static function execute(int $ticketid, string $jsonformdata): array {
        $p = self::validate_parameters(
            self::execute_parameters(),
            ['ticketid' => $ticketid, 'jsonformdata' => $jsonformdata]
        );

        return action_guard::run('submit_reply', static function () use ($p): array {
            global $USER;

            // Also sets $PAGE's context, which building the composer form reads.
            self::validate_context(\context_system::instance());

            $userid        = (int) $USER->id;
            $ticketid      = (int) $p['ticketid'];
            $ticketservice = ticket_service::create();

            // Raises if this user cannot reach the ticket at all.
            $ticketobj = $ticketservice->get_ticket($ticketid, $userid);

            if (!ticket_detail::create($ticketid, $userid)->has_composer()) {
                throw new \moodle_exception('ajax_permission_denied', 'local_moodesk');
            }

            $policy  = new ticket_access_policy();
            $handler = new ticket_page_handler(
                $ticketid,
                $userid,
                $ticketservice,
                reply_service::create(),
                $policy->can_add_note($userid, $ticketobj),
                $policy->can_manage($userid, $ticketobj)
            );

            $formdata = [];
            parse_str((string) $p['jsonformdata'], $formdata);
            $result = $handler->submit_reply($formdata);

            // Null is the form refusing itself: nothing submitted, or invalid.
            // Cancel never comes this way (the drawer closes without a request),
            // and is answered the same if it ever does.
            if ($result === null || !empty($result['cancelled'])) {
                throw new \moodle_exception('detail_save_failed', 'local_moodesk');
            }

            return [
                'replytype' => (int) $result['replytype'],
                'message'   => (string) $result['message'],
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
            'replytype' => new external_value(PARAM_INT, 'What was saved: a public reply or an internal note'),
            'message'   => new external_value(PARAM_TEXT, 'The confirmation to show'),
        ]);
    }
}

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
 * AJAX endpoint for the actions the ticket detail offers.
 *
 * The actions a plugin adds through the hook ticket_actions (the team, custom
 * field values, the undo of a merge), for plugins that still send them here.
 * The reply composer, the rail's properties, saved filter views and the
 * composer's draft attachments are web service functions now (classes/external,
 * db/services.php); their old actions answer 410 for pages rendered before the
 * upgrade. The whole script goes in 3.2.0.
 *
 * Accepts the same POST parameters as the regular form POSTs in view.php but
 * returns a JSON response instead of a redirect, which is what lets the ticket
 * detail drawer run a whole ticket without ever leaving the list.
 *
 * Request: POST with action, ticketid, sesskey + action-specific params.
 * Response: {"success":true, "action":"...", ...updated values...}
 *           {"success":false, "error":"...message..."}
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');

use local_moodesk\controller\ticket_page_handler;
use local_moodesk\service\reply_service;
use local_moodesk\service\ticket_service;
use local_moodesk\util\ajax_error;
use local_moodesk\util\plugin_action_bridge;

require_login();

header('Content-Type: application/json; charset=utf-8');

// Only POST is accepted.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(ajax_error::refused(ajax_error::REFUSED_POST_REQUIRED));
    die();
}

// Require sesskey.
if (!confirm_sesskey()) {
    echo json_encode(ajax_error::refused(ajax_error::REFUSED_SESSKEY));
    die();
}

$action = required_param('action', PARAM_ALPHANUMEXT);

/*
 * -------------------------------------------------------------------------
 * The rail's properties and the reply, now web service functions
 * (local_moodesk_set_ticket_*, local_moodesk_submit_reply).
 *
 * A page rendered before the upgrade still posts them here. Its script treats
 * any status outside 2xx as "never answered" and falls back to posting the same
 * form to view.php, which still runs them; so a tab left open across the
 * upgrade saves the change or the reply, leaving the drawer as it does when the
 * network fails. Goes with this script.
 * -------------------------------------------------------------------------
 */
if (in_array($action, ['status', 'priority', 'assign', 'department', 'updatecategory', 'reply'], true)) {
    http_response_code(410);
    die();
}

/*
 * -------------------------------------------------------------------------
 * A ticket action this script does not know: a plugin may own it (hook
 * ticket_actions), on the same reach check view.php makes, and checks what it
 * needs beyond that itself. Unknown to everybody, or asked about a ticket out
 * of reach, the answer is the one an unknown action has always had, which also
 * says nothing about the ticket.
 * -------------------------------------------------------------------------
 */
$ticketid = required_param('ticketid', PARAM_INT);
$ticketservice = ticket_service::create();
try {
    try {
        $ticketobj = $ticketservice->get_ticket($ticketid, $USER->id);
    } catch (\moodle_exception $e) {
        echo json_encode(ajax_error::refused(ajax_error::REFUSED_UNKNOWN_ACTION));
        die();
    }
    $accesspolicy = new \local_moodesk\policy\ticket_access_policy();
    $handler      = new ticket_page_handler(
        $ticketid,
        (int) $USER->id,
        $ticketservice,
        reply_service::create(),
        $accesspolicy->can_add_note((int) $USER->id, $ticketobj),
        $accesspolicy->can_manage((int) $USER->id, $ticketobj)
    );
    $result = $handler->run_plugin_action($action);
    if ($result === null) {
        echo json_encode(ajax_error::refused(ajax_error::REFUSED_UNKNOWN_ACTION));
        die();
    }
    // A plugin's drawer form still came this way: System health says so until 3.2.0 removes it.
    plugin_action_bridge::record_use();
    echo json_encode([
        'success' => true,
        'action'  => $action,
        'message' => $result['message'],
    ] + $result['data']);
} catch (\Throwable $e) {
    echo json_encode(ajax_error::payload($e, $action));
}
die();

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
 * The base's session endpoints. The REST API is in local_moodeskpro.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [

    // UI-only endpoint, same footing as the one above: called over AJAX from
    // the New Ticket form with a session, so it stays out of the mooDesk API
    // service and is not gated on api_access. Its gate is the knowledge base's
    // own — :viewkb and kb_access_policy — not the form's :submit, because what
    // it returns is the same set of published articles kb.php shows.
    'local_moodesk_search_kb_articles' => [
        'classname'    => 'local_moodesk\external\search_kb_articles',
        'methodname'   => 'execute',
        'description'  => 'Suggest published knowledge base articles for a ticket subject, for the New Ticket form.',
        'type'         => 'read',
        'capabilities' => 'local/moodesk:viewkb',
        'ajax'         => true,
    ],

    // The functions below are the UI's ticket actions. Called only from the plugin's own
    // pages through core/ajax and the session, in no service, and refused with a token
    // (local_moodesk\external\action_guard). The capabilities listed are the ones each
    // function requires; the function itself enforces them.
    'local_moodesk_save_filter_view' => [
        'classname'    => 'local_moodesk\external\save_filter_view',
        'description'  => 'Save the ticket list filters as a named view of the calling agent.',
        'type'         => 'write',
        'capabilities' => 'local/moodesk:viewall',
        'ajax'         => true,
    ],
    'local_moodesk_delete_filter_view' => [
        'classname'    => 'local_moodesk\external\delete_filter_view',
        'description'  => 'Delete a saved view of the calling agent.',
        'type'         => 'write',
        'capabilities' => 'local/moodesk:viewall',
        'ajax'         => true,
    ],
    // The two draft functions check :submit only for the New ticket composer; for a
    // reply, the ticket detail decides (local_moodesk\external\draft_access).
    'local_moodesk_list_draft_files' => [
        'classname'    => 'local_moodesk\external\list_draft_files',
        'description'  => 'List the files in a composer draft area of the calling user.',
        'type'         => 'read',
        'capabilities' => 'local/moodesk:submit',
        'ajax'         => true,
    ],
    'local_moodesk_delete_draft_file' => [
        'classname'    => 'local_moodesk\external\delete_draft_file',
        'description'  => 'Remove a file from a composer draft area of the calling user.',
        'type'         => 'write',
        'capabilities' => 'local/moodesk:submit',
        'ajax'         => true,
    ],
    'local_moodesk_set_ticket_status' => [
        'classname'    => 'local_moodesk\external\set_ticket_status',
        'description'  => 'Move a ticket to another status, from the ticket rail.',
        'type'         => 'write',
        'capabilities' => 'local/moodesk:manage',
        'ajax'         => true,
    ],
    'local_moodesk_set_ticket_priority' => [
        'classname'    => 'local_moodesk\external\set_ticket_priority',
        'description'  => 'Change the priority of a ticket, from the ticket rail.',
        'type'         => 'write',
        'capabilities' => 'local/moodesk:manage',
        'ajax'         => true,
    ],
    'local_moodesk_set_ticket_assignee' => [
        'classname'    => 'local_moodesk\external\set_ticket_assignee',
        'description'  => 'Assign a ticket to an agent, or unassign it, from the ticket rail.',
        'type'         => 'write',
        'capabilities' => 'local/moodesk:manage',
        'ajax'         => true,
    ],
    'local_moodesk_set_ticket_department' => [
        'classname'    => 'local_moodesk\external\set_ticket_department',
        'description'  => 'Move a ticket to a department, or out of any, from the ticket rail.',
        'type'         => 'write',
        'capabilities' => 'local/moodesk:manage',
        'ajax'         => true,
    ],
    'local_moodesk_set_ticket_category' => [
        'classname'    => 'local_moodesk\external\set_ticket_category',
        'description'  => 'Move a ticket to another category, from the ticket rail.',
        'type'         => 'write',
        'capabilities' => 'local/moodesk:manage',
        'ajax'         => true,
    ],
    'local_moodesk_submit_reply' => [
        'classname'    => 'local_moodesk\external\submit_reply',
        'description'  => 'Send a reply or an internal note from the composer of the ticket drawer.',
        'type'         => 'write',
        'capabilities' => 'local/moodesk:reply, local/moodesk:addnote, local/moodesk:viewown',
        'ajax'         => true,
    ],

];

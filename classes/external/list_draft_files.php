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
 * List what a composer's draft area holds.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_moodesk\service\draft_attachment_service;

/**
 * The files in the current user's draft area, for the composer's attachment chips.
 *
 * Called from composer_attachments.js through core/ajax and the session, after an
 * upload and when a composer is wired. Not part of any service, and refused with
 * a token (action_guard). Who may call it, and why there is no core function for
 * it: draft_access.
 */
class list_draft_files extends external_api {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'draftitemid' => new external_value(PARAM_INT, 'The composer\'s draft area'),
            'ticketid'    => new external_value(PARAM_INT, 'The reply\'s ticket, or 0 for a new ticket', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * List the draft.
     *
     * @param int $draftitemid The draft area.
     * @param int $ticketid    The reply's ticket, or 0.
     * @return array{files: array[]}
     */
    public static function execute(int $draftitemid, int $ticketid = 0): array {
        return action_guard::run('list_draft_files', static function () use ($draftitemid, $ticketid): array {
            $p = self::validate_parameters(self::execute_parameters(), [
                'draftitemid' => $draftitemid,
                'ticketid'    => $ticketid,
            ]);

            self::validate_context(\context_system::instance());
            draft_access::require_composer($p['ticketid']);

            return ['files' => draft_attachment_service::create()->list_files($p['draftitemid'])];
        });
    }

    /**
     * Return definition for execute(): what the draft holds now.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'files' => new external_multiple_structure(
                new external_single_structure([
                    'filename'      => new external_value(PARAM_FILE, 'File name'),
                    'filepath'      => new external_value(PARAM_PATH, 'Path within the draft area'),
                    'size'          => new external_value(PARAM_INT, 'Size in bytes'),
                    'sizeformatted' => new external_value(PARAM_TEXT, 'Size, for display'),
                    'url'           => new external_value(PARAM_URL, 'Where the file can be downloaded'),
                ]),
                'The files of the draft area, in display order'
            ),
        ]);
    }
}

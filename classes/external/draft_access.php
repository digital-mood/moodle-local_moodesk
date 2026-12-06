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
 * Who may read or change the draft of a composer.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use local_moodesk\output\ticket_detail;

/**
 * The gate of the draft attachment functions, in one place for both.
 *
 * The composer draws its own attachment chips rather than Moodle's file manager,
 * so it has to ask what the draft holds. Moodle has no supported client-side
 * answer: the core_files_* functions are for tokens only (none declares
 * 'ajax' => true), and repository/draftfiles_ajax.php is core's internal
 * endpoint, not an API. Hence list_draft_files and delete_draft_file.
 *
 * Two composers use them. A reply names the ticket it belongs to; a ticket being
 * written names none, because it does not exist yet. So the ticket is optional,
 * and which gate runs follows from it:
 *
 * - ticket > 0: the ticket is one this user may see, and its composer is one
 *   this user may use. Both are asked of ticket_detail rather than restated, so
 *   the functions cannot drift from the screen they serve.
 * - ticket = 0: the New ticket composer, gated on :submit in the system context,
 *   which new_ticket_drawer::create() also requires before it builds the form.
 *
 * Before either: not a guest, and attachments enabled on the site. Every refusal
 * is the same "no permission", which says nothing about whether a ticket exists.
 * Ownership of the draft needs no check: the File API calls resolve against the
 * current user's own context, so another user's draft has nothing to resolve to.
 */
final class draft_access {
    /**
     * Throw unless the current user may use this composer's draft.
     *
     * @param int $ticketid The reply's ticket, or 0 for the New ticket composer.
     * @return void
     * @throws \moodle_exception ajax_permission_denied when they may not.
     */
    public static function require_composer(int $ticketid): void {
        global $USER;

        if (isguestuser() || !get_config('local_moodesk', 'attachments_enabled')) {
            throw self::denied();
        }

        if ($ticketid > 0) {
            try {
                $detail = ticket_detail::create($ticketid, (int) $USER->id);
            } catch (\moodle_exception $e) {
                // A ticket that does not exist and one out of reach get the same answer.
                throw self::denied();
            }
            if (!$detail->has_composer()) {
                throw self::denied();
            }
            return;
        }

        if (!has_capability('local/moodesk:submit', \context_system::instance())) {
            throw self::denied();
        }
    }

    /**
     * The one refusal these functions give.
     *
     * @return \moodle_exception
     */
    private static function denied(): \moodle_exception {
        return new \moodle_exception('ajax_permission_denied', 'local_moodesk');
    }
}

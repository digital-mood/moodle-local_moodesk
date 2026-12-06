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
 * Delete one of the agent's saved views.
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
use local_moodesk\service\saved_view_service;

/**
 * Deletes a saved view of the agent who calls it.
 *
 * The other half of save_filter_view, with the same gate. A view is a preference
 * of the calling user, so there is no one else's view to reach; a key that names
 * nothing leaves nothing to delete, and that is the state the agent asked for.
 */
class delete_filter_view extends external_api {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'key' => new external_value(PARAM_ALPHANUMEXT, 'The key save_filter_view returned'),
        ]);
    }

    /**
     * Delete the view.
     *
     * @param string $key The view's key.
     * @return array{key: string} The key that was deleted.
     */
    public static function execute(string $key): array {
        return action_guard::run('delete_filter_view', static function () use ($key): array {
            global $USER;

            $p = self::validate_parameters(self::execute_parameters(), ['key' => $key]);

            $context = \context_system::instance();
            self::validate_context($context);
            require_capability('local/moodesk:viewall', $context);

            saved_view_service::delete((int) $USER->id, $p['key']);

            return ['key' => $p['key']];
        });
    }

    /**
     * Return definition for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'key' => new external_value(PARAM_ALPHANUMEXT, 'The key of the deleted view'),
        ]);
    }
}

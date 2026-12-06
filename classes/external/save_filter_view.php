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
 * Save the ticket list's current filters as a named view.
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
 * Saves the filter bar's state under a name, for the agent who saves it.
 *
 * Called from the ticket list's "Save view" (filters.js) through core/ajax and the
 * session. Not part of any service, and refused with a token (action_guard). A
 * saved view is a user preference of the agent, so the gate is the queue's own,
 * :viewall in the system context: whoever may work the list may keep views of it.
 * saved_view_service owns the allowlist of parameters and the key; a name saved
 * twice replaces the first.
 */
class save_filter_view extends external_api {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'name'   => new external_value(PARAM_TEXT, 'Name of the view, as the agent typed it'),
            'params' => new external_value(PARAM_RAW, 'The filter parameters, as a JSON object'),
        ]);
    }

    /**
     * Save the view.
     *
     * @param string $name   Name of the view.
     * @param string $params The filter parameters, a JSON object.
     * @return array{key: string} The key the view is stored under.
     */
    public static function execute(string $name, string $params): array {
        return action_guard::run('save_filter_view', static function () use ($name, $params): array {
            global $USER;

            $p = self::validate_parameters(self::execute_parameters(), ['name' => $name, 'params' => $params]);

            $context = \context_system::instance();
            self::validate_context($context);
            require_capability('local/moodesk:viewall', $context);

            $decoded = json_decode($p['params'], true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                throw new \moodle_exception('ajax_invalid_json', 'local_moodesk');
            }

            return ['key' => saved_view_service::save((int) $USER->id, $p['name'], $decoded)];
        });
    }

    /**
     * Return definition for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'key' => new external_value(PARAM_ALPHANUMEXT, 'The key the view is stored under'),
        ]);
    }
}

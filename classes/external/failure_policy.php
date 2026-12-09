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
 * Which failures of a UI function the browser may read, and where the rest go.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use local_moodesk\domain\incident;
use local_moodesk\service\incident_service;

/**
 * The rule that keeps failure detail on the server (audit H7).
 *
 * A \moodle_exception carries a localised message written to be shown — a
 * ticket out of reach, a merge rule, a missing parameter — and it is shown.
 * Anything else (a type error, an exception from a library) carries whatever
 * the code that threw it put in the message: a file path, a fragment of SQL, a
 * hostname. That does not belong in a browser. The browser gets one generic
 * sentence; the detail goes to System Health as an incident, where the
 * operator who can act on it will look.
 *
 * Two kinds of \moodle_exception are not written to be shown and count as
 * unexpected: a coding_exception, whose message carries the programmer's hint,
 * and a dml_exception, which reports a database failure (and, with developer
 * debugging, its SQL). See is_expected().
 *
 * Used by action_guard. Internal to the plugin: not an API, and free to change.
 */
final class failure_policy {
    /**
     * Whether a failure's message is written to be shown to the user.
     *
     * True for a \moodle_exception: a capability or parameter refusal, a ticket out
     * of reach, a rule of the plugin. False for anything else, and for the two
     * \moodle_exception families that report a fault rather than a decision:
     * coding_exception (its message carries the hint meant for a programmer) and
     * dml_exception (a database failure, which also belongs in System Health).
     *
     * @param \Throwable $e What the function's body threw.
     * @return bool
     */
    public static function is_expected(\Throwable $e): bool {
        return $e instanceof \moodle_exception
            && !$e instanceof \coding_exception
            && !$e instanceof \dml_exception;
    }

    /**
     * Record an unexpected failure as a System Health incident.
     *
     * The one place the detail of a failure the browser is not shown goes. The
     * incident code is `external.<function>.unexpected`, with the function name
     * reduced to lowercase letters, digits and underscores.
     *
     * @param \Throwable $e        What the function's body threw.
     * @param string     $function The function's short name, for the incident code.
     * @return void
     */
    public static function record_unexpected(\Throwable $e, string $function): void {
        try {
            incident_service::create()->record(
                incident::SOURCE_UI,
                'external.' . preg_replace('/[^a-z0-9_]/', '_', strtolower($function)) . '.unexpected',
                incident::SEVERITY_ERROR,
                get_class($e) . ': ' . $e->getMessage(),
                ['file' => $e->getFile(), 'line' => $e->getLine()]
            );
        } catch (\Throwable $recording) {
            // Recording the failure must never replace the answer to the
            // browser. The developer channel gets both so nothing is lost.
            debugging(
                'local_moodesk external ' . $function . ': ' . get_class($e) . ': ' . $e->getMessage()
                . ' (incident not recorded: ' . $recording->getMessage() . ')',
                DEBUG_DEVELOPER
            );
        }
    }
}

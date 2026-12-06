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
 * The common frame of the web service functions the mooDesk UI calls.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\external;

use local_moodesk\util\ajax_error;

/**
 * Runs the body of a UI function: refuses token calls, keeps failure detail on the server.
 *
 * The functions that replace the actions of ajax.php are declared with
 * 'ajax' => true and belong to no service, because only the plugin's own pages
 * call them, through core/ajax and the user's session. Two things follow that a
 * declaration alone does not give:
 *
 * - A site administrator can still add any function to a service of their own
 *   and call it with a token. These are not an API, so a call through the web
 *   service server (which defines WS_SERVER; core's AJAX entry point does not)
 *   is refused before the body runs. The API is the add-on's.
 * - Core serialises an exception into the response, message included. A
 *   \moodle_exception carries a localised message written to be shown, and it is
 *   shown. Anything else carries whatever the code that threw it put in the
 *   message, such as a file path or a fragment of SQL, which does not belong in a
 *   browser; so do a coding_exception (the programmer's hint is in its message)
 *   and a dml_exception (a database failure). Those become one generic message,
 *   and the detail goes to System Health as an incident coded
 *   `external.<function>.unexpected`: ajax_error::is_expected() is the rule, the
 *   same one ajax.php follows.
 *
 * Internal to the plugin: not an API, and free to change.
 */
final class action_guard {
    /** @var bool|null Test-only stand-in for WS_SERVER, which setup.php always defines. */
    private static ?bool $tokencalloverride = null;

    /**
     * Run a function's body.
     *
     * @param string   $function The function's short name, for the incident code (e.g. 'save_filter_view').
     * @param callable $body     The body; what it returns is returned.
     * @return mixed What the body returns.
     * @throws \moodle_exception The body's own refusal, unchanged; ajax_permission_denied for a token
     *                           call; ajax_unexpected_error for anything else the body throws.
     */
    public static function run(string $function, callable $body) {
        if (self::is_token_call()) {
            throw new \moodle_exception('ajax_permission_denied', 'local_moodesk');
        }

        try {
            return $body();
        } catch (\Throwable $e) {
            if (ajax_error::is_expected($e)) {
                // Capability, parameter and access refusals are written to be read.
                throw $e;
            }
            ajax_error::record_unexpected($e, 'external', $function);
            throw new \moodle_exception('ajax_unexpected_error', 'local_moodesk');
        }
    }

    /**
     * Whether this request came through the web service server, with a token.
     *
     * @return bool
     */
    private static function is_token_call(): bool {
        if (self::$tokencalloverride !== null) {
            return self::$tokencalloverride;
        }
        return defined('WS_SERVER') && WS_SERVER;
    }

    /**
     * Test-only switch for is_token_call().
     *
     * lib/setup.php defines WS_SERVER as false on every request that does not define it
     * first, PHPUnit's included, so a test cannot make it true. Ignored outside PHPUnit.
     *
     * @param bool|null $tokencall True to act as a web service request, null to reset.
     * @return void
     */
    public static function set_token_call_for_testing(?bool $tokencall): void {
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            self::$tokencalloverride = $tokencall;
        }
    }
}

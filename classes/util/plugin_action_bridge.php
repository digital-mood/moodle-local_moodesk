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
 * When a plugin's drawer form that predates web service functions was last used.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\util;

/**
 * Remembers the last time a drawer form of a plugin that predates web service
 * functions (data-mhd-ajax, no data-mhd-method) ran an action of the hook
 * ticket_actions.
 *
 * Until 3.1.x the base carried those forms without leaving the drawer. Since
 * 3.2.0 sidebar_actions.js posts them to view.php, marked with mhdlegacyform,
 * and the page reloads; ticket_page_handler records the use. System health says
 * so while such a form is in use, so a site finds out that the plugin that adds
 * it needs updating. What is recorded is the use itself, not which plugin made
 * it: the base names no plugin.
 *
 * One plugin setting holds the time of the last use; no table. It is written at
 * most once an hour, because every write empties the plugin's config cache, and
 * the notice reads it with a window of {@see NOTICE_DAYS} days: a site that
 * stops using the bridge stops seeing the notice that many days later.
 */
final class plugin_action_bridge {
    /** The plugin setting that holds the time of the last use. */
    private const SETTING = 'pluginactionbridge_lastuse';

    /** A use closer than this to the recorded one is not written again. */
    private const WRITE_INTERVAL = 3600;

    /** How many days after the last use System health keeps showing its notice. */
    public const NOTICE_DAYS = 30;

    /**
     * Record that the bridge served an action now.
     *
     * Never throws: the action it records has already been carried out, and a
     * failure here must not turn its answer into an error.
     *
     * @param int|null $now Time of the use; now by default.
     */
    public static function record_use(?int $now = null): void {
        $now = $now ?? time();
        try {
            $last = self::last_use();
            if ($last !== null && $now - $last < self::WRITE_INTERVAL) {
                return;
            }
            set_config(self::SETTING, $now, 'local_moodesk');
        } catch (\Throwable $e) {
            debugging('mooDesk: could not record a use of the ticket action bridge: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * When the bridge last served an action, or null if it never has.
     *
     * @return int|null
     */
    public static function last_use(): ?int {
        $value = get_config('local_moodesk', self::SETTING);
        return empty($value) ? null : (int) $value;
    }

    /**
     * Whether the bridge served an action in the last {@see NOTICE_DAYS} days.
     *
     * @param int|null $now Now by default.
     * @return bool
     */
    public static function in_recent_use(?int $now = null): bool {
        $last = self::last_use();
        return $last !== null && ($now ?? time()) - $last < self::NOTICE_DAYS * DAYSECS;
    }
}

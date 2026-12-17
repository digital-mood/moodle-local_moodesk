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

namespace local_moodesk\hook;

/**
 * A person created or edited an article row, after the change was committed.
 *
 * Dispatched by kb_service::create_draft() and kb_service::update_article(),
 * the two ways an editor writes a row's title or body. Writes a plugin makes
 * through the repository itself (a machine translation refreshing its own
 * draft) do not dispatch it, so a listener that writes rows cannot loop.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Lets plugins react when an editor creates or edits a knowledge base article row.')]
#[\core\attribute\tags('local_moodesk')]
final class kb_article_saved {
    /**
     * Create the hook.
     *
     * @param int  $articleid The row.
     * @param bool $created   True for a new row, false for an edit.
     * @param int  $actorid   Who saved it.
     */
    public function __construct(
        /** @var int */
        public readonly int $articleid,
        /** @var bool */
        public readonly bool $created,
        /** @var int */
        public readonly int $actorid,
    ) {
    }
}

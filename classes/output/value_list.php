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

namespace local_moodesk\output;

/**
 * Template context for a multi-value table cell: the first value, then "+N".
 *
 * Redesign 2.6, as the Figma Agents frame draws a second department. Every
 * value is still exported, so the card layout below the desktop step can show
 * them all; the table hides the extras and shows the count instead. The names
 * the count stands for go into its title and into a visually hidden sentence,
 * so neither a pointer nor a screen reader loses them.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class value_list {
    /**
     * Build the context.
     *
     * @param string[] $values Values already formatted for HTML output
     *                         (format_string()); rendered with triple braces.
     * @param int $visible How many values the table shows before the count.
     * @return array{values: array<int, array{value: string, extra: bool}>, hasvalues: bool,
     *               hasmore: bool, morecount: int, morelabel: string, moretitle: string, moresr: string}
     */
    public static function export(array $values, int $visible = 1): array {
        $values = array_values($values);
        $visible = max(1, $visible);
        $rest = array_slice($values, $visible);
        // The title and the hidden sentence are plain text: mustache escapes
        // them once, so the formatted HTML is reduced to its text first.
        $restplain = implode(', ', array_map(
            static fn(string $v): string => html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $rest
        ));
        $items = [];
        foreach ($values as $i => $value) {
            $items[] = ['value' => $value, 'extra' => $i >= $visible];
        }

        return [
            'values'    => $items,
            'hasvalues' => !empty($items),
            'hasmore'   => !empty($rest),
            'morecount' => count($rest),
            'morelabel' => $rest ? get_string('more_values', 'local_moodesk', count($rest)) : '',
            'moretitle' => $restplain,
            'moresr'    => $rest ? get_string(
                'more_values_sr',
                'local_moodesk',
                (object) ['count' => count($rest), 'names' => $restplain]
            ) : '',
        ];
    }
}

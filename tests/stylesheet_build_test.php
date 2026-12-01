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
 * Tests for the compiled stylesheet as Moodle consumes it.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk;

/**
 * The compiled styles.css must survive being concatenated into the theme bundle.
 *
 * Moodle joins every plugin's styles.css into one stylesheet. A file that starts
 * with a UTF-8 byte-order mark keeps it in the middle of that bundle, glued to
 * the first selector, which then matches nothing: the first rule of the file is
 * silently dropped. Dart Sass writes the mark in compressed mode whenever the
 * CSS holds a non-ASCII character, unless the build passes --no-charset.
 *
 * @coversNothing
 */
final class stylesheet_build_test extends \basic_testcase {
    public function test_stylesheet_has_no_byte_order_mark(): void {
        $css = (string) file_get_contents(__DIR__ . '/../styles.css');
        $this->assertNotSame('', $css, 'styles.css is missing or empty');
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $css, 'styles.css starts with a UTF-8 BOM; build with --no-charset');
        $this->assertStringNotContainsString('@charset', $css, 'an @charset rule is only valid at the very start of a stylesheet');
    }

    /**
     * The ticket SLA meter keeps its shape whatever add-on version runs beside it.
     *
     * local_moodeskpro up to 3.0.5 ships an unscoped `.mhd-sla-bar` for its
     * Reports page, and it comes after the base in the theme bundle. Every base
     * rule for the meter is therefore scoped to its track, and the meter states
     * each property that add-on rule sets, so a tie can never hand it over.
     */
    public function test_sla_meter_is_scoped_to_its_track(): void {
        $css = (string) file_get_contents(__DIR__ . '/../styles.css');
        preg_match_all('/([^{}]*\.mhd-sla-bar\b[^{}]*)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        $this->assertNotEmpty($rules, 'no .mhd-sla-bar rule found in styles.css');

        $base = null;
        foreach ($rules as [, $selectors, $body]) {
            foreach (explode(',', $selectors) as $selector) {
                $selector = trim($selector);
                $this->assertStringStartsWith('.mhd-sla-progress .mhd-sla-bar', $selector, "unscoped SLA meter rule: {$selector}");
                if ($selector === '.mhd-sla-progress .mhd-sla-bar') {
                    $base = $body;
                }
            }
        }
        $this->assertNotNull($base, 'the meter has no base rule of its own');
        foreach (['min-width:0', 'border-radius:3px', 'transition:width .3s ease'] as $declaration) {
            $this->assertStringContainsString($declaration, $base);
        }
    }
}

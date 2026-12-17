<?php
// This file is part of Moodle - https://moodle.org/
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
 * The dark colour mode, asserted on the palette and the compiled stylesheet.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\output;

/**
 * Every colour role has a dark value (roadmap 3.4, O2).
 *
 * A role added to the light palette without a dark value would show its light
 * colour inside the dark shell, which nobody notices until a user does. The
 * one role exempt is the shadow ink: black is the shadow in both modes.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class dark_palette_test extends \basic_testcase {
    /** @var string[] Light roles that keep their value in dark mode. */
    private const SAME_IN_BOTH = ['mhd-color-shadow-ink'];

    /**
     * Read the palette source.
     *
     * @return string
     */
    private function palette(): string {
        return file_get_contents(__DIR__ . '/../../scss/abstracts/_palette.scss');
    }

    /**
     * Every light role has a dark value, and the dark map names no unknown role.
     */
    public function test_every_role_has_a_dark_value(): void {
        $source = $this->palette();
        preg_match_all('/^\$(mhd-(?!prim-|dark-)[a-z0-9-]+):/m', $source, $light);
        preg_match_all("/^\s+'(mhd-[a-z0-9-]+)':/m", $source, $dark);

        $missing = array_diff($light[1], $dark[1], self::SAME_IN_BOTH);
        $this->assertSame([], array_values($missing), 'Colour roles with no dark value in $mhd-dark-roles.');
        $unknown = array_diff($dark[1], $light[1]);
        $this->assertSame([], array_values($unknown), 'Dark values for roles the light palette does not have.');
    }

    /**
     * The compiled stylesheet redefines the roles under Boost's dark attribute,
     * for the shell and for <body> (modals and drawers live outside the shell).
     */
    public function test_the_stylesheet_switches_on_boosts_dark_attribute(): void {
        $css = file_get_contents(__DIR__ . '/../../styles.css');

        $this->assertStringContainsString('html[data-bs-theme=dark] :is(body,.moodesk-app){color-scheme:dark;', $css);
        $darkblock = '/html\[data-bs-theme=dark\] :is\(body,\.moodesk-app\)\{[^}]*';
        $this->assertMatchesRegularExpression($darkblock . '--mhd-color-surface:\s*#171e2b/', $css);
        $this->assertMatchesRegularExpression('/html\[data-bs-theme=dark\]\{[^}]*--mhd-sla-ok:\s*#4ade80/', $css);
    }
}

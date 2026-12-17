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
 * Tests for the multi-value cell context.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\output;

/**
 * The first value, then "+N" (redesign 2.6).
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \local_moodesk\output\value_list
 */
final class value_list_test extends \advanced_testcase {
    /**
     * One value: no count.
     */
    public function test_a_single_value_has_no_count(): void {
        $context = value_list::export(['Support']);

        $this->assertTrue($context['hasvalues']);
        $this->assertFalse($context['hasmore']);
        $this->assertSame('', $context['morelabel']);
        $this->assertFalse($context['values'][0]['extra']);
    }

    /**
     * Three values: the first shows, the other two are extras behind "+2", and
     * their names are in the title and the hidden sentence as plain text.
     */
    public function test_the_rest_are_counted_and_named(): void {
        $context = value_list::export(['Support', 'Billing &amp; Accounts', 'Dev']);

        $this->assertTrue($context['hasmore']);
        $this->assertSame(2, $context['morecount']);
        $this->assertSame('+2', $context['morelabel']);
        $this->assertSame('Billing & Accounts, Dev', $context['moretitle']);
        $this->assertSame('and 2 more: Billing & Accounts, Dev', $context['moresr']);
        $this->assertSame([false, true, true], array_column($context['values'], 'extra'));
        // The formatted value is handed on untouched, for triple braces.
        $this->assertSame('Billing &amp; Accounts', $context['values'][1]['value']);
    }

    /**
     * No values: nothing to render, so the template's own empty text shows.
     */
    public function test_no_values(): void {
        $context = value_list::export([]);

        $this->assertFalse($context['hasvalues']);
        $this->assertFalse($context['hasmore']);
        $this->assertSame([], $context['values']);
    }
}

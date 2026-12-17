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
 * The product card, asserted on the templates and the component.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_moodesk\output;

/**
 * One card in the product, and it is flat (redesign 2.5).
 *
 * Every frame of the Figma redesign page draws the same card: surface, a 1px
 * border, a 12px radius, no shadow. Bootstrap's `.card` is a second, different
 * card — its own radius, its own border colour, and on two screens a
 * `shadow-sm` beside it — so the product's templates use `.mhd-card` instead,
 * and a shadow is kept for what floats over the page.
 *
 * The CSAT survey pages are the exception, and named: they are public pages a
 * requester opens from an email, printed by Moodle's own page outside the
 * mooDesk shell, and they keep Moodle's look on purpose.
 *
 * @package   local_moodesk
 * @copyright 2026 Digital Mood
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class card_markup_test extends \basic_testcase {
    /** @var string[] Templates that are allowed Bootstrap's card, with the reason above. */
    private const EXEMPT = ['csat_survey.mustache', 'csat_survey_submitted.mustache'];

    /**
     * No product template uses Bootstrap's card.
     */
    public function test_no_template_uses_the_bootstrap_card(): void {
        $offenders = [];
        foreach ($this->templates() as $path) {
            if (in_array(basename($path), self::EXEMPT, true)) {
                continue;
            }
            // Only class attributes: comments may name the Bootstrap class.
            preg_match_all('/class="([^"]*)"/', (string) file_get_contents($path), $matches);
            foreach ($matches[1] as $classes) {
                $tokens = preg_split('/\s+/', trim($classes));
                if (array_intersect($tokens, ['card', 'card-body', 'card-header', 'card-footer'])) {
                    $offenders[] = basename(dirname($path, 2)) . '/' . basename($path);
                    break;
                }
            }
        }

        $this->assertSame([], $offenders, 'Bootstrap card in: ' . implode(' | ', $offenders));
    }

    /**
     * The card component itself casts no shadow.
     */
    public function test_the_card_is_flat(): void {
        $source = (string) preg_replace('|//.*$|m', '', (string) file_get_contents(
            __DIR__ . '/../../scss/components/_cards.scss'
        ));
        $start = strpos($source, '.mhd-card {');
        $this->assertNotFalse($start, 'The card rule exists.');
        $rule = substr($source, $start, (int) strpos($source, '}', $start) - $start);

        $this->assertStringContainsString('border-radius: v.$mhd-radius-card;', $rule);
        $this->assertStringNotContainsString('box-shadow', $rule);
    }

    /**
     * The templates of both plugins.
     *
     * @return string[] Absolute paths.
     */
    private function templates(): array {
        $paths = [];
        foreach ([__DIR__ . '/../../templates', __DIR__ . '/../../../moodeskpro/templates'] as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
            foreach ($it as $file) {
                if ($file->isFile() && $file->getExtension() === 'mustache') {
                    $paths[] = $file->getPathname();
                }
            }
        }
        sort($paths);

        return $paths;
    }
}

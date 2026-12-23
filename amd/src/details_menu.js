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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Menu behaviour for a native <details> disclosure marked `data-mhd-menu`.
 *
 * The element already opens and closes by itself, with or without this module,
 * and keyboard users reach every item with Tab. What it does not do is what a
 * menu is expected to: close when the pointer goes elsewhere, close on Escape
 * and hand focus back to its toggle, and close once an item has been chosen.
 *
 * The listeners sit on the document, so markup that arrives later (the ticket
 * drawer replaces the whole detail on every load) is covered without wiring it
 * again. init() is idempotent.
 *
 * @module     local_moodesk/details_menu
 * @copyright  2026 Digital Mood LLC.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const SELECTOR = 'details[data-mhd-menu]';

let initialised = false;

/**
 * Close every open menu except the one given.
 *
 * @param {Element|null} keep The menu to leave alone, if any.
 */
const closeOthers = (keep) => {
    document.querySelectorAll(`${SELECTOR}[open]`).forEach((menu) => {
        if (menu !== keep) {
            menu.open = false;
        }
    });
};

/**
 * Start listening. Safe to call on every render.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;

    document.addEventListener('click', (e) => {
        const menu = e.target.closest(SELECTOR);
        closeOthers(menu);
        // A choice made inside the list closes the menu; the toggle itself is
        // left to the browser.
        if (menu && menu.open && !e.target.closest('summary') && e.target.closest('.mhd-menu__item')) {
            menu.open = false;
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') {
            return;
        }
        const menu = document.activeElement ? document.activeElement.closest(`${SELECTOR}[open]`) : null;
        if (!menu) {
            return;
        }
        // Escape belongs to the menu here, not to the drawer behind it.
        e.stopPropagation();
        menu.open = false;
        menu.querySelector('summary').focus();
    }, true);
};

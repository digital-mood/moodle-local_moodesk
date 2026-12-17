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
 * mooDesk's own calendar for `<input type="date">` inside the shell.
 *
 * The browser's date picker is drawn by the browser (Chrome) or the operating
 * system, so no stylesheet can make it look like mooDesk's dropdown panels.
 * This keeps the native field, which still holds the value, submits with its
 * form and can be typed into, and replaces only its popup: the native picker
 * indicator is hidden and a calendar button opens a panel styled like the
 * filter dropdowns (components/_datepicker.scss).
 *
 * The panel is a non-modal dialog with a date grid. Keyboard: arrows move a
 * day or a week, Home and End go to the start or end of the week, Page Up and
 * Page Down change the month (with Shift, the year), Enter or Space pick the
 * focused day, Escape closes and returns focus to the button. Alt+Down in the
 * field opens the panel, as it opens the native one.
 *
 * Month and weekday names come from Intl for the page language; the week
 * starts on the locale's first day where the browser knows it, else Monday.
 *
 * @module     local_moodesk/datepicker
 * @copyright  2026 Digital Mood
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {get_strings as getStrings} from 'core/str';

const ENHANCED = 'mhdDatepicker';
let strings = null;
let idcounter = 0;

/**
 * Parse an ISO date (yyyy-mm-dd) as a local date.
 *
 * @param {string} value
 * @returns {Date|null}
 */
const parse = (value) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    if (!m) {
        return null;
    }
    const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
    return isNaN(d.getTime()) ? null : d;
};

/**
 * Format a local date as yyyy-mm-dd.
 *
 * @param {Date} d
 * @returns {string}
 */
const iso = (d) => {
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
};

/**
 * Escape text for an HTML attribute or text node.
 *
 * @param {string} text
 * @returns {string}
 */
const esc = (text) => String(text).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[c]));

const sameDay = (a, b) => a && b && iso(a) === iso(b);

const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);

/**
 * The same day in another month, clamped to that month's length.
 *
 * @param {Date} d
 * @param {number} n Months to add (negative to go back).
 * @returns {Date}
 */
const addMonths = (d, n) => {
    const target = new Date(d.getFullYear(), d.getMonth() + n, 1);
    const last = new Date(target.getFullYear(), target.getMonth() + 1, 0).getDate();
    target.setDate(Math.min(d.getDate(), last));
    return target;
};

/**
 * The page language as a BCP 47 tag Intl accepts.
 *
 * @returns {string}
 */
const locale = () => {
    const lang = (document.documentElement.lang || 'en').replace('_', '-');
    try {
        return Intl.getCanonicalLocales(lang)[0];
    } catch (e) {
        return 'en';
    }
};

/**
 * First day of the week for the locale, 0 = Sunday.
 *
 * @param {string} tag
 * @returns {number}
 */
const firstDay = (tag) => {
    try {
        const loc = new Intl.Locale(tag);
        const info = typeof loc.getWeekInfo === 'function' ? loc.getWeekInfo() : loc.weekInfo;
        if (info && info.firstDay) {
            return info.firstDay % 7;
        }
    } catch (e) {
        // Fall through to Monday.
    }
    return 1;
};

/**
 * One enhanced field.
 */
class Picker {
    /**
     * @param {HTMLInputElement} input
     */
    constructor(input) {
        this.input = input;
        this.tag = locale();
        this.weekstart = firstDay(this.tag);
        this.focusdate = null;
        this.build();
    }

    /**
     * Wrap the field and add the button and the (hidden) panel.
     */
    build() {
        const input = this.input;
        const id = `mhd-datepicker-${++idcounter}`;

        this.wrap = document.createElement('span');
        this.wrap.className = 'mhd-datepicker';
        input.parentNode.insertBefore(this.wrap, input);
        this.wrap.appendChild(input);
        input.classList.add('mhd-datepicker__input');

        this.toggle = document.createElement('button');
        this.toggle.type = 'button';
        this.toggle.className = 'mhd-datepicker__toggle';
        this.toggle.setAttribute('aria-haspopup', 'dialog');
        this.toggle.setAttribute('aria-expanded', 'false');
        this.toggle.setAttribute('aria-controls', id);
        this.toggle.setAttribute('aria-label', strings.choose);
        this.toggle.title = strings.choose;
        this.toggle.innerHTML = '<svg class="mhd-datepicker__icon" aria-hidden="true" focusable="false">' +
            '<use href="#mhd-icon-calendar"></use></svg>';
        this.wrap.appendChild(this.toggle);

        this.panel = document.createElement('div');
        this.panel.id = id;
        this.panel.className = 'mhd-datepicker__panel';
        this.panel.setAttribute('role', 'dialog');
        this.panel.hidden = true;
        this.panel.innerHTML = `
            <div class="mhd-datepicker__header">
                <button type="button" class="mhd-datepicker__nav" data-step="-1" aria-label="${esc(strings.prev)}"
                    title="${esc(strings.prev)}"><svg aria-hidden="true" focusable="false"><use href="#mhd-icon-chevron-left"></use></svg></button>
                <span class="mhd-datepicker__title" aria-live="polite"></span>
                <button type="button" class="mhd-datepicker__nav" data-step="1" aria-label="${esc(strings.next)}"
                    title="${esc(strings.next)}"><svg aria-hidden="true" focusable="false"><use href="#mhd-icon-chevron-right"></use></svg></button>
            </div>
            <table class="mhd-datepicker__grid table-reboot" role="grid"><thead><tr></tr></thead><tbody></tbody></table>
            <div class="mhd-datepicker__footer">
                <button type="button" class="mhd-datepicker__action" data-action="clear">${esc(strings.clear)}</button>
                <button type="button" class="mhd-datepicker__action" data-action="today">${esc(strings.today)}</button>
            </div>`;
        this.wrap.appendChild(this.panel);
        this.title = this.panel.querySelector('.mhd-datepicker__title');
        this.title.id = `${id}-title`;
        this.panel.setAttribute('aria-labelledby', this.title.id);
        this.panel.querySelector('table').setAttribute('aria-labelledby', this.title.id);

        // Weekday header, from the locale.
        const row = this.panel.querySelector('thead tr');
        const long = new Intl.DateTimeFormat(this.tag, {weekday: 'long'});
        const short = new Intl.DateTimeFormat(this.tag, {weekday: 'narrow'});
        // 2023-01-01 was a Sunday.
        for (let i = 0; i < 7; i++) {
            const day = new Date(2023, 0, 1 + ((this.weekstart + i) % 7));
            const th = document.createElement('th');
            th.scope = 'col';
            th.abbr = long.format(day);
            th.textContent = short.format(day);
            row.appendChild(th);
        }

        this.wire();
    }

    /**
     * Event listeners.
     */
    wire() {
        this.toggle.addEventListener('click', () => (this.panel.hidden ? this.open() : this.close(true)));

        // The browser's own picker stays shut: the indicator is hidden by CSS,
        // and these cover the ways that remain (a click in Firefox, Alt+Down).
        this.input.addEventListener('click', (e) => e.preventDefault());
        this.input.addEventListener('keydown', (e) => {
            if (e.altKey && e.key === 'ArrowDown') {
                e.preventDefault();
                this.open();
            }
        });

        this.panel.addEventListener('click', (e) => {
            const nav = e.target.closest('[data-step]');
            const action = e.target.closest('[data-action]');
            const day = e.target.closest('[data-date]');
            if (nav) {
                this.show(addMonths(this.focusdate, Number(nav.dataset.step)), false);
            } else if (action && action.dataset.action === 'clear') {
                this.pick(null);
            } else if (action && action.dataset.action === 'today') {
                this.pick(new Date());
            } else if (day && !day.disabled) {
                this.pick(parse(day.dataset.date));
            }
        });

        this.panel.addEventListener('keydown', (e) => this.keydown(e));

        // Leaving the field and its panel closes the panel, as a click outside does.
        this.wrap.addEventListener('focusout', (e) => {
            if (!this.panel.hidden && e.relatedTarget && !this.wrap.contains(e.relatedTarget)) {
                this.close(false);
            }
        });
        document.addEventListener('mousedown', (e) => {
            if (!this.panel.hidden && !this.wrap.contains(e.target)) {
                this.close(false);
            }
        });
    }

    /**
     * Bounds from the field's min and max.
     *
     * @param {Date} d
     * @returns {boolean}
     */
    allowed(d) {
        const min = parse(this.input.min);
        const max = parse(this.input.max);
        return !(min && iso(d) < iso(min)) && !(max && iso(d) > iso(max));
    }

    /**
     * Open on the field's date, or today.
     */
    open() {
        this.panel.hidden = false;
        this.toggle.setAttribute('aria-expanded', 'true');
        this.panel.classList.remove('is-end');
        if (this.panel.getBoundingClientRect().right > document.documentElement.clientWidth - 8) {
            this.panel.classList.add('is-end');
        }
        this.show(parse(this.input.value) || new Date(), true);
    }

    /**
     * Close the panel.
     *
     * @param {boolean} refocus Return focus to the button.
     */
    close(refocus) {
        this.panel.hidden = true;
        this.toggle.setAttribute('aria-expanded', 'false');
        if (refocus) {
            this.toggle.focus();
        }
    }

    /**
     * Render the month holding `date` and put the grid's focus on it.
     *
     * @param {Date} date
     * @param {boolean} focus Move keyboard focus into the grid.
     */
    show(date, focus) {
        this.focusdate = date;
        const selected = parse(this.input.value);
        const today = new Date();
        const first = new Date(date.getFullYear(), date.getMonth(), 1);
        const offset = (first.getDay() - this.weekstart + 7) % 7;
        let day = addDays(first, -offset);

        this.title.textContent = new Intl.DateTimeFormat(this.tag, {month: 'long', year: 'numeric'}).format(first);
        const label = new Intl.DateTimeFormat(this.tag, {dateStyle: 'full'});
        const body = this.panel.querySelector('tbody');
        body.innerHTML = '';
        for (let w = 0; w < 6; w++) {
            const tr = document.createElement('tr');
            for (let i = 0; i < 7; i++) {
                const td = document.createElement('td');
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'mhd-datepicker__day';
                button.dataset.date = iso(day);
                button.textContent = String(day.getDate());
                button.setAttribute('aria-label', label.format(day));
                button.tabIndex = sameDay(day, date) ? 0 : -1;
                if (day.getMonth() !== date.getMonth()) {
                    button.classList.add('is-outside');
                }
                if (sameDay(day, today)) {
                    button.classList.add('is-today');
                    button.setAttribute('aria-current', 'date');
                }
                if (sameDay(day, selected)) {
                    button.classList.add('is-selected');
                    td.setAttribute('aria-selected', 'true');
                }
                if (!this.allowed(day)) {
                    button.disabled = true;
                }
                td.setAttribute('role', 'gridcell');
                td.appendChild(button);
                tr.appendChild(td);
                day = addDays(day, 1);
            }
            body.appendChild(tr);
        }
        if (focus) {
            const current = body.querySelector('[tabindex="0"]');
            if (current) {
                current.focus();
            }
        }
    }

    /**
     * Grid and panel keys.
     *
     * @param {KeyboardEvent} e
     */
    keydown(e) {
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            this.close(true);
            return;
        }
        if (!e.target.closest('[data-date]')) {
            return;
        }
        const d = this.focusdate;
        const back = (d.getDay() - this.weekstart + 7) % 7;
        const moves = {
            ArrowLeft: () => addDays(d, -1),
            ArrowRight: () => addDays(d, 1),
            ArrowUp: () => addDays(d, -7),
            ArrowDown: () => addDays(d, 7),
            Home: () => addDays(d, -back),
            End: () => addDays(d, 6 - back),
            PageUp: () => addMonths(d, e.shiftKey ? -12 : -1),
            PageDown: () => addMonths(d, e.shiftKey ? 12 : 1),
        };
        if (moves[e.key]) {
            e.preventDefault();
            this.show(moves[e.key](), true);
        }
    }

    /**
     * Write the date into the field and tell its listeners.
     *
     * @param {Date|null} date Null clears the field.
     */
    pick(date) {
        if (date && !this.allowed(date)) {
            return;
        }
        this.input.value = date ? iso(date) : '';
        this.input.dispatchEvent(new Event('input', {bubbles: true}));
        this.input.dispatchEvent(new Event('change', {bubbles: true}));
        this.close(false);
        this.input.focus();
    }
}

/**
 * Enhance every date field under a root that is not enhanced yet.
 *
 * @param {ParentNode} root
 */
export const enhance = async (root = document) => {
    const inputs = [...root.querySelectorAll('.moodesk-app input[type="date"], input[type="date"].mhd-datepicker-enable')]
        .filter((input) => !input.dataset[ENHANCED] && !input.disabled && !input.readOnly);
    if (!inputs.length) {
        return;
    }
    if (!strings) {
        const [choose, prev, next, today, clear] = await getStrings([
            {key: 'datepicker_choose', component: 'local_moodesk'},
            {key: 'datepicker_prev', component: 'local_moodesk'},
            {key: 'datepicker_next', component: 'local_moodesk'},
            {key: 'datepicker_today', component: 'local_moodesk'},
            {key: 'datepicker_clear', component: 'local_moodesk'},
        ]);
        strings = {choose, prev, next, today, clear};
    }
    inputs.forEach((input) => {
        input.dataset[ENHANCED] = '1';
        new Picker(input);
    });
};

/**
 * Entry point from app_page.
 */
export const init = () => {
    enhance(document);
};

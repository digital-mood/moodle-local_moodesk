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
 * Saving the ticket's properties from the detail, without a page in between.
 *
 * Every control here is a real <form> that posts to view.php. This module
 * upgrades them, in two shapes:
 *
 *  - **The rail's properties.** The select saves on `change` and the per-row
 *    Save button is hidden, because with auto-save wired it has nothing left to
 *    do.
 *  - **Forms that are submitted as a whole** — the custom field values, undoing
 *    a merge. These keep their button; what changes is that the answer comes
 *    back as JSON instead of as a new page. Only inside the drawer, where a
 *    redirect would take the panel down; on the canonical page they post the
 *    ordinary way, exactly as they always did.
 *
 * The markup chooses the transport. A form that declares `data-mhd-method` is
 * sent through core/ajax to that web service function, with the form's fields
 * as its arguments; one that also declares `data-mhd-formdata` sends the ticket
 * and the whole form, serialised, instead (formDataArgs()).
 *
 * A form without `data-mhd-method` is not sent over AJAX: it posts the normal
 * way and the page reloads. One that declares `data-mhd-ajax` instead is the
 * markup of a plugin released before mooDesk 3.1.0; it gets the field
 * `mhdlegacyform`, so the page can record the use for System health
 * (markLegacy()).
 *
 * Without JavaScript, and whenever the AJAX call fails, that same form submits
 * the normal way — the server re-runs every capability, transition and
 * validation rule either way, so the shortcut can never save something the slow
 * path would have refused.
 *
 * Idempotent by design: the ticket detail drawer re-runs init() every time it
 * loads a ticket, over freshly injected markup.
 *
 * @module     local_moodesk/sidebar_actions
 * @copyright  2026 Digital Mood LLC.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Pending from 'core/pending';
import * as Toast from 'local_moodesk/toast';
import {notifyChanged} from 'local_moodesk/ticket_list';
import {requestReload, setSubmitting} from 'local_moodesk/ticket_detail_drawer';

const SELECTORS = {
    autosave: 'form[data-mhd-autosave]',
    confirm: 'form[data-mhd-confirm]',
    submit: 'form[data-mhd-submit]',
    select: 'select',
    saved: '[data-region="mhd-prop-saved"]',
    detail: '[data-region="mhd-detail"]',
    drawer: '[data-region="mhd-detail-drawer"]',
    submits: 'input[type="submit"], button[type="submit"]',
};

const BOUND = 'mhdBound';
const BOUND_CONFIRM = 'mhdBoundConfirm';
const BOUND_SUBMIT = 'mhdBoundSubmit';
const SAVED_TIMEOUT = 2000;

/**
 * The action a form runs: its `action` field, the name both transports have always used.
 *
 * @param {HTMLFormElement} form
 * @return {string}
 */
const actionOf = (form) => {
    const field = form.elements.namedItem('action');
    return field ? field.value : (form.dataset.mhdAutosave || form.dataset.mhdSubmit || '');
};

/**
 * The arguments of a web service call, from the form's fields.
 *
 * Every field but `action` and `sesskey`, by name: the forms are written with
 * the function's parameter names. A <select> left on an empty option sends 0,
 * explicitly, which is "none" for the assignee and the department; the
 * functions require the value, so leaving it out would be refused rather than
 * read as "none". Only selects: an empty text field is sent as it is.
 *
 * @param {HTMLFormElement} form
 * @return {object}
 */
const formArgs = (form) => {
    const args = {};
    new FormData(form).forEach((value, name) => {
        if (name === 'action' || name === 'sesskey') {
            return;
        }
        const field = form.elements.namedItem(name);
        args[name] = (value === '' && field && field.tagName === 'SELECT') ? '0' : value;
    });
    return args;
};

/**
 * The arguments of a web service call that takes the form whole.
 *
 * For a form whose field names are not fixed — the custom fields of a ticket,
 * named after the fields a site has configured — so no function could declare
 * them as parameters. The function takes `ticketid` and `jsonformdata`: every
 * field but `action` and `sesskey`, URL-encoded, the way core sends a dynamic
 * form. Values travel as the browser would post them, with no substitution.
 * The reply composer (reply_submit.js) sends its form the same way.
 *
 * @param {HTMLFormElement} form
 * @param {Element|null} [submitter] The button that submitted the form, when it is named.
 * @return {object}
 */
export const formDataArgs = (form, submitter = null) => {
    const data = new FormData(form);
    // A named submit button is part of what the browser would post, and only
    // the one that was pressed: "Send and set Pending" in the composer.
    if (submitter && submitter.name) {
        data.set(submitter.name, submitter.value);
    }
    data.delete('action');
    data.delete('sesskey');
    return {
        ticketid: data.get('ticketid'),
        jsonformdata: new URLSearchParams(data).toString()
    };
};

/**
 * A failed send, and whether the server answered it.
 *
 * @param {string}  message What to say, if the server said something.
 * @param {boolean} answered True when the server answered and refused; false when it never answered.
 * @return {Error}
 */
const failure = (message, answered) => {
    const err = new Error(message);
    err.answered = answered;
    return err;
};

/**
 * Send a form to the web service function its markup declares.
 *
 * Says whether the server answered: a refusal belongs on screen, while a call
 * that never got an answer falls back to the plain POST.
 *
 * Through core/ajax both cases reject the promise. A refusal rejects with the
 * exception the server sent, which carries an `errorcode`; a transport failure
 * rejects with whatever jQuery gave, never an object with `errorcode`. An
 * expired session never gets here: core/ajax sends the browser to the login page.
 *
 * @param {HTMLFormElement} form A form with `data-mhd-method`.
 * @return {Promise<object>}
 */
const send = async(form) => {
    let result;
    try {
        const args = form.hasAttribute('data-mhd-formdata') ? formDataArgs(form) : formArgs(form);
        result = await Ajax.call([{methodname: form.dataset.mhdMethod, args: args}])[0];
    } catch (err) {
        const answered = Boolean(err && typeof err === 'object' && err.errorcode);
        throw failure(answered ? (err.message || '') : String(err || ''), answered);
    }
    return Object.assign({}, result, {success: true, action: actionOf(form)});
};

/**
 * Mark a form in the markup of a plugin released before mooDesk 3.1.0.
 *
 * Such a form declares `data-mhd-ajax` (the endpoint that went in 3.2.0) and no
 * `data-mhd-method`. It posts the normal way; the field added here tells the
 * page to record the use, so System health can say that the plugin needs
 * updating. Any other form is left as it is.
 *
 * @param {HTMLFormElement} form
 */
const markLegacy = (form) => {
    if (form.dataset.mhdMethod || form.dataset.mhdAjax === undefined
            || form.elements.namedItem('mhdlegacyform')) {
        return;
    }
    const field = document.createElement('input');
    field.type = 'hidden';
    field.name = 'mhdlegacyform';
    field.value = '1';
    form.appendChild(field);
};

/**
 * Reflect a saved value in the header and the Details card, so the screen never
 * contradicts itself.
 *
 * @param {Element} root Detail root the form belongs to.
 * @param {object}  data The answer, as send() shapes it.
 * @param {Element} form The property form that was saved.
 */
const applyResponse = (root, data, form) => {
    const badge = (id) => root.querySelector('#' + id) || document.getElementById(id);

    switch (data.action) {
        case 'status': {
            const el = badge('mhd-status-badge');
            if (el) {
                el.className = el.className.replace(/mhd-pill--status-\d+/, 'mhd-pill--status-' + data.newstatus);
                el.textContent = data.statuslabel;
            }
            break;
        }
        case 'priority': {
            // The priority icon (local_moodesk/priority_indicator): Low lights one
            // bar, Urgent all four, as ticket_list_results::priority_bars() draws it.
            const holder = badge('mhd-priority-badge');
            const icon = holder ? holder.querySelector('.mhd-priority') : null;
            if (icon) {
                const level = parseInt(data.newpriority, 10);
                icon.className = icon.className.replace(/mhd-priority--\d+/, 'mhd-priority--' + level);
                icon.title = data.prioritylabel;
                const label = icon.querySelector('.mhd-priority__label');
                if (label) {
                    label.textContent = data.prioritylabel;
                }
                const lit = Math.max(1, Math.min(4, level + 1));
                icon.querySelectorAll('.mhd-priority__bar').forEach((bar, i) => {
                    bar.classList.toggle('is-lit', i < lit);
                });
            }
            break;
        }
        case 'updatecategory':
        case 'department': {
            // The read-only row shows what the select now holds.
            const region = data.action === 'department' ? 'mhd-details-department' : 'mhd-details-category';
            const cell = root.querySelector(`[data-region="${region}"]`);
            const select = form ? form.querySelector(SELECTORS.select) : null;
            if (cell && select && select.selectedOptions.length) {
                cell.textContent = select.selectedOptions[0].textContent.trim();
            }
            break;
        }
        default:
            break;
    }
};

/**
 * Rebuild the status select around the state the ticket is now in.
 *
 * The placeholder always shows where the ticket stands and the options are the
 * transitions legal from there. Without this the select would keep offering the
 * previous state's moves, and the next selection would be refused by the
 * service — correctly, but after the fact.
 *
 * @param {Element} form
 * @param {object}  data The answer to a status change, as send() shapes it.
 */
const refreshStatusOptions = (form, data) => {
    const select = form.querySelector(SELECTORS.select);
    if (!select || !Array.isArray(data.transitions)) {
        return;
    }

    select.textContent = '';

    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.disabled = true;
    placeholder.selected = true;
    placeholder.textContent = data.statuslabel;
    select.appendChild(placeholder);

    data.transitions.forEach((transition) => {
        const option = document.createElement('option');
        option.value = transition.value;
        option.textContent = transition.label;
        select.appendChild(option);
    });
};

/**
 * Flash the inline "Saved" marker next to a property.
 *
 * @param {Element} form
 */
const flashSaved = (form) => {
    const marker = form.querySelector(SELECTORS.saved);
    if (!marker) {
        return;
    }
    marker.hidden = false;
    setTimeout(() => {
        marker.hidden = true;
    }, SAVED_TIMEOUT);
};

/**
 * Send one property change.
 *
 * @param {Element} form The property form.
 * @return {Promise<void>}
 */
const save = async(form) => {
    const root = form.closest(SELECTORS.detail) || document;
    const select = form.querySelector(SELECTORS.select);

    // The status select opens on a disabled placeholder carrying the current
    // state; there is nothing to save until the user picks a real transition.
    if (select && select.value === '') {
        return;
    }

    // No web service function to call: post the change and let the page reload.
    if (!form.dataset.mhdMethod) {
        markLegacy(form);
        form.classList.add('is-saving');
        form.submit();
        return;
    }

    form.classList.add('is-saving');

    // Held until the answer is applied, so anything waiting for the page to
    // settle (Behat's "page is ready", above all) waits for the save too.
    const pending = new Pending('local_moodesk/sidebar_actions:save');

    try {
        const data = await send(form);

        applyResponse(root, data, form);
        if (data.action === 'status') {
            refreshStatusOptions(form, data);
        }
        if (select) {
            select.dataset.mhdCommitted = select.value;
        }
        flashSaved(form);

        // One message for every property: the rail already says which row was
        // touched, and six near-identical strings would say nothing more.
        const holder = form.closest('[data-mhd-toast-saved]');
        if (holder) {
            Toast.show(holder.dataset.mhdToastSaved, 'success');
        }

        // Say that the ticket changed, not what changed about it. Anything
        // rendered from this ticket's stored state — the list behind this panel,
        // today — decides for itself what to do with that, and a property added
        // to this rail later needs no line here. Raised once, from the one place
        // all six properties already funnel through.
        const ticketid = form.querySelector('input[name="ticketid"]');
        notifyChanged(ticketid ? ticketid.value : null, 'sidebar_actions', data.action);
    } catch (err) {
        window.console.warn('local_moodesk sidebar_actions: property save failed.', err);

        // Whether the server answered at all. A refusal is a decision and belongs
        // on screen; a transport failure is not, and falls back to the plain POST.
        if (err.answered === false) {
            // Transport failure: hand the change to the plain POST, which runs
            // the same action through the same server-side checks.
            form.submit();
            return;
        }

        // The server refused. Put the control back where the ticket actually
        // is, and say so — resubmitting would only reach the same refusal, as
        // an error page, with the drawer gone.
        if (select && select.dataset.mhdCommitted !== undefined) {
            select.value = select.dataset.mhdCommitted;
        }
        const holder = form.closest('[data-mhd-toast-failed]');
        if (holder) {
            Toast.show(holder.dataset.mhdToastFailed, 'error');
        }
    } finally {
        pending.resolve();
    }

    form.classList.remove('is-saving');
};

/**
 * Submit one whole form and keep the panel where it is.
 *
 * The same shape as save() above, with one difference that matters: some of
 * these change what the ticket *is* — undoing a merge takes a whole conversation
 * back out of the thread — and no amount of patching the DOM can be trusted to
 * match what the server now holds. Those forms say so with `data-mhd-reload`,
 * and the drawer re-reads the ticket instead.
 *
 * @param {Element} form
 * @return {Promise<void>}
 */
const submitForm = async(form) => {
    const ticketinput = form.querySelector('input[name="ticketid"]');
    const reload = form.hasAttribute('data-mhd-reload');

    const buttons = form.querySelectorAll(SELECTORS.submits);
    buttons.forEach((button) => {
        button.disabled = true;
    });
    form.classList.add('is-saving');

    // The reply guard must not challenge a request that is already on its way.
    setSubmitting(true);

    // See save(): released once the answer is handled, whichever way it went.
    const pending = new Pending('local_moodesk/sidebar_actions:submit');

    try {
        const data = await send(form);

        setSubmitting(false);

        if (data.message) {
            Toast.show(data.message, 'success');
        }

        notifyChanged(ticketinput ? ticketinput.value : null, 'sidebar_actions', data.action);

        if (reload) {
            // keepdraft: this was not the sending of a reply, so a message the
            // user had half-written is still theirs and survives the re-render.
            requestReload({keepdraft: true});
            return;
        }

        buttons.forEach((button) => {
            button.disabled = false;
        });
        form.classList.remove('is-saving');
    } catch (err) {
        window.console.warn('local_moodesk sidebar_actions: submit failed.', err);

        if (err.answered === false) {
            // Transport failure: the plain POST runs the same action through the
            // same server-side checks. It leaves the drawer, which is the cost
            // of not silently dropping what the user asked for.
            form.submit();
            return;
        }

        setSubmitting(false);
        buttons.forEach((button) => {
            button.disabled = false;
        });
        form.classList.remove('is-saving');

        // The server refused, and its refusal names the rule that stopped it.
        const holder = form.closest('[data-mhd-toast-failed]');
        Toast.show(err.message || (holder ? holder.dataset.mhdToastFailed : ''), 'error');
    } finally {
        pending.resolve();
    }
};

/**
 * Wire auto-save, confirmations and whole-form submits. Safe to call repeatedly.
 */
export const init = () => {
    // Destructive actions ask before they run. The guard is advisory: without
    // JavaScript the POST still goes through, and the server-side capability
    // and TTL checks are what actually decide whether it lands.
    //
    // Bound first, so that a form which is both confirmed and sent over AJAX
    // gets its question asked before anything is sent — the submit handler
    // below stands down when this one has cancelled the event.
    document.querySelectorAll(SELECTORS.confirm).forEach((form) => {
        if (form.dataset[BOUND_CONFIRM]) {
            return;
        }
        form.dataset[BOUND_CONFIRM] = '1';
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.mhdConfirm)) {
                event.preventDefault();
            }
        });
    });

    // Whole-form submits, in the drawer only: on the canonical page these post
    // normally, land on the ticket and show their confirmation there, which is
    // what they have always done and what the no-JS path still does.
    document.querySelectorAll(SELECTORS.submit).forEach((form) => {
        if (form.dataset[BOUND_SUBMIT]) {
            return;
        }

        // A form with no web service function posts the ordinary way, anywhere.
        // A plugin's pre-3.1.0 form is marked on its way out (markLegacy()).
        if (!form.dataset.mhdMethod) {
            form.dataset[BOUND_SUBMIT] = '1';
            form.addEventListener('submit', (event) => {
                if (!event.defaultPrevented) {
                    markLegacy(form);
                }
            });
            return;
        }

        if (!form.closest(SELECTORS.drawer)) {
            return;
        }
        form.dataset[BOUND_SUBMIT] = '1';

        form.addEventListener('submit', (event) => {
            // A confirmation already said no, or the browser's own validation
            // did. Either way this send does not happen.
            if (event.defaultPrevented) {
                return;
            }
            event.preventDefault();
            submitForm(form);
        });
    });

    document.querySelectorAll(SELECTORS.autosave).forEach((form) => {
        if (form.dataset[BOUND]) {
            return;
        }
        form.dataset[BOUND] = '1';

        // Hiding the Save button is what makes auto-save honest: it is the one
        // signal that the change is committed on selection, and it only ever
        // disappears once this handler is actually attached.
        form.classList.add('mhd-prop--autosave');

        const select = form.querySelector(SELECTORS.select);
        if (select) {
            // Where the ticket actually is, to fall back to if a save is
            // refused. The status select starts on its disabled placeholder.
            select.dataset.mhdCommitted = select.value;
            select.addEventListener('change', () => save(form));
        }

        // The button survives for keyboard users who submit before the change
        // event lands, and for the no-JS fallback path.
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            save(form);
        });
    });
};

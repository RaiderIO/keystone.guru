// ---------------------------------------------------------------------------
// Tom Select backing for the project's `.selectpicker` convention (#3420).
//
// Blades and handlebars templates keep the bootstrap-select-era markup — a
// `<select class="selectpicker">` with data attributes — and this module
// interprets those attributes when driving Tom Select:
// - data-live-search="true"          -> search input inside the dropdown
// - data-content="<html>" on options -> HTML rendering of options/items
// - title / data-none-selected-text  -> placeholder
// - data-width                       -> explicit width on the wrapper
// - multiple                         -> tags UI with remove buttons
// - hidden <option> (display: none)  -> left out of the dropdown unless selected
//
// refreshSelectPickers() initializes any new `.selectpicker` elements and
// syncs already-initialized ones with their underlying <select>. The option
// list is only rebuilt when the option set in the DOM actually changed:
// Tom Select moves selected <option> elements to the end of the <select> on
// every selection (updateOriginalInput), so blindly re-importing on each
// refresh would slowly scramble the dropdown order.
// ---------------------------------------------------------------------------

// The CJS dist exposes the constructor as the `default` export
const TomSelect = require('tom-select').default;

/**
 * A Tom Select instance with the state this module keeps on it.
 *
 * @typedef {InstanceType<typeof TomSelect> & {
 *     selectpickerFingerprint?: string,
 *     selectpickerHiddenOptions?: Record<string, any>,
 *     selectpickerUpdateCountSummary?: () => void
 * }} SelectPicker
 */

const FIELD_SEPARATOR = '\u001f';
const OPTION_SEPARATOR = '\u001e';

/**
 * Order- and group-insensitive fingerprint of the select's options, mirroring
 * Tom Select's own DOM import rules (empty-value options are skipped unless
 * allowEmptyOption).
 *
 * It intentionally excludes the option's optgroup. Tom Select's
 * updateOriginalInput moves each selected <option> out of its <optgroup> to the
 * top level of the <select> on every selection - so, exactly like option order
 * (hence parts.sort()), group membership is something Tom Select mutates on its
 * own. Fingerprinting it would flip the fingerprint on every selection and
 * trigger a spurious rebuild that re-imports the mangled DOM, permanently
 * stripping options of their grouping.
 *
 * @param {HTMLSelectElement} select
 * @param {boolean} allowEmptyOption
 * @returns {string}
 */
function getOptionSetFingerprint(select, allowEmptyOption) {
    const parts = [];

    for (const option of select.options) {
        if (option.value === '' && !allowEmptyOption) {
            continue;
        }

        parts.push([option.value, option.text, option.dataset.content ?? '', option.disabled ? '1' : '0']
            .join(FIELD_SEPARATOR));
    }

    return parts.sort().join(OPTION_SEPARATOR);
}

/**
 * Translates the bootstrap-select-era markup of a `.selectpicker` element
 * into Tom Select settings.
 *
 * @param {HTMLSelectElement} select
 * @returns {Object}
 */
function getSelectPickerSettings(select) {
    const liveSearch = select.dataset.liveSearch === 'true';

    const plugins = [];
    if (liveSearch) {
        plugins.push('dropdown_input');
    }
    if (select.multiple) {
        plugins.push('remove_button');
    }

    const settings = {
        plugins: plugins,
        // Keep selected options in the dropdown (bootstrap-select parity) instead of Tom Select's
        // default of removing them: it's the only way to deselect once the count summary collapses
        // the removable tags, and initSelectPicker() makes clicking a selected option toggle it off.
        hideSelected: select.multiple ? false : undefined,
        // The default (50) truncates large lists such as the NPC selects
        maxOptions: null,
        allowEmptyOption: select.querySelector('option[value=""]') !== null,
        placeholder: select.getAttribute('title') ?? select.dataset.noneSelectedText ?? undefined,
        render: {
            // data-content is server-generated HTML (image/icon options), never user input
            option: (data, escape) => `<div>${data.content ?? escape(data.text)}</div>`,
            item: (data, escape) => `<div>${data.content ?? escape(data.text)}</div>`,
        },
    };

    if (!liveSearch) {
        // Without live search there is nothing to type - render a plain dropdown
        settings.controlInput = null;
    }

    return settings;
}

/**
 * Restores bootstrap-select's `data-selected-text-format="count > N"` behaviour for multi selects:
 * once more than N options are selected, the individual tags are replaced by a single "N <label>"
 * summary (from `data-count-selected-text`, with `{0}` as the count) so a large selection cannot
 * bloat the control's height - the routes filter defaults its whole attributes list to selected.
 * Below the threshold the normal tags are shown. The collapse is a class + data attribute the
 * stylesheet renders via `::after`; the updater is stored on the instance so refreshSelectPicker()
 * - which sets values silently, bypassing the `change` event - can re-run it.
 *
 * @param {SelectPicker} instance
 * @param {HTMLSelectElement} select
 */
function setupSelectedCountSummary(instance, select) {
    const format = select.dataset.selectedTextFormat;
    if (!select.multiple || !format) {
        return;
    }

    const thresholdMatch = /count(?:\s*>\s*(\d+))?/.exec(format);
    if (thresholdMatch === null) {
        return;
    }
    const threshold = thresholdMatch[1] !== undefined ? parseInt(thresholdMatch[1], 10) : 0;
    const countTemplate = select.dataset.countSelectedText ?? '{0}';

    const update = () => {
        const collapsed = instance.items.length > threshold;
        instance.control.classList.toggle('ts-count-summary', collapsed);
        if (collapsed) {
            instance.control.dataset.countSummary = countTemplate.replace('{0}', String(instance.items.length));
        } else {
            delete instance.control.dataset.countSummary;
        }
    };

    instance.selectpickerUpdateCountSummary = update;
    instance.on('change', update);
    update();
}

/**
 * With `hideSelected: false`, a selected option stays in the dropdown but Tom Select only ever ADDS
 * on click (onOptionSelect -> addItem), so it can never be unselected there. Make a click on an
 * already-selected option toggle it OFF instead - the deselect path bootstrap-select had, and the
 * only way to unselect once the count summary hides the removable tags. Runs in the capture phase so
 * it pre-empts Tom Select's own bubble-phase click -> addItem for the deselect case only.
 *
 * @param {SelectPicker} instance
 */
function setupToggleDeselect(instance) {
    instance.dropdown_content.addEventListener('click', (evt) => {
        /** @type {HTMLElement|null} */
        const optionEl = /** @type {HTMLElement} */ (evt.target).closest('[data-selectable]');
        if (optionEl === null || !instance.items.includes(optionEl.dataset.value)) {
            return;
        }
        instance.removeItem(optionEl.dataset.value);
        instance.refreshOptions(instance.isOpen);
        evt.preventDefault();
        evt.stopImmediatePropagation();
    }, true);
}

/**
 * Tom Select points the select's label at its own control, which is a <div> unless the control holds a text input -
 * and a label cannot be for a <div>, so the `for` names nothing. The control already takes its name from the label
 * through aria-labelledby and Tom Select focuses it on a label click, so the dangling `for` is dropped.
 *
 * @param {HTMLSelectElement} select
 */
function dropDanglingLabelFor(select) {
    const controlId = `${select.id}-ts-control`;
    document.querySelectorAll(`label[for="${CSS.escape(controlId)}"]`).forEach((/** @type {HTMLLabelElement} */ label) => {
        if (label.control === null) {
            label.removeAttribute('for');
        }
    });
}

/**
 * @param {HTMLSelectElement} select
 * @returns {string[]}
 */
function getSelectedValues(select) {
    return Array.from(select.selectedOptions, (option) => option.value);
}

/**
 * Tom Select imports every <option>, so a hidden one (bootstrap-select's way of filtering a list, still used by
 * the party composition) would stay in the dropdown. Hidden options are taken out of the instance and kept aside,
 * and put back with their original `$order` once shown again: a fingerprint rebuild instead would re-import the
 * <select> in the order Tom Select scrambled it to. A selected option stays, or its item would vanish.
 *
 * @param {SelectPicker} instance
 * @param {HTMLSelectElement} select
 * @param {string[]} selectedValues
 */
function syncHiddenOptions(instance, select, selectedValues) {
    instance.selectpickerHiddenOptions ??= {};

    for (const option of select.options) {
        const value = option.value;
        const hidden = (option.hidden || option.style.display === 'none') && !selectedValues.includes(value);

        if (hidden && instance.options[value] !== undefined) {
            instance.selectpickerHiddenOptions[value] = instance.options[value];
            instance.removeOption(value, true);
        } else if (!hidden && instance.selectpickerHiddenOptions[value] !== undefined) {
            instance.addOption(instance.selectpickerHiddenOptions[value]);
            delete instance.selectpickerHiddenOptions[value];
        }
    }
}

/**
 * @param {HTMLSelectElement} select
 * @returns {SelectPicker}
 */
function initSelectPicker(select) {
    /** @type {SelectPicker} */
    const instance = new TomSelect(select, getSelectPickerSettings(select));
    instance.selectpickerFingerprint = getOptionSetFingerprint(select, instance.settings.allowEmptyOption);
    syncHiddenOptions(instance, select, getSelectedValues(select));

    if (select.dataset.width) {
        instance.wrapper.style.width = select.dataset.width;
    }

    // Leaflet popups (the map's enemy/object edit popups) call L.DomEvent.disableClickPropagation on
    // their content, which stops `mousedown` before it bubbles to document. Tom Select retains focus
    // via a document-level mousedown handler that preventDefaults; suppressed, the control focuses on
    // mousedown and the ensuing click toggles the just-opened dropdown shut - so a single click can't
    // open it (you'd have to hold and drag to select). Re-assert that focus retention on the wrapper,
    // which lives inside the popup and runs before Leaflet stops the event. Mirrors Tom Select's own
    // doc_mousedown: keep the caret-positioning exception for an open search input.
    if (select.closest('.leaflet-popup')) {
        instance.wrapper.addEventListener('mousedown', (evt) => {
            if (evt.target === instance.control_input && instance.isOpen) {
                evt.stopPropagation();
            } else {
                evt.preventDefault();
                evt.stopPropagation();
            }
        });
    }

    if (select.multiple) {
        setupToggleDeselect(instance);
    }
    setupSelectedCountSummary(instance, select);
    if (select.id) {
        dropDanglingLabelFor(select);
    }

    return instance;
}

/**
 * Syncs an initialized instance with its underlying <select>: value and
 * disabled state always, the option list only when it actually changed.
 *
 * @param {HTMLSelectElement} select
 */
function refreshSelectPicker(select) {
    const instance = select.tomselect;

    const fingerprint = getOptionSetFingerprint(select, instance.settings.allowEmptyOption);
    // Captured up front: clear() below rewrites the <select>'s selection (removeItem -> updateOriginalInput)
    const selectedValues = getSelectedValues(select);
    if (fingerprint !== instance.selectpickerFingerprint) {
        // The <select>'s contents were replaced - rebuild the option list from the DOM.
        // sync() only ever adds options (setupOptions -> addOptions), so clear everything
        // first, and restore the captured selection after the rebuild.
        instance.clear(true);
        instance.clearOptions(() => false);
        instance.clearOptionGroups();
        instance.selectpickerHiddenOptions = {};
        // sync() also adopts the <select>'s disabled state (enable()/disable()), like the else branch does by hand
        instance.sync();
        instance.setValue(selectedValues, true);
        syncHiddenOptions(instance, select, selectedValues);
        instance.selectpickerFingerprint = fingerprint;
    } else {
        // Same option set - still adopt external value/disabled changes ($select.val(), .prop('disabled'))
        syncHiddenOptions(instance, select, selectedValues);
        instance.setValue(selectedValues, true);
        if (select.disabled) {
            instance.disable();
        } else {
            instance.enable();
        }
    }

    // setValue() above is silent (no change event), so refresh the count summary explicitly.
    instance.selectpickerUpdateCountSummary?.();
}

/**
 * Initializes all new `.selectpicker` selects on-screen and refreshes all existing ones
 **/
function refreshSelectPickers() {
    document.querySelectorAll('select.selectpicker').forEach((/** @type {HTMLSelectElement} */ select) => {
        if (select.tomselect) {
            refreshSelectPicker(select);
        } else {
            initSelectPicker(select);
        }
    });
}

module.exports = {getOptionSetFingerprint, getSelectPickerSettings, initSelectPicker, refreshSelectPicker, refreshSelectPickers};

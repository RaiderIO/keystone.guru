import type {Sortable, SortableEventNames} from '@shopify/draggable';
import {InlineCode} from '../../inlinecode.ts';

export interface CommonFormsOrderedSelectOptions {
    /** The <ol> holding the chosen items, in posting order. */
    listSelector: string;
    /** <template> holding one blank list item. */
    templateSelector: string;
    /** Select listing every item that may be added. */
    addSelectSelector: string;
    /** Button adding the item chosen in the add select. */
    addButtonSelector: string;
    /** Shown instead of the list while it is empty. */
    emptySelector: string;
    /** The "n / max" counter. */
    countSelector: string;
    /** The note shown once the list holds max items. */
    fullSelector: string;
    /** The note shown while the list holds more than itemMax items. */
    overSelector: string;
    /** Polite live region announcing every change. */
    statusSelector: string;
    max: number;
    /** Report changes as events on the root instead of adding from the select. */
    ajax: boolean;
    /** The control's root element, which the ajax mode events are fired on. */
    rootSelector: string;
    /** What counts towards max in ajax mode, when that is more than this list. */
    fullCount: number | null;
    /** Most items this list itself may hold, when that is below max. */
    itemMax: number | null;
    /** Translation key of the over-itemMax note, given :max. */
    itemOverKey: string;
    /** Whether the counter reads "n / max" rather than just "n". */
    showCountMax: boolean;
}

/**
 * Keeps an ordered list of chosen items: add from a select, reorder by dragging or with the up/down
 * buttons, remove. Each item carries a hidden input, so the form posts the ids in list order. Every change
 * triggers `orderedselect:changed` on the list, which bubbles.
 *
 * In ajax mode the host page saves every change itself: a move fires `orderedselect:moved` and a remove
 * `orderedselect:removed` ({id, name, detail, position}) on the root, and the host adds items, undoes changes and
 * tells the control how full it is through addItem(), removeItem(), setIds() and setFullCount().
 */
export class CommonFormsOrderedSelect extends InlineCode {

    declare options: CommonFormsOrderedSelectOptions;
    declare _sortable: Sortable<SortableEventNames | 'drag:stopped'>;

    activate() {
        super.activate();

        let $list = $(this.options.listSelector);

        if (!this.options.ajax) {
            $(this.options.addButtonSelector).unbind('click').bind('click', this._addSelected.bind(this));
        }
        $list.on('click', '.ordered_select_up', this._onMoveClicked.bind(this, -1));
        $list.on('click', '.ordered_select_down', this._onMoveClicked.bind(this, 1));
        $list.on('click', '.ordered_select_remove', this._onRemoveClicked.bind(this));

        if (typeof Draggable !== 'undefined') {
            // Draggable emits drag:stopped, but its typings leave it out of the event names a Sortable listens to
            this._sortable = new Draggable.Sortable($list[0], {
                draggable: '.ordered_select_item',
                handle: '.ordered_select_handle',
                mirror: {constrainDimensions: true},
            }) as Sortable<SortableEventNames | 'drag:stopped'>;
            // drag:stopped fires once the original item is back in the DOM at its new position
            this._sortable.on('drag:stopped', this._onDragStopped.bind(this));
        }

        this._refresh();
    }

    /**
     * Appends an item without announcing it as a change of the user's (ajax mode: the host saved it already).
     * @param detail Secondary text next to the label, as the server-rendered items carry; without it the item shows none.
     */
    addItem(id: string | number, name: string, detail: {text: string, isWarning?: boolean} | null = null) {
        if (this._findItem(id).length > 0) {
            return;
        }

        let $item = $($(this.options.templateSelector).prop('content').firstElementChild.cloneNode(true));
        $item.attr('data-id', id);
        $item.find('.ordered_select_label').text(name);
        this._applyDetail($item, detail === null ? undefined : detail.text, detail !== null && (detail.isWarning === true));
        $item.find('input[type="hidden"]').val(id);
        $(this.options.listSelector).append($item);

        this._refresh();
    }

    /**
     * @returns What the item shows next to its label, if anything.
     */
    getDetail(id: string | number): {text: string, isWarning: boolean} | null {
        let $detail = this._findItem(id).find('.ordered_select_detail');

        if ($detail.length === 0 || $detail.prop('hidden')) {
            return null;
        }

        return {
            text:      $detail.find('.ordered_select_detail_text').text(),
            isWarning: $detail.hasClass('ordered_select_detail_warning'),
        };
    }

    /**
     * Removes an item without announcing it as a change of the user's.
     */
    removeItem(id: string | number) {
        this._findItem(id).remove();
        this._refresh();
    }

    /**
     * @returns The ids in list order.
     */
    getIds(): string[] {
        return this._getItems().map((index, element) => $(element).attr('data-id')).get();
    }

    /**
     * Puts the items in the passed order; ids that are not in the list are ignored.
     */
    setIds(ids: (string | number)[]) {
        let $list = $(this.options.listSelector);
        ids.forEach(id => $list.append(this._findItem(id)));

        this._refresh();
    }

    /**
     * @param fullCount What counts towards max, e.g. every item of a group of lists.
     */
    setFullCount(fullCount: number) {
        this.options.fullCount = fullCount;
        this._refresh();
    }

    /**
     * @private
     */
    _findItem(id: string | number): JQuery {
        return this._getItems().filter((index, element) => $(element).attr('data-id') === String(id));
    }

    /**
     * @private
     */
    _onDragStopped() {
        this._refresh();

        if (this.options.ajax) {
            $(this.options.rootSelector).trigger('orderedselect:moved');
        }
    }

    /**
     * @private
     */
    _addSelected() {
        let $select = $(this.options.addSelectSelector);
        let id = $select.val() as string;

        if (!id || this._getItems().length >= this.options.max || this._isItemsFull(this._getItems().length)) {
            return;
        }

        let $option = $select.find(`option[value="${id}"]`);
        let detail = $option.attr('data-detail');
        let isDetailWarning = $option.attr('data-detail-warning') === '1';
        // An option carrying a detail shows it in its text too; data-label holds the bare label
        let name = ($option.attr('data-label') ?? $option.text()).trim();

        let $item = $($(this.options.templateSelector).prop('content').firstElementChild.cloneNode(true));
        $item.attr('data-id', id);
        $item.find('.ordered_select_label').text(name);
        this._applyDetail($item, detail, isDetailWarning);
        $item.find('input[type="hidden"]').val(id);
        $(this.options.listSelector).append($item);

        $option.prop('disabled', true);
        $select.val('');

        this._refresh();
        this._announce('js.orderedselect_added_status', name, this._getItems().length);

        // The add select is disabled once the list is full, so keep focus on something usable
        if ($select.prop('disabled')) {
            $item.find('.ordered_select_remove').trigger('focus');
        } else {
            $select.trigger('focus');
        }
    }

    /**
     * Shows the option's secondary text next to its label, flagged when it is a warning.
     *
     * @private
     */
    _applyDetail($item: JQuery, detail: string | undefined, isWarning: boolean) {
        let $detail = $item.find('.ordered_select_detail');
        if (detail === undefined) {
            $detail.prop('hidden', true);
            return;
        }

        let $warningText = $detail.find('.ordered_select_detail_warning_text');
        $detail.prop('hidden', false).toggleClass('ordered_select_detail_warning', isWarning);
        $detail.find('.ordered_select_detail_text').text(detail);
        $detail.find('.ordered_select_detail_icon').prop('hidden', !isWarning);
        $warningText.prop('hidden', !isWarning);
        if (isWarning && $warningText.length > 0) {
            $detail.attr('title', $warningText.text().trim());
        } else {
            $detail.removeAttr('title');
        }
    }

    /**
     * @param direction -1 moves the item up, 1 moves it down.
     * @private
     */
    _onMoveClicked(direction: number, event: JQuery.TriggeredEvent) {
        let $item = $(event.currentTarget).closest('.ordered_select_item');

        if (direction < 0) {
            $item.insertBefore($item.prev('.ordered_select_item'));
        } else {
            $item.insertAfter($item.next('.ordered_select_item'));
        }

        this._refresh();
        this._announce('js.orderedselect_moved_status', this._getName($item), this._getItems().index($item) + 1);

        if (this.options.ajax) {
            $(this.options.rootSelector).trigger('orderedselect:moved');
        }

        // At the top or bottom this button just became disabled; hand focus to the one that still works
        let $focus = $(event.currentTarget);
        if ($focus.prop('disabled')) {
            $focus = $item.find(direction < 0 ? '.ordered_select_down' : '.ordered_select_up');
        }
        $focus.trigger('focus');
    }

    /**
     * @private
     */
    _onRemoveClicked(event: JQuery.TriggeredEvent) {
        let $item = $(event.currentTarget).closest('.ordered_select_item');
        let $neighbour = $item.next('.ordered_select_item');
        if ($neighbour.length === 0) {
            $neighbour = $item.prev('.ordered_select_item');
        }

        let name = this._getName($item);
        let id = $item.attr('data-id')!;
        let detail = this.getDetail(id);
        let position = this._getItems().index($item) + 1;
        $(this.options.addSelectSelector).find(`option[value="${id}"]`).prop('disabled', false);
        $item.remove();

        this._refresh();
        this._announce('js.orderedselect_removed_status', name, 0);

        if (this.options.ajax) {
            $(this.options.rootSelector).trigger('orderedselect:removed', [{id: id, name: name, detail: detail, position: position}]);
        }

        if ($neighbour.length > 0) {
            $neighbour.find('.ordered_select_remove').trigger('focus');
        } else if (this.options.ajax) {
            $(this.options.addButtonSelector).trigger('focus');
        } else {
            $(this.options.addSelectSelector).trigger('focus');
        }
    }

    /**
     * Renumbers the items and brings every dependent control in line with the list.
     *
     * @private
     */
    _refresh() {
        let self = this;
        let $items = this._getItems();
        let count = $items.length;
        let fullCount = this.options.ajax && typeof this.options.fullCount === 'number' ? this.options.fullCount : count;
        let isListFull = fullCount >= this.options.max;
        let isFull = isListFull || this._isItemsFull(count);
        let isItemsOver = typeof this.options.itemMax === 'number' && count > this.options.itemMax;

        $items.each(function (index, element) {
            let $item = $(element);
            let name = self._getName($item);

            $item.find('.ordered_select_position').text(index + 1);
            let isOver = typeof self.options.itemMax === 'number' && index >= self.options.itemMax;
            $item.toggleClass('ordered_select_item_over', isOver);
            $item.find('.ordered_select_over_badge').prop('hidden', !isOver);
            $item.find('.ordered_select_up')
                .prop('disabled', index === 0)
                .attr('aria-label', lang.get('js.orderedselect_move_up', {name: name}));
            $item.find('.ordered_select_down')
                .prop('disabled', index === count - 1)
                .attr('aria-label', lang.get('js.orderedselect_move_down', {name: name}));
            $item.find('.ordered_select_remove')
                .attr('aria-label', lang.get('js.orderedselect_remove', {name: name}));
        });

        $(this.options.listSelector).prop('hidden', count === 0);
        $(this.options.emptySelector).prop('hidden', count > 0);
        $(this.options.countSelector).text(this.options.showCountMax === false
            ? String(count)
            : lang.get('js.orderedselect_count', {count: count, max: this.options.max})
        );
        $(this.options.fullSelector).text(
            lang.get('js.orderedselect_full', {max: isListFull ? this.options.max : this.options.itemMax!})
        );
        // An over-full list says so instead, which also explains why nothing can be added
        $(this.options.fullSelector).prop('hidden', !isFull || isItemsOver);
        $(this.options.overSelector)
            .text(lang.get(this.options.itemOverKey ?? 'js.orderedselect_over', {max: this.options.itemMax!}))
            .prop('hidden', !isItemsOver);
        $(this.options.addSelectSelector).prop('disabled', isFull);
        $(this.options.addButtonSelector).prop('disabled', isFull);

        $(this.options.listSelector).trigger('orderedselect:changed');
    }

    /**
     * @private
     */
    _isItemsFull(count: number): boolean {
        return typeof this.options.itemMax === 'number' && count >= this.options.itemMax;
    }

    /**
     * Items only - Draggable inserts a mirror and keeps the original hidden while a drag is running.
     *
     * @private
     */
    _getItems(): JQuery {
        return $(this.options.listSelector)
            .children('.ordered_select_item')
            .not('.draggable-mirror, .draggable--original');
    }

    /**
     * @private
     */
    _getName($item: JQuery): string {
        return $item.find('.ordered_select_label').text().trim();
    }

    /**
     * @param key Translation key; its text may contain :name and :position.
     * @private
     */
    _announce(key: string, name: string, position: number) {
        $(this.options.statusSelector).text(lang.get(key, {name: name, position: position}));
    }
}

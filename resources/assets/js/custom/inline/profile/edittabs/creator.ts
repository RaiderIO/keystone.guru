import {InlineCode} from '../../inlinecode.ts';

/**
 * @typedef {Object} ProfileEditTabsCreatorOptions
 * @property {string} pickerSelector                         The route picker drawer.
 * @property {string} pickerInlineId
 * @property {string} orderedSelectSelector                  Root of the ordered list of pinned routes.
 * @property {string} orderedSelectInlineId
 * @property {Object<string, Number>} dungeonRouteIdsByPublicKey Every route that may be pinned.
 */

/**
 * Routes picked in the route picker drawer are appended to the ordered list of pinned routes, which posts their ids
 * in the order the user arranged; a route removed from that list can be picked again.
 *
 * @property {ProfileEditTabsCreatorOptions} options
 */
export class ProfileEditTabsCreator extends InlineCode {

    activate() {
        super.activate();

        $(this.options.pickerSelector).on('dungeonroutepicker:confirmed', this._onPicked.bind(this));
        $(this.options.orderedSelectSelector).on('orderedselect:removed', this._refresh.bind(this));
    }

    /**
     * @param {Event} event
     * @param {import('../../common/dungeonroute/picker.js').CommonDungeonRoutePickerResult} result
     * @private
     */
    _onPicked(event, result) {
        let orderedSelect = this._getOrderedSelect();

        (result.dungeonRoutes || []).forEach(dungeonRoute => {
            let id = this.options.dungeonRouteIdsByPublicKey[dungeonRoute.publicKey];

            if (typeof id !== 'undefined') {
                orderedSelect.addItem(id, `${dungeonRoute.title} — ${dungeonRoute.getDungeonName()}`);
            }
        });

        this._refresh();
    }

    /**
     * The list leaves counting towards its maximum to the host page, and the drawer must know which routes are pinned.
     * @private
     */
    _refresh() {
        let orderedSelect = this._getOrderedSelect();
        let publicKeysById = {};

        for (let [publicKey, id] of Object.entries(this.options.dungeonRouteIdsByPublicKey)) {
            publicKeysById[id] = publicKey;
        }

        let ids = orderedSelect.getIds();
        orderedSelect.setFullCount(ids.length);
        /** @type {CommonDungeonRoutePicker} */ (_inlineManager.getInlineCodeById(this.options.pickerInlineId)).setExistingPublicKeys(ids.map(id => publicKeysById[id]));
    }

    /**
     * @returns {CommonFormsOrderedSelect}
     * @private
     */
    _getOrderedSelect() {
        return /** @type {CommonFormsOrderedSelect} */ (_inlineManager.getInlineCodeById(this.options.orderedSelectInlineId));
    }
}

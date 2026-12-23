import type {CommonDungeonRoutePickerResult} from '../../common/dungeonroute/picker.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface ProfileEditTabsCreatorOptions {
    /** The route picker drawer. */
    pickerSelector: string;
    pickerInlineId: string;
    /** Root of the ordered list of pinned routes. */
    orderedSelectSelector: string;
    orderedSelectInlineId: string;
    /** Every route that may be pinned. */
    dungeonRouteIdsByPublicKey: Record<string, number>;
}

/**
 * Routes picked in the route picker drawer are appended to the ordered list of pinned routes, which posts their ids
 * in the order the user arranged; a route removed from that list can be picked again.
 */
export class ProfileEditTabsCreator extends InlineCode {
    declare options: ProfileEditTabsCreatorOptions;

    activate() {
        super.activate();

        $(this.options.pickerSelector).on('dungeonroutepicker:confirmed', this._onPicked.bind(this));
        $(this.options.orderedSelectSelector).on('orderedselect:removed', this._refresh.bind(this));
    }

    /**
     * @private
     */
    _onPicked(event: JQuery.TriggeredEvent, result: CommonDungeonRoutePickerResult) {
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
        let publicKeysById: Record<string, string> = {};

        for (let [publicKey, id] of Object.entries(this.options.dungeonRouteIdsByPublicKey)) {
            publicKeysById[id] = publicKey;
        }

        let ids = orderedSelect.getIds();
        orderedSelect.setFullCount(ids.length);
        (_inlineManager.getInlineCodeById(this.options.pickerInlineId) as CommonDungeonRoutePicker).setExistingPublicKeys(ids.map(id => publicKeysById[id]));
    }

    /**
     * @private
     */
    _getOrderedSelect(): CommonFormsOrderedSelect {
        return (_inlineManager.getInlineCodeById(this.options.orderedSelectInlineId) as CommonFormsOrderedSelect);
    }
}

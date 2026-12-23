import {DungeonMap} from '../../../dungeonmap.js';
import {Sidebar} from './sidebar.ts';
import type {SidebarOptions} from './sidebar.ts';

export interface SidebarNavigationOptions extends SidebarOptions {
    switchDungeonFloorSelect: string;
    defaultSelectedFloorId: number;
}

export class SidebarNavigation extends Sidebar {

    declare options: SidebarNavigationOptions;
    declare _floorIdChangeSource: 'select' | null;

    constructor(options: SidebarNavigationOptions) {
        super(options);

        this._floorIdChangeSource = null;
    }

    /**
     *
     */
    activate() {
        super.activate();

        let self = this;

        $(this.options.switchDungeonFloorSelect).change(function () {
            if (self._floorIdChangeSource === null) {
                self._floorIdChangeSource = 'select';

                // Pass the new floor ID to the map
                getState().setFloorId($(self.options.switchDungeonFloorSelect).val() as number);
                self._floorIdChangeSource = null;
            }
        });

        // Make sure that the select options have a valid value
        this._refreshFloorSelect();

        // Switch floors
        $(this.options.switchDungeonFloorSelect).val(this.options.defaultSelectedFloorId);
    }

    /**
     * Refreshes the floor select and fills it with the floors that fit the currently selected dungeon.
     * @private
     */
    _refreshFloorSelect() {
        let $switchDungeonFloorSelect = $(this.options.switchDungeonFloorSelect);
        if ($switchDungeonFloorSelect.is('select')) {
            // Clear of all options
            $switchDungeonFloorSelect.find('option').remove();
            // Add each new floor to the select
            $.each(getState().getMapContext().getVisibleFloors(), function (index, floor) {
                // Reconstruct the dungeon floor select
                $switchDungeonFloorSelect.append($('<option>', {
                    text: lang.get(floor.name),
                    value: floor.id
                }));
            });

            // Now handled by dungeonmap refresh
            // refreshSelectPickers();
        }
    }

    cleanup() {
        super.cleanup();
        // After load complete, properly toggle the visibility. Then all layers get toggled properly
        getState().getDungeonMap().unregister(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this);
    }
}

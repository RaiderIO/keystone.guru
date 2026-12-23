import {MapContextDungeonRoute} from '../../../../mapcontext/mapcontextdungeonroute.ts';
import {RowElement} from './rowelement.ts';
import type {Floor} from '../../../../../types/mapping.d.ts';

export class RowElementFloorSwitch extends RowElement {

    declare killZone: KillZone;
    declare targetFloor: Floor;
    declare start: boolean;

    constructor(killZonesSidebar: CommonMapsKillZonesSidebar, killZone: KillZone, targetFloor: Floor, start = false) {
        super(killZonesSidebar, 'map_killzonessidebar_floor_switch_row_template');

        this.killZone = killZone;
        this.targetFloor = targetFloor;
        this.start = start;
    }

    /**
     *
     * @protected
     */
    _getTemplateData(): Record<string, any> {
        console.assert(this instanceof RowElementFloorSwitch, 'this is not a RowElementFloorSwitch', this);

        let state = getState();
        return {
            'id': this.killZone.id,
            'target_floor_id': this.targetFloor.id,
            'name': lang.get(this.targetFloor.name),
            'edit': state.getMapContext() instanceof MapContextDungeonRoute && state.getDungeonMap().options.edit,
            'start': this.start,
            'dungeon_start_image_url': `${this.map.options.assetsBaseUrl}/images/mapicon/dungeon_start.png`,
            'door_down_image_url': `${this.map.options.assetsBaseUrl}/images/mapicon/door_down.png`,
        };
    }

    /**
     * Triggered whenever someone clicks the row - initiating a floor switch
     * @private
     */
    _floorSwitchRowClicked(this: HTMLElement) {
        let targetFloorId = parseInt($(this).data('id'));
        let state = getState();
        if (!state.isCurrentDungeonFacadeEnabled() && (state.getCurrentFloor() as {id: number}).id !== targetFloorId) {
            state.setFloorId(targetFloorId);
        }
    }

    /**
     * @inheritDoc
     */
    render($targetContainer: JQuery, $after: JQuery | null = null) {
        super.render($targetContainer);

        $(`#map_killzonessidebar_floor_switch_${this.killZone.id}`).unbind('click').bind('click', this._floorSwitchRowClicked);
    }

    /**
     * @inheritDoc
     */
    renderBefore($beforeElement: JQuery) {
        super.renderBefore($beforeElement);
        console.assert(this instanceof RowElementFloorSwitch, 'this is not a RowElementFloorSwitch', this);

        $(`#map_killzonessidebar_floor_switch_${this.killZone.id}`).unbind('click').bind('click', this._floorSwitchRowClicked);
    }
}

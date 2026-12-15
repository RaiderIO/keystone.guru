// @ts-nocheck
import {IconVisual} from './iconvisual.js';

/**
 * Draws an Awakened obelisk: a map icon whose click on a route's edit page starts placing the gateway to it.
 */
export class MapIconAwakenedObeliskVisual extends IconVisual {
    /**
     * Starts placing the gateway when the obelisk is clicked while no other map state is active.
     */
    bindGatewayClick() {
        this.owner.getVisualLayer().on('click', () => {
            if (this.map.getMapState() === null) {
                this.map.setMapState(
                    new AddAwakenedObeliskGatewayMapState(this.map, this.owner)
                );
            }
        });
    }
}

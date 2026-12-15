// @ts-nocheck
import {c} from '../constants.js';
import {IconVisual} from './iconvisual.js';

export let defaultDungeonFloorSwitchIconSettings = {iconSize: [32, 32], tooltipAnchor: [0, -16], popupAnchor: [0, -16]};
export let LeafletDungeonFloorSwitchIcon = new L.divIcon($.extend({className: 'door_icon'}, defaultDungeonFloorSwitchIconSettings));
export let LeafletDungeonFloorSwitchIconUp = new L.divIcon($.extend({className: 'door_up_icon'}, defaultDungeonFloorSwitchIconSettings));
export let LeafletDungeonFloorSwitchIconDown = new L.divIcon($.extend({className: 'door_down_icon'}, defaultDungeonFloorSwitchIconSettings));
export let LeafletDungeonFloorSwitchIconLeft = new L.divIcon($.extend({className: 'door_left_icon'}, defaultDungeonFloorSwitchIconSettings));
export let LeafletDungeonFloorSwitchIconRight = new L.divIcon($.extend({className: 'door_right_icon'}, defaultDungeonFloorSwitchIconSettings));

export let LeafletDungeonFloorSwitchMarker = L.Marker.extend({
    options: {
        icon: LeafletDungeonFloorSwitchIcon
    }
});
export let LeafletDungeonFloorSwitchMarkerUp = L.Marker.extend({
    options: {
        icon: LeafletDungeonFloorSwitchIconUp
    }
});
export let LeafletDungeonFloorSwitchMarkerDown = L.Marker.extend({
    options: {
        icon: LeafletDungeonFloorSwitchIconDown
    }
});
export let LeafletDungeonFloorSwitchMarkerLeft = L.Marker.extend({
    options: {
        icon: LeafletDungeonFloorSwitchIconLeft
    }
});
export let LeafletDungeonFloorSwitchMarkerRight = L.Marker.extend({
    options: {
        icon: LeafletDungeonFloorSwitchIconRight
    }
});

/**
 * What a {@see DungeonFloorSwitchMarkerVisual} asks of the marker it draws, on top of {@see IconVisualOwner}.
 *
 * @typedef {Object} DungeonFloorSwitchMarkerVisualOwner
 * @property {() => void} switchFloor Called when the marker is clicked
 * @property {(value: Boolean) => void} setMouseOver Called when the cursor enters or leaves the marker
 */

/**
 * Draws a floor switch marker: its door icon, the line to its linked marker on the facade, and the click and hover
 * on the marker.
 */
export class DungeonFloorSwitchMarkerVisual extends IconVisual {
    /**
     * @param {L.LatLng} fromLatLng Where this marker is
     * @param {L.LatLng} toLatLng Where its linked marker is
     * @param {Boolean} mouseOver True while the cursor is on the marker
     * @returns {L.Polyline}
     */
    createConnectionLayer(fromLatLng, toLatLng, mouseOver) {
        let options = c.map.dungeonfloorswitchmarker.floorUnionConnectionPolylineOptions;

        if (mouseOver) {
            options = $.extend({}, options, c.map.dungeonfloorswitchmarker.floorUnionConnectionPolylineMouseoverOptions);
        }

        return L.polyline([fromLatLng, toLatLng], options);
    }

    /**
     * Hands clicks on the marker, and the cursor entering and leaving it, to the owner.
     */
    bindInteractions() {
        this.owner.getVisualLayer().on('click', () => {
            this.owner.switchFloor();
        }).on('mouseover', () => {
            this.owner.setMouseOver(true);
        }).on('mouseout', () => {
            this.owner.setMouseOver(false);
        });
    }
}

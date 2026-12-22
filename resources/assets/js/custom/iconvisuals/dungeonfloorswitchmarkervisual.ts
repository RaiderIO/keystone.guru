import {c} from '../constants.ts';
import {IconVisual, type IconVisualOwner} from './iconvisual.ts';

export let defaultDungeonFloorSwitchIconSettings: {iconSize: L.PointTuple, tooltipAnchor: L.PointTuple, popupAnchor: L.PointTuple} = {iconSize: [32, 32], tooltipAnchor: [0, -16], popupAnchor: [0, -16]};
export let LeafletDungeonFloorSwitchIcon = L.divIcon($.extend({className: 'door_icon'}, defaultDungeonFloorSwitchIconSettings));
export let LeafletDungeonFloorSwitchIconUp = L.divIcon($.extend({className: 'door_up_icon'}, defaultDungeonFloorSwitchIconSettings));
export let LeafletDungeonFloorSwitchIconDown = L.divIcon($.extend({className: 'door_down_icon'}, defaultDungeonFloorSwitchIconSettings));
export let LeafletDungeonFloorSwitchIconLeft = L.divIcon($.extend({className: 'door_left_icon'}, defaultDungeonFloorSwitchIconSettings));
export let LeafletDungeonFloorSwitchIconRight = L.divIcon($.extend({className: 'door_right_icon'}, defaultDungeonFloorSwitchIconSettings));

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
 * switchFloor is called when the marker is clicked, setMouseOver when the
 * cursor enters or leaves the marker
 */
export type DungeonFloorSwitchMarkerVisualOwner = IconVisualOwner & {
    switchFloor: () => void,
    setMouseOver: (value: boolean) => void,
};

/**
 * Draws a floor switch marker: its door icon, the line to its linked marker on the facade, and the click and hover
 * on the marker.
 */
export class DungeonFloorSwitchMarkerVisual extends IconVisual {
    /**
     * @param fromLatLng Where this marker is
     * @param toLatLng Where its linked marker is
     * @param mouseOver True while the cursor is on the marker
     */
    createConnectionLayer(fromLatLng: L.LatLng, toLatLng: L.LatLng, mouseOver: boolean): L.Polyline {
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
        this.owner.getVisualLayer()!.on('click', () => {
            (this.owner as DungeonFloorSwitchMarkerVisualOwner).switchFloor();
        }).on('mouseover', () => {
            (this.owner as DungeonFloorSwitchMarkerVisualOwner).setMouseOver(true);
        }).on('mouseout', () => {
            (this.owner as DungeonFloorSwitchMarkerVisualOwner).setMouseOver(false);
        });
    }
}

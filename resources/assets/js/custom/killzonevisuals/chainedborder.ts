import {CHAINED_PULL_PANE, c} from '../constants.ts';

/**
 * Leaflet options of the border that marks an outline or a line as part of a chain. It is a wider line along the same
 * points in a pane underneath, so it shows on both sides and leaves the pull's own color alone. The color comes from the
 * stylesheet.
 *
 * @param weight The weight of the line the border goes around
 */
export function getChainedBorderOptions(map: DungeonMap, weight: number): L.PolylineOptions {
    if (!map.leafletMap.getPane(CHAINED_PULL_PANE)) {
        // Right below the overlay pane, which holds the pulls
        map.leafletMap.createPane(CHAINED_PULL_PANE).style.zIndex = '399';
    }

    return {
        pane: CHAINED_PULL_PANE,
        className: 'chained_pull_border',
        weight: weight + (c.map.chainedPull.borderWidth * (map.options.killZonePathWeightMultiplier ?? 1) * 2),
        opacity: 1,
        fill: false,
        interactive: false,
    };
}

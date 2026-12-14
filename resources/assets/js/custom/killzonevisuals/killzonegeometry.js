// @ts-nocheck
/**
 * The outline of a pull, computed from plain inputs so that anything that knows a pull's enemies can draw it.
 */
class KillZoneGeometry {

    /**
     * The points the outline of a pull wraps on the current floor: its enemies on that floor, its kill area when it
     * is on that floor, and the closest floor switch marker towards every other floor it has enemies (or its kill
     * area) on.
     *
     * @param {DungeonMap} map
     * @param {Number[]} enemyIds
     * @param {Number} currentFloorId
     * @param {{floorId: Number, lat: Number, lng: Number}|null} killArea
     * @returns {{latLngs: Array, labelDirection: String}} latLngs as [lat, lng] pairs; labelDirection is the Leaflet
     * tooltip direction for the pull's label
     */
    static getPoints(map, enemyIds, currentFloorId, killArea = null) {
        let enemyMapObjectGroup = map.mapObjectGroupManager.getEnemyMapObjectGroup();

        let latLngs = [];
        let otherFloorsWithEnemies = [];
        for (let i = 0; i < enemyIds.length; i++) {
            let id = enemyIds[i];
            /** @type {Enemy} */
            let enemy = enemyMapObjectGroup.findMapObjectById(id);

            if (enemy !== null) {
                if (enemy.floor_id === currentFloorId) {
                    let latLng = enemy.layer.getLatLng();
                    latLngs.push([latLng.lat, latLng.lng]);
                }
                // The enemy was not on this floor; add its floor to the 'add floor switch as part of pack' list
                else if (!otherFloorsWithEnemies.includes(enemy.floor_id)) {
                    otherFloorsWithEnemies.push(enemy.floor_id);
                }
            } else {
                console.warn(`Unable to find enemy with id ${id}, cannot draw connection, this enemy was probably removed during a migration?`);
            }
        }

        if (killArea !== null) {
            // Kill area not on this floor, draw a line to the floor that it is
            if (currentFloorId !== killArea.floorId) {
                otherFloorsWithEnemies.push(killArea.floorId);
            }
            // Kill area on this floor, include the lat/lng in our bounds
            else {
                latLngs.unshift([killArea.lat, killArea.lng]);
            }
        }

        // If there are other floors with enemies AND enemies on this floor..
        if (otherFloorsWithEnemies.length > 0 && latLngs.length > 0) {
            KillZoneGeometry._addFloorSwitchMarkerLatLngs(map, latLngs, otherFloorsWithEnemies, currentFloorId);
        }

        let labelDirection = 'center';
        // If finally we only have one enemy and that's it, add a dummy location so that the pull index will be shown on the layer
        if (latLngs.length === 1) {
            latLngs.push([
                latLngs[0][0] + 0.1,
                latLngs[0][1] + 0.1,
            ]);

            labelDirection = 'right';
        }

        return {latLngs: latLngs, labelDirection: labelDirection};
    }

    /**
     * The points of the outline around the given points, pushed outwards by the margin.
     *
     * @param {Array} latLngs [lat, lng] pairs, as returned by {@see getPoints}
     * @param {Number} margin
     * @returns {Array|null} Null when no outline can be drawn around the points
     */
    static getOutline(latLngs, margin) {
        if (latLngs.length <= 1) {
            return null;
        }

        let points = hull(latLngs, 100);
        if (points.length <= 1) {
            return null;
        }

        try {
            points = createOffsetPolygon(
                points.map(point => ({lat: point[0], lng: point[1]})),
                margin,
                c.map.killzone.arcSegments(points.length)
            );
        } catch (error) {
            // May be thrown if 'vertices overlap'
            console.warn(`Vertices overlap!`, points);
        }

        return points;
    }

    /**
     * Adds the location of the closest floor switch marker on the current floor towards each of the given floors.
     *
     * @param {DungeonMap} map
     * @param {Array} latLngs Appended to
     * @param {Number[]} otherFloorIds
     * @param {Number} currentFloorId
     * @private
     */
    static _addFloorSwitchMarkerLatLngs(map, latLngs, otherFloorIds, currentFloorId) {
        console.info(`Pull has enemies on other floors`, otherFloorIds);
        let floorSwitchMarkers = Object.values(map.mapObjectGroupManager.getDungeonFloorSwitchMarkerMapObjectGroup().objects);
        if (floorSwitchMarkers.length === 0) {
            return;
        }

        for (let i = 0; i < otherFloorIds.length; i++) {
            let floorId = otherFloorIds[i];

            // There may be multiple floor switch markers towards the floor (Waycrest); only those on our floor count,
            // and of those the closest, not the first, since that one may be really far away.
            let floorSwitchMarkerCandidates = floorSwitchMarkers.filter(floorSwitchMapObject =>
                floorSwitchMapObject.floor_id === currentFloorId &&
                floorSwitchMapObject.target_floor_id === floorId
            );

            // Skips the remaining floors as well
            if (floorSwitchMarkerCandidates.length === 0) {
                console.info(`Could not find a floor switch marker from floor_id ${currentFloorId} -> target_floor_id ${floorId}`);
                break;
            }

            // Calculate a rough center of our bounds
            let ourCenterLatLng = latLngs.length === 1 ? latLngs[0] : getCenteroid(latLngs);
            let closestFloorSwitchMarker = null;
            let closestDistance = 999999999999999;

            for (let j = 0; j < floorSwitchMarkerCandidates.length; j++) {
                let distance = floorSwitchMarkerCandidates[j].layer.getLatLng().distanceTo(ourCenterLatLng);
                if (closestDistance > distance) {
                    closestDistance = distance;
                    closestFloorSwitchMarker = floorSwitchMarkerCandidates[j];
                }
            }
            console.assert(closestFloorSwitchMarker instanceof DungeonFloorSwitchMarker,
                'closestFloorSwitchMarker is not a DungeonFloorSwitchMarker', closestFloorSwitchMarker);

            let latLng = closestFloorSwitchMarker.layer.getLatLng();
            latLngs.push([latLng.lat, latLng.lng]);
        }
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        KillZoneGeometry,
    });
}

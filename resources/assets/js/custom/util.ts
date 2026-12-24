// statemanager.blade.php defines getState() on map pages only; everywhere else it answers false
if (typeof globalThis.getState !== 'function') {
    globalThis.getState = (() => false) as unknown as typeof getState;
}

type LatLngPoint = {lat: number, lng: number};

// Gives access to Object.id() method which will uniquely identify an object
(function () {
    if (typeof Object.id == "undefined") {
        let id = 0;

        Object.id = function (o: {__uniqueid?: number}) {
            if (typeof o.__uniqueid == "undefined") {
                Object.defineProperty(o, "__uniqueid", {
                    value: ++id,
                    enumerable: false,
                    // This could go either way, depending on your
                    // interpretation of what an "id" is
                    writable: false
                });
            }

            return o.__uniqueid!;
        };
    }
})();

/**
 * Converts 'This is a text' to 'this-is-a-text'.
 */
export function convertToSlug(text: string): string {
    return text
        .toLowerCase()
        .replace(/[^\w ]+/g, '')
        .replace(/ +/g, '-');
}

/**
 * Converts text to a URL-safe slug matching PHP's Str::slug().
 * Handles diacritics via Unicode normalization (e.g. ä→a, é→e).
 */
export function slugify(text: string): string {
    return (text ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

export function createOffsetPolygon(vertices: LatLngPoint[], offset: number, arcSegments: number, roundCornersOnly: boolean = false): [number, number][] {
    let latLngs = vertices.map(point => ({x: point.lng, y: point.lat}));

    // Snap first and last vertex together if they're within ~1 unit (e.g., degree/meters depending on projection)
    let lastPopped = false;
    if (latLngs.length > 1) {
        const first = latLngs[0];
        const last = latLngs[latLngs.length - 1];

        if (getDistanceSquared([first.x, first.y], [last.x, last.y]) < 1) {
            latLngs.pop();
            lastPopped = true;
        }
    }

    // Must have at least 2 points to create a polygon
    if (latLngs.length > 1) {
        try {
            // Ensure consistent winding: reverse if clockwise
            if (isPolygonClockwise(latLngs)) {
                latLngs.reverse();
            }

            latLngs = offsetPolygon(latLngs, offset, arcSegments);
            // Bring it back to how it was - roughly
            if (roundCornersOnly) {
                latLngs = offsetPolygon(latLngs, offset * -0.9, 0);
            }
        } catch (error) {
            // Not particularly interesting to spam the console with
            console.error('Unable to create offset for vertices', error, vertices, latLngs);
        }
    }

    // Check for non-NaN values
    let offsetLatLngs = latLngs
        .filter(point => !isNaN(point.x) && !isNaN(point.y))
        .map((point): [number, number] => [point.y, point.x]);

    // Connect the line up again to the beginning
    if (lastPopped) {
        offsetLatLngs[offsetLatLngs.length - 1] = offsetLatLngs[0];
    }

    return offsetLatLngs;
}

export function isPolygonClockwise(points: {x: number, y: number}[]): boolean {
    let sum = 0;
    for (let i = 0; i < points.length; i++) {
        const curr = points[i];
        const next = points[(i + 1) % points.length];
        sum += (next.x - curr.x) * (next.y + curr.y);
    }
    return sum > 0; // If true → clockwise
}

export function getDistance(xy1: number[], xy2: number[]): number {
    return Math.sqrt(getDistanceSquared(xy1, xy2));
}

export function getDistanceSquared(xy1: number[], xy2: number[]): number {
    return Math.pow(xy1[0] - xy2[0], 2) + Math.pow(xy1[1] - xy2[1], 2);
}

export function getLatLngDistanceSquared(latLng1: LatLngPoint, latLng2: LatLngPoint): number {
    return Math.pow(latLng1.lat - latLng2.lat, 2) + Math.pow(latLng1.lng - latLng2.lng, 2);
}

export function getLatLngDistance(latLng1: LatLngPoint, latLng2: LatLngPoint): number {
    return Math.sqrt(getLatLngDistanceSquared(latLng1, latLng2));
}

/**
 * Rounds half away from zero, the way PHP's round() does - JS' Math.round() rounds half up, which
 * differs for negative values, and lat is always negative on our maps.
 */
export function roundHalfAwayFromZero(value: number, precision: number = 0): number {
    let factor = Math.pow(10, precision);
    let shifted = value * factor;

    return (shifted < 0 ? -Math.round(-shifted) : Math.round(shifted)) / factor;
}

export function rotateLatLng<T extends LatLngPoint>(centerLatLng: LatLngPoint, latLng: T, degrees: number): T {
    if (degrees === 0) {
        return latLng;
    }

    let lng1 = latLng.lng - centerLatLng.lng;
    let lat1 = latLng.lat - centerLatLng.lat;

    let angle = degrees * (Math.PI / 180);

    let lng2 = lng1 * Math.cos(angle) - lat1 * Math.sin(angle);
    let lat2 = lng1 * Math.sin(angle) + lat1 * Math.cos(angle);

    latLng.lng = lng2 + centerLatLng.lng;
    latLng.lat = lat2 + centerLatLng.lat;

    return latLng;
}

/**
 * Get the default handlebars variables. Translations are not among them: templates resolve those
 * with the `t` helper (`{{t 'key'}}`, registered in bootstrap.ts).
 */
export function getHandlebarsDefaultVariables(): {is_map_admin: boolean, is_user_admin: boolean, csrf_token: string} {
    // Through globalThis for the same reason as _getCurrentMapObjectGroupManager()
    let state = typeof globalThis.getState === 'function' ? globalThis.getState() : false;

    return {
        is_map_admin: state ? state.isMapAdmin() : false,
        is_user_admin: isUserAdmin, // Defined in sitescripts
        csrf_token: csrfToken // Defined in sitescripts
    };
}

/**
 * https://stackoverflow.com/a/55292366/771270
 */
export function trimEnd(str: string, ch: string): string {
    let end = str.length;

    while (str[end - 1] === ch) {
        --end;
    }

    return (end < str.length) ? str.substring(0, end) : str;
}

export function getFormattedPercentage(value: number, max: number): number {
    if (max === 0) {
        return 0;
    }

    let percent = ((value / max) * 100);
    // Round to 1 decimal at best
    return Math.round(percent * 10) / 10;
}

/**
 * Mirrors the abbreviateNumber() PHP helper the route cards render their counts with.
 */
export function abbreviateNumber(value: number | string): string {
    let number = parseInt(String(value)) || 0;

    // toFixed() rounds the binary float, so 1.15 would become 1.1 where PHP's number_format() gives 1.2
    if (number >= 1000000) {
        return `${Math.round(number / 100000) / 10}M`;
    }

    if (number >= 1000) {
        return `${Math.round(number / 100) / 10}K`;
    }

    return String(number);
}

export function copyToClipboard(value: string | number | string[], $input: JQuery | null = null, timeoutMS: number | null = null) {
    // https://codepen.io/shaikmaqsood/pen/XmydxJ
    let $temp = null;
    if ($input === null) {
        $temp = $('<input>');
        $('body').append($temp);
        $temp.val(value);
        $temp.select();
    } else {
        $input.select();
    }
    if (document.execCommand('copy')) {
        let opts: {timeout?: number} = {};
        if (timeoutMS !== null) {
            opts.timeout = timeoutMS;
        }
        showInfoNotification(lang.get('js.copied_to_clipboard'), opts);
    }
    if ($input === null && $temp !== null) {
        $temp.remove();
    }

}

/**
 * https://stackoverflow.com/questions/175739/built-in-way-in-javascript-to-check-if-a-string-is-a-valid-number
 */
export function isNumeric(str: unknown): boolean {
    if (typeof str != "string") return false // we only process strings!
    return !isNaN(str as any) && // use type coercion to parse the _entirety_ of the string (`parseFloat` alone does not do this)...
        !isNaN(parseFloat(str)) // ...and ensure strings of whitespace fail
}

/**
 * @see https://stackoverflow.com/questions/22796520/finding-the-center-of-leaflet-polygon
 */
export function getCenteroid(latLngs: number[][]): L.LatLng {
    let reduce = latLngs.reduce(function (x: number[], y: number[]) {
        return [x[0] + y[0] / latLngs.length, x[1] + y[1] / latLngs.length]
    }, [0, 0]);

    return L.latLng(reduce[0], reduce[1]);
}

/**
 * Strips every tag not in allowedTags (keeping its text), every attribute except an <a>'s href, and
 * every link that is not http(s) to one of allowedDomains.
 */
export function filterHTML(input: string, allowedTags: string[], allowedDomains: string[]): string {
    // Parsed into an inert document: markup parsed into an element of the live document starts
    // loading its resources, so an <img onerror> fires even after the element is stripped below
    let tempDiv = new DOMParser().parseFromString(input, 'text/html').body;

    let allElements = tempDiv.querySelectorAll('*');

    allElements.forEach(function (element) {
        let tagName = element.tagName.toLowerCase();

        if (!allowedTags.includes(tagName)) {
            element.replaceWith(document.createTextNode(element.textContent));
        } else {
            if (tagName === 'a' && element.hasAttribute('href')) {
                try {
                    let url = new URL(element.getAttribute('href')!, document.baseURI);
                    // A non-network scheme can still carry an allowed host, e.g. javascript://keystone.guru/
                    if (!['http:', 'https:'].includes(url.protocol) || !allowedDomains.includes(url.hostname)) {
                        element.replaceWith(document.createTextNode(element.textContent));
                        return;
                    }
                } catch (e) {
                    element.replaceWith(document.createTextNode(element.textContent));
                    return;
                }
            }

            // Remove all attributes except `href` for <a> tags that are allowed
            Array.from(element.attributes).forEach(attr => {
                if (!(tagName === 'a' && attr.name === 'href')) {
                    element.removeAttribute(attr.name);
                }
            });
        }
    });

    return tempDiv.innerHTML;
}


/**
 * Removes any stray Bootstrap tooltip bubbles left over in the DOM (e.g. from hovering an element
 * that gets removed/replaced before its tooltip has a chance to hide itself normally).
 */
export function removeStrayTooltips() {
    $('.tooltip').remove();
}

/**
 * The MapObjectGroupManager of the currently displayed map, or null when there is none.
 *
 * Every step of the chain can legitimately be absent, so none of them may be dereferenced blindly:
 * - pages outside a map context have no state manager at all - the no-op fallback at the top of this
 *   file returns false for exactly that case, so `typeof getState === 'function'` is never enough
 *   and the result must be checked for truthiness;
 * - the state manager returns null for its dungeon map until a map registers itself.
 *
 * getState is reached through globalThis rather than as a bare identifier: the fallback declaration
 * at the top of this file is hoisted, which shadows the real getState() from statemanager.blade.php
 * when util.ts is loaded as a module (as the Vitest suite does). In the browser both are properties
 * of the global object, so the two forms are equivalent there.
 *
 * Code that already holds a map must use its own map.mapObjectGroupManager instead: a DungeonMap
 * registers itself with the state manager from inside its constructor, so anything on that
 * construction path would find the previous map here, or none at all.
 *
 * @private
 */
export function _getCurrentMapObjectGroupManager(): MapObjectGroupManager | null {
    let state = typeof globalThis.getState === 'function' ? globalThis.getState() : null;
    let dungeonMap = state ? state.getDungeonMap() : null;

    return dungeonMap?.mapObjectGroupManager ?? null;
}

/**
 * Safely get a map object group by name off the currently displayed map.
 *
 * @param name One of the MAP_OBJECT_GROUP_* constants.
 * @returns Null when this page has no map, or no such map object group.
 */
export function getMapObjectGroup(name: string): MapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getByName(name) ?? null;
}

/**
 * Safe per-group accessors for the currently displayed map, one for each entry of
 * MAP_OBJECT_GROUP_NAMES. Each delegates to the MapObjectGroupManager accessor of the same name and
 * returns null rather than throwing when the current page has no map, or hides the group in question.
 */
export function getUserMousePositionMapObjectGroup(): UserMousePositionMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getUserMousePositionMapObjectGroup() ?? null;
}

export function getEnemyPatrolMapObjectGroup(): EnemyPatrolMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getEnemyPatrolMapObjectGroup() ?? null;
}

export function getEnemyMapObjectGroup(): EnemyMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getEnemyMapObjectGroup() ?? null;
}

export function getEnemyPackMapObjectGroup(): EnemyPackMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getEnemyPackMapObjectGroup() ?? null;
}

export function getEnemyForcesCheckpointMapObjectGroup(): EnemyForcesCheckpointMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getEnemyForcesCheckpointMapObjectGroup() ?? null;
}

export function getPathMapObjectGroup(): PathMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getPathMapObjectGroup() ?? null;
}

export function getDungeonFloorSwitchMarkerMapObjectGroup(): DungeonFloorSwitchMarkerMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getDungeonFloorSwitchMarkerMapObjectGroup() ?? null;
}

export function getDungeonStartMapObjectGroup(): DungeonStartMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getDungeonStartMapObjectGroup() ?? null;
}

export function getDungeonTransportMapObjectGroup(): DungeonTransportMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getDungeonTransportMapObjectGroup() ?? null;
}

export function getBrushlineMapObjectGroup(): BrushlineMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getBrushlineMapObjectGroup() ?? null;
}

export function getArrowMapObjectGroup(): ArrowMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getArrowMapObjectGroup() ?? null;
}

export function getMapTextMapObjectGroup(): MapTextMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getMapTextMapObjectGroup() ?? null;
}

export function getPolygonRouteMapObjectGroup(): PolygonRouteMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getPolygonRouteMapObjectGroup() ?? null;
}

export function getMapIconMapObjectGroup(): MapIconMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getMapIconMapObjectGroup() ?? null;
}

export function getKillZoneMapObjectGroup(): KillZoneMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getKillZoneMapObjectGroup() ?? null;
}

export function getKillZonePathMapObjectGroup(): KillZonePathMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getKillZonePathMapObjectGroup() ?? null;
}

export function getMountableAreaMapObjectGroup(): MountableAreaMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getMountableAreaMapObjectGroup() ?? null;
}

export function getFloorUnionMapObjectGroup(): FloorUnionMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getFloorUnionMapObjectGroup() ?? null;
}

export function getFloorUnionAreaMapObjectGroup(): FloorUnionAreaMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getFloorUnionAreaMapObjectGroup() ?? null;
}

export function getWalkGraphMapObjectGroup(): WalkGraphMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getWalkGraphMapObjectGroup() ?? null;
}

export function getPlayerPositionMapObjectGroup(): PlayerPositionMapObjectGroup | null {
    return _getCurrentMapObjectGroupManager()?.getPlayerPositionMapObjectGroup() ?? null;
}

/**
 * Shorthand aliases for the browser console. They delegate to the accessors above and are therefore
 * null-safe as well.
 */
export function getEnemies() {
    return getEnemyMapObjectGroup();
}

export function getEnemyPacks() {
    return getEnemyPackMapObjectGroup();
}

export function getEnemyPatrols() {
    return getEnemyPatrolMapObjectGroup();
}

export function getEnemyForcesCheckpoints() {
    return getEnemyForcesCheckpointMapObjectGroup();
}

export function getKillZones() {
    return getKillZoneMapObjectGroup();
}

export function getKillZonePaths() {
    return getKillZonePathMapObjectGroup();
}

export function getPaths() {
    return getPathMapObjectGroup();
}

export function getBrushlines() {
    return getBrushlineMapObjectGroup();
}

export function getArrows() {
    return getArrowMapObjectGroup();
}

export function getMapIcons() {
    return getMapIconMapObjectGroup();
}

export function getDungeonFloorSwitchMarkers() {
    return getDungeonFloorSwitchMarkerMapObjectGroup();
}

export function getUserMousePositions() {
    return getUserMousePositionMapObjectGroup();
}

export function getMountableAreas() {
    return getMountableAreaMapObjectGroup();
}

export function getFloorUnions() {
    return getFloorUnionMapObjectGroup();
}

export function getFloorUnionAreas() {
    return getFloorUnionAreaMapObjectGroup();
}

export function getPlayerPositions() {
    return getPlayerPositionMapObjectGroup();
}

/**
 * Helper functions to help debug the site.
 */
export function getEnemy(id: number) {
    return getEnemies()!.findMapObjectById(id);
}

export function getEnemyPack(id: number) {
    return getEnemyPacks()!.findMapObjectById(id);
}

export function getEnemyPatrol(id: number) {
    return getEnemyPatrols()!.findMapObjectById(id);
}

export function getKillZone(id: number) {
    return getKillZones()!.findMapObjectById(id);
}

export function getPath(id: number) {
    return getPaths()!.findMapObjectById(id);
}

export function getBrushline(id: number) {
    return getBrushlines()!.findMapObjectById(id);
}

export function getMapIcon(id: number) {
    return getMapIcons()!.findMapObjectById(id);
}

export function getDungeonFloorSwitchMarker(id: number) {
    return getDungeonFloorSwitchMarkers()!.findMapObjectById(id);
}

export function getUserMousePosition(id: number) {
    return getUserMousePositions()!.findMapObjectById(id);
}

export function getMountableArea(id: number) {
    return getMountableAreas()!.findMapObjectById(id);
}

export function getPlayerPosition(id: number) {
    return getPlayerPositions()!.findMapObjectById(id);
}

$.fn.insertIndex = function (i: number) {
    // The element we want to swap with
    let $target = this.parent().children().eq(i);

    // Determine the direction of the appended index so we know what side to place it on
    if (this.index() > i) {
        $target.before(this);
    } else {
        $target.after(this);
    }

    return this;
};

// https://medium.com/talk-like/detecting-if-an-element-is-in-the-viewport-jquery-a6a4405a3ea2
$.fn.isInViewport = function () {
    let elementTop = $(this).offset()!.top;
    let elementBottom = elementTop + $(this).outerHeight()!;
    let viewportTop = $(window).scrollTop()!;
    let viewportBottom = viewportTop + $(window).height()!;
    return elementBottom > viewportTop && elementTop < viewportBottom;
};

/**
 * Checks whether an element is entirely within the browser's visible viewport, both
 * vertically and horizontally.
 */
export function isElementFullyVisible(element: Element): boolean {
    let rect = element.getBoundingClientRect();

    return rect.top >= 0 && rect.left >= 0 &&
        rect.bottom <= window.innerHeight && rect.right <= window.innerWidth;
}

/**
 * @see https://stackoverflow.com/a/1099670/771270
 */
export function getQueryParams(): Record<string, string> {
    let qs = document.location.search.split('+').join(' '),
        params: Record<string, string> = {},
        tokens,
        re = /[?&]?([^=]+)=([^&]*)/g;

    let count = 0;
    while (tokens = re.exec(qs)) {
        params[decodeURIComponent(tokens[1])] = decodeURIComponent(tokens[2]);

        // Just in case..
        if (++count > 100) {
            break;
        }
    }

    return params;
}

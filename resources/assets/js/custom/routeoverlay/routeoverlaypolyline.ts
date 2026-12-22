export type RouteOverlayPolylineOptions = L.PolylineOptions & {offset?: number};

export type RouteOverlayPolylineClass = (new (latlngs: L.LatLngExpression[], options?: RouteOverlayPolylineOptions) => L.Polyline) & typeof L.Class & {
        offsetPoints: (points: L.Point[], offset: number) => L.Point[]
    };

/**
 * A polyline drawn a number of pixels to the side of where its points are, so that the lines of several routes
 * running along the same corridor lie side by side instead of on top of each other. The offset is applied each time
 * the line is projected, so it stays the same number of pixels at every zoom level.
 */
export let RouteOverlayPolyline = (L.Polyline.extend({
    options: {
        // Pixels; positive is to the right of the direction the line is drawn in
        offset: 0,
    },

    _projectLatlngs: function (this: L.Polyline & {options: RouteOverlayPolylineOptions}, latlngs: L.LatLng[] | L.LatLng[][], result: L.Point[][], projectedBounds: L.Bounds) {
        let firstRing = result.length;

        L.Polyline.prototype._projectLatlngs.call(this, latlngs, result, projectedBounds);

        if (this.options.offset === 0 || !(latlngs[0] instanceof L.LatLng)) {
            return;
        }

        for (let i = firstRing; i < result.length; i++) {
            result[i] = RouteOverlayPolyline.offsetPoints(result[i], this.options.offset!);
            for (let j = 0; j < result[i].length; j++) {
                projectedBounds.extend(result[i][j]);
            }
        }
    },
}) as RouteOverlayPolylineClass);

/**
 * Moves every point of a line sideways: an end point along the normal of its segment, a point in between along the
 * bisector of its two segments, as far as keeps both segments the offset away from where they were.
 *
 * @param offset Pixels; positive is to the right of the direction of travel
 */
RouteOverlayPolyline.offsetPoints = function (points, offset) {
    // A sharp turn would push its point far out; past this the corner is cut short instead
    let minimumMiterCosine = 0.35;

    let distinct: L.Point[] = [];
    for (let i = 0; i < points.length; i++) {
        let previous = distinct[distinct.length - 1];
        if (previous === undefined || previous.x !== points[i].x || previous.y !== points[i].y) {
            distinct.push(points[i]);
        }
    }

    if (distinct.length < 2) {
        return points;
    }

    let normals = [];
    for (let i = 0; i < distinct.length - 1; i++) {
        let dx = distinct[i + 1].x - distinct[i].x;
        let dy = distinct[i + 1].y - distinct[i].y;
        let length = Math.hypot(dx, dy);
        // Screen y points down, so this is the right-hand side of the direction of travel
        normals.push({x: -dy / length, y: dx / length});
    }

    let result = [];
    for (let i = 0; i < distinct.length; i++) {
        let before = normals[Math.max(0, i - 1)];
        let after = normals[Math.min(normals.length - 1, i)];

        let bisectorX = before.x + after.x;
        let bisectorY = before.y + after.y;
        let bisectorLength = Math.hypot(bisectorX, bisectorY);

        let normalX, normalY, distance;
        if (bisectorLength < 1e-9) {
            // The line turns straight back on itself
            normalX = after.x;
            normalY = after.y;
            distance = offset;
        } else {
            normalX = bisectorX / bisectorLength;
            normalY = bisectorY / bisectorLength;
            distance = offset / Math.max(minimumMiterCosine, (normalX * after.x) + (normalY * after.y));
        }

        result.push(L.point(distinct[i].x + (normalX * distance), distinct[i].y + (normalY * distance)));
    }

    return result;
};

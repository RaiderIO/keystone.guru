/**
 * Edges shorter than this, in map (lat/lng) units, are never bent inwards. Map objects live on a 256x384 map, so
 * outlines of pulls and enemy packs stay convex; only large spreads (e.g. mountable areas) get concave.
 */
export const CONCAVE_HULL_LENGTH_THRESHOLD = 100;

/**
 * Relative concavity of concaveman: an edge bends inwards to a point at most (edge length / concavity) from its nearer
 * end.
 */
export const CONCAVE_HULL_CONCAVITY = 1;

/**
 * The outline that pulls, enemy packs and mountable areas wrap around their points.
 */
export class ConcaveHull {

    /**
     * The concave hull around the given points.
     *
     * @param {Array<[Number, Number]>} points [lat, lng] pairs
     * @returns {Array<[Number, Number]>} [lat, lng] pairs of a closed ring (the first point is repeated at the end);
     * empty when no points were given, a two point ring when all points are the same
     */
    static getHull(points) {
        if (points.length === 0) {
            return [];
        }

        // concaveman returns three copies of a lone point, which createOffsetPolygon turns into an empty outline
        let first = points[0];
        if (points.every(point => point[0] === first[0] && point[1] === first[1])) {
            return [first, first];
        }

        return concaveman(points, CONCAVE_HULL_CONCAVITY, CONCAVE_HULL_LENGTH_THRESHOLD);
    }
}

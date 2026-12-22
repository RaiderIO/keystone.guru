import {MapContext} from './mapcontext.ts';

export class MapContextDungeonRoute extends MapContext {
    static SIGNALS = Object.freeze({
        ...MapContext.SIGNALS,
        PULLGRADIENT_CHANGED: 'pullgradient:changed',
        PULLGRADIENTAPPLYALWAYS_CHANGED: 'pullgradientapplyalways:changed',
        LEVELMIN_CHANGED: 'levelmin:changed',
    });

    constructor(options) {
        super(options);
    }

    /**
     *
     * @param {String} affix
     * @returns {Boolean}
     */
    hasAffix(affix) {
        return this._options.uniqueAffixes.includes(affix);
    }

    /**
     *
     * @returns {Number}|null
     */
    getDungeonDifficulty() {
        return this._options.dungeonDifficulty;
    }

    /**
     *
     * @returns {String}
     */
    getPublicKey() {
        return this._options.publicKey;
    }

    /**
     * The signed url for this route's MDT export, minted server-side at page render.
     * @returns {String}
     */
    getMdtExportUrl() {
        return this._options.mdtExportUrl;
    }

    /**
     * As getMdtExportUrl, but signed for the uncached export the map editor needs.
     * @returns {String}
     */
    getMdtExportUrlUncached() {
        return this._options.mdtExportUrlUncached;
    }

    /**
     *
     * @returns {Number}
     */
    getTeamId() {
        return this._options.teamId;
    }

    /**
     *
     * @returns {Number}
     */
    getSeasonalIndex() {
        return this._options.seasonalIndex;
    }

    /**
     *
     * @param {Number} seasonalIndex
     */
    setSeasonalIndex(seasonalIndex) {
        this._options.seasonalIndex = seasonalIndex;

        // Let everyone know it's changed
        this.signal(MapContext.SIGNALS.SEASONALINDEX_CHANGED, {seasonalIndex: this._options.seasonalIndex});
    }

    /**
     *
     * @returns {string}
     */
    getPullGradient() {
        return this._options.pullGradient;
    }

    /**
     *
     * @param {string} pullGradient
     */
    setPullGradient(pullGradient) {
        this._options.pullGradient = pullGradient;

        // Let everyone know it's changed
        this.signal(MapContextDungeonRoute.SIGNALS.PULLGRADIENT_CHANGED, {pullgradient: this._options.pullGradient});
    }

    /**
     *
     * @returns {Boolean}
     */
    getPullGradientApplyAlways() {
        return this._options.pullGradientApplyAlways;
    }

    /**
     *
     * @param {Boolean} pullGradientApplyAlways
     */
    setPullGradientApplyAlways(pullGradientApplyAlways) {
        this._options.pullGradientApplyAlways = pullGradientApplyAlways;

        // Let everyone know it's changed
        this.signal(MapContextDungeonRoute.SIGNALS.PULLGRADIENTAPPLYALWAYS_CHANGED, {pullgradientapplyalways: this._options.pullGradientApplyAlways});
    }

    /**
     *
     * @returns {Number}
     */
    getEnemyForces() {
        return this._options.enemyForces;
    }

    /**
     *
     * @param {Number} enemyForces
     */
    setEnemyForces(enemyForces) {
        this._options.enemyForces = enemyForces;
    }

    /**
     * @returns {[]}
     */
    getKillZones() {
        return this._options.killZones;
    }

    /**
     * @returns {Object[]}
     */
    getMapIcons() {
        // https://stackoverflow.com/a/1584377/771270
        return _.union(this._options.mapIcons, this._options.dungeon.mapIcons);
    }

    /**
     * @returns {[]}
     */
    getKillZonePaths() {
        return this._options.killZonePaths ?? [];
    }

    /**
     * @returns {[]}
     */
    getPaths() {
        return this._options.paths;
    }

    /**
     * @returns {[]}
     */
    getBrushlines() {
        return this._options.brushlines;
    }

    /**
     * @returns {[]}
     */
    getArrows() {
        return this._options.arrows;
    }

    /**
     * "enemyRaidMarkers":[{"enemy_id":6891,"raid_marker_key":"skull"}]
     * @returns {{enemy_id: number, raid_marker_key: string}[]}
     */
    getEnemyRaidMarkers() {
        return this._options.enemyRaidMarkers;
    }

    /**
     * @returns {Number}
     */
    getLevelMin() {
        return this._options.levelMin;
    }

    /**
     * @param {Number} levelMin
     */
    setLevelMin(levelMin) {
        if (this._options.levelMin === levelMin) {
            return;
        }

        this._options.levelMin = levelMin;

        this.signal(MapContextDungeonRoute.SIGNALS.LEVELMIN_CHANGED, {levelMin: levelMin});
    }

    /**
     *
     * @returns {Number}
     */
    getLevelMax() {
        return this._options.levelMax;
    }

    /**
     * @param {Number} levelMax
     */
    setLevelMax(levelMax) {
        this._options.levelMax = levelMax;
    }

    getDescription() {
        return this._options.description;
    }

    setDescription(description) {
        this._options.description = description;
    }

    getDungeonRouteClass() {
        return this._options.dungeonRouteClass;
    }
}

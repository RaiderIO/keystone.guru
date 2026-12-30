import {MapContext} from './mapcontext.ts';
import type {
    ArrowPayload,
    BrushlinePayload,
    DungeonRoutePropertiesPayload,
    EnemyRaidMarkerPayload,
    KillZonePathSegmentPayload,
    KillZonePayload,
    MapContextDungeonRoutePayload,
    MapIconPayload,
    MapTextPayload,
    PathPayload,
    PolygonPayload,
} from '../../types/map-payload.d.ts';
import type {MapContextOptions} from './mapcontext.ts';

export type DungeonRouteProperties = DungeonRoutePropertiesPayload;

export interface MapContextDungeonRouteOptions extends Omit<MapContextOptions, keyof MapContextDungeonRoutePayload>,
    Omit<MapContextDungeonRoutePayload, 'pullGradientApplyAlways'> {
    /** As sent, or as the settings of the page changed it */
    pullGradientApplyAlways: number | boolean;
    /** Not sent */
    seasonalIndex?: number;
}

export class MapContextDungeonRoute extends MapContext {
    static SIGNALS = Object.freeze({
        ...MapContext.SIGNALS,
        PULLGRADIENT_CHANGED: 'pullgradient:changed',
        PULLGRADIENTAPPLYALWAYS_CHANGED: 'pullgradientapplyalways:changed',
        LEVELMIN_CHANGED: 'levelmin:changed',
    });

    declare _options: MapContextDungeonRouteOptions;

    constructor(options: MapContextDungeonRouteOptions) {
        super(options);
    }

    hasAffix(affix: string): boolean {
        return this._options.uniqueAffixes.includes(affix);
    }

    getDungeonDifficulty(): number | null {
        return this._options.dungeonDifficulty;
    }

    getPublicKey(): string {
        return this._options.publicKey;
    }

    /**
     * The signed url for this route's MDT export, minted server-side at page render.
     */
    getMdtExportUrl(): string {
        return this._options.mdtExportUrl;
    }

    /**
     * As getMdtExportUrl, but signed for the uncached export the map editor needs.
     */
    getMdtExportUrlUncached(): string {
        return this._options.mdtExportUrlUncached;
    }

    getTeamId(): number | null {
        return this._options.teamId;
    }

    getSeasonalIndex(): number | undefined {
        return this._options.seasonalIndex;
    }

    setSeasonalIndex(seasonalIndex: number) {
        this._options.seasonalIndex = seasonalIndex;

        // Let everyone know it's changed
        this.signal(MapContext.SIGNALS.SEASONALINDEX_CHANGED, {seasonalIndex: this._options.seasonalIndex});
    }

    getPullGradient(): string {
        return this._options.pullGradient;
    }

    setPullGradient(pullGradient: string) {
        this._options.pullGradient = pullGradient;

        // Let everyone know it's changed
        this.signal(MapContextDungeonRoute.SIGNALS.PULLGRADIENT_CHANGED, {pullgradient: this._options.pullGradient});
    }

    getPullGradientApplyAlways(): number | boolean {
        return this._options.pullGradientApplyAlways;
    }

    setPullGradientApplyAlways(pullGradientApplyAlways: boolean) {
        this._options.pullGradientApplyAlways = pullGradientApplyAlways;

        // Let everyone know it's changed
        this.signal(MapContextDungeonRoute.SIGNALS.PULLGRADIENTAPPLYALWAYS_CHANGED, {pullgradientapplyalways: this._options.pullGradientApplyAlways});
    }

    getEnemyForces(): number {
        return this._options.enemyForces;
    }

    setEnemyForces(enemyForces: number) {
        this._options.enemyForces = enemyForces;
    }

    getKillZones(): KillZonePayload[] {
        return this._options.killZones;
    }

    getMapIcons(): MapIconPayload[] {
        // https://stackoverflow.com/a/1584377/771270
        return _.union(this._options.mapIcons, this._options.dungeon.mapIcons);
    }

    getKillZonePaths(): KillZonePathSegmentPayload[] {
        return this._options.killZonePaths ?? [];
    }

    getPaths(): PathPayload[] {
        return this._options.paths;
    }

    getBrushlines(): BrushlinePayload[] {
        return this._options.brushlines;
    }

    getArrows(): ArrowPayload[] {
        return this._options.arrows;
    }

    getPolygons(): PolygonPayload[] {
        return this._options.polygons;
    }

    getMapTexts(): MapTextPayload[] {
        return this._options.mapTexts;
    }

    /**
     * "enemyRaidMarkers":[{"enemy_id":6891,"raid_marker_key":"skull"}]
     */
    getEnemyRaidMarkers(): EnemyRaidMarkerPayload[] {
        return this._options.enemyRaidMarkers;
    }

    getLevelMin(): number {
        return this._options.levelMin;
    }

    setLevelMin(levelMin: number) {
        if (this._options.levelMin === levelMin) {
            return;
        }

        this._options.levelMin = levelMin;

        this.signal(MapContextDungeonRoute.SIGNALS.LEVELMIN_CHANGED, {levelMin: levelMin});
    }

    getLevelMax(): number {
        return this._options.levelMax;
    }

    setLevelMax(levelMax: number) {
        this._options.levelMax = levelMax;
    }

    getDescription() {
        return this._options.description;
    }

    setDescription(description: string) {
        this._options.description = description;
    }

    getDungeonRouteClass() {
        return this._options.dungeonRouteClass;
    }
}

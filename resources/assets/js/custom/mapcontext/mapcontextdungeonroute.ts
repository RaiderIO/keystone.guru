import {MapContext} from './mapcontext.ts';
import type {KillZonePathSegment} from '../mapobjectgroups/killzonepathmapobjectgroup.ts';
import type {RemoteMapObject} from '../mapobjectgroups/mapobjectgroup.ts';
import type {MapContextOptions} from './mapcontext.ts';

/**
 * The route itself, see MapContextDungeonRouteProperties.php: part of the map context on a route's own page, and what
 * /ajax/dungeonroute/{publicKey}/mapcontext returns.
 */
export interface DungeonRouteProperties {
    publicKey: string;
    title: string;
    authorName: string | null;
    url: string;
    teamId: number;
    description: string;
    pullGradient: string;
    pullGradientApplyAlways: boolean;
    enemyForces: number;
    levelMin: number;
    levelMax: number;
    dungeonDifficulty: number | null;
    mdtExportUrl: string;
    mdtExportUrlUncached: string;
    killZonePaths?: KillZonePathSegment[];
    killZones: RemoteMapObject[];
    mapIcons: RemoteMapObject[];
    paths: RemoteMapObject[];
    brushlines: RemoteMapObject[];
    arrows: RemoteMapObject[];
    polygons: RemoteMapObject[];
    mapTexts: RemoteMapObject[];
    enemyRaidMarkers: {enemy_id: number, raid_marker_key: string}[];
    uniqueAffixes: string[];
    dungeonRouteClass: string;
}

export interface MapContextDungeonRouteOptions extends MapContextOptions, DungeonRouteProperties {
    seasonalIndex: number;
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

    getTeamId(): number {
        return this._options.teamId;
    }

    getSeasonalIndex(): number {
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

    getPullGradientApplyAlways(): boolean {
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

    getKillZones(): RemoteMapObject[] {
        return this._options.killZones;
    }

    getMapIcons(): RemoteMapObject[] {
        // https://stackoverflow.com/a/1584377/771270
        return _.union(this._options.mapIcons, this._options.dungeon.mapIcons);
    }

    getKillZonePaths(): KillZonePathSegment[] {
        return this._options.killZonePaths ?? [];
    }

    getPaths(): RemoteMapObject[] {
        return this._options.paths;
    }

    getBrushlines(): RemoteMapObject[] {
        return this._options.brushlines;
    }

    getArrows(): RemoteMapObject[] {
        return this._options.arrows;
    }

    getPolygons(): RemoteMapObject[] {
        return this._options.polygons;
    }

    getMapTexts(): RemoteMapObject[] {
        return this._options.mapTexts;
    }

    /**
     * "enemyRaidMarkers":[{"enemy_id":6891,"raid_marker_key":"skull"}]
     */
    getEnemyRaidMarkers(): {enemy_id: number, raid_marker_key: string}[] {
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

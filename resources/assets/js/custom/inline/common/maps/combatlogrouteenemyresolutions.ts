import {HEAT_COMBINE_MODE_MAX} from '../../../constants.ts';
import {StateManager} from '../../../statemanager.ts';
import {getQueryParams} from '../../../util.ts';
import {SearchInlineBase} from '../../base/searchinlinebase.ts';
import type {CombatLogRouteEnemyResolutionsSearchOptions} from '../search/searchhandlercombatlogrouteenemyresolutions.ts';

/** One match of the enemy resolutions lines endpoint: where it was engaged, and the enemy it resolved to. */
export interface EnemyResolutionLine {
    floor_id: number;
    lat: number;
    lng: number;
    enemy_lat: number;
    enemy_lng: number;
    distance: number;
    weighted_distance: number;
    npc_id: number | null;
    npc_name: string | null;
    enemy_id: number;
    dungeon_route_id: number | null;
    dungeon_route_public_key: string | null;
    dungeon_route_url: string | null;
    /** The deployment the match was imported from; null when it was recorded here. */
    source: string | null;
}

/** One pack, or enemy without a pack, of the enemy resolutions groups endpoint. */
export interface EnemyResolutionGroup {
    floor_id: number;
    enemy_pack_id: number | null;
    enemy_pack_group: number | null;
    enemy_ids: number[];
    npc_names: string;
    count: number;
    route_count: number;
    route_share: number;
    engaged_centroid: {lat: number, lng: number};
    mapped_centroid: {lat: number, lng: number};
    displacement: number;
    direction_consistency: number;
    shape_ratio: number | null;
    first_seen: string | null;
    last_seen: string | null;
    verdict: string;
    low_volume: boolean;
    suggestion: string;
}

interface EnemyResolutionsRequestData {
    dungeon_id: number;
    mapping_version_id: number;
    npc_id?: number[];
    min_distance?: string;
}

export interface CommonMapsCombatLogRouteEnemyResolutionsOptions extends CombatLogRouteEnemyResolutionsSearchOptions {
    dungeonId: number;
    mappingVersionId: number;
    pageUrl: string;
    linesUrl: string;
    showLinesSelector: string;
    linePopupTexts: Record<'npc' | 'distance' | 'weighted' | 'route' | 'importedRoute' | 'noRoute', string>;
    groupsUrl: string;
    showGroupsSelector: string;
    /** By verdict key. */
    verdictColors: Record<string, string>;
    deleteUrl: string;
    filterMappingVersionIdSelector: string;
    filterNpcIdSelector: string;
    filterMetricSelector: string;
    filterMinDistanceSelector: string;
    clearButtonSelector: string;
}

export class CommonMapsCombatLogRouteEnemyResolutions extends SearchInlineBase {
    declare options: CommonMapsCombatLogRouteEnemyResolutionsOptions;
    declare _lines: EnemyResolutionLine[];
    declare _lineRequestId: number | undefined;
    declare _lineLayerGroup: L.LayerGroup | undefined;
    declare _groups: EnemyResolutionGroup[];
    declare _groupRequestId: number | undefined;
    declare _groupLayerGroup: L.LayerGroup | undefined;

    constructor(id: string, bladePath: string, options: CommonMapsCombatLogRouteEnemyResolutionsOptions) {
        super(new SearchHandlerCombatLogRouteEnemyResolutions(options), id, bladePath, options);

        this.filters = {
            'dungeon_id': new SearchFilterPassThrough(),
            'mapping_version_id': new SearchFilterPassThrough(),
            // Registered rather than read in _search() so that SearchInlineBase restores them from the URL - a
            // shared link to a hot spot must come back with the same weighting and cut-off
            'metric': new SearchFilterInputChange(options.filterMetricSelector, this._search.bind(this)),
            'min_distance': new SearchFilterInputChange(options.filterMinDistanceSelector, this._search.bind(this)),
        };
        this.filters['dungeon_id'].setValue(options.dungeonId);
        this.filters['mapping_version_id'].setValue(options.mappingVersionId);
    }

    activate() {
        super.activate();

        // A cell's weight here is a distance, not a count of records, so the renderer must not add up the cells it
        // folds together
        getState().getDungeonMap().pluginHeat.setCombineMode(HEAT_COMBINE_MODE_MAX);
        getState().getDungeonMap().pluginHeat.toggle(true);

        // The map context (enemies, floor unions) is built server-side for the selected mapping version, and so are
        // the per-npc counts in the npc filter - switching is a navigation, not a re-fetch.
        $(this.options.filterMappingVersionIdSelector).on('change', (event) => {
            this._navigateTo(`${this.options.pageUrl}?dungeon_id=${this.options.dungeonId}&mapping_version_id=${$(event.target as HTMLSelectElement).val()}`);
        });

        $(this.options.filterNpcIdSelector).on('change', () => this._search());

        // The npc selection goes into the URL from _search(), but it is not a registered filter - nothing restores
        // it the way SearchInlineBase restores the others, so a shared link would come back showing every npc
        this._restoreNpcSelectionFromQueryParams();

        $(this.options.clearButtonSelector).on('click', () => {
            $.ajax({type: 'DELETE', url: this.options.deleteUrl, data: {dungeon_id: this.options.dungeonId}})
                .done(() => {
                    // The counts in both filters are rendered server-side - reload to reset them
                    this._reload();
                });
        });

        // Lines: redrawn whenever the floor changes (the layer group survives a floor switch, so it has to be
        // cleared by hand) and refetched with every search
        this._lines = [];
        $(this.options.showLinesSelector).on('change', () => this._redrawLines());

        // Pack groups: same lifecycle as the lines
        this._groups = [];
        $(this.options.showGroupsSelector).on('change', () => this._redrawGroups());

        // One listener for both: with APP_DEBUG on, a second registration of the same listener is ignored
        getState().register(StateManager.SIGNALS.FLOORID_CHANGED, this, () => {
            this._redrawLines();
            this._redrawGroups();
        });

        this._search();
    }

    /**
     * @protected
     */
    _search(options: any = {}, queryParameters: Record<string, any> = {}, queryParametersUrlBlacklist: string[] = []) {
        let npcIds = this._getSelectedNpcIds();

        if (npcIds.length > 0) {
            queryParameters = $.extend({}, queryParameters, {'npc_id': npcIds});
        }

        super._search(options, queryParameters, queryParametersUrlBlacklist);

        this._fetchLines(npcIds);
        this._fetchGroups(npcIds);
    }

    /**
     * @protected
     */
    _fetchLines(npcIds: number[]) {
        if (!this.options.linesUrl) {
            return;
        }

        let data: EnemyResolutionsRequestData = {dungeon_id: this.options.dungeonId, mapping_version_id: this.options.mappingVersionId};
        if (npcIds.length > 0) {
            data.npc_id = npcIds;
        }

        // Read from the filter rather than the input, so the lines and the heatmap under them can never end up
        // filtering on different values
        let minDistance = this.filters['min_distance'].getValue();
        if (minDistance !== '' && minDistance !== null && typeof minDistance !== 'undefined') {
            data.min_distance = minDistance;
        }

        // Rapid filter changes fire overlapping requests - only the latest one may paint, so a slower earlier
        // response is discarded when it returns
        let requestId = this._lineRequestId = (this._lineRequestId || 0) + 1;

        $.ajax({type: 'GET', url: this.options.linesUrl, data: data, dataType: 'json'})
            .done((json) => {
                if (requestId !== this._lineRequestId) {
                    return;
                }

                this._lines = (json && json.data) || [];
                this._redrawLines();
            });
    }

    /**
     * @protected
     */
    _fetchGroups(npcIds: number[]) {
        if (!this.options.groupsUrl) {
            return;
        }

        let data: EnemyResolutionsRequestData = {dungeon_id: this.options.dungeonId, mapping_version_id: this.options.mappingVersionId};
        if (npcIds.length > 0) {
            data.npc_id = npcIds;
        }

        let minDistance = this.filters['min_distance'].getValue();
        if (minDistance !== '' && minDistance !== null && typeof minDistance !== 'undefined') {
            data.min_distance = minDistance;
        }

        let requestId = this._groupRequestId = (this._groupRequestId || 0) + 1;

        $.ajax({type: 'GET', url: this.options.groupsUrl, data: data, dataType: 'json'})
            .done((json) => {
                if (requestId !== this._groupRequestId) {
                    return;
                }

                this._groups = (json && json.data) || [];
                this._redrawGroups();
            })
            .fail(() => {
                if (requestId !== this._groupRequestId) {
                    return;
                }

                // Arrows of the previous filter would otherwise sit under the new heatmap, verdicts and all
                this._groups = [];
                this._redrawGroups();
            });
    }

    /**
     * @private
     */
    _getGroupLayerGroup(): L.LayerGroup {
        if (!this._groupLayerGroup) {
            this._groupLayerGroup = L.layerGroup().addTo(getState().getDungeonMap().leafletMap);
        }

        return this._groupLayerGroup;
    }

    /**
     * Draws a dashed arrow per pack group on the current floor, from its mapped centroid to where it is engaged, in its
     * verdict's colour - faded when it was seen in few routes.
     * @protected
     */
    _redrawGroups() {
        let layerGroup = this._getGroupLayerGroup();
        layerGroup.clearLayers();

        let $toggle = $(this.options.showGroupsSelector);
        if ($toggle.length > 0 && !$toggle.is(':checked')) {
            return;
        }

        let currentFloor = (getState().getCurrentFloor() as {id: number} | false);
        if (!currentFloor) {
            return;
        }

        for (let group of this._groups) {
            if (group.floor_id !== currentFloor.id) {
                continue;
            }

            let color   = this.options.verdictColors[group.verdict] ?? '#ffffff';
            let opacity = group.low_volume ? 0.3 : 0.9;
            let mapped  = ([group.mapped_centroid.lat, group.mapped_centroid.lng] as L.LatLngTuple);
            let engaged = ([group.engaged_centroid.lat, group.engaged_centroid.lng] as L.LatLngTuple);
            let popup   = this._getGroupPopupHtml(group);

            L.polyline([mapped, engaged], {color: color, weight: 3, opacity: opacity, dashArray: '6 4'})
                .bindPopup(popup, {maxWidth: 360}).addTo(layerGroup);
            L.circleMarker(mapped, {radius: 4, color: color, weight: 2, opacity: opacity, fillOpacity: 0})
                .bindPopup(popup, {maxWidth: 360}).addTo(layerGroup);
            L.circleMarker(engaged, {
                radius: 5 + 2 * Math.log2(Math.max(1, group.route_count)),
                color: color, weight: 2, opacity: opacity, fillColor: color, fillOpacity: group.low_volume ? 0.15 : 0.6,
            }).bindPopup(popup, {maxWidth: 360}).addTo(layerGroup);
        }
    }

    /**
     * @private
     */
    _getGroupPopupHtml(group: EnemyResolutionGroup): string {
        let escape = (text: string | null) => $('<span>').text(text ?? '').html();
        let color  = this.options.verdictColors[group.verdict] ?? '#ffffff';
        let title  = group.enemy_pack_id === null
            ? lang.get('js.enemy_resolution_group_enemy', {id: group.enemy_ids[0]})
            : lang.get('js.enemy_resolution_group_pack', {group: group.enemy_pack_group ?? '-', id: group.enemy_pack_id});

        let rows = [
            `<div><strong>${escape(title)}</strong> ` +
            `<span class="badge" style="background-color: ${color}">${escape(lang.get(`js.enemy_resolution_group_verdict_${group.verdict}`))}</span></div>`,
            `<div>${escape(group.npc_names)}</div>`,
            `<div>${escape(lang.get('js.enemy_resolution_group_resolutions', {count: group.count, routes: group.route_count, share: String(Math.round(group.route_share * 100))}))}</div>`,
            `<div>${escape(lang.get('js.enemy_resolution_group_displacement', {distance: String(Math.round(group.displacement))}))}</div>`,
            `<div class="text-muted small">${escape(lang.get('js.enemy_resolution_group_consistency', {consistency: group.direction_consistency, ratio: group.shape_ratio ?? '-'}))}</div>`,
            `<div class="text-muted small">${escape(lang.get('js.enemy_resolution_group_seen', {first: (group.first_seen ?? '').substring(0, 10), last: (group.last_seen ?? '').substring(0, 10)}))}</div>`,
        ];

        if (group.low_volume) {
            rows.push(`<div class="text-warning small">${escape(lang.get('js.enemy_resolution_group_low_volume'))}</div>`);
        }

        rows.push(`<div class="mt-1"><em>${escape(group.suggestion)}</em></div>`);

        return rows.join('');
    }

    /**
     * @private
     */
    _getLineLayerGroup(): L.LayerGroup {
        if (!this._lineLayerGroup) {
            this._lineLayerGroup = L.layerGroup().addTo(getState().getDungeonMap().leafletMap);
        }

        return this._lineLayerGroup;
    }

    /**
     * Draws a line per recorded match on the current floor, from where the engagement happened to the enemy it
     * resolved to, redder the further off it was.
     * @protected
     */
    _redrawLines() {
        let layerGroup = this._getLineLayerGroup();
        layerGroup.clearLayers();

        let $toggle = $(this.options.showLinesSelector);
        if ($toggle.length > 0 && !$toggle.is(':checked')) {
            return;
        }

        let currentFloor = (getState().getCurrentFloor() as {id: number} | false);
        if (!currentFloor) {
            return;
        }

        let worst = this._lines.reduce((result, line) => Math.max(result, line.weighted_distance), 1);

        for (let line of this._lines) {
            if (line.floor_id !== currentFloor.id) {
                continue;
            }

            L.polyline([[line.lat, line.lng], [line.enemy_lat, line.enemy_lng]], {
                color: this._getLineColor(line.weighted_distance / worst),
                weight: 2,
                opacity: 0.8,
            }).bindPopup(this._getLinePopupHtml(line), {maxWidth: 360}).addTo(layerGroup);
        }
    }

    /**
     * @param severity 0..1
     * @private
     */
    _getLineColor(severity: number): string {
        // Same reading as the heatmap underneath: yellow is bad, red is worse
        return severity >= 0.8 ? '#e74c3c' : (severity >= 0.5 ? '#e67e22' : '#f1c40f');
    }

    /**
     * @private
     */
    _getLinePopupHtml(line: EnemyResolutionLine): string {
        let texts   = this.options.linePopupTexts;
        let escape  = (text: string | null) => $('<span>').text(text ?? '').html();
        let replace = (text: string, replacements: Record<string, any>) => Object.entries(replacements)
            .reduce((result, [key, value]) => result.replaceAll(`:${key}`, escape(value ?? '-')), text);

        let rows = [
            `<div><strong>${replace(texts.npc, {name: line.npc_name ?? line.npc_id, id: line.npc_id})}</strong></div>`,
            `<div>${replace(texts.distance, {distance: line.distance, enemy: line.enemy_id})}</div>`,
        ];

        // The two recorded distances say whether kill priority moved this match, and they say it about the match as
        // it happened - the enemy's priority as it is mapped today may be a different number entirely
        if (Math.abs(line.weighted_distance - line.distance) >= 0.1) {
            rows.push(`<div>${replace(texts.weighted, {weighted: line.weighted_distance})}</div>`);
        }

        if (line.dungeon_route_url) {
            rows.push(`<div><a href="${escape(line.dungeon_route_url)}" target="_blank" rel="noopener noreferrer">` +
                `<i class="fas fa-external-link-alt me-1"></i>${replace(texts.route, {key: line.dungeon_route_public_key})}</a></div>`);
        } else if (line.source) {
            // An imported row has no local route to link: its id is the one the deployment it came from uses
            rows.push(`<div>${replace(texts.importedRoute, {source: line.source, id: line.dungeon_route_id})}</div>`);
        } else {
            rows.push(`<div>${escape(texts.noRoute)}</div>`);
        }

        return rows.join('');
    }

    /**
     * @protected
     */
    _navigateTo(url: string) {
        window.location.href = url;
    }

    /**
     * @protected
     */
    _reload() {
        window.location.reload();
    }

    /**
     * @private
     */
    _restoreNpcSelectionFromQueryParams() {
        let npcIds = (getQueryParams()['npc_id'] ?? '').toString().split(',').filter((npcId) => npcId.length > 0);
        if (npcIds.length === 0) {
            return;
        }

        let select = $<HTMLSelectElement>(this.options.filterNpcIdSelector)[0];
        if (!select) {
            return;
        }

        if (select.tomselect) {
            // Silent: activate() searches once on its own, and a change here would have it search twice
            select.tomselect.setValue(npcIds, true);
        } else {
            $(select).val(npcIds);
        }
    }

    /**
     * @private
     */
    _getSelectedNpcIds(): number[] {
        let selectedVals = $(this.options.filterNpcIdSelector).val();

        return selectedVals
            ? (Array.isArray(selectedVals) ? selectedVals : [selectedVals]).map(Number).filter(Number.isFinite)
            : [];
    }

}

import type {HeatmapFloorData} from '../../../mapplugins/heatplugin.ts';
import {SearchHandler} from './searchhandler.ts';

export interface CombatLogRouteEnemyResolutionsSearchOptions {
    routesContainerSelector: string;
    routesListSelector: string;
    summarySelector: string;
    /** With :drawn, :total and :max placeholders. */
    summaryText: string;
}

/** The enemy resolutions endpoint's answer. */
export interface CombatLogRouteEnemyResolutionsResponse {
    data?: HeatmapFloorData[];
    weight_max: number;
    grid_size_x: number;
    grid_size_y: number;
    drawn_count?: number;
    resolution_count?: number;
    /** Some of the routes these happened in; empty unless one npc is selected. */
    dungeon_routes?: {url: string, title: string}[];
}

export class SearchHandlerCombatLogRouteEnemyResolutions extends SearchHandler {
    constructor(options: CombatLogRouteEnemyResolutionsSearchOptions) {
        super({
            loaderFn: function (isLoading: boolean, responseText: string | null) {
                if (isLoading || responseText === null) {
                    return;
                }
                try {
                    let json: CombatLogRouteEnemyResolutionsResponse | null = JSON.parse(responseText);
                    if (!json) {
                        return;
                    }

                    if (json.data) {
                        getState().getDungeonMap().pluginHeat.setRawLatLngsPerFloor(
                            json.data, null!, null!, json.weight_max, json.grid_size_x, json.grid_size_y
                        );
                    }

                    $(options.summarySelector).text(
                        options.summaryText
                            .replace(':drawn', (json.drawn_count ?? 0).toLocaleString())
                            .replace(':total', (json.resolution_count ?? 0).toLocaleString())
                            .replace(':max', (json.weight_max ?? 0).toLocaleString())
                    );

                    const $container = $(options.routesContainerSelector);
                    const $list = $(options.routesListSelector);
                    const routes = json.dungeon_routes ?? [];

                    $list.empty();

                    if (routes.length > 0) {
                        routes.forEach(function (route) {
                            $list.append(
                                $('<a>')
                                    .addClass('d-block text-truncate mb-1')
                                    .attr('href', route.url)
                                    .attr('target', '_blank')
                                    .attr('rel', 'noopener noreferrer')
                                    .html('<i class="fas fa-external-link-alt me-1"></i>' + $('<span>').text(route.title).html())
                            );
                        });
                        $container.show();
                    } else {
                        $container.hide();
                    }
                } catch (e) {
                    console.error('CombatLogRouteEnemyResolutions: failed to parse response', e);
                }
            },
        });
    }

    protected getSearchUrl(): string {
        console.assert(this instanceof SearchHandlerCombatLogRouteEnemyResolutions, 'this is not a SearchHandlerCombatLogRouteEnemyResolutions', this);
        return `/ajax/admin/combatlogroute/enemy-resolutions`;
    }

    protected getAjaxOptions(): JQuery.AjaxSettings {
        return {
            type: 'GET',
            dataType: 'json',
        };
    }
}

import type {HeatmapFloorData} from '../../../mapplugins/heatplugin.ts';
import {SearchHandler} from './searchhandler.ts';

export interface CombatLogRouteEnemyFailuresSearchOptions {
    routesContainerSelector: string;
    routesListSelector: string;
}

/** The enemy failures endpoint's answer. */
export interface CombatLogRouteEnemyFailuresResponse {
    data?: HeatmapFloorData[];
    weight_max: number;
    grid_size_x: number;
    grid_size_y: number;
    /** Some of the routes these happened in; empty unless one npc is selected. */
    dungeon_routes?: {url: string, title: string}[];
}

export class SearchHandlerCombatLogRouteEnemyFailures extends SearchHandler {
    constructor(options: CombatLogRouteEnemyFailuresSearchOptions) {
        super({
            loaderFn: function (isLoading: boolean, responseText: string | null) {
                if (isLoading || responseText === null) {
                    return;
                }
                try {
                    let json: CombatLogRouteEnemyFailuresResponse | null = JSON.parse(responseText);
                    if (json && json.data) {
                        getState().getDungeonMap().pluginHeat.setRawLatLngsPerFloor(
                            json.data, null!, null!, json.weight_max, json.grid_size_x, json.grid_size_y
                        );
                    }

                    if (json) {
                        const $container = $(options.routesContainerSelector);
                        const $list      = $(options.routesListSelector);
                        const routes     = json.dungeon_routes ?? [];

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
                    }
                } catch (e) {
                    console.error('CombatLogRouteEnemyFailures: failed to parse response', e);
                }
            },
        });
    }

    protected getSearchUrl(): string {
        console.assert(this instanceof SearchHandlerCombatLogRouteEnemyFailures, 'this is not a SearchHandlerCombatLogRouteEnemyFailures', this);
        return `/ajax/admin/combatlogroute/enemy-failures`;
    }

    protected getAjaxOptions(): JQuery.AjaxSettings {
        return {
            type: 'GET',
            dataType: 'json',
        };
    }
}

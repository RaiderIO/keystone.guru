import {EnemyForcesManager} from '../enemyforces/enemyforcesmanager.ts';
import {MapContext} from '../mapcontext/mapcontext.ts';
import {getHandlebarsDefaultVariables, getKillZoneMapObjectGroup} from '../util.ts';
import {MapControl} from './mapcontrol.ts';
import type {SignalEvent} from '../signalable.ts';
import type {MapControlOptions} from './mapcontrol.ts';

export class EnemyForcesControls extends MapControl {
    declare loaded: boolean;
    declare statusbar: HTMLElement | null;
    declare mapControlOptions: MapControlOptions;

    constructor(map: DungeonMap) {
        super(map);
        console.assert(this instanceof EnemyForcesControls, 'this is not EnemyForcesControls', this);

        let self = this;

        this.loaded = false;
        this.map = map;
        this.statusbar = null;

        this.map.enemyForcesManager.register(EnemyForcesManager.SIGNALS.ENEMYFORCES_CHANGED, this, this._onEnemyForcesChanged.bind(this));

        // Just the initial enemy forces upon page load.
        this._onEnemyForcesChanged(this.map.enemyForcesManager.getEnemyForces());

        this.mapControlOptions = {
            onAdd: function (leafletMap: L.Map) {
                let template = Handlebars.templates[self.map.options.embed ? 'map_enemy_forces_template_embed' : 'map_enemy_forces_template_view'];

                let data = $.extend({}, getHandlebarsDefaultVariables(), {
                    enemy_forces_total: self.map.enemyForcesManager.getEnemyForcesRequired()
                });

                // Build the status bar from the template
                self.statusbar = $(template(data))[0];

                return self.statusbar;
            }
        };

        // Update the total count when teeming was changed
        getState().getMapContext().register(MapContext.SIGNALS.TEEMING_CHANGED, this, function () {
            self.refreshUI();
        });

        this.loaded = true;
    }

    /**
     * Sets the enemy forces to a specific value.
     * @private
     */
    _onEnemyForcesChanged(enemyForcesChangedEvent: SignalEvent | number) {
        console.assert(this instanceof EnemyForcesControls, 'this is not EnemyForcesControls', this);

        this.refreshUI();

        // Don't trigger this when loading in the route and the value actually changed
        if (this.loaded) {
            let $enemyForces = $('#map_enemy_forces');
            // Show a short flash of green using the flash class
            $enemyForces.addClass('update');

            $enemyForces.addClass('flash');
            setTimeout(function () {
                $enemyForces.removeClass('flash');
            }, 1000);
        }
    }

    /**
     * Refreshes the UI to reflect the current enemy forces state
     */
    refreshUI() {
        console.assert(this instanceof EnemyForcesControls, 'this is not EnemyForcesControls', this);

        let currentEnemyForces = this.map.enemyForcesManager.getEnemyForces();
        let enemyForcesRequired = this.map.enemyForcesManager.getEnemyForcesRequired();
        let enemyForcesPercent = enemyForcesRequired === 0 ? 0 : ((currentEnemyForces / enemyForcesRequired) * 100);
        let $enemyForces = $('#map_enemy_forces');
        let $enemyForcesStatus = $('#map_enemy_forces_status');

        $enemyForces.removeClass('map_enemy_forces_too_little_warning map_enemy_forces_too_much_warning map_enemy_forces_ok');
        $enemyForcesStatus.attr('title', '');

        let killZoneMapObjectGroup = getKillZoneMapObjectGroup()!;
        if (!killZoneMapObjectGroup.hasKilledAllRequiredEnemies()) {
            $enemyForcesStatus.attr('title', lang.get('js.enemy_forces_not_all_required_enemies_killed_label'))
            $enemyForces.addClass('map_enemy_forces_too_little_warning');

            $('#map_enemy_forces_success').hide();
            $('#map_enemy_forces_warning').show();
        } else if (currentEnemyForces >= enemyForcesRequired) {
            if (enemyForcesPercent > 110) {
                $enemyForcesStatus.attr('title', lang.get('js.enemy_forces_too_much_label'));
                $enemyForces.addClass('map_enemy_forces_too_much_warning');

                $('#map_enemy_forces_success').hide();
                $('#map_enemy_forces_warning').show();
            } else if (enemyForcesPercent >= 100) {
                $enemyForcesStatus.attr('title', '')
                $enemyForces.addClass('map_enemy_forces_ok');
                $('#map_enemy_forces_success').show();
                $('#map_enemy_forces_warning').hide();
            }
        } else if (enemyForcesPercent < 100) {
            $enemyForcesStatus.attr('title', lang.get('js.enemy_forces_too_little_label'));
            $enemyForces.addClass('map_enemy_forces_too_little_warning');
            $('#map_enemy_forces_success').hide();
            $('#map_enemy_forces_warning').show();
        }

        let $mapEnemyForcesPercent = $('#map_enemy_forces_percent')
            .html(Math.round(enemyForcesPercent * 10) / 10 + '%');

        if (this.map.options.embed) {
            $mapEnemyForcesPercent.attr('title', `${currentEnemyForces}/${enemyForcesRequired}`)
                .refreshTooltips();
        }

        $enemyForcesStatus.toggleTooltips($enemyForcesStatus.attr('title') !== '');

        $('#map_enemy_forces_count').html(currentEnemyForces as unknown as string);
        $('#map_enemy_forces_count_total').html(enemyForcesRequired as unknown as string);

        $('#map_enemy_forces_override_warning').toggle(this.map.enemyForcesManager.getEnemyForcesOverride() !== null);

        $enemyForcesStatus.refreshTooltips();
    }

    /**
     * Adds the Control to the current LeafletMap
     */
    addControl() {
        console.assert(this instanceof EnemyForcesControls, 'this is not EnemyForcesControls', this);

        // Code for the statusbar
        L.Control.Statusbar = L.Control.extend(this.mapControlOptions) as typeof L.Control.Statusbar;

        L.control.statusbar = function (opts) {
            return new L.Control.Statusbar(opts);
        };

        this._mapControl = L.control.statusbar({position: 'bottomhorizontalcenter'}).addTo(this.map.leafletMap);

        // Add the leaflet draw control to the sidebar
        let container = this._mapControl.getContainer()!;
        let $targetContainer = $('#edit_route_enemy_forces_container');
        $targetContainer.append(container);

        // Fix for Edge prioritizing float: left; from leaflet-control, leading to the div having 1 pixel width rather
        // than the full width. Removing the leaflet-control class fixes this.
        let $enemyForces = $('#map_enemy_forces');
        $enemyForces.removeClass('leaflet-control');

        // Show the default values
        this.refreshUI();
    }

    cleanup() {
        console.assert(this instanceof EnemyForcesControls, 'this is not EnemyForcesControls', this);
        super.cleanup();

        this.map.enemyForcesManager.unregister(EnemyForcesManager.SIGNALS.ENEMYFORCES_CHANGED, this);
        getState().getMapContext().unregister(MapContext.SIGNALS.TEEMING_CHANGED, this);
    }

}

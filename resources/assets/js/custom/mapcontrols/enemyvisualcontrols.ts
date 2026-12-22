import {StateManager} from '../statemanager.ts';
import {getHandlebarsDefaultVariables} from '../util.ts';
import {MapControl} from './mapcontrol.ts';
import type {MapControlOptions} from './mapcontrol.ts';

export class EnemyVisualControls extends MapControl {
    declare domElement: HTMLElement | null;
    declare mapControlOptions: MapControlOptions;

    constructor(map: DungeonMap) {
        super(map);

        let self = this;

        this.map = map;
        this.domElement = null;

        this.mapControlOptions = {
            onAdd: function (leafletMap: L.Map) {
                let template = Handlebars.templates['map_enemy_visuals_template'];

                let data = $.extend({}, getHandlebarsDefaultVariables(), {
                        enemy_display_type: self.map.options.defaultEnemyDisplayType
                    }
                );

                // Build the status bar from the template
                let $domElement = $(template(data));

                self.domElement = $domElement[0];

                return self.domElement;
            }
        };
    }

    /**
     * Adds the Control to the current LeafletMap
     */
    addControl() {
        console.assert(this instanceof EnemyVisualControls, 'this is not EnemyVisualControls', this);

        // Code for the domElement
        L.Control.domElement = L.Control.extend(this.mapControlOptions) as typeof L.Control.domElement;

        L.control.domElement = function (opts) {
            return new L.Control.domElement(opts);
        };

        this._mapControl = L.control.domElement({position: 'topright'}).addTo(this.map.leafletMap);

        // Add the leaflet draw control to the sidebar
        let container = this._mapControl.getContainer()!;
        let $targetContainer = $('#map_enemy_visuals_container');
        $targetContainer.append(container);

        // Now handled by dungeonmap refresh
        // refreshSelectPickers();
    }

    cleanup() {
        super.cleanup();

        console.assert(this instanceof EnemyVisualControls, 'this is not EnemyVisualControls', this);

        getState().unregister(StateManager.SIGNALS.ENEMYDISPLAYTYPE_CHANGED, this);
        $('#map_enemy_visuals_container').empty();
    }
}

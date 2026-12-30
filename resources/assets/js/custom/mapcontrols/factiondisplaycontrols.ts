import {DungeonMap} from '../dungeonmap.ts';
import {getHandlebarsDefaultVariables} from '../util.ts';
import {MapControl} from './mapcontrol.ts';
import type {FactionPayload} from '../../types/map-payload.d.ts';
import type {MapControlOptions} from './mapcontrol.ts';

export class FactionDisplayControls extends MapControl {
    declare domElement: HTMLElement | null;
    declare mapControlOptions: MapControlOptions;

    constructor(map: DungeonMap) {
        super(map);

        let self = this;

        this.map = map;
        this.domElement = null;

        this.mapControlOptions = {
            onAdd: function (leafletMap: L.Map) {
                let template = Handlebars.templates['map_faction_display_controls_template'];

                let stateFactions = getState().getMapContext().getStaticFactions();
                let factionsData = self._buildFactionsData(stateFactions);

                let data = $.extend({}, getHandlebarsDefaultVariables(), {factions: factionsData});

                // Build the status bar from the template
                let $domElement = $(template(data));

                $domElement.find('.map_faction_display_control').unbind('click').bind('click', function (e) {
                    let root = $(e.currentTarget);
                    let allRadios = $('#map_faction_display_controls .radiobutton');
                    let checkbox = root.find('.radiobutton');
                    let checked = checkbox.hasClass('fas');

                    allRadios.removeClass('fas');
                    allRadios.addClass('far');
                    if (!checked) {
                        checkbox.removeClass('far');
                        checkbox.addClass('fas');
                    }

                    // Disable everything
                    $.each(allRadios, function (index, el) {
                        self._visibilityToggled($($(el).parent()).data('faction'), false);
                    });

                    // Re-enable the thing we're supposed to enable
                    self._visibilityToggled(root.data('faction'), true);

                    e.preventDefault();
                    return false;
                });

                self.domElement = $domElement[0];

                return self.domElement;
            }
        };

        this.map.register(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this, function () {
            // Start as Horde visible
            self._visibilityToggled('horde', true);
            self._visibilityToggled('alliance', false);
        });
    }

    /**
     * Builds the per-faction data passed to the Handlebars template.
     * @private
     */
    _buildFactionsData(stateFactions: FactionPayload[]): {name: string, key: string, icon_url: string, fa_class: string}[] {
        console.assert(this instanceof FactionDisplayControls, 'this is not FactionDisplayControls', this);

        let factionsData = [];
        for (let index in stateFactions) {
            if (stateFactions.hasOwnProperty(index)) {
                let faction = stateFactions[index];
                factionsData.push({
                    name: lang.get(faction.name),
                    key: faction.key,
                    icon_url: faction.icon_url,
                    fa_class: parseInt(index) === 0 ? 'fas' : 'far'
                });
            }
        }

        return factionsData;
    }

    /**
     * Called whenever the visibility has been toggled to display another faction.
     * @private
     */
    _visibilityToggled(faction: string, visible: boolean) {
        console.assert(this instanceof FactionDisplayControls, 'this is not FactionDisplayControls', this);

        let enemyMapObjectGroups = [
            this.map.mapObjectGroupManager.getEnemyMapObjectGroup(),
            this.map.mapObjectGroupManager.getEnemyPackMapObjectGroup(),
            this.map.mapObjectGroupManager.getEnemyPatrolMapObjectGroup()
        ] as MapObjectGroup[];

        // For each group
        $.each(enemyMapObjectGroups, function (i, enemyMapObjectGroup) {
            // For each object in the group
            $.each(enemyMapObjectGroup.objects, function (index, mapObject) {
                // One or either or any faction
                if (mapObject.faction === faction && mapObject.faction !== 'any') {
                    enemyMapObjectGroup.setMapObjectVisibility(mapObject, visible);
                }
            });
        });
    }

    /**
     * Adds the Control to the current LeafletMap
     */
    addControl() {
        console.assert(this instanceof FactionDisplayControls, 'this is not FactionDisplayControls', this);

        // Code for the domElement
        L.Control.domElement = L.Control.extend(this.mapControlOptions) as typeof L.Control.domElement;

        L.control.domElement = function (opts) {
            return new L.Control.domElement(opts);
        };

        this._mapControl = L.control.domElement({position: 'topright'}).addTo(this.map.leafletMap);
    }

    cleanup() {
        super.cleanup();

        console.assert(this instanceof FactionDisplayControls, 'this is not FactionDisplayControls', this);

        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this);
    }
}

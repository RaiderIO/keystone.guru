import {KillZoneMapObjectGroup} from '../mapobjectgroups/killzonemapobjectgroup.ts';
import {StateManager} from '../statemanager.ts';
import {MapControl} from './mapcontrol.ts';
import type {MapControlOptions} from './mapcontrol.ts';
import type {DungeonSpeedrunRequiredNpcPayload} from '../../types/map-payload.d.ts';
import type {Floor} from '../../types/mapping.d.ts';
import type {SignalEvent} from '../signalable.ts';

export class DungeonSpeedrunRequiredNpcsControls extends MapControl {
    declare loaded: boolean;
    declare statusbar: HTMLElement | null;
    declare mapControlOptions: MapControlOptions;

    constructor(map: DungeonMap) {
        super(map);
        console.assert(this instanceof DungeonSpeedrunRequiredNpcsControls, 'this is not DungeonSpeedrunRequiredNpcsControls', this);

        let self = this;

        this.loaded = false;
        this.map = map;
        this.statusbar = null;

        // On route load, this will also fill the enemy forces to the value they should be as the route is loaded
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        // May be null in admin setting where there's no kill zones
        if (killZoneMapObjectGroup !== null) {
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYADDED, this, function (addEvent) {
                self._onEnemySelectionChanged(addEvent);
            });
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYREMOVED, this, function (removedEvent) {
                self._onEnemySelectionChanged(removedEvent);
            });
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMIESCHANGED, this, function (changedEvent) {
                self._onEnemySelectionChanged(changedEvent);
            });
            // killZoneMapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_ADD, this, function (addEvent) {
            //     addEvent.data.object.register(KillZone.SIGNALS.KILLZONE_CHANGED, self, self._onKillZoneChanged.bind(self));
            // });
        }


        this.mapControlOptions = {
            onAdd: function (leafletMap: L.Map) {
                let template = Handlebars.templates['map_dungeon_speedrun_required_npcs_template'];

                // Build the status bar from the template
                self.statusbar = $(template({}))[0];

                self.refreshUI();

                return self.statusbar;
            }
        };

        $('#edit_route_dungeon_speedrun_required_npcs_collapse').on('show.bs.collapse', function () {
            getState().setDungeonSpeedrunRequiredNpcsShowAllEnabled(true);
        }).on('hide.bs.collapse', function () {
            getState().setDungeonSpeedrunRequiredNpcsShowAllEnabled(false);
        });

        getState().register(StateManager.SIGNALS.FLOORID_CHANGED, this, function (floorIdChangedEvent) {
            self.refreshUI();
        });

        this.loaded = true;
    }

    /**
     * Triggers the change of a selected enemy, triggers UI update
     * @private
     */
    _onEnemySelectionChanged(changedEvent: SignalEvent) {
        console.assert(this instanceof DungeonSpeedrunRequiredNpcsControls, 'this is not DungeonSpeedrunRequiredNpcsControls', this);

        this.refreshUI();
    }

    /**
     *
     * @private
     */
    _getKilledEnemiesByNpcId(npcId: number): number {
        let result = 0;

        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        for (let killZoneKey in killZoneMapObjectGroup.objects) {
            let killZone = killZoneMapObjectGroup.objects[killZoneKey];
            for (let enemyIndex in killZone.enemies) {
                let enemyId = killZone.enemies[enemyIndex];
                if (enemyMapObjectGroup.findMapObjectById(enemyId)!.npc!.id === npcId) {
                    result++;
                }
            }
        }

        return result;
    }

    /**
     * Determines whether a required npc belongs in the overflow (non-current-floor) container.
     * The facade floor is a synthetic, combined view - required npcs are only ever assigned to
     * real floors, so on the facade floor every npc belongs in the main container instead.
     * @private
     */
    _isOverflowNpc(requiredNpc: DungeonSpeedrunRequiredNpcPayload, currentFloorId: number, isFacadeFloor: boolean): boolean {
        return !isFacadeFloor && requiredNpc.floor_id !== currentFloorId;
    }

    /**
     * Refreshes the UI to reflect the current enemy forces state
     */
    refreshUI() {
        console.assert(this instanceof DungeonSpeedrunRequiredNpcsControls, 'this is not DungeonSpeedrunRequiredNpcsControls', this);

        // Remove all existing required npcs
        let $dungeonSpeedrunRequiredNpcs = $('#map_dungeon_speedrun_required_npcs');
        $dungeonSpeedrunRequiredNpcs.empty();

        let $dungeonSpeedrunRequiredNpcsOverflow = $('#edit_route_dungeon_speedrun_required_npcs_container_overflow');
        $dungeonSpeedrunRequiredNpcsOverflow.empty();

        let currentFloor = getState().getCurrentFloor() as Floor;
        let currentFloorId = currentFloor.id;
        // The facade floor is a synthetic, combined view - required npcs are only ever assigned
        // to real floors, so a floor_id comparison would always send every npc to the overflow
        // container and leave the visible list empty.
        let isFacadeFloor = !!currentFloor.facade;

        $('#edit_route_dungeon_speedrun_required_npcs_toggle_container').toggle(!isFacadeFloor);

        let mapContext = getState().getMapContext() as MapContextDungeonRoute;
        let requiredNpcs = mapContext.getDungeonSpeedrunRequiredNpcs(mapContext.getDungeonDifficulty());
        for (let index in requiredNpcs) {
            let $targetContainer = $dungeonSpeedrunRequiredNpcs;
            let requiredNpc = requiredNpcs[index];

            // Insert an npc on a different floor to the overflow container
            if (this._isOverflowNpc(requiredNpc, currentFloorId, isFacadeFloor)) {
                $targetContainer = $dungeonSpeedrunRequiredNpcsOverflow;
            }

            let template = Handlebars.templates['map_dungeon_speedrun_required_npcs_row_template'];

            let npcIds = requiredNpc.dungeon_speedrun_required_npc_npcs.map(entry => entry.npc_id);

            let killedCount = 0;
            let npcNames = [];
            for (let npcId of npcIds) {
                npcNames.push({
                    name: mapContext.findNpcById(npcId)!.name
                });

                killedCount += this._getKilledEnemiesByNpcId(npcId);
            }

            $targetContainer.append(
                $(template({
                    id: requiredNpc.id,
                    npcNames: npcNames,
                    count: requiredNpc.count,
                    killed_count: killedCount
                }))
            );
        }
    }

    /**
     * Adds the Control to the current LeafletMap
     */
    addControl() {
        console.assert(this instanceof DungeonSpeedrunRequiredNpcsControls, 'this is not DungeonSpeedrunRequiredNpcsControls', this);

        // Code for the statusbar
        L.Control.Statusbar = L.Control.extend(this.mapControlOptions) as typeof L.Control.Statusbar;

        L.control.statusbar = function (opts) {
            return new L.Control.Statusbar(opts);
        };

        this._mapControl = L.control.statusbar({position: 'bottomhorizontalcenter'}).addTo(this.map.leafletMap);

        // Add the leaflet draw control to the sidebar
        let container = this._mapControl.getContainer()!;
        let $targetContainer = $('#edit_route_dungeon_speedrun_required_npcs_container');
        $targetContainer.append(container);

        // Fix for Edge prioritizing float: left; from leaflet-control, leading to the div having 1 pixel width rather
        // than the full width. Removing the leaflet-control class fixes this.
        let $dungeonSpeedrunRequiredNpcs = $('#map_dungeon_speedrun_required_npcs');
        $dungeonSpeedrunRequiredNpcs.removeClass('leaflet-control');

        // Show the default values
        this.refreshUI();
    }

    cleanup() {
        console.assert(this instanceof DungeonSpeedrunRequiredNpcsControls, 'this is not DungeonSpeedrunRequiredNpcsControls', this);
        getState().unregister(StateManager.SIGNALS.FLOORID_CHANGED, this);
        super.cleanup();
    }

}

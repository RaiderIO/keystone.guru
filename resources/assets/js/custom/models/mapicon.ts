import {DungeonMap} from '../dungeonmap.ts';
import {LeafletIconUnknown} from '../iconvisuals/iconvisual.ts';
import {Attribute} from './attribute.ts';
import {Icon} from './icon.ts';
import type {MapIconPayload} from '../../types/map-payload.d.ts';
import type {MapObjectOptions} from './mapobject.ts';

// $(function () {
L.Draw.MapIcon = L.Draw.Marker.extend({
    statics: {
        TYPE: 'mapicon'
    },
    options: {
        icon: LeafletIconUnknown
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.MapIcon.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

export class MapIcon extends Icon {
    declare team_id: number | null;
    declare show_across_team: boolean | null;
    declare linked_awakened_obelisk_id: number | null;
    declare is_admin: boolean;

    constructor(map: DungeonMap, layer: L.Marker | null, options?: Partial<MapObjectOptions>) {
        super(
            map,
            layer,
            $.extend({}, {
                name: 'map_icon',
                route_suffix: 'mapicon',
                has_route_model_binding: true,
                ignore_mapping_version_suffix: true
            }, options)
        );

        this.label = 'MapIcon';
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force?: boolean): Attribute[] {
        console.assert(this instanceof MapIcon, 'this is not a MapIcon', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                // Modified by show_across_team
                name: 'team_id',
                type: 'int',
                default: null,
                edit: false
            }),
            new Attribute({
                // Reads team_id, stores as show_across_team
                name: 'show_across_team',
                type: 'bool',
                default: null,
                // This field only shows up when this route is assigned to a team
                edit: (getState().getMapContext().getTeamId() ?? 0) >= 1,
                setter: function (value: boolean) {
                    // If team_id is not null, we show this across the entire team
                    self.show_across_team = value;
                    self.team_id = value ? getState().getMapContext().getTeamId() : null;
                },
                getter: function () {
                    if (typeof self.show_across_team === 'undefined' || self.show_across_team === null) {
                        // Set a default here - we cannot set the default in the attribute if it
                        // depends on another attribute!
                        self.show_across_team = typeof self.team_id !== 'undefined' && self.team_id !== null
                    }
                    return self.show_across_team;
                }
            }),
            new Attribute({
                name: 'permanent_tooltip',
                type: 'bool',
                default: false
            }),
            new Attribute({
                name: 'linked_awakened_obelisk_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: null
            }),
            new Attribute({
                name: 'is_admin',
                type: 'bool',
                edit: false,
                save: false
            }),
            new Attribute({
                name: 'seasonal_index',
                type: 'select',
                admin: true,
                default: null,
                values: [
                    {id: 0, name: 'Week 1'},
                    {id: 1, name: 'Week 2'},
                    {id: 2, name: 'Week 3'},
                    {id: 3, name: 'Week 4'},
                    {id: 4, name: 'Week 5'}
                ],
                setter: function (value: number | string | null) {
                    // NaN check
                    if (value === -1 || value === '' || value !== value) {
                        value = null;
                    }
                    self.seasonal_index = value as number | null;
                }
            }),
        ]);
    }

    /**
     * @inheritDoc
     */
    loadRemoteMapObject(remoteMapObject: Partial<MapIconPayload> | null, parentAttribute: Attribute | null = null): void {
        super.loadRemoteMapObject(remoteMapObject, parentAttribute);

        // When in admin mode, show all map icons
        if (!getState().isMapAdmin() && (this.seasonal_index !== null && getState().getMapContext().getSeasonalIndex() !== this.seasonal_index)) {
            // Hide this enemy by default
            this.setDefaultVisible(false);
        }
    }

    getTooltipOptions(): L.TooltipOptions {
        return {
            // Disable permanent tooltips if no UI should be shown
            permanent: this.map.options.noUI ? false : this.permanent_tooltip as unknown as boolean
        };
    }

    /**
     * @inheritDoc
     */
    isEditable(): boolean {
        console.assert(this instanceof MapIcon, 'this is not a MapIcon', this);
        // Admin may edit everything, but not useful when editing a dungeonroute
        return super.isEditable() &&
            this.linked_awakened_obelisk_id === null &&
            getState().isMapAdmin() === this.is_admin;
    }

    /**
     * @inheritDoc
     */
    isDeletable(): boolean {
        return this.isEditable();
    }

    toString(): string {
        return `Map icon ${this.comment === null ? '' : `(${this.comment.substring(0, 50)})`}`;
    }
}

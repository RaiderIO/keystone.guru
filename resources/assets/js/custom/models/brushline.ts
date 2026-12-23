import {DungeonMap} from '../dungeonmap.ts';
import {Polyline} from './polyline.ts';

L.Draw.Brushline = L.Draw.Polyline.extend({
    statics: {
        TYPE: 'brushline'
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        options.showLength = false;
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.Brushline.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

export class Brushline extends Polyline {
    declare type: string;

    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer, {name: 'brushline', has_route_model_binding: true, ignore_mapping_version_suffix: true});

        this.label = 'Brushline';
        this.type = 'brushline';
        this.decorator = null;

        this.setSynced(false);
    }

    toString(): string {
        return 'Line';
    }
}

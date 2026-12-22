import {MapControl} from './mapcontrol.ts';
import type {MapControlOptions} from './mapcontrol.ts';

export class AdDisplayControls extends MapControl {
    declare domElement: HTMLElement | null;
    declare mapControlOptions: MapControlOptions;

    constructor(map: DungeonMap) {
        super(map);

        let self = this;

        this.map = map;
        this.domElement = null;

        this.mapControlOptions = {
            onAdd: function (leafletMap: L.Map) {
                let source = '\n' +
                    '    <ins class="adsbygoogle"\n' +
                    '         style="display:inline-block;width:120px;height:240px"\n' +
                    '         data-ad-client="ca-pub-2985471802502246"\n' +
                    '         data-ad-slot="6343511996"></ins>';

                // Build the status bar from the template
                self.domElement = $(source)[0];

                (window.adsbygoogle || []).push({});

                return self.domElement;
            }
        };
    }

    /**
     * Adds the Control to the current LeafletMap
     */
    addControl() {
        console.assert(this instanceof AdDisplayControls, 'this is not AdDisplayControls', this);

        // Code for the domElement
        L.Control.domElement = L.Control.extend(this.mapControlOptions) as typeof L.Control.domElement;

        L.control.domElement = function (opts) {
            return new L.Control.domElement(opts);
        };

        this._mapControl = L.control.domElement({position: 'bottomright'}).addTo(this.map.leafletMap);
    }

    cleanup() {
        super.cleanup();

        console.assert(this instanceof AdDisplayControls, 'this is not AdDisplayControls', this);
    }
}

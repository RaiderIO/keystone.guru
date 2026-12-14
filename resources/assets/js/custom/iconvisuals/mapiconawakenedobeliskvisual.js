// @ts-nocheck
/**
 * Draws an Awakened obelisk: a map icon whose click on a route's edit page starts placing the gateway to it.
 */
class MapIconAwakenedObeliskVisual extends IconVisual {
    /**
     * Starts placing the gateway when the obelisk is clicked while no other map state is active.
     */
    bindGatewayClick() {
        this.owner.getVisualLayer().on('click', () => {
            if (this.map.getMapState() === null) {
                this.map.setMapState(
                    new AddAwakenedObeliskGatewayMapState(this.map, this.owner)
                );
            }
        });
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        MapIconAwakenedObeliskVisual,
    });
}

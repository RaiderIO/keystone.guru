/**
 * Which pulls of a route belong to a chain, as of the last {@see refresh}. A pull belongs to one when it is chained into
 * the pull before it, or when the pull after it is.
 */
export class ChainedPulls {
    /** Every chained pull, with the pull it is chained into */
    declare _previousKillZones: Map<KillZone, KillZone>;
    declare _killZones: Set<KillZone>;

    constructor() {
        this._previousKillZones = new Map();
        this._killZones = new Set();
    }

    /**
     * @returns False when the chains are the same as they were
     */
    refresh(killZones: KillZone[]): boolean {
        let previousKillZones = new Map<KillZone, KillZone>();
        for (let killZone of killZones) {
            let previousKillZone = killZone.getChainedPreviousKillZone();
            if (previousKillZone !== null) {
                previousKillZones.set(killZone, previousKillZone);
            }
        }

        let hasChanged = previousKillZones.size !== this._previousKillZones.size ||
            [...previousKillZones].some(([killZone, previousKillZone]) => this._previousKillZones.get(killZone) !== previousKillZone);

        if (hasChanged) {
            this._previousKillZones = previousKillZones;
            this._killZones = new Set([...previousKillZones.keys(), ...previousKillZones.values()]);
        }

        return hasChanged;
    }

    includes(killZone: KillZone): boolean {
        return this._killZones.has(killZone);
    }

    /**
     * Whether an unbroken chain runs from the one pull to the other. Pulls in between count: one without enemies has no
     * place on the map, so the line skips it.
     */
    isConnected(from: KillZone, to: KillZone): boolean {
        let killZone = this._previousKillZones.get(to);
        while (killZone !== undefined && killZone !== from) {
            killZone = this._previousKillZones.get(killZone);
        }

        return killZone === from;
    }
}

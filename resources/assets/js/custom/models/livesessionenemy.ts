import {MAP_OBJECT_GROUP_KILLZONE} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {Enemy} from './enemy.ts';
import type {EnemyStateOverlay} from './enemy.ts';

export class LiveSessionEnemy extends Enemy {
    declare killed: boolean;
    declare obsolete: boolean;
    declare kept: boolean;
    declare overpulledKillZoneId: number | null;
    declare inCombat: boolean;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer);

        this.killed = false;
        this.obsolete = false;
        this.kept = false;
        this.overpulledKillZoneId = null;
        this.inCombat = false;
    }

    isKilled(): boolean {
        return this.killed;
    }

    setKilled(value: boolean): void {
        console.assert(this instanceof LiveSessionEnemy, 'this is not a LiveSessionEnemy', this);
        if (this.killed !== value) {
            this.killed = value;
            this.signal(Enemy.SIGNALS.KILLED_CHANGED);
        }
    }

    isObsolete(): boolean {
        return this.obsolete;
    }

    setObsolete(value: boolean): void {
        console.assert(this instanceof LiveSessionEnemy, 'this is not a LiveSessionEnemy', this);
        if (this.obsolete !== value) {
            this.obsolete = value;
            this.signal(Enemy.SIGNALS.OBSOLETE_CHANGED);
            this.bindTooltip();
        }
    }

    /**
     * @returns Whether a viewer keeps this enemy out of the suggestions to skip. A whole pack is kept at once, so
     * the enemies of that pack that are in no pull do not count.
     */
    isKept(): boolean {
        return this.kept && this.getKillZone() !== null;
    }

    setKept(value: boolean): void {
        console.assert(this instanceof LiveSessionEnemy, 'this is not a LiveSessionEnemy', this);
        if (this.kept !== value) {
            this.kept = value;
            this.signal(Enemy.SIGNALS.KEPT_CHANGED);
            this.bindTooltip();
        }
    }

    getOverpulledKillZoneId(): number | null {
        return this.overpulledKillZoneId;
    }

    setOverpulledKillZoneId(killZoneId: number | null): void {
        console.assert(this instanceof LiveSessionEnemy, 'this is not a LiveSessionEnemy', this);
        if (this.overpulledKillZoneId !== killZoneId) {
            this.overpulledKillZoneId = killZoneId;
            this.signal(Enemy.SIGNALS.OVERPULLED_CHANGED);
        }
    }

    /**
     * @returns The pull this enemy was overpulled in or after, if any.
     */
    getOverpulledKillZone(): KillZone | null {
        console.assert(this instanceof LiveSessionEnemy, 'this is not a LiveSessionEnemy', this);
        if (this.overpulledKillZoneId === null) {
            return null;
        }

        return this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_KILLZONE)!.findMapObjectById(this.overpulledKillZoneId) as KillZone | null;
    }

    isInCombat(): boolean {
        return this.inCombat;
    }

    setInCombat(value: boolean): void {
        console.assert(this instanceof LiveSessionEnemy, 'this is not a LiveSessionEnemy', this);
        if (this.inCombat !== value) {
            this.inCombat = value;
            this.signal(Enemy.SIGNALS.INCOMBAT_CHANGED);
        }
    }

    /**
     * Precedence: overpulled (orange plus) → killed (green check) → in combat (crosshairs) → obsolete
     * (red cross). A detected kill is either on-route (killed) or off-route (overpulled), never both, so
     * their relative order doesn't matter in practice. In-combat is checked before obsolete because
     * "obsolete" only means "this planned enemy can be skipped" — nothing stops a player from re-engaging
     * it anyway, and while it's actively being fought that live state is more useful to show than the
     * stale skip suggestion.
     */
    getPullStateOverlay(): EnemyStateOverlay | null {
        if (this.overpulledKillZoneId !== null) {
            return {iconClass: 'fa-plus-circle', colorClass: 'text-warning'};
        } else if (this.killed) {
            return {iconClass: 'fa-check-circle', colorClass: 'text-success'};
        } else if (this.inCombat) {
            return {iconClass: 'fa-crosshairs', colorClass: 'text-danger'};
        } else if (this.obsolete) {
            return {iconClass: 'fa-times-circle', colorClass: 'text-danger'};
        }
        return null;
    }

    /**
     * A kept enemy (blue pin) is an ordinary kill in its pull, so only the map shows that it was kept.
     */
    getStateOverlay(): EnemyStateOverlay | null {
        return this.getPullStateOverlay() ?? (this.isKept() ? {iconClass: 'fa-thumbtack', colorClass: 'text-info'} : null);
    }

    getClickHint(): string | null {
        if (!(getState().getMapContext() as MapContextLiveSession).mayMarkOverpulls()) {
            return null;
        } else if (this.obsolete) {
            return lang.get('js.live_session_enemy_keep_label');
        } else if (this.isKept()) {
            return lang.get('js.live_session_enemy_stop_keeping_label');
        }
        return null;
    }

    toString(): string {
        return 'LiveSessionEnemy-' + this.id;
    }
}

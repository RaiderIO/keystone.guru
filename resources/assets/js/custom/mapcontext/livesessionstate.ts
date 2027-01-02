export interface LiveSessionStatePlayer {
    guid: string;
    name: string;
    class_id: number | null;
    specialization_id: number | null;
    specialization_icon_url: string | null;
    /** [lat, lng, floor_id] */
    split_floors: Array<number>;
    /** [lat, lng, floor_id] */
    facade: Array<number>;
}

export interface LiveSessionStateData {
    /** Sorted enemy ids, delta-encoded */
    killed: number[];
    /** Sorted enemy ids, delta-encoded */
    in_combat: number[];
    /** Sorted enemy ids, delta-encoded */
    obsolete: number[];
    /** Sorted enemy ids, delta-encoded */
    kept: number[];
    /** [enemy_id, kill_zone_id] pairs */
    overpulled: Array<Array<number>>;
    players: LiveSessionStatePlayer[];
}

/**
 * The complete live state of a live session, as the map context carries it on page load and every
 * `livesession-state` broadcast carries it afterwards.
 */
export class LiveSessionState {
    declare killedEnemyIds: Set<number>;
    declare inCombatEnemyIds: Set<number>;
    declare obsoleteEnemyIds: Set<number>;
    declare keptEnemyIds: Set<number>;
    declare overpulledKillZoneIdByEnemyId: Map<number, number>;
    declare players: LiveSessionStatePlayer[];

    constructor(data: Partial<LiveSessionStateData> | null | undefined) {
        data = data ?? {};

        this.killedEnemyIds = new Set(LiveSessionState.decodeEnemyIds(data.killed));
        this.inCombatEnemyIds = new Set(LiveSessionState.decodeEnemyIds(data.in_combat));
        this.obsoleteEnemyIds = new Set(LiveSessionState.decodeEnemyIds(data.obsolete));
        this.keptEnemyIds = new Set(LiveSessionState.decodeEnemyIds(data.kept));
        this.overpulledKillZoneIdByEnemyId = new Map((data.overpulled ?? []).map(pair => [pair[0], pair[1]]));
        this.players = data.players ?? [];
    }

    getOverpulledKillZoneId(enemyId: number): number | null {
        return this.overpulledKillZoneIdByEnemyId.get(enemyId) ?? null;
    }

    static getPlayerCoordinates(player: LiveSessionStatePlayer, useFacade: boolean): {lat: number, lng: number, floor_id: number} {
        let coordinates = useFacade ? player.facade : player.split_floors;

        return {lat: coordinates[0], lng: coordinates[1], floor_id: coordinates[2]};
    }

    /**
     * @param encodedEnemyIds The first id, followed by the difference to each previous id
     */
    static decodeEnemyIds(encodedEnemyIds: number[] | null | undefined): number[] {
        let result = [];
        let previous = 0;

        for (let delta of encodedEnemyIds ?? []) {
            previous += delta;
            result.push(previous);
        }

        return result;
    }
}

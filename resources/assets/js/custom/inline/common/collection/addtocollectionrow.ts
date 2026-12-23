/** One collection of the collections endpoint's response. */
export interface AddToCollectionRowJson {
    public_key: string;
    name: string;
    game_version: string;
    season: {name: string, name_long: string, dungeon_count: number} | null;
    covered_dungeon_count: number;
    route_count: number;
    max_routes: number;
    same_dungeon_route_count: number;
    max_routes_per_dungeon: number;
    contains_dungeon_route: boolean;
    /** One of the BLOCKED_* constants. */
    blocked_reason: string | null;
    store_url: string;
    delete_url: string;
}

/**
 * A collection as the "Add to collection…" dialog lists it, for one dungeon route: what the collection covers, whether
 * the route is in it and, when it is not, whether it may be added. Everything shown is worded here from the data the
 * collections endpoint returns.
 */
export class AddToCollectionRow {

    static BLOCKED_GAME_VERSION = 'game_version';
    static BLOCKED_SEASON = 'season';
    static BLOCKED_FULL = 'full';
    static BLOCKED_DUNGEON_FULL = 'dungeon_full';

    declare json: AddToCollectionRowJson;
    declare publicKey: string;
    declare name: string;
    declare dungeonRouteCount: number;
    declare maxDungeonRoutes: number;
    declare sameDungeonRouteCount: number;
    declare maxDungeonRoutesPerDungeon: number;
    declare containsDungeonRoute: boolean;
    declare storeUrl: string;
    declare deleteUrl: string;
    declare isSaving: boolean;

    /**
     * @param json One collection of the collections endpoint's response.
     */
    constructor(json: AddToCollectionRowJson) {
        this.json = json;

        this.publicKey = json.public_key;
        this.name = json.name;
        this.dungeonRouteCount = json.route_count;
        this.maxDungeonRoutes = json.max_routes;
        /** How many routes of the route's own dungeon the collection holds */
        this.sameDungeonRouteCount = json.same_dungeon_route_count;
        this.maxDungeonRoutesPerDungeon = json.max_routes_per_dungeon;
        this.containsDungeonRoute = json.contains_dungeon_route;
        this.storeUrl = json.store_url;
        this.deleteUrl = json.delete_url;
        /** Set while a change to this collection is being saved. */
        this.isSaving = false;
    }

    setContainsDungeonRoute(containsDungeonRoute: boolean) {
        this.containsDungeonRoute = containsDungeonRoute;
        this.dungeonRouteCount += containsDungeonRoute ? 1 : -1;
        this.sameDungeonRouteCount += containsDungeonRoute ? 1 : -1;
    }

    /**
     * Why the route cannot be added to this collection; null when it is in it already or may be added.
     *
     * @returns One of the BLOCKED_* constants.
     */
    getBlockedReason(): string | null {
        if (this.containsDungeonRoute) {
            return null;
        }

        if (this.json.blocked_reason !== null) {
            return this.json.blocked_reason;
        }

        // The server gives no reason for a collection that held the route when the dialog opened
        if (this.dungeonRouteCount >= this.maxDungeonRoutes) {
            return AddToCollectionRow.BLOCKED_FULL;
        }

        return this.sameDungeonRouteCount >= this.maxDungeonRoutesPerDungeon ? AddToCollectionRow.BLOCKED_DUNGEON_FULL : null;
    }

    isBlocked(): boolean {
        return this.getBlockedReason() !== null;
    }

    getBlockedText(): string | null {
        switch (this.getBlockedReason()) {
            case AddToCollectionRow.BLOCKED_GAME_VERSION:
                return lang.get('js.add_to_collection_blocked_game_version', {game_version: lang.get(this.json.game_version)});
            case AddToCollectionRow.BLOCKED_SEASON:
                return lang.get('js.add_to_collection_blocked_season', {season: this.json.season?.name_long ?? ''});
            case AddToCollectionRow.BLOCKED_FULL:
                return lang.get('js.add_to_collection_blocked_full');
            case AddToCollectionRow.BLOCKED_DUNGEON_FULL:
                return lang.get('js.add_to_collection_blocked_dungeon_full');
            default:
                return null;
        }
    }

    /**
     * What the collection covers: the dungeons of its season, or the dungeons its routes are in.
     */
    getKindText(): string {
        let covered = this.json.covered_dungeon_count;

        if (this.json.season) {
            return lang.get('js.add_to_collection_kind_season_set', {
                season: this.json.season.name,
                covered: covered,
                total: this.json.season.dungeon_count,
            });
        }

        let key = covered === 0 ? 'none' : (covered === 1 ? 'one' : 'many');

        return lang.get(`js.add_to_collection_kind_free_form_${key}`, {
            game_version: lang.get(this.json.game_version),
            count: covered,
        });
    }

    getCountText(): string {
        return lang.get('js.add_to_collection_count', {count: this.dungeonRouteCount, max: this.maxDungeonRoutes});
    }

    /**
     * @returns The variables of the add_to_collection_row template.
     */
    toTemplateData(): Record<string, string | number | boolean | null> {
        let isBlocked = this.isBlocked();

        return {
            public_key: this.publicKey,
            name: this.name,
            kind_text: this.getKindText(),
            count_text: this.getCountText(),
            contains_dungeon_route: this.containsDungeonRoute,
            is_disabled: isBlocked,
            is_input_disabled: isBlocked || this.isSaving,
            blocked_text: this.getBlockedText(),
        };
    }
}

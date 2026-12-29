import {isColorDark} from '../../../colorutil.ts';
import {abbreviateNumber} from '../../../util.ts';

/** One row of the /ajax/routes response, or a search result in the same shape, as far as the route picker reads it. */
export interface PickerDungeonRouteRow {
    public_key: string;
    title: string;
    published: string;
    teeming: number;
    level_min: number | null;
    level_max: number | null;
    views: number;
    rating: number;
    rating_count: number;
    enemy_forces: number;
    enemy_forces_required: number;
    enemy_forces_required_teeming: number;
    has_thumbnail: boolean | number;
    thumbnails?: {url: string}[];
    /** Only on a search result */
    mapping_version_id?: number;
    dungeon: {id: number, name: string, key: string, expansion: {key: string}};
    /** Only on the routes of a user */
    tags_personal?: PickerDungeonRouteTag[];
    /** Only on the routes of a team */
    tags_team?: PickerDungeonRouteTag[];
    /** Only when the request asks for them */
    pull_forces?: {enemy_forces: number, has_boss: boolean}[];
    /** Only when the request asks for it, null when the author did not time the dungeon high enough */
    author_timed_run?: {key_level: number, character_url: string} | null;
    url?: string;
}

export interface PickerDungeonRouteTag {
    name: string;
    color: string | null;
}

export interface PickerDungeonRouteTimedMark {
    label: string;
    name: string;
    title: string;
    url: string;
}

export interface PickerDungeonRouteRating {
    /** The icon classes of five stars */
    stars: string[];
    title: string;
}

export interface PickerDungeonRoutePullGraph {
    width: number;
    height: number;
    title: string;
    bars: {x: number, y: number, width: number, height: number, fill: string}[];
}

/** The variables of the dungeonroute_picker_row template. */
export interface PickerDungeonRouteTemplateData {
    public_key: string;
    title: string;
    dungeon_name: string;
    tags: {name: string, color: string | null, dark: boolean}[];
    thumbnail_url: string;
    is_unpublished: boolean;
    /** Empty for a route without key levels */
    key_range: string;
    timed_mark: PickerDungeonRouteTimedMark | null;
    /** Empty for a route that makes the required count */
    enemy_forces_warning: string;
    rating: PickerDungeonRouteRating | null;
    pull_graph: PickerDungeonRoutePullGraph | null;
    /** Empty when the row does not carry the route's page */
    view_url: string;
    views: string;
    views_title: string;
}

/**
 * A route as /ajax/routes lists it, and what the route picker's row shows of it.
 */
export class PickerDungeonRoute {

    declare json: PickerDungeonRouteRow;
    declare publicKey: string;
    declare title: string;
    declare dungeonId: number;

    /**
     * @param json One row of the /ajax/routes response.
     */
    constructor(json: PickerDungeonRouteRow) {
        this.json = json;

        this.publicKey = json.public_key;
        this.title = json.title;
        this.dungeonId = json.dungeon.id;
    }

    getDungeonName(): string {
        return lang.get(this.json.dungeon.name);
    }

    getEnemyForces(): number {
        return parseInt(String(this.json.enemy_forces)) || 0;
    }

    getEnemyForcesRequired(): number {
        return parseInt(String(this.json.teeming === 1 ? this.json.enemy_forces_required_teeming : this.json.enemy_forces_required)) || 0;
    }

    hasEnoughEnemyForces(): boolean {
        return this.getEnemyForces() >= this.getEnemyForcesRequired();
    }

    isUnpublished(): boolean {
        return this.json.published === 'unpublished';
    }

    getTags(): PickerDungeonRouteTemplateData['tags'] {
        let tags = this.json.tags_personal ?? this.json.tags_team ?? [];

        return tags.map(tag => ({
            name: tag.name,
            color: tag.color ?? null,
            dark: tag.color ? isColorDark(tag.color) : false,
        }));
    }

    getThumbnailUrl(fallbackImageBaseUrl: string): string {
        if (this.json.has_thumbnail && this.json.thumbnails && this.json.thumbnails.length > 0) {
            return this.json.thumbnails[0].url;
        }

        return `${fallbackImageBaseUrl}/dungeons/${this.json.dungeon.expansion.key}/${this.json.dungeon.key}_3-2.jpg`;
    }

    /**
     * @returns Empty for a route without key levels.
     */
    getKeyRangeText(): string {
        let min = this.json.level_min;
        let max = this.json.level_max;

        if (min === null || typeof min === 'undefined') {
            return '';
        }

        if (max === null || typeof max === 'undefined' || min === max) {
            return lang.get('js.dungeonroute_picker_key_level', {level: min});
        }

        return lang.get('js.dungeonroute_picker_key_range', {min: min, max: max});
    }

    /**
     * @returns Null unless the author timed the dungeon at
     * this route's lowest key level or higher.
     */
    getTimedMark(): PickerDungeonRouteTimedMark | null {
        let timedRun = this.json.author_timed_run ?? null;
        if (timedRun === null) {
            return null;
        }

        return {
            label: lang.get('js.dungeonroute_picker_timed_label', {level: timedRun.key_level}),
            name: lang.get('js.dungeonroute_picker_timed_name', {level: timedRun.key_level}),
            title: lang.get('js.dungeonroute_picker_timed_tooltip', {level: timedRun.key_level}),
            url: timedRun.character_url,
        };
    }

    /**
     * Five stars, half and empty ones included - the stars of common.dungeonroute.rating.
     *
     * @returns Null for a route nobody rated.
     */
    getRating(): PickerDungeonRouteRating | null {
        let count = parseInt(String(this.json.rating_count)) || 0;
        if (count === 0) {
            return null;
        }

        let rating = Math.round(parseFloat(String(this.json.rating)) || 0);
        let stars = [];

        for (let star = 1; star <= 5; star++) {
            if (rating === (star * 2) - 1) {
                stars.push('fas fa-star-half-alt');
            } else if (rating >= star * 2) {
                stars.push('fas fa-star');
            } else {
                stars.push('far fa-star');
            }
        }

        return {stars: stars, title: lang.get('js.dungeonroute_picker_votes', {count: count})};
    }

    /**
     * The route's "fingerprint": one bar per pull, its height the pull's share of the biggest trash pull, bosses full
     * height in the accent colour. Mirrors common.dungeonroute.pullgraph, which draws the same graph on the route rows
     * of the site.
     *
     * @returns Null without a pull worth drawing.
     */
    getPullGraph(): PickerDungeonRoutePullGraph | null {
        let barWidth = 3;
        let barGap = 1;
        let minBar = 2;
        let maxBars = 30;
        let chartHeight = 22;

        let pullForces = this.json.pull_forces || [];
        // A pull that grants no forces and holds no boss says nothing - drop it before the cap, so it
        // neither renders as noise nor eats into the bar budget
        let pulls = pullForces.filter(pull => pull.enemy_forces > 0 || pull.has_boss).slice(0, maxBars);

        if (pulls.length === 0) {
            return null;
        }

        let maxForces = Math.max(0, ...pulls.filter(pull => !pull.has_boss).map(pull => pull.enemy_forces));

        return {
            width: (pulls.length * (barWidth + barGap)) - barGap,
            height: chartHeight,
            title: pullForces.length === 1
                ? lang.get('js.dungeonroute_picker_pulls_one')
                : lang.get('js.dungeonroute_picker_pulls_many', {count: pullForces.length}),
            bars: pulls.map(function (pull, index) {
                let barHeight = pull.has_boss
                    ? chartHeight
                    : (maxForces > 0 ? Math.max(minBar, Math.round((pull.enemy_forces / maxForces) * chartHeight)) : minBar);

                return {
                    x: index * (barWidth + barGap),
                    y: chartHeight - barHeight,
                    width: barWidth,
                    height: barHeight,
                    fill: pull.has_boss ? 'rgba(240, 180, 60, 0.9)' : 'currentColor',
                };
            }),
        };
    }

    /**
     * @returns Empty when the row does not carry the route's page.
     */
    getViewUrl(): string {
        return this.json.url ?? '';
    }

    getViewsAbbreviated(): string {
        return abbreviateNumber(this.json.views);
    }

    /**
     * @param showTags Whether the row lists the route's tags.
     * @returns The variables of the dungeonroute_picker_row template.
     */
    toTemplateData(fallbackImageBaseUrl: string, showTags: boolean = false): PickerDungeonRouteTemplateData {
        return {
            public_key: this.publicKey,
            title: this.title,
            dungeon_name: this.getDungeonName(),
            tags: showTags ? this.getTags() : [],
            thumbnail_url: this.getThumbnailUrl(fallbackImageBaseUrl),
            is_unpublished: this.isUnpublished(),
            key_range: this.getKeyRangeText(),
            timed_mark: this.getTimedMark(),
            // A route that makes the required count need not say so, like the route rows on the site
            enemy_forces_warning: this.getEnemyForcesRequired() === 0 || this.hasEnoughEnemyForces() ? '' :
                lang.get('js.dungeonroute_picker_enemy_forces', {
                    count: this.getEnemyForces(),
                    required: this.getEnemyForcesRequired(),
                }),
            rating: this.getRating(),
            pull_graph: this.getPullGraph(),
            view_url: this.getViewUrl(),
            views: this.getViewsAbbreviated(),
            views_title: lang.get('js.dungeonroute_picker_views', {count: parseInt(String(this.json.views)) || 0}),
        };
    }
}

import type {SpellPayload} from '../../../types/map-payload.d.ts';

/** The part of a spell the front-end keeps; the static payload sends its spells with the same keys */
export type SpellRemoteObject = Pick<SpellPayload, 'id' | 'category' | 'cooldown_group' | 'dispel_type' | 'mechanic' | 'icon_name' | 'name' |
    'schools_mask' | 'miss_types_mask' | 'aura' | 'cast_time' | 'duration' | 'icon_url' | 'wowhead_url'>;

export class Spell {
    id: number;
    category: string | null;
    cooldown_group: string | null;
    dispel_type: string;
    mechanic: string | null;
    icon_name: string;
    name: string;
    schools_mask: number;
    miss_types_mask: number;
    aura: boolean;
    cast_time: number | null;
    duration: number | null;
    icon_url: string;
    wowhead_url: string;

    constructor(remoteObject: SpellRemoteObject) {
        console.assert(remoteObject instanceof Object, 'Passed remoteObject is not an Object!', remoteObject);

        this.id = remoteObject.id;
        this.category = remoteObject.category;
        this.cooldown_group = remoteObject.cooldown_group;
        this.dispel_type = remoteObject.dispel_type;
        this.mechanic = remoteObject.mechanic;
        this.icon_name = remoteObject.icon_name;
        this.name = remoteObject.name;
        this.schools_mask = remoteObject.schools_mask;
        this.miss_types_mask = remoteObject.miss_types_mask;
        this.aura = remoteObject.aura;
        this.cast_time = remoteObject.cast_time;
        this.duration = remoteObject.duration;
        this.icon_url = remoteObject.icon_url;
        this.wowhead_url = remoteObject.wowhead_url;
    }

    _maskToReadableArray(mapping: Record<string, string | number> | null | undefined, mask: number, translationPrefix: string | null = null): string[] {
        let result: string[] = [];

        if (typeof mapping === 'undefined' || mapping === null) {
            return result;
        }

        for (let key in mapping) {
            let value = mapping[key];
            let bitmask: number, name: string;

            // bitmask => name
            if (!isNaN(Number(key))) {
                bitmask = parseInt(key);
                name = value as string;
            }
            // name => bitmask
            else {
                bitmask = value as number;
                name = key;
            }

            if ((mask & bitmask) !== 0) {
                if (translationPrefix !== null) {
                    result.push(lang.get(`${translationPrefix}.${name}`));
                } else {
                    result.push(name);
                }
            }
        }

        return result;
    }

    getSchools(): string[] {
        return this._maskToReadableArray(
            getState().getMapContext().getStaticSpellSchools(),
            this.schools_mask,
            'spellschools'
        );
    }

    getMissTypes(): string[] {
        return this._maskToReadableArray(
            getState().getMapContext().getStaticSpellMissTypes(),
            this.miss_types_mask,
            'spellmisstypes'
        );
    }

    getDispelType(): string {
        return lang.get(this.dispel_type);
    }

    getMechanic(): string {
        return this.mechanic === null ? '' : lang.get(this.mechanic);
    }
}

//! Port of `EncounterMechanicFactsCollector` and `EncounterObservation`: the EncounterMechanic
//! facts of one combat log file. `data` is written as the exact string PHP's `json_encode()`
//! writes, key order and float formatting included.

use std::cell::Cell;
use std::collections::{BTreeMap, HashMap};
use std::fmt::Write;

use schemars::JsonSchema;
use serde::Serialize;
use wow_combat_log::{AdvancedData, Event, GenericData, Guid, PrefixData, SuffixData};

use crate::context::Context;
use crate::php;
use crate::reference::Reference;
use crate::timestamp_ms;

const REACTION_HOSTILE: &str = "hostile";
const REACTION_NEUTRAL: &str = "neutral";
const REACTION_FRIENDLY: &str = "friendly";

const UNIT_FLAG_CONTROL_PLAYER: i64 = 0x100;
const UNIT_FLAG_REACTION_FRIENDLY: i64 = 0x10;
const UNIT_FLAG_REACTION_NEUTRAL: i64 = 0x20;
const UNIT_FLAG_REACTION_HOSTILE: i64 = 0x40;

const WAVE_GAP_MS: i64 = 3000;
const NO_DAMAGE_WINDOW_MIN_MS: i64 = 5000;
const NO_DAMAGE_WINDOW_AURA_MARGIN_MS: i64 = 3000;
const NO_DAMAGE_WINDOW_MIN_PLAYER_DAMAGE_EVENTS: i64 = 100;
const SHARED_HEALTH_MAX_DIFF_PCT: f64 = 3.0;
const SHARED_HEALTH_MIN_PAIRED_SAMPLES: usize = 10;
const SHARED_HEALTH_MIN_PAIRED_SPAN_PCT: f64 = 3.0;
const SHARED_HEALTH_MAX_MIN_HP_PCT: f64 = 70.0;
const SHARED_HEALTH_MAX_CANDIDATES: usize = 50;
const MAX_LIFETIMES_PER_NPC: usize = 50;
const STILL_UP_AT_END_MS: i64 = 5000;
const MAX_NO_DAMAGE_WINDOWS_PER_UNIT: usize = 50;
const MAX_RECENT_AURAS_PER_UNIT: usize = 64;
const MAX_HP_SAMPLES_PER_UNIT: usize = 1800;
const MAX_UNITS: usize = 1000;
const MOVEMENT_SPAN_SECONDS: i64 = 3;
const MOVEMENT_MIN_DISTANCE: f64 = 12.0;
const MOVEMENT_MIN_PLAYERS: usize = 4;
const MOVEMENT_MAX_GAP_SECONDS: i64 = 2;
const MOVEMENT_CAST_MS_BEFORE: i64 = 4000;
const MOVEMENT_CAST_MS_AFTER: i64 = MOVEMENT_SPAN_SECONDS * 1000;
const MOVEMENT_MAX_CAST_SPELL_IDS: usize = 10;
const MAX_POSITIONS_PER_PLAYER: usize = 1800;
const MAX_PLAYERS: usize = 40;
const MAX_CASTS: usize = 10000;
const MAX_CAST_COUNT_SPELLS: usize = 50;
const CAST_COUNT_BURST_GAP_MS: i64 = 3000;
const NPC_ID_GUID_PART: usize = 5;

struct NoDamageWindow {
    t: i64,
    duration_ms: i64,
    hp_pct: Option<f64>,
    aura_spell_ids: Vec<i64>,
}

struct Unit {
    npc_id: i64,
    first_seen_ms: i64,
    last_seen_ms: i64,
    reaction: &'static str,
    player_owned: bool,
    summoned_by_npc_id: Option<i64>,
    boss_hp_pct_at_first_seen: Option<f64>,
    max_hp: i64,
    hp_pct: Option<f64>,
    min_hp_pct: Option<f64>,
    start_hp_pct: Option<f64>,
    absorbed_before_start_hp: i64,
    hp_samples: HashMap<i64, f64>,
    player_damage_events: i64,
    last_player_damage_ms: Option<i64>,
    hp_pct_at_last_player_damage: Option<f64>,
    recent_auras: Vec<(i64, i64)>,
    no_damage_windows: Vec<NoDamageWindow>,
    deaths: i64,
    died_ms: Option<i64>,
}

struct Cast {
    ms: i64,
    spell_id: i64,
    caster: usize,
    is_start: bool,
}

/// `EncounterObservation`: one boss encounter attempt. Units are kept in the order PHP's
/// GUID-keyed array holds them.
struct Observation {
    encounter_id: i64,
    dungeon_id: i64,
    key_level: Option<i64>,
    affix_ids: Option<Vec<i64>>,
    start_ms: i64,
    units: Vec<Unit>,
    unit_indexes: HashMap<String, usize>,
    player_positions: Vec<HashMap<i64, (f64, f64, i64)>>,
    player_indexes: HashMap<String, usize>,
    casts: Vec<Cast>,
    most_player_damaged: Option<usize>,
    most_player_damage_events: i64,
    /// Set when `data` holds a float `json_encode()` cannot write.
    non_finite: Cell<bool>,
}

fn parse_unit_flags(flags: &str) -> i64 {
    php::hexdec(php::substr_from(flags, 2))
}

fn is_player_controlled(guid: &str, flags: &str) -> bool {
    guid.starts_with("Player-")
        || guid.starts_with("Pet-")
        || parse_unit_flags(flags) & UNIT_FLAG_CONTROL_PLAYER != 0
}

/// `Statistics::median()`, or `None` where it throws.
fn median(values: &[f64]) -> Option<f64> {
    let mut values = values.to_vec();
    values.sort_by(f64::total_cmp);
    let middle = values.len() / 2;

    if values.len() % 2 == 1 {
        Some(values[middle])
    } else {
        Some((values.get(middle.checked_sub(1)?)? + values[middle]) / 2.0)
    }
}

fn round_pct(pct: Option<f64>) -> Option<f64> {
    pct.map(|pct| php::round(pct, 1))
}

impl Observation {
    fn new(context: &Context, encounter_id: i64, start_ms: i64) -> Self {
        Observation {
            encounter_id,
            dungeon_id: context.dungeon_id,
            key_level: context.key_level,
            affix_ids: context.affix_ids.clone(),
            start_ms,
            units: Vec::new(),
            unit_indexes: HashMap::new(),
            player_positions: Vec::new(),
            player_indexes: HashMap::new(),
            casts: Vec::new(),
            most_player_damaged: None,
            most_player_damage_events: 0,
            non_finite: Cell::new(false),
        }
    }

    fn unit(&self, guid: &str) -> Option<usize> {
        self.unit_indexes.get(guid).copied()
    }

    fn see_unit(&mut self, guid: &str, flags: &str, timestamp_ms: i64) {
        if let Some(index) = self.unit(guid) {
            self.units[index].last_seen_ms = timestamp_ms - self.start_ms;
            return;
        }

        if (!guid.starts_with("Creature-") && !guid.starts_with("Vehicle-"))
            || self.units.len() >= MAX_UNITS
        {
            return;
        }

        let unit_flags = parse_unit_flags(flags);
        let reaction = if unit_flags & UNIT_FLAG_REACTION_HOSTILE != 0 {
            REACTION_HOSTILE
        } else if unit_flags & UNIT_FLAG_REACTION_NEUTRAL != 0 {
            REACTION_NEUTRAL
        } else if unit_flags & UNIT_FLAG_REACTION_FRIENDLY != 0 {
            REACTION_FRIENDLY
        } else {
            return;
        };

        let npc_id = guid
            .split('-')
            .nth(NPC_ID_GUID_PART)
            .map_or(0, php::int_cast);
        let boss_hp_pct_at_first_seen = self
            .most_player_damaged
            .and_then(|index| self.units[index].hp_pct);

        self.unit_indexes.insert(guid.to_string(), self.units.len());
        self.units.push(Unit {
            npc_id,
            first_seen_ms: timestamp_ms - self.start_ms,
            last_seen_ms: timestamp_ms - self.start_ms,
            reaction,
            player_owned: unit_flags & UNIT_FLAG_CONTROL_PLAYER != 0,
            summoned_by_npc_id: None,
            boss_hp_pct_at_first_seen,
            max_hp: 0,
            hp_pct: None,
            min_hp_pct: None,
            start_hp_pct: None,
            absorbed_before_start_hp: 0,
            hp_samples: HashMap::new(),
            player_damage_events: 0,
            last_player_damage_ms: None,
            hp_pct_at_last_player_damage: None,
            recent_auras: Vec::new(),
            no_damage_windows: Vec::new(),
            deaths: 0,
            died_ms: None,
        });
    }

    fn is_player_source(&self, guid: &str, flags: &str) -> bool {
        self.unit(guid)
            .is_some_and(|index| self.units[index].player_owned)
            || is_player_controlled(guid, flags)
    }

    /// `$hp` is the health and absorb shield from before the event that shows them.
    fn record_start_health(&mut self, index: usize, hp: i64, max_hp: i64) {
        let unit = &mut self.units[index];
        if max_hp <= 0 || unit.start_hp_pct.is_some() {
            return;
        }

        unit.start_hp_pct =
            Some(php::percentage(hp + unit.absorbed_before_start_hp, max_hp).min(100.0));
    }

    fn record_absorbed_hit(&mut self, index: usize, amount: i64) {
        let unit = &mut self.units[index];
        if unit.start_hp_pct.is_none() {
            unit.absorbed_before_start_hp += amount;
        }
    }

    fn record_health(&mut self, index: usize, current_hp: i64, max_hp: i64, timestamp_ms: i64) {
        if max_hp <= 0 {
            return;
        }

        let second = (timestamp_ms - self.start_ms) / 1000;
        let unit = &mut self.units[index];
        let hp_pct = php::percentage(current_hp, max_hp);
        unit.hp_pct = Some(hp_pct);
        if max_hp > unit.max_hp {
            unit.max_hp = max_hp;
        }
        if unit.min_hp_pct.is_none_or(|min_hp_pct| hp_pct < min_hp_pct) {
            unit.min_hp_pct = Some(hp_pct);
        }
        if unit.hp_samples.contains_key(&second) || unit.hp_samples.len() < MAX_HP_SAMPLES_PER_UNIT
        {
            unit.hp_samples.insert(second, hp_pct);
        }
    }

    fn record_player_damage(&mut self, index: usize, timestamp_ms: i64) {
        let start_ms = self.start_ms;
        let unit = &mut self.units[index];

        if let Some(last_player_damage_ms) = unit.last_player_damage_ms
            && timestamp_ms - last_player_damage_ms >= NO_DAMAGE_WINDOW_MIN_MS
            && unit.no_damage_windows.len() < MAX_NO_DAMAGE_WINDOWS_PER_UNIT
        {
            let mut aura_spell_ids: Vec<i64> = Vec::new();
            for &(aura_ms, spell_id) in &unit.recent_auras {
                if (aura_ms - last_player_damage_ms).abs() <= NO_DAMAGE_WINDOW_AURA_MARGIN_MS
                    && !aura_spell_ids.contains(&spell_id)
                {
                    aura_spell_ids.push(spell_id);
                }
            }
            aura_spell_ids.sort_unstable();

            unit.no_damage_windows.push(NoDamageWindow {
                t: last_player_damage_ms - start_ms,
                duration_ms: timestamp_ms - last_player_damage_ms,
                hp_pct: unit.hp_pct_at_last_player_damage,
                aura_spell_ids,
            });
        }

        unit.last_player_damage_ms = Some(timestamp_ms);
        unit.hp_pct_at_last_player_damage = unit.hp_pct;
        unit.player_damage_events += 1;
        unit.recent_auras
            .retain(|&(aura_ms, _)| aura_ms >= timestamp_ms - NO_DAMAGE_WINDOW_AURA_MARGIN_MS);

        if unit.player_damage_events > self.most_player_damage_events && !unit.player_owned {
            self.most_player_damaged = Some(index);
            self.most_player_damage_events = unit.player_damage_events;
        }
    }

    fn record_player_position(
        &mut self,
        player_guid: &str,
        x: f64,
        y: f64,
        ui_map_id: i64,
        timestamp_ms: i64,
    ) {
        let index = match self.player_indexes.get(player_guid) {
            Some(&index) => index,
            None => {
                if self.player_positions.len() >= MAX_PLAYERS {
                    return;
                }
                self.player_indexes
                    .insert(player_guid.to_string(), self.player_positions.len());
                self.player_positions.push(HashMap::new());
                self.player_positions.len() - 1
            }
        };

        let second = (timestamp_ms - self.start_ms) / 1000;
        let positions = &mut self.player_positions[index];
        if positions.contains_key(&second) || positions.len() < MAX_POSITIONS_PER_PLAYER {
            positions.insert(second, (x, y, ui_map_id));
        }
    }

    fn record_cast(&mut self, caster_guid: &str, spell_id: i64, is_start: bool, timestamp_ms: i64) {
        if let Some(caster) = self.unit(caster_guid)
            && self.casts.len() < MAX_CASTS
        {
            self.casts.push(Cast {
                ms: timestamp_ms - self.start_ms,
                spell_id,
                caster,
                is_start,
            });
        }
    }

    fn record_aura_applied(&mut self, index: usize, spell_id: i64, timestamp_ms: i64) {
        let unit = &mut self.units[index];
        if unit.recent_auras.len() >= MAX_RECENT_AURAS_PER_UNIT {
            unit.recent_auras.remove(0);
        }
        unit.recent_auras.push((timestamp_ms, spell_id));
    }

    fn record_summon(
        &mut self,
        source_guid: &str,
        source_is_player_controlled: bool,
        dest_guid: &str,
    ) {
        let Some(dest) = self.unit(dest_guid) else {
            return;
        };
        let source = self.unit(source_guid);

        if source_is_player_controlled || source.is_some_and(|index| self.units[index].player_owned)
        {
            self.units[dest].player_owned = true;
        } else if let Some(source) = source
            && self.units[dest].summoned_by_npc_id.is_none()
        {
            self.units[dest].summoned_by_npc_id = Some(self.units[source].npc_id);
        }
    }

    fn record_death(&mut self, guid: &str, timestamp_ms: i64) {
        let Some(index) = self.unit(guid) else {
            return;
        };
        let start_ms = self.start_ms;
        let unit = &mut self.units[index];
        unit.deaths += 1;
        unit.died_ms.get_or_insert(timestamp_ms - start_ms);
    }

    /// `json_encode($observation->toData($encounterEndMs))`, or an error where PHP's `json_encode()` would fail.
    fn to_data(&self, encounter_end_ms: i64) -> Result<String, String> {
        let mut units: Vec<usize> = (0..self.units.len())
            .filter(|&index| !self.units[index].player_owned)
            .collect();
        units.sort_by_key(|&index| self.units[index].first_seen_ms);

        let mut data = String::from("{\"npcs\":");
        self.write_npcs(&mut data, &units, encounter_end_ms - self.start_ms);
        data.push_str(",\"no_damage_windows\":");
        self.write_no_damage_windows(&mut data, &units);
        data.push_str(",\"shared_health\":");
        let groups = self.shared_health_groups(&units);
        write_list(&mut data, &groups, |data, group| write_ints(data, group));
        data.push_str(",\"movement_windows\":");
        self.write_movement_windows(&mut data);
        data.push_str(",\"cast_counts\":");
        let cast_counts = self.cast_counts();
        write_php_array(&mut data, &cast_counts, |data, count| {
            let _ = write!(data, "{count}");
        });
        data.push('}');

        if self.non_finite.get() {
            return Err(format!(
                "Encounter {} holds a non-finite float that json_encode cannot write",
                self.encounter_id
            ));
        }

        Ok(data)
    }

    fn float(&self, value: f64) -> String {
        php::json_float(value).unwrap_or_else(|| {
            self.non_finite.set(true);
            "null".to_string()
        })
    }

    fn optional_float(&self, value: Option<f64>) -> String {
        value.map_or_else(|| "null".to_string(), |value| self.float(value))
    }

    fn write_npcs(&self, data: &mut String, units: &[usize], ended_at_ms: i64) {
        let mut npc_ids: Vec<i64> = Vec::new();
        let mut units_by_npc_id: HashMap<i64, Vec<&Unit>> = HashMap::new();
        for &index in units {
            let unit = &self.units[index];
            units_by_npc_id
                .entry(unit.npc_id)
                .or_insert_with(|| {
                    npc_ids.push(unit.npc_id);
                    Vec::new()
                })
                .push(unit);
        }

        let npcs: Vec<(i64, &Vec<&Unit>)> = npc_ids
            .iter()
            .map(|npc_id| (*npc_id, &units_by_npc_id[npc_id]))
            .collect();
        write_php_array(data, &npcs, |data, npc_units| {
            let mut max_hp = 0;
            let mut min_hp_pct: Option<f64> = None;
            let mut player_damage_events = 0;
            let mut deaths = 0;
            let mut summoned_by_npc_id = None;
            let mut lifetimes_ms: Vec<i64> = Vec::new();
            let mut vanished_after_ms: Vec<i64> = Vec::new();
            let mut waves: Vec<(i64, i64, Option<f64>)> = Vec::new();
            let mut start_hp_pcts: Vec<Vec<f64>> = Vec::new();
            let mut last_first_seen_ms: Option<i64> = None;

            for unit in npc_units.iter() {
                max_hp = max_hp.max(unit.max_hp);
                if let Some(unit_min) = unit.min_hp_pct
                    && min_hp_pct.is_none_or(|min| unit_min < min)
                {
                    min_hp_pct = Some(unit_min);
                }
                player_damage_events += unit.player_damage_events;
                deaths += unit.deaths;
                summoned_by_npc_id = summoned_by_npc_id.or(unit.summoned_by_npc_id);

                if let Some(died_ms) = unit.died_ms
                    && lifetimes_ms.len() < MAX_LIFETIMES_PER_NPC
                {
                    lifetimes_ms.push(died_ms - unit.first_seen_ms);
                }

                if unit.died_ms.is_none()
                    && unit.last_seen_ms > unit.first_seen_ms
                    && ended_at_ms - unit.last_seen_ms >= STILL_UP_AT_END_MS
                    && vanished_after_ms.len() < MAX_LIFETIMES_PER_NPC
                {
                    vanished_after_ms.push(unit.last_seen_ms - unit.first_seen_ms);
                }

                match (last_first_seen_ms, waves.last_mut()) {
                    (Some(last), Some(wave)) if unit.first_seen_ms - last <= WAVE_GAP_MS => {
                        wave.1 += 1;
                    }
                    _ => {
                        waves.push((
                            unit.first_seen_ms,
                            1,
                            round_pct(unit.boss_hp_pct_at_first_seen),
                        ));
                        start_hp_pcts.push(Vec::new());
                    }
                }
                if let (Some(start_hp_pct), Some(wave)) =
                    (unit.start_hp_pct, start_hp_pcts.last_mut())
                {
                    wave.push(start_hp_pct);
                }
                last_first_seen_ms = Some(unit.first_seen_ms);
            }

            let _ = write!(
                data,
                "{{\"reaction\":\"{}\",\"max_hp\":{},\"count\":{},\"player_damage_events\":{},\"deaths\":{},\"summoned_by_npc_id\":{},\"min_hp_pct\":{},\"waves\":",
                npc_units[0].reaction,
                if max_hp > 0 {
                    max_hp.to_string()
                } else {
                    "null".to_string()
                },
                npc_units.len(),
                player_damage_events,
                deaths,
                optional_int(summoned_by_npc_id),
                self.optional_float(round_pct(min_hp_pct)),
            );
            let waves: Vec<_> = waves.into_iter().zip(start_hp_pcts).collect();
            write_list(
                data,
                &waves,
                |data, ((t, count, boss_hp_pct), start_hp_pcts)| {
                    let _ = write!(
                        data,
                        "{{\"t\":{t},\"count\":{count},\"boss_hp_pct\":{},\"start_hp_pct\":{}}}",
                        self.optional_float(*boss_hp_pct),
                        self.optional_float(round_pct(median(start_hp_pcts)))
                    );
                },
            );
            data.push_str(",\"lifetimes_ms\":");
            write_ints(data, &lifetimes_ms);
            data.push_str(",\"vanished_after_ms\":");
            write_ints(data, &vanished_after_ms);
            data.push('}');
        });
    }

    fn write_no_damage_windows(&self, data: &mut String, units: &[usize]) {
        let mut windows: Vec<(i64, &NoDamageWindow)> = Vec::new();
        for &index in units {
            let unit = &self.units[index];
            if unit.player_damage_events < NO_DAMAGE_WINDOW_MIN_PLAYER_DAMAGE_EVENTS {
                continue;
            }
            windows.extend(
                unit.no_damage_windows
                    .iter()
                    .map(|window| (unit.npc_id, window)),
            );
        }
        windows.sort_by_key(|&(npc_id, window)| (window.t, npc_id));

        write_list(data, &windows, |data, (npc_id, window)| {
            let _ = write!(
                data,
                "{{\"npc_id\":{npc_id},\"t\":{},\"duration_ms\":{},\"hp_pct\":{},\"aura_spell_ids\":",
                window.t,
                window.duration_ms,
                self.optional_float(round_pct(window.hp_pct)),
            );
            write_ints(data, &window.aura_spell_ids);
            data.push('}');
        });
    }

    fn shared_health_groups(&self, units: &[usize]) -> Vec<Vec<i64>> {
        let mut candidates: Vec<usize> = units
            .iter()
            .copied()
            .filter(|&index| {
                let unit = &self.units[index];
                unit.max_hp > 0
                    && unit.player_damage_events > 0
                    && unit
                        .min_hp_pct
                        .is_some_and(|min| min < SHARED_HEALTH_MAX_MIN_HP_PCT)
                    && unit.hp_samples.len() >= SHARED_HEALTH_MIN_PAIRED_SAMPLES
            })
            .collect();
        candidates.sort_by(|&a, &b| {
            self.units[b]
                .player_damage_events
                .cmp(&self.units[a].player_damage_events)
        });
        candidates.truncate(SHARED_HEALTH_MAX_CANDIDATES);

        let mut max_hps: Vec<i64> = Vec::new();
        let mut by_max_hp: HashMap<i64, Vec<usize>> = HashMap::new();
        for &index in &candidates {
            let max_hp = self.units[index].max_hp;
            by_max_hp
                .entry(max_hp)
                .or_insert_with(|| {
                    max_hps.push(max_hp);
                    Vec::new()
                })
                .push(index);
        }

        // Union-find in the insertion order of PHP's $parentByGuid
        let mut parents: HashMap<usize, usize> = HashMap::new();
        let mut order: Vec<usize> = Vec::new();
        let find_root = |parents: &HashMap<usize, usize>, mut index: usize| {
            while parents[&index] != index {
                index = parents[&index];
            }
            index
        };
        for max_hp in &max_hps {
            let indexes = &by_max_hp[max_hp];
            for i in 0..indexes.len() {
                for j in i + 1..indexes.len() {
                    if !moved_in_lockstep(
                        &self.units[indexes[i]].hp_samples,
                        &self.units[indexes[j]].hp_samples,
                    ) {
                        continue;
                    }
                    for index in [indexes[i], indexes[j]] {
                        if let std::collections::hash_map::Entry::Vacant(entry) =
                            parents.entry(index)
                        {
                            entry.insert(index);
                            order.push(index);
                        }
                    }
                    let root_j = find_root(&parents, indexes[j]);
                    let root_i = find_root(&parents, indexes[i]);
                    parents.insert(root_j, root_i);
                }
            }
        }

        let mut roots: Vec<usize> = Vec::new();
        let mut npc_ids_by_root: HashMap<usize, Vec<i64>> = HashMap::new();
        for index in order {
            let root = find_root(&parents, index);
            npc_ids_by_root
                .entry(root)
                .or_insert_with(|| {
                    roots.push(root);
                    Vec::new()
                })
                .push(self.units[index].npc_id);
        }

        let mut groups: Vec<Vec<i64>> = roots
            .iter()
            .map(|root| {
                let mut npc_ids = npc_ids_by_root[root].clone();
                npc_ids.sort_unstable();
                npc_ids
            })
            .collect();
        // PHP compares arrays by size first, then element by element
        groups.sort_by(|a, b| a.len().cmp(&b.len()).then_with(|| a.cmp(b)));

        groups
    }

    fn write_movement_windows(&self, data: &mut String) {
        let mut distances_by_second: BTreeMap<i64, Vec<f64>> = BTreeMap::new();
        for positions in &self.player_positions {
            for (&second, &(x, y, ui_map_id)) in positions {
                let Some(&(later_x, later_y, later_ui_map_id)) =
                    positions.get(&(second + MOVEMENT_SPAN_SECONDS))
                else {
                    continue;
                };
                if later_ui_map_id != ui_map_id {
                    continue;
                }
                let delta_x = later_x - x;
                let delta_y = later_y - y;
                distances_by_second
                    .entry(second)
                    .or_default()
                    .push((php::square(delta_x) + php::square(delta_y)).sqrt());
            }
        }

        // first second, last second, the sorted distances of the first second
        let mut windows: Vec<(i64, i64, Vec<f64>)> = Vec::new();
        for (second, mut distances) in distances_by_second {
            if distances.len() < MOVEMENT_MIN_PLAYERS {
                continue;
            }
            distances.sort_by(f64::total_cmp);
            if distances[1] < MOVEMENT_MIN_DISTANCE {
                continue;
            }
            match windows.last_mut() {
                Some(window) if second - window.1 <= MOVEMENT_MAX_GAP_SECONDS => window.1 = second,
                _ => windows.push((second, second, distances)),
            }
        }

        write_list(data, &windows, |data, (first, last, distances)| {
            let start_ms = first * 1000;
            let mut cast_spell_ids: Vec<i64> = Vec::new();
            for cast in &self.casts {
                if cast.ms < start_ms - MOVEMENT_CAST_MS_BEFORE
                    || cast.ms > start_ms + MOVEMENT_CAST_MS_AFTER
                {
                    continue;
                }
                let caster = &self.units[cast.caster];
                if caster.player_owned || caster.reaction == REACTION_FRIENDLY {
                    continue;
                }
                if !cast_spell_ids.contains(&cast.spell_id) {
                    cast_spell_ids.push(cast.spell_id);
                }
                if cast_spell_ids.len() >= MOVEMENT_MAX_CAST_SPELL_IDS {
                    break;
                }
            }

            let _ = write!(
                data,
                "{{\"t\":{start_ms},\"duration_ms\":{},\"players\":{},\"median_distance\":{},\"cast_spell_ids\":",
                (last + MOVEMENT_SPAN_SECONDS - first) * 1000,
                distances.len(),
                self.optional_float(round_pct(median(distances))),
            );
            write_ints(data, &cast_spell_ids);
            data.push('}');
        });
    }

    /// Spell id => casts, most cast first, then by spell id.
    fn cast_counts(&self) -> Vec<(i64, i64)> {
        let eligible: Vec<&Cast> = self
            .casts
            .iter()
            .filter(|cast| {
                let caster = &self.units[cast.caster];
                !caster.player_owned && caster.reaction != REACTION_FRIENDLY
            })
            .collect();
        let spell_ids_with_a_start: Vec<i64> = eligible
            .iter()
            .filter(|cast| cast.is_start)
            .map(|cast| cast.spell_id)
            .collect();

        let mut counts: Vec<(i64, i64)> = Vec::new();
        let mut count_indexes: HashMap<i64, usize> = HashMap::new();
        let mut last_burst_cast_ms: HashMap<i64, i64> = HashMap::new();
        for cast in eligible {
            if cast.is_start != spell_ids_with_a_start.contains(&cast.spell_id) {
                continue;
            }
            if last_burst_cast_ms
                .get(&cast.spell_id)
                .is_none_or(|&last| cast.ms - last >= CAST_COUNT_BURST_GAP_MS)
            {
                let index = *count_indexes.entry(cast.spell_id).or_insert_with(|| {
                    counts.push((cast.spell_id, 0));
                    counts.len() - 1
                });
                counts[index].1 += 1;
            }
            last_burst_cast_ms.insert(cast.spell_id, cast.ms);
        }

        counts.sort_by(|a, b| b.1.cmp(&a.1).then(a.0.cmp(&b.0)));
        counts.truncate(MAX_CAST_COUNT_SPELLS);

        counts
    }
}

fn moved_in_lockstep(samples_a: &HashMap<i64, f64>, samples_b: &HashMap<i64, f64>) -> bool {
    let mut paired = 0;
    let (mut min_a, mut max_a, mut min_b, mut max_b) = (
        f64::INFINITY,
        f64::NEG_INFINITY,
        f64::INFINITY,
        f64::NEG_INFINITY,
    );
    for (second, &hp_pct_a) in samples_a {
        let Some(&hp_pct_b) = samples_b.get(second) else {
            continue;
        };
        if (hp_pct_a - hp_pct_b).abs() > SHARED_HEALTH_MAX_DIFF_PCT {
            return false;
        }
        min_a = min_a.min(hp_pct_a);
        max_a = max_a.max(hp_pct_a);
        min_b = min_b.min(hp_pct_b);
        max_b = max_b.max(hp_pct_b);
        paired += 1;
    }

    paired >= SHARED_HEALTH_MIN_PAIRED_SAMPLES
        && max_a - min_a >= SHARED_HEALTH_MIN_PAIRED_SPAN_PCT
        && max_b - min_b >= SHARED_HEALTH_MIN_PAIRED_SPAN_PCT
}

fn optional_int(value: Option<i64>) -> String {
    value.map_or_else(|| "null".to_string(), |value| value.to_string())
}

fn write_list<T>(data: &mut String, items: &[T], mut write_item: impl FnMut(&mut String, &T)) {
    data.push('[');
    for (index, item) in items.iter().enumerate() {
        if index > 0 {
            data.push(',');
        }
        write_item(data, item);
    }
    data.push(']');
}

fn write_ints(data: &mut String, values: &[i64]) {
    write_list(data, values, |data, value| {
        let _ = write!(data, "{value}");
    });
}

/// An int-keyed PHP array: a JSON list when its keys are 0..n in order, else an object.
fn write_php_array<T>(
    data: &mut String,
    entries: &[(i64, T)],
    mut write_value: impl FnMut(&mut String, &T),
) {
    let is_list = entries
        .iter()
        .enumerate()
        .all(|(index, (key, _))| *key == index as i64);
    data.push(if is_list { '[' } else { '{' });
    for (index, (key, value)) in entries.iter().enumerate() {
        if index > 0 {
            data.push(',');
        }
        if !is_list {
            let _ = write!(data, "\"{key}\":");
        }
        write_value(data, value);
    }
    data.push(if is_list { ']' } else { '}' });
}

/// `EncounterMechanicFacts::toArray()`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct EncounterMechanicFacts {
    pub encounter_observations: Vec<EncounterObservationRow>,
    pub extractor: EncounterMechanicExtractor,
}

#[derive(Debug, Serialize, JsonSchema)]
pub enum EncounterMechanicExtractor {
    #[serde(rename = "encountermechanic")]
    EncounterMechanic,
}

/// One boss encounter attempt that ended in the file; `data` is the exact JSON string the row
/// stores.
#[derive(Debug, Serialize, JsonSchema)]
pub struct EncounterObservationRow {
    pub affix_ids: Option<Vec<i64>>,
    pub data: String,
    pub dungeon_id: i64,
    pub duration_ms: i64,
    pub encounter_id: i64,
    pub key_level: Option<i64>,
    pub success: bool,
}

pub struct Collector<'r> {
    reference: &'r Reference,
    observation: Option<Observation>,
    rows: Vec<EncounterObservationRow>,
}

impl<'r> Collector<'r> {
    pub fn new(reference: &'r Reference) -> Self {
        Collector {
            reference,
            observation: None,
            rows: Vec::new(),
        }
    }

    pub fn extract(&mut self, context: &Context, event: &Event<'_>) -> Result<(), String> {
        if let Event::EncounterStart(start) = event {
            // A start without an end drops the attempt before it
            self.observation = Some(Observation::new(
                context,
                start.data.encounter_id,
                timestamp_ms(start.base.timestamp()),
            ));
            return Ok(());
        }
        let Some(observation) = self.observation.as_mut() else {
            return Ok(());
        };

        match event {
            Event::CombatLogEvent(combat_event) => extract_combat_event(
                observation,
                self.reference,
                combat_event.base.event_name(),
                timestamp_ms(combat_event.base.timestamp()),
                &combat_event.generic_data,
                &combat_event.prefix,
                &combat_event.suffix,
                None,
            ),
            Event::AdvancedCombatLogEvent(combat_event) => extract_combat_event(
                observation,
                self.reference,
                combat_event.base.event_name(),
                timestamp_ms(combat_event.base.timestamp()),
                &combat_event.generic_data,
                &combat_event.prefix,
                &combat_event.suffix,
                Some(&combat_event.advanced_data),
            ),
            Event::UnitDied(died) => observation.record_death(
                died.data.generic_data.dest_guid_raw(),
                timestamp_ms(died.base.timestamp()),
            ),
            Event::EncounterEnd(end) => {
                let observation = self.observation.take().expect("matched above");
                if end.data.encounter_id == observation.encounter_id {
                    let encounter_end_ms = timestamp_ms(end.base.timestamp());
                    self.rows.push(EncounterObservationRow {
                        data: observation.to_data(encounter_end_ms)?,
                        affix_ids: observation.affix_ids,
                        dungeon_id: observation.dungeon_id,
                        duration_ms: encounter_end_ms - observation.start_ms,
                        encounter_id: observation.encounter_id,
                        key_level: observation.key_level,
                        success: end.data.success == 1,
                    });
                }
            }
            _ => {}
        }

        Ok(())
    }

    /// `EncounterMechanicFacts::toArray()`.
    pub fn finish(self) -> EncounterMechanicFacts {
        EncounterMechanicFacts {
            encounter_observations: self.rows,
            extractor: EncounterMechanicExtractor::EncounterMechanic,
        }
    }
}

/// What a damage event took off its target's health and absorb shield together.
fn hit_size(suffix: &SuffixData<'_>) -> i64 {
    // Overkill is -1 for a non-lethal hit
    suffix.damage().map_or(0, |damage| {
        damage.amount - damage.over_kill.max(0) + damage.absorbed
    })
}

#[allow(clippy::too_many_arguments)]
fn extract_combat_event(
    observation: &mut Observation,
    reference: &Reference,
    event_name: &str,
    timestamp_ms: i64,
    generic_data: &GenericData<'_>,
    prefix: &PrefixData<'_>,
    suffix: &SuffixData<'_>,
    advanced_data: Option<&AdvancedData<'_>>,
) {
    let source_guid = generic_data.source_guid_raw();
    let dest_guid = generic_data.dest_guid_raw();
    let source_flags = generic_data.source_flags();

    observation.see_unit(source_guid, source_flags, timestamp_ms);
    observation.see_unit(dest_guid, generic_data.dest_flags(), timestamp_ms);

    if let Some(advanced_data) = advanced_data {
        let info_guid = advanced_data.info_guid_raw();
        if info_guid.starts_with("Player-") {
            observation.record_player_position(
                info_guid,
                advanced_data.position_x(),
                advanced_data.position_y(),
                advanced_data.ui_map_id(),
                timestamp_ms,
            );
        } else if let Some(index) = observation.unit(info_guid) {
            if advanced_data.owner_guid_raw().starts_with("Player-") {
                observation.units[index].player_owned = true;
            } else {
                if observation.units[index].start_hp_pct.is_none() {
                    let hit_size = if info_guid == dest_guid {
                        hit_size(suffix)
                    } else {
                        0
                    };
                    observation.record_start_health(
                        index,
                        advanced_data.current_hp() + advanced_data.absorb() + hit_size,
                        advanced_data.max_hp(),
                    );
                }

                observation.record_health(
                    index,
                    advanced_data.current_hp(),
                    advanced_data.max_hp(),
                    timestamp_ms,
                );
            }
        }
    } else if let SuffixData::Missed(_, missed) = suffix
        && matches!(missed.miss_type, Guid::Absorb(_))
        && let Some(dest) = observation.unit(dest_guid)
    {
        observation.record_absorbed_hit(dest, missed.amount_missed);
    }

    match event_name {
        "SPELL_DAMAGE"
        | "SPELL_PERIODIC_DAMAGE"
        | "SPELL_BUILDING_DAMAGE"
        | "RANGE_DAMAGE"
        | "SWING_DAMAGE" => {
            if let Some(dest) = observation.unit(dest_guid)
                && observation.is_player_source(source_guid, source_flags)
            {
                observation.record_player_damage(dest, timestamp_ms);
            }
        }
        "SPELL_AURA_APPLIED" => {
            if let Some(range) = prefix.range()
                && let Some(dest) = observation.unit(dest_guid)
                && !observation.is_player_source(source_guid, source_flags)
            {
                observation.record_aura_applied(dest, range.spell_id(), timestamp_ms);
            }
        }
        "SPELL_CAST_START" | "SPELL_CAST_SUCCESS" => {
            if let Some(range) = prefix.range()
                && !reference.blocked_spell_ids.contains(&range.spell_id())
            {
                observation.record_cast(
                    source_guid,
                    range.spell_id(),
                    event_name == "SPELL_CAST_START",
                    timestamp_ms,
                );
            }
        }
        "SPELL_SUMMON" => {
            observation.record_summon(
                source_guid,
                is_player_controlled(source_guid, source_flags),
                dest_guid,
            );
        }
        _ => {}
    }
}

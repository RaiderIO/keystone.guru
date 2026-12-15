//! Port of `NpcWorthLogObservation` and its value classes: one run of one combat log file.

use std::collections::{BTreeMap, HashMap};

use schemars::JsonSchema;
use serde::Serialize;

use crate::php;

pub const CLASS_NONE: u8 = 0;
pub const CLASS_NPC: u8 = 1;
pub const CLASS_PLAYER_SIDE: u8 = 2;

const PULL_IDLE_TIMEOUT_MS: i64 = 10_000;

const UNIT_FLAG_REACTION_NEUTRAL: i64 = 0x20;
const UNIT_FLAG_REACTION_HOSTILE: i64 = 0x40;
const UNIT_FLAG_CONTROL_PLAYER: i64 = 0x100;

const NPC_ID_GUID_PART: usize = 5;

/// One NPC id of one run: see `NpcWorthObservationRow::toFacts()`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct NpcWorthObservationRow {
    pub affix_ids: Option<Vec<i64>>,
    pub damage_done: i64,
    pub damage_taken: i64,
    pub dungeon_id: i64,
    pub engaged_ms: i64,
    pub key_level: Option<i64>,
    pub killed_damage_taken: i64,
    pub killed_max_hp: i64,
    pub max_hp: i64,
    pub npc_id: i64,
    pub player_deaths: i64,
    pub run_index: i64,
    /// Spell id => its counts.
    pub spells: BTreeMap<String, SpellCounts>,
    pub units_engaged: i64,
    pub units_killed: i64,
    pub units_seen: i64,
    pub units_summoned: i64,
}

/// One pull of one run: see `PullObservationRow::toFacts()`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct PullObservationRow {
    pub affix_ids: Option<Vec<i64>>,
    pub dungeon_id: i64,
    pub duration_ms: i64,
    pub encounter_id: Option<i64>,
    pub key_level: Option<i64>,
    pub killed_max_hp: i64,
    /// NPC id => how many of its units the pull engaged and killed.
    pub npcs: BTreeMap<String, PullNpcCounts>,
    pub party_spec_ids: Vec<i64>,
    pub player_deaths: i64,
    pub pull_index: usize,
    pub run_index: i64,
}

#[derive(Debug, Serialize, JsonSchema)]
pub struct PullNpcCounts {
    pub engaged: i64,
    pub killed: i64,
}

#[derive(Debug, Default, Clone, Serialize, JsonSchema)]
pub struct SpellCounts {
    casts_started: i64,
    casts_interrupted: i64,
    casts_completed: i64,
    debuffs_applied: i64,
    dispelled: i64,
    purged: i64,
    healing: i64,
}

#[derive(Debug)]
struct NpcTotals {
    dungeon_id: i64,
    key_level: Option<i64>,
    affix_ids: Option<Vec<i64>>,
    seen: i64,
    summoned: i64,
    damage_done: i64,
    player_deaths: i64,
    spells: BTreeMap<i64, SpellCounts>,
}

#[derive(Debug)]
struct TrackedUnit {
    npc_id: i64,
    engaged_ms: Option<i64>,
    last_ms: i64,
    max_hp: i64,
    damage_taken: i64,
    died_ms: Option<i64>,
    killed: bool,
    pull_index: Option<i64>,
}

impl TrackedUnit {
    fn is_engaged(&self) -> bool {
        self.engaged_ms.is_some()
    }

    fn has_died(&self) -> bool {
        self.died_ms.is_some()
    }
}

#[derive(Debug, Default)]
struct NpcUnitTotals {
    engaged: i64,
    killed: i64,
    max_hp: i64,
    killed_max_hp: i64,
    engaged_ms: i64,
    damage_taken: i64,
    killed_damage_taken: i64,
}

impl NpcUnitTotals {
    fn add(&mut self, unit: &TrackedUnit) {
        self.engaged += 1;
        self.max_hp += unit.max_hp;
        self.engaged_ms +=
            unit.died_ms.unwrap_or(unit.last_ms) - unit.engaged_ms.unwrap_or(unit.last_ms);
        self.damage_taken += unit.damage_taken;
        if unit.killed {
            self.killed += 1;
            self.killed_max_hp += unit.max_hp;
            self.killed_damage_taken += unit.damage_taken;
        }
    }
}

#[derive(Debug)]
struct Pull {
    dungeon_id: i64,
    key_level: Option<i64>,
    affix_ids: Option<Vec<i64>>,
    encounter_id: Option<i64>,
    start_ms: i64,
    last_ms: i64,
    alive: i64,
    /// NPC id => (engaged, killed)
    npcs: BTreeMap<i64, (i64, i64)>,
    killed_max_hp: i64,
    player_deaths: i64,
}

/// One run of one file: see `NpcWorthLogObservation` for what is counted.
#[derive(Debug)]
pub struct Observation {
    dungeon_id: i64,
    key_level: Option<i64>,
    affix_ids: Option<Vec<i64>>,
    guid_classes: HashMap<String, u8>,
    units: Vec<TrackedUnit>,
    unit_indexes: HashMap<String, usize>,
    npcs: HashMap<i64, NpcTotals>,
    debuff_appliers: HashMap<(String, i64), i64>,
    debuff_appliers_by_spell: HashMap<i64, i64>,
    killing_blows: HashMap<String, i64>,
    party_spec_ids: HashMap<String, i64>,
    pull: Option<Pull>,
    pull_index: i64,
    closed_pulls: Vec<Pull>,
    encounter_id: Option<i64>,
}

impl Observation {
    pub fn new(dungeon_id: i64, key_level: Option<i64>, affix_ids: Option<Vec<i64>>) -> Self {
        Observation {
            dungeon_id,
            key_level,
            affix_ids,
            guid_classes: HashMap::new(),
            units: Vec::new(),
            unit_indexes: HashMap::new(),
            npcs: HashMap::new(),
            debuff_appliers: HashMap::new(),
            debuff_appliers_by_spell: HashMap::new(),
            killing_blows: HashMap::new(),
            party_spec_ids: HashMap::new(),
            pull: None,
            pull_index: 0,
            closed_pulls: Vec::new(),
            encounter_id: None,
        }
    }

    pub fn set_context(
        &mut self,
        dungeon_id: i64,
        key_level: Option<i64>,
        affix_ids: Option<Vec<i64>>,
    ) {
        self.dungeon_id = dungeon_id;
        self.key_level = key_level;
        self.affix_ids = affix_ids;
    }

    pub fn start_encounter(&mut self, encounter_id: i64, timestamp_ms: i64) {
        self.encounter_id = Some(encounter_id);
        if self
            .pull
            .as_ref()
            .is_some_and(|pull| pull.encounter_id.is_none())
            && !self.pull_has_ended(timestamp_ms)
            && let Some(pull) = self.pull.as_mut()
        {
            pull.encounter_id = Some(encounter_id);
        }
    }

    pub fn end_encounter(&mut self) {
        self.encounter_id = None;
    }

    pub fn set_party_spec_id(&mut self, player_guid: &str, spec_id: i64) {
        if spec_id > 0 {
            self.party_spec_ids.insert(player_guid.to_string(), spec_id);
        }
    }

    pub fn classify(&mut self, guid: &str, flags: &str) -> u8 {
        if let Some(&class) = self.guid_classes.get(guid) {
            return class;
        }

        if guid.starts_with("Player-") || guid.starts_with("Pet-") {
            return self.remember(guid, CLASS_PLAYER_SIDE);
        }

        if !guid.starts_with("Creature-") && !guid.starts_with("Vehicle-") {
            return self.remember(guid, CLASS_NONE);
        }

        let unit_flags = php::hexdec(php::substr_from(flags, 2));
        if unit_flags & UNIT_FLAG_CONTROL_PLAYER != 0 {
            return self.remember(guid, CLASS_PLAYER_SIDE);
        }

        if unit_flags & (UNIT_FLAG_REACTION_HOSTILE | UNIT_FLAG_REACTION_NEUTRAL) == 0 {
            return CLASS_NONE;
        }

        let npc_id = guid
            .split('-')
            .nth(NPC_ID_GUID_PART)
            .map_or(0, php::int_cast);
        self.track_npc(npc_id).seen += 1;
        self.units.push(TrackedUnit {
            npc_id,
            engaged_ms: None,
            last_ms: 0,
            max_hp: 0,
            damage_taken: 0,
            died_ms: None,
            killed: false,
            pull_index: None,
        });
        self.unit_indexes
            .insert(guid.to_string(), self.units.len() - 1);

        self.remember(guid, CLASS_NPC)
    }

    pub fn record_max_hp(&mut self, guid: &str, max_hp: i64) {
        if let Some(unit) = self.unit_mut(guid)
            && max_hp > unit.max_hp
        {
            unit.max_hp = max_hp;
        }
    }

    pub fn record_summon(&mut self, source_class: u8, dest_guid: &str, dest_flags: &str) {
        if source_class == CLASS_PLAYER_SIDE {
            self.guid_classes
                .entry(dest_guid.to_string())
                .or_insert(CLASS_PLAYER_SIDE);
        } else if source_class == CLASS_NPC && self.classify(dest_guid, dest_flags) == CLASS_NPC {
            let npc_id = self.npc_id_of(dest_guid);
            self.npc_mut(npc_id).summoned += 1;
        }
    }

    #[allow(clippy::too_many_arguments)]
    pub fn record_damage(
        &mut self,
        source_guid: &str,
        source_class: u8,
        dest_guid: &str,
        dest_class: u8,
        amount: i64,
        overkilled: bool,
        timestamp_ms: i64,
    ) {
        if source_class == CLASS_PLAYER_SIDE && dest_class == CLASS_NPC {
            let index = self.unit_indexes[dest_guid];
            self.engage(index, timestamp_ms, amount);
        } else if source_class == CLASS_NPC && dest_class == CLASS_PLAYER_SIDE {
            let index = self.unit_indexes[source_guid];
            if self.engage(index, timestamp_ms, 0) && dest_guid.starts_with("Player-") {
                let npc_id = self.units[index].npc_id;
                self.npc_mut(npc_id).damage_done += amount;
                if overkilled {
                    self.killing_blows.insert(dest_guid.to_string(), npc_id);
                }
            }
        }
    }

    pub fn record_cast(&mut self, source_guid: &str, spell_id: i64, is_cast_start: bool) {
        let npc_id = self.npc_id_of(source_guid);
        let spell_counts = self.spell_counts(npc_id, spell_id);
        if is_cast_start {
            spell_counts.casts_started += 1;
        } else {
            spell_counts.casts_completed += 1;
        }
    }

    pub fn record_interrupt(&mut self, dest_guid: &str, interrupted_spell_id: i64) {
        let npc_id = self.npc_id_of(dest_guid);
        self.spell_counts(npc_id, interrupted_spell_id)
            .casts_interrupted += 1;
    }

    pub fn record_debuff_applied(&mut self, source_guid: &str, player_guid: &str, spell_id: i64) {
        let npc_id = self.npc_id_of(source_guid);
        self.spell_counts(npc_id, spell_id).debuffs_applied += 1;
        self.debuff_appliers
            .insert((player_guid.to_string(), spell_id), npc_id);
        self.debuff_appliers_by_spell.insert(spell_id, npc_id);
    }

    pub fn record_dispel(&mut self, dest_guid: &str, removed_spell_id: i64) {
        let npc_id = self
            .debuff_appliers
            .get(&(dest_guid.to_string(), removed_spell_id))
            .or_else(|| self.debuff_appliers_by_spell.get(&removed_spell_id))
            .copied();
        if let Some(npc_id) = npc_id {
            self.spell_counts(npc_id, removed_spell_id).dispelled += 1;
        }
    }

    pub fn record_purge(&mut self, dest_guid: &str, removed_spell_id: i64) {
        let npc_id = self.npc_id_of(dest_guid);
        self.spell_counts(npc_id, removed_spell_id).purged += 1;
    }

    pub fn record_healing(
        &mut self,
        source_guid: &str,
        dest_guid: &str,
        spell_id: i64,
        effective_healing: i64,
    ) {
        if source_guid != dest_guid && effective_healing > 0 {
            let npc_id = self.npc_id_of(source_guid);
            self.spell_counts(npc_id, spell_id).healing += effective_healing;
        }
    }

    pub fn is_defeated(&self, guid: &str) -> bool {
        self.unit_indexes
            .get(guid)
            .is_some_and(|&index| self.units[index].has_died())
    }

    pub fn record_npc_death(&mut self, guid: &str, timestamp_ms: i64) {
        if let Some(&index) = self.unit_indexes.get(guid) {
            self.record_unit_death(index, timestamp_ms);
        }
    }

    pub fn record_encounter_defeated(&mut self, npc_ids: &[i64], timestamp_ms: i64) {
        for index in 0..self.units.len() {
            let unit = &self.units[index];
            if unit.is_engaged() && npc_ids.contains(&unit.npc_id) {
                self.record_unit_death(index, timestamp_ms);
            }
        }
    }

    pub fn record_player_death(&mut self, player_guid: &str, timestamp_ms: i64) {
        if let Some(killer_npc_id) = self.killing_blows.remove(player_guid) {
            self.npc_mut(killer_npc_id).player_deaths += 1;
        }

        if self.pull.is_some()
            && !self.pull_has_ended(timestamp_ms)
            && let Some(pull) = self.pull.as_mut()
        {
            pull.player_deaths += 1;
        }
    }

    /// The run's NPC rows and pull rows, as facts.
    pub fn finish(
        mut self,
        run_index: i64,
    ) -> (Vec<NpcWorthObservationRow>, Vec<PullObservationRow>) {
        self.close_pull();

        let mut unit_totals: HashMap<i64, NpcUnitTotals> = HashMap::new();
        for unit in &self.units {
            if unit.is_engaged() {
                unit_totals.entry(unit.npc_id).or_default().add(unit);
            }
        }

        let mut npc_ids: Vec<i64> = self.npcs.keys().copied().collect();
        npc_ids.sort_unstable();
        let npc_rows = npc_ids
            .into_iter()
            .map(|npc_id| {
                let npc = &self.npcs[&npc_id];
                let totals = unit_totals.remove(&npc_id).unwrap_or_default();
                let spells = npc
                    .spells
                    .iter()
                    .map(|(spell_id, counts)| (spell_id.to_string(), counts.clone()))
                    .collect();

                NpcWorthObservationRow {
                    affix_ids: npc.affix_ids.clone(),
                    damage_done: npc.damage_done,
                    damage_taken: totals.damage_taken,
                    dungeon_id: npc.dungeon_id,
                    engaged_ms: totals.engaged_ms,
                    key_level: npc.key_level,
                    killed_damage_taken: totals.killed_damage_taken,
                    killed_max_hp: totals.killed_max_hp,
                    max_hp: totals.max_hp,
                    npc_id,
                    player_deaths: npc.player_deaths,
                    run_index,
                    spells,
                    units_engaged: totals.engaged,
                    units_killed: totals.killed,
                    units_seen: npc.seen,
                    units_summoned: npc.summoned,
                }
            })
            .collect();

        let mut party_spec_ids: Vec<i64> = self.party_spec_ids.values().copied().collect();
        party_spec_ids.sort_unstable();

        let pull_rows = self
            .closed_pulls
            .iter()
            .enumerate()
            .map(|(pull_index, pull)| {
                let npcs = pull
                    .npcs
                    .iter()
                    .map(|(npc_id, &(engaged, killed))| {
                        (npc_id.to_string(), PullNpcCounts { engaged, killed })
                    })
                    .collect();

                PullObservationRow {
                    affix_ids: pull.affix_ids.clone(),
                    dungeon_id: pull.dungeon_id,
                    duration_ms: pull.last_ms - pull.start_ms,
                    encounter_id: pull.encounter_id,
                    key_level: pull.key_level,
                    killed_max_hp: pull.killed_max_hp,
                    npcs,
                    party_spec_ids: party_spec_ids.clone(),
                    player_deaths: pull.player_deaths,
                    pull_index,
                    run_index,
                }
            })
            .collect();

        (npc_rows, pull_rows)
    }

    /// The class a GUID keeps from now on.
    fn remember(&mut self, guid: &str, class: u8) -> u8 {
        self.guid_classes.insert(guid.to_string(), class);
        class
    }

    fn unit_mut(&mut self, guid: &str) -> Option<&mut TrackedUnit> {
        let index = *self.unit_indexes.get(guid)?;
        Some(&mut self.units[index])
    }

    fn npc_id_of(&self, guid: &str) -> i64 {
        self.units[self.unit_indexes[guid]].npc_id
    }

    fn npc_mut(&mut self, npc_id: i64) -> &mut NpcTotals {
        self.npcs
            .get_mut(&npc_id)
            .expect("an NPC id with a unit is tracked")
    }

    fn record_unit_death(&mut self, index: usize, timestamp_ms: i64) {
        let pull_index = self.pull_index;
        let unit = &mut self.units[index];
        if unit.has_died() {
            return;
        }

        unit.died_ms = Some(timestamp_ms);
        if !unit.is_engaged() {
            return;
        }

        unit.killed = true;
        if unit.pull_index == Some(pull_index)
            && let Some(pull) = self.pull.as_mut()
        {
            pull.alive -= 1;
            pull.npcs.entry(unit.npc_id).or_default().1 += 1;
            pull.killed_max_hp += unit.max_hp;
            pull.last_ms = pull.last_ms.max(timestamp_ms);
        }
    }

    /// False when the unit already died, which leaves the event out.
    fn engage(&mut self, index: usize, timestamp_ms: i64, damage_taken: i64) -> bool {
        if self.units[index].has_died() {
            return false;
        }

        if self.pull.is_some() && self.pull_has_ended(timestamp_ms) {
            self.close_pull();
        }

        if self.pull.is_none() {
            self.pull_index += 1;
            self.pull = Some(Pull {
                dungeon_id: self.dungeon_id,
                key_level: self.key_level,
                affix_ids: self.affix_ids.clone(),
                encounter_id: self.encounter_id,
                start_ms: timestamp_ms,
                last_ms: timestamp_ms,
                alive: 0,
                npcs: BTreeMap::new(),
                killed_max_hp: 0,
                player_deaths: 0,
            });
        }

        let pull_index = self.pull_index;
        let pull = self.pull.as_mut().expect("a pull was opened above");
        let unit = &mut self.units[index];
        if unit.pull_index != Some(pull_index) {
            unit.pull_index = Some(pull_index);
            pull.alive += 1;
            pull.npcs.entry(unit.npc_id).or_default().0 += 1;
        }

        unit.engaged_ms.get_or_insert(timestamp_ms);
        unit.last_ms = timestamp_ms;
        unit.damage_taken += damage_taken;
        pull.last_ms = timestamp_ms;

        true
    }

    fn pull_has_ended(&self, timestamp_ms: i64) -> bool {
        match &self.pull {
            None => true,
            Some(pull) => pull.alive <= 0 || timestamp_ms - pull.last_ms > PULL_IDLE_TIMEOUT_MS,
        }
    }

    fn close_pull(&mut self) {
        if let Some(pull) = self.pull.take() {
            self.closed_pulls.push(pull);
        }
    }

    fn track_npc(&mut self, npc_id: i64) -> &mut NpcTotals {
        let (dungeon_id, key_level) = (self.dungeon_id, self.key_level);
        let affix_ids = &self.affix_ids;
        self.npcs.entry(npc_id).or_insert_with(|| NpcTotals {
            dungeon_id,
            key_level,
            affix_ids: affix_ids.clone(),
            seen: 0,
            summoned: 0,
            damage_done: 0,
            player_deaths: 0,
            spells: BTreeMap::new(),
        })
    }

    fn spell_counts(&mut self, npc_id: i64, spell_id: i64) -> &mut SpellCounts {
        self.npc_mut(npc_id).spells.entry(spell_id).or_default()
    }
}

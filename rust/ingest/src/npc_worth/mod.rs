//! Port of `NpcWorthFactsCollector`: the NpcWorth facts of one combat log file.

mod observation;

use schemars::JsonSchema;
use serde::Serialize;
use wow_combat_log::guid::Guid;
use wow_combat_log::{AdvancedData, Event, GenericData, PrefixData, SuffixData};

use crate::context::Context;
use crate::defeated::UnitDefeatedFilter;
use crate::reference::Reference;
use crate::timestamp_ms;
use observation::{CLASS_NONE, CLASS_NPC, CLASS_PLAYER_SIDE, Observation};
pub use observation::{NpcWorthObservationRow, PullNpcCounts, PullObservationRow, SpellCounts};

/// `NpcWorthFacts::toArray()`: NPC rows in (run_index, npc_id) order, pull rows in
/// (run_index, pull_index) order.
#[derive(Debug, Serialize, JsonSchema)]
pub struct NpcWorthFacts {
    pub extractor: NpcWorthExtractor,
    pub npc_worth_observations: Vec<NpcWorthObservationRow>,
    pub pull_observations: Vec<PullObservationRow>,
}

#[derive(Debug, Serialize, JsonSchema)]
pub enum NpcWorthExtractor {
    #[serde(rename = "npcworth")]
    NpcWorth,
}

#[derive(Clone, Copy, PartialEq, Eq)]
enum Kind {
    Damage,
    Missed,
    CastStart,
    CastSuccess,
    Interrupt,
    AuraApplied,
    Dispel,
    Heal,
    Summon,
}

/// `SWING_DAMAGE_LANDED` repeats `SWING_DAMAGE` from the target's side and is left out.
fn kind(event_name: &str) -> Option<Kind> {
    Some(match event_name {
        "SPELL_DAMAGE"
        | "SPELL_PERIODIC_DAMAGE"
        | "SPELL_BUILDING_DAMAGE"
        | "RANGE_DAMAGE"
        | "SWING_DAMAGE" => Kind::Damage,
        "SPELL_MISSED" | "SPELL_PERIODIC_MISSED" | "RANGE_MISSED" | "SWING_MISSED" => Kind::Missed,
        "SPELL_CAST_START" => Kind::CastStart,
        "SPELL_CAST_SUCCESS" => Kind::CastSuccess,
        "SPELL_INTERRUPT" => Kind::Interrupt,
        "SPELL_AURA_APPLIED" => Kind::AuraApplied,
        "SPELL_DISPEL" | "SPELL_STOLEN" => Kind::Dispel,
        "SPELL_HEAL" | "SPELL_PERIODIC_HEAL" => Kind::Heal,
        "SPELL_SUMMON" => Kind::Summon,
        _ => return None,
    })
}

/// The parts of a combat event the extraction reads.
struct CombatEvent<'e, 'a> {
    event_name: &'a str,
    timestamp_ms: i64,
    generic_data: &'e GenericData<'a>,
    prefix: &'e PrefixData<'a>,
    suffix: &'e SuffixData<'a>,
    advanced_data: Option<&'e AdvancedData<'a>>,
}

pub struct Collector<'r> {
    reference: &'r Reference,
    defeated: UnitDefeatedFilter<'r>,
    observation: Option<Observation>,
    context_id: Option<u64>,
    context_dungeon_id: Option<i64>,
    run_index: i64,
    npc_rows: Vec<NpcWorthObservationRow>,
    pull_rows: Vec<PullObservationRow>,
}

impl<'r> Collector<'r> {
    pub fn new(reference: &'r Reference) -> Self {
        Collector {
            reference,
            defeated: UnitDefeatedFilter::new(reference),
            observation: None,
            context_id: None,
            context_dungeon_id: None,
            run_index: 0,
            npc_rows: Vec::new(),
            pull_rows: Vec::new(),
        }
    }

    pub fn extract(&mut self, context: &Context, event: &Event<'_>) {
        if matches!(event, Event::ChallengeModeStart(_)) {
            self.finish_observation();
        }

        if self.context_id != Some(context.id) || self.observation.is_none() {
            // A log without CHALLENGE_MODE_START moves between dungeons through ZONE_CHANGE alone
            if self.context_dungeon_id != Some(context.dungeon_id) {
                self.finish_observation();
            }
            self.context_id = Some(context.id);
            self.context_dungeon_id = Some(context.dungeon_id);
            match self.observation.as_mut() {
                None => {
                    self.observation = Some(Observation::new(
                        context.dungeon_id,
                        context.key_level,
                        context.affix_ids.clone(),
                    ));
                }
                Some(observation) => observation.set_context(
                    context.dungeon_id,
                    context.key_level,
                    context.affix_ids.clone(),
                ),
            }
        }

        let observation = self
            .observation
            .as_mut()
            .expect("an observation was opened above");

        match event {
            Event::CombatLogEvent(combat_event) => extract_combat_event(
                observation,
                self.reference,
                &CombatEvent {
                    event_name: combat_event.base.event_name(),
                    timestamp_ms: timestamp_ms(combat_event.base.timestamp()),
                    generic_data: &combat_event.generic_data,
                    prefix: &combat_event.prefix,
                    suffix: &combat_event.suffix,
                    advanced_data: None,
                },
            ),
            Event::AdvancedCombatLogEvent(combat_event) => extract_combat_event(
                observation,
                self.reference,
                &CombatEvent {
                    event_name: combat_event.base.event_name(),
                    timestamp_ms: timestamp_ms(combat_event.base.timestamp()),
                    generic_data: &combat_event.generic_data,
                    prefix: &combat_event.prefix,
                    suffix: &combat_event.suffix,
                    advanced_data: Some(&combat_event.advanced_data),
                },
            ),
            Event::UnitDied(died) | Event::PartyKill(died) | Event::UnitDestroyed(died) => {
                // A unit that dies is classified so a unit first seen dying is still counted as seen
                let dest_guid = died.data.generic_data.dest_guid_raw();
                if dest_guid.starts_with("Player-") {
                    observation.record_player_death(dest_guid, timestamp_ms(died.base.timestamp()));
                } else {
                    observation.classify(dest_guid, died.data.generic_data.dest_flags());
                }
            }
            Event::CombatantInfo(info) => {
                observation
                    .set_party_spec_id(info.data.player_guid.guid(), info.data.current_spec_id);
            }
            Event::EncounterStart(start) => {
                observation.start_encounter(
                    start.data.encounter_id,
                    timestamp_ms(start.base.timestamp()),
                );
            }
            Event::EncounterEnd(end) => {
                if end.data.success == 1 {
                    let npc_ids = self.defeated.encounter_npc_ids(end.data.encounter_id);
                    observation
                        .record_encounter_defeated(npc_ids, timestamp_ms(end.base.timestamp()));
                }
                observation.end_encounter();
            }
            _ => {}
        }

        if let Some(defeated_guid) = self.defeated.defeated_unit_guid(event) {
            observation.record_npc_death(defeated_guid, timestamp_ms(event.base().timestamp()));
        }
    }

    /// The facts of the file, in the canonical form `NpcWorthFacts::toArray()` holds.
    pub fn finish(mut self) -> NpcWorthFacts {
        self.finish_observation();

        NpcWorthFacts {
            extractor: NpcWorthExtractor::NpcWorth,
            npc_worth_observations: self.npc_rows,
            pull_observations: self.pull_rows,
        }
    }

    fn finish_observation(&mut self) {
        if let Some(observation) = self.observation.take() {
            let (npc_rows, pull_rows) = observation.finish(self.run_index);
            self.run_index += 1;
            self.npc_rows.extend(npc_rows);
            self.pull_rows.extend(pull_rows);
        }
    }
}

fn extract_combat_event(
    observation: &mut Observation,
    reference: &Reference,
    event: &CombatEvent<'_, '_>,
) {
    let Some(kind) = kind(event.event_name) else {
        return;
    };

    let source_guid = event.generic_data.source_guid_raw();
    let dest_guid = event.generic_data.dest_guid_raw();
    let source_class = observation.classify(source_guid, event.generic_data.source_flags());

    // A player's summon can carry hostile NPC flags, so it is marked player-side before its flags classify it
    if kind == Kind::Summon {
        observation.record_summon(source_class, dest_guid, event.generic_data.dest_flags());
        return;
    }

    let dest_class = observation.classify(dest_guid, event.generic_data.dest_flags());

    if let Some(advanced_data) = event.advanced_data {
        observation.record_max_hp(advanced_data.info_guid_raw(), advanced_data.max_hp());
    }

    if source_class == CLASS_NONE
        || observation.is_defeated(source_guid)
        || observation.is_defeated(dest_guid)
    {
        return;
    }

    let timestamp_ms = event.timestamp_ms;
    match kind {
        Kind::Damage => {
            if let Some(damage) = event.suffix.damage() {
                // Overkill is -1 for a non-lethal hit and 0 for an exactly lethal one
                observation.record_damage(
                    source_guid,
                    source_class,
                    dest_guid,
                    dest_class,
                    damage.amount - damage.over_kill.max(0) + damage.absorbed,
                    damage.over_kill >= 0,
                    timestamp_ms,
                );
            }
        }
        Kind::Missed => {
            if let SuffixData::Missed(_, missed) = event.suffix
                && matches!(missed.miss_type, Guid::Absorb(_))
            {
                observation.record_damage(
                    source_guid,
                    source_class,
                    dest_guid,
                    dest_class,
                    missed.amount_missed,
                    false,
                    timestamp_ms,
                );
            }
        }
        Kind::CastStart | Kind::CastSuccess => {
            if source_class == CLASS_NPC
                && let Some(range) = event.prefix.range()
                && !reference.blocked_spell_ids.contains(&range.spell_id())
            {
                observation.record_cast(source_guid, range.spell_id(), kind == Kind::CastStart);
            }
        }
        Kind::Interrupt => {
            if source_class == CLASS_PLAYER_SIDE
                && dest_class == CLASS_NPC
                && let Some(extra_spell_id) = extra_spell_id(event.suffix)
            {
                observation.record_interrupt(dest_guid, extra_spell_id);
            }
        }
        Kind::AuraApplied => {
            if source_class == CLASS_NPC
                && dest_guid.starts_with("Player-")
                && let Some(range) = event.prefix.range()
                && let SuffixData::AuraApplied(_, aura) = event.suffix
                && aura.aura_type == "DEBUFF"
            {
                observation.record_debuff_applied(source_guid, dest_guid, range.spell_id());
            }
        }
        Kind::Dispel => {
            if source_class == CLASS_PLAYER_SIDE
                && let Some(extra_spell_id) = extra_spell_id(event.suffix)
            {
                if dest_class == CLASS_NPC {
                    observation.record_purge(dest_guid, extra_spell_id);
                } else if dest_class == CLASS_PLAYER_SIDE {
                    observation.record_dispel(dest_guid, extra_spell_id);
                }
            }
        }
        Kind::Heal => {
            if source_class == CLASS_NPC
                && dest_class == CLASS_NPC
                && let Some(range) = event.prefix.range()
                && let SuffixData::Heal(heal) = event.suffix
            {
                observation.record_healing(
                    source_guid,
                    dest_guid,
                    range.spell_id(),
                    heal.amount - heal.over_healing,
                );
            }
        }
        Kind::Summon => {}
    }
}

/// The extra spell of every suffix that is a PHP `SpellBase`.
fn extra_spell_id(suffix: &SuffixData<'_>) -> Option<i64> {
    match suffix {
        SuffixData::Interrupt(extra) | SuffixData::DispelFailed(extra) => {
            Some(extra.extra_spell_id)
        }
        SuffixData::Dispel(extra)
        | SuffixData::Stolen(extra)
        | SuffixData::AuraBrokenSpell(extra) => Some(extra.extra_spell.extra_spell_id),
        _ => None,
    }
}

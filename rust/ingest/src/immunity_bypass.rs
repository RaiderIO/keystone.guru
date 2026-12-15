//! Port of `ImmunityBypassFactsCollector`: the NPC abilities that land on a player despite an
//! active immunity, in one combat log file.

use std::collections::{HashMap, HashSet, VecDeque};

use schemars::JsonSchema;
use serde::Serialize;
use wow_combat_log::suffix::Aura;
use wow_combat_log::{Creature, Event, Guid, PrefixData, SuffixData};

use crate::reference::{ImmunityDefinition, Reference};
use crate::timestamp_ms;

/// `ImmunityBypassFactsCollector::EPSILON_MS`.
const EPSILON_MS: i64 = 100;

/// `ImmunityBypassFactsCollector::CAST_PROVENANCE_MAX_AGE_MS`.
const CAST_PROVENANCE_MAX_AGE_MS: i64 = 15_000;

/// `ImmunityBypassFactsCollector::CAST_PROVENANCE_MAX_PER_ABILITY`.
const CAST_PROVENANCE_MAX_PER_ABILITY: usize = 8;

/// `ImmunityBypassFacts::toArray()`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct ImmunityBypassFacts {
    pub bypasses: Vec<Bypass>,
    pub extractor: ImmunityBypassExtractor,
}

#[derive(Debug, Serialize, JsonSchema)]
pub enum ImmunityBypassExtractor {
    #[serde(rename = "immunitybypass")]
    ImmunityBypass,
}

/// A (spell, property) pair an NPC ability landed through an immunity with; PHP checks the
/// property is one of its immunity definitions'.
#[derive(Debug, Serialize, JsonSchema)]
pub struct Bypass {
    pub dungeon_id: i64,
    pub npc_id: i64,
    pub property: String,
    pub spell_id: i64,
}

struct Candidate {
    spell_id: i64,
    npc_id: i64,
    dungeon_id: i64,
    ts_ms: i64,
}

struct Window {
    /// Index into `Collector::definitions`.
    definition: usize,
    buff_spell_id: i64,
    applied_at_ms: i64,
    candidates: Vec<Candidate>,
}

/// The remembered resolutions of one caster's ability; `seq` is its position in the
/// oldest-first order.
struct Provenance {
    seq: u64,
    cast_ats: Vec<i64>,
}

pub struct Collector {
    blocked_spell_ids: HashSet<i64>,
    /// The reference's immunity definitions, in its order.
    definitions: Vec<ImmunityDefinition>,
    definitions_by_buff_spell_id: HashMap<i64, usize>,
    /// The open windows per player GUID, in the order PHP's array holds the players.
    active_immunity_windows: Vec<(String, Vec<Window>)>,
    recent_npc_cast_successes: HashMap<String, Provenance>,
    /// PHP's oldest-first key order of `recentNpcCastSuccesses`; an entry whose `seq` differs from
    /// the map's is a stale position of a key that was touched again.
    provenance_order: VecDeque<(u64, String)>,
    next_seq: u64,
    bypasses: Vec<Bypass>,
    bypass_keys: HashSet<(i64, String)>,
}

impl Collector {
    pub fn new(reference: &Reference) -> Self {
        let mut definitions_by_buff_spell_id = HashMap::new();
        for (index, definition) in reference.immunity_definitions.iter().enumerate() {
            for &buff_spell_id in &definition.buff_spell_ids {
                definitions_by_buff_spell_id.insert(buff_spell_id, index);
            }
        }

        Collector {
            blocked_spell_ids: reference.blocked_spell_ids.clone(),
            definitions: reference.immunity_definitions.clone(),
            definitions_by_buff_spell_id,
            active_immunity_windows: Vec::new(),
            recent_npc_cast_successes: HashMap::new(),
            provenance_order: VecDeque::new(),
            next_seq: 0,
            bypasses: Vec::new(),
            bypass_keys: HashSet::new(),
        }
    }

    pub fn extract(&mut self, dungeon_id: i64, event: &Event<'_>) -> Result<(), String> {
        let (base, generic_data, prefix, suffix) = match event {
            Event::ChallengeModeStart(_) | Event::ChallengeModeEnd(_) | Event::ZoneChange(_) => {
                self.close_all_immunity_windows();

                return Ok(());
            }
            Event::CombatLogEvent(combat_event) => (
                &combat_event.base,
                &combat_event.generic_data,
                &combat_event.prefix,
                &combat_event.suffix,
            ),
            Event::AdvancedCombatLogEvent(combat_event) => (
                &combat_event.base,
                &combat_event.generic_data,
                &combat_event.prefix,
                &combat_event.suffix,
            ),
            _ => return Ok(()),
        };

        let Some(range) = prefix.range() else {
            return Ok(());
        };
        let timestamp_ms = timestamp_ms(base.timestamp());

        if matches!(suffix, SuffixData::CastSuccess) {
            if Guid::is_creature_guid_string(generic_data.source_guid_raw())
                && let Some(Guid::Creature(creature)) =
                    generic_data.source_guid().map_err(to_string)?
                && is_npc_creature(&creature)
            {
                self.remember_npc_cast_success(creature.guid(), range.spell_id(), timestamp_ms);
            }

            return Ok(());
        }

        let dest_guid_raw = generic_data.dest_guid_raw();
        if !Guid::is_player_guid_string(dest_guid_raw) {
            return Ok(());
        }

        if let SuffixData::AuraApplied(_, aura) = suffix
            && aura.aura_type == Aura::AURA_TYPE_BUFF
        {
            self.open_immunity_window(dest_guid_raw, range.spell_id(), timestamp_ms);

            return Ok(());
        }

        if let SuffixData::AuraRemoved(_, aura) = suffix
            && aura.aura_type == Aura::AURA_TYPE_BUFF
        {
            self.close_immunity_window(dest_guid_raw, range.spell_id(), timestamp_ms);

            return Ok(());
        }

        if self.active_immunity_windows.is_empty() {
            return Ok(());
        }

        if !Guid::is_creature_guid_string(generic_data.source_guid_raw()) {
            return Ok(());
        }

        let Some(Guid::Creature(creature)) = generic_data.source_guid().map_err(to_string)? else {
            return Ok(());
        };
        if !is_npc_creature(&creature) {
            return Ok(());
        }

        match suffix {
            SuffixData::Damage(_, damage) => {
                // A damage over time effect that was already ticking is not a property of the
                // ability; one applied inside the window is caught as a harmful aura instead
                if matches!(prefix, PrefixData::SpellPeriodic(_)) || damage.amount <= 0 {
                    return Ok(());
                }

                self.record_bypass_candidates(
                    dest_guid_raw,
                    range.spell_id(),
                    &creature,
                    damage.school,
                    true,
                    dungeon_id,
                    timestamp_ms,
                );
            }
            SuffixData::AuraApplied(_, aura) if aura.aura_type == Aura::AURA_TYPE_DEBUFF => {
                self.record_bypass_candidates(
                    dest_guid_raw,
                    range.spell_id(),
                    &creature,
                    range.spell_school_mask(),
                    false,
                    dungeon_id,
                    timestamp_ms,
                );
            }
            _ => {}
        }

        Ok(())
    }

    pub fn finish(mut self) -> ImmunityBypassFacts {
        self.close_all_immunity_windows();

        ImmunityBypassFacts {
            bypasses: self.bypasses,
            extractor: ImmunityBypassExtractor::ImmunityBypass,
        }
    }

    fn windows_index(&self, player_guid: &str) -> Option<usize> {
        self.active_immunity_windows
            .iter()
            .position(|(guid, _)| guid == player_guid)
    }

    fn open_immunity_window(&mut self, player_guid: &str, buff_spell_id: i64, timestamp_ms: i64) {
        let Some(&definition) = self.definitions_by_buff_spell_id.get(&buff_spell_id) else {
            return;
        };

        let index = self.windows_index(player_guid);
        let windows = match index {
            Some(index) => std::mem::take(&mut self.active_immunity_windows[index].1),
            None => Vec::new(),
        };

        // A re-application replaces the previous window of the same immunity, whose removal
        // was never logged
        let mut kept = Vec::with_capacity(windows.len() + 1);
        for window in windows {
            if window.buff_spell_id == buff_spell_id {
                self.flush_window_candidates(&window, None);
            } else {
                kept.push(window);
            }
        }
        kept.push(Window {
            definition,
            buff_spell_id,
            applied_at_ms: timestamp_ms,
            candidates: Vec::new(),
        });

        match index {
            Some(index) => self.active_immunity_windows[index].1 = kept,
            None => self
                .active_immunity_windows
                .push((player_guid.to_string(), kept)),
        }
    }

    fn close_immunity_window(&mut self, player_guid: &str, buff_spell_id: i64, timestamp_ms: i64) {
        if !self
            .definitions_by_buff_spell_id
            .contains_key(&buff_spell_id)
        {
            return;
        }

        let Some(index) = self.windows_index(player_guid) else {
            return;
        };

        let windows = std::mem::take(&mut self.active_immunity_windows[index].1);
        let mut kept = Vec::with_capacity(windows.len());
        for window in windows {
            if window.buff_spell_id == buff_spell_id {
                self.flush_window_candidates(&window, Some(timestamp_ms));
            } else {
                kept.push(window);
            }
        }

        self.store_windows(index, kept);
    }

    fn close_all_immunity_windows(&mut self) {
        let players = std::mem::take(&mut self.active_immunity_windows);
        for (_, windows) in &players {
            for window in windows {
                self.flush_window_candidates(window, None);
            }
        }
    }

    #[allow(clippy::too_many_arguments)]
    fn record_bypass_candidates(
        &mut self,
        player_guid: &str,
        spell_id: i64,
        source: &Creature<'_>,
        school_mask: i64,
        is_damage: bool,
        dungeon_id: i64,
        timestamp_ms: i64,
    ) {
        let Some(index) = self.windows_index(player_guid) else {
            return;
        };

        let resolved_ats_ms =
            self.recent_npc_cast_successes_for(source.guid(), spell_id, timestamp_ms);

        let windows = std::mem::take(&mut self.active_immunity_windows[index].1);
        let mut kept = Vec::with_capacity(windows.len());
        for mut window in windows {
            let definition = &self.definitions[window.definition];
            let window_age_ms = timestamp_ms - window.applied_at_ms;

            // The definition's duration is a hard ceiling; the expiry it implies is exact, so
            // the trailing epsilon applies as for a logged removal
            if window_age_ms > definition.max_duration_ms {
                let expired_at_ms = window.applied_at_ms + definition.max_duration_ms;
                self.flush_window_candidates(&window, Some(expired_at_ms));

                continue;
            }

            let qualifies = window_age_ms >= EPSILON_MS
                && !resolved_ats_ms
                    .iter()
                    .any(|resolved_at_ms| resolved_at_ms - window.applied_at_ms < -EPSILON_MS)
                && (if is_damage {
                    definition.blocks_damage
                } else {
                    definition.blocks_harmful_auras
                })
                && school_mask & definition.protected_schools_mask != 0;

            if qualifies {
                window.candidates.push(Candidate {
                    spell_id,
                    npc_id: source.id(),
                    dungeon_id,
                    ts_ms: timestamp_ms,
                });
            }
            kept.push(window);
        }

        self.store_windows(index, kept);
    }

    fn store_windows(&mut self, index: usize, windows: Vec<Window>) {
        if windows.is_empty() {
            self.active_immunity_windows.remove(index);
        } else {
            self.active_immunity_windows[index].1 = windows;
        }
    }

    fn flush_window_candidates(&mut self, window: &Window, removed_at_ms: Option<i64>) {
        let property = self.definitions[window.definition].property.clone();

        for candidate in &window.candidates {
            if let Some(removed_at_ms) = removed_at_ms
                && removed_at_ms - candidate.ts_ms < EPSILON_MS
            {
                continue;
            }

            if self.blocked_spell_ids.contains(&candidate.spell_id) {
                continue;
            }

            if self
                .bypass_keys
                .insert((candidate.spell_id, property.clone()))
            {
                self.bypasses.push(Bypass {
                    dungeon_id: candidate.dungeon_id,
                    npc_id: candidate.npc_id,
                    property: property.clone(),
                    spell_id: candidate.spell_id,
                });
            }
        }
    }

    fn remember_npc_cast_success(&mut self, caster_guid: &str, spell_id: i64, timestamp_ms: i64) {
        let key = format!("{caster_guid}-{spell_id}");
        let seq = self.next_seq;
        self.next_seq += 1;

        let provenance = self
            .recent_npc_cast_successes
            .entry(key.clone())
            .or_insert_with(|| Provenance {
                seq,
                cast_ats: Vec::new(),
            });
        provenance.seq = seq;
        provenance.cast_ats.push(timestamp_ms);
        if provenance.cast_ats.len() > CAST_PROVENANCE_MAX_PER_ABILITY {
            let excess = provenance.cast_ats.len() - CAST_PROVENANCE_MAX_PER_ABILITY;
            provenance.cast_ats.drain(..excess);
        }
        self.provenance_order.push_back((seq, key));

        self.expire_provenance(timestamp_ms);
    }

    /// Drops every key whose newest resolution is too old, from the front of the oldest-first
    /// order, stopping at the first key that is still live.
    fn expire_provenance(&mut self, timestamp_ms: i64) {
        let cutoff_ms = timestamp_ms - CAST_PROVENANCE_MAX_AGE_MS;

        while let Some((seq, key)) = self.provenance_order.front() {
            match self.recent_npc_cast_successes.get(key) {
                Some(provenance) if provenance.seq == *seq => {
                    if provenance
                        .cast_ats
                        .last()
                        .is_some_and(|&newest_ms| newest_ms >= cutoff_ms)
                    {
                        break;
                    }

                    self.recent_npc_cast_successes.remove(key);
                }
                _ => {}
            }
            self.provenance_order.pop_front();
        }
    }

    fn recent_npc_cast_successes_for(
        &self,
        caster_guid: &str,
        spell_id: i64,
        timestamp_ms: i64,
    ) -> Vec<i64> {
        self.recent_npc_cast_successes
            .get(&format!("{caster_guid}-{spell_id}"))
            .map(|provenance| {
                provenance
                    .cast_ats
                    .iter()
                    .copied()
                    .filter(|cast_at_ms| {
                        let age_ms = timestamp_ms - cast_at_ms;
                        (0..=CAST_PROVENANCE_MAX_AGE_MS).contains(&age_ms)
                    })
                    .collect()
            })
            .unwrap_or_default()
    }
}

/// An actual creature: not a pet, vehicle, game object or player.
fn is_npc_creature(creature: &Creature<'_>) -> bool {
    creature.unit_type() == Creature::CREATURE_UNIT_TYPE_CREATURE
}

fn to_string(error: impl std::fmt::Display) -> String {
    error.to_string()
}

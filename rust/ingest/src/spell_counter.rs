//! Port of `SpellCounterFactsCollector`: the SpellCounter candidates of one combat log file. The
//! spell catalog's vetoes are applied in PHP, by `SpellCounterFactsPersister`.

use std::collections::{HashMap, HashSet, VecDeque};

use schemars::JsonSchema;
use serde::Serialize;
use wow_combat_log::{Creature, Event, Guid, SuffixData};

use crate::reference::Reference;
use crate::timestamp_ms;

/// The `SpellProperty` of a counter: one per definition.
#[derive(Debug, Clone, Copy, PartialEq, Eq, Serialize, JsonSchema)]
#[serde(rename_all = "snake_case")]
pub enum CounterProperty {
    CounterVanish,
    CounterShadowmeld,
    CounterFeignDeath,
    CounterInvisibility,
    CounterCloakOfShadows,
}

/// `SpellCounterFacts::toArray()`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct SpellCounterFacts {
    pub candidates: Vec<SpellCounterCandidate>,
    pub extractor: SpellCounterExtractor,
}

#[derive(Debug, Serialize, JsonSchema)]
pub enum SpellCounterExtractor {
    #[serde(rename = "spellcounter")]
    SpellCounter,
}

/// Signature A attributes a removal to the NPC's cast, signature B to the debuff itself.
#[derive(Debug, Serialize, JsonSchema)]
pub enum Signature {
    A,
    B,
}

/// One candidate, by `kind`; see `SpellCounterFacts`. A `later_counter`'s `removal` is the index
/// of an earlier `removal` candidate, which PHP checks.
#[derive(Debug, Serialize, JsonSchema)]
#[serde(tag = "kind", rename_all = "snake_case")]
pub enum SpellCounterCandidate {
    Removal {
        attributed_spell_id: i64,
        blocked: bool,
        dungeon_id: i64,
        lifetime_ms: i64,
        npc_id: Option<i64>,
        properties: Vec<CounterProperty>,
        removed_spell_id: i64,
        signature: Signature,
        ts: i64,
    },
    LaterCounter {
        dungeon_id: i64,
        property: CounterProperty,
        removal: usize,
        ts: i64,
    },
    AbandonedCast {
        debuff_spell_ids: Vec<i64>,
        dungeon_id: i64,
        npc_id: i64,
        property: CounterProperty,
        spell_id: i64,
    },
}

#[derive(Debug, PartialEq, Serialize)]
pub struct Definition {
    pub drops_threat: bool,
    pub property: CounterProperty,
    pub trigger_aura_spell_ids: &'static [i64],
    pub trigger_cast_spell_ids: &'static [i64],
}

/// `SpellCounterFactsCollector::definitions()`, in its order; `tests/fixtures/spellcounter_definitions.json`
/// pins both.
pub const DEFINITIONS: &[Definition] = &[
    Definition {
        drops_threat: true,
        property: CounterProperty::CounterVanish,
        trigger_aura_spell_ids: &[],
        trigger_cast_spell_ids: &[1856],
    },
    Definition {
        drops_threat: true,
        property: CounterProperty::CounterShadowmeld,
        trigger_aura_spell_ids: &[],
        trigger_cast_spell_ids: &[58984],
    },
    Definition {
        drops_threat: true,
        property: CounterProperty::CounterFeignDeath,
        trigger_aura_spell_ids: &[],
        trigger_cast_spell_ids: &[5384],
    },
    Definition {
        drops_threat: true,
        property: CounterProperty::CounterInvisibility,
        trigger_aura_spell_ids: &[32612, 110960],
        trigger_cast_spell_ids: &[110959, 110960],
    },
    Definition {
        drops_threat: false,
        property: CounterProperty::CounterCloakOfShadows,
        trigger_aura_spell_ids: &[31224],
        trigger_cast_spell_ids: &[31224],
    },
];

const EPSILON_MS: i64 = 100;
const CAST_START_LINK_WINDOW_MS: i64 = 500;
const C_SUPERSEDE_WINDOW_MS: i64 = 3000;
const PENDING_CAST_MAX_AGE_MS: i64 = 15000;
const ACTIVE_DEBUFF_MAX_AGE_MS: i64 = 300000;
const REMOVAL_CANDIDATE_MAX_AGE_MS: i64 = 5000;

const AURA_TYPE_DEBUFF: &str = "DEBUFF";

struct ActiveDebuff {
    applied_at: i64,
    npc_id: Option<i64>,
    linked_npc_cast_spell_id: Option<i64>,
}

struct NpcCastStart {
    ts: i64,
    npc_id: i64,
    spell_id: i64,
    spell_name: String,
}

struct PendingCast {
    spell_id: i64,
    npc_id: i64,
    started_at: i64,
    debuff_spell_ids: Vec<i64>,
}

struct CounterCast {
    ts: i64,
    player_guid: String,
    definition: usize,
}

struct DebuffRemoval {
    ts: i64,
    player_guid: String,
    candidate: usize,
}

pub struct Collector {
    blocked_spell_ids: HashSet<i64>,
    /// Trigger cast spell id => definition index.
    definitions_by_trigger_spell_id: HashMap<i64, usize>,
    /// Trigger player buff aura spell id => definition index.
    definitions_by_trigger_aura_spell_id: HashMap<i64, usize>,
    active_debuffs: HashMap<(String, i64), ActiveDebuff>,
    recent_npc_cast_starts: VecDeque<NpcCastStart>,
    pending_npc_casts: HashMap<String, PendingCast>,
    recent_counter_casts: VecDeque<CounterCast>,
    recent_debuff_removals: VecDeque<DebuffRemoval>,
    candidates: Vec<SpellCounterCandidate>,
}

impl Collector {
    pub fn new(reference: &Reference) -> Self {
        let mut definitions_by_trigger_spell_id = HashMap::new();
        let mut definitions_by_trigger_aura_spell_id = HashMap::new();
        for (index, definition) in DEFINITIONS.iter().enumerate() {
            for &spell_id in definition.trigger_cast_spell_ids {
                definitions_by_trigger_spell_id.insert(spell_id, index);
            }
            for &spell_id in definition.trigger_aura_spell_ids {
                definitions_by_trigger_aura_spell_id.insert(spell_id, index);
            }
        }

        Collector {
            blocked_spell_ids: reference.blocked_spell_ids.clone(),
            definitions_by_trigger_spell_id,
            definitions_by_trigger_aura_spell_id,
            active_debuffs: HashMap::new(),
            recent_npc_cast_starts: VecDeque::new(),
            pending_npc_casts: HashMap::new(),
            recent_counter_casts: VecDeque::new(),
            recent_debuff_removals: VecDeque::new(),
            candidates: Vec::new(),
        }
    }

    pub fn extract(&mut self, dungeon_id: i64, event: &Event<'_>) -> Result<(), String> {
        let (base, generic_data, prefix, suffix) = match event {
            // A new run invalidates every in-flight correlation
            Event::ChallengeModeStart(_) | Event::ChallengeModeEnd(_) | Event::ZoneChange(_) => {
                self.reset_correlation_state();

                return Ok(());
            }
            // A dead caster explains its abandoned cast
            Event::UnitDied(died) | Event::UnitDestroyed(died) | Event::PartyKill(died) => {
                if let Some(guid) = died.data.generic_data.dest_guid().map_err(to_string)? {
                    self.pending_npc_casts.remove(guid.guid());
                }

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
        let spell_id = range.spell_id();

        match suffix {
            SuffixData::CastStart => {
                if let Some(Guid::Creature(creature)) =
                    generic_data.source_guid().map_err(to_string)?
                    && is_npc_creature(&creature)
                {
                    let timestamp = timestamp_ms(base.timestamp());
                    self.handle_npc_cast_start(
                        dungeon_id,
                        creature.guid(),
                        creature.id(),
                        spell_id,
                        range.spell_name(),
                        timestamp,
                    );
                }
            }
            SuffixData::CastSuccess => match generic_data.source_guid().map_err(to_string)? {
                Some(Guid::Player(player_guid)) => {
                    let timestamp = timestamp_ms(base.timestamp());
                    let definition = self.definitions_by_trigger_spell_id.get(&spell_id).copied();
                    self.handle_counter_trigger(dungeon_id, definition, player_guid, timestamp);
                }
                guid => {
                    // The cast resolved - it needs no further explanation
                    if let Some(caster_guid) = npc_creature_guid(&guid) {
                        self.pending_npc_casts.remove(caster_guid);
                    }
                }
            },
            SuffixData::CastFailed(_) => {
                if let Some(caster_guid) =
                    npc_creature_guid(&generic_data.source_guid().map_err(to_string)?)
                {
                    self.pending_npc_casts.remove(caster_guid);
                }
            }
            SuffixData::Interrupt(_) => {
                // The interrupted caster is the destination of a SPELL_INTERRUPT
                if let Some(caster_guid) =
                    npc_creature_guid(&generic_data.dest_guid().map_err(to_string)?)
                {
                    self.pending_npc_casts.remove(caster_guid);
                }
            }
            SuffixData::AuraApplied(_, aura) => {
                if aura.aura_type == AURA_TYPE_DEBUFF {
                    let source_guid = generic_data.source_guid().map_err(to_string)?;
                    let dest_guid = generic_data.dest_guid().map_err(to_string)?;
                    let timestamp = timestamp_ms(base.timestamp());
                    self.handle_debuff_applied(
                        &source_guid,
                        &dest_guid,
                        spell_id,
                        range.spell_name(),
                        timestamp,
                    );
                } else if let Some(Guid::Player(player_guid)) =
                    generic_data.dest_guid().map_err(to_string)?
                {
                    let timestamp = timestamp_ms(base.timestamp());
                    let definition = self
                        .definitions_by_trigger_aura_spell_id
                        .get(&spell_id)
                        .copied();
                    self.handle_counter_trigger(dungeon_id, definition, player_guid, timestamp);
                }
            }
            SuffixData::AuraRemoved(_, aura) => {
                if aura.aura_type == AURA_TYPE_DEBUFF
                    && let Some(Guid::Player(player_guid)) =
                        generic_data.dest_guid().map_err(to_string)?
                {
                    let timestamp = timestamp_ms(base.timestamp());
                    self.handle_debuff_removed(dungeon_id, player_guid, spell_id, timestamp);
                }
            }
            SuffixData::AuraRefresh(aura) => {
                // A refresh restarts the debuff's duration
                if aura.aura_type == AURA_TYPE_DEBUFF
                    && let Some(Guid::Player(player_guid)) =
                        generic_data.dest_guid().map_err(to_string)?
                {
                    let timestamp = timestamp_ms(base.timestamp());
                    if let Some(active_debuff) = self
                        .active_debuffs
                        .get_mut(&(player_guid.to_string(), spell_id))
                    {
                        active_debuff.applied_at = timestamp;
                    }
                }
            }
            _ => {}
        }

        Ok(())
    }

    pub fn finish(self) -> SpellCounterFacts {
        SpellCounterFacts {
            candidates: self.candidates,
            extractor: SpellCounterExtractor::SpellCounter,
        }
    }

    /// Signature C: resolve the previous, unresolved cast of this caster before recording the new
    /// one.
    fn handle_npc_cast_start(
        &mut self,
        dungeon_id: i64,
        caster_guid: &str,
        caster_npc_id: i64,
        spell_id: i64,
        spell_name: &str,
        timestamp: i64,
    ) {
        if let Some(pending_cast) = self.pending_npc_casts.remove(caster_guid) {
            self.resolve_abandoned_cast(dungeon_id, &pending_cast, timestamp);
        }

        self.pending_npc_casts.insert(
            caster_guid.to_string(),
            PendingCast {
                spell_id,
                npc_id: caster_npc_id,
                started_at: timestamp,
                debuff_spell_ids: Vec::new(),
            },
        );
        self.pending_npc_casts.retain(|_, pending_cast| {
            timestamp - pending_cast.started_at <= PENDING_CAST_MAX_AGE_MS
        });

        self.recent_npc_cast_starts.push_back(NpcCastStart {
            ts: timestamp,
            npc_id: caster_npc_id,
            spell_id,
            spell_name: spell_name.to_string(),
        });
        while self
            .recent_npc_cast_starts
            .front()
            .is_some_and(|cast_start| timestamp - cast_start.ts > CAST_START_LINK_WINDOW_MS)
        {
            self.recent_npc_cast_starts.pop_front();
        }
    }

    fn resolve_abandoned_cast(
        &mut self,
        dungeon_id: i64,
        pending_cast: &PendingCast,
        timestamp: i64,
    ) {
        if timestamp - pending_cast.started_at > PENDING_CAST_MAX_AGE_MS {
            return;
        }

        let found = self.recent_counter_casts.iter().rev().find(|counter_cast| {
            // A counter that does not drop threat gives the NPC no reason to give up on its cast
            let supersede_gap_ms = timestamp - counter_cast.ts;
            DEFINITIONS[counter_cast.definition].drops_threat
                && counter_cast.ts - pending_cast.started_at >= -EPSILON_MS
                && (0..=C_SUPERSEDE_WINDOW_MS).contains(&supersede_gap_ms)
        });
        if let Some(counter_cast) = found
            && !self.blocked_spell_ids.contains(&pending_cast.spell_id)
        {
            // The loss-of-control debuffs among these veto it in PHP
            self.candidates.push(SpellCounterCandidate::AbandonedCast {
                debuff_spell_ids: pending_cast.debuff_spell_ids.clone(),
                dungeon_id,
                npc_id: pending_cast.npc_id,
                property: DEFINITIONS[counter_cast.definition].property,
                spell_id: pending_cast.spell_id,
            });
        }
    }

    /// A counter trigger closes the backward half of the two-sided window: every debuff removal
    /// seen just before it is a candidate again, for this counter.
    fn handle_counter_trigger(
        &mut self,
        dungeon_id: i64,
        definition: Option<usize>,
        player_guid: &str,
        timestamp: i64,
    ) {
        let Some(definition) = definition else {
            return;
        };

        self.recent_counter_casts.push_back(CounterCast {
            ts: timestamp,
            player_guid: player_guid.to_string(),
            definition,
        });
        while self
            .recent_counter_casts
            .front()
            .is_some_and(|counter_cast| timestamp - counter_cast.ts > C_SUPERSEDE_WINDOW_MS)
        {
            self.recent_counter_casts.pop_front();
        }

        for removal in &self.recent_debuff_removals {
            if removal.player_guid == player_guid && (timestamp - removal.ts).abs() <= EPSILON_MS {
                self.candidates.push(SpellCounterCandidate::LaterCounter {
                    dungeon_id,
                    property: DEFINITIONS[definition].property,
                    removal: removal.candidate,
                    ts: timestamp,
                });
            }
        }
    }

    fn handle_debuff_applied(
        &mut self,
        source_guid: &Option<Guid<'_>>,
        dest_guid: &Option<Guid<'_>>,
        spell_id: i64,
        spell_name: &str,
        timestamp: i64,
    ) {
        // A debuff landing on an NPC mid-cast may explain it abandoning that cast, if its mechanic
        // is loss of control
        if let Some(dest_npc_guid) = npc_creature_guid(dest_guid) {
            if let Some(pending_cast) = self.pending_npc_casts.get_mut(dest_npc_guid)
                && !pending_cast.debuff_spell_ids.contains(&spell_id)
            {
                pending_cast.debuff_spell_ids.push(spell_id);
            }

            return;
        }

        let Some(Guid::Player(player_guid)) = dest_guid else {
            return;
        };

        // Only NPC-inflicted debuffs are interesting - a nil source is how targeting debuffs are
        // logged
        if source_guid.is_some() && npc_creature_guid(source_guid).is_none() {
            return;
        }

        let linked_npc_cast = if source_guid.is_none() {
            self.find_linked_npc_cast(spell_name, timestamp)
        } else {
            None
        };
        let npc_id = match source_guid {
            Some(Guid::Creature(creature)) => Some(creature.id()),
            _ => linked_npc_cast.map(|(_, npc_id)| npc_id),
        };

        self.active_debuffs.insert(
            (player_guid.to_string(), spell_id),
            ActiveDebuff {
                applied_at: timestamp,
                npc_id,
                linked_npc_cast_spell_id: linked_npc_cast.map(|(spell_id, _)| spell_id),
            },
        );
        self.active_debuffs
            .retain(|_, debuff| timestamp - debuff.applied_at <= ACTIVE_DEBUFF_MAX_AGE_MS);
    }

    fn handle_debuff_removed(
        &mut self,
        dungeon_id: i64,
        player_guid: &str,
        spell_id: i64,
        timestamp: i64,
    ) {
        let Some(active_debuff) = self
            .active_debuffs
            .remove(&(player_guid.to_string(), spell_id))
        else {
            return;
        };

        let properties: Vec<CounterProperty> = self
            .recent_counter_casts
            .iter()
            .rev()
            .filter(|counter_cast| {
                counter_cast.player_guid == player_guid
                    && (timestamp - counter_cast.ts).abs() <= EPSILON_MS
            })
            .map(|counter_cast| DEFINITIONS[counter_cast.definition].property)
            .collect();

        // Signature A attributes the fact to the NPC's cast, signature B to the debuff itself
        let attributed_spell_id = active_debuff.linked_npc_cast_spell_id.unwrap_or(spell_id);
        self.candidates.push(SpellCounterCandidate::Removal {
            attributed_spell_id,
            blocked: self.blocked_spell_ids.contains(&attributed_spell_id),
            dungeon_id,
            lifetime_ms: timestamp - active_debuff.applied_at,
            npc_id: active_debuff.npc_id,
            properties,
            removed_spell_id: spell_id,
            signature: if active_debuff.linked_npc_cast_spell_id.is_none() {
                Signature::B
            } else {
                Signature::A
            },
            ts: timestamp,
        });

        self.recent_debuff_removals.push_back(DebuffRemoval {
            ts: timestamp,
            player_guid: player_guid.to_string(),
            candidate: self.candidates.len() - 1,
        });
        while self
            .recent_debuff_removals
            .front()
            .is_some_and(|removal| timestamp - removal.ts > REMOVAL_CANDIDATE_MAX_AGE_MS)
        {
            self.recent_debuff_removals.pop_front();
        }
    }

    /// A targeting debuff is logged with a nil source guid - it is linked back to the NPC cast
    /// that applied it by temporal adjacency, preferring an exact spell name match. Returns the
    /// cast's spell id and NPC id.
    fn find_linked_npc_cast(&self, spell_name: &str, timestamp: i64) -> Option<(i64, i64)> {
        let mut fallback = None;
        for cast_start in self.recent_npc_cast_starts.iter().rev() {
            if (timestamp - cast_start.ts).abs() > CAST_START_LINK_WINDOW_MS {
                continue;
            }

            if cast_start.spell_name == spell_name {
                return Some((cast_start.spell_id, cast_start.npc_id));
            }

            fallback = fallback.or(Some((cast_start.spell_id, cast_start.npc_id)));
        }

        fallback
    }

    fn reset_correlation_state(&mut self) {
        self.active_debuffs.clear();
        self.recent_npc_cast_starts.clear();
        self.pending_npc_casts.clear();
        self.recent_counter_casts.clear();
        self.recent_debuff_removals.clear();
    }
}

/// An actual creature - not a pet, vehicle or game object.
fn is_npc_creature(creature: &Creature<'_>) -> bool {
    creature.unit_type() == Creature::CREATURE_UNIT_TYPE_CREATURE
}

/// The GUID string of an actual creature.
fn npc_creature_guid<'a>(guid: &Option<Guid<'a>>) -> Option<&'a str> {
    match guid {
        Some(Guid::Creature(creature)) if is_npc_creature(creature) => Some(creature.guid()),
        _ => None,
    }
}

fn to_string(error: impl std::fmt::Display) -> String {
    error.to_string()
}

#[cfg(test)]
mod tests {
    use super::DEFINITIONS;

    #[test]
    fn definitions_match_the_php_definitions() {
        let fixture: serde_json::Value = serde_json::from_str(include_str!(
            "../tests/fixtures/spellcounter_definitions.json"
        ))
        .unwrap();

        assert_eq!(fixture, serde_json::to_value(DEFINITIONS).unwrap());
    }
}

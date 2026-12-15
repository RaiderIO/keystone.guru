//! Port of `SpellDataFactsCollector`: the SpellData facts of one combat log file.

use std::collections::{HashMap, HashSet};

use schemars::JsonSchema;
use serde::Serialize;
use wow_combat_log::suffix::Aura;
use wow_combat_log::{Creature, Event, Guid, PrefixData, SuffixData};

use crate::reference::Reference;

/// `SpellDataFacts::toArray()`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct SpellDataFacts {
    pub extractor: SpellDataExtractor,
    pub npc_spell_candidates: Vec<NpcSpellCandidate>,
    pub schools_mask_repairs: Vec<SchoolsMaskRepair>,
    pub spell_dungeon_candidates: Vec<SpellDungeonCandidate>,
    pub spell_properties: Vec<SpellPropertyRow>,
    pub spells: Vec<SpellRow>,
}

#[derive(Debug, Serialize, JsonSchema)]
pub enum SpellDataExtractor {
    #[serde(rename = "spelldata")]
    SpellData,
}

#[derive(Debug, Serialize, JsonSchema)]
pub struct SpellRow {
    pub name: String,
    pub schools_mask: i64,
    pub spell_id: i64,
}

#[derive(Debug, Serialize, JsonSchema)]
pub struct SchoolsMaskRepair {
    pub schools_mask: i64,
    pub spell_id: i64,
}

#[derive(Debug, Serialize, JsonSchema)]
pub struct SpellDungeonCandidate {
    pub dungeon_id: i64,
    pub spell_id: i64,
}

#[derive(Debug, Serialize, JsonSchema)]
pub struct NpcSpellCandidate {
    pub dungeon_id: i64,
    pub npc_id: i64,
    pub spell_id: i64,
}

/// A `SpellProperty` value; PHP checks it is a case of that enum.
#[derive(Debug, Serialize, JsonSchema)]
pub struct SpellPropertyRow {
    pub property: &'static str,
    pub spell_id: i64,
}

pub struct Collector {
    blocked_spell_ids: HashSet<i64>,
    /// NPC ids a SUMMON named in this file so far.
    summoned_npc_ids: HashSet<i64>,
    spells: Vec<SpellRow>,
    spell_ids: HashSet<i64>,
    schools_mask_repairs: Vec<SchoolsMaskRepair>,
    repaired_spell_ids: HashSet<i64>,
    spell_dungeon_candidates: Vec<SpellDungeonCandidate>,
    spell_dungeon_keys: HashSet<(i64, i64)>,
    npc_spell_candidates: Vec<NpcSpellCandidate>,
    npc_spell_keys: HashSet<(i64, i64)>,
    spell_properties: Vec<SpellPropertyRow>,
    spell_property_keys: HashMap<i64, HashSet<&'static str>>,
}

impl Collector {
    pub fn new(reference: &Reference) -> Self {
        Collector {
            blocked_spell_ids: reference.blocked_spell_ids.clone(),
            summoned_npc_ids: HashSet::new(),
            spells: Vec::new(),
            spell_ids: HashSet::new(),
            schools_mask_repairs: Vec::new(),
            repaired_spell_ids: HashSet::new(),
            spell_dungeon_candidates: Vec::new(),
            spell_dungeon_keys: HashSet::new(),
            npc_spell_candidates: Vec::new(),
            npc_spell_keys: HashSet::new(),
            spell_properties: Vec::new(),
            spell_property_keys: HashMap::new(),
        }
    }

    pub fn extract(&mut self, dungeon_id: i64, event: &Event<'_>) -> Result<(), String> {
        let (generic_data, prefix, suffix) = match event {
            Event::CombatLogEvent(combat_event) => (
                &combat_event.generic_data,
                &combat_event.prefix,
                &combat_event.suffix,
            ),
            Event::AdvancedCombatLogEvent(combat_event) => (
                &combat_event.generic_data,
                &combat_event.prefix,
                &combat_event.suffix,
            ),
            _ => return Ok(()),
        };

        let spell = match prefix {
            PrefixData::Spell(spell)
            | PrefixData::SpellPeriodic(spell)
            | PrefixData::SpellBuilding(spell) => spell,
            _ => return Ok(()),
        };

        if matches!(suffix, SuffixData::Summon) {
            if let Some(Guid::Creature(creature)) = generic_data.dest_guid().map_err(to_string)? {
                self.summoned_npc_ids.insert(creature.id());
            }

            return Ok(());
        }

        if self.blocked_spell_ids.contains(&spell.spell_id()) {
            return Ok(());
        }

        let is_interrupt = matches!(suffix, SuffixData::Interrupt(_));

        // Most Spell-prefixed lines are player-sourced, and only a creature GUID string can make the
        // source an NPC
        let mut source_guid = None;
        let mut source_npc_id = None;
        if Guid::is_creature_guid_string(generic_data.source_guid_raw()) {
            source_guid = Some(generic_data.source_guid().map_err(to_string)?);
            if let Some(Some(Guid::Creature(creature))) = &source_guid {
                source_npc_id = real_creature_id(creature);
            }
        }

        let mut dest_guid = None;
        let mut dest_npc_id = None;
        if source_npc_id.is_some() || is_interrupt {
            let guid = generic_data.dest_guid().map_err(to_string)?;
            if let Some(Guid::Creature(creature)) = &guid {
                dest_npc_id = real_creature_id(creature);
            }
            dest_guid = Some(guid);
        }
        let dest_is_player = matches!(dest_guid, Some(Some(Guid::Player(_))));

        if let Some(npc_id) = source_npc_id
            && !self.summoned_npc_ids.contains(&npc_id)
            && ((dest_npc_id.is_some() && aura_applied(suffix, Aura::AURA_TYPE_BUFF))
                || dest_is_player)
            && !matches!(
                suffix,
                SuffixData::AuraBrokenSpell(_) | SuffixData::AuraBroken(_)
            )
        {
            let spell_id = spell.spell_id();
            self.sight_spell(spell_id, spell.spell_name(), spell.spell_school_mask());

            if let SuffixData::AuraApplied(_, aura) = suffix {
                if aura.aura_type == Aura::AURA_TYPE_BUFF && dest_npc_id.is_some() {
                    self.observe_property(spell_id, "aura");
                } else if aura.aura_type == Aura::AURA_TYPE_DEBUFF && dest_is_player {
                    self.observe_property(spell_id, "debuff");
                }
            }

            if let SuffixData::Missed(_, missed) = suffix
                && let Some(property) = miss_property(&missed.miss_type)
            {
                self.observe_property(spell_id, property);
            }

            if self.spell_dungeon_keys.insert((dungeon_id, spell_id)) {
                self.spell_dungeon_candidates.push(SpellDungeonCandidate {
                    dungeon_id,
                    spell_id,
                });
            }

            if self.npc_spell_keys.insert((npc_id, spell_id)) {
                self.npc_spell_candidates.push(NpcSpellCandidate {
                    dungeon_id,
                    npc_id,
                    spell_id,
                });
            }
        }

        if let SuffixData::Interrupt(extra_spell) = suffix {
            let source_guid = match source_guid {
                Some(guid) => guid,
                None => generic_data.source_guid().map_err(to_string)?,
            };
            if matches!(source_guid, Some(Guid::Player(_)))
                && let Some(dest_npc_id) = dest_npc_id
                && !self.summoned_npc_ids.contains(&dest_npc_id)
                && !self.blocked_spell_ids.contains(&extra_spell.extra_spell_id)
            {
                self.sight_spell(
                    extra_spell.extra_spell_id,
                    extra_spell.extra_spell_name,
                    extra_spell.extra_school,
                );
                self.observe_property(extra_spell.extra_spell_id, "miss_interrupt");
            }
        }

        Ok(())
    }

    pub fn finish(self) -> SpellDataFacts {
        SpellDataFacts {
            extractor: SpellDataExtractor::SpellData,
            npc_spell_candidates: self.npc_spell_candidates,
            schools_mask_repairs: self.schools_mask_repairs,
            spell_dungeon_candidates: self.spell_dungeon_candidates,
            spell_properties: self.spell_properties,
            spells: self.spells,
        }
    }

    fn sight_spell(&mut self, spell_id: i64, name: &str, schools_mask: i64) {
        if self.spell_ids.insert(spell_id) {
            self.spells.push(SpellRow {
                name: name.to_string(),
                schools_mask,
                spell_id,
            });
        }

        // Spells that legitimately have no school log 0x0; any other school repairs one the
        // database lacks
        if schools_mask != 0 && self.repaired_spell_ids.insert(spell_id) {
            self.schools_mask_repairs.push(SchoolsMaskRepair {
                schools_mask,
                spell_id,
            });
        }
    }

    fn observe_property(&mut self, spell_id: i64, property: &'static str) {
        if self
            .spell_property_keys
            .entry(spell_id)
            .or_default()
            .insert(property)
        {
            self.spell_properties
                .push(SpellPropertyRow { property, spell_id });
        }
    }
}

/// The NPC id of a `Creature-` GUID; pets, vehicles and game objects are not NPCs that cast.
fn real_creature_id(creature: &Creature<'_>) -> Option<i64> {
    (creature.unit_type() == Creature::CREATURE_UNIT_TYPE_CREATURE).then(|| creature.id())
}

/// Whether the suffix is `AuraAppliedInterface` with the given aura type.
fn aura_applied(suffix: &SuffixData<'_>, aura_type: &str) -> bool {
    matches!(suffix, SuffixData::AuraApplied(_, aura) if aura.aura_type == aura_type)
}

/// `SpellProperty::fromMissTypeBit(SpellMissType::tryFromGuid(...))`.
fn miss_property(miss_type: &Guid<'_>) -> Option<&'static str> {
    Some(match miss_type {
        Guid::Absorb(_) => "miss_absorb",
        Guid::Block(_) => "miss_block",
        Guid::Deflect(_) => "miss_deflect",
        Guid::Dodge(_) => "miss_dodge",
        Guid::Evade(_) => "miss_evade",
        Guid::Immune(_) => "miss_immune",
        Guid::Miss(_) => "miss_miss",
        Guid::Parry(_) => "miss_parry",
        Guid::Reflect(_) => "miss_reflect",
        Guid::Resist(_) => "miss_resist",
        _ => return None,
    })
}

fn to_string(error: impl std::fmt::Display) -> String {
    error.to_string()
}

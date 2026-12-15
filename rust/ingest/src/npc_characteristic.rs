//! Port of `NpcCharacteristicFactsCollector`: the NpcCharacteristic facts of one combat log file.

use std::collections::HashSet;

use schemars::JsonSchema;
use serde::Serialize;
use wow_combat_log::{Creature, Event, Guid, PrefixData, SuffixData};

/// `NpcCharacteristicFacts::toArray()`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct NpcCharacteristicFacts {
    pub aura_sightings: Vec<AuraSighting>,
    pub extractor: NpcCharacteristicExtractor,
}

#[derive(Debug, Serialize, JsonSchema)]
pub enum NpcCharacteristicExtractor {
    #[serde(rename = "npccharacteristic")]
    NpcCharacteristic,
}

/// An (NPC, spell) pair whose spell a SPELL_AURA_APPLIED put on a real NPC.
#[derive(Debug, Serialize, JsonSchema)]
pub struct AuraSighting {
    #[schemars(range(min = 0))]
    pub npc_id: i64,
    #[schemars(range(min = 0))]
    pub spell_id: i64,
}

#[derive(Default)]
pub struct Collector {
    aura_sightings: Vec<AuraSighting>,
    aura_sighting_keys: HashSet<(i64, i64)>,
}

impl Collector {
    pub fn new() -> Self {
        Self::default()
    }

    pub fn extract(&mut self, event: &Event<'_>) -> Result<(), String> {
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

        if !matches!(suffix, SuffixData::AuraApplied(_, _)) {
            return Ok(());
        }

        let Some(Guid::Creature(creature)) = generic_data
            .dest_guid()
            .map_err(|error| error.to_string())?
        else {
            return Ok(());
        };
        if creature.unit_type() != Creature::CREATURE_UNIT_TYPE_CREATURE {
            return Ok(());
        }

        let npc_id = creature.id();
        let spell_id = spell.spell_id();
        if self.aura_sighting_keys.insert((npc_id, spell_id)) {
            self.aura_sightings.push(AuraSighting { npc_id, spell_id });
        }

        Ok(())
    }

    pub fn finish(self) -> NpcCharacteristicFacts {
        NpcCharacteristicFacts {
            aura_sightings: self.aura_sightings,
            extractor: NpcCharacteristicExtractor::NpcCharacteristic,
        }
    }
}

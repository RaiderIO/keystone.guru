//! Port of `CreateMissingNpcFactsCollector`: the CreateMissingNpc facts of one combat log file.

use std::collections::HashSet;

use schemars::JsonSchema;
use serde::Serialize;
use wow_combat_log::{Event, Guid, SuffixData};

use crate::reference::Reference;

/// `CreateMissingNpcFacts::toArray()`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct CreateMissingNpcFacts {
    pub extractor: CreateMissingNpcExtractor,
    pub npc_sightings: Vec<NpcSighting>,
}

#[derive(Debug, Serialize, JsonSchema)]
pub enum CreateMissingNpcExtractor {
    #[serde(rename = "createmissingnpc")]
    CreateMissingNpc,
}

/// The first sighting of a creature; `name` is null when the line names it neither as its source
/// nor as its destination.
#[derive(Debug, Serialize, JsonSchema)]
pub struct NpcSighting {
    pub dungeon_id: i64,
    pub has_owner: bool,
    pub name: Option<String>,
    pub npc_id: i64,
}

pub struct Collector {
    /// NPC ids already sighted or summoned in this file.
    checked_npc_ids: HashSet<i64>,
    npc_sightings: Vec<NpcSighting>,
}

impl Collector {
    pub fn new(reference: &Reference) -> Self {
        Collector {
            checked_npc_ids: reference.summoned_npc_ids.iter().copied().collect(),
            npc_sightings: Vec::new(),
        }
    }

    pub fn extract(&mut self, dungeon_id: i64, event: &Event<'_>) -> Result<(), String> {
        let (generic_data, suffix, advanced_data) = match event {
            Event::CombatLogEvent(combat_event) => {
                (&combat_event.generic_data, &combat_event.suffix, None)
            }
            Event::AdvancedCombatLogEvent(combat_event) => (
                &combat_event.generic_data,
                &combat_event.suffix,
                Some(&combat_event.advanced_data),
            ),
            _ => return Ok(()),
        };

        if matches!(suffix, SuffixData::Summon) {
            if let Some(Guid::Creature(creature)) = generic_data.dest_guid().map_err(to_string)? {
                self.checked_npc_ids.insert(creature.id());
            }

            return Ok(());
        }

        let Some(advanced_data) = advanced_data else {
            return Ok(());
        };

        // A Player- info GUID can never be an NPC, so those lines skip Guid construction entirely
        if !Guid::is_creature_guid_string(advanced_data.info_guid_raw()) {
            return Ok(());
        }

        let Some(Guid::Creature(creature)) = advanced_data.info_guid().map_err(to_string)? else {
            return Ok(());
        };
        if !self.checked_npc_ids.insert(creature.id()) {
            return Ok(());
        }

        let name = if generic_data.source_guid_raw() == creature.guid() {
            Some(generic_data.source_name())
        } else if generic_data.dest_guid_raw() == creature.guid() {
            Some(generic_data.dest_name())
        } else {
            None
        };
        let has_owner = match name {
            Some(_) => advanced_data.owner_guid().map_err(to_string)?.is_some(),
            None => false,
        };

        self.npc_sightings.push(NpcSighting {
            dungeon_id,
            has_owner,
            name: name.map(str::to_string),
            npc_id: creature.id(),
        });

        Ok(())
    }

    pub fn finish(self) -> CreateMissingNpcFacts {
        CreateMissingNpcFacts {
            extractor: CreateMissingNpcExtractor::CreateMissingNpc,
            npc_sightings: self.npc_sightings,
        }
    }
}

fn to_string(error: impl std::fmt::Display) -> String {
    error.to_string()
}

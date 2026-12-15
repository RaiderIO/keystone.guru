//! Port of `CreateMissingNpcFactsCollector`: the CreateMissingNpc facts of one combat log file.

use std::collections::HashSet;

use serde_json::{Value, json};
use wow_combat_log::{Event, Guid, SuffixData};

use crate::reference::Reference;

pub struct Collector {
    /// NPC ids already sighted or summoned in this file.
    checked_npc_ids: HashSet<i64>,
    npc_sightings: Vec<Value>,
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

        let name = if generic_data
            .source_guid()
            .map_err(to_string)?
            .is_some_and(|guid| guid.guid() == creature.guid())
        {
            Some(generic_data.source_name())
        } else if generic_data
            .dest_guid()
            .map_err(to_string)?
            .is_some_and(|guid| guid.guid() == creature.guid())
        {
            Some(generic_data.dest_name())
        } else {
            None
        };
        let has_owner = match name {
            Some(_) => advanced_data.owner_guid().map_err(to_string)?.is_some(),
            None => false,
        };

        self.npc_sightings.push(json!({
            "dungeon_id": dungeon_id,
            "has_owner": has_owner,
            "name": name,
            "npc_id": creature.id(),
        }));

        Ok(())
    }

    pub fn finish(self) -> Value {
        json!({
            "extractor": "createmissingnpc",
            "npc_sightings": self.npc_sightings,
        })
    }
}

fn to_string(error: impl std::fmt::Display) -> String {
    error.to_string()
}

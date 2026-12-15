//! The reference data the facts need besides the combat log, as `combatlog:exportfactsreference`
//! writes it.

use std::collections::{HashMap, HashSet};

use serde::Deserialize;

#[derive(Debug, Deserialize)]
struct RawReference {
    blocked_spell_ids: Vec<i64>,
    charm_spell_ids: Vec<i64>,
    defeated_percentages: HashMap<String, f64>,
    dungeon_ids_by_challenge_mode_id: HashMap<String, i64>,
    dungeon_ids_by_map_id: HashMap<String, i64>,
    encounter_npc_ids: HashMap<String, Vec<i64>>,
}

#[derive(Debug, Default, Clone)]
pub struct Reference {
    pub blocked_spell_ids: HashSet<i64>,
    pub charm_spell_ids: HashSet<i64>,
    /// NPC id => the health share at which it is defeated.
    pub defeated_percentages: HashMap<i64, f64>,
    pub dungeon_ids_by_challenge_mode_id: HashMap<i64, i64>,
    pub dungeon_ids_by_map_id: HashMap<i64, i64>,
    /// Encounter id => the NPC ids it defeats.
    pub encounter_npc_ids: HashMap<i64, Vec<i64>>,
}

impl Reference {
    pub fn from_json(json: &str) -> Result<Self, String> {
        let raw: RawReference =
            serde_json::from_str(json).map_err(|error| format!("Invalid reference: {error}"))?;

        Ok(Reference {
            blocked_spell_ids: raw.blocked_spell_ids.into_iter().collect(),
            charm_spell_ids: raw.charm_spell_ids.into_iter().collect(),
            defeated_percentages: int_keys(raw.defeated_percentages)?,
            dungeon_ids_by_challenge_mode_id: int_keys(raw.dungeon_ids_by_challenge_mode_id)?,
            dungeon_ids_by_map_id: int_keys(raw.dungeon_ids_by_map_id)?,
            encounter_npc_ids: int_keys(raw.encounter_npc_ids)?,
        })
    }
}

fn int_keys<V>(map: HashMap<String, V>) -> Result<HashMap<i64, V>, String> {
    map.into_iter()
        .map(|(key, value)| {
            key.parse::<i64>()
                .map(|key| (key, value))
                .map_err(|_| format!("Invalid reference key {key}"))
        })
        .collect()
}

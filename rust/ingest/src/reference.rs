//! The reference data the facts need besides the combat log, as `combatlog:exportfactsreference`
//! writes it.

use std::collections::{HashMap, HashSet};

use schemars::JsonSchema;
use serde::Deserialize;

/// The reference as JSON; `Reference::from_json()` also rejects keys of its maps that are not
/// integers.
#[derive(Debug, Deserialize, JsonSchema)]
#[schemars(rename = "Reference")]
pub struct RawReference {
    blocked_spell_ids: Vec<i64>,
    charm_spell_ids: Vec<i64>,
    defeated_percentages: HashMap<String, f64>,
    dungeon_ids_by_challenge_mode_id: HashMap<String, i64>,
    dungeon_ids_by_map_id: HashMap<String, i64>,
    encounter_npc_ids: HashMap<String, Vec<i64>>,
    project_dungeon_ids_by_challenge_mode_id: HashMap<String, HashMap<String, i64>>,
    project_dungeon_ids_by_map_id: HashMap<String, HashMap<String, i64>>,
    summoned_npc_ids: Vec<i64>,
    ui_map_id_mapping: HashMap<String, i64>,
    ui_map_ids_by_dungeon_id: HashMap<String, Vec<i64>>,
    walk_graph: WalkGraphSettings,
    #[schemars(length(min = 1))]
    immunity_definitions: Vec<ImmunityDefinition>,
}

/// One row of `ImmunityDefinitions::toRows()`; PHP checks `property` is a `SpellProperty` that is
/// an immunity bypass.
#[derive(Debug, Clone, Deserialize, JsonSchema)]
pub struct ImmunityDefinition {
    pub blocks_damage: bool,
    pub blocks_harmful_auras: bool,
    #[schemars(length(min = 1))]
    pub buff_spell_ids: Vec<i64>,
    pub max_duration_ms: i64,
    pub property: String,
    pub protected_schools_mask: i64,
}

/// The `keystoneguru.walk_graph` settings the walk edges are measured with.
#[derive(Debug, Default, Clone, Deserialize, JsonSchema)]
pub struct WalkGraphSettings {
    pub cell_size: f64,
    pub max_speed: f64,
    pub max_step_distance: f64,
    pub max_step_seconds: f64,
}

#[derive(Debug, Default, Clone)]
pub struct Reference {
    pub blocked_spell_ids: HashSet<i64>,
    pub charm_spell_ids: HashSet<i64>,
    /// NPC id => the health share at which it is defeated.
    pub defeated_percentages: HashMap<i64, f64>,
    /// The dungeon of a challenge mode in a log of an unknown project.
    pub dungeon_ids_by_challenge_mode_id: HashMap<i64, i64>,
    /// The dungeon of a zone in a log of an unknown project.
    pub dungeon_ids_by_map_id: HashMap<i64, i64>,
    /// Project id => challenge mode id => dungeon id, for the ids several dungeons share.
    pub project_dungeon_ids_by_challenge_mode_id: HashMap<i64, HashMap<i64, i64>>,
    /// Project id => map id => dungeon id, for the ids several dungeons share.
    pub project_dungeon_ids_by_map_id: HashMap<i64, HashMap<i64, i64>>,
    /// Encounter id => the NPC ids it defeats.
    pub encounter_npc_ids: HashMap<i64, Vec<i64>>,
    /// NPCs that are summoned without a SUMMON event.
    pub summoned_npc_ids: Vec<i64>,
    /// Ui map id => the ui map id its floor stores.
    pub ui_map_id_mapping: HashMap<i64, i64>,
    /// Dungeon id => the ui map ids of its floors.
    pub ui_map_ids_by_dungeon_id: HashMap<i64, HashSet<i64>>,
    pub walk_graph: WalkGraphSettings,
    /// The immunities whose bypasses are detected; a parsed reference has at least one.
    pub immunity_definitions: Vec<ImmunityDefinition>,
}

impl Reference {
    pub fn from_json(json: &str) -> Result<Self, String> {
        let raw: RawReference =
            serde_json::from_str(json).map_err(|error| format!("Invalid reference: {error}"))?;
        if raw.immunity_definitions.is_empty() {
            return Err("Invalid reference: no immunity definitions".to_string());
        }
        if let Some(index) = raw
            .immunity_definitions
            .iter()
            .position(|definition| definition.buff_spell_ids.is_empty())
        {
            return Err(format!(
                "Invalid reference: immunity definition {index} has no buff spells"
            ));
        }

        Ok(Reference {
            blocked_spell_ids: raw.blocked_spell_ids.into_iter().collect(),
            charm_spell_ids: raw.charm_spell_ids.into_iter().collect(),
            defeated_percentages: int_keys(raw.defeated_percentages)?,
            dungeon_ids_by_challenge_mode_id: int_keys(raw.dungeon_ids_by_challenge_mode_id)?,
            dungeon_ids_by_map_id: int_keys(raw.dungeon_ids_by_map_id)?,
            encounter_npc_ids: int_keys(raw.encounter_npc_ids)?,
            project_dungeon_ids_by_challenge_mode_id: project_maps(
                raw.project_dungeon_ids_by_challenge_mode_id,
            )?,
            project_dungeon_ids_by_map_id: project_maps(raw.project_dungeon_ids_by_map_id)?,
            summoned_npc_ids: raw.summoned_npc_ids,
            ui_map_id_mapping: int_keys(raw.ui_map_id_mapping)?,
            ui_map_ids_by_dungeon_id: int_keys(raw.ui_map_ids_by_dungeon_id)?
                .into_iter()
                .map(|(dungeon_id, ui_map_ids)| (dungeon_id, ui_map_ids.into_iter().collect()))
                .collect(),
            walk_graph: raw.walk_graph,
            immunity_definitions: raw.immunity_definitions,
        })
    }

    /// `FactSetReference::dungeonIdByChallengeModeId()`: the dungeon a challenge mode is in a log
    /// of the project.
    pub fn dungeon_id_by_challenge_mode_id(
        &self,
        challenge_mode_id: i64,
        project_id: Option<i64>,
    ) -> Option<i64> {
        Self::project_dungeon_id(
            &self.project_dungeon_ids_by_challenge_mode_id,
            &self.dungeon_ids_by_challenge_mode_id,
            challenge_mode_id,
            project_id,
        )
    }

    /// `FactSetReference::dungeonIdByMapId()`: the dungeon a zone is in a log of the project.
    pub fn dungeon_id_by_map_id(&self, map_id: i64, project_id: Option<i64>) -> Option<i64> {
        Self::project_dungeon_id(
            &self.project_dungeon_ids_by_map_id,
            &self.dungeon_ids_by_map_id,
            map_id,
            project_id,
        )
    }

    fn project_dungeon_id(
        by_project: &HashMap<i64, HashMap<i64, i64>>,
        default: &HashMap<i64, i64>,
        id: i64,
        project_id: Option<i64>,
    ) -> Option<i64> {
        project_id
            .and_then(|project_id| by_project.get(&project_id))
            .and_then(|map| map.get(&id))
            .or_else(|| default.get(&id))
            .copied()
    }
}

fn project_maps(
    maps: HashMap<String, HashMap<String, i64>>,
) -> Result<HashMap<i64, HashMap<i64, i64>>, String> {
    int_keys(maps)?
        .into_iter()
        .map(|(project_id, map)| Ok((project_id, int_keys(map)?)))
        .collect()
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

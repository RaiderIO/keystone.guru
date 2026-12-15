//! Port of `UnitDefeatedFilter`: every way a combat log shows a unit defeated.

use wow_combat_log::guid::Guid;
use wow_combat_log::{Event, SuffixData};

use crate::php;
use crate::reference::Reference;

const NPC_ID_GUID_PART: usize = 5;

pub struct UnitDefeatedFilter<'r> {
    reference: &'r Reference,
}

impl<'r> UnitDefeatedFilter<'r> {
    pub fn new(reference: &'r Reference) -> Self {
        UnitDefeatedFilter { reference }
    }

    /// The ids of the NPCs that take part in the encounter.
    pub fn encounter_npc_ids(&self, encounter_id: i64) -> &'r [i64] {
        self.reference
            .encounter_npc_ids
            .get(&encounter_id)
            .map_or(&[], Vec::as_slice)
    }

    /// The raw GUID of the unit the event shows dying or being defeated.
    pub fn defeated_unit_guid<'a>(&self, event: &Event<'a>) -> Option<&'a str> {
        let (generic_data, prefix, suffix, advanced_data) = match event {
            Event::UnitDied(died) | Event::PartyKill(died) | Event::UnitDestroyed(died) => {
                return Some(died.data.generic_data.dest_guid_raw());
            }
            Event::CombatLogEvent(event) => {
                (&event.generic_data, &event.prefix, &event.suffix, None)
            }
            Event::AdvancedCombatLogEvent(event) => (
                &event.generic_data,
                &event.prefix,
                &event.suffix,
                Some(&event.advanced_data),
            ),
            _ => return None,
        };

        if let SuffixData::AuraApplied(..) = suffix
            && prefix.is_spell()
            && let Some(range) = prefix.range()
            && self.reference.charm_spell_ids.contains(&range.spell_id())
        {
            return Some(generic_data.dest_guid_raw());
        }

        let advanced_data = advanced_data?;
        let info_guid = advanced_data.info_guid_raw();
        if self.is_defeated_at_health(
            info_guid,
            advanced_data.current_hp(),
            advanced_data.max_hp(),
        ) {
            return Some(info_guid);
        }

        None
    }

    fn is_defeated_at_health(&self, guid: &str, current_hp: i64, max_hp: i64) -> bool {
        if max_hp == 0 || !Guid::is_creature_guid_string(guid) {
            return false;
        }

        let npc_id = guid
            .split('-')
            .nth(NPC_ID_GUID_PART)
            .map_or(0, php::int_cast);

        self.reference
            .defeated_percentages
            .get(&npc_id)
            .is_some_and(|&percentage| (current_hp as f64) / (max_hp as f64) <= percentage)
    }
}

//! Port of `NpcWorthFactsFileExtractor::extractContext()`: which dungeon the lines take place in.

use wow_combat_log::Event;

use crate::reference::Reference;

/// A new id is a new context, even with the same values.
#[derive(Debug, Clone)]
pub struct Context {
    pub id: u64,
    pub dungeon_id: i64,
    pub key_level: Option<i64>,
    pub affix_ids: Option<Vec<i64>>,
}

pub struct ContextTracker<'r> {
    reference: &'r Reference,
    run_key_level: Option<i64>,
    run_affix_ids: Option<Vec<i64>>,
    next_id: u64,
    pub current: Option<Context>,
}

impl<'r> ContextTracker<'r> {
    pub fn new(
        reference: &'r Reference,
        run_key_level: Option<i64>,
        run_affix_ids: Option<Vec<i64>>,
    ) -> Self {
        ContextTracker {
            reference,
            run_key_level,
            run_affix_ids,
            next_id: 0,
            current: None,
        }
    }

    pub fn track(&mut self, event: &Event<'_>) -> Result<(), String> {
        let (challenge_mode_id, key_level, affix_ids) = match event {
            Event::ChallengeModeStart(start) => (
                start.data.challenge_mode_id,
                Some(start.data.keystone_level),
                Some(start.data.affix_ids.clone()),
            ),
            Event::RioLogVersion(header) => (header.data.dungeon_id, None, None),
            Event::ZoneChange(zone) => {
                if self
                    .current
                    .as_ref()
                    .is_none_or(|context| context.key_level.is_none())
                    && let Some(&dungeon_id) =
                        self.reference.dungeon_ids_by_map_id.get(&zone.data.zone_id)
                {
                    self.replace(dungeon_id, None, None);
                }

                return Ok(());
            }
            _ => return Ok(()),
        };

        let dungeon_id = *self
            .reference
            .dungeon_ids_by_challenge_mode_id
            .get(&challenge_mode_id)
            .ok_or_else(|| format!("No dungeon for challenge mode {challenge_mode_id}"))?;
        let key_level = key_level.or(self.run_key_level);
        let affix_ids = affix_ids.or_else(|| self.run_affix_ids.clone());

        // A RIO_LOG_VERSION header names the dungeon but not the key: it continues the run before it
        if key_level.is_none()
            && self
                .current
                .as_ref()
                .is_some_and(|context| context.dungeon_id == dungeon_id)
        {
            return Ok(());
        }

        self.replace(dungeon_id, key_level, affix_ids);

        Ok(())
    }

    fn replace(&mut self, dungeon_id: i64, key_level: Option<i64>, affix_ids: Option<Vec<i64>>) {
        self.next_id += 1;
        self.current = Some(Context {
            id: self.next_id,
            dungeon_id,
            key_level,
            affix_ids,
        });
    }
}

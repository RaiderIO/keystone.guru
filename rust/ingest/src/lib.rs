//! The facts keystone.guru's PHP ingest persists, from a combat log: no database, no clock.

pub mod context;
pub mod create_missing_npc;
pub mod defeated;
pub mod encounter_mechanic;
pub mod immunity_bypass;
pub mod npc_worth;
pub mod php;
pub mod reference;
pub mod schema;
pub mod spell_counter;
pub mod spell_data;
pub mod walk_graph;

pub mod npc_characteristic;

use std::borrow::Cow;
use std::fs::File;
use std::io::{BufRead, BufReader};
use std::path::Path;

use schemars::JsonSchema;
use serde::Serialize;
use serde_json::Value;
use wow_combat_log::{CombatLogEntry, CombatLogVersion, Event, Timestamp};

use context::ContextTracker;
use reference::Reference;

/// The version of the FactSet envelope, `FactSet::VERSION`.
pub const FACT_SET_VERSION: i64 = 1;

/// `FactSet::toJson()`: a section per ported extractor. Every object's keys are written sorted,
/// through `serde_json::Value`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct FactSet {
    pub createmissingnpc: create_missing_npc::CreateMissingNpcFacts,
    pub encountermechanic: encounter_mechanic::EncounterMechanicFacts,
    pub immunitybypass: immunity_bypass::ImmunityBypassFacts,
    pub last_dungeon: Option<context::LastDungeon>,
    pub npccharacteristic: npc_characteristic::NpcCharacteristicFacts,
    pub npcworth: npc_worth::NpcWorthFacts,
    pub spellcounter: spell_counter::SpellCounterFacts,
    pub spelldata: spell_data::SpellDataFacts,
    #[schemars(extend("const" = FACT_SET_VERSION))]
    pub version: i64,
    pub walkgraph: walk_graph::WalkGraphFacts,
}

/// The FactSet of one uncompressed combat log file: a section per ported extractor, from one pass
/// over its lines. Reads the lines the way `CombatLogService::parseCombatLog()` and
/// `CombatLogDataExtractionService::extractData()` do.
pub fn facts(
    path: &Path,
    reference: &Reference,
    run_key_level: Option<i64>,
    run_affix_ids: Option<Vec<i64>>,
) -> Result<Value, String> {
    let file = File::open(path)
        .map_err(|error| format!("Unable to read file {}: {error}", path.display()))?;
    let mut reader = BufReader::with_capacity(1 << 16, file);

    let mut create_missing_npc = create_missing_npc::Collector::new(reference);
    let mut spell_data = spell_data::Collector::new(reference);
    let mut npc_worth = npc_worth::Collector::new(reference);
    let mut walk_graph = walk_graph::Collector::new(reference);
    let mut encounter_mechanic = encounter_mechanic::Collector::new(reference);
    let mut npc_characteristic = npc_characteristic::Collector::new();
    let mut spell_counter = spell_counter::Collector::new(reference);
    let mut immunity_bypass = immunity_bypass::Collector::new(reference);
    let mut contexts = ContextTracker::new(reference, run_key_level, run_affix_ids);
    let mut combat_log_version = CombatLogVersion::latest_retail();
    let mut advanced_logging_enabled = true;
    let mut line_nr = 0u64;
    let mut bytes = Vec::new();

    loop {
        bytes.clear();
        let read = reader
            .read_until(b'\n', &mut bytes)
            .map_err(|error| format!("Unable to read file {}: {error}", path.display()))?;
        if read == 0 {
            break;
        }
        line_nr += 1;
        if !advanced_logging_enabled {
            continue;
        }

        let mut line = bytes.as_slice();
        line = line.strip_suffix(b"\n").unwrap_or(line);
        line = line.strip_suffix(b"\r").unwrap_or(line);
        // from_utf8_lossy() alone scans every line twice, and nearly every line is valid
        let line =
            std::str::from_utf8(line).map_or_else(|_| String::from_utf8_lossy(line), Cow::Borrowed);

        let mut entry = CombatLogEntry::new(&line);
        match entry.parse_event(&[], Some(combat_log_version)) {
            Err(error) => return Err(format!("Line {line_nr}: {error}")),
            Ok(None) => continue,
            Ok(Some(_)) => {}
        }
        if entry.parsed_timestamp().is_none() {
            continue;
        }
        let event = entry
            .into_parsed_event()
            .expect("the line parsed into an event");

        match &event {
            Event::CombatLogVersion(version) => {
                combat_log_version = version.data.version_long;
                advanced_logging_enabled = version.data.advanced_log_enabled;
            }
            Event::RioLogVersion(header) => {
                combat_log_version = header
                    .data
                    .version_long()
                    .map_err(|error| format!("Line {line_nr}: {error}"))?;
                advanced_logging_enabled = header.data.advanced_log_enabled;
            }
            _ => {}
        }

        contexts
            .track(&event)
            .map_err(|error| format!("Line {line_nr}: {error}"))?;
        if let Some(context) = &contexts.current {
            create_missing_npc
                .extract(context.dungeon_id, &event)
                .map_err(|error| format!("Line {line_nr}: {error}"))?;
            spell_data
                .extract(context.dungeon_id, &event)
                .map_err(|error| format!("Line {line_nr}: {error}"))?;
            npc_worth.extract(context, &event);
            walk_graph.extract(context.dungeon_id, &event);
            encounter_mechanic
                .extract(context, &event)
                .map_err(|error| format!("Line {line_nr}: {error}"))?;

            npc_characteristic
                .extract(&event)
                .map_err(|error| format!("Line {line_nr}: {error}"))?;
            spell_counter
                .extract(context.dungeon_id, &event)
                .map_err(|error| format!("Line {line_nr}: {error}"))?;
            immunity_bypass
                .extract(context.dungeon_id, &event)
                .map_err(|error| format!("Line {line_nr}: {error}"))?;
        }
    }

    let fact_set = FactSet {
        createmissingnpc: create_missing_npc.finish(),
        encountermechanic: encounter_mechanic.finish(),
        immunitybypass: immunity_bypass.finish(),
        last_dungeon: contexts.last_dungeon,
        npccharacteristic: npc_characteristic.finish(),
        npcworth: npc_worth.finish(),
        spellcounter: spell_counter.finish(),
        spelldata: spell_data.finish(),
        version: FACT_SET_VERSION,
        walkgraph: walk_graph.finish(),
    };

    // A Value's map sorts its keys, which is the canonical form
    serde_json::to_value(fact_set).map_err(|error| format!("Unable to encode the facts: {error}"))
}

/// `Carbon::getTimestampMs()` of a line's timestamp, in UTC.
pub fn timestamp_ms(timestamp: &Timestamp<'_>) -> i64 {
    let days = days_from_civil(timestamp.year(), timestamp.month(), timestamp.day());
    days * 86_400_000
        + i64::from(timestamp.hour()) * 3_600_000
        + i64::from(timestamp.minute()) * 60_000
        + i64::from(timestamp.second()) * 1_000
        + i64::from(timestamp.millisecond())
}

/// Days since 1970-01-01 of a proleptic Gregorian date.
fn days_from_civil(year: i64, month: u32, day: u32) -> i64 {
    let year = if month <= 2 { year - 1 } else { year };
    let era = year.div_euclid(400);
    let year_of_era = year - era * 400;
    let month = i64::from(month);
    let day_of_year =
        (153 * (if month > 2 { month - 3 } else { month + 9 }) + 2) / 5 + i64::from(day) - 1;
    let day_of_era = year_of_era * 365 + year_of_era / 4 - year_of_era / 100 + day_of_year;

    era * 146_097 + day_of_era - 719_468
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn days_from_civil_given_known_dates_returns_days_since_epoch() {
        assert_eq!(days_from_civil(1970, 1, 1), 0);
        assert_eq!(days_from_civil(2000, 3, 1), 11_017);
        assert_eq!(days_from_civil(2026, 11, 21), 20_778);
    }
}

//! Port of `WalkGraphFactsCollector`, `WalkEdgeCollector` and the parts of `WalkGrid` they use:
//! the WalkGraph facts of one combat log file.

use std::collections::{BTreeMap, HashMap, HashSet};

use schemars::JsonSchema;
use serde::Serialize;
use wow_combat_log::Event;

use crate::php;
use crate::reference::{Reference, WalkGraphSettings};
use crate::timestamp_ms;

const PLAYER_GUID_PREFIX: &str = "Player-";

/// Below this many yards the millisecond log timestamps make a speed too noisy to judge.
const MIN_SPEED_CHECK_DISTANCE: f64 = 3.0;

/// Cell coordinates are offset by this to keep them positive.
const CELL_OFFSET: i64 = 1 << 20;

const AXIS_BITS: i64 = 21;

/// `WalkGraphFacts::toArray()`.
#[derive(Debug, Serialize, JsonSchema)]
pub struct WalkGraphFacts {
    pub extractor: WalkGraphExtractor,
    pub walk_graph_contributions: Vec<WalkGraphContribution>,
}

#[derive(Debug, Serialize, JsonSchema)]
pub enum WalkGraphExtractor {
    #[serde(rename = "walkgraph")]
    WalkGraph,
}

/// The edge keys of one ui map, in the order first walked; `edge_count` is their count, which
/// PHP checks.
#[derive(Debug, Serialize, JsonSchema)]
pub struct WalkGraphContribution {
    pub edge_count: usize,
    pub edges: Vec<i64>,
    pub ui_map_id: i64,
}

struct Sample {
    timestamp: f64,
    x: f64,
    y: f64,
    ui_map_id: i64,
}

/// The edge keys of one ui map in the order they were first walked.
#[derive(Default)]
struct Edges {
    keys: Vec<i64>,
    seen: HashSet<i64>,
}

pub struct Collector<'r> {
    reference: &'r Reference,
    last_samples: HashMap<String, Sample>,
    edges: BTreeMap<i64, Edges>,
}

impl<'r> Collector<'r> {
    pub fn new(reference: &'r Reference) -> Self {
        Collector {
            reference,
            last_samples: HashMap::new(),
            edges: BTreeMap::new(),
        }
    }

    pub fn extract(&mut self, dungeon_id: i64, event: &Event<'_>) {
        let Event::AdvancedCombatLogEvent(combat_event) = event else {
            return;
        };

        let advanced_data = &combat_event.advanced_data;
        let unit = advanced_data.info_guid_raw();
        if !unit.starts_with(PLAYER_GUID_PREFIX) {
            return;
        }

        // Positions outside the dungeon's own maps are not ours to graph
        let ui_map_id = advanced_data.ui_map_id();
        let ui_map_id = *self
            .reference
            .ui_map_id_mapping
            .get(&ui_map_id)
            .unwrap_or(&ui_map_id);
        if !self
            .reference
            .ui_map_ids_by_dungeon_id
            .get(&dungeon_id)
            .is_some_and(|ui_map_ids| ui_map_ids.contains(&ui_map_id))
        {
            return;
        }

        self.add_sample(
            unit,
            ui_map_id,
            timestamp_ms(combat_event.base.timestamp()) as f64 / 1000.0,
            advanced_data.position_x(),
            advanced_data.position_y(),
        );
    }

    fn add_sample(&mut self, unit: &str, ui_map_id: i64, timestamp: f64, x: f64, y: f64) {
        let settings = &self.reference.walk_graph;
        let sample = Sample {
            timestamp,
            x,
            y,
            ui_map_id,
        };
        let last_sample = match self.last_samples.get_mut(unit) {
            Some(last_sample) => {
                if last_sample.x == x && last_sample.y == y && last_sample.ui_map_id == ui_map_id {
                    // Standing still: the next step is timed from the moment the unit was last seen here
                    last_sample.timestamp = timestamp;

                    return;
                }

                std::mem::replace(last_sample, sample)
            }
            None => {
                self.last_samples.insert(unit.to_string(), sample);

                return;
            }
        };

        if last_sample.ui_map_id != ui_map_id {
            return;
        }

        let seconds = timestamp - last_sample.timestamp;
        if seconds <= 0.0 || seconds > settings.max_step_seconds {
            return;
        }

        let distance = (x - last_sample.x).hypot(y - last_sample.y);
        if distance > settings.max_step_distance
            || (distance > MIN_SPEED_CHECK_DISTANCE && distance / seconds > settings.max_speed)
        {
            return;
        }

        let from = cell(last_sample.x, last_sample.y, settings);
        let to = cell(x, y, settings);
        if from == to {
            return;
        }

        let edges = self.edges.entry(ui_map_id).or_default();
        for pair in rasterize(from, to).windows(2) {
            if let Some(edge_key) = edge_key(pair[0], pair[1])
                && edges.seen.insert(edge_key)
            {
                edges.keys.push(edge_key);
            }
        }
    }

    /// `WalkGraphFacts::toArray()`: contributions in ui map id order.
    pub fn finish(self) -> WalkGraphFacts {
        let walk_graph_contributions = self
            .edges
            .into_iter()
            .map(|(ui_map_id, edges)| WalkGraphContribution {
                edge_count: edges.keys.len(),
                edges: edges.keys,
                ui_map_id,
            })
            .collect();

        WalkGraphFacts {
            extractor: WalkGraphExtractor::WalkGraph,
            walk_graph_contributions,
        }
    }
}

/// `WalkGrid::cellCoordinate()` of both axes.
fn cell(x: f64, y: f64, settings: &WalkGraphSettings) -> (i64, i64) {
    (
        php::float_to_int((x / settings.cell_size).floor()),
        php::float_to_int((y / settings.cell_size).floor()),
    )
}

/// `WalkGrid::edgeKey()`: `None` when the cells are not 8-connected neighbours or lie outside the
/// grid.
fn edge_key((mut cell_x, mut cell_y): (i64, i64), (other_x, other_y): (i64, i64)) -> Option<i64> {
    let mut delta_x = other_x - cell_x;
    let mut delta_y = other_y - cell_y;
    if delta_x.abs() > 1 || delta_y.abs() > 1 || (delta_x == 0 && delta_y == 0) {
        return None;
    }

    if delta_y < 0 || (delta_y == 0 && delta_x < 0) {
        cell_x = other_x;
        cell_y = other_y;
        delta_x = -delta_x;
        delta_y = -delta_y;
    }

    if cell_x.abs() >= CELL_OFFSET - 1 || cell_y.abs() >= CELL_OFFSET - 1 {
        return None;
    }

    let direction = match (delta_x, delta_y) {
        (_, 0) => 0,
        (0, _) => 1,
        (1, _) => 2,
        _ => 3,
    };
    let cell_key = ((cell_x + CELL_OFFSET) << AXIS_BITS) | (cell_y + CELL_OFFSET);

    Some((cell_key << 2) | direction)
}

/// `WalkGrid::rasterize()`: the 8-connected line of cells between two cells (Bresenham), both
/// ends included.
fn rasterize((mut x, mut y): (i64, i64), (to_x, to_y): (i64, i64)) -> Vec<(i64, i64)> {
    let delta_x = (to_x - x).abs();
    let delta_y = -(to_y - y).abs();
    let step_x = if x < to_x { 1 } else { -1 };
    let step_y = if y < to_y { 1 } else { -1 };
    let mut error = delta_x + delta_y;

    let mut cells = vec![(x, y)];
    while x != to_x || y != to_y {
        let double_error = 2 * error;
        if double_error >= delta_y {
            error += delta_y;
            x += step_x;
        }
        if double_error <= delta_x {
            error += delta_x;
            y += step_y;
        }
        cells.push((x, y));
    }

    cells
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn edge_key_given_either_direction_returns_the_same_key() {
        // The PHP WalkGrid::edgeKey(0, 0, 1, 0) and WalkGrid::edgeKey(2, 3, 1, 4)
        assert_eq!(edge_key((0, 0), (1, 0)), Some(8_796_097_216_512));
        assert_eq!(edge_key((1, 0), (0, 0)), edge_key((0, 0), (1, 0)));
        assert_eq!(edge_key((2, 3), (1, 4)), Some(8_796_113_993_743));
        assert_eq!(edge_key((0, 0), (2, 0)), None);
        assert_eq!(edge_key((0, 0), (0, 0)), None);
    }

    #[test]
    fn rasterize_given_a_diagonal_returns_every_cell_on_it() {
        assert_eq!(rasterize((0, 0), (2, 1)), vec![(0, 0), (1, 1), (2, 1)]);
        assert_eq!(rasterize((3, 3), (3, 1)), vec![(3, 3), (3, 2), (3, 1)]);
    }
}

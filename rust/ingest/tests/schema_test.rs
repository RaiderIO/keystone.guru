//! The committed schemas under `schema/` are the ones the Rust types generate
//! (`UPDATE_SCHEMA=1 cargo test` rewrites them), and every fixture validates against them. PHP
//! validates the FactSet and the reference against the same files.

use std::fs;
use std::path::{Path, PathBuf};

use serde_json::{Value, json};

fn crate_dir() -> &'static Path {
    Path::new(env!("CARGO_MANIFEST_DIR"))
}

fn fixtures() -> PathBuf {
    crate_dir().join("tests/fixtures")
}

fn read_json(path: &Path) -> Value {
    serde_json::from_str(&fs::read_to_string(path).unwrap())
        .unwrap_or_else(|error| panic!("{}: {error}", path.display()))
}

fn validator(name: &str) -> jsonschema::Validator {
    jsonschema::validator_for(&read_json(&crate_dir().join("schema").join(name))).unwrap()
}

fn assert_committed(name: &str, schema: &schemars::Schema) {
    let generated = ingest::schema::to_file_contents(schema);
    let path = crate_dir().join("schema").join(name);
    if std::env::var_os("UPDATE_SCHEMA").is_some_and(|value| !value.is_empty()) {
        fs::create_dir_all(path.parent().unwrap()).unwrap();
        fs::write(&path, &generated).unwrap();
    }

    let committed = fs::read_to_string(&path).unwrap_or_default();
    assert!(
        committed == generated,
        "schema/{name} differs from the one the Rust types generate; run `UPDATE_SCHEMA=1 cargo test` and commit it"
    );
}

#[test]
fn fact_set_schema_given_the_rust_types_matches_the_committed_file() {
    assert_committed("factset.schema.json", &ingest::schema::fact_set());
}

#[test]
fn reference_schema_given_the_rust_types_matches_the_committed_file() {
    assert_committed("reference.schema.json", &ingest::schema::reference());
}

#[test]
fn fact_set_schema_given_every_fact_set_fixture_accepts_it() {
    // Arrange
    let validator = validator("factset.schema.json");
    let mut files: Vec<PathBuf> = fs::read_dir(fixtures())
        .unwrap()
        .map(|entry| entry.unwrap().path())
        .filter(|path| {
            let name = path.to_string_lossy();
            name.ends_with(".facts.json") || name.ends_with(".factset.json")
        })
        .collect();
    files.sort();
    assert!(files.len() >= 5, "the fixtures are missing");
    assert!(
        files
            .iter()
            .any(|file| file.ends_with("canonical_encoding.factset.json")),
        "the canonical encoding fixture is validated too"
    );

    for file in files {
        // Act
        let errors: Vec<String> = validator
            .iter_errors(&read_json(&file))
            .map(|error| format!("{}: {error}", error.instance_path()))
            .collect();

        // Assert
        assert!(errors.is_empty(), "{}: {errors:?}", file.display());
    }
}

#[test]
fn reference_schema_given_the_reference_fixture_accepts_it() {
    // Arrange
    let validator = validator("reference.schema.json");

    // Act
    let valid = validator.is_valid(&read_json(&fixtures().join("reference.json")));

    // Assert
    assert!(valid);
}

/// A valid FactSet with one change each that the schema rejects, named.
fn mutated_fact_sets() -> Vec<(&'static str, Value)> {
    let base = read_json(&fixtures().join("spellcounter_counters.facts.json"));
    let mutate = |change: &dyn Fn(&mut Value)| {
        let mut facts = base.clone();
        change(&mut facts);
        facts
    };

    vec![
        (
            "a missing section",
            mutate(&|facts| {
                facts.as_object_mut().unwrap().remove("walkgraph");
            }),
        ),
        (
            "another version",
            mutate(&|facts| facts["version"] = json!(2)),
        ),
        (
            "another extractor",
            mutate(&|facts| facts["spelldata"]["extractor"] = json!("walkgraph")),
        ),
        (
            "a string id",
            mutate(&|facts| {
                facts["createmissingnpc"]["npc_sightings"] =
                    json!([{"dungeon_id": "1", "has_owner": false, "name": null, "npc_id": 1}]);
            }),
        ),
        (
            "a missing nullable key",
            mutate(&|facts| {
                facts["createmissingnpc"]["npc_sightings"] =
                    json!([{"dungeon_id": 1, "has_owner": false, "npc_id": 1}]);
            }),
        ),
        (
            "an unknown counter property",
            mutate(&|facts| {
                facts["spellcounter"]["candidates"] = json!([{
                    "debuff_spell_ids": [], "dungeon_id": 1, "kind": "abandoned_cast",
                    "npc_id": 1, "property": "counter_unknown", "spell_id": 1,
                }]);
            }),
        ),
        (
            "an unknown candidate kind",
            mutate(&|facts| {
                facts["spellcounter"]["candidates"] = json!([{"dungeon_id": 1, "kind": "unknown"}]);
            }),
        ),
        (
            "a negative aura sighting npc id",
            mutate(&|facts| {
                facts["npccharacteristic"]["aura_sightings"] =
                    json!([{"npc_id": -1, "spell_id": 1}]);
            }),
        ),
    ]
}

#[test]
fn fact_set_schema_given_a_malformed_fact_set_rejects_it() {
    // Arrange
    let validator = validator("factset.schema.json");
    let base = read_json(&fixtures().join("spellcounter_counters.facts.json"));
    assert!(validator.is_valid(&base), "the unchanged FactSet is valid");

    for (change, facts) in mutated_fact_sets() {
        // Act
        let valid = validator.is_valid(&facts);

        // Assert
        assert!(!valid, "a FactSet with {change} is accepted");
    }
}

#[test]
fn reference_schema_given_an_immunity_definition_without_buff_spells_rejects_it() {
    // Arrange
    let validator = validator("reference.schema.json");
    let mut empty_definitions = read_json(&fixtures().join("reference.json"));
    empty_definitions["immunity_definitions"] = json!([]);
    let mut empty_buff_spells = read_json(&fixtures().join("reference.json"));
    empty_buff_spells["immunity_definitions"][0]["buff_spell_ids"] = json!([]);

    // Act
    let empty_definitions_valid = validator.is_valid(&empty_definitions);
    let empty_buff_spells_valid = validator.is_valid(&empty_buff_spells);

    // Assert
    assert!(!empty_definitions_valid);
    assert!(!empty_buff_spells_valid);
}

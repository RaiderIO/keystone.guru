//! The Rust FactSet of every committed fixture matches the PHP FactSet committed next to it
//! (`php artisan combatlog:dumpfacts --reference=reference.json`, which a PHPUnit test keeps
//! current).

use std::fs;
use std::path::{Path, PathBuf};

use ingest::reference::Reference;

fn fixtures() -> PathBuf {
    Path::new(env!("CARGO_MANIFEST_DIR")).join("tests/fixtures")
}

#[test]
fn facts_given_every_fixture_matches_the_php_facts() {
    // Arrange
    let reference =
        Reference::from_json(&fs::read_to_string(fixtures().join("reference.json")).unwrap())
            .unwrap();
    let mut logs: Vec<PathBuf> = fs::read_dir(fixtures())
        .unwrap()
        .map(|entry| entry.unwrap().path())
        .filter(|path| path.extension().is_some_and(|extension| extension == "txt"))
        .collect();
    logs.sort();
    assert!(logs.len() >= 5, "the fixtures are missing");

    for log in logs {
        let expected = fs::read_to_string(log.with_extension("facts.json")).unwrap();
        // The run context the queue job passes; DumpFactsTest passes the same
        let (run_key_level, run_affix_ids) = if log.ends_with("npcworth_run_context.txt") {
            (Some(14), Some(vec![9, 152]))
        } else {
            (None, None)
        };

        // Act
        let facts = ingest::facts(&log, &reference, run_key_level, run_affix_ids).unwrap();

        // Assert
        assert_eq!(format!("{facts}\n"), expected, "{}", log.display());
    }
}

#[test]
fn facts_given_an_unknown_challenge_mode_fails() {
    // Arrange
    let reference = Reference::default();

    // Act
    let result = ingest::facts(
        &fixtures().join("npcworth_challenge_mode.txt"),
        &reference,
        None,
        None,
    );

    // Assert
    assert_eq!(
        result.unwrap_err(),
        "Line 4: No dungeon for challenge mode 9001"
    );
}

fn fixture_reference_json() -> serde_json::Value {
    serde_json::from_str(&fs::read_to_string(fixtures().join("reference.json")).unwrap()).unwrap()
}

#[test]
fn reference_given_missing_or_empty_immunity_definitions_fails() {
    // Arrange
    let mut missing = fixture_reference_json();
    missing
        .as_object_mut()
        .unwrap()
        .remove("immunity_definitions");
    let mut empty = fixture_reference_json();
    empty["immunity_definitions"] = serde_json::json!([]);

    // Act
    let missing = Reference::from_json(&missing.to_string());
    let empty = Reference::from_json(&empty.to_string());

    // Assert
    assert!(
        missing
            .unwrap_err()
            .contains("missing field `immunity_definitions`")
    );
    assert_eq!(
        empty.unwrap_err(),
        "Invalid reference: no immunity definitions"
    );
}

#[test]
fn facts_given_a_changed_immunity_definition_in_the_reference_follows_it() {
    // Arrange - a reference whose Divine Shield does not stop harmful auras
    let mut json = fixture_reference_json();
    let definitions = json["immunity_definitions"].as_array_mut().unwrap();
    let divine_shield = definitions
        .iter_mut()
        .find(|definition| definition["property"] == "bypass_divine_shield")
        .unwrap();
    divine_shield["blocks_harmful_auras"] = serde_json::json!(false);
    let reference = Reference::from_json(&json.to_string()).unwrap();

    // Act
    let facts = ingest::facts(
        &fixtures().join("immunitybypass_windows.txt"),
        &reference,
        None,
        None,
    )
    .unwrap();

    // Assert - the Divine Shield debuff bypass the committed facts hold is gone
    let bypasses = facts["immunitybypass"]["bypasses"].as_array().unwrap();
    assert!(!bypasses.iter().any(|row| row["spell_id"] == 940_102));
    assert!(bypasses.iter().any(|row| row["spell_id"] == 940_101));
}

#[test]
fn facts_given_the_canonical_encoding_fixture_serde_json_writes_it_byte_for_byte() {
    // Arrange - `/`, non-ASCII text, U+2028/U+2029, a control character, whole-number and
    // negative-zero floats, an empty map and a map keyed "0"; FactSetCanonicalEncodingTest holds
    // PHP's FactSet::toJson() to the same bytes
    let expected = fs::read_to_string(fixtures().join("canonical_encoding.factset.json")).unwrap();
    let facts: serde_json::Value = serde_json::from_str(&expected).unwrap();

    // Act
    let actual = format!("{facts}\n");

    // Assert
    assert_eq!(actual, expected);
}

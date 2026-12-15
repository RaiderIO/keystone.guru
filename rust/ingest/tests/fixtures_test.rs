//! The Rust facts of every committed fixture match the PHP facts committed next to it
//! (`php artisan combatlog:dumpfacts --reference=reference.json`, which a PHPUnit test keeps
//! current).

use std::fs;
use std::path::{Path, PathBuf};

use ingest::reference::Reference;

fn fixtures() -> PathBuf {
    Path::new(env!("CARGO_MANIFEST_DIR")).join("tests/fixtures")
}

#[test]
fn npc_worth_facts_given_every_fixture_matches_the_php_facts() {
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
    assert!(logs.len() >= 3, "the fixtures are missing");

    for log in logs {
        let expected = fs::read_to_string(log.with_extension("facts.json")).unwrap();

        // Act
        let facts = ingest::npc_worth_facts(&log, &reference, None, None).unwrap();

        // Assert
        assert_eq!(format!("{facts}\n"), expected, "{}", log.display());
    }
}

#[test]
fn npc_worth_facts_given_an_unknown_challenge_mode_fails() {
    // Arrange
    let reference = Reference::default();

    // Act
    let result = ingest::npc_worth_facts(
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

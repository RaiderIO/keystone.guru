//! The `ingest facts` command line, run as the PHP subprocess runs it.

use std::fs;
use std::path::Path;
use std::process::Command;

#[test]
fn facts_given_an_empty_affix_id_list_keeps_it_as_an_empty_list() {
    // Arrange - a segment whose header names the dungeon but no key, so the run context supplies both
    let fixtures = Path::new(env!("CARGO_MANIFEST_DIR")).join("tests/fixtures");
    let log = std::env::temp_dir().join(format!("ingest-cli-test-{}.txt", std::process::id()));
    fs::write(
        &log,
        "11/25/2026 09:54:06.4591  RIO_LOG_VERSION,1,SEGMENT_TYPE,mplus_trash,APP_VERSION,5.0.9,PROCESSOR_VERSION,1,PLATFORM,win32,INSTANCE_ID,9101,DUNGEON_ID,9001,SEGMENT_ID,1,CORRELATION_ID,abc,CHALLENGE_MODE_STARTED_AT,1795596846353,TYPE,trash,CLIENT_SESSION_ID,b328ed5f,COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.1.5,PROJECT_ID,1\n\
         11/25/2026 09:54:07.0002  SPELL_DAMAGE,Player-1-00000001,\"S\",0x511,0x80000000,Creature-0-1-2-3-500001-0000000001,\"T\",0xa48,0x80000000,900001,\"Strike\",0x8,Creature-0-1-2-3-500001-0000000001,0000000000000000,10000,10000,0,0,1470,0,0,0,0,9916,9916,0,4593.88,-5211.15,2514,0.1991,90,100,100,-1,8,0,0,0,nil,nil,nil,AOE\n",
    )
    .unwrap();

    // Act
    let output = Command::new(env!("CARGO_BIN_EXE_ingest"))
        .arg("facts")
        .arg(&log)
        .arg(format!(
            "--reference={}",
            fixtures.join("reference.json").display()
        ))
        .arg("--key-level=14")
        .arg("--affix-ids=")
        .output()
        .unwrap();
    fs::remove_file(&log).unwrap();

    // Assert
    let stdout = String::from_utf8(output.stdout).unwrap();
    assert!(
        output.status.success(),
        "{stdout}{}",
        String::from_utf8_lossy(&output.stderr)
    );
    assert!(stdout.contains(r#""affix_ids":[],"#), "{stdout}");
    assert!(stdout.contains(r#""key_level":14,"#), "{stdout}");
}

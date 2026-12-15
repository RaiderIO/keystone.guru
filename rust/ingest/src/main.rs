//! `ingest facts [--extractor=npcworth] --reference=<file> [--key-level=N] [--affix-ids=a,b] <file>...`
//!
//! Writes the facts of each file as one line of canonical JSON, or an `{"error": ...}` line when a
//! file fails (the message also goes to stderr), exactly as `php artisan combatlog:dumpfacts` does.
//! Exits with 1 when any file failed.

use std::io::{self, Write};
use std::path::Path;
use std::process::ExitCode;

use ingest::reference::Reference;

const USAGE: &str = "Usage: ingest facts [--extractor=npcworth] --reference=<file> [--key-level=N] [--affix-ids=a,b] <file>...";

fn main() -> ExitCode {
    let arguments: Vec<String> = std::env::args().skip(1).collect();
    match run(&arguments) {
        Ok(true) => ExitCode::SUCCESS,
        Ok(false) => ExitCode::from(1),
        Err(message) => {
            eprintln!("{message}\n{USAGE}");
            ExitCode::from(2)
        }
    }
}

fn run(arguments: &[String]) -> Result<bool, String> {
    if arguments.first().map(String::as_str) != Some("facts") {
        return Err("Unknown command".to_string());
    }

    let mut reference_path = None;
    let mut key_level = None;
    let mut affix_ids = None;
    let mut files = Vec::new();
    for argument in &arguments[1..] {
        let Some(option) = argument.strip_prefix("--") else {
            files.push(argument.as_str());
            continue;
        };
        let (name, value) = option.split_once('=').unwrap_or((option, ""));
        match name {
            "extractor" if value == "npcworth" => {}
            "extractor" => {
                return Err(format!(
                    "Unknown extractor {value}, only npcworth is supported"
                ));
            }
            "reference" => reference_path = Some(value.to_string()),
            "key-level" => {
                key_level = Some(
                    value
                        .parse::<i64>()
                        .map_err(|_| format!("Invalid key level {value}"))?,
                );
            }
            "affix-ids" => {
                // An empty list is a run context without affixes, which is not the same as none at all
                affix_ids = Some(
                    value
                        .split(',')
                        .filter(|id| !value.is_empty() || !id.is_empty())
                        .map(|id| {
                            id.parse::<i64>()
                                .map_err(|_| format!("Invalid affix id {id}"))
                        })
                        .collect::<Result<Vec<_>, _>>()?,
                );
            }
            _ => return Err(format!("Unknown option {argument}")),
        }
    }

    let reference_path = reference_path.ok_or("--reference is required")?;
    if files.is_empty() {
        return Err("No files given".to_string());
    }
    let reference_json = std::fs::read_to_string(&reference_path)
        .map_err(|error| format!("Unable to read {reference_path}: {error}"))?;
    let reference = Reference::from_json(&reference_json)?;

    let mut stdout = io::stdout().lock();
    let mut succeeded = true;
    for file in files {
        let line = match ingest::npc_worth_facts(
            Path::new(file),
            &reference,
            key_level,
            affix_ids.clone(),
        ) {
            Ok(facts) => facts.to_string(),
            Err(message) => {
                succeeded = false;
                eprintln!("{message}");
                serde_json::json!({ "error": message }).to_string()
            }
        };
        writeln!(stdout, "{line}")
            .map_err(|error| format!("Unable to write the output: {error}"))?;
    }

    Ok(succeeded)
}

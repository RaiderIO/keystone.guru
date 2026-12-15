//! The JSON Schemas of the FactSet `ingest facts` writes and of the reference it reads, generated
//! from their types. PHP validates both against the committed copies in `rust/ingest/schema/`,
//! which `tests/schema_test.rs` keeps equal to these.

use schemars::generate::SchemaSettings;
use schemars::{Schema, schema_for};

use crate::FactSet;
use crate::reference::RawReference;

/// What `ingest facts` writes, so a `None` field is a required `null`, not an optional key.
pub fn fact_set() -> Schema {
    SchemaSettings::draft2020_12()
        .for_serialize()
        .into_generator()
        .into_root_schema_for::<FactSet>()
}

pub fn reference() -> Schema {
    schema_for!(RawReference)
}

/// The committed form of a schema: pretty-printed, with a trailing newline.
pub fn to_file_contents(schema: &Schema) -> String {
    let mut contents =
        serde_json::to_string_pretty(schema).expect("a schema always encodes to JSON");
    contents.push('\n');
    contents
}

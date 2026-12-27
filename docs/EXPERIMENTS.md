# Experiments

Read the area you are about to work in before you propose or run an experiment: an entry says what was
tried, how it came out, and what has to change before it is worth trying again.

Every experiment gets an entry when it ends, whatever the outcome, in the same PR or a docs PR. One that
is still running is `open`, and is updated when it ends. Keep it short: numbers, PR numbers and paths;
the detail stays in the source that the entry names. This file is as public as its repository, so
nothing private goes in.

Verdicts: `shipped` (in use), `dropped` (measured, not worth it), `parked` (not in use, code or branch
kept), `fact` (how something behaves, nothing to decide), `open` (running or undecided).

An entry, under the heading of its area:

```markdown
- **<The question, or what was tried>** (#<issue or PR>, <date>, <version of what was tested>): `<verdict>`. <The answer in one sentence.>
  - Run: <what was run, how often, compared with what>.
  - Result: <the numbers, and how far they can be trusted>.
  - Try again when: <what has to change first>.
```

## Combat log ingest

- **Can the combat log parser be rewritten in [Blood](https://github.com/anomalyco/blood), and is it faster than Rust?** (#6771, 2026-12-27, Blood 0.0.25 against `wow-combat-log-rs` `ce0787e` on Rust 1.100.1): `open`. It can, and it runs as a static musl binary the way `rust/ingest` does. It is exactly as fast as Rust with the same design, and the language is pre-alpha with no compatibility promise, so it is not for production; a full port continues as an experiment outside this repository.
  - Run: a slice of the parser (timestamp split and parse, the event tokenizer, GUID parsing; 716 lines of Blood) on an 80.6 MB log of 252,652 lines, read once and parsed in memory. Best of 7, three interleaved rounds pinned to one core of an i7-12700H, against the Rust crate through its public API and against a Rust program with the Blood port's design (byte offsets instead of strings, `memchr`, `simdutf8`). The sources were scratch files and are not in the repository.
  - Result: Blood 0.136 s with a field list per line and 0.123 s with one reused list; the Rust twin 0.138 s and 0.124 s; the Rust crate 0.239 s (the whole Rust parser, every event typed: 0.297 s). Rounds differ by under 3%. Checksums over every field are equal on 8 real logs; on 47,199 randomly corrupted lines they differ only for creature GUID parts in PHP's float form, which the port left out. The static musl binary is 206 KB and runs in the `app` image. A build takes 0.5 to 0.9 s (5.5 s the first time for musl) against 2.5 to 5.2 s for Rust. One log format and one machine, so the tie is solid and the last few percent are not.
  - Try again when: for production, Blood promises source compatibility between releases (1.0). Speed is no reason: the 1.8x over the crate comes from the design, which Rust can have too.

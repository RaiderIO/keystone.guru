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

## Page load

Every PR in this area was open on 2026-12-29: `open` here means measured on the PR branch and not in use. When one
is released, compare production with the first entry and update its verdict.

- **What do the most visited pages cost in production, and who asks for them?** (#6857, 2026-12-29, v16.12.0 to v16.13.1): `fact`. The route view page takes the most requests by far, and about 61% of all requests and 63% of server time go to crawlers that name themselves.
  - Run: Sentry traces of production over 7 days, about 1 request in 2,000 sampled and extrapolated.
  - Result, requests a week / p50: route view 328k / 163 ms (about 51 queries, 98 view renders, 24 cache reads); Compendium spell 140k / 100 ms, NPC 66k / 136 ms, activity per day 44k / 134 ms; `/routes/{gameVersion}/{dungeon}` 70k / 160 ms (mean 396, p95 1,143; 49 queries, 135 view renders); `/user/{user}` 64k / 118 ms; `/register` 50k / 84 ms; `/` 44k / 103 ms; `/login` 42k / 75 ms (4 queries, 83 view renders, 27 cache reads); route embed 34k / 140 ms; `/routes/expansion/{expansion}` 4k / 554 ms; `/status` 366k / 28 ms. On Compendium pages people were an estimated 2 to 5% of requests. One sample stands for about 2,000 requests, so the small counts are rough.
  - Try again when: the PRs below are released, with the same query over a full week.
- **Do local page measurements predict production?** (#6829, #6830, #6832, #6836, 2026-12-29, v16.13.1): `fact`. The difference between before and after does, the absolute numbers do not.
  - Run: the "before" numbers of the PRs below next to the production numbers above.
  - Result: a local stack bypasses caches that production has: 34 of the 88 local queries of the route view page do not run in production, and a Compendium page runs about 40 more. A dungeon page counts 15, 29, 63 or 146 queries before any change, depending on the PR's dungeon, its routes and which caches were warm, so numbers of different PRs do not compare. #6830 ran with `APP_ENV=staging` and #6854 bound the real cache service in its script to get warm caches. A local database has no combat log events, so the Compendium was measured on made-up rows. MySQL picks another join order on small tables, so #6829 first filled them to production-like size. Not available in this run: load balancer logs, production Redis, and an `EXPLAIN` on production.
  - Try again when: those production sources can be read, for cache hit rates and for request counts without sampling.
- **Is the view bookkeeping of a route page cheaper after the response?** (#6828, 2026-12-29, PR branch off master after v16.13.1): `open`. Yes: the page no longer waits for it, and a first view takes half the queries.
  - Run: 40 local requests per case on the route view page with the queue faked, bookkeeping queries only; wall time is the median of 200 calls in two interleaved rounds.
  - Result: a first view without a session cookie 6 → 3 queries and 3 → 2 writes; a reload within 30 minutes 3 → 2 queries. Wall time 3.8–6.5 → 2.3–2.8 ms. One round showed 18–28 ms of query time after the response against about 1 ms in the others, cause unknown. In production the bookkeeping is about 14 ms of database time per view; that about 258k lookups and 302k stamp queries a week go away is inferred.
  - Try again when: released; check the route view page's database time and the time spent after the response.
- **What does it save not to count crawlers and floor redirects as views?** (#6846, 2026-12-29, PR branch on top of #6828): `open`. Most of the view writes, inferred from production: about 65% of route views in production carry a crawler's user agent and about 6% are redirects to another floor (Sentry, 7 days, sampled).
  - Run: local bookkeeping queries per kind of request, compared with #6828.
  - Result: a crawler's first request of the day 3 queries and 2 writes → 3 and 1, later that day 3 and 2 → 1 and 0; a redirect without a cookie 2 and 2 → 0 and 0; people unchanged. The check costs about 0.06 ms. Recognition is by user agent only. View counts will grow more slowly, so counts from before and after the release do not compare.
  - Try again when: released; compare the number of `page_views` rows a week.
- **Which index makes the per-pull enemy forces query of the route cards cheap?** (#6829, 2026-12-29, PR branch off master after v16.13.1, MySQL 8.0.46): `open`. `enemies (mapping_version_id, mdt_id, mdt_npc_id, npc_id)`: roughly 15 to 30 times faster with the query unchanged.
  - Run: 18 seeded routes of one dungeon (886 pulls, 2,669 killed enemies), with `kill_zones` filled up to 843k rows and `kill_zone_enemies` to 2.5M; four indexes against none; the result rows of 54 routes compared by md5.
  - Result: no index 351 enemy rows read per killed enemy, 455–506 ms; `(mapping_version_id, mdt_id)` 12 rows, about 30 ms; the chosen index 1 row, 17–33 ms; a functional index on the `coalesce` 12 rows, about 31 ms, because MySQL does not use that part; a wider covering index about 19 ms. The page with cold cards went from 0.61–0.67 to 0.19–0.24 s at 146 queries both times. In production the query was 76% of the dungeon page's database time (mean 463 ms over 16 sampled spans, about 14.1M ms a week). That production uses the same plan, and drops to well under 1M ms a week, is inferred from the matching timings.
  - Try again when: released; check the query's span duration. A cache for the forces was left out: it could save most of the remaining 17–33 ms on a cold page, at the price of staleness or an extra write path.
- **How much of a page is the shared layout?** (#6830, 2026-12-29, PR branch off master after v16.13.1): `open`. 11 of the 25 ms of a guest's `/login` locally went to values read or computed several times per request, or read per guest while all guests share them.
  - Run: guest requests through the HTTP kernel with warm caches, master and branch alternating, 80 to 100 requests per round, median.
  - Result, p50 and queries: `/login` 25 → 14 ms, 4 → 0; `/` 30 → 18 ms, 8 → 3; a dungeon page 47 → 32 ms, 15 → 8; `/about` as admin 25 → 19 ms, 22 → 21. The composer bound to `*` went from 0.085 to 0.008 ms per view, about 6 of the 11 ms. The number of views stayed at 83 on purpose: with a cheap composer, inlining small includes is not worth it.
  - Try again when: released; `/login` in production (p50 75 ms) shows the layout's cost almost alone.
- **Which queries can the Compendium pages do without?** (#6832, 2026-12-29, PR branch off master after v16.13.1): `open`. Rows the page never shows or already has, and the date filter that kept MySQL from using its index; the gain is modest.
  - Run: local, guest, old and new code alternating, 36 requests per cell, median, on made-up data (35,000 NPC spells, 40,000 events per table).
  - Result: spell 64 → 54 queries, 135 → 124 ms; NPC 64 → 59 queries, 134 → 100 views, 158 → 121 ms; activity per day 61 → 59 queries, 171 → 162 ms. The volume of the data is a guess, and the relative gain is larger locally than it will be in production.
  - Try again when: released, or production's event tables can be measured.
- **Does an index on `created_at` speed up the Compendium's event days?** (#6832, 2026-12-29, PR branch off master after v16.13.1): `dropped`. It gained nothing; filtering on a date range lets MySQL use the `(npc_id, created_at)` and `(spell_id, created_at)` indexes that exist.
  - Run: the activity queries on made-up data, 40,000 rows per event table, with and without the index.
  - Result: no gain. Production may hold more rows.
  - Try again when: the event queries are still slow in production after the release, on tables well over 40,000 rows.
- **Can the pages that list routes read only what they show?** (#6833, 2026-12-29, PR branch off master after v16.13.1): `open`. Yes: with warm caches about half the queries or fewer, except on the home page. The time gained is clear on cold caches and on the expansion, season and user pages, not on the home page.
  - Run: local, 137 public routes, guest, production-like caches; cold is one run, warm the median of 30. Query shapes separately on 330,000 made-up routes.
  - Result, warm: dungeon 29 → 16 queries, 60 → 54 ms; user 14 → 4, 66 → 42 ms; expansion 20 → 7, 81 → 60 ms; season 23 → 10, 84 → 65 ms; home 8 → 7, 41 → 50 ms, but 35 ms in two earlier runs, so inconclusive. Cold: home 133 → 49 queries, 191 → 122 ms; season 213 → 67, 329 → 246 ms. The cached season list went from 1,528 to 376 KB. On 330,000 routes the count query went from 31 to 6–7 ms and a season's new routes from 182–191 to 53 ms. The laptop was shared, so trust the query counts over the times.
  - Try again when: released; check the home page's p50 (103 ms) first.
- **What do the repeated reads of the route, its dungeon and its floors cost on the route map pages?** (#6836, 2026-12-29, PR branch off master after v16.13.1): `open`. 6 to 15 queries and roughly 5 to 20 ms per request.
  - Run: local, seeded data, guest, two routes, median of 15 requests in each of three interleaved rounds.
  - Result, route on a facade map: view 88 → 76 queries, 117–126 → 103–109 ms; embed 57 → 42, 84–85 → 72–75 ms; present 54 → 40, 86–89 → 76–80 ms; edit as admin 245 → 230, 314–328 → 309–315 ms. About 11 ms of it was not a query: writing the map context to JSON built every enemy of a pull to keep only its id (12.5 → 1.3 ms).
  - Try again when: a decision on staleness allows caching reference data across requests, which would take about 5 more queries per request.
- **Should the path between a route's pulls be cached?** (#6854, 2026-12-29, PR branch on top of #6836): `dropped`. The calculation could be made cheap enough instead.
  - Run: a cache per version of the route weighed against a cheaper calculation; the latter is measured in the next entry.
  - Result: rejected on design; the PR has no timing of a cache. A key that names all its inputs needs the very queries that are left. A key dropped when the route is edited misses mapping edits and seeder runs, and then shows a path that does not match the pulls.
  - Try again when: the walked path (early access) opens to everyone. It still costs 20 to 170 ms, and what to cache then is the walk searches, not the whole path.
- **Can the path between a route's pulls be calculated cheaply on every view?** (#6854, 2026-12-29, PR branch on top of #6836): `open`. Yes: search only the route's own legs and those to floor switches and transports, because a line through a third pull is never shorter.
  - Run: local, CPU time as the mean of 36 runs in each of two alternating rounds, without reading the pulls themselves; whole requests as the median of 30. The map context of 52 routes (312 files) compared byte for byte.
  - Result: 19 pulls 3.9 → 1.7 ms, 40 pulls 8.4 → 3.9 ms, 74 pulls 26.7 → 5.7 ms, 103 pulls 115.3 → 6.6 ms. View page with warm caches: 42.7 → 40.8 ms at 19 pulls, 63.4 → 42.8 ms at 74. #6836 gives 16 to 21 ms for a 26 pull route most likely because that includes reading the pulls.
  - Try again when: a route with many more pulls, or the walked path, shows up in the route view page's p95.
- **Why does `/mapping` need about 3,000 queries?** (#6856, 2026-12-29, PR branch off master after v16.13.1): `open`. It asked per dungeon and per floor; three grouped queries give the same page without a cache.
  - Run: local, seeded data with 165 active dungeons, 8 rounds alternating old and new code, 24 timed requests per cell, median; the HTML compared for ten viewers.
  - Result: guest 3,037 → 21 queries, 462 → 58 ms of query time, 1,003 → 108 ms response; admin 3,059 → 43 queries, 1,025 → 149 ms. The count no longer grows with the number of dungeons.
  - Try again when: the page's query count grows with the number of dungeons again; a test guards that.
- **How many requests can `robots.txt` take away?** (#6849, 2026-12-29, PR branch off master after v16.13.1): `open`. About a quarter, if every listed crawler obeys.
  - Run: Sentry traces of production, 1 in 2,000 sampled, counted for the 44 AI training, dataset, SEO and unknown crawlers it turns away and for the login, register and translate pages.
  - Result: 338k of 1,358k requests in the last 7 days (25%), 262k of 973k in an average week over 30 days (27%), with a sampling error of about 15%. That they all obey is an assumption; without the three crawlers whose operators say nothing about it the last week comes to about 298k.
  - Try again when: released and the old file, cached for 31 days, is purged; then count the same crawlers again.
- **How many requests go to a second address of the same page?** (#6852 and #6842, 2026-12-29, PR branch off master after v16.13.1): `open`. Roughly 30% of all requests, nearly all from crawlers, which a permanent redirect and a canonical link should bring down.
  - Run: production requests over 14 days, counted by address.
  - Result: about 320k under `/index.php/` and about 840k on a second host name. How much of it disappears is not estimated: a redirect is still a request, only a cheap one, and it depends on how soon crawlers drop the old addresses.
  - Try again when: a few weeks after the release and after the redirect of the second host name, which is separate work.

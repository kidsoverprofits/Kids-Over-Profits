# Network map

Commands, tests and rules for the network map: its data, build, auto rebuild, embeds, years and renames. Read this before working in that area; new commands and rules
for it go here, not in CLAUDE.md. `(kop-pipeline)` = run from that checkout.

```bash
# After editing the network map CSVs or network-overrides.json
(kop-pipeline) node scripts/build-network-graph.js
(kop-pipeline) node scripts/test-network-graph.js
# A facility's most popular name (identification.popularName): the build stamps node.popularName on its node (not when that
# name is another node on the board) and js/network-map/store.js labelByPopularName() makes it the label, the board name
# kept as "now called" / "formerly" / other name. A company's (operator.popularName) is stamped on its node the same way.
# Shows after the next build

# The map rebuilds itself: inc/network-rebuild.php hashes what the build reads (staff, owners, names, years, status,
# consultants) hourly and, when it moves, starts kop-pipeline's build-network-map.yml (sync its tables over SSH, related_facilities among them,
# build, test, commit graph.json + layout.json to kop-data, whose deploy ships them). Status and "Rebuild now" at
# KOP Tools > Map Rebuild. The workflow's repo is KOP_NETWORK_REBUILD_REPO in api/config.local.php or .env
# (kop_network_rebuild_repo()), the token KOP_GITHUB_DISPATCH_TOKEN there (Actions: write on that repo)
php scripts/test-network-rebuild.php            # fingerprint + dispatch, against tmp/prod.sqlite, never calls GitHub
# After editing anything in js/network-map/
node scripts/test-network-modules.js
# The map on facility pages (embed.js + kop_network_map_slice_from_graph, PHP must match focus.js)
node scripts/test-network-embed.js [--php=<Local php.exe>]
node scripts/test-network-timeline.js           # the timeline (store years, timeline.js), seconds
node scripts/test-network-members.js            # the membership lines button (members.js): lines on and off, counts, inks, link natsap=1
# Researched map years reviewed at KOP Tools > Map Years (inc/network-years.php); accepted ones go on the map at once
(kop-pipeline) node scripts/build-years-candidates.js [tmp/years-research]   # results -> js/data/network/years-candidates.json
php scripts/test-network-years.php && python scripts/check-network-years-page.py
# Renamed programs reviewed at KOP Tools > Map Renames (inc/network-renames.php): the rename year splits the two names' years on the map at once
php scripts/test-network-renames.php
# The build's judgement calls (what a name is, who bought whom, which record, which closed name came first, which map name a
# memorial program is) and six curated aliases, answered at KOP Tools > Map Questions (inc/network-questions.php; also a Review
# inbox tab). The build writes them to js/data/network/network-qa.json (kop-data) beside graph.json; an answer is a row of
# {prefix}kop_network_answers, which the build reads as overrides (readAnswers) at the next hourly rebuild, so a question leaves
# the screen once a rebuild has run. An alias answer changes the record at once (past name -> identification.pastNames; own
# program -> off legacy.matchAliases) with Undo. Add a question kind in writeQaQuestions() (build), readAnswers() (build) and
# kop_network_questions_sections() (theme) together.
php scripts/test-network-questions.php

# See the working tree's map in a browser before pushing it
python scripts/preview-network-map.py --shots tmp/map-preview
```

## Network map data

`js/data/network/` (the kop-data repo) holds the Miro board export (`tti_nodes.csv`, `tti_edges.csv`)
and the generated `graph.json` that the network map reads (and `network-qa.json`, the build's open questions). Corrections go in
`network-overrides.json`, never in the CSVs, so the next board export does not
undo them. `staff-movement.csv` holds the reviewed staff moves the build adds
as edges; `node scripts/extract-staff-movement.js` (kop-pipeline) drafts it from the profile
text into `tmp/staff-movement.draft.csv` for comparison. Each build rewrites
`tmp/network-qa.md` (gitignored) listing every row the rules had to guess at.
Facility links are resolved against
`facilities_v2` in `tmp/prod.sqlite` when that mirror is present, and fall back
to the program aggregate otherwise. The build reads `js/network-map/store.js` and
`js/vendor/d3-force.bundle.min.js` from this repo, so a change there is a map change too.

Node kinds: person, facility, parent, association, government, church, investor, marketer, other. `marketer` (2026-11-19,
the GAO-call fixes) is a marketing or referral company: never guessed from a name, set only by `kinds` in
`network-overrides.json` or a Map Questions answer (it is one of the kind question's options). MARKETER under the name.
`investor` (2026-10-25) is a row
of KOP Tools > Investors (`{prefix}kop_investors`, `_links`): the build (addInvestors) draws each as its own name, linked
to every company and program it held, the stake's role and years on the line (edge `provenance: 'investors'`, `years`);
an investor the board already drew by hand (the four behind Sequel, `kind: "investor"` in `network-overrides.json`'s
`nodes`) keeps its node. The kind word under the name is INVESTOR (`canvas.js` KIND_WORDS), the legend row and the
drawer label follow it (`filters.js`, `drawer.js`, `kop_network_map_label()`), and a new kind goes in all four plus
the build's KINDS and `scripts/test-network-graph.js`. The hourly fingerprint covers the two investor tables and
`{prefix}kop_network_answers`.

NATSAP membership (2026-12-28): the build's markMemberships() reads each linked record's `memberships` and `accreditations`
and stamps `natsap: true`, `natsapStatus` ('current' | 'former') and `natsapNote` (the record's dates) on the node; where the
record says nothing the board's own mark (`natsap_member` in the CSV) stands, with no status ("dates not on record"). The
reading rule, natsapEntryStatus(), must match kop_tradeorg_membership_match() in `api/lib-tradeorgs.php`: "last listed" and
"listed 2011-12" are former. A renamed place's two names each take the entry "listed as" that name. Current members' names are
blue, former ones grey-blue (`NATSAP_INK`, `NATSAP_FORMER_INK` in canvas.js). The "Membership lines" button (members.js, focus.setMembers)
puts NATSAP on the board with a dashed line to every member showing, and takes them off again; off is the default. The lines are
made in focus.js (addMemberLines) from node.natsap, never stored, so they join nothing in a route and count in no "+N"; the few the
board drew by hand (store.isTradeLine) are left out of the store's visible lines. No member is brought onto the board by it.
The facility pages' slice leaves the same lines out (kop_network_map_is_trade_line()).
Kept in the link as `natsap=1`.
The hourly fingerprint covers the memberships of records that name NATSAP.
LiteSpeed's copy of /network-map/ is purged once after any change to its files or graph.json (`kop_network_map_purge_deployed()`).

Per-line sources (2026-11-19, optional): connections come from many sources (survivor reports a major one), verified with
LinkedIn, resumes, social media, government reports, industry newsletters, program websites, the Wayback Machine and court
records, not cited per connection; the page note's wording is the owner's, approved 2026-11-19 (owner 2026-11-19: "I'm not filling in a source for each individual data point"). So `cite` is optional, empty shows nothing, and nothing flags a line without one. An edge may carry `cite` (a URL or a short citation, several joined by "; ") and `added: true`
(a line from `network-overrides.json`'s `edges`). `cite` comes from `sources` in the overrides (`[{from, to, source}]`,
matched on the pair of names either way round like `lines`, a lone match only, the wording untouched), from the `source` of an
`edges` or `lines` entry, and from a `source` / `source_url` column in `staff-movement.csv` or the staff lists. The drawer
shows it under the connection ("Source" link for an https address), the open data `network-edges` set has `basis` (what the
line came from: research board, added by hand, profile, staff list, staff moves, relationship or investor record,
`kop_open_data_network_basis()`) and `citation`. The build counts the lines that carry one (`counts.citedEdges`); the page's "Sources and methods" note
says how connections are submitted and verified and quotes no count. Never fill `cite` from KOP's own
files or from HEAL or the wiki: the primary record they point to.

Programs for adults (item 29, owner 2026-11-04): a map name pinned in `network-overrides.json`'s `facilities` to an approved
`related_facilities` record (the build reads those by pin only, never by name) takes that record's years, and when its category is
an adult one (`ADULT_CATEGORIES` in the build: christian-adult-rehabs, young-adult-programs, nursing-homes,
disability-group-homes) the node carries `adult: true` (set only when true; `meta.counts.adult`). It is drawn as ADULT in the
kind word's place under a program's name (`canvas.js` kindWord), has a legend row "Program for adults (ADULT under the name)"
(`filters.js`), and the drawer heads it "Program for adults" (`drawer.js` factsFor); `store.js` copies the flag. An adult
program that is a facility record is moved to Christian Rehabs for Adults first (`seeds/related-moves.json`, `inc/related-move.php`),
as the adult Teen Challenge centers were. A pin is keyed by the board name, or by the map id where two board names are the same
(`gateway-academy-teen-challenge` -> #11099). `scripts/test-network-graph.js` checks the adult marks against the mirror and that
every program linked to Teen Challenge is on the map.

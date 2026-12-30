# Facility and company pages

Commands, tests and rules for the generated /facility/ and /operator/ pages: notes, citations, eras, homes, campuses, operator hubs, merges and renames, investors, inline edit, deferred folds. Read this before working in that area; new commands and rules
for it go here, not in CLAUDE.md. `(kop-pipeline)` = run from that checkout.

```bash
# Generated /facility/ and /operator/ (parent company) pages, against tmp/prod.sqlite
# Facility Profile posts listed in kop_facility_pages_merged_profiles() (hyde, elan, elevations-rtc) print unchanged on their /facility/ page, the post 301s there
php scripts/test-facility-pages.php
# A record's research notes are printed as prose, each sentence with its "source" link, in an "About" section near the top of
# facility and company pages (inc/profile-notes.php; bookkeeping lines become "Also drawn on", rail facts and forum claims stay out).
# Claude writes every page's About (owner, 2026-11-13; the hourly AI drafts are off). The owner reviews each rewrite at
# KOP Tools > About rewrites (inc/about-rewrites-screen.php + inc/about-rewrites.php, js/about-rewrites.js): the page's
# About now beside the rewrite and its survivor quotes, her "Needs you" questions as buttons, research and log folded,
# Publish / Send back to Claude / Undo. A rewrite is the record's write-up draft (kind 'rewrite', kop_record_writeups);
# Publish makes it the About with its sentences as written, puts the quotes on the facility (published, credit, address,
# allegation note; a company's on the program each names) and releases the record's held facts. Tabs: To review,
# Pick next (owner, 2026-11-23: search every program/company page by name, other name, city, state code, company or id,
# with news and lawsuit counts; Flag puts it on kop_ar_next() in the owner's order, with a note; a rewrite coming in takes the flag off),
# With Claude (the owner's flags first, then sent back, or waiting: held facts or a change), Published (each with Undo, which restores About, facts, quotes).
# Company histories (owner, 2026-11-27): every company whose history is a draft (historyStatus 'draft', kop_ar_history_drafts()),
# with its text, sources and review notes; Publish / Undo only flip historyStatus through the pencil's own save
# (kop_ie_operator_save(), operator:<id>:history), so the page and caches refresh as from the pencil.
# Older AI drafts (owner, 2026-11-27): write-up drafts that are not Claude's rewrites (no 'kind', by 'ai', the hourly drafts before
# 2026-11-13; facilities only, newest row per record, kop_ar_older_drafts()), beside the page's About now; Publish as written is
# kop_wu_publish() (Undo kop_wu_undo(), the Review inbox write-up path), Send to Claude flags it on Pick next with a note
# (records with a page only). A rewrite coming in takes it off the tab.
# Picking a batch: write the owner's flags first, top down, before anything else (the note says what to focus on).
# /about-rewrites (.claude/skills/about-rewrites/SKILL.md): list, find, flag/unflag/move from chat, and `work [N]` runs the batch on the flags.
(kop-pipeline) python -I scripts/about-rewrite/pick.py list|find <words>|flag f123 --note ..|unflag|move f123 top   # REST kop/v1/writeups/find and /writeups/flag (research key)
(kop-pipeline) python -I scripts/about-rewrite/send-rewrites.py --flagged         # the records the owner flagged on Pick next, in order, with notes
(kop-pipeline) python -I scripts/about-rewrite/send-rewrites.py --list            # what to write next, and the owner's notes on sent-back ones
(kop-pipeline) python -I scripts/about-rewrite/send-rewrites.py <rec.json ...>    # send finished rewrites as drafts (pilot shape + "page")
php -d extension=pdo_sqlite -d extension=mbstring -d memory_limit=3G scripts/test-about-rewrites.php   # save, answer, publish, undo, send back, company quotes, Pick next search and flags
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-about-rewrites-tabs.php   # Company histories + Older AI drafts tabs, no mirror needed
# A citation with no address links our Woodbury issue copy, the wiki page or a HEAL capture another record gives (kop_facility_pages_cite_url())
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-profile-notes.php [--list] [--id=10347]   # rules on real lines, every record of the mirror
# Citations on those pages read as a small "source" link and nothing more: one that only points back to us (the network map, a page of
# this site; kop_facility_pages_is_own_source()) is not shown, and the Woodbury Reports wording ("Woodbury Reports, May 2007, p. 20") is
# not printed or put in a preview, only the link to our copy of the issue (kop_facility_pages_woodbury_clean(), _tidy_citations(), _cited_html())
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-citation-cleanup.php [--no-db] [--id=9607]   # functions, then real pages from tmp/prod.sqlite
# On every front-end page js/citation-previews.js turns each link reading "source" / "source 2", and each link in a bracket that
# holds only links (the company histories' "([Form 10-K for 2011, SEC](url); [NBC News](url))", bracketGroup()), into a Wikipedia-style superscript
# [n] that jumps to a "Sources" list it adds at the foot of the main column (#kop-sources; on facility/operator pages a
# .kop-fp-section, so it folds like the rest), each entry with ^ / ^ a b backlinks that open a folded section first. Same address,
# same number; "(source; source)." -> ".[1][2]"; a span.kop-fp-src of only citations goes inline (.kop-cite-group) and a rail
# <dd class="kop-fp-src"> is folded into the value's <dd>. Entry text: data-kop-citation-preview, else title, else host + page
# name. Each entry is a proper citation, Wikipedia style ('Author (Date). "Title". Publication.'): the page asks POST
# kop/v1/citations (inc/citation-lookup.php) once per batch, which answers from Woodbury file names (issue, page), the media
# library (title, original site), approved news_submissions (author, date, title, publication; its link or archive_url),
# published lawsuits' document_urls (case, number, court, filed) and published kop_source posts. The news and lawsuit address
# maps are kept an hour (transients kop_cite_news_urls / kop_cite_lawsuit_urls). With no record the entry is the page's text +
# website, or "Archived from the original (site) on <date>" for archive.org. Pages of one PDF (#page=N) are separate sources.
# Later links (JS-drawn pages) are numbered by a MutationObserver. Skipped: a <td> holding only the link (a "Source" column)
# and anything inside class kop-no-cite-numbers.
php -d extension=mbstring -d extension=pdo_sqlite scripts/test-citation-lookup.php   # each kind of record, from tmp/prod.sqlite
# Facility pages show approved serious findings (inspection_highlights), staff with their other industry roles
# (other records' staff lists + network map), incidents as a timeline, and news cards with pictures:
# One event told twice (a record's short "1974: shut down ..." line beside the wiki's fuller one) shows once: same year, not two
# different months, 3+ of their own words shared and 40% of the shorter's (kop_facility_pages_incident_same()); the fuller
# stays, the other's source joins it and its words go in the timeline card ("Also on record"). On the timeline a line
# about a lawsuit on record (suit/court/jury/injunction/sanction words, filed -2..+5 years) goes into that case's card, and
# two lawsuit records of one docket number ("1:2014cv00015" = "1:14-cv-00015", kop_ptl_case_key()) are one card (Claude note #21)
# inc/news-images.php copies each article's share image (else the outlet's logo) into uploads/kop-news-images/, hourly cron
php scripts/test-news-images.php [--live=20]      # parser fixture; --live fetches real articles (needs -d extension=curl)
php api/fetch-news-images.php apply --limit=400 --minutes=25   # on the server (ea-php82): fill the backlog now
php scripts/test-operator-pages.php               # renders every /operator/<slug>/ page to tmp/operator-pages/
# Operator hubs (inc/operator-history.php): /operator/ lists every company (major = 5+ programs, a published history or
# a large map node); each page has a written history (operator.history, draft = admins only, published with the pencil;
# drafts come from seeds/operator-histories.json, which fills only empty records), a year-by-year timeline from the map's
# "operated" years + programs' years + lawsuits + deaths, the map's people, and the documents filed under its programs
# Company timeline minimum (owner, 2026-11-02; kop_ptl_operator() in inc/profile-timeline.php): its programs' openings and
# closings, critical incidents (programs' criticalIncidents, one event per program and year, Fornits left out),
# deaths, leadership changes (top titles with a span of years from {prefix}kop_person_jobs at the company's names + the map's
# lines; one year alone is a sighting), ownership (deals, milestones, investor links with years) and lawsuits. Only what
# happened while the company ran the program (owner, 2026-11-02): nothing from before it took a program over, after it let
# go, or in years the records do not tie to it. Sales and transfers (takeover / "X passed to Y" / "Stopped running"):
# the map's "operated" years, else the program's own operator list ("Aspen Education Group (2000-2014)", the current operator
# after it; kop_ptl_run_years()). A current operator with no year of its own starts when the one before it ended only where an
# approved deal milestone or dated map line between the two says so (Daytona listed YSI until 2016, then Rite of Passage, skipping G4S and TrueCore); the
# same rule names the buyer on the seller's page, else "Stopped running X. Next on record: Y, from a year the records do
# not give". Records that skip owners: (kop-pipeline) python scripts/find-operator-gaps.py.
# Owners and investors typed as text with years ("CIC Partners (majority owner, 2006-2011)") count beside investor links. Review inbox > Company milestones has a Leadership kind for a change no past job dates
(kop-pipeline) python scripts/build-operator-histories.py <slug> ...   # merges those drafts into seeds/operator-histories.json, which is the
                                                # source of truth (--export refreshes kop-pipeline's tmp/ drafts from it); bump
                                                # KOP_OPERATOR_HISTORY_SEED_VERSION to apply (replaces only drafts nobody edited)
php scripts/test-operator-history-seed.php      # fill, replace untouched drafts, keep edited/published, on a temp copy
# Homes and cottages of one program (inc/program-homes.php): each licensed home keeps its record; {prefix}kop_program_homes ties it
# to a program record (never a field in the facility document, which the form's normalizer would drop). KOP Tools > Program Homes
# suggests groups in one state from "Program – Home" names, then (kop_program_homes_prefix_groups()) numbered homes ("Echelon 1/3"), one
# name in several towns, "Program <X> House" names and 3+ records sharing a 2-word start (each card says why, filter by it); an admin confirms each (new or existing program record), Undo deletes
# a record it made if untouched. Program pages list homes + their news/lawsuits/serious findings; homes name their program;
# company pages fold homes under it. Directory, map and search still list homes one by one (docs/PLAN.md)
# Satellite homes of a main facility (names that share nothing): Program Homes > By hand picks the main record and each home; groups.satellite
# words both pages "Satellite homes" / "One of N satellite homes of" (switch per group on Grouped, which also has "Add a home")
# One school on several campuses (groups.satellite = 2, kop_program_homes_is_campus(); Hyde School: Bath ME + Woodstock CT): "Main campus;
# also at ...", "Other campuses", "Another campus of X". Grouped records count as one program for the linker and folders (not a shared name)
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-program-homes.php   # suggestions, group Newport Academy CA, pages, undo, on a temp copy
# Parent companies that are one program (every record carries the company's own name, one state; inc/program-homes-convert.php): Program Homes >
# Companies that are one program converts one: homes grouped under a program record, operator.history printed there (pencil phistory:<id>),
# the company row deleted (saved whole in {prefix}kop_program_conversions), /operator/<slug>/ 301s to the program; exact Undo on the Converted tab
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-program-homes-convert.php [--list]   # converts every suggestion and undoes it on a temp copy
# Separate programs on one campus (inc/campus-programs.php; {prefix}kop_campuses + kop_campus_programs, one campus per record): not homes
# (no record over the others), closer than "Same operator". Program Homes > Same campus / Campus suggestions (one street address, one current
# company, never a rename or homes of one program), "Separate programs on one campus" on a homes suggestion, "Separate programs, one campus"
# on a Merge Duplicates pair (pairs on one campus leave that list). Pages: "On the <campus> with ..." + "Other programs on ..." ('campus', also
# in the app's payload), and they leave "Same operator". Every change logged with the campuses as they were (kop_campus_log): exact Undo
# A program and its academic program (its school) are a campus pair with role 'school' on the school (kop_campus_tie_school()): "Program and its
# academic program" on Merge Duplicates cards (both tabs) or Same campus by hand; pages say "Its academic program: X" / "The academic program of Y"
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-campus-programs.php   # suggestions, tie/join/rename/take off + undo, both pages
# Duplicate facility records (KOP Tools > Merge Duplicates, inc/facility-merge.php + facility-merge-match.php): pairs found
# automatically (same words, one word apart, spelling, company name in front, same street address; renamed programs never),
# merged with one click: doc fields join, every table/JSON/option pointing at the dropped id moves (kop_fmerge_ref_tables(),
# kop_fmerge_json_tables()), its FileBird library moves into the kept folder, its page 301s; exact Undo from the Merged tab.
# A new table holding facility ids goes in kop_fmerge_ref_tables(); files keyed by id read kop_facility_merge_expand_ids()
# Import loads (Woodbury facts.json, Fornits batches, Drive Docs links.json) write the build's old ids back: kop_fmerge_follow_waiting()
# re-points waiting rows of merged-away records after each load and hourly (a Fornits thread link gets the kept record's key)
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-facility-merge.php [--list]   # real merges + undo on an in-memory copy
# --pairs=keep:drop,... runs those merges only (a seeds/facility-merges.json entry before it ships; add -d memory_limit=2G);
# keep:drop@year runs one as a rename, like a seed entry with "rename": {"year": N} (keep = the later name)
# A facility record that is really a company (seeds/record-to-company.json, inc/record-to-company.php): it leaves facilities_v2,
# its links come off, waiting queue rows are unmatched, its page 301s to the company. 'fold': true when the company already exists
# (Aspen Education Group #2, 2026-11-17): its staff become the company's keyExecutives, its notes and incidents the company's notes
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-record-to-company.php   # convert/fold + exact undo on a copy of the mirror
# Careers on facility and company pages read company staff too (keyStaff ceo/founders/keyExecutives in kop_facility_pages_people_index(),
# linked to the company page), so a person listed on a company shows it on every page that lists them
# Renamed programs are never merged as duplicates (a plain merge is refused): Merge Duplicates > Renamed programs (or "Merge as a rename")
# keeps the later name's record with its own years; the earlier name goes to pastNames and keeps its years, status, operator (moved company
# links become 'past') and notes on its legacy.mergedFacilities entry ('rename'), with the keys of what each record listed
# (kop_facility_eras_item_key()). The page cuts by those names (kop_facility_eras_doc_chain()) and an item stays with the name it was filed
# under whatever its date; the map build gives that name its own years; a closure dated in its years never closes the record
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-rename-merge.php [--list]   # Copper Canyon into Sedona Sky + undo on a scratch copy; --list = every renamed pair
# Names and eras in one dialog (inc/facility-eras-editor.php, pencil eras:<id> on the names lines under the title and on "As <name>"
# sections with no pencil of their own): one row per name (record's names, merged renames, map rename-line names, names with a hand-set
# era) with company, from, to. Save writes changed rows to {prefix}kop_name_eras, new/removed/renamed rows to identification.pastNames,
# the rename year to a merged rename's legacy.mergedFacilities entry or to the Map Renames decision (year + swap when both names' years
# put the line the other way), one Undo (erasundo:<token>, option kop_eras_editor_log). The record's own name, merged, map and other
# records' names cannot be removed or renamed there. kop_facility_eras_chain() lays hand-set years and company over the record's/map's
# names, and cuts a record that has neither by its hand-set eras alone (kop_facility_eras_hand_chain())
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-eras-editor.php   # plain / merged-rename / map-line record, save + exact undo, refusals
# Most popular name (identification.popularName, owner 2026-11-11): the name people know it by, picked among the record's own names
# in the names pencil (facility:<id>:names) and the "Names and eras" dialog ('popular', in its Undo; a renamed past name takes the pick
# along). It titles the page and the browser tab; the record's name moves to a names line by what the pick was
# (kop_facility_pages_popular_name_lists(): a past name -> record's name "Now known as"; the currentName -> record's name "Formerly";
# an other name -> "Also known as"). $page['name'] is the shown name, $page['record_name'] the record's own: match on record_name.
# Lists that read only the name column use kop_facility_shown_name($id, $name) (sibling programs, homes, site map); the company page,
# directory cards (both tabs), search and the network map label (build stamps node.popularName, js/network-map/store.js relabels) too.
# The state hub cards (kop_state_attach_v2_names() sets popular_name, js/state-page.js titles the card; folder/news matching keeps the
# tile's own name) and the prose links (inc/content-links.php: the popular name and the currentName match too, the link is labelled
# by the popular name) follow it. Admin screens (finder, Data Manager, review cards, Merge Duplicates) keep the record's name on
# purpose: it is the name admins match, merge and rename by.
# A company's popular name (operator.popularName, 2026-11-13): picked in the company names pencil (operator:<id>:names) among its
# currentName, pastNames and otherNames, kept only while it is one of them (kop_operator_popular_name_clean(), applied on every save).
# kop_operator_pages_index() gives it as 'display' (the page title, company index, search, prose-link label, site map, Woodbury) and
# keeps the record's 'record_display' for the slug, which never moves; kop_operator_page_data() puts the record's name on a names
# line ('current_name' / 'formerly' / 'aka', the facility rule), the app gets 'formerly' too. Search previews, the directory's
# company headings (data-operator-shown; data-operator stays the record's, for matching) and the network map label follow it.
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-popular-name.php   # store + JS normalizer, name lines, both pencils + undo, page, search previews, map label, state hub, prose links, companies
# Investors (inc/investors.php, KOP Tools > Investors): one row per investor ({prefix}kop_investors, kind from Dropdown Lists 'investor-kinds'),
# one per stake in a company or program ({prefix}kop_investor_links: role 'investor-roles', years, detail, source), every change in
# {prefix}kop_investor_log (Undo puts back exactly that change while nothing changed it since). The pages' Investors line is
# kop_inv_fact_items() (a program names its companies' investors too, "of Sequel TSI"); free-text operator.investors /
# identification.investors entries print only while no link has their name, and wait on the screen's "Not linked yet" tab
# (the first admin load after the deploy linked those on file then, kop_inv_maybe_import()). Search (header dropdown, popup, search.php)
# finds them by name through kop_inv_search(): no investor page, so a hit opens the company or program it holds (or held last) a stake in
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-investors.php   # parsing, import, page lines, every write + exact undo, on a scratch copy
# Edit in place (inc/inline-edit.php, js/inline-edit.js): admins get a pencil on every marked element
# (kop_ie_attr('<source>:<what>')) that saves through the source's own save path; a new page or field gets a marker there
php scripts/test-inline-edit.php                  # every facility sent back unchanged is unchanged, edits land, against tmp/prod.sqlite
# Who runs it: identification.currentOperator, else the first company link (kop_v2_operators_for_facilities(), current links
# first, returns 'relationship'). When every link is 'past', kop_facility_pages_latest_operator() names the latest company known
# (links + pastOperators + the map's operator lines): a map line marked current makes it the Operator; else a later year wins
# (map "operated 1999-2004", "(1999-2002)" in pastOperators), a buyer after the company it bought only when years are missing,
# else the first link. The page, cards and JSON-LD word it as the former operator, never "operated by", the rest under
# "Other past operators"; a new place that prints the operator reads $page['operator']['past'] (or the card's past_operators)
# One name, several states (Lakeside Academy: MI Sequel, MN Teen Challenge, UT Youth Health Associates): an item matched by name
# never lands on the record of another state. kop_facility_pages_place_elsewhere() reads "(Kalamazoo, Michigan)" on a lawsuit
# mention or milestone program and a memorial's location; a case linked by id to another record of the same name stays there.
# Such a record's FileBird folder is a same-name folder under its own state or company folder (never another state's or another
# company's, kop_facility_pages_homonym_folder()), shown alone (shortcode merge="own"), not merged with every folder of the name.
# One name shows once on facility and company pages: "Formerly", "Later called", "Also known as" / "Other names" never repeat a name
# between them (or inside one), nor the page's own title or "Now known as". Priority: Formerly, then Later called, then Also known as.
# Names compare by kop_facility_pages_name_key(); every new name list on a page goes through kop_facility_pages_dedupe_name_lists()
# (inc/facility-pages.php, used by the facility and operator page builders), never a hand-made in_array check.
# Closed folds on facility and company pages go out as <template data-kop-defer>, drawn when opened (inc/defer-folds.php,
# js/defer-folds.js fires 'kop:stamped'); a script that sets up pieces once listens for it. data-kop-nodefer keeps a fold whole
php scripts/test-defer-folds.php [--pages=<dir of saved pages>]
# Research by others (inc/outside-research.php, kop_outside_research_projects()): a project about a company gets a boxed
# note under the summary and an "Also see" line on its company page and on each program page it covers ({page slug => its
# page there}; related records' slugs work too). First: the Teen Challenge Research Map (2026-11-02). Add a project there.
```

## Corrections log (/corrections/)

```bash
# What counts as a correction, the Undo checks, and that re-saving every record in tmp/prod.sqlite logs nothing
php -d extension=pdo_sqlite -d extension=mbstring scripts/test-record-corrections.php [--list]
```

- Every fact on a facility or company record that is changed, taken off or moved to another list (a current
  operator filed as a past one) is a row in `{prefix}kop_corrections`, written as the save happens
  (`inc/record-corrections.php`, owner 2026-11-30). New facts are not corrections and are never shown; case,
  spacing and punctuation changes are left off. A staff entry whose new name and role keep every word of the old
  ones and only gain words ("Director" -> "Executive Director", a fuller name) is new detail too: one 'added' row
  holding before and after, never shown, taken back if the entry is put back (owner 2026-12-30). `kop_corrections_specs()` names every compared field: testimony,
  notes, field notes, provenance, legacy and folders are never compared. A new public field that should be
  listed goes there.
- Facility writes are logged inside `kop_facility_save()`. Company writes are logged at each writer
  (`kop_v2_save_operator_project()`, inline edit, data audit, Drive Docs, the operator seed in `inc/admin.php`)
  with `kop_corrections_record_json()`; a new path that writes `kop_operators.json_data` calls it too.
- How a change was made and its source come from `kop_corrections_context_push()` / `kop_corrections_with()`:
  suggestion approval (`batch` suggestion:<id>), data audit (the card's first source, batch data-audit:<key>),
  merges (one "Duplicate record" row, batch merge:<dropped id>), seeds. Those Undos call
  `kop_corrections_undo_batch()`. Any other Undo that re-saves the record is caught by the reversal check: a
  change back within 24 hours marks the row undone (additions are kept that long, never shown, for this).
  A maintenance pass that only reshapes records pushes `array('log' => false)`.
- Shown on /corrections/ (`inc/corrections-page.php`, `templates/corrections.php`, `?record=facility-<id>` or
  `company-<id>`), the `kop/v1/corrections` feed, the open data "corrections" dataset, and as "Corrections to
  this record (N)" in the footer of facility and company pages and the app (payload `corrections_url`,
  `corrections_count`). Admins see Hide from readers on each row (a row that carried something private).
  Who made a change is stored and never shown.


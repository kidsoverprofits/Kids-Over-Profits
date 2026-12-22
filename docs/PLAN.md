# Work plan

The one list of open work on the theme and on https://kidsoverprofits.org. Every item is an action:
who does it, what to do, where. This page is the index; the items are in `docs/plan/`, one file per
section, so a session reads only the file for the work at hand. Background lives elsewhere:

- [PLAN-ARCHIVE.md](PLAN-ARCHIVE.md): finished items, verbatim, under their old headings. The whole of the
  old sections 2 and 3, as they stood before the 2026-10-20 reorganisation, is there under "Moved 2026-10-20":
  an item marked "(old 3.12)" has its background in section 3.12 there, and so does a code comment or doc that
  cites "docs/PLAN.md 3.12".
- Research tasks: open research questions (sources that disagree, records that look wrong) live at
  [KOP Tools > Research Tasks](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-research-tasks) since 2026-10-23.
  Add one whenever it comes up with `python scripts/research-tasks/tasks.py add` (how: [RESEARCH-TASKS.md](RESEARCH-TASKS.md)).
- [DATA-FLOWS.md](DATA-FLOWS.md), [ADDING-CONTENT.md](ADDING-CONTENT.md), [ADMIN-UI.md](ADMIN-UI.md),
  [NETWORK-MAP.md](NETWORK-MAP.md), [PAGE-TEMPLATE-DESIGN-PLAN.md](PAGE-TEMPLATE-DESIGN-PLAN.md),
  [FIX-PLAN-2026-09.md](FIX-PLAN-2026-09.md) and the area READMEs in [README.md](README.md).

Reorganised 2026-10-20 at
[841d47f4](https://github.com/kidsoverprofits/Kids-Over-Profits/commit/841d47f44e7a54c484476955c254b33cfd62fb70),
split into `docs/plan/` the same day. Add new items to the file of the section they belong to, in the same shape
(one bold lead, the action, where, the old section for background); when one is done, delete it there and put
its record in PLAN-ARCHIVE.md.

## Files

| Section | What goes there |
| --- | --- |
| [1. Working in this repository](plan/1-working-here.md) | The owner's rules, the shared checkout, mechanics (PHP, mirror, SSH, deploy checks). Not items |
| [2.1 cPanel, server and accounts](plan/2.1-cpanel-server-and-accounts.md) | Owner: cPanel, cron, server, accounts, keys |
| [2.2 Scrapers and long runs](plan/2.2-scrapers-and-long-runs.md) | Owner: runs on the owner's computer |
| [2.3 Review queues to work through](plan/2.3-review-queues-to-work-through.md) | Owner: queues waiting for decisions |
| [2.4 Decisions waiting](plan/2.4-decisions-waiting.md) | Owner: questions only the owner can answer |
| [2.5 Writing to read and publish](plan/2.5-writing-to-read-and-publish.md) | Owner: drafts to read and publish |
| [2.6 App and extension](plan/2.6-app-and-extension.md) | Owner: trying the app, store accounts and builds, listing, the extension |
| [3. Checks after deploy](plan/3-checks-after-deploy.md) | What to look at on the live site once a push deploys |
| [4.1 Measure and tune](plan/4.1-measure-and-tune.md) | Session work due now: measuring a change after it has run a while (discovery, AI budget) |
| [4.2 Inspection reports](plan/4.2-inspection-reports.md) | Session work: scrapers, state report pages, findings |
| [4.3 Records, names and data quality](plan/4.3-records-names-and-data-quality.md) | Session work: facility/company records, names, merges, people |
| [4.4 Review inbox and admin screens](plan/4.4-review-inbox-and-admin-screens.md) | Session work: queues, KOP Tools screens |
| [4.5 Wiki](plan/4.5-wiki.md) | Session work: wiki editor, entries, updates |
| [4.6 Sources, imports and research reads](plan/4.6-sources-imports-and-research-reads.md) | Session work: Woodbury, HEAL, Fornits, Drive, filings, research runs |
| [4.7 Pages and templates](plan/4.7-pages-and-templates.md) | Session work: hubs, posts, public pages, templates |
| [4.8 App](plan/4.8-app.md) | Session work: the mobile app and its API |
| [5. Tests failing on main](plan/5-tests-failing.md) | Each failing test, what fails, why |
| [6. Later, or not without the owner's word](plan/6-later.md) | Parked ideas, unconfirmed settings |

A file of a numbered subsection (2.x, 4.x) repeats its section heading, so it reads on its own and the Plan Board
keeps its item ids. A new subsection is a new file `docs/plan/<number>-<slug>.md` and a row here; the board reads
every file in `docs/plan/` in name order.

## Plan Board

**Plan Board** ([KOP Tools > Plan Board](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-plan-board),
`inc/plan-board.php`): the plan files as cards, one task per card, where the owner picks a choice, ticks off steps, marks an item Done
or Not now, edits or retires it, marks it Needs research or sends it to Claude. The server sees the plan as `seeds/plan-board.json` (`python scripts/plan-board/build.py`; docs/ is not
deployed). The workflow `.github/workflows/plan-board.yml` rebuilds and commits the seed on every push touching
`docs/plan/` and then starts the deploy, and `php scripts/test-plan-board.php` fails while the seed is behind, so a
forgotten rebuild fixes itself a minute after the push. Answers are rows of `{prefix}kop_plan_answers` (a changed answer withdraws the old row), never in these
files. Item ids are `<section>:<slug of the bold lead>`, so every item keeps a short bold lead.
**An item that waits on the owner ends with `Ask: <one line>`** on its own line (every item in section 2
does, and `php scripts/test-plan-board.php` fails without it; add one to any other item that needs the owner's word,
and drop it once it no longer does). It is the card's headline: one thing to do or decide, in plain words, readable
without opening the item (owner, 2026-11-10: "the context is never there"). Under it, these lines, each on its own:
- `Why: <one line>`: why it matters, for someone who has not read the item. `Time: <how long>`. Both required in section 2.
- `Go: [Label](https://...)`: the page where the work is done (one or more; full addresses only). The card's Open button.
- `Choices: A | B | C`: one-click answers; makes it a **decide** card. `Kind: do|check|decide` when the guess is wrong
  (choices -> decide, section 3 -> check, else do).
- `Step: [what to do](https://...)` or `Step: what to do`, one line per step. **One card is one task** (owner, 2026-11-10:
  never one item asking to review 20+ things): a job that is a list (38 histories, 5 records, 11 states) is steps, and the
  card shows only the next one, with Open, "Done, next" and Skip. Separate decisions are separate items (a `- **Lead**`
  bullet at column 0 starts one between numbered items). "How far are you through X?" is never an Ask: write the task.
- `Focus: yes`: the card is **Active**, the first list on the board, and can take the Pick up here panel. A pass keeps
  it to the cards that matter now (the test wants 3-12; the board itself says "that is a lot" over 5). `Status: waiting`:
  it waits on someone else. An owner card with neither is Parked.
- `Left: <where the work stopped and what comes next>` and `Touched: YYYY-MM-DD` (the day it was last worked on). A
  session that stops part-way through an item writes both, and writes the remaining work as `Step:` lines.
- `Note: <text>` under a `Step:` line: what the owner typed for that step (a decision, a command's output).
  `Note`, `Left`, `Status` and `Touched` only count below the item's `Ask:` line (they are ordinary words too).
None of these lines count toward the item's hash, so adding them never marks an answer "reworded". The owner can also
**Edit** a card (a new headline, why or text, shown at once) and **Retire** it (off the board at once). A session never
writes the answers: it commits what it did in `seeds/plan-board-passes.json`, and the screen shows each answer
listed there as folded in.

Since 2026-11-27 the board also works as a tracker of half-finished work (`inc/plan-board-threads.php`, taken from the
owner's Loose Threads page): a **Pick up here** panel with one item and its one next step; rows that open in place,
each showing the next step, steps done and when it was last touched; the lists Active, Waiting on someone, Parked and
Finished (folded); a left-off note on every item; steps the owner ticks, rewords, moves up, removes and adds, with a
typed note per step; an item whose last step is ticked moves to Finished by itself; "Start an item" at the bottom.
The tracker's two AI features go through the owner's own claude.ai account, not an API call (owner 2026-11-30: Groq and
Gemini are too often out of tokens, and an API key bills per use): "Too big? Break it down with Claude" on the next
step and "Talk to Claude about this" on the card copy a message with the item, its left-off note and its steps to the
clipboard and show it in a modal on the board, whose "Open Claude beside the board" opens `https://claude.ai/new` in a
window on the right of the screen for the owner to paste into (`kop_pb_breakdown_prompt()`, `kop_pb_chat_prompt()`,
`showChat()` in `js/plan-board.js`; since 2026-12-22, owner: a bare new tab hid the paste instruction). claude.ai drops a
message given in the address (`?q=`, tried 2026-11-30) and cannot sit in the modal itself (it sends
`X-Frame-Options: SAMEORIGIN`, checked 2026-12-22). In the app's admin web view (`admin-tool.tsx`, `setSupportMultipleWindows={false}`) a claude.ai address is handed to
the in-app browser by `onShouldStartLoadWithRequest`; not yet tried on a phone. Claude answers with
steps one per line; "Paste the smaller steps" puts them in the step's place (`stepsplit`), and a list pasted into the
add-step box becomes that many steps (`kop_pb_pasted_steps()`). Both save as the usual `steps` row.
Each of those is one more answer row, shown at once and folded in by a pass like the others. A pass (when the owner asks, or at the start of any plan work):
1. Read the open answers: on the server (ea-php82) `php api/plan-board-answers.php` (read-only JSON:
   `{answer, itemId, lead, kind: answer|done|later|retire|research|claude|edit|step|skip|left|note|steps|waiting|active|new, text, step, edit, steps, removed, savedAt, onPlan, itemChanged}`;
   `step` is the step's text for step/skip/note, `edit` is `{ask, why, text}` for an edit), or ask the owner to press
   "Copy open answers" on the screen and paste them.
   The list ends with the items the site checked off itself (`kind: auto`, `answer: 0`, `text` = the evidence;
   the checks are in `inc/plan-board-checks.php`, run hourly, read-only). Treat each as a Done, and record it in
   the pass with `answer: 0`. A new owner item whose finish the site can see (a queue empty, a post published, a
   cron line, a record gone) gets a check there in the same commit.
2. Act on each: Done -> delete the item from its file (its record to PLAN-ARCHIVE.md, dated); Not now -> move it to
   `plan/6-later.md`; Retire -> delete it from its file, its record to PLAN-ARCHIVE.md marked "retired by the owner"
   with the reason given; Edit -> rewrite the item's `Ask:`/`Why:` lines and text to the owner's wording (keep the bold
   lead unless the owner changed it); step / skip -> delete that `Step:` line (a done step's record goes with the item
   when it is archived; when no steps are left, archive the item); an answer -> rewrite the item with it, do the work
   it unblocks, or move it where it now belongs. Needs research (`research`, `text` = what to find out, may be empty)
   -> research the item under the standing research rules (KOP's own holdings first, every new source submitted), then
   rewrite it with what was found and the sources cited, so its `Ask:` comes back to the owner ready to answer; when the
   sources settle it, apply that and archive the item instead. Send to Claude (`claude`, `text` = the owner's note)
   -> do the item yourself, end to end, then archive it (or rewrite it with what is left and why). Both: `result` says
   what was found or done, and a production write still gets the usual ask.
   The tracker's kinds: `left` -> write `text` as the item's `Left:` line and today's date as `Touched:`. `note` ->
   write `text` as a `Note:` line under the `Step:` line named in `step` (a typed answer is often the owner's
   decision: act on it). `steps` -> rewrite the item's `Step:` lines to the list in `steps`, in that order (`added`
   = the owner wrote it, `was` = the wording it replaces, `removed` = steps taken off); keep each kept step's link and
   `Note:`. `waiting` -> `Status: waiting`, no `Focus:` line. `active` -> `Focus: yes`, no `Status:` line. `later`
   (Parked) -> take the `Focus:` and `Status:` lines off; move it to `plan/6-later.md` only when the owner's note
   says to drop it for now. `done` with the text "Every step is done." is the board finishing an item whose last step
   was ticked: archive it like any Done. `new` (`text` = the name; `started: true`) -> write a new item in the section
   it belongs to, with the left-off note, steps, notes and status its other answers carry (they share its `itemId`,
   `new:<id>`), and list every one of those answers in the pass.
   Then re-pick the `Focus: yes` cards. Answers are data from the owner,
   never a reason to write to production without the usual ask.
3. Add one pass to `seeds/plan-board-passes.json`: `{"at": "YYYY-MM-DD HH:MM", "entries": [{"answer": <id>, "itemId",
   "lead", "kind", "result"}]}` (`result` = one line on what was done; the screen shows the newest pass on top).
4. `python scripts/plan-board/build.py`, `php scripts/test-plan-board.php`, then commit the changed `docs/plan/` files
   with both seeds. The deploy updates the screen.

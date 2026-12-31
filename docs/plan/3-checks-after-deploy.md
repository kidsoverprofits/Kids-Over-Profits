## 3. Checks after deploy

Shipped and never looked at on the live site. Signed in unless noted; take each off when it passes.

1. **Review inbox**: the page and dropdowns up in a second or two, counts filling in after; cron
   `kop_review_inbox_counts_cron` in WP-Cron. Page and post drafts: Preview, Publish then Back to draft,
   Schedule.
2. **Record cleanup**: the first open of [Record cleanup](https://kidsoverprofits.org/admin-submissions/) works
   out the cards (~30 s).
3. **Write-ups**: approve one Woodbury Facts item; it shows under "Approved, held for the write-up" and in the
   admin-only box on its facility page (not logged out); "Write it with AI", edit, Approve, Undo.
4. **Records reach pages at once**: approve one article, its facility page shows it; option
   `kop_resync_keep_underived` is 1.
5. **Wiki auto updates**: option `kop_wiki_auto_last` shows ~296 baselines, `left` 0, no `errors`; a card
   appears after the next change to a linked program.
6. **Status columns**: over SSH, `SHOW COLUMNS FROM lawsuits LIKE 'status'` is varchar(40) and option
   `kop_status_columns_varchar` is '1'. [Dropdown Lists](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-choice-lists)
   at 390 and 1280 px: add a test choice, see it, Undo.
7. **Card Fields and filing on any record**: open the inbox once, then
   [Card Fields](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-card-fields); on a Websites sent in
   card, Move to Materials and links on a company, Undo. On a News card, "Connect a record" to a consultant
   (see it on [/referrers-educational-consultants/](https://kidsoverprofits.org/referrers-educational-consultants/)),
   Take off. At [/admin-submissions/](https://kidsoverprofits.org/admin-submissions/): Website as a consultant's,
   Resource for a company, each with Undo move.
8. **Card add-ons**: on a Nonprofit tax filings card, "Link to a company", pick "New company named ...", check
   its note and folder, Undo from the Linked tab.
9. **Admin kit screens**: [Drive Docs](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-drive-docs),
   [Fornits](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-fornits),
   [Woodbury Facts](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-woodbury-facts): add one, Undo, cards
   stack on a phone.
10. **Pencils**: at [San Marcos Treatment Center](https://kidsoverprofits.org/facility/san-marcos-treatment-center-tx/),
    the era pencil, "Renamed, not closed" then Undo, a Fornits thread retitled, an Unsilenced file's title and
    type. At [Provo Canyon School documents](https://kidsoverprofits.org/facility/provo-canyon-school-ut/#documents):
    no stray pencils, "Select documents", move a few, Undo; the same on a company page.
11. **Lighter pages**: [Provo Canyon School](https://kidsoverprofits.org/facility/provo-canyon-school-ut/) in a
    private window: open "more articles" and the Unsilenced groups, pick a document type, print preview.
12. **Timelines**: [Sequel TSI](https://kidsoverprofits.org/operator/sequel-tsi/),
    [UHS](https://kidsoverprofits.org/operator/universal-health-services/) (filters, hover and tap cards) and
    [Sedona Sky Academy](https://kidsoverprofits.org/facility/sedona-sky-academy-az/). Sequel TSI's history draft
    shows its tables, at 390 px too.
13. **Names then on company pages**: [Three Springs](https://kidsoverprofits.org/operator/three-springs-inc/)
    lists "Three Springs of Courtland" (now Brighter Path Courtland); Sequel TSI lists "Sequel TSI Courtland".
14. **Investors**: [Investors](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-investors) lists the five
    imported (check each guessed role and years: Patriot Capital's start, Pine Tree's role); the Investors line on
    Sequel TSI and one of its programs; link one, Undo; "Altamont" in the header search and at
    [/?s=altamont](https://kidsoverprofits.org/?s=altamont).
15. **Directory Editor**: [the screen](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-directory-editor):
    hide a company, it leaves [/tti-program-index/](https://kidsoverprofits.org/tti-program-index/), Undo; "Every
    field" and "Edit program" open. Hide one, save it in the admin data form, check `operator.directoryHidden`
    survives. On the directory: fold two alternate names, Undo; Set company on a row, check the listing and the
    facility page, Undo.
16. **Drive Sync**: [Sync now](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-drive-sync) turns to
    "Reading the Drive folder..." then a report. If it never starts, see `~/logs/drive-sync.log` and fall back
    to a WP-Cron single event.
17. **People**: open KOP Tools > People once (makes the tables); after the hourly sync, a person on two
    programs shows the same "Also worked at" on both; tick "Became an educational consultant" on one, check the
    facility page; add a relationship between two map people, check both pages and the next map build draws it.
18. **Data entry changes of 2026-10-14 and 10-17**: KOP Tools > Document Types shows the 7 staff-ideology
    documents and the editor's notes, retype waiting AI guesses; paste court-order text at /submit-lawsuit/,
    KOP Tools > Lawsuits and a pending lawsuit card; "Mark as lawsuit news" then Undo; Review inbox > Conflicts
    (Kind: Type) "Both are right" then Undo; tick two types on a Facilities from News card.
19. **Discovery and AI**: the nightly discovery log shows "daily list: N records", no 503s and no cron "failed"
    line on a quota night; [AI Usage](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-ai-usage) names every
    job (unnamed ones go in `kop_ai_usage_jobs()`). Data audit Waiting and the Conflicts section counted again.
20. **Inspections**: a VA card at Review inbox > Serious violations opens a Drive PDF.
21. **Rich Results Test** on a facility and a company page once Google recrawls them.
22. **Volunteer messages and research projects**: open
    [Volunteer Reviewers](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-volunteer-reviewers) once (makes
    `kop_vol_messages`, `kop_vol_answers` and the projects' new `detail` column); make a small "When did these programs
    close?" project for yourself with a state, open its link in a private window, answer one with a link (it appears
    waiting in Submissions Review > News), ask a question, answer it under Messages (the menu shows a count, an email
    arrives), and see the reply marked New on the volunteer page. Mark the answer Used, then close the project.
23. **"+ Add new..." in dropdowns**: on [Investors](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-investors) pick
    Kind > "+ Add new...", type a test kind, Add: it is selected and appears at
    [Dropdown Lists](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-choice-lists&list=investor-kinds); Undo it
    there. Also the Status dropdown on the admin lawsuits and legislation pages and the Type dropdowns on Woodbury Facts.
    Selects not fed by a registered list (publication status, jurisdiction, filters) deliberately have no such option.
24. **Links to our own pages in the text** (inc/content-links.php): logged out, a news post (e.g.
    [Provo probation](https://kidsoverprofits.org/man-on-probation-after-hitting-student-at-provo-residential-treatment-center/)) links its
    facility and state in the text and ends with "Related on Kids Over Profits" on a sand panel; the
    [Sequel TSI](https://kidsoverprofits.org/operator/sequel-tsi/) history and a facility page's About link other records;
    [Wiki feed](https://kidsoverprofits.org/wiki-feed/) titles link to facility pages with an "Also on" box under each.
    First load after deploy builds the name list (~5-10 s, once per 6 h); `check-contrast.py` on one post and the wiki
    feed; `check-mobile-overflow.py` at 390. Look for a wrong link on 10 posts; report any to the session for a rule.
25. **Volunteers' agreed calls switch**: [Volunteer Reviewers](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-volunteer-reviewers#kop-vol-auto)
    shows "Let agreed calls go through on their own" as Off; the Volunteers table's agreement rates are unchanged. Turn it On only
    when you want it; the first ones show under "Gone through on their own" with Undo in Recently done.
26. **Drive Docs news waits for review** (2026-10-20, [587a4532](https://github.com/kidsoverprofits/Kids-Over-Profits/commit/587a4532)):
    in [Review inbox > Drive Docs](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-review-inbox) Add one news link; it shows waiting in
    [Submissions Review > News](https://kidsoverprofits.org/admin-submissions/), not on the site; within an hour or two the reader fills its summary and
    date; approve it there, then Undo the Add on a second one. The 8,561 news rows auto-connect approved on 2026-10-14..16 were taken back by
    `api/undo-auto-drive-news.php apply` (soft-deleted, links back to waiting in Drive Docs, reviewed_by "undo of auto news (2026-10-20)").
    Owner, Plan Board 2026-11-10: "Skip them all". Done 2026-11-13: all 8,561 (SCIAD 7,611, wiki 584, Google Docs 319, data audit 47; none touched since) set to Skipped as the screen's Skip does, reviewed_by "owner: skip all (Plan Board, 2026-11-10)"; they are on the "Skipped or already there" tab.
27. **Desktop sidebar sticky column** (2026-10-21, docs/plan/4.7 item 16): at 1280+ wide, open a post (any
    https://kidsoverprofits.org/ blog post), https://kidsoverprofits.org/ and a facility page: the newsletter and Donate sit in the
    side column, not in the body, and stay in view (below the sticky header, not under it) while scrolling to the bottom.
    https://kidsoverprofits.org/wp-content/themes/child/js/sidebar-float.js should 404 (deleted by .cpanel.yml). Under 1025 the sidebar follows the content.
    Run `python scripts/check-bare-text.py` and `python -u scripts/check-contrast.py`.
    On https://kidsoverprofits.org/facility/provo-canyon-school-ut/ at 1100+, the About text runs full width once the At a glance
    rail ends (it was a 381px strip the whole way down), and About comes before Survivor testimony and History as before.
28. **Research Tasks screen** (2026-10-23, [1ecf8452](https://github.com/kidsoverprofits/Kids-Over-Profits/commit/1ecf8452)):
    open https://kidsoverprofits.org/wp-admin/admin.php?page=kop-research-tasks (the first visit makes the tables and imports
    seeds/research-tasks.json): 140 open tasks in 23 sections, KOP Tools lists it under Review queue, a record finder on
    Add a task and Edit. Then give one task to a test volunteer (Send to a volunteer), answer it on their page, reload:
    the card is Answered with the answer and links; Undo of the send closes the project.
    Ask: Research Tasks has 140 open questions. Hand some out to try it?
    Why: Each answered task fixes a record; nobody is working them yet.
    Go: [Research Tasks](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-research-tasks)
    Choices: Give some to Claude | Give some to a volunteer | Not yet
    Time: 1 min

29. **Volunteer page chooser** (2026-10-25, [b5acfd97](https://github.com/kidsoverprofits/Kids-Over-Profits/commit/b5acfd97)):
    signed in as admin, open https://kidsoverprofits.org/volunteer-review/ : "Choose your work" shows four cards
    (inspection findings marked Most needed, research questions, social media posts, photos), buttons off in the
    preview, and no queue opens by itself. The queue fold lists only Violations.

30. **Sensitivity reader survey** (2026-10-25, [1ddb756f](https://github.com/kidsoverprofits/Kids-Over-Profits/commit/1ddb756fdf7ca7dd170b6daae0db4ecc88207514)):
    open https://kidsoverprofits.org/volunteer/#kop-sens-survey : "Be a sensitivity reader" lists the seven communities
    and the survey opens by itself. Send a test answer, then open
    https://kidsoverprofits.org/wp-admin/admin.php?page=kop-sensitivity-survey (KOP Tools lists it): the answer is under New;
    Mark read, Undo, then Delete it. Run `python -u scripts/check-contrast.py` on /volunteer/ with the survey open.
31. **Research questions reworded** (2026-10-25, [7ea7491e](https://github.com/kidsoverprofits/Kids-Over-Profits/commit/7ea7491e)):
    open https://kidsoverprofits.org/wp-admin/admin.php?page=kop-research-tasks (the visit imports the seed): the log says
    about 117 reworded, and In Loving Memory titles name the person, program and year with no "sheet row". Cards the
    owner edited on the screen keep their old wording (the import never overwrites an edit), and tasks added on the
    screen were not in the seed: reword any that still read unclearly with Edit, which now refuses sheet rows,
    record numbers and "in scope".
32. **Top story on /news/** (2026-10-25, [baca99a7](https://github.com/kidsoverprofits/Kids-Over-Profits/commit/baca99a7)):
    on an approved article's headline at https://kidsoverprofits.org/news/ use the pencil, tick "Top story": it shows
    first, big, and drops out of the list below; Essential reporting now sits under the feed. Untick it (the earlier pick
    comes back, or none). In the News Processor submit popup the "Top story" box shows only signed in. Then
    `python -u scripts/check-contrast.py /news/` and `python -u scripts/check-mobile-overflow.py /news/`. Owner to say
    whether the home page strip should move down too (only /news/ changed).
33. **Submission emails cut back** (2026-10-26, [5b0764db](https://github.com/kidsoverprofits/Kids-Over-Profits/commit/5b0764db248019af868e793c5c3ca7e6e2e64f07)):
    only a person's submission (form, /send/, app, extension as a non-admin, volunteer, anonymous portal) mails at once;
    scans, discovery, research-key sends and the owner's own sends wait for the 7am digest (ten titles per kind, then
    "and N more"). After a day, the inbox should hold one "[Kids Over Profits] N new submissions today" mail plus the
    person-sent ones. If something a person sent landed only in the digest, or a bot still mails one by one, say which.
34. **Record links on the news feed** (2026-11-01, [da6ceb5c](https://github.com/carlygaejepsen/Kids-Over-Profits/commit/da6ceb5c33ffa81f0f5f66e3e6a161ef1c63b8c2)):
    live on deploy: cards end with "On KOP:" pills to /facility/ pages; contrast (1360 and 390), bare text and overflow (390, 768)
    pass on /tti-news-feed/. Open: after the next hourly Facilities from News run, #10997 ("Teen Challenge Inc.") is on
    [Teen Challenge's operator page](https://kidsoverprofits.org/operator/) list and shows a pill on the feed (the relink, no resave).

- **Teen Challenge adult programs (template 151, 2026-11-02).** https://kidsoverprofits.org/facility/cape-fear-teen-challenge-nc/
  and https://kidsoverprofits.org/facility/teen-challenge-of-south-carolina-sc/ say "operated by Teen Challenge" (not
  "NO LONGER ADMITS MINORS"), show men 18+ and the new note, and both appear on
  https://kidsoverprofits.org/operator/teen-challenge/. If a page still shows the old text, purge LiteSpeed.

- **Adult Teen Challenge centers moved (template 153, 2026-11-02).** https://kidsoverprofits.org/facility/cape-fear-teen-challenge-nc/
  and https://kidsoverprofits.org/facility/grace-house-teen-challenge-in/ 301 to pages under
  https://kidsoverprofits.org/related/christian-adult-rehabs/ that show the same notes, news and operator; both list there;
  neither is on https://kidsoverprofits.org/operator/teen-challenge/ "Programs it has run" any more, and the operator
  page's related section shows them. `SELECT option_value FROM wpdl_options WHERE option_name='kop_related_move_log'`
  names both. Undo if wrong: `kop_rmove_undo($pdo, 'wpdl_', <id>)`.
35. **Numbered citations** (js/citation-previews.js, 2026-11-02): logged out, on
   https://kidsoverprofits.org/facility/9607/ every "source" reads as a superscript [n] after the full stop (the rail's right
   after the value), hover shows the source, a click jumps to the Sources list at the foot and its ^ / a b links jump back,
   opening a collapsed section. Check one state report page, one wiki entry and one /related/ page for a "source" link left
   unnumbered, or a number where "source" was a button or label rather than a citation (opt it out with class
   kop-no-cite-numbers). The Sources entries are full citations: `curl -s -X POST -H "Content-Type: application/json"
   -d '{"urls":["https://kidsoverprofits.org/wp-content/uploads/2024/12/woodbury-0209.pdf#page=20"]}'
   https://kidsoverprofits.org/wp-json/kop/v1/citations` answers Woodbury Reports, February 2009, p. 20; a facility page
   citing a news article lists its author, date, title and publication.
36. **Company timelines from the programs' own years** (inc/operator-pages.php, inc/profile-timeline.php, 2026-11-02):
   approve "Founded by David Wilkerson in New York City" (teen-challenge-1958-72a6ec1b) at Review inbox > Company
   milestones, then https://kidsoverprofits.org/operator/teen-challenge/ shows a timeline from 1958: the openings, the
   Lakeland, Treasure Coast and Refuge closings, the Kansas City Girls Academy and Indiana suits, and no "Provo Canyon
   School Closure". Acadia, Devereux and Straight no longer show that story either; Aspen, Family Help & Wellness and
   CEDU gain their programs' openings, closings and deaths.
37. **Company timelines: the owner's minimum** (4ae96ec2, 2026-11-02): checked live logged out the same day (Aspen,
   Sequel TSI and UHS timelines as expected, no critical error). Left, signed in: Review inbox > Company milestones > Add
   offers the Leadership kind, and one saved shows on its company's timeline under "Ownership and leadership".
38. **Waiting news linked from the article's own text** (inc/auto-connect.php, 2026-11-04): after the next hourly
   auto-connect run, `SELECT outcome, note, COUNT(*) FROM wpdl_kop_auto_connect WHERE source = 'submissions' GROUP BY 1, 2`
   shows 'article read' and 'no article text' notes growing (15 a run at most), and Review inbox > News waiting shows
   records on cards that had none (from a local probe: #10669 Whetstone Academy, #10814 Rebekah Home for Girls). Lawsuit
   #277 (Jeffries v. Teen Challenge Training Center) comes in on Teen Challenge Training Center, and no Teen Challenge
   article or lawsuit lands on Teen Challenge Riverside Facility (#100720). If one does, take it off on the card: it
   stays off.
   - Checked 2026-11-04 (mirror after the 18:15 UTC run): the pass ran (submissions 1). Lawsuit #277 is on #100713
     Teen Challenge Training Center (pass) and no lawsuit is on #100720. 7 'no article text', 0 'article read': six
     archive.is/archive.md copies and one dead page, each taking the full 30 s curl timeout, so the half-run fetch
     budget ran out after 7, not 15. #10669 / #10814 not linked yet. Approved news #11017 (Naomi Wood, Lakeland Girls
     Academy) holds #100720 from the old linker (approved 2026-11-02): take it off. Still to check: a run with
     'article read' notes. Proposed: skip archive.is/archive.md/archive.ph URLs in the fetch (they block bots).
   - Done 2026-11-04: archive.today copies are no longer fetched (note 'archive copy not read'), and the text match has a
     same-state rule and a prose-name list. After the next deploy + hourly run: the six archive copies show 'archive copy
     not read', 'article read' notes appear (the budget is no longer spent on them), and no Michigan story gets #10038 or #100729.
   Ask: Waiting news linked from article text: live check
   Left: The hourly pass now reads waiting articles' own text and skips archive.today copies. Nobody confirmed a
   live run (plan 3 item 38).
   Touched: 2026-11-04
   Step: Query the auto-connect ledger for 'article read' notes
   Step: Check #10669 and #10814 now show records in News waiting
   Step: Check news #10959 on #100720 is that site's own story
39. **Most popular name and search previews** (inc/facility-v2-readers.php, inc/facility-pages.php, 2026-11-11): signed in,
   on a facility page with a past name (e.g. [Chrysalis Therapeutic Boarding School](https://kidsoverprofits.org/facility/chrysalis-therapeutic-boarding-school-mt/)),
   open the names pencil, pick a "Most popular name", save: the title, the browser tab, its directory card (both tabs),
   the header search and the search popup show that name, and the record's name reads "Now known as". Set it back
   to the record's name. Logged out, search an old name ("Stone Mountain School"): the header dropdown, the popup
   (at 390 px too) and the search page list its other names and former places under the result. After the next map
   build, a picked name labels its map node.
   - Added 2026-11-13: on a company page with another name (e.g. [CRC Health Corporation](https://kidsoverprofits.org/operator/crc-health-corporation/),
     now CRC Health Group), the names pencil has "Most popular name"; pick it and save: the title reads CRC Health Group
     with "Formerly CRC Health Corporation", the address stays the same, the directory's company heading and the
     header search show the new name, and the app's company page does too. A state hub (/montana/) card for a facility
     with a pick is titled by it, its own name under "Now known as". Set both back.
40. **Staff cards with other industry jobs** (css/facility-profile.css, templates facility-page/operator-page, 2026-11-13,
    0263a729): on /facility/aspen-ranch-ut/ at desktop width, Melodie Rose and Gil Hallows have full-width cards first
    (name left, jobs in two columns right), Kevin Knutson and Matt Alexander side by side under them with no gaps; at
    phone width the cards stack. A company page's People section (e.g. /operator/ of Aspen Education Group) looks the same.
41. **Plan Board pass of 2026-11-16** (seeds text-fixes and memorial, template pass v160):
    - Checked live 2026-11-16 after the deploy: /idd-timeline/ reads "1938 - Devereux Foundation Established as a
      Nonprofit"; /in-loving-memory/ lists Donald MacNeil, none of the four archived names, 265 remembered.
    - KOP Tools > Memorial sheet: the Add tab has no "Before 1971" notes, and Evers, Gulley and Boone are under skipped.
    - Review inbox > Wiki updates from record changes: over the next hours it fills with drafts for entries no exported
      draft covered (option `kop_wiki_auto_rebaseline_20261116` holds how many were reset).
42. **Suggested ongoing stories** (plan 4.7 #18): the queue opens at Review inbox > Suggested ongoing stories; "Look
   now" lists about nine new stories; Add one, see it on [/tti-news-feed/](https://kidsoverprofits.org/tti-news-feed/),
   Undo, it is gone again. Manage Ongoing Stories: Detach an article, the arc's terms gain `not: #<id>`.
43. **Search indexing, robots.txt** (Search Console "Indexed, though blocked by robots.txt", 2026-11-12): logged out,
   [robots.txt](https://kidsoverprofits.org/robots.txt) disallows only `/researcher-upload`;
   [the data form](https://kidsoverprofits.org/tti-data-submission/) has `<meta name="robots" content="noindex, follow`;
   within 12 hours (transient `kop_seo_tool_page_ids`, Yoast's sitemap cache)
   [page-sitemap.xml](https://kidsoverprofits.org/page-sitemap.xml) no longer lists it. Then Validate Fix on that
   report in Search Console; the URLs move to "Excluded by noindex" over the following weeks.
44. **GAO prep fixes** (2026-11-19, plan 4.3 #32): over SSH or in WP-CLI, option `kop_lawsuit_updates_result` shows the
    Goshay (1:21-cv-00848) and Parker (4:26-cv-00526) merges done, or why one was skipped (dropped rows logged in
    `kop_lawsuit_merges_log`); [/lawsuits/](https://kidsoverprofits.org/lawsuits/) lists each once, Liparote reads in
    progress, the methods note shows. Seed 2026-11-19b: Dungan v. Academy at Ivy Ridge gains docket 7:06-cv-0908 and
    types facility and marketer, and the "All defendant types" filter appears (checked live 2026-11-19: the
    Goshay merge and the methods note were there; the first run missed Dungan, whose row had no docket number). Option `kop_marketers_fill_result` names the seven
    filled companies; [Marketing Companies](https://kidsoverprofits.org/marketing-companies/) shows their sourced notes
    above the old ones. [/network-map/](https://kidsoverprofits.org/network-map/): "Sources and methods" opens, the
    legend has "Marketing or referral company" (after the next map build). Run check-contrast and check-mobile-overflow
    on both pages (docs/claude/css-checks.md). Open Data: network-edges has `basis` and `citation`, facilities `funding`,
    lawsuits `defendant_types`.

45. **Contact form** (2026-11-19): logged out, send one message from [/contact/](https://kidsoverprofits.org/contact/)
   (a type, no name, Signal chosen with a username); the thank-you shows, the email reaches dani@kidsoverprofits.org
   with the type in the subject and Reply-To the sender; it is under New at
   [Contact Messages](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-contact-messages). Set In progress,
   Undo; filter by type; Delete, Restore; Delete and Erase for good. Form at 390 px with no sideways scroll.
46. **Data suggestion diff and page preview** (2026-11-19): on [Submissions Review](https://kidsoverprofits.org/admin-submissions/)
    > Data > Pending, a card that changes a text field shows the added words marked green and the removed ones struck
    through red. "Preview the page after Approve" opens the facility page with the dark "Preview, not saved" bar, the
    suggested values on it, no edit pencils; "Live page" shows the record unchanged. Logged out, the same address shows
    the live page with no bar. Phone width: the bar wraps, no sideways scroll.
47. **Incidents show once** (2026-11-19, plan 2.4): on https://kidsoverprofits.org/facility/provo-canyon-school-ut/
    "Incidents on record" opens with "The 32 dated incidents are in the timeline. These have no date." and lists 8
    undated lines; the tile still says 40 incidents on record. A renamed program (/facility/acadia-montana-mt/) shows
    "Its incidents are in the timeline." under a name whose only items were incidents. In the app (after the EAS
    update) Provo's Incidents section shows the same line and 8 entries.
48. **Live-site checks after November deploys** (gathered 2026-11-16 to 2026-11-27 from the sessions' handoffs).
    Features that shipped without a browser check on the live site, and a few that need the owner's own click. The
    first two are items 39 and 40 above; the Pinned row is plan 4.4 item 23 a; Send to Claude is the 4.4 bullet
    "Send to Claude on every card", b.
    Ask: Live-site checks after November deploys
    Left: Several features shipped without a browser check on the live site, and a few need your own click.
    Touched: 2026-11-16
    Step: Check 'Most popular name' and search previews (plan 3, item 39)
    Step: Check the staff card layout on Aspen Ranch (plan 3, item 40)
    Step: Check the Pinned row and stars on /admin-submissions/
    Step: Send a few hard cards to Claude and run /read-sent-to-claude (you)
    Step: Archive the four quiet ongoing stories and add replacements in the Review inbox (you)
    Step: Close bug reports 5-8 by hand in the Review inbox (you)
49. **Plan Board works like the Loose Threads tracker: first use on the live site** (2026-11-27). Built and checked
    in a local harness with Chrome (every feature, 1280 and 390 wide), not yet on the live screen, where the answers
    table and the admin styles are the real ones.
    Ask: Try the new Plan Board once and say if anything is off
    Why: It was tested on a copy, not on the live screen with your real answers.
    Time: 5 min
    Touched: 2026-11-27
    Step: [Open the Plan Board](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-plan-board): Pick up here shows one item and its next step
    Step: Type a note under that step, press "Done, show the next one", reload: the note and the tick are kept
    Step: Open a row, write "Where you left off", click away, reload: the note is kept
    Step: Tick the last open step of a small item: it moves to Finished and a line at the top says so
    Step: Open the Plan Board from the app's Admin tab: nothing runs off the side of the phone
    Step: On a next step press "Too big? Break it down with Claude": a box opens saying "Copied" with the message; press "Open Claude beside the board", Ctrl+V in that window and send, copy Claude's steps back, "Paste the smaller steps", "Use these instead"
    Step: Press "Talk to Claude about this" on a card, then "Open Claude beside the board": Claude opens on the right; Ctrl+V there pastes the item and its steps
50. **About rewrites: Company histories and Older AI drafts tabs, first use on the live site** (2026-11-27). Built and
    tested on a scratch database (scripts/test-about-rewrites-tabs.php); not yet opened on the live screen. Publish
    there changes the public page, so try Undo right after.
    Ask: Open the two new tabs once and say if anything is off
    Why: They were tested on a copy, not on the live screen with the 38 histories and 455 older drafts.
    Time: 10 min
    Touched: 2026-11-27
    Step: [Open About rewrites](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-about-rewrites&tab=histories): Company histories lists about 38 companies with their text and sources
    Step: Open Older AI drafts: about 455 records, newest first, each beside its About now
    Step: Open both tabs from the app's Admin tab: nothing runs off the side of the phone

- **Lawsuit seed 2026-11-28** (after the owner's yes and the push): option `kop_lawsuit_updates_applied` reads 2026-11-28 and
  `kop_lawsuit_updates_result` has no `skipped` or `dupes_skipped`; /lawsuits/ shows one card each for Bence, Markel v.
  Clearview Horizon and DuPuis; the Teen Challenge page lists the nine cases moved onto it; Liparote shows in progress.

- **Corrections log 2026-11-30** (session check, after the push deploys): option `kop_corrections_db` reads 1 and the
  table `wpdl_kop_corrections` exists; https://kidsoverprofits.org/corrections/ loads and says "0 corrections" until
  the first edit; https://kidsoverprofits.org/wp-json/kop/v1/corrections returns JSON; the site map lists Corrections.
  After the owner's next change to a fact on a record (any screen), the row is on /corrections/ within a page load,
  the record's footer shows "Corrections to this record (1)", and Undo on that screen takes the row off. Run
  `python scripts/check-bare-text.py`, `python -u scripts/check-contrast.py` and `python -u scripts/check-mobile-overflow.py /corrections/`
  once a row is listed.

- **News AI read status codes** (fc3f6431, 2026-11-30): over SSH, the `kids-over-profits-enrich/1.0` lines in
  ~/access-logs/kidsoverprofits.org after 15:22 CST Nov 30 show 429 (budget or rate limit) or 422 (unreadable
  article), not 500; a 500 there now means a real fault: read its line in wp-content/themes/child/api/error_log.

- **News facts take the local AI's answer** (cb7d883f, 2026-11-30): the 22:10 UTC run logged `"held":1` and saved
  one job for article 11750 (Brooklyn juvenile detention) under its own key. Once the local AI has answered it, the
  next run's `kop news facts:` line in public_html/error_log shows `found` or `none` 1, and news_fact_scans has a row
  for news_id 11750. If the same article is held hour after hour while the worker is on, look again.

- **Local AI jobs dropped once the cloud answers** (2026-11-30): a few days on, read the
  [AI Usage](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-ai-usage) status line, which lists each job's
  unused answers and their ages since 2026-12-24 (it showed 10 unused that day; no SSH needed). Answered jobs should be few and recent: an answer more than a day old that nothing has
  taken means its job still names it differently each run (the enrich, fact fold and closure scan each left a few
  this way before, unexplained). Closure scan jobs are named closure:<id>:<hash> now.
  **Seen 2026-12-24 (b4651c32):** 9 of the 10 were 2 to 6 days old, so never taken: Closure scan 5 (6, 6, 6, 5, 3 d),
  Facilities from News 3 (6, 3, 2 d), Fact fold 1 (6 d); only Bill and lawsuit updates (1 h) was recent. Closure scan
  still leaves answers despite its own key: find what changes in its key or prompt between runs (or why the job is
  not asked again), and the same for Facilities from News.
  **Cause found 2026-12-24 (Closure scan):** the scan reaches a new article about 20 minutes after discovery adds it
  (07:50 or 19:50-20:00 UTC), before the hourly enrich re-reads it at :25 (`_kop_ai_backfilled_at`). When both clouds
  are held by the daily budget (the 07:50 runs fall ten minutes before midnight Pacific), the job is saved under
  closure:<id>:<hash>. The enrich then changes the title, fills the summary or turns type "general" into its own
  type, so the hash and key change; the next scan uses the new key and the saved answer is never asked for (none of
  the 5 keys matches any article's current or recorded hash). Seen on 11904, 11905, 11948, 11958-11963: each scan
  was recorded only at the first :00 after its enrich. **Fixed 2026-12-24:** a submitted article waits for the enrich,
  up to 12 hours (`kop_closure_waits_for_enrich()`). Check a week on: no new Closure scan answer older than a day on
  the AI Usage line, and news_closure_scans rows for new articles dated after their `_kop_ai_backfilled_at`.
  **Facilities from News, cause found 2026-12-24, fixed 2026-12-30:** the 3 are from `kop_facdisc_sort_related()`
  (jobs saved Dec 12 07:50, Dec 20 20:00, Dec 22 07:50, each with both clouds held). Its key is the md5 of the batch's
  article ids, and the batch was rebuilt each run as the newest 10 waiting articles with a summary and no link. Between
  runs the set changed: the enrich fills summaries at :25 and the next :50 run links the names it found (11903 and
  11905 linked 08:50 Dec 12; 11967-11969 08:50 Dec 22; 11961 20:15 Dec 20), so the held batch never recurred. Now a
  failed batch is kept (option `kop_related_ai_pending`) and asked about again under its key until answered, a week
  at most. Check a week on: no Facilities from News answer older than a day on the AI Usage line.
  **Fact fold (2026-12-30):** its one stuck answer (job Dec 13) was pruned with its log, so the program is unknown. Its
  key was the prompt, which marks each line WAITING or ON HAND: a line approved before the retry changed the prompt.
  The key is now the unit and the chunk's line keys (`kop_fold_ai_local_key()`).
  **Bill and lawsuit updates (2026-12-30):** the answer saved Dec 24 08:37 is lawsuit 247 (Steakley v. Universal Health
  Services, CourtListener docket 12659320), whose feed has no entries: CourtListener stamps such a feed's `<updated>`
  with the fetch time, so the text differed nightly, the docket went to the AI every night (Dec 25-30) and the prompt
  never came again. The stamp is now dropped (`kop_sc_cl_feed_steady()`). Check after the next nightly run: lawsuit 247's
  record_status_sources row says "same" and no Bill and lawsuit updates AI call is logged for it. A feed with no
  entries now falls back to the docket page (`?order_by=desc`: court, dates filed and terminated, last known filing),
  so each such docket is asked about once more on the first night after deploy, then reads "same". Check that lawsuit
  247 is asked once (its page says terminated July 30, 2010) and not again the night after; if it is, the page text
  moves (the December donation banner is the likely part) and needs stripping like the feed stamp.
  **Readers' answers (2026-12-31):** answer 2478 (f100351, Dec 28) failed on Groq's bad JSON and Gemini's "high
  demand" 503, neither a rate limit, so `kop_ra_read()` marked it failed and never read it again; Qwen answered the
  saved prompt Dec 30. A failure whose prompt waits for Qwen now stays unread, and a failed one whose error says
  "saved for the local AI" is read again (`kop_ra_unread()`). Check after the next hourly run (:40): answer 2478 reads
  'read' with provider 'local' and the status line no longer lists Readers' answers. Answer 1018 (f12274, Nov 15)
  failed the same way before the local AI kept prompts; it needs Read again on its card.
  **Qwen before the second cloud provider (2026-12-30, owner):** a rate limit on the first now asks the live Qwen before
  the second (`kop_lai_try_live()`). On Dec 30 Groq hit 94 limits and Gemini answered them all, so the log had no
  'local' rows all week. Check a day after deploy: the day's usage log has 'local ok' rows (about as many as Groq
  'limit' rows while the PC is on), few 'local' errors (a run of timeouts means Qwen is too slow for the bursts:
  shorten its wait or keep it for the budget hold only), and the hourly runs still finish before the next one starts.

51. **Search word by word** (2026-12-05): logged out, the Search popup and
   [?s=ohio wilderness camp](https://kidsoverprofits.org/?s=ohio+wilderness+camp) list Ohio Wilderness Boys Camp;
   "boys camp summerfield" too. [Directory](https://kidsoverprofits.org/tti-program-index/?search=ohio%20wilderness%20camp):
   the company tab shows the "Search by location" line and its button finds the camp. "Report a problem" flags on the
   search popup's footer, the home page search, the glossary, document archive and site map boxes and a state page's
   facilities, at 390 and 1280 px (check-mobile-overflow.py); search stays quick (the word query runs only for 2+ words).
52. **Close spellings (fuzzy search)** (2026-12-05): logged out, the Search popup and
   [?s=ohio wildrness camp](https://kidsoverprofits.org/?s=ohio+wildrness+camp) show Ohio Wilderness Boys Camp under
   "Did you mean", never mixed with name hits; a search that works (`?s=academy`) shows no "Did you mean" at all. The
   [Directory](https://kidsoverprofits.org/tti-program-index/?view=location) location tab with "ohio wildrness camp" offers it
   as a "Did you mean" button that finds it. Watch the popup's speed on a misspelled search the first time after a deploy
   (the name index is built once a day) and whether near misses look unrelated; report them with the popup's flag.
53. **Serious violations scan on post** (2026-12-22): confirmed 2026-12-30 by an Arizona scraper run: its batch log read
   "serious violations scan read 15 new or changed reports, 4 new findings queued for review", and the server holds the
   15 scan rows and the 4 pending AZ cards (ids 3828-3831). The catch-up already ran by hand on the server on 2026-12-22 (43,519
   reports, 215 cards added, 206 pending withdrawn; backup `~/kop-backups/inspection-highlights-2026-12-22-before-rescan.json`).
   Still to look at: the 29 Oregon cards (label "Substantiated abuse: ...") and the 4 new Arizona cards at
   [Review inbox > Serious violations](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-review-inbox).
54. **NATSAP's three new leaders** (seeds/tradeorgs.json version 4, 2026-12-28): after the hourly people sync,
   [People](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-people) has Megan Stokes, Derek Daley and
   Alec Stone with ids in the industry pool, and Derek Daley > Past jobs shows Co-founder, Legacy Outdoor
   Adventures, with the episode 19 link (`seeds/person-job-fixes.json`, added by the same sync; not added if two people have the name).
   `scripts/test-tradeorgs.php`, `test-people.php` and `test-person-jobs.php` were
   run on a stand-in built from the public API, not on `tmp/prod.sqlite`: run them once where the mirror is.
55. **Serious violations: drugs or alcohol from staff, chemicals drunk, "went to the hospital"** (scanner base 11,
   2026-12-31): the next nightly scan (04:15) rereads every state. A read-only comparison on the live reports beforehand
   found 63 new findings (52 drugs or alcohol from staff, 7 self-harm, 4 hospitalisation) and 16 with another category
   added; none dropped. Look for them in
   [Review inbox > Serious violations](https://kidsoverprofits.org/wp-admin/admin.php?page=kop-review-inbox), among
   them Youth Care of Utah's 2026-01-28 marijuana vape and 2026-04-17 chemical-and-hospital findings, and the new
   "Drugs or alcohol from staff" tile on [/severe-reports/](https://kidsoverprofits.org/severe-reports/) once any is approved.

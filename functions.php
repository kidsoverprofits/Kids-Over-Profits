<?php
/**
 * Kadence Child Theme Functions
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Modularized Theme Functions
 * 
 * The following files contain the logic previously stored in this functions.php file.
 * This improves maintainability and organization.
 */

// Scheduled jobs run by the server's cron, not by visitors (sets DISABLE_WP_CRON early)
require_once get_stylesheet_directory() . '/inc/server-cron.php';

// Core Utilities & Helper Functions
require_once get_stylesheet_directory() . '/inc/utilities.php';

// Names always capitalised as written, wherever the site recases text (KOP Tools > Proper Names)
require_once get_stylesheet_directory() . '/inc/proper-names.php';

// Dropdown and category lists the owner adds to (KOP Tools > Dropdown Lists; kop_choices())
require_once get_stylesheet_directory() . '/inc/choice-lists.php';

// Inline SVG icons (kop_icon() / kopIcon()), used in place of emojis
require_once get_stylesheet_directory() . '/inc/icons.php';

// "Company" / "Facility" pill for lists that hold both (kop_kind_pill() / kopKindPill())
require_once get_stylesheet_directory() . '/inc/kind-pill.php';

// Shared source citation links and previews
require_once get_stylesheet_directory() . '/inc/citations.php';
// Proper citations for the numbered Sources list (POST kop/v1/citations, js/citation-previews.js)
require_once get_stylesheet_directory() . '/inc/citation-lookup.php';

// heal-online.org is offline: its links go to the Wayback Machine copy
require_once get_stylesheet_directory() . '/inc/heal-archive.php';

// Script & Style Enqueuing
require_once get_stylesheet_directory() . '/inc/enqueue.php';

// Database Connection & Data Retrieval
require_once get_stylesheet_directory() . '/inc/database.php';

// Canonical facility store: normalizer, validator, location text parser
// (pure functions; see docs/FACILITY-SCHEMA.md)
require_once get_stylesheet_directory() . '/inc/facility-store.php';
// Corrections log: facts changed or taken away on facility and company records, logged as they are saved
require_once get_stylesheet_directory() . '/inc/record-corrections.php';
require_once get_stylesheet_directory() . '/inc/facility-v2-readers.php';
require_once get_stylesheet_directory() . '/inc/facility-v2-sync.php';

// REST API Registration & Callbacks
require_once get_stylesheet_directory() . '/inc/rest-api.php';
require_once get_stylesheet_directory() . '/inc/directory-feed.php';
require_once get_stylesheet_directory() . '/inc/country-rest-api.php';

// Admin Menu & Page Rendering
require_once get_stylesheet_directory() . '/inc/admin.php';

// One-time corrections to existing legislation rows (seeds/legislation-updates.json)
require_once get_stylesheet_directory() . '/inc/legislation-updates.php';

// Nightly status checks of bills and lawsuits; changes wait at Review inbox > Bill and lawsuit updates
require_once get_stylesheet_directory() . '/inc/status-checks.php';

// One-time corrections to existing lawsuit rows (seeds/lawsuit-updates.json)
require_once get_stylesheet_directory() . '/inc/lawsuit-updates.php';

// Slug-level 301 redirects for renamed or retired pages
require_once get_stylesheet_directory() . '/inc/redirects.php';

// Generated facility pages (/facility/<slug>/) rendered from facilities_v2
// Unsilenced archive documents KOP lacks, listed on facility and operator pages
require_once get_stylesheet_directory() . '/inc/unsilenced-archive.php';
// ...and those on Surviving Straight Inc. and WWASP Survivors
require_once get_stylesheet_directory() . '/inc/survivor-archives.php';
// Article pictures (share image, else the publication's logo) for the news cards
require_once get_stylesheet_directory() . '/inc/news-images.php';
require_once get_stylesheet_directory() . '/inc/record-events.php';   // kop_record_changed(): one event for every record write
require_once get_stylesheet_directory() . '/inc/facility-pages.php';
// /utah-investigation/<ID>-<date>/: KOP's own PDF of a Utah investigation, which the state publishes only as data
require_once get_stylesheet_directory() . '/inc/ut-investigation-pdfs.php';
// Submissions Review: a facility page drawn as a waiting data suggestion would leave it (?kop_sugg_preview=<id>&entry=<n>)
require_once get_stylesheet_directory() . '/inc/suggestion-preview.php';
// Categories related to the TTI (Christian Rehabs for Adults, Young Adult Programs): facility-shaped records in
// related_facilities, never TTI facilities; pages at /related/<category>/<slug>/
require_once get_stylesheet_directory() . '/inc/related-facilities.php';
// Research notes read as prose with their sources (the About section of facility and company pages)
require_once get_stylesheet_directory() . '/inc/profile-notes.php';
// A renamed program's page cut into one section per name
require_once get_stylesheet_directory() . '/inc/facility-eras.php';
require_once get_stylesheet_directory() . '/inc/operator-pages.php';
require_once get_stylesheet_directory() . '/inc/operator-history.php';
// Year-by-year timelines on company and facility pages; company milestones reviewed in the Review inbox
require_once get_stylesheet_directory() . '/inc/profile-timeline.php';
// Lighter facility and company pages: closed folds drawn only when opened
require_once get_stylesheet_directory() . '/inc/defer-folds.php';
require_once get_stylesheet_directory() . '/inc/program-homes.php';
require_once get_stylesheet_directory() . '/inc/campus-programs.php';
// Parent companies that are really one program of homes, converted into one (KOP Tools > Program Homes)
require_once get_stylesheet_directory() . '/inc/program-homes-convert.php';
// Read-only JSON for the mobile app: kop/v1/facility/<slug>, /operator/<slug>, /news
require_once get_stylesheet_directory() . '/inc/mobile-api.php';

// Inspection highlights: the reviewed severe findings the home page and the
// inspection reports hub show, most recent first
require_once get_stylesheet_directory() . '/inc/inspection-highlights.php';
require_once get_stylesheet_directory() . '/inc/highlight-summaries.php';

// Bug report status emails (shared by inc/admin.php and api/save-bug-report.php)
require_once get_stylesheet_directory() . '/inc/bug-report-notify.php';
// Bug reports the owner sends to Claude Code (/fix-bugs): queue column + kop/v1/claude/bug-reports
require_once get_stylesheet_directory() . '/inc/bug-reports-claude.php';
// The owner's "Tell Claude" notes from any page (admins only; /claude-feedback): kop/v1/claude/feedback
require_once get_stylesheet_directory() . '/inc/claude-feedback.php';

// One-line help for the submission form's collapsed panels
require_once get_stylesheet_directory() . '/inc/form-help.php';

// Admin notifications for public submissions (suggested edits, wiki, news, ...)
require_once get_stylesheet_directory() . '/inc/submission-notify.php';
// "Email me when this is reviewed": one email to the submitter once a decision stands
require_once get_stylesheet_directory() . '/inc/submission-followup.php';
// "Also sign me up for the newsletter" (MailerLite, never ticked by default)
require_once get_stylesheet_directory() . '/inc/newsletter-signup.php';

// "Send to Kids Over Profits" browser extension intake (browser-extension/send-to-kop/)
require_once get_stylesheet_directory() . '/inc/source-submissions.php';
// The News Processor in the extension's reviewer panel: AI read, archive lookup, publish
require_once get_stylesheet_directory() . '/inc/extension-news-processor.php';

// The same intake for the mobile app, public: links and facility information to the review queues
require_once get_stylesheet_directory() . '/inc/mobile-submit.php';
// The app's admin mode: KOP Tools in a web view, signed in with a long cookie (kop/v1/app/*, /app-login/)
require_once get_stylesheet_directory() . '/inc/mobile-admin.php';
// /send/: send a link to KOP from any browser (form + bookmarklet), posts to the mobile submit route.
require_once get_stylesheet_directory() . '/inc/send-page.php';

// Features & Classes (Anonymous Portal, etc.)
require_once get_stylesheet_directory() . '/inc/features.php';

// Homepage Sidebar Widgets
require_once get_stylesheet_directory() . '/inc/widgets.php';

// Kadence content wrapper + sidebar (donate / newsletter widgets) around templates/*.php
require_once get_stylesheet_directory() . '/inc/template-layout.php';

// Site footer on every page: links, Givebutter donate button, copyright
require_once get_stylesheet_directory() . '/inc/site-footer.php';

// Ajax Search Lite live-dropdown integration (KOP database results)
require_once get_stylesheet_directory() . '/inc/ajax-search-lite.php';

// Global search bar REST endpoint (site-wide search widget backend)
require_once get_stylesheet_directory() . '/inc/global-search.php';

// /site-map/: every public page for readers, the quick links in the search popup, and the 404 page's suggestions.
require_once get_stylesheet_directory() . '/inc/site-map.php';

// /how-to-use-this-site/: where to start, the main destinations grouped by what a reader came to do.
require_once get_stylesheet_directory() . '/inc/how-to-use.php';
// /corrections/: the public list of corrections to facility and company records (inc/record-corrections.php logs them)
require_once get_stylesheet_directory() . '/inc/corrections-page.php';
// /questions/: "We have questions about..." one short question at a time about what records lack; answers settle by agreement or in the Review inbox
require_once get_stylesheet_directory() . '/inc/questions.php';
// Sensitivity reader survey on /volunteer/: answers read at KOP Tools > Sensitivity Survey
require_once get_stylesheet_directory() . '/inc/sensitivity-survey.php';
// Contact form on /contact/: every message saved privately and read at KOP Tools > Contact Messages
require_once get_stylesheet_directory() . '/inc/contact-messages.php';
// Cite and print on /facility/ and /operator/ pages, and the press desk on /journalists/
require_once get_stylesheet_directory() . '/inc/press-tools.php';

// Essential reporting: news articles picked as especially good journalism, with a note (/essential-reporting/,
// the news feed and home page strip, flags on facility/company pages, KOP Tools > Essential Reporting)
require_once get_stylesheet_directory() . '/inc/featured-reporting.php';
require_once get_stylesheet_directory() . '/inc/featured-reporting-admin.php';
require_once get_stylesheet_directory() . '/inc/featured-nominations.php';
require_once get_stylesheet_directory() . '/inc/news-top-story.php';
require_once get_stylesheet_directory() . '/inc/story-coverage.php';

// Research & Reports card library (Academia + Government FileBird folders)
require_once get_stylesheet_directory() . '/inc/research-library.php';

// Where to report an abusive therapist or program, state by state. Loaded
// before the resources list, which links to it by KOP_REPORTING_SLUG.
require_once get_stylesheet_directory() . '/inc/reporting-directory.php';
require_once get_stylesheet_directory() . '/inc/glossary.php';
require_once get_stylesheet_directory() . '/inc/glossary-feedback.php';
require_once get_stylesheet_directory() . '/inc/glossary-editor.php';

// Page text edited in wp-admin (KOP Data Tools > Page Text): pages whose words
// live in js/data/pages/<slug>.json, e.g. /indian-boarding-schools/
require_once get_stylesheet_directory() . '/inc/page-text.php';
require_once get_stylesheet_directory() . '/inc/page-text-editor.php';

// Edit in place: a pencil on every piece of text for admins, saving to wherever it lives
require_once get_stylesheet_directory() . '/inc/inline-edit.php';

// The directory's Alternate names table: fold duplicate names of one record (admins)
require_once get_stylesheet_directory() . '/inc/directory-names.php';
// Which company ran a program under which name, set in that table (admins)
require_once get_stylesheet_directory() . '/inc/name-eras.php';
// The facility page's "Names and eras" pencil: every name, its company and years, in one dialog
require_once get_stylesheet_directory() . '/inc/facility-eras-editor.php';

// Indigenous residential schools: their own records, never TTI facilities
// (listed on /indian-boarding-schools/, KOP Data Tools > Indigenous Schools)
require_once get_stylesheet_directory() . '/inc/indigenous-schools.php';
require_once get_stylesheet_directory() . '/inc/indigenous-schools-admin.php';

// Young adult programs (18+): their own records, never TTI facilities
// (listed on /young-adult-programs/, KOP Tools > Young Adult Programs, filled from Woodbury Facts)
require_once get_stylesheet_directory() . '/inc/young-adult-programs.php';
// Marketing companies: /marketing-companies/ from marketers_master (data forms' Marketers tab)
require_once get_stylesheet_directory() . '/inc/marketers.php';
// Trade organizations: /trade-organizations/ from tradeorgs_master (data forms' Trade Organizations tab)
require_once get_stylesheet_directory() . '/inc/tradeorgs.php';
require_once get_stylesheet_directory() . '/inc/young-adult-programs-admin.php';

// Open data: daily bulk downloads of every public dataset (/open-data/)
require_once get_stylesheet_directory() . '/inc/open-data.php';

// The /resources/ list (crisis lines, survivor support, advocacy, reading)
require_once get_stylesheet_directory() . '/inc/resources-list.php';

// Network map data access (graph metadata + facility profile URLs)
require_once get_stylesheet_directory() . '/inc/network-map.php';
// Hourly: start the map build on GitHub when the records it reads change
require_once get_stylesheet_directory() . '/inc/network-rebuild.php';

// Find-by-name box beside every facility id field on the admin screens
require_once get_stylesheet_directory() . '/inc/facility-finder.php';
// Facility name suggestions for the data forms and links for free-text facility lists (providers' referrals)
require_once get_stylesheet_directory() . '/inc/facility-suggest.php';
// Facility closures reported in the news: hourly scan, review queue, confirm sets the status
require_once get_stylesheet_directory() . '/inc/closure-reports.php';
// Facility records linked to state inspection rows whose names differ (KOP Tools > Inspection Links)
require_once get_stylesheet_directory() . '/inc/inspection-links.php';
// What the inspection reports add up to, by company, facility and state (KOP Tools > Inspection Rankings)
require_once get_stylesheet_directory() . '/inc/inspection-rollup.php';
// Pictures in editor content fill the text column or sit centred (css/content-images.css)
require_once get_stylesheet_directory() . '/inc/content-images.php';
// Pull quotes set large in articles: [kop_pullquote], the Pullquote block, "> " in page text (css/pull-quotes.css)
require_once get_stylesheet_directory() . '/inc/pull-quotes.php';
// Links read as words, never as long web addresses (the_content filter + js/url-labels.js)
require_once get_stylesheet_directory() . '/inc/url-labels.php';
// First mentions of facilities, companies, states and glossary terms link to their pages; posts end with "Related on Kids Over Profits".
require_once get_stylesheet_directory() . '/inc/content-links.php';
// An article's real link and its archived copy (news_submissions.archive_url)
require_once get_stylesheet_directory() . '/inc/news-archive-links.php';
// One review inbox for every queue, drawn on the Submissions Review page (inc/review-inbox/ holds a source per queue)
require_once get_stylesheet_directory() . '/inc/review-inbox.php';
require_once get_stylesheet_directory() . '/inc/review-inbox-menu.php';
// A record change drafts an update for its linked wiki entry (hourly; Review inbox > Wiki updates from record changes)
require_once get_stylesheet_directory() . '/inc/wiki-auto-updates.php';
// Duplicate facility records found automatically and merged into one, with Undo (KOP Tools > Merge Duplicates)
require_once get_stylesheet_directory() . '/inc/facility-merge.php';
// Facility records that are really a parent company leave the facility table, their page 301s to the company (seeds/record-to-company.json)
require_once get_stylesheet_directory() . '/inc/record-to-company.php';
// Facility records that belong in a related category (Christian Rehabs for Adults...) move there, their page 301s (seeds/related-moves.json)
require_once get_stylesheet_directory() . '/inc/related-move.php';
// Related records and their articles added on deploy (seeds/related-records.json; first, the elite boarding schools)
require_once get_stylesheet_directory() . '/inc/related-record-seeds.php';
// Research projects by others, linked from the company and program pages they cover
require_once get_stylesheet_directory() . '/inc/outside-research.php';
// A person id for everyone on a staff list, stamped as personId by an hourly sync (KOP Tools > People)
require_once get_stylesheet_directory() . '/inc/people.php';
require_once get_stylesheet_directory() . '/inc/person-jobs.php';   // a person's past jobs, held once (kop_person_jobs)
require_once get_stylesheet_directory() . '/inc/staff-copy-years.php';   // staff years that were only a wiki copy's date (one-time pass)
require_once get_stylesheet_directory() . '/inc/person-relations.php';   // relationships between people (kop_person_relations)
require_once get_stylesheet_directory() . '/inc/people-admin.php';
require_once get_stylesheet_directory() . '/inc/people-merge.php';
require_once get_stylesheet_directory() . '/inc/name-variants.php';
// Facilities that surface in the news and are not in the database: the hourly scan creates their records
require_once get_stylesheet_directory() . '/inc/facility-discovery.php';
// Facilities a state's published list names that our records do not: link, create or dismiss (KOP Tools > State Lists)
require_once get_stylesheet_directory() . '/inc/state-lists.php';
// Personal upload links for trusted researchers sending files of records (KOP Tools > Researcher Uploads, /researcher-upload/)
require_once get_stylesheet_directory() . '/inc/researcher-uploads.php';
// Documents and chunked uploads on those links (KOP Tools > Researcher Documents)
require_once get_stylesheet_directory() . '/inc/researcher-documents.php';
// Where kop-pipeline's load-researcher-kit.py sends kit records (research key, pending review items only)
require_once get_stylesheet_directory() . '/inc/researcher-kit-intake.php';
// Woodbury Reports pages about a program, cut by scripts/woodbury-scan.py, reviewed and filed in its doc library
// PDF first-page covers drawn by the gs program (regenerate tools, Woodbury extracts)
require_once get_stylesheet_directory() . '/inc/pdf-preview.php';
require_once get_stylesheet_directory() . '/inc/woodbury-mentions.php';
require_once get_stylesheet_directory() . '/inc/woodbury-create.php';
require_once get_stylesheet_directory() . '/inc/woodbury-facts.php';
require_once get_stylesheet_directory() . '/inc/about-rewrites.php';          // Claude's About rewrites: drafts, publish, undo, Claude's list
require_once get_stylesheet_directory() . '/inc/about-rewrites-screen.php';   // KOP Tools > About rewrites
require_once get_stylesheet_directory() . '/inc/staff-notes.php';   // KOP Tools > Staff Notes: private notes on a record (own table)
// One shape for every fact (docs/claude/fact-shape.md): rows of every queue and the record's own lines compared like with like; read only
require_once get_stylesheet_directory() . '/inc/fact-shape.php';
// Clear what the record already holds and fold the same fact from several sources into one card, hourly, with Undo (docs/plan/4.4 item 20)
require_once get_stylesheet_directory() . '/inc/fact-fold.php';
// Facts from news articles: an hourly reader proposes what each approved article says that belongs on a record (Woodbury Facts cards + Review inbox > Facts from news)
require_once get_stylesheet_directory() . '/inc/news-facts.php';
// Suggested Ongoing Stories: a daily pass proposes new stories from what several outlets keep covering, archives quiet ones, adds same-event coverage (Review inbox)
require_once get_stylesheet_directory() . '/inc/story-arc-suggestions.php';
// Copies earlier approvals and merges left on facility records (one person twice, a name twice, one event twice), tidied in the review inbox
require_once get_stylesheet_directory() . '/inc/record-cleanup.php';
// Corrections found by checking KOP's data against outside sources (scripts/data-audit.py), approved in the review inbox
require_once get_stylesheet_directory() . '/inc/data-audit.php';
// Federal funding found for programs (js/data/federal-funding/proposals.json), added to records in the review inbox
require_once get_stylesheet_directory() . '/inc/federal-funding.php';
// Nonprofit tax filings (IRS Form 990) of programs and companies (js/data/nonprofit-filings/, kop-pipeline scripts/nonprofit-990.py), linked in the review inbox
require_once get_stylesheet_directory() . '/inc/nonprofit-filings.php';
// State business filings (Florida and Colorado: kop-pipeline scripts/florida-sunbiz.py, colorado-sos.py -> js/data/business-filings/), linked in the review inbox
require_once get_stylesheet_directory() . '/inc/business-filings.php';
// Investors (private equity, lenders) and their stakes in companies and programs: KOP Tools > Investors, the pages' Investors line
require_once get_stylesheet_directory() . '/inc/investors.php';
// In Loving Memory against the owner's "Death Toll" sheet (seeds/memorial-sheet.json), settled at KOP Tools > Memorial sheet
require_once get_stylesheet_directory() . '/inc/memorial-sheet.php';
// The directory's parent company cards: edit, take off, merge, move programs (KOP Tools > Directory Editor), exact Undo
require_once get_stylesheet_directory() . '/inc/directory-editor.php';
// Move or remove a document from the page it shows on (the document tile's pencil)
require_once get_stylesheet_directory() . '/inc/doc-placement.php';
// Links from the owner's Google Docs and Sheets (scripts/gdocs-extract.py), reviewed at KOP Tools > Drive Docs
require_once get_stylesheet_directory() . '/inc/drive-docs.php';
// "Sync now" for the documents in the Drive FileBird folder (api/sync-drive-documents.php in the background), KOP Tools > Drive Sync
require_once get_stylesheet_directory() . '/inc/drive-sync.php';
// The work plan as answerable cards (seeds/plan-board.json from docs/plan/), KOP Tools > Plan Board
require_once get_stylesheet_directory() . '/inc/plan-board.php';
// Open research questions assigned to the owner, Claude or a volunteer (seeds/research-tasks.json), KOP Tools > Research Tasks
require_once get_stylesheet_directory() . '/inc/research-tasks.php';
// What the old Fornits survivor forum says about each facility (scripts/fornits-crawl.py, fornits-process.py), reviewed at KOP Tools > Fornits
require_once get_stylesheet_directory() . '/inc/fornits.php';
// Which job spent the shared Groq/Gemini free quota, and "Check now" (KOP Tools > AI Usage)
require_once get_stylesheet_directory() . '/inc/ai-usage.php';
// The news discovery's daily list (programs with recent trouble + the "Daily news search" switch on each page)
require_once get_stylesheet_directory() . '/inc/discovery-priority.php';
// Imports whose name is exactly one record's connect themselves hourly (Woodbury pages, wiki links, Fornits links, State Lists)
require_once get_stylesheet_directory() . '/inc/auto-connect.php';

// Where each long-form article sits: its trail back to a hub, and what to read next
require_once get_stylesheet_directory() . '/inc/article-parts.php';

// Hub pages that list one category's posts (Editorials, Investigatory Spotlight)
require_once get_stylesheet_directory() . '/inc/hub-posts.php';

// The frame a hub page is assembled in, and each hub's settings
require_once get_stylesheet_directory() . '/inc/hub-shell.php';
require_once get_stylesheet_directory() . '/inc/category-archive.php';

// Utility page presentation and legal document metadata
require_once get_stylesheet_directory() . '/inc/utility-pages.php';
require_once get_stylesheet_directory() . '/inc/legal-documents.php';

// The Document Archive: featured reports, collections, every program A to Z
require_once get_stylesheet_directory() . '/inc/document-archive.php';
// Document types (handbook, inspection report, legal filing...): /documents/<type>/, tile chips, KOP Tools > Document Types
require_once get_stylesheet_directory() . '/inc/doc-types.php';
require_once get_stylesheet_directory() . '/inc/news-clippings.php'; // OCR text of news clippings + their articles
require_once get_stylesheet_directory() . '/inc/doc-types-admin.php';
// Rules and practices read from programs' own handbooks (kop-pipeline scripts/doc-text.py), reviewed in the review inbox, on facility pages
require_once get_stylesheet_directory() . '/inc/program-practices.php';
// Readers' free-text answers on /questions/ as testimony (their words, spelling fixed), reviewed in the review inbox, on facility pages under "Survivor testimony"
require_once get_stylesheet_directory() . '/inc/reader-accounts.php';
// What industry professionals say on their own podcasts (kop-pipeline scripts/podcast-facts.py), reviewed in the review inbox, admins only
require_once get_stylesheet_directory() . '/inc/podcast-statements.php';

// The pieces a long-form page is assembled from: era header, collapsible
// section, sources, "Why this matters" - as functions and as shortcodes
require_once get_stylesheet_directory() . '/inc/article-pieces.php';

// Keeps crawlers out of the staging copy of the site
require_once get_stylesheet_directory() . '/inc/staging-links.php';

// robots.txt: every Disallow line inside the "User-agent: *" group (pages kept out of search use noindex)
require_once get_stylesheet_directory() . '/inc/robots.php';
// Search engines: other names in titles, structured data, missing descriptions, share image (docs/PLAN.md 3.24)
require_once get_stylesheet_directory() . '/inc/seo.php';
// KOP Tools > SEO Audit: the crawl's titles, descriptions and breadcrumbs per sitemap page, problems flagged (read-only)
require_once get_stylesheet_directory() . '/inc/seo-audit.php';
// KOP Tools > SEO Descriptions: drafted Yoast descriptions and keyphrases, stored only when the owner approves (exact Undo)
require_once get_stylesheet_directory() . '/inc/seo-drafts.php';

// Featured and in-article photos placed from seeds/page-images.json
require_once get_stylesheet_directory() . '/inc/page-images.php';

// Program wiki entries: contact is the r/troubledteens modmail (saved entries rewritten once)
require_once get_stylesheet_directory() . '/inc/wiki-contact.php';

// Celebrity and viral articles already on file get their tag once (collapsed on facility and company pages)
require_once get_stylesheet_directory() . '/inc/news-aside-tags.php';

// Articles about criminal cases against program staff get Arrest / Trial / Staff Misconduct once
require_once get_stylesheet_directory() . '/inc/news-justice-tags.php';

// "Staff Arrest" articles that report no staff arrest get the right type once
require_once get_stylesheet_directory() . '/inc/news-type-fixes.php';

// Story groups ("Also covered by") re-clustered once when the matching rules change
require_once get_stylesheet_directory() . '/inc/news-regroup.php';

// Articles that name a program only in passing: news_facility_links.passing, listed apart on the pages
require_once get_stylesheet_directory() . '/inc/news-passing.php';

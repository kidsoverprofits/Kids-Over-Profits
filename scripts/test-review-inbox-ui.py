"""
Browser test for the review inbox (js/review-inbox.js, css/review-inbox.css).

Draws the Submissions Review page's markup with the real stylesheets and
script, answers kop/v1/review-inbox/* from fixtures, and checks: the page
opens on "Just in" (people's cards to approve here, the daily news scans and
the imports folded as counts), the queues sit in area tabs with counts and
"Find a queue", a queue opens with its cards, category and tags
save from the card, Edit details saves and runs "Fill empty fields with AI",
an action shows its message and Undo, the page's own cards get the quick
row, and nothing is wider than a phone screen. Screenshots go to --shots.

    python scripts/test-review-inbox-ui.py [--shots tmp/review-inbox-ui]
"""
import argparse
import json
import pathlib
import sys

from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
BASE = "https://inbox.test/"
REST = BASE + "wp-json/kop/v1/review-inbox/"

PAGE = """<!doctype html><html><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/css/colors.css"><link rel="stylesheet" href="/css/admin-submissions.css">
<link rel="stylesheet" href="/css/review-inbox.css"></head>
<body style="background:#F2EEDF;margin:0;padding:16px">
<div class="admin-submissions-page"><div class="admin-submissions-container">
<header class="admin-header"><h1>Submissions Review</h1><div class="admin-stats" id="adminStats"></div></header>
<div class="admin-controls">
  <div class="filter-controls">
    <input type="hidden" id="typeFilter" value="news">
    <div class="submission-tabs type-tabs" role="tablist">
      <button type="button" class="submission-tab is-active" data-type="news">News <span class="tab-count" data-count-for="news">2</span></button>
      <button type="button" class="submission-tab" data-type="lawsuit">Lawsuits <span class="tab-count" data-count-for="lawsuit"></span></button>
    </div>
  </div>
  <div class="filter-controls"><input type="hidden" id="statusFilter" value="submitted"><div class="submission-tabs status-tabs"><button type="button" class="submission-tab is-active">Pending</button></div>
    <label for="originFilter">Came from:</label><select id="originFilter" class="origin-filter"><option value="">Everywhere</option></select>
    <button type="button" id="refreshBtn">Refresh</button></div>
  <div class="bulk-actions"><button type="button">Approve selected</button></div>
</div>
<div class="submissions-list-container"><div id="submissionsList" class="submissions-list"></div></div>
</div></div>
<script>window.kopReviewInbox = {rest: %REST%, nonce: "n"};</script>
<script>window.kopRefreshes = 0; document.addEventListener('click', function (e) { if (e.target.id === 'refreshBtn') window.kopRefreshes++; });</script>
<script src="/js/url-labels.js"></script>
<script src="/js/review-inbox.js"></script>
<script>
setTimeout(function () {
  var c = document.createElement('div');
  c.className = 'submission-card is-pending'; c.dataset.id = '546';
  c.innerHTML = '<div class="submission-header"><h3>Teen dies at ranch</h3><span class="status-badge">submitted</span></div>' +
    '<div class="submission-meta"><span>Some Paper</span><span>Reporter Name</span><span>expose</span></div>' +
    '<p><a href="https://example.com/x">https://www.theguardian.com/education/2026/oct/12/boarding-schools-child-on-child-sexual-abuse-safeguarding-report</a></p>' +
    '<p>Antidisestablishmentarianismwordwithoutanybreakpointsatall</p>' +
    '<div class="submission-footer"><button type="button" class="btn-view">View Details</button></div>';
  document.getElementById('submissionsList').appendChild(c);
}, 50);
</script>
</body></html>""".replace("%REST%", json.dumps(REST))


def closure_item(status="pending", stage="closed", name="Sunrise Ranch", message=None, key="36"):
    acts = ([{"id": "apply", "label": "Confirm closure", "style": "approve",
              "params": [{"name": "end_year", "label": "End year", "type": "number", "value": "2024"}]},
             {"id": "dismiss", "label": "Dismiss", "style": "reject", "help": "Nothing on the site changes."}]
            if status == "pending" else [{"id": "undo", "label": "Undo", "style": "undo"}])
    return {
        "key": key, "title": name, "subtitle": "Closed, 2024-05-01 · Utah", "created": "2026-09-30 10:00:00",
        "url": "https://www.ksl.com/article/50912345/utah-youth-ranch-closes-after-state-investigation",
        "text": '"The ranch closed its doors on May 1."', "status": status,
        "status_label": "To review" if status == "pending" else "Confirmed",
        "facility": {"id": 12, "name": "Sunrise Ranch (Hurricane, UT)", "url": "https://inbox.test/facility/sunrise-ranch-ut/"},
        "fields": [
            {"name": "program_name", "label": "Program name", "type": "text", "value": name},
            {"name": "facility_id", "label": "Facility", "type": "facility", "value": 12},
            {"name": "stage", "label": "What happened", "type": "select", "category": True, "value": stage,
             "options": {"closed": "Closed", "closing": "Announced closing", "suspended": "Suspended"}},
            {"name": "closure_date", "label": "Closure date", "type": "text", "value": ""},
            {"name": "notes", "label": "Notes", "type": "textarea", "value": ""},
        ],
        "actions": acts, "moves": [], "links": [], "tags": ["follow up"],
        "audio": [{"label": "Stories from the Field, Episode 95 (at 0:06:13)", "url": "https://traffic.libsyn.com/test.mp3#t=373"}],
        "details": [{"label": "Facility status now", "value": "Open"}],
        "compare": {"heads": ["This report", "The record"], "rows": [{"label": "Status", "values": ["Closed", "Open"], "differs": True}]},
        "preview": {"label": "Show the article", "url": "https://inbox.test/preview.html"},
    }


def nom_item(status="nominated"):
    acts = ([{"id": "feature", "label": "Approve: feature it", "style": "approve",
              "params": [{"name": "note", "label": "Note shown with it (optional)", "type": "textarea", "optional": True,
                          "value": "The Missoulian found 58 complaints in 12 years and no sanctions."}],
              "help": "Puts this article on the Essential reporting page with the note in the box."},
             {"id": "pass", "label": "Reject: pass over", "style": "reject", "help": "Nothing on the site changes."}]
            if status == "nominated" else [{"id": "undo", "label": "Undo", "style": "undo"}])
    return {"key": "682", "title": "12 years, 58 complaints, no sanctions at Montana residential programs",
            "subtitle": "Missoulian · Lucy Tompkins and Seaborn Larson · 2019", "url": "https://missoulian.com/a",
            "text": "Over a 12-year period, private residential programs for youth in Montana accumulated 58 complaints.",
            "status": status, "status_label": "Nominated" if status == "nominated" else "Featured", "fields": [], "moves": [], "tags": [],
            "details": [{"label": "Why it was nominated", "value": "Missoulian series, 2019."}], "links": [], "actions": acts}


NEWS = {
    "key": "546", "title": "Teen dies at ranch", "status": "submitted", "status_label": "submitted", "url": "https://example.com/a",
    "fields": [{"name": "article_title", "label": "Title", "type": "text", "value": "Teen dies at ranch"},
               {"name": "article_type", "label": "Category", "type": "select", "category": True, "value": "general",
                "options": {"general": "General", "closure": "Closure", "lawsuit": "Lawsuit"}}],
    "moves": [{"id": "lawsuit", "label": "Move to Lawsuits"},
              {"id": "indigenous", "label": "Move to Indian boarding schools", "params": [{"name": "school_id", "label": "About", "type": "select", "options": {"0": "Indian boarding schools in general", "3": "Carlisle"}, "value": "0"}]},
              {"id": "website", "label": "Move to Facility website", "params": [{"name": "facility_id", "label": "Facility", "type": "facility", "value": 0}]}],
    "actions": [], "tags": ["Neglect"], "links": [],
    "approve_help": "Puts this article on the site.", "reject_help": "Nothing on the site changes.",
}

SOURCES = {"sources": [
    {"key": "news", "label": "News", "group": "Submissions", "area": "people", "views": {"pending": "Pending"}, "count": 2, "native": True,
     "tool_url": "", "help": "", "can_save": True, "can_ai": True, "has_origins": True},
    {"key": "closure", "label": "Closure reports", "group": "Found by the news scans", "area": "scans",
     "views": {"pending": "To review", "applied": "Confirmed"}, "count": 6, "native": False,
     "tool_url": "https://inbox.test/wp-admin/admin.php?page=kop-closure-reports",
     "help": "Articles that say a facility closed.", "can_save": True, "can_ai": True, "has_origins": True,
     "tools": [{"id": "scan", "label": "Scan the next articles now", "params": [{"name": "count", "label": "How many", "type": "number", "value": 10}]},
               # A long form folded away (Add a milestone): opened by its name, or by ?tool=add&p_company=... from another page.
               {"id": "add", "label": "Add one by hand", "style": "approve", "fold": True, "help": "Adds one by hand.",
                "params": [{"name": "company", "label": "Company", "type": "text", "value": ""},
                           {"name": "kind", "label": "Kind", "type": "select", "value": "deal", "options": {"deal": "Ownership", "founded": "Founded"}},
                           {"name": "sources", "label": "Sources, one per line: link | label | quote", "type": "textarea", "value": ""}]}]},
    {"key": "drive", "label": "Drive Docs", "group": "Imports to review", "area": "found", "views": {"pending": "Waiting", "applied": "Added"}, "count": 2,
     "native": False, "tool_url": "", "help": "", "can_save": True, "can_ai": True,
     "filters": [{"name": "kind", "label": "Kind", "options": {"news": "News article", "court": "Court record"}}]},
    {"key": "nom", "label": "Nominated", "group": "Essential reporting", "area": "people", "views": {"nominated": "Nominated", "featured": "Featured", "passed": "Passed over"},
     "count": 1, "native": False, "tool_url": "", "help": "Stored articles put forward as especially good journalism.", "can_save": False, "can_ai": False},
], "tags": ["follow up", "needs source", "Neglect"], "admins": [{"id": 1, "name": "Dani"}, {"id": 2, "name": "Pat"}],
    "me": 1, "pins": ["closure"], "held": {"mine": 1, "snoozed": 0}, "stale": ["drive"], "split": {"news": {"people": 1, "scans": 3}}}

# "Just in": a reader's article and a nomination as cards; the scans' and the imports' finds as counts.
RECENT = {"days": 2, "recent": {
    "news": {"people": [], "scans": 3, "others": 1},
    "nom": {"people": [], "scans": 0, "others": 0},
    "closure": {"people": [], "scans": 2, "others": 0},
    "drive": {"people": [], "scans": 0, "others": 4},
}}

LOG = {"rows": [{"id": 9, "source": "closure", "source_label": "Closure reports", "key": "36", "title": "Sunrise Ranch",
                 "action": "apply", "action_label": "Confirm closure", "style": "approve", "message": "Confirmed.",
                 "user": "dani", "created": "2026-10-05 14:00:00Z", "can_undo": True, "undone": None}], "total": 1}


def drive_item(key, sure):
    """A Drive Docs link: a sure match starts ticked; Add's Record box may stay empty; a company is found by name."""
    return {
        "key": key, "title": "Link " + key, "status": "pending", "status_label": "Waiting", "selected": sure,
        "fields": [], "moves": [], "links": [], "tags": [],
        "actions": [{"id": "apply", "label": "Add: News queue", "style": "approve",
                     "params": [{"name": "facility", "label": "Record", "type": "facility", "value": 0, "optional": True}]},
                    {"id": "file", "label": "File", "style": "neutral",
                     "params": [{"name": "company", "label": "Company", "type": "text", "value": "", "lookup": "company", "optional": True}]}],
    }


DRIVE_ROWS = {}   # label/kind changes the mocked save and ai make to the facility card's links


def drive_card():
    """One card per facility: a link and three from one website folded into a row, Add/Skip the ticked ones."""
    def row(k, label, kind="news"):
        return dict({"label": label, "kind": kind}, **DRIVE_ROWS.get(k, {}))
    return {
        "key": "g:f9::", "title": "Sunrise Ranch", "subtitle": "4 links: 4 news articles", "status": "pending", "status_label": "Waiting",
        "selected": False, "fields": [], "moves": [], "links": [], "tags": [],
        "checklist": [
            dict({"keys": ["k1"], "url": "https://www.ksl.com/a", "sub": "News article · goes to news, live at once",
                  "note": "", "checked": True, "rename": True}, **row("k1", "Ranch under investigation")),
            {"keys": ["k2", "k3", "k4"], "label": "sltrib.com: 3 news articles", "sub": "goes to news, live at once", "checked": True,
             "items": [dict({"key": k, "url": "https://www.sltrib.com/" + k, "sub": "", "note": "", "rename": True}, **row(k, "Tribune story " + k))
                       for k in ("k2", "k3", "k4")]},
        ],
        "row_tools": {"kinds": {"news": "News article", "court": "Court record", "other": "Other"}, "ai": True},
        "actions": [{"id": "add_picked", "label": "Add ticked links", "style": "approve",
                     "params": [{"name": "facility", "label": "Record", "type": "facility", "value": 9, "optional": True}]},
                    {"id": "skip_picked", "label": "Skip ticked links", "style": "reject"}],
    }


# The page's width, and anything in the review screen that runs past its box: the container's
# overflow:hidden would otherwise hide a card running off a phone (scrollWidth stays small).
WIDTH_JS = """() => {
  const c = document.querySelector('.admin-submissions-container').getBoundingClientRect();
  const out = [];
  for (const el of document.querySelectorAll('.admin-submissions-container *')) {
    const r = el.getBoundingClientRect();
    if (!r.width || !r.height) continue;
    const name = el.tagName.toLowerCase() + '.' + String(el.className).split(' ')[0];
    if (r.right > c.right + 1) out.push(name + ' runs ' + Math.round(r.right - c.right) + 'px off the screen');
    else if (/^(BUTTON|A|SPAN|LABEL|SUMMARY)$/.test(el.tagName) && el.clientWidth && el.scrollWidth > el.clientWidth + 1
             && getComputedStyle(el).overflowX === 'visible' && getComputedStyle(el).display !== 'inline')
      out.push(name + ' text runs out of it: ' + JSON.stringify(el.textContent.trim().slice(0, 30)));
  }
  return {page: document.documentElement.scrollWidth, out: out.slice(0, 6)};
}"""


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--shots", default=str(ROOT / "tmp" / "review-inbox-ui"))
    args = ap.parse_args()
    shots = pathlib.Path(args.shots)
    shots.mkdir(parents=True, exist_ok=True)
    calls = []
    fails = []

    def check(ok, what, detail=""):
        print(("PASS " if ok else "FAIL ") + what + (f"  ({detail})" if detail else ""))
        if not ok:
            fails.append(what)

    def open_queue(pg, area, label):
        """Open a queue from its area's tab."""
        pg.locator("button.rinbox-area", has_text=area).click()
        pg.locator("button.rinbox-q", has_text=label).first.click()

    def open_news(pg):
        """News is a tab of its own: the tab opens the list, on every origin."""
        pg.locator("button.rinbox-area", has_text="News").first.click()

    def route(r):
        url = r.request.url
        if url.startswith(REST):
            path = url[len(REST):].split("?")[0]
            body = json.loads(r.request.post_data) if r.request.post_data else None
            calls.append((path, body, url))
            if path == "sources":
                out = SOURCES
            elif path == "recent":
                out = json.loads(json.dumps(RECENT))
                out["recent"]["news"]["people"] = [dict(NEWS, source="news", source_label="News", native=True, people=True, created="2026-10-25 09:00:00")]
                out["recent"]["nom"]["people"] = [dict(nom_item(), source="nom", source_label="Nominated", people=True, created="2026-10-24 12:00:00")]
            elif path == "counts":
                out = {"counts": {"drive": 5}}
            elif path == "origins":
                out = {"origins": [{"key": "scraper-google", "label": "News scraper: Google News", "count": 3},
                                   {"key": "sciad", "label": "SCIAD NET", "count": 2}]}
            elif path == "lookup":
                out = {"options": [{"value": "c45", "label": "Aspen Education Group · Company (operator)"}]}
            elif path == "items" and "keys=" in url and "source=closure" in url:
                out = {"items": [dict(closure_item(), hold={"assigned_to": 2, "hidden": True})], "total": 1}
            elif path == "items" and "source=nom" in url:
                out = {"items": [nom_item()], "total": 1, "view_counts": {"nominated": 1, "featured": 0, "passed": 0}}
            elif path == "act" and body["source"] == "nom":
                out = {"message": "Featured: it is on the Essential reporting page.", "item": nom_item("featured")}
            elif path == "items" and "source=drive" in url:
                out = {"items": [drive_item("a1", True), drive_item("a2", False), drive_card()], "total": 3, "view_counts": {"pending": 2, "applied": 7}}
            elif path == "items":
                if "source=news" in url:
                    out = {"items": [NEWS], "total": 1}
                elif "view=applied" in url:
                    out = {"items": [closure_item("applied")], "total": 1}
                else:
                    out = {"items": [closure_item(), closure_item(name="Canyon House", key="37")], "total": 2}
            elif path == "item" and "source=drive" in url:
                out = {"item": drive_card()}
            elif path in ("save", "ai") and body["source"] == "drive":
                if path == "ai":
                    DRIVE_ROWS.setdefault(body["key"], {})["label"] = "AI title for " + body["key"]
                else:
                    DRIVE_ROWS.setdefault(body["key"], {}).update(body["fields"])
                out = {"message": "Saved." if path == "save" else "Named.", "item": drive_item(body["key"], True)}
            elif path == "save":
                f = body["fields"]
                if body["source"] == "news":
                    item = dict(NEWS, title=f.get("article_title", NEWS["title"]))
                else:
                    item = closure_item(stage=f.get("stage", "closed"), name=f.get("program_name", "Sunrise Ranch"))
                out = {"message": "Saved.", "item": item}
            elif path == "pins":
                out = {"pins": body["pins"]}
            elif path == "tags":
                out = {"tags": sorted(body["tags"], key=str.lower), "message": "Tags saved."}
            elif path == "ai":
                out = {"message": "Filled: Closure date.", "filled": ["closure_date"], "item": closure_item() if body["source"] == "closure" else NEWS}
            elif path == "preview":
                out = {"url": "https://www.ksl.com/a", "host": "ksl.com", "frame_url": "", "kind": "page", "site": "KSL",
                       "title": "Utah youth ranch closes", "image": "", "text": "The ranch closed its doors on May 1. " + chr(10) * 2 + "State officials said...", "note": ""}
            elif path == "hold":
                out = {"message": "Handed to Pat, back on Oct 12."}
            elif path == "held":
                out = {"items": [dict(closure_item(key="40", name="Held Ranch"), source="closure", source_label="Closure reports",
                                      hold={"assigned_to": 1, "assigned_name": "Dani", "mine": True, "snooze_until": "", "note": "check dates", "by": "pat", "hidden": False})], "total": 1}
            elif path == "log":
                out = LOG
            elif path == "undo":
                out = {"message": "Undone."}
            elif path == "tool":
                out = {"message": "Scanned 10 articles: 1 closure found."}
            elif path == "act" and body["source"] == "drive" and body["key"].startswith("g:"):
                left = drive_card()
                left["checklist"] = left["checklist"][1:]
                out = {"message": "Added 1 link, each where its kind goes.", "item": left}
            elif path == "act" and body["source"] == "drive":
                out = {"message": "Added to the news queue.", "item": None}
            elif path == "act":
                if body["action"] == "apply":
                    out = {"message": "Confirmed. Sunrise Ranch is marked closed.", "item": closure_item("applied")}
                elif body["action"] == "move":
                    out = {"message": "Moved. It is waiting in Lawsuits as #67.", "item": dict(NEWS, moves=[], actions=[{"id": "unmove", "label": "Undo move to Lawsuits", "style": "undo"}])}
                elif body["action"] == "dismiss":
                    out = {"message": "Dismissed.", "item": closure_item("dismissed", key=body["key"])}
                else:
                    out = {"message": "Done.", "item": closure_item()}
            else:
                out = {"error": "unknown"}
            return r.fulfill(status=200, content_type="application/json", body=json.dumps(out))
        if "manage-submissions.php" in url:
            calls.append(("manage", json.loads(r.request.post_data), url))
            return r.fulfill(status=200, content_type="application/json", body=json.dumps({"success": True, "message": "1 submission(s) marked as approved"}))
        if url == BASE + "preview.html":
            return r.fulfill(status=200, content_type="text/html", body="<p>The article</p>")
        if url == BASE or url.startswith(BASE + "?"):
            return r.fulfill(status=200, content_type="text/html", body=PAGE)
        local = ROOT / url[len(BASE):].split("?")[0]
        if local.is_file():
            ctype = "text/css" if local.suffix == ".css" else "application/javascript"
            return r.fulfill(status=200, content_type=ctype, body=local.read_text(encoding="utf-8"))
        return r.fulfill(status=404, body="")

    with sync_playwright() as p:
        b = p.chromium.launch(channel="chrome")
        for width in (1280, 768, 390):
            calls.clear()
            pg = b.new_page(viewport={"width": width, "height": 900})
            errors = []
            pg.on("pageerror", lambda e: errors.append(str(e)))
            pg.on("dialog", lambda d: d.accept())
            pg.route("https://inbox.test/**", route)
            pg.goto(BASE, wait_until="load")
            pg.wait_for_selector("button.rinbox-area")
            areas = [t.replace("\n", " ") for t in pg.locator("button.rinbox-area").all_inner_texts()]
            want = ["Just in", "News", "Sent in by people", "Your inbox", "Backlogs", "All tools"]
            check(pg.locator(".type-tabs").is_hidden() and [a.split(" ")[0] for a in areas] == [w.split(" ")[0] for w in want]
                  and all(any(a.startswith(w) for a in areas) for w in want), f"@{width} the queues are in area tabs, the page's own type tabs hidden", " | ".join(areas))
            check("is-current" in (pg.locator("button.rinbox-area", has_text="Just in").get_attribute("class") or ""), f"@{width} the page opens on Just in")

            # Just in: people's cards first, the news scans and the imports folded as counts.
            pg.wait_for_function("() => /sent in by people/.test(document.querySelector('.rinbox-panel .rinbox-status').textContent)")
            heads = pg.locator(".rinbox-justin-head").all_inner_texts()
            check(len(heads) == 2 and pg.locator(".rinbox-justin .rinbox-card").count() == 2, f"@{width} Just in shows a section per queue people sent to, with their cards", " | ".join(heads))
            check(any(c[0] == "recent" and "days=2" in c[2] for c in calls), f"@{width} Just in asks for the last 2 days")
            scans = pg.locator(".rinbox-justin-fold summary").all_inner_texts()
            check(scans == ["Also new in Backlogs: the daily news scans", "Also new in Backlogs: imports, inspections and checks"],
                  f"@{width} the daily news scans and the imports are folded, with no count on the screen", " | ".join(scans))
            news_card = pg.locator(".rinbox-justin .rinbox-card[data-key='546']")
            news_card.locator(".rinbox-justin-decide button", has_text="Approve").click()
            pg.wait_for_function("() => /Approved\\. Undo is under/.test(document.querySelector(\".rinbox-card[data-key='546']\").textContent)")
            sent = [c[1] for c in calls if c[0] == "manage"]
            check(sent == [{"action": "approve", "type": "news", "ids": [546], "reviewedBy": ""}], f"@{width} Approve on a News card in Just in goes to the News queue's own approve", json.dumps(sent))
            wide = pg.evaluate(WIDTH_JS)
            check(wide["page"] <= width and not wide["out"], f"@{width} Just in fits the screen", f"{wide}")
            pg.screenshot(path=str(shots / f"just-in-{width}.png"), full_page=True)

            # The scans', imports' and checks' queues are one Backlogs tab with no count on it (owner 2026-12-05); News is never there.
            backlogs = pg.locator("button.rinbox-area", has_text="Backlogs")
            check(backlogs.inner_text().strip() == "Backlogs", f"@{width} the Backlogs tab carries no count", backlogs.inner_text())
            backlogs.click()
            rows = pg.locator(".rinbox-area-row").all_inner_texts()
            check(any("Closure reports" in r for r in rows) and any("Drive Docs" in r for r in rows) and not any(r.startswith("News") for r in rows),
                  f"@{width} Backlogs lists the scans' and the imports' queues, without News", " | ".join(r.replace(chr(10), " ") for r in rows))
            pg.locator("button.rinbox-area", has_text="Sent in by people").click()
            rows = pg.locator(".rinbox-area-row").all_inner_texts()
            check(any("Nominated" in r for r in rows) and not any(r.startswith("News") for r in rows),
                  f"@{width} Sent in by people leaves News out", " | ".join(r.replace(chr(10), " ") for r in rows))
            pg.locator("button.rinbox-area", has_text="Backlogs").click()
            qs = pg.locator("button.rinbox-q").all_inner_texts()
            check(any("Closure reports" in q for q in qs), f"@{width} the open tab's queues stay in view as buttons", " | ".join(q.replace(chr(10), " ") for q in qs))
            wide = pg.evaluate(WIDTH_JS)
            check(wide["page"] <= width and not wide["out"], f"@{width} an area's page fits the screen", f"{wide}")
            pg.screenshot(path=str(shots / f"area-{width}.png"), full_page=True)

            # Pinned queues: a row above the tabs, a star beside every queue to pin or unpin it, saved per admin.
            pinned = [t.replace(chr(10), " ") for t in pg.locator(".rinbox-pins button.rinbox-q").all_inner_texts()]
            check(pinned and pinned[0].startswith("Closure reports") and len(pinned) == 1
                  and pg.locator(".rinbox-pins .rinbox-pin[data-pin='closure']").get_attribute("aria-pressed") == "true",
                  f"@{width} the pinned row shows the saved pins", " | ".join(pinned))
            check(pg.locator(".rinbox-area-row-wrap .rinbox-pin[data-pin='closure']").get_attribute("aria-pressed") == "true",
                  f"@{width} an area page's row has its star, pressed when pinned")
            pg.locator("button.rinbox-area", has_text="Backlogs").click()
            pg.locator(".rinbox-queues .rinbox-pin[data-pin='drive']").click()
            check(pg.locator(".rinbox-pins button.rinbox-q", has_text="Drive Docs").count() == 1
                  and [c[1] for c in calls if c[0] == "pins"][-1:] == [{"pins": ["closure", "drive"]}],
                  f"@{width} a star pins the queue at once and saves the list", json.dumps([c[1] for c in calls if c[0] == "pins"]))
            wide = pg.evaluate(WIDTH_JS)
            check(wide["page"] <= width and not wide["out"], f"@{width} the pinned row fits the screen", f"{wide}")
            pg.screenshot(path=str(shots / f"pins-{width}.png"), full_page=False)
            pg.locator(".rinbox-pins .rinbox-pin[data-pin='drive']").click()
            check(pg.locator(".rinbox-pins button.rinbox-q", has_text="Drive Docs").count() == 0
                  and [c[1] for c in calls if c[0] == "pins"][-1:] == [{"pins": ["closure"]}]
                  and pg.evaluate("() => document.activeElement && document.activeElement.getAttribute('data-pin')") == "drive"
                  and pg.locator(".rinbox-queues .rinbox-pin[data-pin='drive']").get_attribute("aria-pressed") == "false",
                  f"@{width} the star in the pinned row unpins it; focus moves to the queue's own star")
            pg.locator(".rinbox-pins button.rinbox-q", has_text="Closure reports").click()
            pg.wait_for_selector(".rinbox-card[data-key='36']")
            check("is-current" in (pg.locator("button.rinbox-area", has_text="Backlogs").get_attribute("class") or ""),
                  f"@{width} a pinned queue opens under its own tab")

            # Find a queue: by name, from any tab.
            pg.locator("input.rinbox-find").fill("drive")
            hit = pg.locator("button.rinbox-q", has_text="Drive Docs")
            check(hit.count() == 1 and "backlogs" in hit.inner_text().lower(), f"@{width} Find a queue lists it with its tab", hit.inner_text() if hit.count() else "")
            pg.locator("input.rinbox-find").press("Enter")
            pg.wait_for_selector(".rinbox-card[data-key='a1']")
            check("is-current" in (pg.locator("button.rinbox-area", has_text="Backlogs").get_attribute("class") or ""), f"@{width} Enter opens it, under its own tab")
            pg.wait_for_function("() => [...document.querySelectorAll('.rinbox-queues .rinbox-q')].some(b => /Drive Docs/.test(b.textContent) && /5/.test(b.textContent))")
            check(any(c[0] == "counts" and "sources=drive" in c[2] for c in calls), f"@{width} a stale count is recounted after the page draws")

            # The page's own News list: its own tab, every origin.
            open_news(pg)
            check("type=news" in pg.url, f"@{width} the News list is in the address", pg.url)
            check("is-current" in (pg.locator("button.rinbox-area", has_text="News").first.get_attribute("class") or "")
                  and pg.locator(".rinbox-queues button.rinbox-q").count() == 0, f"@{width} the News tab is current, with no queue row under it")
            pg.wait_for_selector(".submission-card .rinbox-native")
            check(pg.locator(".submission-card .rinbox-native select").count() >= 1, f"@{width} the page's own card gets the quick row")
            ev = pg.locator(".submission-card .rinbox-native-evidence")
            check("Puts this article on the site" in ev.inner_text() and ev.locator(".rinbox-pv-btn").count() == 1,
                  f"@{width} the page's own card shows its link with Preview and what Approve does", ev.inner_text())
            pg.locator(".submission-card .rinbox-native select").first.select_option("closure")
            pg.wait_for_function("() => document.querySelector('.rinbox-native .rinbox-message') && /Saved/.test(document.querySelector('.rinbox-native .rinbox-message').textContent)")
            check(any(c[0] == "save" and c[1]["fields"] == {"article_type": "closure"} for c in calls), f"@{width} native category saves on change")
            pg.locator(".rinbox-native button", has_text="Rename").click()
            pg.locator(".rinbox-native-name").fill("Teen dies at Utah ranch")
            pg.locator(".rinbox-native-rename button").click()
            pg.wait_for_function("() => /Utah ranch/.test(document.querySelector('.submission-card h3').textContent)")
            check(True, f"@{width} rename updates the card's heading")
            pg.wait_for_function("() => document.getElementById('originFilter').options.length === 3")
            check("SCIAD NET (2)" in pg.locator("#originFilter").inner_text(), f"@{width} Came from lists the page's own origins with counts")
            pg.locator("#originFilter").select_option("sciad")
            check(pg.evaluate("window.kopRefreshes") >= 1, f"@{width} choosing an origin reloads the page's own list")
            school = pg.locator(".rinbox-native button[aria-expanded]", has_text="Indian boarding school")
            check(school.count() == 1 and school.is_visible(), f"@{width} a news card has its own Indian boarding school button")
            check(pg.locator(".rinbox-native select[aria-label='Move to another queue'] option[value='indigenous']").count() == 0, f"@{width} ...and it is not in the Move to list twice")
            school.click()
            check(pg.locator(".rinbox-native .rinbox-move-form select[data-field='school_id']").is_visible(), f"@{width} the school button asks which school")
            school.click()
            pg.locator(".rinbox-native select[aria-label='Move to another queue']").select_option("website")
            check(pg.locator(".rinbox-native .rinbox-move-form input[data-field='facility_id']").is_visible(), f"@{width} a facility destination asks for the facility first")
            pg.locator(".rinbox-native .rinbox-move-form input[data-field='facility_id']").fill("12")
            pg.locator(".rinbox-native .rinbox-move-form button").click()
            pg.wait_for_function("() => /Moved/.test(document.querySelector('.rinbox-native .rinbox-message').textContent)")
            check(any(c[0] == "act" and c[1]["params"] == {"to": "website", "facility_id": "12"} for c in calls), f"@{width} the move sends the facility",
                  json.dumps([c[1] for c in calls if c[0] == "act"]))
            calls.clear()
            pg.reload(wait_until="load")
            pg.wait_for_selector(".submission-card .rinbox-native")
            pg.locator(".rinbox-native select[aria-label='Move to another queue']").select_option("lawsuit")
            pg.wait_for_selector(".rinbox-native button:has-text('Undo move')")
            check(True, f"@{width} move shows its Undo")
            wide = pg.evaluate(WIDTH_JS)
            check(wide["page"] <= width and not wide["out"], f"@{width} the page's own card fits the screen", f"{wide}")
            pg.screenshot(path=str(shots / f"native-{width}.png"), full_page=True)

            open_queue(pg, "Backlogs", "Closure reports")
            pg.wait_for_selector(".rinbox-card")
            check(pg.locator(".rinbox-card").first.locator(".rinbox-details").inner_text().find("Open") >= 0, f"@{width} facts show on the card")
            audio = pg.locator(".rinbox-card .rinbox-audio audio")
            first_audio = audio.first
            check(audio.count() == 2 and first_audio.get_attribute("src") == "https://traffic.libsyn.com/test.mp3#t=373"
                  and first_audio.get_attribute("preload") == "none"
                  and first_audio.get_attribute("aria-label") == "Play Stories from the Field, Episode 95 (at 0:06:13)",
                  f"@{width} a recording card plays from its cited second")
            check(pg.locator(".rinbox-card").first.locator(".rinbox-compare tr.rinbox-differs").count() == 1, f"@{width} a comparison marks what differs")
            pg.locator(".rinbox-card").first.locator(".rinbox-preview-toggle").click()
            check(pg.locator(".rinbox-card").first.locator(".rinbox-preview iframe").is_visible(), f"@{width} the preview opens inside the card")
            pg.locator(".rinbox-tools input[data-field='count']").fill("5")
            pg.locator(".rinbox-tools button", has_text="Scan the next").click()
            pg.wait_for_function("() => /Scanned/.test(document.querySelector('.rinbox-status').textContent)")
            check(any(c[0] == "tool" and c[1]["tool"] == "scan" and c[1]["params"] == {"count": "5"} for c in calls), f"@{width} a queue tool runs with its value")
            fold = pg.locator("details.rinbox-tool-fold")
            check(fold.count() == 1 and fold.get_attribute("open") is None and not pg.locator(".rinbox-tool-form input[data-field='company']").is_visible(),
                  f"@{width} a tool with a long form starts folded")
            fold.locator("summary").click()
            pg.locator(".rinbox-tool-form input[data-field='company']").fill("Acme Youth")
            pg.locator(".rinbox-tool-form textarea[data-field='sources']").fill("https://a.test/x | A | \"q\"")
            wide = pg.evaluate(WIDTH_JS)
            check(wide["page"] <= width and not wide["out"], f"@{width} the open form fits the screen", f"{wide}")
            pg.locator(".rinbox-tool-form button", has_text="Add one by hand").click()
            pg.wait_for_timeout(300)
            check(any(c[0] == "tool" and c[1]["tool"] == "add" and c[1]["params"].get("company") == "Acme Youth" and c[1]["params"].get("kind") == "deal"
                      and c[1]["params"].get("sources", "").startswith("https://a.test/x") for c in calls), f"@{width} the folded tool sends its form")
            pg.wait_for_selector(".rinbox-card")
            check(pg.locator(".rinbox-bulk-end").is_hidden(), f"@{width} the bar under the list waits until a card is ticked")
            pg.locator(".rinbox-bulk input[type='checkbox']").check()
            # The same buttons under the list, so a reviewer ticking on the way down need not scroll back up.
            check(pg.locator(".rinbox-bulk-end button", has_text="Dismiss (2)").count() == 1
                  and "2 selected" in pg.locator(".rinbox-bulk-end").inner_text(), f"@{width} the bulk buttons are under the list too")
            pg.locator(".rinbox-bulk-end button", has_text="Dismiss (2)").click()
            pg.wait_for_function("() => /Dismiss: 2 done/.test(document.querySelector('.rinbox-status').textContent)")
            check(sum(1 for c in calls if c[0] == "act" and c[1]["action"] == "dismiss") == 2, f"@{width} a bulk action runs on every selected card")
            check(pg.locator(".rinbox-bulk button", has_text="Confirm closure").count() == 0, f"@{width} an action that needs a value per item is not offered in bulk unless filled")
            pg.locator(".rinbox-views button", has_text="To review").click()
            pg.wait_for_selector(".rinbox-card")
            pg.wait_for_function("() => document.querySelector('.rinbox-origin') && document.querySelector('.rinbox-origin').options.length === 3")
            pg.locator(".rinbox-origin").select_option("sciad")
            pg.wait_for_timeout(300)
            check(any(c[0] == "items" and "origin=sciad" in c[2] for c in calls), f"@{width} a queue filters by where items came from")
            pg.locator(".rinbox-origin").select_option("")
            pg.wait_for_selector(".rinbox-card")
            check(pg.locator(".submissions-list-container").is_hidden(), f"@{width} the page's own list steps aside")
            check("type=closure" in pg.url, f"@{width} the open queue is in the address", pg.url)
            link = pg.locator(".rinbox-card").first.locator(".rinbox-links a").first
            check("ksl.com" in link.inner_text() and "http" not in link.inner_text(), f"@{width} the article link reads as words", link.inner_text())

            pg.locator(".rinbox-card .rinbox-quick select").first.select_option("suspended")
            pg.wait_for_function("() => /Saved/.test(document.querySelector('.rinbox-card .rinbox-message').textContent)")
            check(any(c[0] == "save" and c[1]["fields"] == {"stage": "suspended"} for c in calls), f"@{width} category saves from the card")

            tag = pg.locator(".rinbox-card .rinbox-tag-input").first
            tag.fill("Needs Source")
            tag.press("Enter")
            pg.wait_for_function("() => [...document.querySelectorAll('.rinbox-card .rinbox-tag')].some(t => /Needs Source/.test(t.textContent))")
            check(any(c[0] == "tags" and "Needs Source" in c[1]["tags"] and "follow up" in c[1]["tags"] for c in calls), f"@{width} a tag is added and saved")
            pg.locator(".rinbox-card").first.locator(".rinbox-tag-x").first.click()
            pg.wait_for_timeout(200)
            check(calls[-1][0] == "tags" and len(calls[-1][1]["tags"]) == 1, f"@{width} a tag is removed", json.dumps(calls[-1][1]))

            pg.locator(".rinbox-edit-toggle").first.click()
            pg.locator(".rinbox-editor input[data-field='program_name']").first.fill("Sunrise Ranch for Girls")
            pg.locator(".rinbox-editor button[type='submit']").first.click()
            pg.wait_for_function("() => /Sunrise Ranch for Girls/.test(document.querySelector('.rinbox-title').textContent)")
            check(any(c[0] == "save" and c[1]["fields"].get("program_name") == "Sunrise Ranch for Girls" for c in calls), f"@{width} Edit details saves every field")
            pg.locator(".rinbox-card .rinbox-rename-toggle").first.click()
            pg.locator(".rinbox-card .rinbox-rename-name").first.fill("Sunrise Ranch")
            pg.locator(".rinbox-card .rinbox-rename button[type='submit']").first.click()
            pg.wait_for_function("() => /Sunrise Ranch$/.test(document.querySelector('.rinbox-title').textContent.trim())")
            check(any(c[0] == "save" and c[1]["fields"] == {"program_name": "Sunrise Ranch"} for c in calls), f"@{width} Rename beside the title saves only the name")
            pg.locator(".rinbox-edit-toggle").first.click()
            pg.locator(".rinbox-card .rinbox-ai").first.click()
            pg.wait_for_function("() => /Filled/.test(document.querySelector('.rinbox-card .rinbox-message').textContent)")
            check(any(c[0] == "ai" for c in calls), f"@{width} Fill empty fields with AI runs")
            if width == 1280:
                pg.locator(".rinbox-edit-toggle").first.click()
                pg.screenshot(path=str(shots / f"closure-edit-{width}.png"), full_page=True)
                pg.locator(".rinbox-edit-toggle").first.click()

            card0 = pg.locator(".rinbox-card").first
            check("Nothing on the site changes" in card0.locator(".rinbox-does").inner_text(), f"@{width} the card says what Reject does")
            check(card0.locator(".rinbox-decide .rinbox-btn-approve").count() == 1 and card0.locator(".rinbox-decide .rinbox-btn-reject").count() == 1,
                  f"@{width} Approve and Reject sit together first")
            card0.locator(".rinbox-pv-btn").first.click()
            pg.wait_for_selector(".rinbox-card .rinbox-pv-reader h4")
            check("Utah youth ranch closes" in card0.locator(".rinbox-pv").inner_text() and any(c[0] == "preview" for c in calls),
                  f"@{width} Preview shows a reading copy inside the card")
            card0.locator(".rinbox-pv-head button", has_text="Close").click()
            check(card0.locator(".rinbox-pv").is_hidden(), f"@{width} the preview closes")

            pg.locator(".rinbox-card .rinbox-param input").first.fill("2023")
            pg.locator(".rinbox-card .rinbox-btn-approve").first.click()
            pg.wait_for_selector(".rinbox-card .rinbox-btn-undo")
            check(any(c[0] == "act" and c[1]["action"] == "apply" and c[1]["params"] == {"end_year": "2023"} for c in calls),
                  f"@{width} an action sends its parameters and shows Undo")
            pg.wait_for_function("() => [...document.querySelectorAll('.rinbox-card .rinbox-message')].some(m => /Confirmed/.test(m.textContent))", timeout=5000)
            check(True, f"@{width} the action's message is shown")

            # Later: hand the second card to someone else; it leaves the list.
            card1 = pg.locator(".rinbox-card").nth(1)
            card1.locator(".rinbox-later summary").click()
            card1.locator(".rinbox-later select[aria-label='Hand to']").select_option("2")
            card1.locator(".rinbox-later button", has_text="Set aside").click()
            pg.wait_for_function("() => [...document.querySelectorAll('.rinbox-card.rinbox-gone')].some(c => /Handed to Pat/.test(c.textContent))")
            check(any(c[0] == "hold" and c[1]["assign"] == 2 and c[1]["days"] == 7 for c in calls), f"@{width} Later sends the snooze and the person",
                  json.dumps([c[1] for c in calls if c[0] == "hold"]))

            wide = pg.evaluate(WIDTH_JS)
            check(wide["page"] <= width and not wide["out"], f"@{width} nothing is wider than the screen", f"{wide}")
            pg.screenshot(path=str(shots / f"closure-{width}.png"), full_page=True)

            # A queue's own dropdowns, tab counts, sure matches ticked, optional values in bulk, names looked up as typed.
            open_queue(pg, "Backlogs", "Drive Docs")
            pg.wait_for_selector(".rinbox-card[data-key='a2']")
            check("Added (7)" in pg.locator(".rinbox-views").inner_text(), f"@{width} the view tabs show their counts", pg.locator(".rinbox-views").inner_text())
            ticked = pg.evaluate("() => [...document.querySelectorAll('.rinbox-card .rinbox-select')].map(c => c.checked)")
            check(ticked == [True, False, False], f"@{width} a sure match starts ticked", json.dumps(ticked))
            check(pg.locator(".rinbox-bulk:not(.rinbox-bulk-end) button", has_text="Add: News queue (1)").count() == 1,
                  f"@{width} an action whose values may stay empty is offered in bulk")
            pg.locator(".rinbox-filter").select_option("news")
            pg.wait_for_timeout(300)
            check(any(c[0] == "items" and "f_kind=news" in c[2] for c in calls), f"@{width} a queue's own filter reloads its list")
            pg.wait_for_selector(".rinbox-card[data-key='a2']")
            look = pg.locator(".rinbox-card[data-key='a2'] input[data-field='company']")
            look.fill("Aspen")
            pg.wait_for_function("() => [...document.querySelectorAll('datalist option')].some(o => o.value === 'c45')")
            check(any(c[0] == "lookup" and "name=company" in c[2] and "q=Aspen" in c[2] for c in calls), f"@{width} a lookup field suggests values as it is typed")
            pg.locator(".rinbox-bulk:not(.rinbox-bulk-end) button", has_text="Add: News queue (1)").click()
            pg.wait_for_function("() => /Add: News queue: 1 done/.test(document.querySelector('.rinbox-status').textContent)")
            check(any(c[0] == "act" and c[1]["source"] == "drive" and c[1]["key"] == "a1" and c[1]["params"] == {"facility": ""} for c in calls),
                  f"@{width} bulk sends each card's own values", json.dumps([c[1] for c in calls if c[0] == "act" and c[1]["source"] == "drive"]))

            # One card per facility: tick boxes, a website's links folded together, Add sends only the ticked ones.
            group = pg.locator(".rinbox-card[data-key='g:f9::']")
            check(group.locator(".rinbox-check-count").inner_text() == "4 of 4 links ticked", f"@{width} the card counts its ticked links",
                  group.locator(".rinbox-check-count").inner_text())
            group.locator(".rinbox-check-more summary").click()
            check(group.locator(".rinbox-check-items a").count() == 3, f"@{width} a folded website row opens to its links")
            group.locator(".rinbox-check-bundle input[type=checkbox]").uncheck()
            check(group.locator(".rinbox-check-count").inner_text() == "1 of 4 links ticked", f"@{width} unticking a folded row unticks all its links")
            wide = pg.evaluate(WIDTH_JS)
            check(wide["page"] <= width and not wide["out"], f"@{width} the facility card fits the screen", f"{wide}")
            row = group.locator(".rinbox-check").first
            row.locator(".rinbox-rename-toggle").click()
            row.locator(".rinbox-rename-name").fill("Ranch cited by the state")
            row.locator(".rinbox-rename button[type='submit']").click()
            pg.wait_for_function("() => /Ranch cited by the state/.test(document.querySelector(\"[data-key='g:f9::'] .rinbox-check a\").textContent)")
            check(any(c[0] == "save" and c[1]["key"] == "k1" and c[1]["fields"] == {"label": "Ranch cited by the state"} for c in calls),
                  f"@{width} a link in the facility card is renamed from its row")
            check(group.locator(".rinbox-check-count").inner_text() == "1 of 4 links ticked", f"@{width} the card keeps its ticks after a row changes",
                  group.locator(".rinbox-check-count").inner_text())
            check(group.locator(".rinbox-check-more").first.get_attribute("open") is not None, f"@{width} an open website row stays open after a change")
            row.locator("select.rinbox-row-kind").select_option("court")
            pg.wait_for_function("() => document.querySelector(\"[data-key='g:f9::'] .rinbox-check select.rinbox-row-kind\").value === 'court'")
            check(any(c[0] == "save" and c[1]["key"] == "k1" and c[1]["fields"] == {"kind": "court"} for c in calls), f"@{width} a link's kind changes from its row")
            inner = group.locator(".rinbox-check-items li").first
            inner.locator("button", has_text="Name it with AI").click()
            pg.wait_for_function("() => /AI title for k2/.test(document.querySelector(\"[data-key='g:f9::'] .rinbox-check-items\").textContent)")
            check(any(c[0] == "ai" and c[1]["source"] == "drive" and c[1]["key"] == "k2" for c in calls), f"@{width} Name it with AI runs on one link inside a folded row")
            DRIVE_ROWS.clear()
            pg.screenshot(path=str(shots / f"drive-card-{width}.png"), full_page=True)
            group.locator("button", has_text="Add ticked links").click()
            pg.wait_for_function("() => /Added 1 link/.test(document.querySelector(\"[data-key='g:f9::']\").textContent)")
            sent = [c[1] for c in calls if c[0] == "act" and c[1]["key"] == "g:f9::"]
            check(len(sent) == 1 and sent[0]["action"] == "add_picked" and sent[0]["params"]["picked"] == ["k1"] and str(sent[0]["params"]["facility"]) == "9",
                  f"@{width} Add ticked sends only the ticked links", json.dumps(sent))
            check(group.locator(".rinbox-check").count() == 1, f"@{width} the card then shows what is left")

            # Nominated for Essential reporting: the note is edited in the action's own box and sent with Feature.
            open_queue(pg, "Sent in by people", "Nominated")
            pg.wait_for_selector(".rinbox-card[data-key='682'] textarea")
            box = pg.locator(".rinbox-card[data-key='682'] textarea").first
            check("58 complaints" in box.input_value(), f"@{width} a nomination's draft note is in its box")
            box.fill("Edited note.")
            if width == 1280:
                pg.screenshot(path=str(shots / f"nominated-{width}.png"), full_page=True)
            pg.locator(".rinbox-card[data-key='682'] button", has_text="Approve: feature it").click()
            pg.wait_for_function("() => /Featured: it is on/.test(document.querySelector('.rinbox-panel').textContent)")
            sent = [c[1] for c in calls if c[0] == "act" and c[1]["source"] == "nom"]
            check(len(sent) == 1 and sent[0]["action"] == "feature" and sent[0]["params"] == {"note": "Edited note."},
                  f"@{width} Feature sends the note as edited", json.dumps(sent))
            wide = pg.evaluate(WIDTH_JS)
            check(wide["page"] <= width and not wide["out"], f"@{width} the nomination card fits the screen", f"{wide}")

            # Your inbox: assigned to you, recently done with Undo.
            open_queue(pg, "Your inbox", "Assigned to you")
            pg.wait_for_selector(".rinbox-card[data-key='40']")
            check("Closure reports" in pg.locator(".rinbox-card[data-key='40'] .rinbox-queue-badge").inner_text()
                  and "check dates" in pg.locator(".rinbox-card[data-key='40'] .rinbox-hold").inner_text(), f"@{width} Assigned to you shows the queue and the note")
            open_queue(pg, "Your inbox", "Recently done")
            pg.wait_for_selector(".rinbox-done-row")
            pg.locator(".rinbox-done-row button", has_text="Undo").click()
            pg.wait_for_selector(".rinbox-done-row.is-undone")
            check(any(c[0] == "undo" and c[1] == {"id": 9} for c in calls), f"@{width} Undo from Recently done runs once")
            check("type=_done" in pg.url, f"@{width} Recently done is in the address", pg.url)
            wide = pg.evaluate(WIDTH_JS)
            check(wide["page"] <= width and not wide["out"], f"@{width} Recently done fits the screen", f"{wide}")
            if width == 1280:
                pg.screenshot(path=str(shots / f"done-{width}.png"), full_page=True)

            open_news(pg)
            check(pg.locator(".rinbox-panel").is_hidden() and pg.locator(".submissions-list-container").is_visible(), f"@{width} the page's own tab brings its list back")
            check(not errors, f"@{width} no script errors", "; ".join(errors))
            pg.close()
        # A link from another page ("Add a milestone" on a company page) opens the queue with the tool's form open and filled in.
        pg = b.new_page(viewport={"width": 390, "height": 900})
        pg.route("https://inbox.test/**", route)
        pg.goto(BASE + "?type=closure&tool=add&p_company=Acme%20Youth%20Inc.", wait_until="load")
        pg.wait_for_selector("details.rinbox-tool-fold")
        check(pg.locator("details.rinbox-tool-fold").get_attribute("open") is not None
              and pg.locator(".rinbox-tool-form input[data-field='company']").input_value() == "Acme Youth Inc.", "?tool=add&p_company= opens the form filled in")
        pg.close()
        b.close()
    print("\n" + (f"{len(fails)} FAILED" if fails else "All passed") + f"; screenshots in {shots}")
    sys.exit(1 if fails else 0)


if __name__ == "__main__":
    main()

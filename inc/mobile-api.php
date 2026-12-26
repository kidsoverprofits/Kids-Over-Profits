<?php
/**
 * Read-only JSON for the Kids Over Profits mobile app (kids-over-profits-mobile).
 *
 * Three public GET routes under kop/v1, no login, no nonce. Each one is a thin
 * layer over the data the generated pages already print, cut to what a phone
 * needs and to what is public:
 *
 *   GET kop/v1/facility/<slug or id>    kop_facility_page_data() (inc/facility-pages.php),
 *                                       the whole /facility/ page minus the HTML-only parts
 *   GET kop/v1/operator/<slug or id>    kop_operator_page_data() (inc/operator-pages.php);
 *   GET kop/v1/operator?name=UHS        a duplicate id resolves to its canonical record
 *   GET kop/v1/facility/<ref>/documents the page's document library as a tree (the website's
 *   GET kop/v1/operator/<ref>/documents [filebird_folder merge="name"] block), files linked
 *                                       directly; a company adds its programs' libraries
 *   GET kop/v1/operators                every company page, one line each (the app's Companies
 *                                       list): kop_operator_history_index_rows(), A to Z
 *   GET kop/v1/news                     the public news feed (templates/page-news-feed.php):
 *                                       ?page= ?per_page= (max 50) ?archive=YYYY-MM
 *                                       ?story=<arc slug> ?facility=<id>
 *   GET kop/v1/resources                the /resources/ page's list (kop_resources_groups(),
 *                                       inc/resources-list.php): crisis lines, reporting, support
 *
 * Privacy: every payload is built by copying NAMED keys out of the page data
 * (kop_mobile_facility_payload(), kop_mobile_operator_payload()) and the news
 * query SELECTs named columns (kop_mobile_news_item()), so a column added to a
 * table later never leaks by accident. The review-workflow columns of
 * news_submissions (author, submitted_by, submission_notes, reviewer_notes,
 * reviewed_by, staff_mentioned, survivors_mentioned, json_data,
 * generated_output) are never read here. Unpublished survivor testimony is
 * stripped from every kop/v1 response by kop_rest_redact_private_testimony()
 * (inc/rest-api.php), and operator history drafts are hidden from anonymous
 * callers by kop_operator_history_written().
 *
 * Caching: ETag + Cache-Control on every response; a matching If-None-Match
 * gets a 304 with no body. Checked offline by scripts/test-mobile-api.php.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('KOP_MOBILE_API_VERSION')) {
    define('KOP_MOBILE_API_VERSION', 1);
}
// Inspection reports listed on a facility payload; the rest are a link to the page.
if (!defined('KOP_MOBILE_API_MAX_REPORTS')) {
    define('KOP_MOBILE_API_MAX_REPORTS', 100);   // the reports the website prints with their findings
}

add_action('rest_api_init', function () {
    register_rest_route('kop/v1', '/facility/(?P<ref>[A-Za-z0-9_-]+)', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'kop_mobile_facility_rest',
        'permission_callback' => '__return_true',
    ));
    register_rest_route('kop/v1', '/operator/(?P<ref>[A-Za-z0-9_-]+)', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'kop_mobile_operator_rest',
        'permission_callback' => '__return_true',
    ));
    register_rest_route('kop/v1', '/(?:facility|operator)/(?P<ref>[A-Za-z0-9_-]+)/documents', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'kop_mobile_documents_rest',
        'permission_callback' => '__return_true',
    ));
    register_rest_route('kop/v1', '/operator', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'kop_mobile_operator_rest',
        'permission_callback' => '__return_true',
        'args'                => array(
            'name' => array('required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field'),
        ),
    ));
    register_rest_route('kop/v1', '/operators', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'kop_mobile_operators_rest',
        'permission_callback' => '__return_true',
    ));
    register_rest_route('kop/v1', '/news', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'kop_mobile_news_rest',
        'permission_callback' => '__return_true',
    ));
    register_rest_route('kop/v1', '/resources', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'kop_mobile_resources_rest',
        'permission_callback' => '__return_true',
    ));
});

// ---------------------------------------------------------------------------
// Facilities
// ---------------------------------------------------------------------------

if (!function_exists('kop_mobile_resolve_facility_id')) {
    /** A facility id for a page slug ("hyde-school-ct") or a numeric id with a page; 0 otherwise. */
    function kop_mobile_resolve_facility_id($ref) {
        $ref = strtolower(trim((string) $ref));
        if ($ref === '' || !function_exists('kop_facility_pages_index')) return 0;
        $index = kop_facility_pages_index();
        if (ctype_digit($ref)) {
            return isset($index['ids'][(int) $ref]) ? (int) $ref : 0;
        }
        if (isset($index['slugs'][$ref])) return (int) $index['slugs'][$ref];
        // A slug whose name part is stale still carries the id (facility-pages.php routing rule).
        if (preg_match('/-(\d+)$/', $ref, $m) && isset($index['ids'][(int) $m[1]])) return (int) $m[1];
        return 0;
    }
}

if (!function_exists('kop_mobile_facility_payload')) {
    /**
     * The app's copy of one facility page: named keys only. Everything the page
     * prints except the document library HTML (replaced by a link), the
     * archive blocks and the SEO/page-chrome strings. A new page section goes
     * here, in the app and in docs/app-parity.json in the same session
     * (CLAUDE.md, "The app follows the website"; php scripts/test-app-parity.php).
     */
    function kop_mobile_facility_payload(array $page) {
        $keep = array(
            'id', 'slug', 'url', 'name', 'unique_name', 'current_name', 'formerly', 'formerly_years', 'later', 'aka', 'status', 'end_year',
            'place', 'city', 'state_code', 'state_name', 'country', 'hub_name', 'hub_url',
            'operator', 'siblings', 'program_homes', 'home_of', 'campus', 'addresses', 'former_locations', 'operated',
            'summary', 'facts', 'fact_sources', 'practices', 'incidents', 'staff', 'notes', 'about', 'field_notes',
            'testimony', 'forum', 'videos', 'profile_links', 'resources', 'resource_links', 'federal_funding',
            'lawsuits', 'memorials', 'eras', 'wiki', 'updated_at', 'updated_label',
            'news_url', 'lawsuits_url', 'memorial_url', 'wiki_url', 'submit_url',
        );
        $out = array('api_version' => KOP_MOBILE_API_VERSION);
        foreach ($keep as $k) {
            if (array_key_exists($k, $page)) $out[$k] = $page[$k];
        }
        // A program made from a company record keeps the company's written history; the app gets it once published.
        $ph = isset($page['program_history']['history']) && is_array($page['program_history']['history']) ? $page['program_history']['history'] : null;
        $out['history'] = $ph && ($ph['status'] ?? '') === 'published' ? array(
            'status'     => 'published',
            'paragraphs' => array_values(array_map(function_exists('kop_operator_history_plain') ? 'kop_operator_history_plain' : (function_exists('kop_pull_quote_plain') ? 'kop_pull_quote_plain' : 'strval'), (array) ($ph['paragraphs'] ?? array()))), // a pull quote or table as plain words
            'sources'    => array_values((array) ($ph['sources'] ?? array())),
        ) : null;
        // A record with a written profile post (/elan/) is that post on the website: its /facility/ page 301s there.
        if (!empty($out['id']) && function_exists('kop_facility_page_url')) {
            $canonical = kop_facility_page_url((int) $out['id']);
            if ($canonical !== '') $out['url'] = $canonical;
        }
        $out['news'] = array_map('kop_mobile_news_card', kop_mobile_news_feat_first((array) ($page['news'] ?? array())));
        // The footer's "Corrections to this record" link (inc/corrections-page.php); '' when the record has none.
        $cx = function_exists('kop_corrections_count') && !empty($out['id']) ? kop_corrections_count('facility', (int) $out['id']) : 0;
        $out['corrections_count'] = $cx;
        $out['corrections_url'] = $cx ? kop_corrections_record_url('facility', (int) $out['id']) : '';

        $insp =isset($page['inspections']) && is_array($page['inspections']) ? $page['inspections'] : null;
        if ($insp) {
            $reports = array_values((array) ($insp['reports'] ?? array()));
            // The app prints a finding's text alone, so what the state decided (Utah) goes at its end.
            foreach ($reports as $i => $r) {
                // The app's link says "Read the report", which KOP's own PDF of a Utah investigation is not: it stays
                // in `links`, with its label, until the app prints those.
                if (strpos((string) ($r['url'] ?? ''), '/utah-investigation/') !== false) $reports[$i]['url'] = '';
                foreach ((array) ($r['findings'] ?? array()) as $j => $f) {
                    $more = array();
                    if (!empty($f['facts'])) $more[] = implode(' · ', $f['facts']);
                    if (!empty($f['correction'])) $more[] = 'Correction: ' . $f['correction'];
                    if ($more) $reports[$i]['findings'][$j]['text'] = rtrim((string) $f['text']) . "\n\n" . implode("\n", $more);
                }
            }
            $out['inspections'] = array(
                'summary'    => $insp['summary'] ?? null,
                'total'      => isset($insp['total']) ? (int) $insp['total'] : count($reports),
                'reports'    => array_slice($reports, 0, KOP_MOBILE_API_MAX_REPORTS),
                'more'       => max(0, count($reports) - KOP_MOBILE_API_MAX_REPORTS),
                // Approved serious findings (deaths, assaults, ...), the page's "Serious violations" section.
                'violations' => array_values((array) ($insp['violations'] ?? array())),
                'page_url'   => (string) ($insp['page_url'] ?? ''),
            );
        } else {
            $out['inspections'] = null;
        }

        $docs = isset($page['documents']) && is_array($page['documents']) ? $page['documents'] : array();
        $out['documents'] = array(
            'folder_id' => (int) ($docs['folder_id'] ?? 0),
            'url'       => (!empty($docs['folder_id']) && !empty($page['url'])) ? $page['url'] . '#documents' : '',
        );
        $out['network'] = !empty($page['id']) ? kop_mobile_facility_network((int) $page['id']) : null;
        // The page's "Rules and practices" lines from the program's own handbooks (inc/program-practices.php), read now.
        $out['rules'] = !empty($page['id']) && function_exists('kop_pp_for_app') ? kop_pp_for_app((int) $page['id']) : array();
        $fid = (int) ($page['id'] ?? 0);
        // What readers who were there told the questions page (inc/reader-accounts.php): the rules they remember go under
        // Rules and practices, everything else under Survivor testimony, their words as quotes.
        $out['readers'] = $fid && function_exists('kop_ra_for_facility') ? kop_mobile_reader_quotes(kop_ra_for_facility($fid)) : array();
        $out['reader_rules'] = $fid && function_exists('kop_ra_for_facility') && defined('KOP_RA_RULES_TOPIC')
            ? kop_mobile_reader_quotes(kop_ra_for_facility($fid, KOP_RA_RULES_TOPIC)) : array();
        $out['questions_url'] = function_exists('kop_q_url') ? kop_q_url() : home_url('/questions/');
        // The year-by-year timeline (inc/profile-timeline.php), from the whole lists before the name sections cut them.
        $out['timeline'] = $fid && function_exists('kop_ptl_facility') ? kop_mobile_timeline(kop_ptl_facility($page)) : array();
        // As the template does: beside a timeline the incident lists keep only the lines it can't place (no year), so no
        // incident shows twice (owner, 2026-11-19). incidents_total is every line, for the tile; incidents_in_timeline
        // the ones the timeline tells, for the line that points to it.
        $kop_m_has_eras = !empty($out['eras']['list']) && is_array($out['eras']['list']);
        $out['incidents_total'] = $kop_m_has_eras && isset($out['eras']['totals']['incidents'])
            ? (int) $out['eras']['totals']['incidents'] : count((array) ($out['incidents'] ?? array()));
        $out['incidents_in_timeline'] = 0;
        if ($out['timeline'] && function_exists('kop_ptl_untimed_incidents')) {
            // Cuts a list, adds what it took to incidents_in_timeline, returns how many it took.
            $cut = static function (array $list, &$kept) use (&$out) {
                $kept = kop_ptl_untimed_incidents($list);
                $out['incidents_in_timeline'] += count($list) - count($kept);
                return count($list) - count($kept);
            };
            if ($kop_m_has_eras) {
                // A renamed program's plain section is eras.rest (the app's pageView()); every name's list is cut too.
                if (isset($out['eras']['rest']['incidents'])) {
                    $cut((array) $out['eras']['rest']['incidents'], $kept);
                    $out['eras']['rest']['incidents'] = $kept;
                }
                foreach ($out['eras']['list'] as $i => $era) {
                    if (!is_array($era)) continue;
                    $out['eras']['list'][$i]['incidents_in_timeline'] = $cut((array) ($era['incidents'] ?? array()), $kept);
                    $out['eras']['list'][$i]['incidents'] = $kept;
                }
                $out['incidents'] = kop_ptl_untimed_incidents((array) ($out['incidents'] ?? array()));
            } else {
                $cut((array) ($out['incidents'] ?? array()), $kept);
                $out['incidents'] = $kept;
            }
        }
        $out['nonprofits'] = $fid && function_exists('kop_npf_for_facility') ? kop_mobile_nonprofits(kop_npf_for_facility($fid)) : array();
        $out['businesses'] = $fid && function_exists('kop_bizf_for_facility') ? kop_mobile_businesses(kop_bizf_for_facility($fid)) : array();
        // Under Documents, as the website prints them: research in our library that names the program, then the files
        // Unsilenced and survivor sites hold that we do not.
        $out['research'] = array_values(array_map(function ($d) {
            return array(
                'title' => (string) ($d['title'] ?? ''), 'url' => (string) ($d['url'] ?? ''), 'byline' => (string) ($d['byline'] ?? ''),
                'why' => (string) ($d['why'] ?? ''), 'pages' => (string) ($d['pages'] ?? ''), 'library' => (string) ($d['library'] ?? ''),
            );
        }, array_filter((array) ($page['research'] ?? array()), 'is_array')));
        $out['archives'] = kop_mobile_archives($page);
        // "Further research" by others (inc/outside-research.php), the box under the summary.
        $out['outside_research'] = function_exists('kop_outside_research_for_facility') ? array_values(kop_outside_research_for_facility((string) ($page['slug'] ?? ''))) : array();
        // A hand-written Facility Profile post about this program (the website shows it instead of, or merged into, the page).
        $out['profile'] = $fid ? kop_mobile_profile_post($fid) : null;
        return $out;
    }
}

if (!function_exists('kop_mobile_archives')) {
    /**
     * Files about the program that Unsilenced and survivor sites published and KOP does not hold (kop_unsilenced_render(),
     * kop_survivor_archives_render()): [{label, url, intro, folders: [{name, url}], groups: [{name, files: [{title, url,
     * note}]}]}], Unsilenced first. Worded as the website words them.
     */
    function kop_mobile_archives(array $page) {
        $name = (string) ($page['name'] ?? '');
        $docs = function ($n) { return number_format($n) . ' ' . ($n === 1 ? 'document' : 'documents'); };
        $out = array();
        $u = $page['unsilenced'] ?? null;
        if (is_array($u) && !empty($u['groups'])) {
            $groups = array();
            foreach ((array) $u['groups'] as $g) {
                $files = array();
                foreach ((array) ($g['files'] ?? array()) as $f) {
                    $types = function_exists('kop_dt_label') ? array_map('kop_dt_label', (array) ($f['types'] ?? array())) : array();
                    $titled = (string) ($f['title'] ?? '') !== '';
                    $files[] = array(
                        'title' => $titled ? (string) $f['title'] : (string) ($f['name'] ?? ''),
                        'url'   => (string) ($f['url'] ?? ''),
                        'note'  => implode(' · ', array_filter(array_merge($types, array($titled ? (string) ($f['name'] ?? '') : '')), 'strlen')),
                    );
                }
                $groups[] = array('name' => (string) ($g['folder'] ?? ''), 'files' => $files);
            }
            $out[] = array(
                'label'   => 'Unsilenced',
                'url'     => 'https://www.unsilenced.org/program-archive/',
                'intro'   => $docs((int) ($u['count'] ?? 0)) . " about $name that Unsilenced collected and Kids Over Profits does not hold a copy of. They open on Unsilenced's Google Drive.",
                'folders' => array_values(array_map(function ($f) { return array('name' => (string) ($f['name'] ?? ''), 'url' => (string) ($f['url'] ?? '')); }, (array) ($u['folders'] ?? array()))),
                'groups'  => $groups,
            );
        }
        foreach ((array) ($page['survivor_sites'] ?? array()) as $a) {
            if (!is_array($a) || empty($a['groups'])) continue;
            $n = (int) ($a['count'] ?? 0);
            $label = (string) ($a['label'] ?? '');
            $intro = ($a['site'] ?? '') === 'sciad'
                ? $docs($n) . " about $name that Kids Over Profits does not hold a copy of. SCIAD NET keeps " . ($n === 1 ? 'it' : 'them') . ' on Google Drive.'
                : $docs($n) . " about $name that $label published and Kids Over Profits does not hold a copy of. They open on $label's website.";
            $out[] = array(
                'label'   => $label,
                'url'     => (string) ($a['url'] ?? ''),
                'intro'   => $intro,
                'folders' => array(),
                'groups'  => array_values(array_map(function ($g) {
                    return array('name' => (string) ($g['group'] ?? ''), 'files' => array_values(array_map(function ($f) {
                        return array('title' => (string) ($f['name'] ?? ''), 'url' => (string) ($f['url'] ?? ''), 'note' => '');
                    }, (array) ($g['files'] ?? array()))));
                }, (array) $a['groups'])),
            );
        }
        return $out;
    }
}

if (!function_exists('kop_mobile_html_text')) {
    /**
     * A piece of a post as the app prints it: paragraphs of plain words, links kept as [words](address) (the app's
     * markdownLinks), list items as "• ", shortcodes and images dropped, a lone embed address kept as a link.
     */
    function kop_mobile_html_text($html) {
        $html = function_exists('strip_shortcodes') ? strip_shortcodes((string) $html) : (string) $html;
        $html = preg_replace('/<!--.*?-->/s', '', $html);
        $html = preg_replace('/<(script|style|figure|iframe|noscript)\b.*?<\/\1>/is', '', $html);
        $html = preg_replace_callback('/<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', function ($m) {
            $url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            $words = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[3]), ENT_QUOTES, 'UTF-8')));
            if ($words === '') return '';
            if (strpos($url, '/') === 0 && function_exists('home_url')) $url = home_url($url);
            if (!preg_match('#^https?://#i', $url)) return $words;
            return '[' . str_replace(array('[', ']'), array('(', ')'), $words) . '](' . str_replace(array('(', ')', ' '), array('%28', '%29', '%20'), $url) . ')';
        }, $html);
        $html = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $html = preg_replace('/<li\b[^>]*>/i', "\n• ", $html);
        $html = preg_replace('/<\/li>/i', '', $html);   // each <li> starts its own "• " line; the list stays one block
        $html = preg_replace('/<\/(p|h[1-6]|ul|ol|blockquote|div|tr|table)>/i', "\n\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
        $out = array();
        foreach (preg_split('/\n\s*\n/u', $text) as $para) {
            $lines = array_values(array_filter(array_map(function ($l) { return trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $l)); }, explode("\n", $para)), 'strlen'));
            if (!$lines) continue;
            $p = implode("\n", $lines);
            if (preg_match('#^https?://\S+$#', $p)) $p = '[' . $p . '](' . $p . ')';
            $out[] = $p;
        }
        return $out;
    }
}

if (!function_exists('kop_mobile_profile_post')) {
    /**
     * The program's hand-written Facility Profile post (kop_facility_pages_profile_posts()), as the app shows it: null,
     * or {url, title, merged, updated, lead: [paragraph], facts: [{label, lines}], sections: [{id, title, kind,
     * paragraphs: [text], links: [{title, url, summary, outlet}]}]}. kind is the record section a post section joins on
     * the website (testimony, news, lawsuits, documents, videos, related) or 'prose' for its own written sections.
     * A merged post (Hyde School) is printed inside the page; any other is the page on the website (its /facility/
     * address forwards there).
     */
    function kop_mobile_profile_post($fid) {
        if (!function_exists('kop_facility_pages_profile_posts') || !function_exists('get_post')) return null;
        $posts = kop_facility_pages_profile_posts();
        if (empty($posts[$fid])) return null;
        $post = get_post((int) $posts[$fid]['post_id']);
        if (!$post || $post->post_status !== 'publish') return null;
        $content = (string) $post->post_content;
        $parts = function_exists('kop_facility_profile_parts') ? kop_facility_profile_parts($content) : null;
        $text = function ($raw) { return kop_mobile_html_text($raw); };
        $out = array(
            'url'      => (string) $posts[$fid]['url'],
            'title'    => (string) $post->post_title,
            'merged'   => !empty($posts[$fid]['merged']),
            'updated'  => $parts ? (string) $parts['updated'] : '',
            'lead'     => array(),
            'facts'    => array(),
            'sections' => array(),
        );
        if (!$parts) {
            $out['lead'] = $text($content);
            return $out;
        }
        foreach ((array) $parts['lead'] as $b) $out['lead'] = array_merge($out['lead'], $text($b['raw'] ?? ''));
        foreach ((array) $parts['facts'] as $f) {
            $lines = array_values(array_filter(array_map(function ($l) { return implode(' ', kop_mobile_html_text($l)); }, (array) ($f['lines'] ?? array())), 'strlen'));
            if ($lines) $out['facts'][] = array('label' => trim(html_entity_decode(strip_tags((string) ($f['label'] ?? '')), ENT_QUOTES, 'UTF-8')), 'lines' => $lines);
        }
        foreach ((array) $parts['sections'] as $s) {
            $paras = array();
            $links = array();
            foreach ((array) ($s['items'] ?? array()) as $it) {
                if (($it['type'] ?? '') === 'card') {
                    $c = (array) ($it['card'] ?? array());
                    if (($c['url'] ?? '') !== '') $links[] = array('title' => (string) ($c['title'] ?? '') ?: (string) $c['url'], 'url' => (string) $c['url'], 'summary' => (string) ($c['summary'] ?? ''), 'outlet' => (string) ($c['outlet'] ?? ''));
                } else {
                    $paras = array_merge($paras, $text($it['raw'] ?? ''));
                }
            }
            if (!$paras && !$links) continue;
            $out['sections'][] = array('id' => (string) $s['id'], 'title' => (string) $s['title'], 'kind' => (string) $s['kind'], 'paragraphs' => $paras, 'links' => $links);
        }
        return $out;
    }
}

if (!function_exists('kop_mobile_reader_quotes')) {
    /** Reader accounts as the app shows them: [{text, credit, staff: [names]}] (kop_ra_section_html()'s words, no HTML). */
    function kop_mobile_reader_quotes(array $rows) {
        $out = array();
        foreach ($rows as $r) {
            $text = trim((string) ($r['value'] ?? ''));
            if ($text === '') continue;
            $out[] = array(
                'text'   => $text,
                'credit' => trim((string) ($r['doc_title'] ?? '')),
                'staff'  => array_values(array_filter(array_map('trim', explode(';', (string) ($r['why'] ?? ''))), 'strlen')),
            );
        }
        return $out;
    }
}

if (!function_exists('kop_mobile_timeline')) {
    /**
     * A page timeline (kop_ptl_facility()) as plain data: [{year, events: [{kind, label, group, when, title, lead,
     * items: [string], detail: [string], sources: [{url, cite}], major}]}]. Labels are kop_ptl_kinds()' third column.
     */
    function kop_mobile_timeline(array $years) {
        $kinds = function_exists('kop_ptl_kinds') ? kop_ptl_kinds() : array();
        $plain = function ($v) {
            if (is_array($v)) $v = $v['text'] ?? $v['name'] ?? $v['title'] ?? $v['label'] ?? '';
            return trim(html_entity_decode(wp_strip_all_tags((string) $v), ENT_QUOTES, 'UTF-8'));
        };
        $out = array();
        foreach ($years as $y) {
            $events = array();
            foreach ((array) ($y['events'] ?? array()) as $e) {
                if (!is_array($e)) continue;
                $sources = array();
                foreach ((array) ($e['sources'] ?? array()) as $s) {
                    if (!is_array($s)) continue;
                    $url = (string) ($s['url'] ?? '');
                    $cite = $plain($s['cite'] ?? $s['label'] ?? $s['source'] ?? $s['title'] ?? '');
                    if ($url !== '' || $cite !== '') $sources[] = array('url' => $url, 'cite' => $cite);
                }
                $kind = (string) ($e['kind'] ?? '');
                $events[] = array(
                    'kind'    => $kind,
                    'label'   => (string) ($kinds[$kind][2] ?? ''),
                    'group'   => (string) ($e['group'] ?? ''),
                    'when'    => $plain($e['when'] ?? ''),
                    'title'   => $plain($e['title'] ?? ''),
                    'lead'    => $plain($e['lead'] ?? ''),
                    'items'   => array_values(array_filter(array_map($plain, (array) ($e['items'] ?? array())), 'strlen')),
                    'detail'  => array_values(array_filter(array_map($plain, (array) ($e['detail'] ?? array())), 'strlen')),
                    'sources' => $sources,
                    'major'   => !empty($e['major']),
                );
            }
            if ($events) $out[] = array('year' => (int) ($y['year'] ?? 0), 'events' => $events);
        }
        return $out;
    }
}

if (!function_exists('kop_mobile_nonprofits')) {
    /** IRS Form 990 filings (kop_npf_for()): [{name, ein_label, place, kind, since, url, years, filings: [{year, form, revenue, expenses, officer_pay, assets, pdf}]}]. */
    function kop_mobile_nonprofits(array $orgs) {
        $num = function ($v) { return is_numeric($v) ? (float) $v : null; };
        $out = array();
        foreach ($orgs as $o) {
            $rows = array();
            foreach ((array) ($o['rows'] ?? array()) as $f) {
                $rows[] = array(
                    'year' => (int) ($f['year'] ?? 0), 'form' => (string) ($f['form'] ?? ''),
                    'revenue' => $num($f['revenue'] ?? null), 'expenses' => $num($f['expenses'] ?? null),
                    'officer_pay' => $num($f['officer_pay'] ?? null), 'assets' => $num($f['assets'] ?? null),
                    'pdf' => (string) ($f['pdf'] ?? ''),
                );
            }
            $out[] = array(
                'name' => (string) ($o['name'] ?? ''), 'ein_label' => (string) ($o['ein_label'] ?? ''), 'place' => (string) ($o['place'] ?? ''),
                'kind' => (string) ($o['kind'] ?? ''), 'since' => (string) ($o['since'] ?? ''), 'url' => (string) ($o['url'] ?? ''),
                'years' => (string) ($o['years'] ?? ''), 'filings' => $rows,
            );
        }
        return $out;
    }
}

if (!function_exists('kop_mobile_businesses')) {
    /**
     * State business filings (kop_bizf_for()), worded as kop_bizf_section_html() words them: [{name, state, summary,
     * url, address, officers: [{name, title, where}], more_officers, agent: {name, where}|null, events: [{date, what,
     * name, notes, url}], trade_names: [{name, note}]}].
     */
    function kop_mobile_businesses(array $entities) {
        $states = function_exists('kop_bizf_states') ? kop_bizf_states() : array();
        $date = function ($d, $month = false) { return function_exists('kop_bizf_date') ? kop_bizf_date($d, $month) : (string) $d; };
        $where = function ($p) { return (string) (($p['kind'] ?? '') === 'company' ? ($p['address'] ?? '') : ($p['place'] ?? '')); };
        $out = array();
        foreach ($entities as $e) {
            $filed = $date($e['filed'] ?? '');
            $last = $e['reports'][0] ?? null;
            $status = !empty($e['status_label']) ? strtolower($e['status_label']) : (($e['status'] ?? '') === 'active' ? 'active' : 'inactive');
            $line = array_filter(array(
                (string) ($e['type_label'] ?? ''), 'document ' . ($e['doc'] ?? ''), $filed !== '' ? 'filed ' . $filed : '',
                $status . (($e['status'] ?? '') === 'active' && $last ? ' (last annual report ' . (int) $last['year'] . ')' : ''),
            ));
            $copies = function_exists('kop_bizf_copies') ? kop_bizf_copies($e['state'] ?? '', $e['doc'] ?? '') : array();
            $events = array();
            foreach ((array) ($e['events'] ?? array()) as $ev) {
                $events[] = array(
                    'date' => $date($ev['date'] ?? ''), 'what' => (string) ($ev['what'] ?? ''), 'name' => (string) ($ev['name'] ?? ''),
                    'notes' => (string) ($ev['notes'] ?? ''),
                    'url' => function_exists('kop_bizf_event_copy') ? (string) kop_bizf_event_copy($ev, $copies) : '',
                );
            }
            $trade = array();
            foreach (array_slice((array) ($e['trade_names'] ?? array()), 0, 12) as $t) {
                $bits = array_filter(array(
                    !empty($t['county']) ? (strcasecmp($t['county'], 'Multiple') === 0 ? 'several counties' : $t['county'] . ' County') : '',
                    !empty($t['filed']) ? 'registered ' . $date($t['filed'], true) : '',
                    ($t['status'] ?? '') === 'active' ? 'active' : (!empty($t['cancelled']) ? 'cancelled ' . $date($t['cancelled'], true) : (string) ($t['status'] ?? '')),
                ));
                $trade[] = array('name' => (string) ($t['name'] ?? ''), 'note' => implode(', ', $bits));
            }
            $out[] = array(
                'name'          => (string) ($e['name'] ?? ''),
                'state'         => (string) ($states[$e['state'] ?? ''] ?? ($e['state'] ?? '')),
                'summary'       => ucfirst(implode(', ', $line)) . '.' . (!empty($e['fei']) ? ' Federal employer number ' . substr($e['fei'], 0, 2) . '-' . substr($e['fei'], 2) . '.' : ''),
                'url'           => (string) ($e['url'] ?? ''),
                'address'       => (string) ($e['address'] ?? ''),
                'officers'      => array_map(function ($o) use ($where) { return array('name' => (string) ($o['name'] ?? ''), 'title' => (string) ($o['title'] ?? ''), 'where' => $where($o)); }, (array) ($e['officers'] ?? array())),
                'more_officers' => !empty($e['more_officers']),
                'agent'         => !empty($e['agent']) ? array('name' => (string) ($e['agent']['name'] ?? ''), 'where' => $where($e['agent'])) : null,
                'events'        => $events,
                'trade_names'   => $trade,
            );
        }
        return $out;
    }
}

if (!function_exists('kop_mobile_facility_network')) {
    /**
     * The facility's names on the network map, for the app's Connections section (drawn around the
     * facility, opened on the Map tab): array('node', 'name', 'map_url', 'links' => array(array('node',
     * 'name', 'kind', 'group', 'role', 'relation', 'url'))), one link per map name, or null when the map
     * does not draw it. 'group' is the website's Network list heading (kop_facility_pages_network());
     * people are 'People', who the website shows as staff cards instead.
     */
    function kop_mobile_facility_network($facility_id) {
        if (!function_exists('kop_network_map_facility_connections')) return null;
        $all = kop_network_map_facility_connections();
        $entry = $all[(int) $facility_id] ?? null;
        if (!$entry || empty($entry['links'])) return null;
        $map = function_exists('kop_network_map_page_url') ? kop_network_map_page_url() : home_url('/network-map/');

        $links = array();
        foreach ($entry['links'] as $link) {
            $relation = (string) ($link['relation'] ?? '');
            $kind = (string) ($link['kind'] ?? '');
            if ($relation === 'became' || $relation === 'formerly') {
                $group = 'Names';
            } elseif ($relation === 'acquired by') {
                $group = 'Acquired by';   // as the website (kop_facility_pages_network(), Claude note #17)
            } elseif ($relation !== '') {
                $group = 'Programs it acquired';
            } elseif ($kind === 'person') {
                $group = 'People';
            } else {
                $group = function_exists('kop_network_map_label') ? kop_network_map_label($link['category'], 'category') : ucfirst((string) $link['category']);
            }
            $role = (string) ($link['role'] ?? '');
            if ($relation === 'became') $role = 'Later known as';
            elseif ($relation === 'formerly') $role = 'Earlier name';
            elseif ($relation === 'acquired' || $relation === 'acquired by') $role = strcasecmp($role, 'acquired') === 0 ? '' : $role;

            $key = (string) $link['node'];
            if (isset($links[$key])) {
                if ($role !== '' && stripos($links[$key]['role'], $role) === false) {
                    $links[$key]['role'] = $links[$key]['role'] === '' ? $role : $links[$key]['role'] . '; ' . $role;
                }
                continue;
            }
            $url = '';
            if (!empty($link['facilityId']) && (int) $link['facilityId'] !== (int) $facility_id && function_exists('kop_facility_page_url')) {
                $url = (string) kop_facility_page_url((int) $link['facilityId']);
            } elseif ($kind === 'parent' && function_exists('kop_operator_page_url_for_name')) {
                $url = (string) kop_operator_page_url_for_name((string) $link['name']);
            }
            $links[$key] = array(
                'node'     => $key,
                'name'     => (string) $link['name'],
                'kind'     => $kind,
                'group'    => $group,
                'role'     => $role,
                'relation' => $relation,
                'url'      => $url,
            );
        }
        $links = array_values($links);
        usort($links, static function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        return array(
            'node'    => (string) $entry['node'],
            'name'    => (string) $entry['name'],
            'map_url' => $map . '#open=' . rawurlencode((string) $entry['node']),
            'links'   => $links,
        );
    }
}

if (!function_exists('kop_mobile_facility')) {
    /** The payload for a slug or id, or null when there is no such page. */
    function kop_mobile_facility($ref) {
        $id = kop_mobile_resolve_facility_id($ref);
        if ($id <= 0 || !function_exists('kop_facility_page_data')) return null;
        $page = kop_facility_page_data($id);
        return is_array($page) ? kop_mobile_facility_payload($page) : null;
    }
}

if (!function_exists('kop_mobile_facility_rest')) {
    function kop_mobile_facility_rest($request) {
        $ref = (string) $request->get_param('ref');
        $id = kop_mobile_resolve_facility_id($ref);
        if ($id <= 0) return kop_mobile_not_found('No facility page for "' . $ref . '".');
        $index = kop_facility_pages_index();
        $etag = kop_mobile_etag(array('facility', $id, $index['fingerprint'] ?? '', $index['ids'][$id]['updated'] ?? '', kop_mobile_feat_rev()));
        if (kop_mobile_etag_matches($request, $etag)) return kop_mobile_not_modified($etag);
        $data = kop_mobile_facility($id);
        if ($data === null) return kop_mobile_not_found('No facility page for "' . $ref . '".');
        return kop_mobile_response($data, $etag);
    }
}

// ---------------------------------------------------------------------------
// Operators (parent companies)
// ---------------------------------------------------------------------------

if (!function_exists('kop_mobile_resolve_operator_id')) {
    /**
     * A canonical operator id for a page slug, a numeric id (duplicates follow
     * alias_of) or, with $by_name, a name as readers write it ("UHS"); 0 otherwise.
     */
    function kop_mobile_resolve_operator_id($ref, $by_name = false) {
        $ref = trim((string) $ref);
        if ($ref === '' || !function_exists('kop_operator_pages_index')) return 0;
        $index = kop_operator_pages_index();
        $id = 0;
        if ($by_name) {
            $key = function_exists('kop_facility_pages_name_key') ? kop_facility_pages_name_key($ref) : '';
            if ($key !== '' && isset($index['names'][$key])) {
                $id = (int) $index['names'][$key];
            } elseif ($key !== '') {
                // "Three Springs" for "Three Springs Inc." (kop_operator_page_url_for_name rule)
                $strip = '/\b(inc|llc|corp|corporation|company|co|ltd)\b\.?$/';
                $trimmed = trim(preg_replace($strip, '', $key));
                foreach ((array) $index['names'] as $nk => $nid) {
                    if ($trimmed !== '' && trim(preg_replace($strip, '', $nk)) === $trimmed) { $id = (int) $nid; break; }
                }
            }
        } else {
            $key = strtolower($ref);
            if (ctype_digit($key)) $id = (int) $key;
            elseif (isset($index['slugs'][$key])) $id = (int) $index['slugs'][$key];
        }
        if ($id > 0 && isset($index['alias_of'][$id])) $id = (int) $index['alias_of'][$id];
        return ($id > 0 && isset($index['ids'][$id])) ? $id : 0;
    }
}

if (!function_exists('kop_mobile_operator_payload')) {
    /** The app's copy of one company page: named keys only, no document HTML or archive blocks. */
    function kop_mobile_operator_payload(array $page) {
        $keep = array(
            'id', 'name', 'full_name', 'url', 'aka', 'current_name', 'formerly', 'status', 'facts', 'parents', 'subsidiaries',
            'facilities', 'program_tree', 'open_count', 'place_count', 'state_count', 'country_count', 'lawsuits', 'memorials', 'websites', 'notes', 'about',
            'timeline', 'people', 'summary', 'index_url', 'network_url', 'updated', 'updated_label',
        );
        $out = array('api_version' => KOP_MOBILE_API_VERSION);
        foreach ($keep as $k) {
            if (array_key_exists($k, $page)) $out[$k] = $page[$k];
        }
        $out['news'] = array_map('kop_mobile_news_card', kop_mobile_news_feat_first((array) ($page['news'] ?? array())));
        // The footer's "Corrections to this record" link (inc/corrections-page.php); '' when the record has none.
        $cx = function_exists('kop_corrections_count') && !empty($page['id']) ? kop_corrections_count('company', (int) $page['id']) : 0;
        $out['corrections_count'] = $cx;
        $out['corrections_url'] = $cx ? kop_corrections_record_url('company', (int) $page['id']) : '';
        $history = isset($page['history']) && is_array($page['history']) ? $page['history'] : null;
        $out['history'] = $history ? array(
            'status'     => (string) ($history['status'] ?? ''),
            'paragraphs' => array_values(array_map(function_exists('kop_operator_history_plain') ? 'kop_operator_history_plain' : (function_exists('kop_pull_quote_plain') ? 'kop_pull_quote_plain' : 'strval'), (array) ($history['paragraphs'] ?? array()))), // a pull quote or table as plain words
            'sources'    => array_values((array) ($history['sources'] ?? array())),
        ) : null;
        $docs = isset($page['documents']) && is_array($page['documents']) ? $page['documents'] : array();
        $pdocs = isset($page['program_docs']) && is_array($page['program_docs']) ? $page['program_docs'] : array();
        $out['documents'] = array(
            'folder_id'      => (int) ($docs['folder_id'] ?? 0),
            'program_total'  => (int) ($pdocs['total'] ?? 0),
            'url'            => (!empty($docs['folder_id']) || !empty($pdocs['total'])) && !empty($page['url']) ? $page['url'] . '#documents' : '',
        );
        $oid = (int) ($page['id'] ?? 0);
        $out['nonprofits'] = $oid && function_exists('kop_npf_for_operator') ? kop_mobile_nonprofits(kop_npf_for_operator($oid)) : array();
        $out['businesses'] = $oid && function_exists('kop_bizf_for') ? kop_mobile_businesses(kop_bizf_for('operator', $oid)) : array();
        // "Related programs" (not troubled-teen programs, by their category), "Materials and links", and outside research.
        $out['related'] = array_values(array_map(function ($r) {
            return array(
                'id' => (int) ($r['id'] ?? 0), 'name' => (string) ($r['name'] ?? ''), 'url' => (string) ($r['url'] ?? ''),
                'label' => (string) ($r['label'] ?? ''), 'place' => (string) ($r['place'] ?? ''), 'status' => (string) ($r['status'] ?? ''),
                'past' => !empty($r['past']),
            );
        }, array_filter((array) ($page['related'] ?? array()), 'is_array')));
        $out['resource_links'] = array_values(array_filter((array) ($page['resource_links'] ?? array()), 'is_array'));
        $out['outside_research'] = function_exists('kop_outside_research_for_operator') ? array_values(kop_outside_research_for_operator((string) ($page['name'] ?? ''))) : array();
        return $out;
    }
}

if (!function_exists('kop_mobile_operator')) {
    function kop_mobile_operator($ref, $by_name = false) {
        $id = kop_mobile_resolve_operator_id($ref, $by_name);
        if ($id <= 0 || !function_exists('kop_operator_page_data')) return null;
        $page = kop_operator_page_data($id);
        return is_array($page) ? kop_mobile_operator_payload($page) : null;
    }
}

if (!function_exists('kop_mobile_operator_rest')) {
    function kop_mobile_operator_rest($request) {
        $ref = (string) $request->get_param('ref');
        $name = (string) $request->get_param('name');
        $by_name = $ref === '' && $name !== '';
        $id = kop_mobile_resolve_operator_id($by_name ? $name : $ref, $by_name);
        if ($id <= 0) return kop_mobile_not_found('No company page for "' . ($by_name ? $name : $ref) . '".');
        $index = kop_operator_pages_index();
        $etag = kop_mobile_etag(array('operator', $id, $index['fingerprint'] ?? '', function_exists('kop_facility_pages_index') ? (kop_facility_pages_index()['fingerprint'] ?? '') : '', kop_mobile_feat_rev()));
        if (kop_mobile_etag_matches($request, $etag)) return kop_mobile_not_modified($etag);
        $data = kop_mobile_operator($id);
        if ($data === null) return kop_mobile_not_found('No company page for "' . ($by_name ? $name : $ref) . '".');
        return kop_mobile_response($data, $etag);
    }
}

if (!function_exists('kop_mobile_operators')) {
    /**
     * {total, items: [{id, slug, name, url, programs, open, places, years, status, major, active}]}, A to Z:
     * the /operator/ index without its ledes and map numbers. Named keys only.
     */
    function kop_mobile_operators() {
        $items = array();
        foreach (function_exists('kop_operator_history_index_rows') ? kop_operator_history_index_rows() : array() as $row) {
            $items[] = array(
                'id'       => (int) $row['id'],
                'slug'     => (string) $row['slug'],
                'name'     => (string) $row['name'],
                'url'      => (string) $row['url'],
                'programs' => (int) $row['programs'],
                'open'     => (int) $row['open'],
                'places'   => array_values(array_map('strval', (array) $row['places'])),
                'years'    => (string) $row['years'],
                'status'   => (string) $row['status'],
                'major'    => !empty($row['major']),
                'active'   => !isset($row['active']) || !empty($row['active']),
            );
        }
        usort($items, static function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        return array('api_version' => KOP_MOBILE_API_VERSION, 'total' => count($items), 'items' => $items);
    }
}

if (!function_exists('kop_mobile_operators_rest')) {
    function kop_mobile_operators_rest($request) {
        $index = kop_operator_pages_index();
        $etag = kop_mobile_etag(array('operators', $index['fingerprint'] ?? '', function_exists('kop_facility_pages_index') ? (kop_facility_pages_index()['fingerprint'] ?? '') : ''));
        if (kop_mobile_etag_matches($request, $etag)) return kop_mobile_not_modified($etag);
        return kop_mobile_response(kop_mobile_operators(), $etag);
    }
}

// ---------------------------------------------------------------------------
// Document libraries
// ---------------------------------------------------------------------------

if (!function_exists('kop_mobile_doc_file')) {
    /**
     * One document tile as the app draws it: {id, title, url, ext, mime, size, thumb, types}.
     * types: [{slug, label}], what kind of document it is (inc/doc-types.php), [] when not typed yet.
     * The same file the website's tile links (kop_render_doc_file_li()); a record whose
     * file is gone everywhere is left out, as the website hides it from visitors.
     */
    function kop_mobile_doc_file($post) {
        if (!is_object($post) || !empty($post->kop_file_missing)) return null;
        $source_id = !empty($post->kop_live_source_id) ? (int) $post->kop_live_source_id : (int) $post->ID;
        $url = (string) wp_get_attachment_url($source_id);
        if ($url === '') return null;
        $type = wp_check_filetype($url);
        $path = get_attached_file($source_id);
        $thumb = function_exists('kop_get_attachment_preview_url')
            ? kop_get_attachment_preview_url($source_id, 'medium')
            : wp_get_attachment_image_url($source_id, 'medium');
        return array(
            'id'    => (int) $post->ID,
            'title' => function_exists('kop_title_case') ? kop_title_case($post->post_title) : (string) $post->post_title,
            'url'   => $url,
            'ext'   => strtolower((string) ($type['ext'] ?? '')),
            'mime'  => (string) $post->post_mime_type,
            'size'  => ($path && file_exists($path)) ? (int) filesize($path) : 0,
            'thumb' => (string) ($thumb ?: ''),
            'types' => function_exists('kop_dt_types_for') ? array_map(function ($t) {
                return array('slug' => $t, 'label' => kop_dt_label($t));
            }, kop_dt_types_for((int) $post->ID)) : array(),
        );
    }
}

if (!function_exists('kop_mobile_doc_nodes')) {
    /** Subfolder nodes (kop_get_facility_doc_tree()) as {name, merged_from, count, files, folders}; empty ones dropped. */
    function kop_mobile_doc_nodes($nodes) {
        $out = array();
        foreach ((array) $nodes as $node) {
            $files = array_values(array_filter(array_map('kop_mobile_doc_file', (array) ($node['attachments'] ?? array()))));
            $folders = kop_mobile_doc_nodes($node['children'] ?? array());
            $count = count($files);
            foreach ($folders as $f) $count += $f['count'];
            if ($count === 0) continue;
            $out[] = array(
                'name'        => (string) $node['name'],
                'merged_from' => (string) ($node['merged_from'] ?? ''),
                'count'       => $count,
                'files'       => $files,
                'folders'     => $folders,
            );
        }
        return $out;
    }
}

if (!function_exists('kop_mobile_doc_library')) {
    /**
     * A page's document library, the tree the website's "Documents on file" block prints
     * ([filebird_folder merge="name"]): {total, files, folders}. Subfolders come first there too.
     */
    function kop_mobile_doc_library($folder_id) {
        $folder_id = (int) $folder_id;
        if ($folder_id <= 0 || !function_exists('kop_get_facility_doc_tree')) {
            return array('total' => 0, 'files' => array(), 'folders' => array());
        }
        $tree = kop_get_facility_doc_tree($folder_id, true);
        $files = array_values(array_filter(array_map('kop_mobile_doc_file', (array) $tree['files'])));
        $folders = kop_mobile_doc_nodes($tree['subfolders']);
        $total = count($files);
        foreach ($folders as $f) $total += $f['count'];
        return array('total' => $total, 'files' => $files, 'folders' => $folders);
    }
}

if (!function_exists('kop_mobile_documents_rest')) {
    /**
     * GET kop/v1/facility/<ref>/documents and kop/v1/operator/<ref>/documents:
     * {api_version, kind, name, page_url, total, files, folders, programs}. A company's
     * programs ({name, slug, count}) are the program libraries its page links to.
     */
    function kop_mobile_documents_rest($request) {
        $ref = (string) $request->get_param('ref');
        $kind = strpos((string) $request->get_route(), '/operator/') !== false ? 'operator' : 'facility';
        $programs = array();
        if ($kind === 'facility') {
            $id = kop_mobile_resolve_facility_id($ref);
            $page = ($id > 0 && function_exists('kop_facility_page_data')) ? kop_facility_page_data($id) : null;
            if (!is_array($page)) return kop_mobile_not_found('No facility page for "' . $ref . '".');
        } else {
            $id = kop_mobile_resolve_operator_id($ref);
            $page = ($id > 0 && function_exists('kop_operator_page_data')) ? kop_operator_page_data($id) : null;
            if (!is_array($page)) return kop_mobile_not_found('No company page for "' . $ref . '".');
            foreach ((array) ($page['program_docs']['programs'] ?? array()) as $p) {
                if (!preg_match('#/facility/([^/?\#]+)#', (string) ($p['url'] ?? ''), $m)) continue;
                $programs[] = array('name' => (string) $p['name'], 'slug' => rawurldecode($m[1]), 'count' => (int) $p['count']);
            }
        }
        $library = kop_mobile_doc_library((int) ($page['documents']['folder_id'] ?? 0));
        $data = array_merge(array(
            'api_version' => KOP_MOBILE_API_VERSION,
            'kind'        => $kind,
            'name'        => (string) ($page['name'] ?? ''),
            'page_url'    => !empty($page['url']) ? $page['url'] . '#documents' : '',
        ), $library, array('programs' => $programs));
        // Filing a document moves no page fingerprint, so the tag is the content's own hash.
        $etag = kop_mobile_etag(array('documents', $kind, $id, md5((string) wp_json_encode($data))));
        if (kop_mobile_etag_matches($request, $etag)) return kop_mobile_not_modified($etag);
        return kop_mobile_response($data, $etag, 300);
    }
}

// ---------------------------------------------------------------------------
// News
// ---------------------------------------------------------------------------

if (!function_exists('kop_mobile_news_card')) {
    /**
     * One article as the app draws it, from a kop_facility_pages_news() /
     * operator news item: {id, title, outlet, date, date_label, url, type,
     * summary, image; aside = a celebrity or viral story the page collapses;
     * passing = the article names the program only in passing, folded apart too;
     * archive_url = the archived copy when url is the real article}.
     * Named keys only.
     */
    function kop_mobile_news_card($item) {
        if (!is_array($item)) return null;
        $card = array();
        foreach (array('id', 'title', 'outlet', 'date', 'date_label', 'url', 'type', 'summary', 'image', 'link_type', 'about', 'aside', 'passing') as $k) {
            if (array_key_exists($k, $item)) $card[$k] = $item[$k];
        }
        if (array_key_exists('url', $item)) $card['archive_url'] = (string) ($item['archive'] ?? '');
        $card['featured'] = kop_mobile_news_featured((int) ($item['id'] ?? 0));
        return $card;
    }
}

if (!function_exists('kop_mobile_news_featured')) {
    /**
     * Picked as essential reporting (inc/featured-reporting.php): {note, byline,
     * page_url}; null otherwise. byline = the article's author as printed ('' when
     * it is only the outlet's name), read only for picked articles.
     */
    function kop_mobile_news_featured($news_id) {
        if ($news_id <= 0 || !function_exists('kop_feat_get')) return null;
        $f = kop_feat_get($news_id);
        if (!$f) return null;
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT author, publication_name FROM news_submissions WHERE id = %d', $news_id), ARRAY_A);
        $byline = is_array($row) ? kop_feat_byline((string) $row['author'], (string) $row['publication_name']) : '';
        return array('note' => (string) $f['note'], 'byline' => $byline, 'page_url' => kop_feat_url());
    }
}

if (!function_exists('kop_mobile_news_feat_first')) {
    /** The page's news with the picked articles first, as the website lists them. */
    function kop_mobile_news_feat_first(array $news) {
        return function_exists('kop_feat_first') ? kop_feat_first($news) : $news;
    }
}

if (!function_exists('kop_mobile_feat_rev')) {
    function kop_mobile_feat_rev() {
        return function_exists('kop_feat_rev') ? kop_feat_rev() : '';
    }
}

if (!function_exists('kop_mobile_news_public_columns')) {
    /** The news_submissions columns the feed reads. Nothing else is ever selected here. */
    function kop_mobile_news_public_columns($alias = 'n') {
        $cols = array('id', 'article_title', 'alternate_title', 'publication_name', 'publication_date', 'article_url', 'article_type', 'summary', 'content_warnings', 'story_group_id', 'story_arc_id');
        if (kop_mobile_news_has_column('archive_url')) $cols[] = 'archive_url';
        return implode(', ', array_map(function ($c) use ($alias) { return $alias . '.' . $c; }, $cols));
    }
}

if (!function_exists('kop_mobile_news_has_column')) {
    function kop_mobile_news_has_column($column) {
        global $wpdb;
        static $cols = null;
        if ($cols === null) {
            $cols = array();
            $suppress = $wpdb->suppress_errors(true);
            $rows = $wpdb->get_results('SELECT * FROM news_submissions LIMIT 1', ARRAY_A);
            $wpdb->suppress_errors($suppress);
            if (is_array($rows) && isset($rows[0]) && is_array($rows[0])) $cols = array_keys($rows[0]);
        }
        return in_array($column, $cols, true);
    }
}

if (!function_exists('kop_mobile_news_item')) {
    /**
     * One feed row -> the card the app draws, with the facilities it is linked
     * to (news_facility_links) and its ongoing story. $facilities and $arcs are
     * the batch lookups the feed builds once per page.
     */
    function kop_mobile_news_item(array $row, array $facilities = array(), array $arcs = array()) {
        $id = (int) $row['id'];
        $date = (string) ($row['publication_date'] ?? '');
        $warnings = json_decode((string) ($row['content_warnings'] ?? ''), true);
        $arc_id = (int) ($row['story_arc_id'] ?? 0);
        // url = the real article (else the archived copy); archive_url = the archived copy beside it.
        require_once get_stylesheet_directory() . '/api/lib-news-archive.php';
        $links = kop_news_links((string) ($row['article_url'] ?? ''), (string) ($row['archive_url'] ?? ''));
        return array(
            'id'               => $id,
            'title'            => trim((string) (!empty($row['alternate_title']) ? $row['alternate_title'] : $row['article_title'])),
            'outlet'           => trim((string) ($row['publication_name'] ?? '')),
            'date'             => $date,
            'date_label'       => ($date !== '' && function_exists('kop_facility_pages_date_label')) ? kop_facility_pages_date_label($date) : $date,
            'url'              => $links['original'] !== '' ? $links['original'] : ($links['archive'] !== '' ? $links['archive'] : (string) ($row['article_url'] ?? '')),
            'archive_url'      => $links['original'] !== '' ? $links['archive'] : '',
            'type'             => trim((string) ($row['article_type'] ?? '')),
            'summary'          => trim((string) ($row['summary'] ?? '')),
            'content_warnings' => is_array($warnings) ? array_values(array_filter(array_map('strval', $warnings), 'strlen')) : array(),
            'image'            => function_exists('kop_news_image') ? kop_news_image($id, (string) ($row['article_url'] ?? '')) : null,
            'facilities'       => array_values($facilities[$id] ?? array()),
            'story_arc'        => ($arc_id > 0 && isset($arcs[$arc_id])) ? array('title' => (string) $arcs[$arc_id]['title'], 'slug' => (string) $arcs[$arc_id]['slug']) : null,
            'story_group_id'   => !empty($row['story_group_id']) ? (int) $row['story_group_id'] : null,
            'featured'         => kop_mobile_news_featured($id),
        );
    }
}

if (!function_exists('kop_mobile_news_facilities_for')) {
    /** news id => [{id, name, slug, url}] for the facilities each article is linked to. */
    function kop_mobile_news_facilities_for(array $news_ids) {
        global $wpdb;
        $news_ids = array_values(array_unique(array_filter(array_map('intval', $news_ids))));
        if (!$news_ids || !function_exists('kop_facility_pages_table_exists') || !kop_facility_pages_table_exists('news_facility_links')) return array();
        $rows = $wpdb->get_results(
            'SELECT l.news_id, f.id, f.name FROM news_facility_links l JOIN facilities_v2 f ON f.id = l.facility_id
              WHERE l.news_id IN (' . implode(',', $news_ids) . ') ORDER BY l.news_id, f.name',
            ARRAY_A
        );
        $index = function_exists('kop_facility_pages_index') ? kop_facility_pages_index() : array('ids' => array());
        $out = array();
        foreach ((array) $rows as $r) {
            $fid = (int) $r['id'];
            $entry = $index['ids'][$fid] ?? null;
            $out[(int) $r['news_id']][] = array(
                'id'   => $fid,
                'name' => (string) $r['name'],
                'slug' => $entry ? (string) $entry['slug'] : '',
                'url'  => function_exists('kop_facility_page_url') ? kop_facility_page_url($fid) : '',
            );
        }
        return $out;
    }
}

if (!function_exists('kop_mobile_news_arcs')) {
    /**
     * Every story arc by id: {id, title, slug, description, status, article_count,
     * latest_date, facility: {label, url}|null}. Empty before the news_story_arcs migration.
     */
    function kop_mobile_news_arcs() {
        global $wpdb;
        static $memo = null;
        if ($memo !== null) return $memo;
        $memo = array();
        if (!function_exists('kop_facility_pages_table_exists') || !kop_facility_pages_table_exists('news_story_arcs') || !kop_mobile_news_has_column('story_arc_id')) return $memo;
        $rows = $wpdb->get_results(
            "SELECT a.id, a.title, a.slug, a.description, a.status, a.facility_label, a.facility_url, a.display_order,
                    (SELECT COUNT(*) FROM news_submissions s WHERE s.story_arc_id = a.id AND s.status IN ('approved','published')) AS article_count,
                    (SELECT MAX(s.publication_date) FROM news_submissions s WHERE s.story_arc_id = a.id AND s.status IN ('approved','published')) AS latest_date
               FROM news_story_arcs a
              ORDER BY a.display_order ASC, a.id ASC",
            ARRAY_A
        );
        foreach ((array) $rows as $a) {
            $memo[(int) $a['id']] = array(
                'id'            => (int) $a['id'],
                'title'         => (string) $a['title'],
                'slug'          => (string) $a['slug'],
                'description'   => trim((string) $a['description']),
                'status'        => (string) $a['status'],
                'article_count' => (int) $a['article_count'],
                'latest_date'   => (string) $a['latest_date'],
                'facility'      => function_exists('kop_news_arc_facility_link') ? kop_news_arc_facility_link($a) : null,
            );
        }
        return $memo;
    }
}

if (!function_exists('kop_mobile_news_feed')) {
    /**
     * The news feed page the app lists. $args: page (1+), per_page (1..50),
     * archive (YYYY-MM), story (arc slug), facility (facility id), featured (1 =
     * only the articles picked as essential reporting). Same rows
     * and order as templates/page-news-feed.php: approved or published,
     * Indian boarding school articles left to their own page, newest first.
     *
     * Returns {items, total, page, per_page, pages, months: [{month, count}],
     * arcs: [active arcs with articles], story: the filtered arc or null,
     * featured: the newest picks (up to 3, newest pick first) on the unfiltered
     * first page, else [], featured_total: how many are picked}.
     */
    function kop_mobile_news_feed(array $args = array()) {
        global $wpdb;
        $page = max(1, (int) ($args['page'] ?? 1));
        $per_page = max(1, min(50, (int) ($args['per_page'] ?? 20)));
        $archive = trim((string) ($args['archive'] ?? ''));
        $story = function_exists('sanitize_title') ? sanitize_title((string) ($args['story'] ?? '')) : strtolower(trim((string) ($args['story'] ?? '')));
        $facility = (int) ($args['facility'] ?? 0);
        $only_featured = !empty($args['featured']) && (string) $args['featured'] !== '0';
        $feat_map = function_exists('kop_feat_map') ? kop_feat_map() : array();

        $empty = array('items' => array(), 'total' => 0, 'page' => $page, 'per_page' => $per_page, 'pages' => 0, 'months' => array(), 'arcs' => array(), 'story' => null, 'featured' => array(), 'featured_total' => count($feat_map));
        if (!function_exists('kop_facility_pages_table_exists') || !kop_facility_pages_table_exists('news_submissions')) return $empty;

        $exclude = function_exists('kop_ischools_news_exclude_sql') ? kop_ischools_news_exclude_sql('n.id') : '';
        $where = "n.status IN ('approved','published')" . $exclude;
        if ($archive !== '' && preg_match('/^\d{4}-\d{2}$/', $archive)) {
            $where .= $wpdb->prepare(' AND SUBSTR(n.publication_date, 1, 7) = %s', $archive);
        }
        $arcs = kop_mobile_news_arcs();
        $current_arc = null;
        if ($story !== '') {
            foreach ($arcs as $a) {
                if ($a['slug'] === $story) { $current_arc = $a; break; }
            }
            if (!$current_arc) return $empty;
            $where .= $wpdb->prepare(' AND n.story_arc_id = %d', $current_arc['id']);
        }
        if ($facility > 0) {
            if (!kop_facility_pages_table_exists('news_facility_links')) return $empty;
            $where .= $wpdb->prepare(' AND EXISTS (SELECT 1 FROM news_facility_links l WHERE l.news_id = n.id AND l.facility_id = %d)', $facility);
        }
        if ($only_featured) {
            if (!$feat_map) return $empty;
            $where .= ' AND n.id IN (' . implode(',', array_map('intval', array_keys($feat_map))) . ')';
        }

        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM news_submissions n WHERE $where");
        $cols = kop_mobile_news_public_columns('n');
        if (!kop_mobile_news_has_column('story_arc_id')) $cols = str_replace(', n.story_arc_id', ', NULL AS story_arc_id', $cols);
        if (!kop_mobile_news_has_column('story_group_id')) $cols = str_replace(', n.story_group_id', ', NULL AS story_group_id', $cols);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT $cols FROM news_submissions n WHERE $where ORDER BY n.publication_date DESC, n.created_at DESC, n.id DESC LIMIT %d OFFSET %d",
            $per_page, ($page - 1) * $per_page
        ), ARRAY_A);
        $rows = is_array($rows) ? $rows : array();

        $facilities = kop_mobile_news_facilities_for(wp_list_pluck($rows, 'id'));
        $items = array();
        foreach ($rows as $r) $items[] = kop_mobile_news_item($r, $facilities, $arcs);

        $months = array();
        $month_rows = $wpdb->get_results(
            "SELECT SUBSTR(n.publication_date, 1, 7) AS month, COUNT(*) AS cnt FROM news_submissions n
              WHERE n.status IN ('approved','published') AND n.publication_date IS NOT NULL AND n.publication_date <> ''$exclude
              GROUP BY month ORDER BY month DESC",
            ARRAY_A
        );
        foreach ((array) $month_rows as $m) {
            if (preg_match('/^\d{4}-\d{2}$/', (string) $m['month'])) $months[] = array('month' => (string) $m['month'], 'count' => (int) $m['cnt']);
        }

        $active = array();
        foreach ($arcs as $a) {
            if ($a['status'] === 'active' && $a['article_count'] > 0) $active[] = $a;
        }

        // The newest picks, as the website's news feed shows them above the list.
        $featured = array();
        if ($feat_map && $page === 1 && $archive === '' && !$current_arc && $facility <= 0 && !$only_featured && function_exists('kop_feat_items')) {
            $pick_ids = array_map(function ($it) { return (int) $it['id']; }, kop_feat_items('picked', 3));
            if ($pick_ids) {
                $prows = $wpdb->get_results("SELECT $cols FROM news_submissions n WHERE n.id IN (" . implode(',', $pick_ids) . ')', ARRAY_A);
                $by_id = array();
                foreach ((array) $prows as $r) $by_id[(int) $r['id']] = $r;
                $pfac = kop_mobile_news_facilities_for($pick_ids);
                foreach ($pick_ids as $pid) {
                    if (isset($by_id[$pid])) $featured[] = kop_mobile_news_item($by_id[$pid], $pfac, $arcs);
                }
            }
        }

        return array(
            'items'          => $items,
            'total'          => $total,
            'page'           => $page,
            'per_page'       => $per_page,
            'pages'          => (int) ceil($total / $per_page),
            'months'         => $months,
            'arcs'           => $active,
            'story'          => $current_arc,
            'featured'       => $featured,
            'featured_total' => count($feat_map),
        );
    }
}

if (!function_exists('kop_mobile_news_rest')) {
    function kop_mobile_news_rest($request) {
        global $wpdb;
        $args = array(
            'page'     => $request->get_param('page'),
            'per_page' => $request->get_param('per_page') === null ? 20 : $request->get_param('per_page'),
            'archive'  => $request->get_param('archive'),
            'story'    => $request->get_param('story'),
            'facility' => $request->get_param('facility'),
            'featured' => $request->get_param('featured'),
        );
        $stamp = '';
        if (function_exists('kop_facility_pages_table_exists') && kop_facility_pages_table_exists('news_submissions')) {
            $row = $wpdb->get_row("SELECT COUNT(*) AS n, MAX(updated_at) AS u FROM news_submissions WHERE status IN ('approved','published')", ARRAY_A);
            $stamp = is_array($row) ? (int) $row['n'] . '|' . (string) $row['u'] : '';
        }
        // Facility links and story groups decide the ?facility= and ?story= lists (kop_record_changed()).
        $etag = kop_mobile_etag(array('news', $stamp, (int) get_option('kop_rev_news', 0), wp_json_encode($args), kop_mobile_feat_rev()));
        if (kop_mobile_etag_matches($request, $etag)) return kop_mobile_not_modified($etag);
        return kop_mobile_response(kop_mobile_news_feed($args), $etag, 300);
    }
}

// ---------------------------------------------------------------------------
// Resources
// ---------------------------------------------------------------------------

if (!function_exists('kop_mobile_resources')) {
    /**
     * The /resources/ page's groups as the website prints them (kop_resources_render_group()): an entry
     * with neither an address nor a contact line is dropped, an internal page is resolved to its address
     * and keeps its slug in 'page' (the app opens its Send tab for the data form). Named keys only.
     */
    function kop_mobile_resources() {
        $groups = array();
        foreach (function_exists('kop_resources_groups') ? kop_resources_groups() : array() as $group) {
            $entries = array();
            foreach ((array) ($group['entries'] ?? array()) as $entry) {
                $url = kop_resources_entry_url($entry);
                $contact = trim((string) ($entry['contact'] ?? ''));
                if ($url === '' && $contact === '') continue;
                $links = array();
                foreach ((array) ($entry['links'] ?? array()) as $label => $href) {
                    $links[] = array('label' => (string) $label, 'url' => (string) $href);
                }
                $entries[] = array(
                    'name'     => (string) $entry['name'],
                    'url'      => $url,
                    'page'     => (string) ($entry['page'] ?? ''),
                    'contact'  => $contact,
                    'note'     => (string) ($entry['note'] ?? ''),
                    'archived' => !empty($entry['archived']),
                    'links'    => $links,
                );
            }
            if (!$entries) continue;
            $groups[] = array(
                'heading' => (string) $group['heading'],
                'intro'   => (string) ($group['intro'] ?? ''),
                'entries' => $entries,
            );
        }
        $page = function_exists('get_page_by_path') ? get_page_by_path(KOP_RESOURCES_SLUG) : null;
        return array(
            'api_version' => KOP_MOBILE_API_VERSION,
            'url'         => $page ? (string) get_permalink($page) : home_url('/' . KOP_RESOURCES_SLUG . '/'),
            'total'       => array_sum(array_map(function ($g) { return count($g['entries']); }, $groups)),
            'groups'      => $groups,
        );
    }
}

if (!function_exists('kop_mobile_resources_rest')) {
    function kop_mobile_resources_rest($request) {
        $data = kop_mobile_resources();
        $etag = kop_mobile_etag(array('resources', md5((string) wp_json_encode($data))));
        if (kop_mobile_etag_matches($request, $etag)) return kop_mobile_not_modified($etag);
        return kop_mobile_response($data, $etag, 3600);
    }
}

// ---------------------------------------------------------------------------
// Responses
// ---------------------------------------------------------------------------

if (!function_exists('kop_mobile_etag')) {
    function kop_mobile_etag(array $parts) {
        return '"' . md5(implode('|', array_map('strval', $parts)) . '|v' . KOP_MOBILE_API_VERSION) . '"';
    }
}

if (!function_exists('kop_mobile_etag_matches')) {
    function kop_mobile_etag_matches($request, $etag) {
        $sent = trim((string) $request->get_header('if_none_match'));
        if ($sent === '') return false;
        foreach (explode(',', $sent) as $candidate) {
            $candidate = trim($candidate);
            if (strpos($candidate, 'W/') === 0) $candidate = substr($candidate, 2);
            if ($candidate === $etag) return true;
        }
        return false;
    }
}

if (!function_exists('kop_mobile_response')) {
    function kop_mobile_response($data, $etag, $max_age = 600) {
        $res = new WP_REST_Response($data, 200);
        $res->header('ETag', $etag);
        $res->header('Cache-Control', 'public, max-age=' . (int) $max_age . ', stale-while-revalidate=3600');
        return $res;
    }
}

if (!function_exists('kop_mobile_not_modified')) {
    function kop_mobile_not_modified($etag) {
        $res = new WP_REST_Response(null, 304);
        $res->header('ETag', $etag);
        return $res;
    }
}

if (!function_exists('kop_mobile_not_found')) {
    function kop_mobile_not_found($message) {
        return new WP_Error('kop_mobile_not_found', $message, array('status' => 404));
    }
}

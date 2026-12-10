<?php
/**
 * Offline check of the generated operator pages (inc/operator-pages.php)
 * against the SQLite mirror of production (tmp/prod.sqlite, written by
 * scripts/sync-prod-sqlite.py). WordPress is stubbed by
 * scripts/kop-test-harness.php; the module's real SQL runs through
 * PDO/SQLite. Read-only.
 *
 * Usage (Local's bundled PHP):
 *   php.exe -n -d extension_dir=<php>/ext -d extension=mbstring -d extension=pdo_sqlite \
 *       scripts/test-operator-pages.php [--db=tmp/prod.sqlite] [--out=<dir>]
 *
 * Renders every operator page to <out>/<slug>.html for a look in a browser.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$args = getopt('', array('db::', 'out::'));
$db_path = $args['db'] ?? (dirname(__DIR__) . '/tmp/prod.sqlite');
$out_dir = $args['out'] ?? (dirname(__DIR__) . '/tmp/operator-pages');
if (!file_exists($db_path)) {
    fwrite(STDERR, "No mirror at $db_path (run scripts/sync-prod-sqlite.py).\n");
    exit(2);
}
if (!is_dir($out_dir)) mkdir($out_dir, 0777, true);

require __DIR__ . '/kop-test-harness.php';
require_once dirname(__DIR__) . '/inc/operator-pages.php';
require_once dirname(__DIR__) . '/inc/operator-history.php';
require_once dirname(__DIR__) . '/inc/profile-timeline.php';

$failures = 0;
$check = function ($label, $ok, $detail = '') use (&$failures) {
    if (!$ok) $failures++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n";
};

// ---------------------------------------------------------------------------
// Index
// ---------------------------------------------------------------------------

echo "-- Index --\n";
$index = kop_operator_pages_index(true);
$total = (int) $wpdb->get_var('SELECT COUNT(*) FROM wpdl_kop_operators');
printf("  operators: %d records, %d pages, %d folded into another\n", $total, count($index['ids']), count($index['alias_of']));
$check('every record has a page or folds into one', count($index['ids']) + count($index['alias_of']) === $total);
$bad = array();
foreach ($index['ids'] as $id => $e) {
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $e['slug'])) $bad[] = "$id:{$e['slug']}";
}
$check('every slug is lowercase a-z, 0-9 and single dashes', !$bad, implode(' | ', array_slice($bad, 0, 5)));
$check('slug map and id map agree', count($index['slugs']) === count($index['ids']));
foreach ($index['alias_of'] as $dup => $lead) {
    echo "  duplicate $dup folds into $lead ({$index['ids'][$lead]['name']})\n";
}

// ---------------------------------------------------------------------------
// Name lookup, as the glossary and the facility pages use it
// ---------------------------------------------------------------------------

echo "\n-- Name lookup --\n";
$probes = array(
    'CEDU'                   => 'cedu',
    'Straight, Inc.'         => 'straight-inc',
    'Straight Inc.'          => 'straight-inc',
    'Teen Challenge'         => 'teen-challenge',
    'WWASPS'                 => 'world-wide-association-of-specialty-programs-and-schools',
    'UHS'                    => 'universal-health-services',
    'Universal Health Services' => 'universal-health-services',
    'Three Springs'          => 'three-springs-inc',
    'Aspen Education Group'  => 'aspen-education-group',
    'Acadia Healthcare'      => 'acadia-healthcare',
);
foreach ($probes as $name => $slug) {
    $url = kop_operator_page_url_for_name($name);
    $check("'$name' finds its page", $url === home_url('/operator/' . $slug . '/'), $url);
}
$check('an unknown name finds nothing', kop_operator_page_url_for_name('No Such Holdings 9000') === '');

// ---------------------------------------------------------------------------
// Routing
// ---------------------------------------------------------------------------

echo "\n-- Routing --\n";
$route = function ($slug) {
    $GLOBALS['kop_test_query_vars'] = array('kop_operator' => $slug);
    $GLOBALS['kop_operator_page'] = null;
    $GLOBALS['kop_test_status'] = 0;
    $GLOBALS['wp_query'] = new WP_Query();
    try {
        kop_operator_pages_route();
    } catch (KOP_Test_Redirect $r) {
        return 'redirect ' . $r->status . ' ' . $r->url;
    }
    if (!empty($GLOBALS['wp_query']->is_404)) return '404';
    return kop_operator_pages_is_page() ? 'page ' . $GLOBALS['kop_test_status'] : 'nothing';
};
$first = array_key_first($index['ids']);
$check('a slug renders', $route($index['ids'][$first]['slug']) === 'page 200');
$check('an id redirects to its slug', strpos($route((string) $first), 'redirect 301') === 0);
$check('an unknown slug is a 404', $route('no-such-company') === '404');
$GLOBALS['kop_test_query_vars'] = array('kop_operator' => KOP_OPERATOR_INDEX_VAR);
$GLOBALS['kop_operator_index'] = null;
kop_operator_pages_route();
$check('/operator/ is the index of every company', kop_operator_pages_is_index() && count($GLOBALS['kop_operator_index']['rows']) === count($index['ids']));
$kop_majors = array_values(array_filter($GLOBALS['kop_operator_index']['rows'], function ($r) { return $r['major']; }));
printf("  index: %d companies, %d major
", count($GLOBALS['kop_operator_index']['rows']), count($kop_majors));
ob_start();
include dirname(__DIR__) . '/templates/operator-index.php';
$kop_index_html = ob_get_clean();
file_put_contents($out_dir . '/_index.html', $kop_index_html);
$check('the index prints a card per company, no flat list (Claude note #13)', substr_count($kop_index_html, 'class="kop-oi-card"') === count($GLOBALS['kop_operator_index']['rows']) && strpos($kop_index_html, 'kop-fp-records') === false);
$kop_closed = array_values(array_filter($GLOBALS['kop_operator_index']['rows'], function ($r) { return !$r['active']; }));
$check('the index splits operating companies from closed ones', strpos($kop_index_html, 'id="active"') !== false && ($kop_closed ? strpos($kop_index_html, 'id="defunct"') > strpos($kop_index_html, 'id="active"') : true));
$check('a stated status settles operating or closed',
    kop_operator_history_is_active(array('status' => 'Active', 'programs' => 3, 'open' => 0))
    && !kop_operator_history_is_active(array('status' => 'Defunct', 'programs' => 3, 'open' => 2))
    && !kop_operator_history_is_active(array('status' => 'Acquired', 'programs' => 0, 'open' => 0))
    && !kop_operator_history_is_active(array('status' => 'Merged', 'programs' => 0, 'open' => 0)));
$check('without a status, open programs decide',
    kop_operator_history_is_active(array('status' => '', 'programs' => 3, 'open' => 1))
    && !kop_operator_history_is_active(array('status' => 'unknown', 'programs' => 2, 'open' => 0))
    && kop_operator_history_is_active(array('status' => '', 'programs' => 0, 'open' => 0)));
$GLOBALS['kop_operator_index'] = null;

// Written history: drafts for admins only, links made safe.
$draft = array('history' => array('Founded in [1990](https://example.org/a) by <b>X</b>.'), 'historyStatus' => 'draft', 'historySources' => array('A source | https://example.org/s'));
$check('a draft is hidden from readers', kop_operator_history_written($draft, false) === null);
$w = kop_operator_history_written($draft, true);
$check('a draft is shown to admins', $w && $w['status'] === 'draft' && $w['sources'][0]['url'] === 'https://example.org/s');
$published = $draft; $published['historyStatus'] = 'published';
$check('a published history is shown to readers', kop_operator_history_written($published, false) !== null);
$html = kop_operator_history_paragraph_html($draft['history'][0]);
$check('history text is escaped and its links kept', strpos($html, '&lt;b&gt;') !== false && strpos($html, '<a href="https://example.org/a"') !== false, $html);
$kop_seed = json_decode((string) file_get_contents(dirname(__DIR__) . '/seeds/operator-histories.json'), true);
$kop_seed_missing = array();
foreach ((array) ($kop_seed['companies'] ?? array()) as $c) {
    if (!isset($index['names'][kop_facility_pages_name_key($c['name'])])) $kop_seed_missing[] = $c['name'];
}
$check('every drafted history names a company with a page', $kop_seed && !$kop_seed_missing, implode(' | ', $kop_seed_missing));
$check('a draft carries its review notes for admins', ($w['notes'] ?? null) === '' && kop_operator_history_written($draft + array('historyReviewNotes' => 'x'), true)['notes'] === 'x');
$check('a javascript: link stays text', strpos(kop_operator_history_paragraph_html('[x](javascript:alert(1))'), '<a') === false);
foreach ($index['alias_of'] as $dup => $lead) {
    $check("duplicate record $dup redirects to the canonical page", strpos($route((string) $dup), 'redirect 301 ' . home_url('/operator/' . $index['ids'][$lead]['slug'] . '/')) === 0);
}

// ---------------------------------------------------------------------------
// Every page
// ---------------------------------------------------------------------------

echo "\n-- Pages --\n";
$template = dirname(__DIR__) . '/templates/operator-page.php';
$with = array('timeline' => 0, 'people' => 0, 'program_docs' => 0, 'facilities' => 0, 'news' => 0, 'lawsuits' => 0, 'memorials' => 0, 'network' => 0, 'parents' => 0, 'subsidiaries' => 0);
$facility_links = 0;
$facility_pages = 0;
// Teen Challenge's founding year is only in its milestone (Review inbox > Company milestones): approve it here.
$GLOBALS['kop_test_options']['kop_company_milestones_review'] = array(
    'teen-challenge-1958-72a6ec1b' => array('decision' => 'approved'),
    'teen-challenge-2026-4d311033' => array('decision' => 'approved'),
    // UHS bought Psychiatric Solutions in 2010: the deal that dates UHS's years at the programs PSI ran.
    'universal-health-services-uhs-2010-faaa5fe6' => array('decision' => 'approved'),
    // Acadia bought CRC, Aspen's owner, in 2015 (approved on production): it vouches for Youth Care of Utah's move.
    'acadia-healthcare-2015-608e3f18' => array('decision' => 'approved'),
);
// How many program lists the page's section of that id holds (0 when it has no such section).
$program_lists = static function ($html, $id) {
    return preg_match('~<section class="kop-fp-section" id="' . $id . '"[^>]*>(.*?)</section>~s', $html, $m) ? substr_count($m[1], 'kop-fp-siblings') : 0;
};
foreach ($index['ids'] as $id => $e) {
    $data = kop_operator_page_data($id);
    $check("page data for {$e['slug']}", is_array($data));
    if (!$data) continue;
    foreach (array('facilities', 'news', 'lawsuits', 'memorials', 'parents', 'subsidiaries') as $k) {
        if (!empty($data[$k])) $with[$k]++;
    }
    if ($data['network_url'] !== '') $with['network']++;
    if (!empty($data['timeline'])) $with['timeline']++;
    if ($e['slug'] === 'universal-health-services') {
        // UHS bought hospitals that opened decades before it, and no years of its own are on
        // record: none of their openings or deaths may land on its timeline (owner, 2026-11-02:
        // nothing from before the company ran the program).
        // Its PSI programs count from 2010; Provo Canyon School from 2000, when UHS bought it from
        // Charter (the record says "Universal Health Services (since 2000)", UHS 10-Ks).
        $early = array();
        $psi = false;
        foreach ($data['timeline'] as $y) foreach ($y['events'] as $ev) {
            $from = strpos($ev['title'], 'Provo Canyon School') !== false ? 2000 : 2010;
            if ($y['year'] < $from && in_array($ev['kind'], array('opened', 'death', 'incident', 'takeover', 'began'), true)) $early[] = $y['year'] . ' ' . $ev['title'];
            if ($y['year'] === 2010 && $ev['kind'] === 'deal' && strpos($ev['title'], 'Psychiatric Solutions') !== false && count($ev['items']) > 0) $psi = true;
        }
        $check('the UHS timeline has no program years from before it owned them', !$early, implode(' | ', $early));
        $check('the UHS timeline has the 2010 Psychiatric Solutions deal carrying its programs', $psi);
    }
    if ($e['slug'] === 'aspen-education-group') {
        // Founded 1997: Camp Huntington (opened 1961) and the rest of its older programs' openings stay off.
        $early = array();
        foreach ($data['timeline'] as $y) foreach ($y['events'] as $ev) if ($y['year'] < 1997 && in_array($ev['kind'], array('opened', 'closed'), true)) $early[] = $y['year'] . ' ' . $ev['title'];
        $check('the Aspen timeline has no program openings from before its founding', !$early, implode(' | ', $early));
        // Sales and transfers from the programs' own lists of operators ("Aspen Education Group (until 2015)",
        // then Acadia HealthCare with no year): Acadia counts as the buyer only because the approved 2015 deal
        // says so, and the program rides on that deal.
        $handovers = array();
        $on_deal = false;
        foreach ($data['timeline'] as $y) foreach ($y['events'] as $ev) {
            if ($ev['kind'] === 'handover') $handovers[] = $y['year'] . ' ' . $ev['title'];
            if ($y['year'] === 2015 && $ev['kind'] === 'deal' && in_array('Youth Care of Utah', array_column($ev['items'], 'name'), true)) $on_deal = true;
        }
        $check('the Aspen timeline has Youth Care of Utah going to Acadia with the 2015 deal', $on_deal, implode(' | ', $handovers));
    }
    if ($e['slug'] === 'charter-behavioral-health-systems') {
        // Provo Canyon School lists Charter until 2000, then UHS from 2000: UHS bought it from Charter.
        $titles = array();
        foreach ($data['timeline'] as $y) foreach ($y['events'] as $ev) $titles[] = $y['year'] . ' ' . $ev['title'] . ' / ' . $ev['lead'];
        $check('the Charter timeline hands Provo Canyon School to UHS in 2000', (bool) preg_grep('/^2000 Provo Canyon School passed to Universal Health Services/', $titles) && !preg_grep('/Next on record/', $titles), implode(' | ', $titles));
    }
    if ($e['slug'] === 'sequel-tsi') {
        // Capital Academy lists Sequel TSI until 2021, then Willow Grove with no year (only "by 2022-04-26"
        // in the sources): the timeline must not name Willow Grove as the buyer.
        $titles = array();
        foreach ($data['timeline'] as $y) foreach ($y['events'] as $ev) $titles[] = $y['year'] . ' ' . $ev['title'] . ' / ' . $ev['lead'];
        $check('the Sequel timeline does not hand Capital Academy straight to Willow Grove', !preg_grep('/passed to Willow Grove/', $titles) && (bool) preg_grep('/^2021 Stopped running .* \/ Next on record: Willow Grove/', $titles), implode(' | ', $titles));
    }
    if ($e['slug'] === 'psychiatric-solutions-inc') {
        // Its programs went to UHS in 2010: on the approved deal (the milestone above) or as a handover.
        $titles = array();
        $to_uhs = false;
        foreach ($data['timeline'] as $y) foreach ($y['events'] as $ev) {
            $titles[] = $y['year'] . ' ' . $ev['title'];
            if ($y['year'] === 2010 && strpos($ev['title'], 'Universal Health Services') !== false && count($ev['items']) > 1) $to_uhs = true;
        }
        $check('the Psychiatric Solutions timeline has its programs passing to UHS in 2010', $to_uhs, implode(' | ', $titles));
    }
    if ($e['slug'] === 'teen-challenge') {
        // No founding year and no opening years on record, but it is the only operator its
        // programs have had: their lawsuits and closings are its history. One article naming
        // it in passing must not bring in the Provo Canyon School story.
        $kinds = array();
        $titles = array();
        foreach ($data['timeline'] as $y) foreach ($y['events'] as $ev) { $kinds[$ev['kind']] = ($kinds[$ev['kind']] ?? 0) + 1; $titles[] = $ev['title']; }
        $check('the Teen Challenge timeline has its programs\' lawsuits and closings', ($kinds['lawsuit'] ?? 0) > 1 && isset($kinds['closed']), json_encode($kinds));
        $check('the Teen Challenge timeline has no Provo Canyon story', !preg_grep('/Provo Canyon/i', $titles));
    }
    if (!empty($data['people']['leaders'])) $with['people']++;
    if (!empty($data['program_docs']['programs'])) $with['program_docs']++;
    foreach ($data['facilities'] as $f) {
        $facility_links++;
        if ($f['has_page']) $facility_pages++;
    }
    $GLOBALS['kop_operator_page'] = $data;
    ob_start();
    include $template;
    $html = ob_get_clean();
    file_put_contents($out_dir . '/' . $e['slug'] . '.html', $html);
    $check("{$e['slug']} renders its name", strpos($html, esc_html($data['name'])) !== false);
    if (count($data['facilities']) > 0) {
        $check("{$e['slug']} lists its programs", $program_lists($html, 'programs') === 1);
    }
    // Programs outside the industry have their own list, in the same style.
    $check("{$e['slug']} lists related programs only when it has some", $program_lists($html, 'related') === (empty($data['related']) ? 0 : 1));
}
printf("  pages with programs: %d, news: %d, lawsuits: %d, deaths on record: %d, parents: %d, subsidiaries: %d, on the network map: %d\n",
    $with['facilities'], $with['news'], $with['lawsuits'], $with['memorials'], $with['parents'], $with['subsidiaries'], $with['network']);
printf("  pages with a timeline: %d, people: %d, program documents: %d
", $with['timeline'], $with['people'], $with['program_docs']);
printf("  program links: %d, of which to a facility page: %d\n", $facility_links, $facility_pages);
echo "  rendered to $out_dir\n";

echo $failures ? "\n$failures failure(s).\n" : "\nAll checks passed.\n";
exit($failures ? 1 : 0);

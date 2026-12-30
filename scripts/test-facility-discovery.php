<?php
/**
 * Offline checks for facilities found in the news (inc/facility-discovery.php)
 * against the production mirror in tmp/prod.sqlite.
 *
 *   php scripts/test-facility-discovery.php [--db=tmp/prod.sqlite]
 *
 * No Groq calls: the model's reply is faked. The new record is built and
 * validated but not saved (the writes need MySQL locks).
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$args = getopt('', array('db::'));
$db_path = $args['db'] ?? (dirname(__DIR__) . '/tmp/prod.sqlite');
if (!file_exists($db_path)) {
    fwrite(STDERR, "No mirror at $db_path (run scripts/sync-prod-sqlite.py).\n");
    exit(2);
}

require __DIR__ . '/kop-test-harness.php';
require_once dirname(__DIR__) . '/inc/closure-reports.php';
require_once dirname(__DIR__) . '/inc/facility-discovery.php';
require_once dirname(__DIR__) . '/inc/indigenous-schools.php';

$failures = 0;
$check = function ($label, $ok, $detail = '') use (&$failures) {
    if (!$ok) $failures++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n";
};

// ---------------------------------------------------------------------------
echo "-- Names the scan would ask about --\n";
$index = kop_facdisc_alias_index($pdo);
$articles = 0;
$names = array();
foreach ($pdo->query("SELECT id, facilities_mentioned FROM news_submissions WHERE status NOT IN ('rejected','deleted','promotional')") as $r) {
    $r['known'] = array();
    $u = kop_facdisc_unresolved($pdo, $r, $index);
    if ($u) $articles++;
    foreach ($u as $n) $names[kop_normalize_name_key($n)] = $n;
}
printf("  %d articles carry %d distinct names with no record\n", $articles, count($names));
$check('there are names to ask about', count($names) > 0);

// A made-up program: Silver Oak Academy, used here first, has had a record since the scan created it (#100185).
$news = array('facilities_mentioned' => json_encode(array(
    array('name' => 'Provo Canyon School', 'facility_id' => null),
    array('name' => 'Larkspur Hollow Academy', 'facility_id' => null),
    array('name' => 'larkspur hollow academy', 'facility_id' => null),
    array('name' => 'Linked Already', 'facility_id' => 12),
)), 'closure_programs' => array('Three Points Ranch'), 'known' => array());
$u = kop_facdisc_unresolved($pdo, $news, $index);
$check('known names, linked names and repeats are left out; closure programs are added',
    $u === array('Larkspur Hollow Academy', 'Three Points Ranch'), implode(', ', $u));
$news['known'] = array(kop_normalize_name_key('Larkspur Hollow Academy') => array('decision' => 'created', 'facility_id' => 5));
$decided = array();
$u = kop_facdisc_unresolved($pdo, $news, $index, $decided);
$check('a name decided before is not asked again, and its decision comes back', $u === array('Three Points Ranch') && count($decided) === 1);

$look = kop_facdisc_lookalikes($pdo, 'Ashville Academy for Girls', $index);
$look_names = array_column($look, 'unique_name');
echo '  look-alikes for "Ashville Academy for Girls": ' . implode(' | ', $look_names) . "\n";
$check('a misspelled name finds the right record among its look-alikes',
    (bool) array_filter($look_names, static function ($n) { return stripos($n, 'Asheville Academy') !== false; }));
$check('a near-identical name in the same state is caught before a create',
    kop_facdisc_near_duplicate($pdo, 'Ashville Academy for Girls', 'NC') === 11656);
$check('and the same name in another state is not', kop_facdisc_near_duplicate($pdo, 'Ashville Academy for Girls', 'MT') === null);
// Silver Oak Academy and Walker's Point were new until the scan created them (#100185, #100184, 2026-09-29),
// so the new name is made up and those two now check that a record the scan made is found again.
$check('a genuinely new name is not a near duplicate', kop_facdisc_near_duplicate($pdo, 'Larkspur Hollow Academy', 'MD', 'Keymar') === null);
$check('a record the scan created before is found again, not created twice', kop_facdisc_near_duplicate($pdo, 'Silver Oak Academy', 'MD', 'Keymar') === 100185);
$check('a program whose campuses are on record is held ("Maple Lake Academy")',
    in_array(kop_facdisc_near_duplicate($pdo, 'Maple Lake Academy', 'UT', 'Spanish Fork'), array(10475, 10476), true));
$check('a same-city name sharing a distinctive word is held ("Three Points Ranch", Hurricane)',
    kop_facdisc_near_duplicate($pdo, 'Three Points Ranch', 'UT', 'Hurricane') === 10545);
$check('a campus named differently in the same town is held ("Maple Lake Academy - Girls Program")',
    in_array(kop_facdisc_near_duplicate($pdo, 'Maple Lake Academy – Girls Program', 'UT', 'Spanish Fork'), array(10475, 10476), true));
$check('an acronym of a same-state record is held ("Camp SAYLA")', kop_facdisc_near_duplicate($pdo, 'Camp SAYLA', 'AL', '') === 13694);
$check('the same acronym in another state is not', kop_facdisc_near_duplicate($pdo, 'Camp SAYLA', 'GA', '') === null);
$check('generic words alone do not make a duplicate', kop_facdisc_near_duplicate($pdo, 'Spanish Fork Girls Academy Treatment Program', 'UT', 'Provo') === null);
$check('the same words in another city are not', kop_facdisc_near_duplicate($pdo, 'Three Points Ranch', 'UT', 'Provo') === null);
$check('new programs from the dry run stay new, or match only their own record', kop_facdisc_near_duplicate($pdo, 'Zion Hills Academy', 'UT', '') === null
    && kop_facdisc_near_duplicate($pdo, "Walker's Point Youth and Family Center", 'WI', 'Milwaukee') === 100184);
$check('a name of stopwords only has no look-alikes', kop_facdisc_lookalikes($pdo, 'Youth Academy Center', $index) === array());

$check('agencies, police, courts, colleges and jails are decided without Groq',
    kop_facdisc_obvious_kind('Oregon State Police') === 'organization' && kop_facdisc_obvious_kind('Pinellas Technical College') === 'organization'
    && kop_facdisc_obvious_kind('Tillamook County Jail') === 'organization' && kop_facdisc_obvious_kind("Tillamook County Sheriff's Office") === 'organization'
    && kop_facdisc_obvious_kind('Sheppard Pratt Hospital') === 'provider');
$check('programs still go to the model', kop_facdisc_obvious_kind('Silver Oak Academy') === null
    && kop_facdisc_obvious_kind('Knox County Juvenile Detention Center') === null && kop_facdisc_obvious_kind('Hillsborough Residential Hospital for Youth') === null);
$news['known'] = array(kop_normalize_name_key('Larkspur Hollow Academy') => array('decision' => 'needs_place', 'facility_id' => null));
$check('a name held for want of a place is asked again', in_array('Larkspur Hollow Academy', kop_facdisc_unresolved($pdo, $news, $index), true));

// ---------------------------------------------------------------------------
echo "-- Reading the model's reply --\n";
$asked = array('Silver Oak Academy', 'Hope unit', 'Ashville Academy for Girls', 'Maryland Department of Juvenile Services', 'Sheppard Pratt');
$lookalikes = array('Ashville Academy for Girls' => array(array('id' => 11656, 'unique_name' => 'Asheville Academy for Girls', 'city' => 'Black Mountain', 'state' => 'NC', 'country' => 'United States', 'status' => 'Closed')));
$reply = json_encode(array('names' => array(
    array('name' => 'Silver Oak Academy', 'kind' => 'facility', 'sameAs' => null, 'officialName' => 'Silver Oak Academy', 'otherNames' => array('SOA'),
        'city' => 'Keymar', 'state' => 'md', 'country' => 'United States', 'type' => 'Juvenile Justice RTC', 'status' => 'closed',
        'startYear' => 2009, 'endYear' => '2026', 'operator' => 'Rite of Passage', 'gender' => 'Male', 'evidence' => 'Silver Oak Academy in Keymar...'),
    array('name' => 'Hope unit', 'kind' => 'vague'),
    array('name' => 'Ashville Academy for Girls', 'kind' => 'facility', 'sameAs' => 11656),
    array('name' => 'Maryland Department of Juvenile Services', 'kind' => 'organization', 'sameAs' => 11656),
    array('name' => 'Sheppard Pratt', 'kind' => 'provider'),
    array('name' => 'Not Asked', 'kind' => 'facility'),
)));
$e = kop_facdisc_parse_reply('```json' . $reply . '```', $asked, $lookalikes);
$check('every name asked about comes back, and nothing else', array_keys($e) === $asked, implode(', ', array_keys($e)));
$s = $e['Silver Oak Academy'];
$check('fields cleaned: state upper-cased, status and years typed, type from the list',
    $s['state'] === 'MD' && $s['status'] === 'Closed' && $s['endYear'] === 2026 && $s['type'] === 'Juvenile Justice RTC' && $s['gender'] === 'Male');
$check('a same-as id from the name\'s own list is kept', $e['Ashville Academy for Girls']['sameAs'] === 11656);
$check('a same-as id from another name\'s list is dropped', $e['Maryland Department of Juvenile Services']['sameAs'] === null);
$e3 = kop_facdisc_parse_reply(json_encode(array('names' => array(array('name' => 'Walker Point', 'kind' => 'facility', 'status' => 'suspended')))), array('Walker Point'), array());
$check('a temporary closure is kept as Suspended', $e3['Walker Point']['status'] === 'Suspended');
$e4 = kop_facdisc_parse_reply(json_encode(array('names' => array(
    array('name' => 'Bethel Boys Academy', 'kind' => 'facility', 'sameAs' => null, 'renameOf' => 13927),
    array('name' => 'Eagle Point Academy', 'kind' => 'facility', 'sameAs' => 13927, 'renameOf' => 13927),
    array('name' => 'Gulf Coast', 'kind' => 'facility', 'renameOf' => 99)))),
    array('Bethel Boys Academy', 'Eagle Point Academy', 'Gulf Coast'),
    array('Bethel Boys Academy' => array(array('id' => 13927)), 'Eagle Point Academy' => array(array('id' => 13927)), 'Gulf Coast' => array(array('id' => 13927))));
$check('an earlier name is kept as another era of its record, not the same record',
    $e4['Bethel Boys Academy']['renameOf'] === 13927 && $e4['Bethel Boys Academy']['sameAs'] === null);
$check('same-as wins over rename; a rename id not offered is dropped',
    $e4['Eagle Point Academy']['renameOf'] === null && $e4['Gulf Coast']['renameOf'] === null);
$check('kinds kept', $e['Hope unit']['kind'] === 'vague' && $e['Sheppard Pratt']['kind'] === 'provider');
$check('no names array is unreadable', kop_facdisc_parse_reply('{"closures":[]}', $asked, array()) === null);
$e2 = kop_facdisc_parse_reply(json_encode(array('names' => array(array('name' => 'SILVER OAK ACADEMY (Maryland)', 'kind' => 'facility', 'type' => 'Prison')))), array('Silver Oak Academy'), array());
$check('a rewritten name falls back to the list order; an unknown type is dropped',
    isset($e2['Silver Oak Academy']) && $e2['Silver Oak Academy']['type'] === '');

// ---------------------------------------------------------------------------
echo "-- The new record --\n";
$article = array('id' => 502, 'article_title' => 'Maryland won\'t renew Silver Oak\'s license', 'publication_name' => 'The Baltimore Banner',
    'publication_date' => '2026-05-01', 'article_url' => 'https://example.org/silver-oak');
$doc = kop_facdisc_build_doc(array_merge($s, array('name' => 'Silver Oak')), $article);
$errors = array_filter(kop_facility_validate($doc), static function ($v) { return $v['severity'] === 'error'; });
$check('the built record passes the facility validator', !$errors, $errors ? json_encode(array_values($errors)[0]) : '');
$check('name, place, status, years, type and operator carried over',
    $doc['identification']['name'] === 'Silver Oak Academy' && $doc['location']['state'] === 'MD' && $doc['location']['city'] === 'Keymar'
    && $doc['operatingPeriod']['status'] === 'Closed' && $doc['operatingPeriod']['startYear'] === 2009 && $doc['operatingPeriod']['endYear'] === 2026
    && $doc['facilityDetails']['type'] === 'Juvenile Justice RTC' && ($doc['identification']['currentOperator'] ?? '') === 'Rite of Passage');
$check('the article\'s own spelling is kept as another name', in_array('Silver Oak', $doc['identification']['otherNames'], true)
    && in_array('SOA', $doc['identification']['otherNames'], true));
$check('the article is cited in the notes', (bool) array_filter($doc['notes'], static function ($n) { return strpos($n, 'https://example.org/silver-oak') !== false; }));
$check('provenance says where it came from', $doc['provenance']['source'] === 'news-discovery' && $doc['facility_id'] === null);
$check('the stored copy still matches after a JSON round trip (so Remove can tell it is untouched)',
    kop_facility_same_document(json_decode(wp_json_encode($doc), true), $doc));
$edited = $doc;
$edited['location']['city'] = 'Taneytown';
$check('and an edited record does not match', !kop_facility_same_document($doc, $edited));
$same_key = $pdo->query("SELECT id FROM facilities_v2 WHERE name_key = " . $pdo->quote(kop_facility_name_key($doc['identification']['name'])) . " AND state = 'MD'")->fetchAll(PDO::FETCH_COLUMN);
$check('only the record the scan made has its name key in its state (the identity rule matches that one)',
    array_map('intval', $same_key) === array(100185), implode(', ', $same_key));
$foreign = kop_facdisc_build_doc(array_merge($s, array('name' => 'Brisbane Youth Detention Centre', 'officialName' => 'Brisbane Youth Detention Centre',
    'state' => '', 'country' => 'Australia', 'city' => 'Wacol', 'type' => 'Juvenile Detention Facility', 'otherNames' => array())), $article);
$check('a facility abroad keeps its country and no state', $foreign['location']['country'] === 'Australia' && $foreign['location']['state'] === null,
    json_encode(array($foreign['location']['country'], $foreign['location']['state'])));

// ---------------------------------------------------------------------------
echo "-- Only what the article says --\n";
$head = kop_facdisc_norm_text('Mingus Mountain Academy The requested web page could not be retrieved.');
$check('a name in the title is in the source', kop_facdisc_in_source('Mingus Mountain Academy', $head));
$check('a town the page only listed is not', !kop_facdisc_in_source('Kissimmee', $head));
$check('whole words only ("Madison" is not in "Madisonville")', !kop_facdisc_in_source('Madison', kop_facdisc_norm_text('Madisonville Academy')));
$check('punctuation and case do not matter', kop_facdisc_in_source('Sequel TSI - Kissimmee', kop_facdisc_norm_text('the SEQUEL TSI Kissimmee campus')));
$unq = kop_facdisc_apply_entry($pdo, array('name' => 'Osceola Youth Ranch', 'kind' => 'facility', 'sameAs' => 11129, 'renameOf' => null, 'officialName' => 'Osceola Youth Ranch',
    'state' => 'FL', 'country' => '', 'city' => 'Kissimmee', 'quoted' => false), array('id' => 628), false);
$check('a name not in the article is held, not linked', $unq === array('unquoted', 11129), json_encode($unq));
$lh = (int) $pdo->query("SELECT id FROM facilities_v2 WHERE unique_name LIKE 'Laurel Heights Hospital%' ORDER BY id LIMIT 1")->fetchColumn();
if ($lh) {
    $prov = kop_facdisc_apply_entry($pdo, array('name' => 'Laurel Heights', 'kind' => 'provider', 'sameAs' => $lh, 'renameOf' => null, 'officialName' => 'Laurel Heights',
        'state' => 'GA', 'country' => 'US', 'city' => 'Atlanta', 'quoted' => true), array('id' => 10601), false);
    $check('a hospital or agency the AI found a record for links to that record', $prov === array('matched', $lh), json_encode($prov));
    $prov2 = kop_facdisc_apply_entry($pdo, array('name' => 'Laurel Heights', 'kind' => 'provider', 'sameAs' => $lh, 'renameOf' => null, 'officialName' => 'Laurel Heights',
        'state' => 'GA', 'country' => 'US', 'city' => 'Atlanta', 'quoted' => false), array('id' => 10601), false);
    $check('...but not when the name is not in the article', $prov2 === array('provider', null), json_encode($prov2));
}
$op = kop_facdisc_apply_entry($pdo, array('name' => 'Sequel Youth & Family Services', 'kind' => 'organization', 'sameAs' => 20, 'renameOf' => null,
    'officialName' => 'Sequel Youth & Family Services', 'state' => '', 'country' => '', 'city' => '', 'quoted' => true), array('id' => 10601), false);
$check('a same-as id that is not a facility record links nothing', $op === array('not_facility', null), json_encode($op));

echo "-- Town names are never a match --\n";
// Sequel's site list on article #628: each town was offered as the record that shares its name.
$check('"Kissimmee" is a town, not Kissimmee Youth Academy', kop_facdisc_near_duplicate($pdo, 'Kissimmee', 'FL', 'Kissimmee') === null);
$check('"Courtland" is a town, not Brighter Path Courtland', kop_facdisc_near_duplicate($pdo, 'Courtland', 'AL', 'Courtland') === null);
$check('"Tuskegee Union" is not Sequel TSI of Tuskegee', kop_facdisc_near_duplicate($pdo, 'Tuskegee Union', 'AL', 'Tuskegee') === null);
$check('a town alone is a place name', kop_facdisc_is_place_name($pdo, 'Kissimmee', 'FL', '') && kop_facdisc_is_place_name($pdo, 'Madison', 'AL', 'Madison'));
$check('a program named after its town is not', !kop_facdisc_is_place_name($pdo, 'Kissimmee Youth Academy', 'FL', 'Kissimmee'));
$town = kop_facdisc_apply_entry($pdo, array('name' => 'Courtland', 'kind' => 'facility', 'sameAs' => null, 'renameOf' => null, 'officialName' => 'Courtland',
    'state' => 'AL', 'country' => '', 'city' => 'Courtland', 'quoted' => true), array('id' => 628), false);
$check('a town alone is skipped, never offered as a record', $town === array('not_facility', null), json_encode($town));

// ---------------------------------------------------------------------------
echo "-- The prompt --\n";
$prompt = kop_facdisc_build_prompt($article + array('summary' => 'S'), $asked, $lookalikes, 'body');
$check('lists each name with its look-alikes', strpos($prompt, '11656 | Asheville Academy for Girls | Black Mountain, NC | Closed') !== false
    && strpos($prompt, '5. "Sheppard Pratt"') !== false);
$check('names the type vocabulary and the kinds', strpos($prompt, 'Juvenile Justice RTC') !== false && strpos($prompt, '- vague:') !== false);

// ---------------------------------------------------------------------------
echo "-- Indigenous residential schools (filed at Indigenous Schools, never as facilities) --\n";
$check('the prompt names the kind', strpos($prompt, '- indigenous_school:') !== false && strpos($prompt, 'facility|indigenous_school|elite_school|provider') !== false);
$check('a school name is never pre-sorted as an organization', kop_facdisc_obvious_kind('Chilocco Indian Agricultural School') === null
    && kop_facdisc_obvious_kind('Indian Agency Boarding School') === null && kop_facdisc_obvious_kind('Bureau of Indian Affairs') === 'organization');
$check('the name test reads Indian boarding and mission schools, not TTI programs or Indiana',
    kop_facdisc_looks_indigenous_school("St. Paul's Indian Mission School") && kop_facdisc_looks_indigenous_school('Shawnee Indian Manual Labor School')
    && !kop_facdisc_looks_indigenous_school('New Beginnings Residential School') && !kop_facdisc_looks_indigenous_school('Indiana Boarding School for Boys'));
$es = kop_facdisc_parse_reply(json_encode(array('names' => array(array('name' => 'Shawnee Indian Mission', 'kind' => 'indigenous_school',
    'officialName' => 'Shawnee Indian Manual Labor School', 'state' => 'KS', 'city' => 'Fairway', 'startYear' => 1839, 'endYear' => 1862)))), array('Shawnee Indian Mission'), array());
$check('the reply keeps the kind and years before 1900', ($es['Shawnee Indian Mission']['kind'] ?? '') === 'indigenous_school'
    && $es['Shawnee Indian Mission']['startYear'] === 1839 && $es['Shawnee Indian Mission']['endYear'] === 1862);
$ef = kop_facdisc_parse_reply(json_encode(array('names' => array(array('name' => 'Old Ranch', 'kind' => 'facility', 'startYear' => 1839)))), array('Old Ranch'), array());
$check('a facility still gets no year before 1900', $ef['Old Ranch']['startYear'] === null);
$check('the dry run files it as a school, not a new facility',
    kop_facdisc_apply_entry($pdo, $es['Shawnee Indian Mission'], array('id' => 519), false) === array('indigenous_school', null));

// ---------------------------------------------------------------------------
echo "-- Elite boarding schools (a related industry, never facilities) --\n";
$check('the prompt names the kind and keeps therapeutic schools facilities', strpos($prompt, '- elite_school:') !== false
    && strpos($prompt, 'Never a therapeutic, emotional growth') !== false);
$ee = kop_facdisc_parse_reply(json_encode(array('names' => array(array('name' => 'Choate', 'kind' => 'elite_school',
    'officialName' => 'Choate Rosemary Hall', 'state' => 'CT', 'city' => 'Wallingford')))), array('Choate'), array());
$check('the reply keeps the kind', ($ee['Choate']['kind'] ?? '') === 'elite_school' && $ee['Choate']['officialName'] === 'Choate Rosemary Hall');
$check('the dry run files it at Elite Boarding Schools, not as a new facility',
    kop_facdisc_apply_entry($pdo, $ee['Choate'], array('id' => 519), false) === array('elite_school', null));
$check('the review screen names the decision', isset(kop_facdisc_decisions()['elite_school']));

// ---------------------------------------------------------------------------
echo "-- Waiting articles about a related industry only are filed there (owner 2026-12-05) --\n";
$would = kop_facdisc_file_related($pdo, false, 5000);
$by_cat = array_count_values($would);
echo '  the mirror would file ' . count($would) . ': ' . json_encode($by_cat) . "\n";
// Once production has run it nothing is left to file: the ones it filed count instead.
$auto_filed = (int) $pdo->query("SELECT COUNT(*) FROM news_submissions WHERE reviewed_by = 'auto' AND reviewer_notes LIKE '%Filed under % automatically%'")->fetchColumn();
echo "  the mirror holds $auto_filed filed this way already\n";
$check('waiting elite boarding school articles would be filed, or have been', ($by_cat['elite-boarding-schools'] ?? 0) > 0 || $auto_filed > 0);
$mixed = 0;
foreach (array_keys($would) as $nid) {
    $st = $pdo->prepare('SELECT MIN(facility_id) FROM news_facility_links WHERE news_id = ?');
    $st->execute(array($nid));
    if ((int) $st->fetchColumn() <= KOP_RELATED_FIRST_ID) $mixed++;
}
$check('none of them links a troubled teen program', $mixed === 0, $mixed . ' do');

// On a scratch copy: one related-only article, one that also names a program, one with no links.
$s = new PDO('sqlite::memory:');
$s->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$s->exec("CREATE TABLE related_facilities (id INTEGER PRIMARY KEY, category TEXT)");
$s->exec("CREATE TABLE news_submissions (id INTEGER PRIMARY KEY, article_title TEXT, status TEXT, reviewer_notes TEXT, reviewed_by TEXT, reviewed_at TEXT)");
$s->exec("CREATE TABLE news_facility_links (news_id INTEGER, facility_id INTEGER, link_type TEXT)");
$s->exec("INSERT INTO related_facilities VALUES (901019, 'elite-boarding-schools'), (900005, 'young-adult-programs')");
$s->exec("INSERT INTO news_submissions (id, article_title, status, reviewer_notes) VALUES
    (1, 'Choate report', 'submitted', 'sent by a research agent'), (2, 'Choate and a program', 'submitted', NULL),
    (3, 'Nothing linked', 'submitted', NULL), (4, 'Already approved', 'approved', NULL)");
$s->exec("INSERT INTO news_facility_links VALUES (1, 901019, 'related'), (2, 901019, 'related'), (2, 10370, 'mentioned'), (4, 901019, 'related')");
$GLOBALS['kop_test_wpdb_writes'] = true;
$filed = kop_facdisc_file_related($s, true);
$check('only the related-only waiting article is filed', $filed === array(1 => 'elite-boarding-schools'), json_encode($filed));
$row = $s->query('SELECT status, reviewed_by, reviewer_notes FROM news_submissions WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
$check('it is approved by auto, its notes kept and the filing added', $row['status'] === 'approved' && $row['reviewed_by'] === 'auto'
    && strpos($row['reviewer_notes'], 'sent by a research agent') === 0 && strpos($row['reviewer_notes'], 'Filed under') !== false);
$check('the one that also links a program keeps waiting',
    $s->query('SELECT status FROM news_submissions WHERE id = 2')->fetchColumn() === 'submitted');
$move = get_option('kop_review_inbox_moves', array())['news:1'] ?? array();
$check('its card gets "Undo move", back to waiting with the old notes', ($move['prev_status'] ?? '') === 'submitted'
    && ($move['prev_notes'] ?? '') === 'sent by a research agent' && !empty($move['done']['self']));
// Undo (kop_rinbox_native_unmove()) puts it back to waiting; the next run leaves it there.
$s->exec("UPDATE news_submissions SET status = 'submitted' WHERE id = 1");
$check('an undone filing is never redone', kop_facdisc_file_related($s, true) === array());
$GLOBALS['kop_test_wpdb_writes'] = false;

// ---------------------------------------------------------------------------
echo "-- Waiting articles the AI reads as about a related industry only are filed (owner 2026-12-08) --\n";
$asked = '';
kop_facdisc_sort_related($pdo, false, 5000, function ($prompt) use (&$asked) { $asked = $prompt; return '{"articles":[]}'; });
preg_match_all('/^#(\d+)$/m', $asked, $m);
$ask_ids = array_map('intval', $m[1]);
echo '  the mirror has ' . count($ask_ids) . " waiting articles to ask about\n";
if ($ask_ids) {
    $in = implode(',', $ask_ids);
    $check('every one asked about is waiting, has a summary and no record or company link',
        (int) $pdo->query("SELECT COUNT(*) FROM news_submissions WHERE id IN ($in) AND status = 'submitted' AND TRIM(summary) <> ''")->fetchColumn() === count($ask_ids)
        && (int) $pdo->query("SELECT COUNT(*) FROM news_facility_links WHERE news_id IN ($in)")->fetchColumn() === 0
        && (int) $pdo->query("SELECT COUNT(*) FROM {$wpdb->prefix}kop_operator_links WHERE link_kind = 'news' AND link_id IN ($in)")->fetchColumn() === 0);
}
$about = kop_facdisc_about_prompt(array(array('id' => 7, 'article_title' => 'A verdict', 'summary' => 'A jury awarded damages.',
    'tags' => '["Foster Care"]', 'facilities_mentioned' => '[{"name":"Familyworks","facility_id":null}]')));
$every = true;
foreach (kop_related_categories() as $slug => $c) $every = $every && strpos($about, '- "' . $slug . '": ' . $c['label'] . '. ' . $c['intro']) !== false;
$check('the question gives every related industry in the page\'s own words, and the article\'s summary, tags and names',
    $every && strpos($about, "#7\nTitle: A verdict") !== false && strpos($about, 'Tags: Foster Care') !== false && strpos($about, 'Names in it: Familyworks') !== false);
$check('when unsure the answer is the troubled teen industry', strpos($about, 'If you are not sure, answer "tti"') !== false);

// On a scratch copy: what each answer does.
$q = new PDO('sqlite::memory:');
$q->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$q->exec("CREATE TABLE related_facilities (id INTEGER PRIMARY KEY, category TEXT, review TEXT, unique_name TEXT, name TEXT, city TEXT, state TEXT,
    country TEXT, status TEXT, start_year INTEGER, end_year INTEGER, json_data TEXT, created_at TEXT, updated_at TEXT)");
$q->exec("INSERT INTO related_facilities (id, category, review, unique_name, name, json_data) VALUES
    (901017, 'elite-boarding-schools', 'approved', 'Gordonstoun', 'Gordonstoun', '{}')");
$q->exec("CREATE TABLE news_submissions (id INTEGER PRIMARY KEY, article_title TEXT, publication_name TEXT, publication_date TEXT, summary TEXT,
    tags TEXT, facilities_mentioned TEXT, status TEXT, reviewer_notes TEXT, reviewed_by TEXT, reviewed_at TEXT)");
$q->exec("CREATE TABLE news_facility_links (news_id INTEGER, facility_id INTEGER, link_type TEXT, created_by TEXT, UNIQUE (news_id, facility_id))");
$ins = $q->prepare("INSERT INTO news_submissions (id, article_title, summary, facilities_mentioned, status, reviewer_notes) VALUES (?, ?, ?, ?, 'submitted', ?)");
foreach (array(
    array(1, 'Nursing home fined', 'A nursing home was fined.', '[]', 'sent by a person'),
    array(2, 'Teacher jailed', 'A former teacher at Gordonstoun School was jailed.', '[{"name":"Gordonstoun School","facility_id":null}]', null),
    array(3, 'Ranch for teens sued', 'A ranch for teenagers was sued.', '[]', null),
    array(4, 'A shooting', 'A man was arrested after a shooting.', '[]', null),
    array(5, 'No answer comes back', 'Something.', '[]', null),
    array(6, 'Linked to a program', 'A program story.', '[]', null),
    array(7, 'Not read yet', '', '[]', null),
) as $row) $ins->execute($row);
$q->exec("INSERT INTO news_facility_links VALUES (6, 10370, 'mentioned', 'x')");
$calls = 0;
$fake = function ($prompt) use (&$calls, &$asked) {
    $calls++;
    $asked = $prompt;
    return json_encode(array('articles' => array(
        array('id' => 1, 'about' => 'nursing-homes', 'why' => 'A nursing home for elderly adults was fined.'),
        array('id' => 2, 'about' => 'elite-boarding-schools', 'why' => 'A teacher at a Scottish private boarding school was jailed.'),
        array('id' => 3, 'about' => 'tti', 'why' => 'A ranch for teenagers.'),
        array('id' => 4, 'about' => 'none', 'why' => 'A shooting.'),
        array('id' => 5, 'about' => 'somewhere else', 'why' => ''),
        array('id' => 6, 'about' => 'nursing-homes', 'why' => 'Never asked about.'),
    )));
};
$GLOBALS['kop_test_options'] = array();   // the filings of the scratch copy above
$dry = kop_facdisc_sort_related($q, false, 10, $fake);
$check('the article linked to a program and the one with no summary are not asked about',
    strpos($asked, "#6\n") === false && strpos($asked, "#7\n") === false && strpos($asked, "#5\n") !== false);
$check('a dry run names the two and changes nothing', $dry === array(2 => 'elite-boarding-schools', 1 => 'nursing-homes')
    && (int) $q->query("SELECT COUNT(*) FROM news_submissions WHERE status = 'submitted'")->fetchColumn() === 7, json_encode($dry));
$GLOBALS['kop_test_wpdb_writes'] = true;
$sorted = kop_facdisc_sort_related($q, true, 10, $fake);
$check('the two related-industry articles are sorted', $sorted === array(2 => 'elite-boarding-schools', 1 => 'nursing-homes'), json_encode($sorted));
$n1 = $q->query('SELECT status, reviewed_by, reviewer_notes FROM news_submissions WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
$check('the nursing home story is approved by auto under the industry in general, with the AI\'s sentence in its notes',
    $n1['status'] === 'approved' && $n1['reviewed_by'] === 'auto' && strpos($n1['reviewer_notes'], 'sent by a person') === 0
    && strpos($n1['reviewer_notes'], 'Filed under Nursing Homes automatically') !== false
    && strpos($n1['reviewer_notes'], 'A nursing home for elderly adults was fined.') !== false
    && (int) $q->query("SELECT COUNT(*) FROM related_category_news WHERE category = 'nursing-homes' AND news_id = 1")->fetchColumn() === 1);
$mv = get_option('kop_review_inbox_moves', array())['news:1'] ?? array();
$check('its card gets "Undo move to Nursing Homes", which takes the filing off', ($mv['to'] ?? '') === 'related_nursing'
    && !empty($mv['done']['general']) && !empty($mv['done']['self']) && ($mv['done']['category'] ?? '') === 'nursing-homes'
    && ($mv['prev_status'] ?? '') === 'submitted' && ($mv['prev_notes'] ?? '') === 'sent by a person');
$check('the school story gets the school\'s record ("Gordonstoun School" is "Gordonstoun") and waits for the filing step',
    (int) $q->query('SELECT facility_id FROM news_facility_links WHERE news_id = 2')->fetchColumn() === 901017
    && $q->query('SELECT status FROM news_submissions WHERE id = 2')->fetchColumn() === 'submitted');
$check('which files it on the record', kop_facdisc_file_related($q, true) === array(2 => 'elite-boarding-schools')
    && $q->query('SELECT status FROM news_submissions WHERE id = 2')->fetchColumn() === 'approved');
$check('a troubled teen story, one about neither and one with no usable answer keep waiting',
    (int) $q->query("SELECT COUNT(*) FROM news_submissions WHERE id IN (3, 4, 5, 6, 7) AND status = 'submitted'")->fetchColumn() === 5);
$calls = 0;
kop_facdisc_sort_related($q, true, 10, $fake);
$check('only the one with no usable answer is asked about again', $calls === 1 && strpos($asked, "#5\n") !== false
    && strpos($asked, "#3\n") === false && strpos($asked, "#4\n") === false);
$calls = 0;
kop_facdisc_sort_related($q, true, 10, $fake);
$check('and after two tries it is left for a person', $calls === 0);
// Undo (kop_rinbox_native_unmove()) puts the nursing home story back to waiting; it is never filed or asked about again.
$q->exec("UPDATE news_submissions SET status = 'submitted' WHERE id = 1");
$q->exec("DELETE FROM related_category_news WHERE news_id = 1");
$check('an undone filing is never redone', kop_facdisc_sort_related($q, true, 10, $fake) === array() && $calls === 0);
$check('no answer at all (out of calls) changes nothing', kop_facdisc_sort_related($q, true, 10, function () { throw new Exception('rate limit'); }) === array());

// A batch whose call failed is asked about again as it was, under the same key, though a newer article has come in
// since (the local AI's saved answer is found by that key; a rebuilt batch never had it, 2026-12-30).
$ins->execute(array(8, 'Group home closes', 'A group home for adults closed.', '[]', null));
$ins->execute(array(9, 'Clinic fined', 'A clinic was fined.', '[]', null));
kop_facdisc_sort_related($q, true, 10, function () { throw new Exception('Gemini rate limit (AI budget) | saved for the local AI'); });
$held = get_option('kop_related_ai_pending', array());
$check('a failed batch is kept with its articles and key', ($held['ids'] ?? null) === array(9, 8) && strpos((string) ($held['key'] ?? ''), 'facdisc-about:') === 0, json_encode($held));
$ins->execute(array(10, 'Newer story', 'A newer story came in.', '[]', null));
kop_facdisc_sort_related($q, true, 10, function () { throw new Exception('rate limit'); });
$check('...and kept as it was while calls still fail', get_option('kop_related_ai_pending', array()) === $held);
$asked = '';
kop_facdisc_sort_related($q, true, 10, function ($prompt) use (&$asked) { $asked = $prompt; return '{"articles":[]}'; });
$check('the next answer is for the same articles, not the newer one', strpos($asked, "#9\n") !== false && strpos($asked, "#8\n") !== false
    && strpos($asked, "#10\n") === false);
$check('...and the kept batch is let go once it is answered', get_option('kop_related_ai_pending', 'gone') === 'gone');
$asked = '';
kop_facdisc_sort_related($q, true, 10, function ($prompt) use (&$asked) { $asked = $prompt; return '{"articles":[]}'; });
$check('then the queue is read as usual', strpos($asked, "#10\n") !== false);
$GLOBALS['kop_test_wpdb_writes'] = false;
$GLOBALS['kop_test_options'] = array();

// ---------------------------------------------------------------------------
echo "-- Research agents' articles linked to a program, with a summary, are approved (owner 2026-12-05) --\n";
$would = kop_facdisc_approve_agent_news($pdo, false, 5000);
$counts = array_count_values(array_map(static function ($w) { return $w === 'approved' ? 'approved' : 'duplicate'; }, $would));
echo '  the mirror would decide ' . count($would) . ': ' . json_encode($counts) . "\n";
$auto_approved = (int) $pdo->query("SELECT COUNT(*) FROM news_submissions WHERE reviewed_by = 'auto' AND reviewer_notes LIKE '%Approved automatically: sent by a Claude research agent%'")->fetchColumn();
echo "  the mirror holds $auto_approved approved this way already\n";
$check('most waiting agent articles are approved, or have been', ($counts['approved'] ?? 0) > 100 || $auto_approved > 100);

$a = new PDO('sqlite::memory:');
$a->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$a->exec("CREATE TABLE news_submissions (id INTEGER PRIMARY KEY, article_title TEXT, article_url TEXT, summary TEXT, status TEXT,
    submitted_by TEXT, reviewer_notes TEXT, reviewed_by TEXT, reviewed_at TEXT)");
$a->exec("CREATE TABLE news_facility_links (news_id INTEGER, facility_id INTEGER, link_type TEXT)");
$agent = KOP_AGENT_NEWS_SENDER;
$ins = $a->prepare('INSERT INTO news_submissions (id, article_title, article_url, summary, status, submitted_by, reviewer_notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach (array(
    array(1, 'Linked, summary', 'https://a.example/1', 'A summary.', 'submitted', $agent, 'agent note'),
    array(2, 'Linked, no summary', 'https://a.example/2', '', 'submitted', $agent, null),
    array(3, 'Not linked', 'https://a.example/3', 'A summary.', 'submitted', $agent, null),
    array(4, 'A person sent it', 'https://a.example/4', 'A summary.', 'submitted', 'Amber Foster (researcher upload)', null),
    array(5, 'Same link as a live one', 'http://www.a.example/9/', 'A summary.', 'submitted', $agent, null),
    array(6, 'Live one', 'https://a.example/9', 'A summary.', 'approved', 'admin', null),
    array(7, 'Only a related record', 'https://a.example/7', 'A summary.', 'submitted', $agent, null),
    array(8, 'Salt Lake Tribune Home Page', 'https://a.example/8', 'A summary.', 'submitted', $agent, null),
) as $row) $ins->execute($row);
$a->exec("INSERT INTO news_facility_links VALUES (1, 10370, 'mentioned'), (2, 10370, 'mentioned'), (4, 10370, 'mentioned'), (5, 10370, 'mentioned'), (7, 901019, 'related'), (8, 10370, 'mentioned')");
$check('a front page title is the site\'s, an article\'s with one "|" is not', kop_facdisc_site_title('Salt Lake Tribune Home Page')
    && kop_facdisc_site_title('FOX 5 Atlanta | Local News, Weather, and Live Streams | WAGA-TV')
    && !kop_facdisc_site_title('Abraxas Academy escape: All 9 escapees taken into custody | 6abc.com'));
$GLOBALS['kop_test_wpdb_writes'] = true;
$done = kop_facdisc_approve_agent_news($a, true);
$check('only the linked agent article with a summary is approved, and the repeat of a live link rejected',
    $done === array(1 => 'approved', 5 => 'duplicate of #6'), json_encode($done));
$r1 = $a->query('SELECT status, reviewed_by, reviewer_notes FROM news_submissions WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
$check('approved by auto, its notes kept', $r1['status'] === 'approved' && $r1['reviewed_by'] === 'auto' && strpos($r1['reviewer_notes'], 'agent note') === 0);
$check('the duplicate is rejected', $a->query('SELECT status FROM news_submissions WHERE id = 5')->fetchColumn() === 'rejected');
$check('a person\'s article, one with no summary, one with no program and one with a front page title keep waiting',
    $a->query("SELECT COUNT(*) FROM news_submissions WHERE id IN (2, 3, 4, 7, 8) AND status = 'submitted'")->fetchColumn() == 5);
$a->exec("UPDATE news_submissions SET status = 'submitted' WHERE id IN (1, 5)");   // Undo in Recently done
$check('an undone decision is never made again', kop_facdisc_approve_agent_news($a, true) === array());
$GLOBALS['kop_test_wpdb_writes'] = false;

echo $failures ? "\n$failures FAILED\n" : "\nAll passed\n";
exit($failures ? 1 : 0);

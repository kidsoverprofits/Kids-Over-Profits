<?php
/**
 * KOP's own PDF of each Utah investigation (owner, 2026-12-26), and since
 * 2026-12-31 (Claude note #48) of every other Utah inspection whose record names
 * no checklist (a focus inspection, a non-on-site follow-up). Utah attaches a
 * file only to checklist visits; the rest are published as data in the
 * Office of Licensing's facility search and nowhere as a document. So the site
 * lays KOP's saved copy of the record out as a PDF: facility, date, kind of
 * inspection, every finding in the state's full words with its severity, fine
 * and correction, and the source. Every page says that Kids Over Profits made
 * it and that it is not a state document. No seal or logo, on purpose.
 *
 *   /utah-investigation/<state facility ID>-<YYYY-MM-DD>/   the PDF, made from
 *       the database when asked for, so a new or corrected investigation has
 *       one without anyone doing anything
 *   wp-content/uploads/inspection-reports/ut/investigations/<ID>-<date>.pdf
 *       a saved copy of each, written nightly (kop_utinv_save_all()). When a
 *       record changes, the earlier copy stays beside it as
 *       <ID>-<date>.until-<YYYYMMDD>.pdf; a copy is never deleted, even when the
 *       state or the database drops the record.
 *
 * Linked from facility pages (kop_facility_pages_ut_report()) and /ut-reports/
 * (js/inspections/states/ut.js) as "KOP-made copy (PDF)".
 * Test: scripts/test-ut-investigation-pdfs.php.
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/text-pdf.php';

if (!defined('KOP_UTINV_REWRITE_VERSION')) {
    define('KOP_UTINV_REWRITE_VERSION', '2');
}

function kop_utinv_base() {
    return 'utah-investigation';
}

/** An investigation by its type. */
function kop_utinv_is_investigation($summary) {
    return (bool) preg_match('/investigation/i', (string) $summary);
}

/**
 * Whether a row gets KOP's PDF: every investigation, and, when its raw_content is given, any inspection that names
 * no checklist (a "Checklist <id>:" line, as the scraper writes it), since the state then has no document for it.
 */
function kop_utinv_is($summary, $raw_content = null) {
    if (kop_utinv_is_investigation($summary)) return true;
    return $raw_content !== null && !preg_match('/^\s*Checklist\s+\d+:/m', (string) $raw_content);
}

/**
 * The PDF's address, or '' for a row kop_utinv_is() leaves out or that lacks the state's ID or a date. A report_id is
 * the inspection's date, with -2, -3 ... for more than one on a day (docs/plan/4.2, item 3).
 */
function kop_utinv_url($state_id, $report_id, $summary, $raw_content = null) {
    $state_id = trim((string) $state_id);
    if (!kop_utinv_is($summary, $raw_content) || !ctype_digit($state_id) || !preg_match('/^\d{4}-\d{2}-\d{2}(-\d{1,2})?$/', (string) $report_id)) return '';
    return home_url('/' . kop_utinv_base() . '/' . $state_id . '-' . $report_id . '/');
}

/** SQL for the Utah rows that may get a PDF, with what the PDF prints (a few more than kop_utinv_is() keeps). */
function kop_utinv_select() {
    return "SELECT r.id, r.report_id, r.report_date, r.summary, r.raw_content, r.categories_json, r.created_at, r.updated_at,
                   f.facility_name, f.full_address, f.program_category, f.program_name
              FROM inspection_reports r JOIN inspection_facilities f ON f.id = r.facility_id
             WHERE f.state = 'UT' AND (r.summary LIKE '%nvestigation%' OR COALESCE(r.raw_content, '') NOT LIKE '%Checklist %')";
}

/**
 * One inspection. Utah gives a program one ID, but a program that changed
 * its name can be here twice under it: the copy with more findings text wins,
 * then the one changed last.
 */
function kop_utinv_row($state_id, $date) {
    global $wpdb;
    $rows = (array) $wpdb->get_results($wpdb->prepare(
        str_replace('%', '%%', kop_utinv_select()) . ' AND f.program_name = %s AND r.report_id = %s',   // the LIKE's own percent signs
        (string) $state_id, (string) $date
    ), ARRAY_A);
    $rows = array_values(array_filter($rows, function ($r) { return kop_utinv_is($r['summary'], (string) $r['raw_content']); }));
    usort($rows, 'kop_utinv_better');
    return $rows ? $rows[0] : null;
}

function kop_utinv_better(array $a, array $b) {
    return (strlen((string) $b['raw_content']) <=> strlen((string) $a['raw_content']))
        ?: strcmp((string) $b['updated_at'], (string) $a['updated_at'])
        ?: ((int) $b['id'] <=> (int) $a['id']);
}

function kop_utinv_long_date($value) {
    $ts = strtotime(substr((string) $value, 0, 10));
    return $ts ? date('F j, Y', $ts) : trim((string) $value);
}

/** The PDF of one row of kop_utinv_select(). The same record always gives the same file. */
function kop_utinv_pdf(array $row) {
    $data = json_decode((string) $row['categories_json'], true);
    $data = is_array($data) ? $data : array();
    $findings = kop_facility_pages_ut_findings((string) $row['raw_content'], $data);
    $type = trim((string) ($data['Inspection Type'] ?? ''));
    if ($type === '') $type = trim(preg_replace('/\s*\(\d+ findings?\)$/', '', (string) $row['summary']));
    $name = trim((string) $row['facility_name']);
    $date = kop_utinv_long_date($row['report_id']);
    $state_id = trim((string) $row['program_name']);
    $made = 'Made by Kids Over Profits from Utah Office of Licensing data. Not a State of Utah document.';
    $kind = kop_utinv_is_investigation($row['summary']) ? 'investigation' : 'inspection';

    $pdf = new KOP_Text_PDF(
        $made,
        'Kids Over Profits, kidsoverprofits.org. ' . $name . ', ' . $date . '. Source: Utah Office of Licensing public facility search, facility ID ' . $state_id . '.',
        array('Title' => 'KOP copy: Utah ' . $kind . ' of ' . $name . ', ' . $date, 'Author' => 'Kids Over Profits', 'Subject' => $made)
    );
    $pdf->text('Kids Over Profits record copy', array('size' => 11, 'gray' => 0.35));
    $pdf->text('Utah licensing ' . $kind . ': ' . $name, array('size' => 17, 'bold' => true));
    $pdf->gap(8);
    $pdf->row('Inspection date', $date);
    $pdf->row('Inspection type', $type);
    $pdf->row('Facility', $name);
    if (trim((string) $row['full_address']) !== '') $pdf->row('Address', trim((string) $row['full_address']));
    if (trim((string) $row['program_category']) !== '') $pdf->row('License category', trim((string) $row['program_category']));
    $pdf->row('State facility ID', $state_id);
    $counted = trim((string) ($data['Findings Count'] ?? ''));
    $pdf->row('Findings', $findings ? (string) count($findings) : ($counted === '0' ? 'None recorded by the state' : 'Not in the copy KOP holds'));
    $pdf->rule();
    $pdf->gap(4);
    $pdf->text('About this copy', array('bold' => true));
    $pdf->text(($kind === 'investigation'
            ? 'Utah publishes investigations as data in its public facility search, not as a document. '
            : 'Utah attached no document to this inspection. It is published as data in the state\'s public facility search. ')
        . 'Kids Over Profits saved that data and laid it out here. '
        . 'The findings and corrections are the state\'s words, unedited. The layout and headings are ours.', array('size' => 9.5));
    $pdf->gap(3);
    $pdf->text('Saved by KOP ' . kop_utinv_long_date($row['created_at']) . '. Last changed in KOP\'s records ' . kop_utinv_long_date($row['updated_at']) . '. '
        . 'Data from https://cclapi.dlbc.utah.gov/api/public/facilities/' . $state_id . ', the source behind the state\'s search at https://dlbc.utah.gov/information-for-the-public/find-a-facility/.', array('size' => 9.5));
    $pdf->rule();

    if (!$findings) {
        $pdf->gap(6);
        $pdf->text($counted === '0'
            ? 'The Office of Licensing recorded no findings for this ' . $kind . '. The state\'s data gives no further text for it.'
            : 'The copy KOP holds has no findings text for this ' . $kind . '.');
    }
    foreach ($findings as $i => $f) {
        $pdf->gap(8);
        $pdf->keep(70);   // a heading is not left alone at the foot of a page
        $pdf->text('Finding ' . ($i + 1) . ' of ' . count($findings), array('size' => 9.5, 'gray' => 0.35));
        $pdf->text($f['standard'], array('bold' => true));
        $pdf->gap(2);
        $pdf->text($f['text']);
        if (!empty($f['facts'])) {
            $pdf->gap(3);
            $pdf->text(implode('  |  ', $f['facts']), array('bold' => true, 'size' => 9.5));
        }
        if (!empty($f['correction'])) {
            $pdf->gap(2);
            $pdf->text('Correction: ' . $f['correction'], array('size' => 9.5));
        }
    }
    return $pdf->output();
}

// ---- The address --------------------------------------------------------------

add_action('init', function () {
    add_rewrite_rule('^' . kop_utinv_base() . '/([0-9]+-[0-9]{4}-[0-9]{2}-[0-9]{2}(?:-[0-9]{1,2})?)/?$', 'index.php?kop_utinv=$matches[1]', 'top');
    if (get_option('kop_utinv_rewrite') !== KOP_UTINV_REWRITE_VERSION) {
        flush_rewrite_rules(false);
        update_option('kop_utinv_rewrite', KOP_UTINV_REWRITE_VERSION);
    }
}, 30);

add_filter('query_vars', function ($vars) {
    $vars[] = 'kop_utinv';
    return $vars;
});

add_action('parse_request', function ($wp) {
    $ref = (string) ($wp->query_vars['kop_utinv'] ?? '');
    if ($ref === '' || !preg_match('/^(\d+)-(\d{4}-\d{2}-\d{2}(?:-\d{1,2})?)$/', $ref, $m)) return;
    do_action('litespeed_control_set_nocache', 'kop utah investigation pdf');
    $row = kop_utinv_row($m[1], $m[2]);
    if (!$row) {
        // A record the database no longer has: the saved copy, when there is one.
        $file = kop_utinv_dir() . '/' . $m[1] . '-' . $m[2] . '.pdf';
        $bytes = is_readable($file) ? (string) file_get_contents($file) : '';
    } else {
        $bytes = kop_utinv_pdf($row);
    }
    if ($bytes === '') {
        wp_die('Kids Over Profits has no copy of that inspection.', 'Not found', array('response' => 404));
    }
    while (ob_get_level() > 0) ob_end_clean();
    status_header(200);
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="KOP-copy-Utah-' . ($row && !kop_utinv_is_investigation($row['summary']) ? 'inspection' : 'investigation') . '-' . $ref . '.pdf"');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: public, max-age=3600');
    header('X-Robots-Tag: noindex');   // the facility page is what a search should find
    echo $bytes;
    exit;
}, 1);

// ---- Saved copies -------------------------------------------------------------

function kop_utinv_dir() {
    $uploads = wp_upload_dir(null, false);
    return $uploads['basedir'] . '/inspection-reports/ut/investigations';
}

/**
 * Write a copy of every inspection kop_utinv_is() keeps that has none or whose record changed.
 * Provo Canyon's two campuses (93696, 93697) go first. Returns
 * {total, written, changed, failed}.
 */
function kop_utinv_save_all() {
    global $wpdb;
    $out = array('total' => 0, 'written' => 0, 'changed' => 0, 'failed' => 0);
    $dir = kop_utinv_dir();
    if (!is_dir($dir) && !wp_mkdir_p($dir)) return array('failed' => -1) + $out;
    $best = array();
    $last = 0;
    do {
        $rows = (array) $wpdb->get_results(kop_utinv_select() . ' AND r.id > ' . (int) $last . ' ORDER BY r.id LIMIT 200', ARRAY_A);
        foreach ($rows as $row) {
            $last = (int) $row['id'];
            if (kop_utinv_url($row['program_name'], $row['report_id'], $row['summary'], (string) $row['raw_content']) === '') continue;
            $key = trim((string) $row['program_name']) . '-' . $row['report_id'];
            if (!isset($best[$key]) || kop_utinv_better($row, $best[$key]) < 0) $best[$key] = $row;
        }
    } while (count($rows) === 200);
    uksort($best, static function ($a, $b) {
        $first = static function ($k) { return preg_match('/^9369[67]-/', $k) ? 0 : 1; };
        return ($first($a) <=> $first($b)) ?: strcmp($a, $b);
    });
    foreach ($best as $key => $row) {
        $out['total']++;
        $file = $dir . '/' . $key . '.pdf';
        $bytes = kop_utinv_pdf($row);
        $old = is_file($file) ? (string) file_get_contents($file) : '';
        if ($old === $bytes) continue;
        if ($old !== '') {
            $kept = $dir . '/' . $key . '.until-' . gmdate('Ymd') . '.pdf';
            if (!is_file($kept) && !@rename($file, $kept)) { $out['failed']++; continue; }
            $out['changed']++;
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $bytes) === strlen($bytes) && @rename($tmp, $file)) $out['written']++;
        else { @unlink($tmp); $out['failed']++; }
    }
    return $out;
}

add_action('init', function () {
    if (!wp_next_scheduled('kop_utinv_save_nightly')) wp_schedule_event(time() + 60, 'daily', 'kop_utinv_save_nightly');
}, 31);
add_action('kop_utinv_save_nightly', function () {
    $done = kop_utinv_save_all();
    update_option('kop_utinv_saved', $done + array('at' => gmdate('c')), false);
    if ($done['failed']) error_log('kop_utinv_save_all: ' . wp_json_encode($done));
});

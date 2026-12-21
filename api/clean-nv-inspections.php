<?php
/**
 * Fold the Nevada facilities that nv_scraper.py filed twice, once per licence
 * year (plan: seeds/nv-inspection-cleanup.json, rules in
 * api/lib-fl-inspection-cleanup.php; docs/plan/4.2-inspection-reports.md).
 *
 * The old scraper sent ALiS's display licence number (11479-PRTF-2, then
 * 11479-PRTF-3 after the renewal) as program_name, and the write API keys
 * facilities on state + facility_name + program_name, so each renewal made a
 * second row holding every report again. The plan:
 *   - moves: every report on the older row goes to the current row; a report
 *     the current row already holds folds into it (the current copy stays and
 *     takes the older copy's findings and reviews)
 *   - remove: the older rows, deleted once no report is left on them;
 *     Inspection Links to one follow its reports to the current row
 *   - renames: every NV row takes the bare licence number (hfLicenseNumber),
 *     which the fixed scraper sends, so the next run upserts onto these rows
 * A row that changed since the plan is skipped and named. Before writing, the
 * facilities, the moved rows' places, their findings and counts are saved to
 * ~/kop-backups/nv-inspection-cleanup-<time>.json.
 *
 * Run it after the scraper fix is in kop-pipeline and before the next NV run.
 *
 * CLI (/opt/cpanel/ea-php82/root/usr/bin/php, from the theme directory):
 *   php api/clean-nv-inspections.php          dry run: what would change
 *   php api/clean-nv-inspections.php apply
 * Browser, as an administrator: dry run; ?apply=1 to write.
 */

$kop_nvc_cli = php_sapi_name() === 'cli';

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib-nv-inspection-cleanup.php';

if ($kop_nvc_cli) {
    while (ob_get_level() > 0) ob_end_clean();
    $apply = in_array('apply', $argv, true);
} else {
    if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Not authorized. Log in to WordPress as an administrator first.';
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    $apply = !empty($_GET['apply']);
}

if (!$pdo) {
    echo "No database connection.\n";
    exit(1);
}

$plan = json_decode((string) file_get_contents(dirname(__DIR__) . '/seeds/nv-inspection-cleanup.json'), true);
if (!is_array($plan)) {
    echo "Plan file missing or unreadable.\n";
    exit(1);
}

if ($apply) {
    $home = getenv('HOME') ?: dirname(rtrim(ABSPATH, '/'));
    $dir = rtrim($home, '/') . '/kop-backups';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $backup = kop_flclean_backup($pdo, $plan);
    $all_ids = array_merge(
        array_map(function ($r) { return (int) $r['id']; }, (array) ($plan['remove'] ?? array())),
        array_map(function ($r) { return (int) $r['id']; }, (array) ($plan['renames'] ?? array()))
    );
    $backup['facilities'] = kop_ncclean_rows($pdo, 'inspection_facilities', 'id', array_values(array_unique($all_ids)));
    $file = $dir . '/nv-inspection-cleanup-' . gmdate('Ymd-His') . '.json';
    if (!file_put_contents($file, json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))) {
        echo "Could not write the backup to $file; nothing changed.\n";
        exit(1);
    }
    echo "Backup: $file\n";
}

$result = kop_flclean_run($pdo, $plan, $apply);
echo ($apply ? 'Applied' : 'Dry run') . ":\n";
foreach ($result['stats'] as $k => $v) {
    if ($k === 'empty_facilities_removed' || $k === 'facilities_created') continue;
    echo "  $k: $v\n";
}
foreach ($result['skipped'] as $s) echo "  skipped: $s\n";

$finish = kop_nvclean_finish($pdo, $plan, $result, $apply);
foreach ($finish['lines'] as $line) echo "  $line\n";
$merged = $finish['merged'];

if (function_exists('get_option') && !function_exists('kop_inspection_links_get')) {
    $links_file = dirname(__DIR__) . '/inc/inspection-links.php';
    if (file_exists($links_file)) require_once $links_file;
}
if (function_exists('kop_inspection_links_get')) {
    list($stored, $changed) = kop_ncclean_remap_links(kop_inspection_links_get(), array(), $merged);
    echo "  inspection links pointing at removed rows: $changed\n";
    if ($apply && $changed) {
        $stored['updated'] = time();
        update_option(KOP_INSPECTION_LINKS_OPTION, $stored, false);
    }
}

<?php
/**
 * Delete the four Minnesota report rows that hold an error page instead of a
 * document (plan: seeds/mn-inspection-cleanup.json, rules in
 * api/lib-mn-inspection-cleanup.php; docs/plan/4.2-inspection-reports.md item 8).
 * Before writing, the rows and their findings and counts are saved to
 * ~/kop-backups/mn-inspection-cleanup-<time>.json.
 *
 * CLI (/opt/cpanel/ea-php82/root/usr/bin/php, from the theme directory):
 *   php api/clean-mn-inspections.php          dry run: what would change
 *   php api/clean-mn-inspections.php apply
 * Browser, as an administrator: dry run; ?apply=1 to write.
 */

$kop_mnc_cli = php_sapi_name() === 'cli';

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib-mn-inspection-cleanup.php';

if ($kop_mnc_cli) {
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

$plan = json_decode((string) file_get_contents(dirname(__DIR__) . '/seeds/mn-inspection-cleanup.json'), true);
if (!is_array($plan)) {
    echo "Plan file missing or unreadable.\n";
    exit(1);
}

if ($apply) {
    $ids = array_map(function ($d) { return (int) $d['id']; }, (array) ($plan['drop'] ?? array()));
    $backup = array(
        'reports'    => kop_ncclean_rows($pdo, 'inspection_reports', 'id', $ids),
        'highlights' => kop_ncclean_rows($pdo, 'inspection_highlights', 'report_id', $ids),
    );
    try { $backup['inspection_report_counts'] = kop_ncclean_rows($pdo, 'inspection_report_counts', 'report_id', $ids); } catch (Throwable $e) { $backup['inspection_report_counts'] = array(); }
    $home = getenv('HOME') ?: dirname(rtrim(ABSPATH, '/'));
    $dir = rtrim($home, '/') . '/kop-backups';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $file = $dir . '/mn-inspection-cleanup-' . gmdate('Ymd-His') . '.json';
    if (!file_put_contents($file, json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))) {
        echo "Could not write the backup to $file; nothing changed.\n";
        exit(1);
    }
    echo "Backup: $file\n";
}

$result = kop_mnclean_run($pdo, $plan, $apply);
echo ($apply ? 'Applied' : 'Dry run') . ":\n";
foreach ($result['lines'] as $line) echo "  $line\n";

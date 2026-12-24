<?php
/**
 * Delete the Minnesota report rows that hold an error page instead of a document
 * (seeds/mn-inspection-cleanup.json, run by api/clean-mn-inspections.php;
 * docs/plan/4.2-inspection-reports.md item 8). A row goes only while it is still
 * the planned row (same id, report_id and facility, in MN) and its text is still
 * one of those pages: the same markers kop-pipeline scrapers/mn_scraper.py uses.
 * Portable SQL, so scripts/test-mn-inspection-cleanup.php runs it on SQLite.
 */

require_once __DIR__ . '/lib-nc-inspection-cleanup.php';

/** True when $text is DHS's bot check or a Chrome error page, not a document. */
function kop_mnclean_is_block_page($text) {
    $head = strtolower(str_replace("\u{2019}", "'", substr(preg_replace('/\s+/', ' ', (string) $text), 0, 400)));
    foreach (array('verifying your browser before proceeding', 'radware captcha', 'http error 503', 'http error 403',
                   'is currently unable to handle this request', "you don't have authorization to view this page") as $m) {
        if (strpos($head, $m) !== false) return true;
    }
    return false;
}

/**
 * Apply (or, with $apply false, only check) the plan. Returns
 * array('dropped' => row ids, 'lines' => what it did or skipped).
 */
function kop_mnclean_run(PDO $pdo, array $plan, $apply) {
    $state = strtoupper((string) ($plan['state'] ?? 'MN'));
    $st = $pdo->prepare('SELECT r.id, r.facility_id, r.report_id, r.raw_content FROM inspection_reports r
                           JOIN inspection_facilities f ON f.id = r.facility_id WHERE r.id = ? AND f.state = ?');
    $drop = array();
    $lines = array();
    foreach ((array) ($plan['drop'] ?? array()) as $d) {
        $st->execute(array((int) $d['id'], $state));
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) { $lines[] = "{$d['report_id']} (row {$d['id']}): skipped, gone already"; continue; }
        if ((string) $row['report_id'] !== (string) $d['report_id'] || (int) $row['facility_id'] !== (int) $d['facility_id']) {
            $lines[] = "{$d['report_id']} (row {$d['id']}): skipped, the row changed since the plan"; continue;
        }
        if (!kop_mnclean_is_block_page($row['raw_content'])) {
            $lines[] = "{$d['report_id']} (row {$d['id']}): skipped, it now holds a document (" . strlen((string) $row['raw_content']) . ' characters)'; continue;
        }
        $drop[] = (int) $row['id'];
        $lines[] = "{$d['report_id']} (row {$d['id']}, {$d['facility_name']}): " . ($apply ? 'deleted' : 'would be deleted') . " ({$d['why']})";
    }
    if ($apply && $drop) {
        $pdo->beginTransaction();
        try {
            kop_ncclean_drop_reports($pdo, $drop);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
    $lines[] = 'rows ' . ($apply ? 'deleted' : 'to delete') . ': ' . count($drop);
    return array('dropped' => $drop, 'lines' => $lines);
}

<?php
/**
 * The Nevada part of the inspection cleanup (seeds/nv-inspection-cleanup.json,
 * run by api/clean-nv-inspections.php): after kop_flclean_run() has moved the
 * older licence-year rows' reports onto the current rows, delete the emptied
 * older rows and give every NV row its bare licence number. Portable SQL, so
 * scripts/test-nv-inspection-cleanup.php runs it on SQLite.
 */

require_once __DIR__ . '/lib-fl-inspection-cleanup.php';

/**
 * Apply (or, with $apply false, only check) the plan's "remove" and "renames"
 * after kop_flclean_run($pdo, $plan, $apply) returned $result. Returns
 * array('lines' => what it did, 'removed' => count, 'renamed' => count,
 *       'merged' => removed facility id => the facility its reports went to).
 */
function kop_nvclean_finish(PDO $pdo, array $plan, array $result, $apply) {
    kop_flclean_state($plan['state'] ?? 'NV');
    $lines = array();

    // Moves the run skipped, by facility (a dry run counts the rest as gone).
    $skipped_rows = array();
    foreach ((array) $result['skipped'] as $s) {
        if (preg_match('/^report (\d+):/', $s, $m)) $skipped_rows[(int) $m[1]] = true;
    }
    $moving = array();
    foreach ((array) ($plan['moves'] ?? array()) as $m) {
        if (isset($skipped_rows[(int) $m['id']])) continue;
        $fid = (int) $m['from']['id'];
        $moving[$fid] = ($moving[$fid] ?? 0) + 1;
    }

    if ($apply) $pdo->beginTransaction();
    try {
        // The older rows, once empty.
        $removed = 0;
        $merged = array();
        $count_q = $pdo->prepare('SELECT COUNT(*) FROM inspection_reports WHERE facility_id = ?');
        foreach ((array) ($plan['remove'] ?? array()) as $r) {
            $f = kop_flclean_facility($pdo, $r['id']);
            if (!$f || $f['facility_name'] !== $r['facility_name'] || $f['program_name'] !== $r['program_name']) {
                $lines[] = "remove {$r['id']}: skipped (changed since the plan)";
                continue;
            }
            $count_q->execute(array((int) $r['id']));
            $left = (int) $count_q->fetchColumn() - ($apply ? 0 : ($moving[(int) $r['id']] ?? 0));
            if ($left > 0) {
                $lines[] = "remove {$r['id']}: skipped ($left reports still on it)";
                continue;
            }
            if ($apply) {
                $pdo->prepare('DELETE FROM inspection_highlights WHERE facility_id = ?')->execute(array((int) $r['id']));
                $pdo->prepare('DELETE FROM inspection_facilities WHERE id = ?')->execute(array((int) $r['id']));
            }
            $merged[(int) $r['id']] = (int) $r['merged_into'];
            $removed++;
            $lines[] = "remove {$r['id']}: \"{$f['facility_name']}\" {$f['program_name']}, its reports now on {$r['merged_into']}";
        }
        $lines[] = "duplicate facilities removed: $removed";

        // The renames, after the moves (the plan names the rows by their old program names).
        $renamed = 0;
        foreach ((array) ($plan['renames'] ?? array()) as $r) {
            $f = kop_flclean_facility($pdo, $r['id']);
            if (!$f || $f['facility_name'] !== $r['from']['facility_name'] || $f['program_name'] !== $r['from']['program_name']) {
                $lines[] = "rename {$r['id']}: skipped (changed since the plan)";
                continue;
            }
            $have = kop_flclean_find($pdo, $r['to']['facility_name'], $r['to']['program_name']);
            if ($have && (int) $have['id'] !== (int) $r['id']) {
                $lines[] = "rename {$r['id']}: skipped (row {$have['id']} already has {$r['to']['program_name']})";
                continue;
            }
            if ($apply) {
                $pdo->prepare('UPDATE inspection_facilities SET facility_name = ?, program_name = ? WHERE id = ?')
                    ->execute(array($r['to']['facility_name'], $r['to']['program_name'], (int) $r['id']));
            }
            $renamed++;
            $lines[] = "rename {$r['id']}: {$f['program_name']} -> {$r['to']['program_name']}";
        }
        $lines[] = "facilities renamed to the bare licence number: $renamed";
        if ($apply) $pdo->commit();
    } catch (Throwable $e) {
        if ($apply && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    return array('lines' => $lines, 'removed' => $removed, 'renamed' => $renamed, 'merged' => $merged);
}

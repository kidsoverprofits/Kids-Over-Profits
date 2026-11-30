<?php
/**
 * Records of a related industry (inc/related-facilities.php) and the articles about them, added on
 * deploy from seeds/related-records.json (kop_apply_related_record_seeds(), after the related moves).
 * First use: the elite boarding schools (owner decision 2026-11-28), whose news articles had been
 * deleted from the news queue because they are not troubled teen programs.
 *
 * Each entry, applied once (the log, option kop_related_record_seed_log, keeps it):
 *   {category, name, find?: [names a record already on file may have, such as one a related move
 *    brought over], other_names?, city?, state?, country?, status?, start_year?, note?,
 *    news?: [article ids], drop_links?: {article id: [record ids]},
 *    drop?: [names of duplicates of this record still waiting for review]}
 * A record of that name (or a find name) in the category is reused; found under a find name it
 * takes the entry's name and keeps the old one as another name. Otherwise one is made, approved.
 * Each article is linked to the record and approved if it was not; an article in an entry whose
 * name is '' is filed under the category in general (related_category_news) instead.
 * drop_links takes an article's links to the listed TTI records off (a link an import guessed).
 * drop rejects a duplicate the news scan made (kop_facdisc_elite_school()) while it is still pending:
 * its article links move to the kept record, the scan's cards point at the kept record, and the
 * duplicate is deleted. An approved record named there is left alone (the entry fails and logs why).
 * An entry with drop has its own key, so it runs even when an entry of the same name already ran.
 * kop_related_record_seed_undo() puts each article's status, notes and links back, a renamed record's
 * row back, a dropped duplicate back with its links and cards, and deletes a record the seed made.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('kop_related_record_seed_log')) {
    function kop_related_record_seed_log() {
        $v = get_option('kop_related_record_seed_log', array());
        return is_array($v) ? $v : array();
    }
}

if (!function_exists('kop_related_record_seed_key')) {
    function kop_related_record_seed_key(array $e) {
        $key = (string) ($e['category'] ?? '') . '|' . (string) ($e['name'] ?? '');
        if (!empty($e['drop'])) $key .= '|drop:' . implode(',', array_map('strval', (array) $e['drop']));
        return $key;
    }
}

if (!function_exists('kop_related_record_seed_apply')) {
    /** One entry. Returns its log: {record, made, renamed_from, news: {id: old status}, general, dropped}. */
    function kop_related_record_seed_apply(PDO $pdo, array $e, $by = 'seed') {
        $category = (string) ($e['category'] ?? '');
        if (!kop_related_category($category)) throw new RuntimeException('Unknown category ' . $category . '.');
        $name = trim((string) ($e['name'] ?? ''));
        $opts = array('pdo' => $pdo, 'prefix' => isset($GLOBALS['wpdb']) ? $GLOBALS['wpdb']->prefix : 'wp_', 'skip_memberships' => true);
        $log = array('record' => 0, 'made' => false, 'renamed_from' => '', 'news' => array(), 'linked' => array(), 'general' => array(),
            'dropped' => array(), 'notes' => array());

        if ($name !== '') {
            $state = ($e['state'] ?? '') !== '' ? (string) $e['state'] : null;
            $id = kop_related_find($category, $name, $state, $opts);
            $found_as = '';
            if (!$id) {
                foreach ((array) ($e['find'] ?? array()) as $n) {
                    if (($id = kop_related_find($category, (string) $n, null, $opts))) {
                        $found_as = (string) $n;
                        break;
                    }
                }
            }
            if ($id) {
                $rec = kop_related_get($id, $opts);
                if (!$rec) throw new RuntimeException('Record #' . $id . ' does not read.');
                $doc = $rec['doc'];
                if ($found_as !== '' && kop_facility_name_key($doc['identification']['name']) !== kop_facility_name_key($name)) {
                    $log['renamed_from'] = (string) $doc['identification']['name'];
                    $raw = $pdo->prepare('SELECT json_data, unique_name, updated_at FROM related_facilities WHERE id = ?');
                    $raw->execute(array((int) $id));
                    $log['before_row'] = $raw->fetch(PDO::FETCH_ASSOC);
                    $raw->closeCursor();
                    $doc['identification']['otherNames'] = array_values(array_unique(array_merge(
                        (array) ($doc['identification']['otherNames'] ?? array()), array($log['renamed_from']), (array) ($e['other_names'] ?? array()))));
                    $doc['identification']['name'] = $name;
                    foreach (array('city', 'state', 'country') as $k) {
                        if (($e[$k] ?? '') !== '' && trim((string) ($doc['location'][$k] ?? '')) === '') $doc['location'][$k] = (string) $e[$k];
                    }
                    if (!empty($e['note'])) $doc['notes'][] = (string) $e['note'];
                    kop_related_save($category, $doc, $id, $opts);
                }
            } else {
                $place = trim(implode(', ', array_filter(array((string) ($e['city'] ?? ''), (string) ($e['state'] ?? '') ?: (string) ($e['country'] ?? '')))));
                $id = kop_related_save($category, array(
                    'identification'  => array('name' => $name, 'otherNames' => (array) ($e['other_names'] ?? array())),
                    'locationDetails' => array('city' => (string) ($e['city'] ?? ''), 'state' => (string) ($e['state'] ?? ''),
                        'country' => (string) ($e['country'] ?? '') ?: (($e['state'] ?? '') !== '' ? 'United States' : '')),
                    'location'        => $place,
                    'operatingPeriod' => array('startYear' => $e['start_year'] ?? null, 'endYear' => null,
                        'status' => (string) ($e['status'] ?? 'Unknown'), 'notes' => array()),
                    'notes'           => !empty($e['note']) ? array((string) $e['note']) : array(),
                ), 0, $opts + array('review' => 'approved'));
                $log['made'] = true;
            }
            $log['record'] = (int) $id;
        }

        $status = $pdo->prepare('SELECT status, reviewer_notes FROM news_submissions WHERE id = ?');
        $has_link = $pdo->prepare('SELECT 1 FROM news_facility_links WHERE news_id = ? AND facility_id = ?');
        foreach ((array) ($e['news'] ?? array()) as $nid) {
            $nid = (int) $nid;
            $status->execute(array($nid));
            $row = $status->fetch(PDO::FETCH_ASSOC);
            $status->closeCursor();
            if (!$row) continue;   // not on this site
            $old = (string) $row['status'];
            if ($name !== '') {
                $has_link->execute(array($nid, (int) $log['record']));
                $linked = (bool) $has_link->fetchColumn();
                $has_link->closeCursor();
                if (!$linked) {
                    $pdo->prepare("INSERT INTO news_facility_links (news_id, facility_id, link_type, created_by) VALUES (?, ?, 'related', ?)")
                        ->execute(array($nid, (int) $log['record'], $by));
                    $log['linked'][] = $nid;
                }
            } elseif (kop_related_news_link($pdo, $category, $nid, $by)) {
                $log['general'][] = $nid;
            }
            foreach ((array) (($e['drop_links'] ?? array())[(string) $nid] ?? array()) as $fid) {
                $guessed = $pdo->prepare('SELECT * FROM news_facility_links WHERE news_id = ? AND facility_id = ?');
                $guessed->execute(array($nid, (int) $fid));
                foreach ($guessed->fetchAll(PDO::FETCH_ASSOC) as $link) $log['dropped'][] = $link;
                $pdo->prepare('DELETE FROM news_facility_links WHERE news_id = ? AND facility_id = ?')->execute(array($nid, (int) $fid));
            }
            $log['news'][$nid] = (string) $old;
            if (!in_array($old, array('approved', 'published'), true)) {
                $note = 'Filed under ' . kop_related_category($category)['label'] . ' (seeds/related-records.json, owner decision); was ' . $old . '.';
                $pdo->prepare("UPDATE news_submissions SET status = 'approved', reviewer_notes = ? WHERE id = ?")
                    ->execute(array(trim(trim((string) $row['reviewer_notes']) . ' ' . $note), $nid));
                $log['notes'][$nid] = $row['reviewer_notes'];
            }
        }
        if ($name !== '' && !empty($e['drop'])) {
            $log['dropped_records'] = kop_related_record_seed_drop($pdo, $category, (int) $log['record'], (array) $e['drop'], $opts, $by);
        }
        return $log;
    }
}

if (!function_exists('kop_related_record_seed_drop')) {
    /**
     * Reject the duplicates named in an entry's drop list in favour of record $keep: each must be a pending
     * record of the category (an approved one stops the entry). Its article links move to $keep, the news
     * scan's cards that point at it (news_facility_candidates detail.related_id) point at $keep, and it is
     * deleted with its company, news and case links. Returns what Undo needs: [{row, links, candidates}].
     */
    function kop_related_record_seed_drop(PDO $pdo, $category, $keep, array $names, array $opts, $by = 'seed') {
        $out = array();
        $plan = array();
        foreach ($names as $n) {
            $did = kop_related_find($category, (string) $n, null, $opts);
            if (!$did) continue;   // already gone
            if ($did === (int) $keep) throw new RuntimeException('"' . $n . '" is the record this entry keeps.');
            $row = $pdo->prepare('SELECT id, category, review, unique_name, json_data, created_at, updated_at FROM related_facilities WHERE id = ?');
            $row->execute(array($did));
            $r = $row->fetch(PDO::FETCH_ASSOC);
            $row->closeCursor();
            if (!$r || $r['review'] !== 'pending') throw new RuntimeException('"' . $n . '" (#' . $did . ') is not waiting for review; an approved record is never dropped by a seed.');
            $plan[$did] = $r;
        }
        $link_tables = array('news_facility_links', 'lawsuit_facility_links', kop_facility_table('operator_facilities', $opts));
        foreach ($plan as $did => $r) {
            $entry = array('row' => $r, 'links' => array(), 'candidates' => array(), 'moved' => array());
            foreach ($link_tables as $t) {
                try {
                    $s = $pdo->prepare("SELECT * FROM `$t` WHERE facility_id = ?");
                    $s->execute(array($did));
                    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
                } catch (Throwable $ex) {
                    continue;   // a table this site does not have
                }
                if ($rows) $entry['links'][$t] = $rows;
            }
            $has = $pdo->prepare('SELECT 1 FROM news_facility_links WHERE news_id = ? AND facility_id = ?');
            foreach ((array) ($entry['links']['news_facility_links'] ?? array()) as $l) {
                $has->execute(array((int) $l['news_id'], (int) $keep));
                $linked = (bool) $has->fetchColumn();
                $has->closeCursor();
                if ($linked) continue;
                $pdo->prepare("INSERT INTO news_facility_links (news_id, facility_id, link_type, created_by) VALUES (?, ?, 'related', ?)")
                    ->execute(array((int) $l['news_id'], (int) $keep, $by));
                $entry['moved'][] = (int) $l['news_id'];
            }
            try {
                $c = $pdo->prepare('SELECT id, detail FROM news_facility_candidates WHERE detail LIKE ?');
                $c->execute(array('%"related_id":' . $did . '%'));
                foreach ($c->fetchAll(PDO::FETCH_ASSOC) as $cand) {
                    $d = json_decode((string) $cand['detail'], true);
                    if (!is_array($d) || (int) ($d['related_id'] ?? 0) !== $did) continue;
                    $d['related_id'] = (int) $keep;
                    $pdo->prepare('UPDATE news_facility_candidates SET detail = ? WHERE id = ?')
                        ->execute(array(json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), (int) $cand['id']));
                    $entry['candidates'][(int) $cand['id']] = (string) $cand['detail'];
                }
            } catch (Throwable $ex) {
                // no news scan table on this site
            }
            kop_related_delete($did, $opts);
            $out[$did] = $entry;
        }
        return $out;
    }
}

if (!function_exists('kop_apply_related_record_seeds')) {
    /** seeds/related-records.json on deploy; returns the keys applied. */
    function kop_apply_related_record_seeds() {
        $done = array();
        $path = trailingslashit(get_stylesheet_directory()) . 'seeds/related-records.json';
        if (!file_exists($path) || !function_exists('kop_related_ready') || !kop_related_ready()) return $done;
        $entries = json_decode((string) file_get_contents($path), true);
        $pdo = function_exists('kop_seed_pdo') ? kop_seed_pdo() : null;
        if (!is_array($entries) || !$pdo) return $done;
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $log = kop_related_record_seed_log();
        foreach ($entries as $e) {
            if (!is_array($e)) continue;
            $key = kop_related_record_seed_key($e);
            if (isset($log[$key])) continue;
            try {
                $log[$key] = kop_related_record_seed_apply($pdo, $e);
                update_option('kop_related_record_seed_log', $log, false);
                $done[] = $key;
            } catch (Throwable $ex) {
                error_log('kop_apply_related_record_seeds ' . $key . ': ' . $ex->getMessage());
            }
        }
        if ($done && function_exists('kop_related_flush')) kop_related_flush();
        return $done;
    }
}

if (!function_exists('kop_related_record_seed_undo')) {
    /** Put one applied entry back: article statuses and links, and the record if the seed made it. */
    function kop_related_record_seed_undo(PDO $pdo, $key) {
        $log = kop_related_record_seed_log();
        if (!isset($log[$key])) return false;
        $l = $log[$key];
        [$category] = explode('|', $key, 2);
        foreach ($l['news'] as $nid => $old) {
            $pdo->prepare('UPDATE news_submissions SET status = ? WHERE id = ?')->execute(array((string) $old, (int) $nid));
            if (array_key_exists($nid, (array) ($l['notes'] ?? array()))) {
                $pdo->prepare('UPDATE news_submissions SET reviewer_notes = ? WHERE id = ?')->execute(array($l['notes'][$nid], (int) $nid));
            }
        }
        foreach ((array) ($l['linked'] ?? array()) as $nid) {
            $pdo->prepare('DELETE FROM news_facility_links WHERE news_id = ? AND facility_id = ?')->execute(array((int) $nid, (int) $l['record']));
        }
        foreach ($l['general'] as $nid) kop_related_news_unlink($pdo, $category, (int) $nid);
        foreach ($l['dropped'] as $row) {
            $cols = array_keys($row);
            $pdo->prepare('INSERT INTO news_facility_links (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
                ->execute(array_values($row));
        }
        if (!empty($l['before_row']) && !empty($l['record'])) {
            $b = $l['before_row'];
            $pdo->prepare('UPDATE related_facilities SET json_data = ?, unique_name = ?, updated_at = ? WHERE id = ?')
                ->execute(array($b['json_data'], $b['unique_name'], $b['updated_at'], (int) $l['record']));
            if (function_exists('kop_related_flush')) kop_related_flush();
        }
        foreach ((array) ($l['dropped_records'] ?? array()) as $did => $d) {
            $r = $d['row'];
            $pdo->prepare('INSERT INTO related_facilities (id, category, review, unique_name, json_data, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute(array((int) $r['id'], $r['category'], $r['review'], $r['unique_name'], $r['json_data'], $r['created_at'], $r['updated_at']));
            foreach ((array) $d['links'] as $t => $rows) {
                foreach ($rows as $row) {
                    $cols = array_keys($row);
                    $pdo->prepare('INSERT INTO `' . $t . '` (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
                        ->execute(array_values($row));
                }
            }
            foreach ((array) $d['moved'] as $nid) {
                $pdo->prepare('DELETE FROM news_facility_links WHERE news_id = ? AND facility_id = ?')->execute(array((int) $nid, (int) $l['record']));
            }
            foreach ((array) $d['candidates'] as $cid => $detail) {
                $pdo->prepare('UPDATE news_facility_candidates SET detail = ? WHERE id = ?')->execute(array((string) $detail, (int) $cid));
            }
            if (function_exists('kop_related_flush')) kop_related_flush();
        }
        if (!empty($l['made']) && !empty($l['record'])) kop_related_delete((int) $l['record'], array('pdo' => $pdo));
        unset($log[$key]);
        update_option('kop_related_record_seed_log', $log, false);
        return true;
    }
}

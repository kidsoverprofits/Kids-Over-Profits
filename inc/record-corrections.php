<?php
/**
 * Corrections log: every fact on a facility or company record that was changed
 * or taken away, written as the save happens (owner 2026-11-30).
 *
 *   what      a fact already on file that changed (a year, a status, an address,
 *             an operator, a staff entry's role), was removed (a name, a link, a
 *             staff entry, a ticked practice) or moved between lists (a current
 *             operator filed as a past one). New facts and new records are not
 *             corrections and are left off. Changes of letter case, spacing or
 *             punctuation alone are left off too.
 *   never     survivor testimony, notes and field notes, provenance, legacy,
 *             document folders, people ids: kop_corrections_specs() names every
 *             field that is compared, so a new field is never published by accident.
 *   where     kop_facility_save() (every facility write) calls
 *             kop_corrections_record(); company writes and the raw restores of
 *             the Undo paths call it with the row before and after.
 *   why       callers push a context (kop_corrections_context_push()): how the
 *             change was made (via), the source it came with, and a batch key
 *             (suggestion:12, data-audit:<key>) that an Undo of that batch marks
 *             undone (kop_corrections_undo_batch()). A save that puts back what
 *             a correction took away, or changes a value back, marks that
 *             correction undone instead of adding a row, so an edit that was
 *             taken back never shows. Additions are stored for that check only
 *             (change_kind 'added', never shown) and deleted after a day.
 *   shown     /corrections/ (inc/corrections-page.php), the kop/v1/corrections
 *             feed and the open data "corrections" dataset list rows that are
 *             neither undone nor hidden. An admin can hide a row (it carried
 *             something private); hiding is logged on the row and can be undone.
 *
 * PDO or $wpdb through kop_facility_db_exec(), no other WordPress calls in the
 * core, so the offline tests run it (scripts/test-record-corrections.php).
 * A failed log write never stops the save it describes.
 */

if (!defined('KOP_CORRECTIONS_DB_VERSION')) {
    define('KOP_CORRECTIONS_DB_VERSION', '1');
}

/**
 * Hours within which a save that reverses a change (an Undo, or a slip put right
 * at once) takes it back instead of being logged. Later, a change back is a
 * correction of its own. Additions are kept this long, never shown, so that an
 * Undo taking a new fact off again is not listed as a removal.
 */
if (!defined('KOP_CORRECTIONS_REVERSE_HOURS')) {
    define('KOP_CORRECTIONS_REVERSE_HOURS', 24);
}

if (!function_exists('kop_corrections_prefix')) {
    function kop_corrections_prefix(array $db = array()) {
        if (isset($db['prefix'])) return (string) $db['prefix'];
        if (isset($GLOBALS['wpdb']) && is_object($GLOBALS['wpdb'])) return (string) $GLOBALS['wpdb']->prefix;
        if (isset($GLOBALS['table_prefix']) && is_string($GLOBALS['table_prefix'])) return $GLOBALS['table_prefix'];
        return '';
    }
}

if (!function_exists('kop_corrections_table')) {
    function kop_corrections_table(array $db = array()) {
        return kop_corrections_prefix($db) . 'kop_corrections';
    }
}

if (!function_exists('kop_corrections_create_sql')) {
    /** The CREATE for MySQL (dbDelta) and, with $sqlite, for the offline tests. */
    function kop_corrections_create_sql($table, $collate = '', $sqlite = false) {
        if ($sqlite) {
            return "CREATE TABLE IF NOT EXISTS $table (id INTEGER PRIMARY KEY AUTOINCREMENT, record_kind TEXT NOT NULL DEFAULT 'facility',
                record_id INTEGER NOT NULL DEFAULT 0, record_name TEXT NOT NULL DEFAULT '', field TEXT NOT NULL DEFAULT '',
                field_label TEXT NOT NULL DEFAULT '', change_kind TEXT NOT NULL DEFAULT '', before_value TEXT NULL, after_value TEXT NULL,
                source_label TEXT NOT NULL DEFAULT '', source_url TEXT NOT NULL DEFAULT '', via TEXT NOT NULL DEFAULT '',
                batch TEXT NOT NULL DEFAULT '', user_login TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL, undone_at TEXT NULL,
                hidden INTEGER NOT NULL DEFAULT 0, hidden_by TEXT NOT NULL DEFAULT '', hidden_note TEXT NOT NULL DEFAULT '')";
        }
        return "CREATE TABLE $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            record_kind VARCHAR(20) NOT NULL DEFAULT 'facility',
            record_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            record_name VARCHAR(255) NOT NULL DEFAULT '',
            field VARCHAR(80) NOT NULL DEFAULT '',
            field_label VARCHAR(120) NOT NULL DEFAULT '',
            change_kind VARCHAR(12) NOT NULL DEFAULT '',
            before_value TEXT NULL,
            after_value TEXT NULL,
            source_label VARCHAR(255) NOT NULL DEFAULT '',
            source_url VARCHAR(500) NOT NULL DEFAULT '',
            via VARCHAR(40) NOT NULL DEFAULT '',
            batch VARCHAR(191) NOT NULL DEFAULT '',
            user_login VARCHAR(60) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            undone_at DATETIME NULL,
            hidden TINYINT(1) NOT NULL DEFAULT 0,
            hidden_by VARCHAR(60) NOT NULL DEFAULT '',
            hidden_note VARCHAR(255) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY record (record_kind, record_id),
            KEY created_at (created_at),
            KEY batch (batch)
        ) $collate;";
    }
}

/* ---- Context: how a change was made and the source it came with ---------------------- */

if (!function_exists('kop_corrections_context_push')) {
    /**
     * Before a write: via (suggestion, data-audit, inline-edit, admin-form, seed,
     * merge, ...), source_label and source_url (the document, article or card
     * source the change came with), batch (what an Undo of it names), and
     * log => false for a maintenance pass that only reshapes records.
     * Pop it after, in a finally block.
     */
    function kop_corrections_context_push(array $ctx) {
        if (!isset($GLOBALS['kop_corrections_ctx']) || !is_array($GLOBALS['kop_corrections_ctx'])) {
            $GLOBALS['kop_corrections_ctx'] = array();
        }
        $GLOBALS['kop_corrections_ctx'][] = $ctx;
    }
}

if (!function_exists('kop_corrections_context_pop')) {
    function kop_corrections_context_pop() {
        if (!empty($GLOBALS['kop_corrections_ctx']) && is_array($GLOBALS['kop_corrections_ctx'])) {
            array_pop($GLOBALS['kop_corrections_ctx']);
        }
    }
}

if (!function_exists('kop_corrections_context')) {
    /** The innermost pushed context, filled out with what the request itself says. */
    function kop_corrections_context() {
        $ctx = !empty($GLOBALS['kop_corrections_ctx']) && is_array($GLOBALS['kop_corrections_ctx'])
            ? end($GLOBALS['kop_corrections_ctx']) : array();
        if (!is_array($ctx)) $ctx = array();
        if (empty($ctx['via'])) $ctx['via'] = kop_corrections_guess_via();
        if (!isset($ctx['user'])) {
            $ctx['user'] = '';
            if (function_exists('wp_get_current_user')) {
                $u = wp_get_current_user();
                if ($u && !empty($u->user_login)) $ctx['user'] = (string) $u->user_login;
            }
        }
        return $ctx + array('source_label' => '', 'source_url' => '', 'batch' => '', 'log' => true);
    }
}

if (!function_exists('kop_corrections_guess_via')) {
    /** For a write no caller labelled: what the request was. */
    function kop_corrections_guess_via() {
        if (function_exists('wp_doing_cron') && wp_doing_cron()) return 'scheduled';
        if (PHP_SAPI === 'cli') return 'script';
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        if (strpos($uri, 'inline-edit') !== false) return 'inline-edit';
        if (strpos($uri, 'save-master') !== false || strpos($uri, 'save-data') !== false) return 'admin-form';
        if (strpos($uri, 'review-inbox') !== false) return 'review-inbox';
        return 'other';
    }
}

if (!function_exists('kop_corrections_via_labels')) {
    /** The public words for each way a change is made. */
    function kop_corrections_via_labels() {
        return array(
            'suggestion'   => 'A reader\'s suggested edit, checked by KOP',
            'data-audit'   => 'KOP\'s data audit',
            'inline-edit'  => 'Edited on the record\'s page by KOP',
            'admin-form'   => 'Edited in KOP\'s data form',
            'review-inbox' => 'Approved in KOP\'s review inbox',
            'seed'         => 'A records update by KOP',
            'merge'        => 'Duplicate records merged by KOP',
            'company-tool' => 'Edited in KOP\'s company tools',
            'scheduled'    => 'A scheduled update',
            'script'       => 'A maintenance update by KOP',
            'other'        => 'Edited by KOP',
        );
    }
}

if (!function_exists('kop_corrections_via_label')) {
    function kop_corrections_via_label($via) {
        $labels = kop_corrections_via_labels();
        return $labels[(string) $via] ?? $labels['other'];
    }
}

/* ---- What is compared ---------------------------------------------------------------- */

if (!function_exists('kop_corrections_specs')) {
    /**
     * Every compared field, by record kind: path => [label, type, group].
     * Types: scalar, address (the location block read as one line), years
     * (ageRange), list (strings), people ({name, role}), places, links
     * (resourceLinks by url), funding (federalFunding), flags (a map of hasX
     * booleans, "other" lists included). A group lets a value that leaves one
     * list and lands in another of the same group read as "moved".
     */
    function kop_corrections_specs($kind) {
        if ($kind === 'company') {
            return array(
                'operator.name'                   => array('Name', 'scalar', 'names'),
                'operator.currentName'            => array('Current name', 'scalar', 'names'),
                'operator.otherNames'             => array('Other names', 'list', 'names'),
                'operator.founded'                => array('Founded', 'scalar', ''),
                'operator.headquarters'           => array('Headquarters', 'scalar', ''),
                'operator.status'                 => array('Status', 'scalar', ''),
                'operator.operatingPeriod'        => array('Years', 'scalar', ''),
                'operator.websites'               => array('Websites', 'list', ''),
                'operator.parentCompanies'        => array('Parent companies', 'list', ''),
                'operator.owners'                 => array('Owners', 'list', 'owners'),
                'operator.investors'              => array('Investors', 'list', 'owners'),
                'operator.keyStaff.ceo'           => array('Chief executive', 'scalar', ''),
                'operator.keyStaff.founders'      => array('Founders', 'people', 'people'),
                'operator.keyStaff.keyExecutives' => array('Executives', 'people', 'people'),
            );
        }
        return array(
            'identification.name'           => array('Name', 'scalar', 'names'),
            'identification.currentName'    => array('Current name', 'scalar', 'names'),
            'identification.otherNames'     => array('Other names', 'list', 'names'),
            'identification.pastNames'      => array('Past names', 'list', 'names'),
            'identification.legalName'      => array('Legal name', 'scalar', 'names'),
            'identification.dbaNames'       => array('Doing business as', 'list', 'names'),
            'identification.currentOperator'=> array('Operator', 'scalar', 'operators'),
            'identification.otherOperators' => array('Other operators', 'list', 'operators'),
            'identification.pastOperators'  => array('Past operators', 'list', 'operators'),
            'identification.currentOwners'  => array('Owners', 'list', 'operators'),
            'identification.pastOwners'     => array('Past owners', 'list', 'operators'),
            'identification.investors'      => array('Investors', 'list', 'operators'),
            'identification.knownReferrers' => array('Known referrers', 'list', ''),
            'location'                      => array('Address', 'address', 'places'),
            'location.additionalLocations'  => array('Other locations', 'places', 'places'),
            'location.formerLocations'      => array('Former locations', 'places', 'places'),
            'operatingPeriod.startYear'     => array('Year opened', 'scalar', ''),
            'operatingPeriod.endYear'       => array('Year closed', 'scalar', ''),
            'operatingPeriod.status'        => array('Status', 'scalar', ''),
            'facilityDetails.type'          => array('Type of program', 'scalar', ''),
            'facilityDetails.capacity'      => array('Capacity', 'scalar', ''),
            'facilityDetails.ageRange'      => array('Ages served', 'years', ''),
            'facilityDetails.gender'        => array('Gender served', 'scalar', ''),
            'staff.administrator'           => array('Administrators', 'people', 'people'),
            'staff.notableStaff'            => array('Staff', 'people', 'people'),
            'accreditations.current'        => array('Accreditations', 'list', 'accreditations'),
            'accreditations.past'           => array('Past accreditations', 'list', 'accreditations'),
            'memberships'                   => array('Memberships', 'list', ''),
            'certifications'                => array('Certifications', 'list', ''),
            'licensing'                     => array('Licenses', 'list', ''),
            'profileLinks'                  => array('Websites', 'list', ''),
            'resourceLinks'                 => array('Materials and links', 'links', ''),
            'federalFunding'                => array('Federal funding', 'funding', ''),
            'treatmentTypes'                => array('Treatment types', 'flags', ''),
            'targetedDiagnoses'             => array('Diagnoses targeted', 'flags', ''),
            'targetedBehaviors'             => array('Behaviors targeted', 'flags', ''),
            'ttiPractices'                  => array('Practices', 'flags', ''),
        );
    }
}

if (!function_exists('kop_corrections_get')) {
    function kop_corrections_get($doc, $path) {
        $cur = $doc;
        foreach (explode('.', $path) as $k) {
            if (!is_array($cur) || !array_key_exists($k, $cur)) return null;
            $cur = $cur[$k];
        }
        return $cur;
    }
}

if (!function_exists('kop_corrections_fold')) {
    /** The comparison key: case, spacing and punctuation do not count. */
    function kop_corrections_fold($v) {
        $v = function_exists('mb_strtolower') ? mb_strtolower((string) $v, 'UTF-8') : strtolower((string) $v);
        $v = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $v);
        return trim(preg_replace('/\s+/u', ' ', (string) $v));
    }
}

if (!function_exists('kop_corrections_words_kept')) {
    /** Does $new hold every word of $old (case, spacing and punctuation aside)? An empty $old is kept by anything. */
    function kop_corrections_words_kept($old, $new) {
        $have = array_flip(array_filter(explode(' ', kop_corrections_fold($new)), 'strlen'));
        foreach (array_filter(explode(' ', kop_corrections_fold($old)), 'strlen') as $w) {
            if (!isset($have[$w])) return false;
        }
        return true;
    }
}

if (!function_exists('kop_corrections_text')) {
    function kop_corrections_text($v) {
        if ($v === null || $v === false) return '';
        if ($v === true) return 'yes';
        if (is_array($v)) return '';
        return trim(preg_replace('/\s+/u', ' ', (string) $v));
    }
}

if (!function_exists('kop_corrections_address')) {
    function kop_corrections_address($loc) {
        if (!is_array($loc)) return '';
        $parts = array();
        foreach (array('street', 'city') as $k) {
            $t = kop_corrections_text($loc[$k] ?? '');
            if ($t !== '') $parts[] = $t;
        }
        $st = trim(kop_corrections_text($loc['state'] ?? '') . ' ' . kop_corrections_text($loc['zip'] ?? ''));
        if ($st !== '') $parts[] = $st;
        $country = kop_corrections_text($loc['country'] ?? '');
        if ($country !== '' && $country !== 'United States') $parts[] = $country;
        if (!$parts) {
            $raw = kop_corrections_text($loc['raw'] ?? '');
            return $raw !== '' ? $raw : kop_corrections_text($loc['text'] ?? '');
        }
        return implode(', ', $parts);
    }
}

if (!function_exists('kop_corrections_items')) {
    /**
     * A list field as key => [text, detail]: the key identifies the entry (a
     * name, an address, a url), the text is what the page shows, the detail is
     * what can change while the entry stays (a staff member's role).
     */
    function kop_corrections_items($value, $type) {
        $out = array();
        if (!is_array($value)) return $out;
        if ($type === 'flags') {
            foreach ($value as $k => $v) {
                if ($k === '_legacy') continue;
                if (is_array($v)) {
                    foreach ($v as $item) {
                        $t = kop_corrections_text($item);
                        if ($t !== '') $out['o:' . kop_corrections_fold($t)] = array($t, '');
                    }
                } elseif ($v === true || $v === 1 || $v === '1') {
                    $out['f:' . $k] = array(kop_corrections_flag_label((string) $k), '');
                }
            }
            return $out;
        }
        foreach ($value as $entry) {
            switch ($type) {
                case 'people':
                    $name = is_array($entry) ? kop_corrections_text($entry['name'] ?? '') : kop_corrections_text($entry);
                    if ($name === '') continue 2;
                    $role = is_array($entry) ? kop_corrections_text($entry['role'] ?? '') : '';
                    $out[kop_corrections_fold($name)] = array($name, $role);
                    break;
                case 'places':
                    $t = kop_corrections_address($entry);
                    if ($t === '') continue 2;
                    $years = '';
                    if (is_array($entry) && (!empty($entry['fromYear']) || !empty($entry['toYear']))) {
                        $years = trim((string) ($entry['fromYear'] ?? '') . '-' . (string) ($entry['toYear'] ?? ''), '-');
                    }
                    $out[kop_corrections_fold($t)] = array($t, $years);
                    break;
                case 'links':
                    $url = is_array($entry) ? (string) ($entry['url'] ?? '') : (string) $entry;
                    $key = strtolower(preg_replace('#^https?://(www\.)?#i', '', rtrim(trim($url), '/')));
                    if ($key === '') continue 2;
                    $label = is_array($entry) ? kop_corrections_text($entry['label'] ?? '') : '';
                    $out[$key] = array($label !== '' ? $label . ' (' . trim($url) . ')' : trim($url), '');
                    break;
                case 'funding':
                    if (!is_array($entry)) continue 2;
                    $t = trim(kop_corrections_text($entry['stream'] ?? '') . ': ' . kop_corrections_text($entry['detail'] ?? ''), ': ');
                    if ($t === '') continue 2;
                    $key = (string) ($entry['ref'] ?? '') !== '' ? 'r:' . $entry['ref'] : kop_corrections_fold($t);
                    $out[$key] = array($t, kop_corrections_text($entry['years'] ?? ''));
                    break;
                default:
                    $t = kop_corrections_text(is_array($entry) ? ($entry['url'] ?? ($entry['name'] ?? '')) : $entry);
                    if ($t === '') continue 2;
                    $out[kop_corrections_fold($t)] = array($t, '');
            }
        }
        return $out;
    }
}

if (!function_exists('kop_corrections_flag_label')) {
    /** hasEquineTherapy -> Equine therapy. */
    function kop_corrections_flag_label($key) {
        $key = preg_replace('/^has(?=[A-Z0-9])/', '', (string) $key);
        $words = trim(strtolower(preg_replace('/(?<=[a-z0-9])(?=[A-Z])|_+/', ' ', $key)));
        return $words === '' ? (string) $key : ucfirst($words);
    }
}

if (!function_exists('kop_corrections_scalar')) {
    function kop_corrections_scalar($doc, $path, $type) {
        if ($type === 'address') return kop_corrections_address(kop_corrections_get($doc, $path));
        if ($type === 'years') {
            $r = kop_corrections_get($doc, $path);
            if (!is_array($r)) return '';
            $min = $r['min'] ?? null;
            $max = $r['max'] ?? null;
            if ($min === null && $max === null) return '';
            return trim((string) $min . '-' . (string) $max, '-');
        }
        $v = kop_corrections_get($doc, $path);
        if (is_array($v)) {
            // operatingPeriod on a company block may be a string or {start, end}.
            $v = trim(implode('-', array_filter(array_map('kop_corrections_text', $v), 'strlen')));
        }
        $t = kop_corrections_text($v);
        return $t === 'Unknown' && $path === 'operatingPeriod.status' ? '' : $t;
    }
}

if (!function_exists('kop_corrections_diff')) {
    /**
     * What changed between two copies of one record: rows of {field, label,
     * kind (changed / removed / moved / added), before, after}. Added rows are
     * returned for the Undo check only; they are never stored.
     */
    function kop_corrections_diff(array $before, array $after, $kind = 'facility') {
        $specs = kop_corrections_specs($kind);
        $rows = array();
        $gone = array();   // group => fold => [path, text]
        $came = array();   // group => fold => [path, text]
        foreach ($specs as $path => $spec) {
            list($label, $type, $group) = $spec;
            if (in_array($type, array('scalar', 'address', 'years'), true)) {
                $a = kop_corrections_scalar($before, $path, $type);
                $b = kop_corrections_scalar($after, $path, $type);
                if (kop_corrections_fold($a) === kop_corrections_fold($b)) continue;
                if ($a === '') {
                    if ($group !== '') $came[$group][kop_corrections_fold($b)] = array($path, $b);
                    $rows[] = array('field' => $path, 'label' => $label, 'kind' => 'added', 'before' => '', 'after' => $b);
                    continue;
                }
                if ($b === '') {
                    if ($group !== '') $gone[$group][kop_corrections_fold($a)] = array($path, $a);
                    $rows[] = array('field' => $path, 'label' => $label, 'kind' => 'removed', 'before' => $a, 'after' => '');
                    continue;
                }
                // The old value may have moved to a list of the same group (a name filed as a past name).
                if ($group !== '') {
                    $gone[$group][kop_corrections_fold($a)] = array($path, $a, 'replaced');
                    $came[$group][kop_corrections_fold($b)] = array($path, $b, 'replaced');
                }
                $rows[] = array('field' => $path, 'label' => $label, 'kind' => 'changed', 'before' => $a, 'after' => $b);
                continue;
            }
            $a = kop_corrections_items(kop_corrections_get($before, $path), $type);
            $b = kop_corrections_items(kop_corrections_get($after, $path), $type);
            $person = function ($item) { return $item[0] . ($item[1] !== '' ? ' (' . $item[1] . ')' : ''); };
            $fuller = array();   // keys of $b that are a fuller form of an entry of $a
            foreach ($a as $key => $item) {
                // A staff entry that keeps every word of its name and role and only gains words ("Bobbi Trott
                // Christensen (Founder, President)" -> "Bobbi Christensen (formerly Bobbi Trott) (Former Co-founder,
                // Owner and President)") is new detail, not a correction: kept as an addition, never shown (owner 2026-12-30).
                if ($type === 'people') {
                    $wider = null;
                    if (isset($b[$key])) {
                        if (kop_corrections_fold($item[1]) !== kop_corrections_fold($b[$key][1]) && $item[1] !== ''
                            && kop_corrections_words_kept($item[1], $b[$key][1])) $wider = $key;
                    } else {
                        foreach ($b as $bk => $bi) {
                            if (isset($a[$bk]) || isset($fuller[$bk])) continue;
                            if (kop_corrections_words_kept($item[0], $bi[0]) && kop_corrections_words_kept($item[1], $bi[1])) { $wider = $bk; break; }
                        }
                    }
                    if ($wider !== null) {
                        $fuller[$wider] = true;
                        $rows[] = array('field' => $path, 'label' => $label, 'kind' => 'added', 'before' => $person($item), 'after' => $person($b[$wider]), 'key' => $wider);
                        continue;
                    }
                }
                if (!isset($b[$key])) {
                    if ($group !== '') $gone[$group][$key] = array($path, $item[0]);
                    $text = $item[0] . ($item[1] !== '' ? ' (' . $item[1] . ')' : '');
                    $rows[] = array('field' => $path, 'label' => $label, 'kind' => 'removed', 'before' => $text, 'after' => '', 'key' => $key);
                } elseif (kop_corrections_fold($item[1]) !== kop_corrections_fold($b[$key][1]) && $item[1] !== '') {
                    $rows[] = array('field' => $path, 'label' => $label, 'kind' => 'changed',
                        'before' => $item[0] . ' (' . $item[1] . ')',
                        'after' => $b[$key][0] . ($b[$key][1] !== '' ? ' (' . $b[$key][1] . ')' : ''));
                }
            }
            foreach ($b as $key => $item) {
                if (isset($a[$key]) || isset($fuller[$key])) continue;
                if ($group !== '') $came[$group][$key] = array($path, $item[0]);
                $rows[] = array('field' => $path, 'label' => $label, 'kind' => 'added', 'before' => '', 'after' => $item[0], 'key' => $key);
            }
        }

        // A value that left one field and arrived in another of its group moved.
        $labels = array();
        foreach ($specs as $path => $spec) $labels[$path] = $spec[0];
        $moved = array();   // path|fold of both ends
        foreach ($gone as $group => $items) {
            foreach ($items as $key => $from) {
                $fold = strpos($key, ':') === false ? $key : kop_corrections_fold($from[1]);
                $to = $came[$group][$key] ?? ($came[$group][$fold] ?? null);
                if ($to === null) {
                    foreach ($came[$group] ?? array() as $ck => $c) {
                        if (kop_corrections_fold($c[1]) === $fold) { $to = $c; break; }
                    }
                }
                if ($to === null || $to[0] === $from[0]) continue;
                $moved[$from[0] . '|' . $fold] = true;
                $moved[$to[0] . '|' . $fold] = true;
                // One end is a field whose value was replaced (Name A -> B, A kept as a past
                // name): the "changed" row already says it; the list entry is not repeated.
                if (!empty($from[2]) || !empty($to[2])) continue;
                $rows[] = array('field' => $from[0], 'label' => $labels[$from[0]], 'kind' => 'moved',
                    'before' => $from[1] . ' (' . $labels[$from[0]] . ')', 'after' => $to[1] . ' (' . $labels[$to[0]] . ')');
            }
        }
        if ($moved) {
            $rows = array_values(array_filter($rows, function ($r) use ($moved) {
                if ($r['kind'] === 'moved' || $r['kind'] === 'changed') return true;
                $v = $r['kind'] === 'removed' ? $r['before'] : $r['after'];
                $v = preg_replace('/ \([^()]*\)$/', '', $v);
                return !isset($moved[$r['field'] . '|' . kop_corrections_fold($v)]);
            }));
        }
        return $rows;
    }
}

/* ---- Writing the log ----------------------------------------------------------------- */

if (!function_exists('kop_corrections_record')) {
    /**
     * Log what a write changed on one record. $db: pdo and/or prefix as for
     * kop_facility_db_exec(). Returns the number of rows added (0 when the
     * table is missing or the write only added facts).
     */
    function kop_corrections_record(array $db, $kind, $record_id, $name, $before, $after) {
        if (!is_array($before) || !is_array($after) || (int) $record_id <= 0) return 0;
        if (!function_exists('kop_facility_db_exec')) return 0;
        $ctx = kop_corrections_context();
        if (empty($ctx['log'])) return 0;
        try {
            $rows = kop_corrections_diff($before, $after, $kind);
            if (!$rows) return 0;
            $table = kop_corrections_table($db);
            $now = gmdate('Y-m-d H:i:s');
            $since = gmdate('Y-m-d H:i:s', time() - KOP_CORRECTIONS_REVERSE_HOURS * 3600);
            static $pruned = false;
            if (!$pruned) {
                $pruned = true;
                kop_facility_db_exec("DELETE FROM $table WHERE change_kind = 'added' AND created_at < ?", array($since), $db);
            }
            $added = 0;
            foreach ($rows as $r) {
                // A change that takes back an earlier correction marks it undone.
                $open = kop_facility_db_rows(
                    "SELECT id, change_kind, before_value, after_value FROM $table
                     WHERE record_kind = ? AND record_id = ? AND field = ? AND undone_at IS NULL AND created_at >= ?
                     ORDER BY id DESC",
                    array($kind, (int) $record_id, $r['field'], $since), $db);
                $reversed = 0;
                foreach ($open as $o) {
                    if ($r['kind'] === 'added') {
                        $back = $o['change_kind'] === 'removed' && kop_corrections_fold($o['before_value']) === kop_corrections_fold($r['after']);
                    } elseif ($r['kind'] === 'removed' && $o['change_kind'] === 'added') {
                        $back = kop_corrections_fold($o['after_value']) === kop_corrections_fold($r['before']);
                    } else {
                        // A fuller staff entry is an 'added' row with a before value; putting the role back takes it back too.
                        $back = ($o['change_kind'] !== 'added' || (string) $o['before_value'] !== '')
                            && kop_corrections_fold($o['after_value']) === kop_corrections_fold($r['before'])
                            && kop_corrections_fold($o['before_value']) === kop_corrections_fold($r['after']);
                    }
                    if ($back) { $reversed = (int) $o['id']; break; }
                }
                if ($reversed) {
                    kop_facility_db_exec("UPDATE $table SET undone_at = ? WHERE id = ?", array($now, $reversed), $db);
                    continue;
                }
                kop_facility_db_exec(
                    "INSERT INTO $table (record_kind, record_id, record_name, field, field_label, change_kind, before_value, after_value,
                        source_label, source_url, via, batch, user_login, created_at, hidden, hidden_by, hidden_note)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, '', '')",
                    array($kind, (int) $record_id, mb_substr((string) $name, 0, 255), $r['field'], $r['label'], $r['kind'],
                        $r['before'], $r['after'], mb_substr((string) $ctx['source_label'], 0, 255), mb_substr((string) $ctx['source_url'], 0, 500),
                        mb_substr((string) $ctx['via'], 0, 40), mb_substr((string) $ctx['batch'], 0, 191), mb_substr((string) $ctx['user'], 0, 60), $now),
                    $db);
                if ($r['kind'] !== 'added') $added++;
            }
            if ($added) $GLOBALS['kop_corrections_dirty'] = true;
            return $added;
        } catch (Throwable $e) {
            if (function_exists('error_log')) error_log('kop_corrections_record: ' . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('kop_corrections_record_json')) {
    /** For raw writes: the row's json before and after (a company row holds {operator: ...}). */
    function kop_corrections_record_json(array $db, $kind, $record_id, $name, $before_json, $after_json) {
        $a = is_array($before_json) ? $before_json : json_decode((string) $before_json, true);
        $b = is_array($after_json) ? $after_json : json_decode((string) $after_json, true);
        if (!is_array($a) || !is_array($b)) return 0;
        if ($name === '' || $name === null) {
            $name = $kind === 'company' ? (string) ($b['operator']['name'] ?? '') : (string) ($b['identification']['name'] ?? '');
        }
        return kop_corrections_record($db, $kind, $record_id, $name, $a, $b);
    }
}

if (!function_exists('kop_corrections_note')) {
    /**
     * A correction that is not a field's value: two records found to be one
     * program (a merge). Carries the current context's via, source and batch.
     */
    function kop_corrections_note(array $db, $kind, $record_id, $name, $field, $label, $change_kind, $before, $after) {
        if (!function_exists('kop_facility_db_exec') || (int) $record_id <= 0) return 0;
        $ctx = kop_corrections_context();
        if (empty($ctx['log'])) return 0;
        $GLOBALS['kop_corrections_dirty'] = true;
        try {
            return (int) kop_facility_db_exec(
                'INSERT INTO ' . kop_corrections_table($db) . " (record_kind, record_id, record_name, field, field_label, change_kind,
                    before_value, after_value, source_label, source_url, via, batch, user_login, created_at, hidden, hidden_by, hidden_note)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, '', '')",
                array((string) $kind, (int) $record_id, mb_substr((string) $name, 0, 255), (string) $field, (string) $label, (string) $change_kind,
                    (string) $before, (string) $after, mb_substr((string) $ctx['source_label'], 0, 255), mb_substr((string) $ctx['source_url'], 0, 500),
                    mb_substr((string) $ctx['via'], 0, 40), mb_substr((string) $ctx['batch'], 0, 191), mb_substr((string) $ctx['user'], 0, 60), gmdate('Y-m-d H:i:s')),
                $db);
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('kop_corrections_undo_batch')) {
    /** An Undo of a whole batch (a suggestion, a data audit card): its corrections are taken back. */
    function kop_corrections_undo_batch(array $db, $batch) {
        if ((string) $batch === '' || !function_exists('kop_facility_db_exec')) return 0;
        $GLOBALS['kop_corrections_dirty'] = true;
        try {
            return (int) kop_facility_db_exec('UPDATE ' . kop_corrections_table($db) . ' SET undone_at = ? WHERE batch = ? AND undone_at IS NULL',
                array(gmdate('Y-m-d H:i:s'), (string) $batch), $db);
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('kop_corrections_with')) {
    /** Run $fn with a context pushed, popping it whatever happens. */
    function kop_corrections_with(array $ctx, callable $fn) {
        kop_corrections_context_push($ctx);
        try {
            return $fn();
        } finally {
            kop_corrections_context_pop();
        }
    }
}

/* ---- WordPress: the table --------------------------------------------------------------- */

if (function_exists('add_action')) {
    add_action('init', function () {
        if (get_option('kop_corrections_db') === KOP_CORRECTIONS_DB_VERSION) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = kop_corrections_table();
        dbDelta(kop_corrections_create_sql($table, $wpdb->get_charset_collate()));
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
            update_option('kop_corrections_db', KOP_CORRECTIONS_DB_VERSION, false);
        }
    }, 5);
}

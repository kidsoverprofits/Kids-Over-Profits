<?php
/**
 * Readers for the v2 facility model (docs/DATA-MODEL-MIGRATION.md, phase 4).
 *
 * Each public reader switches to v2 on its own, so a problem in one area can
 * be rolled back without touching the others:
 *
 *   location_pages     state and country hubs (kop/v1/state, kop/v1/country)
 *   program_index      the public directory feed (kop/v1/facilities)
 *   facility_profiles  templates/single-facility-profile.php
 *   search             search.php, the header quick search, Ajax Search Lite
 *   homepage_stats     "facilities tracked" counts and the recent-facilities widget
 *
 * An area reads v2 when it is listed in the kop_data_model_areas option, when
 * kop_data_model is 'v2' (everything), or when the request carries ?model=v2
 * (preview; used by scripts/snapshot-location-pages.js --model v2). Nothing
 * reads v2 until the tables exist. Areas are switched from
 * api/migrate-facility-model.php?action=cutover.
 *
 * The admin data form (get-master-data.php, save-master.php) edits the legacy
 * tables, and v2 is re-derived from them, until the write switch sends its
 * saves to v2 (inc/facility-v2-writer.php).
 */

if (!function_exists('kop_v2_areas')) {
    /** Area key => human label. */
    function kop_v2_areas() {
        return array(
            'location_pages'    => 'State and country pages',
            'program_index'     => 'Program index (directory)',
            'facility_profiles' => 'Facility profile pages',
            'search'            => 'Site search',
            'homepage_stats'    => 'Homepage counts and recent facilities',
        );
    }
}

if (!function_exists('kop_v2_tables_ready')) {
    function kop_v2_tables_ready() {
        static $ready = null;
        if ($ready !== null) return $ready;
        global $wpdb;
        if (!isset($wpdb)) return $ready = false;
        $ready = ($wpdb->get_var("SHOW TABLES LIKE 'facilities_v2'") === 'facilities_v2')
            && ((int)$wpdb->get_var("SELECT COUNT(*) FROM facilities_v2") > 0);
        return $ready;
    }
}

if (!function_exists('kop_v2_active')) {
    /** Should this area read the v2 model on this request? */
    function kop_v2_active($area) {
        $preview = isset($_GET['model']) && $_GET['model'] === 'v2';
        $all = function_exists('get_option') && get_option('kop_data_model') === 'v2';
        $areas = function_exists('get_option') ? (array)get_option('kop_data_model_areas', array()) : array();
        if (!$preview && !$all && !in_array($area, $areas, true)) return false;
        return kop_v2_tables_ready();
    }
}

if (function_exists('add_filter')) {
    // Preview: on a page opened with ?model=v2, the data requests its scripts
    // make (state/country hubs, program index) carry ?model=v2 too, so the
    // whole page previews the v2 model.
    add_filter('rest_url', function ($url, $path) {
        if (!isset($_GET['model']) || $_GET['model'] !== 'v2') return $url;
        if (!preg_match('#^/?kop/v1/(state|country|facilities)\b#', (string)$path)) return $url;
        return add_query_arg('model', 'v2', $url);
    }, 10, 2);
}

if (!function_exists('kop_v2_model_requested')) {
    /** Phase 3 name for the location pages switch. */
    function kop_v2_model_requested() {
        return kop_v2_active('location_pages');
    }
}

if (!function_exists('kop_v2_writes_on')) {
    /**
     * True once admin saves write the v2 tables (the write switch in
     * inc/facility-v2-writer.php). From then on facilities_master is frozen,
     * so the readers that still scan it for names, ids and values - the data
     * form's search and autocomplete, the pickers, the news and lawsuit
     * linkers, the state page's inspection placement - read v2 instead.
     *
     * This is the $wpdb-side check; code with a PDO handle calls
     * kop_v2_writes_active().
     */
    function kop_v2_writes_on() {
        static $on = null;
        if ($on !== null) return $on;
        global $wpdb;
        if (!isset($wpdb)) return $on = false;
        $table = $wpdb->prefix . 'kop_migration_state';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) return $on = false;
        $value = $wpdb->get_var($wpdb->prepare("SELECT state_value FROM {$table} WHERE state_key = %s", 'writes'));
        $state = json_decode((string)$value, true);
        return $on = (is_array($state) && ($state['mode'] ?? '') === 'v2');
    }
}

if (!function_exists('kop_v2_legacy_shaped_rows')) {
    /**
     * Every operator project and every facility as the row shape the legacy
     * scanners expect, with `payload` already decoded:
     *
     *   operator  {name, category, data: {operator, facilities[]}}
     *   facility  {__facility_ref, name, displayName, city, state, data: {facility}}
     *
     * Built once per request. This is what lets the search, autocomplete and
     * value collectors keep their matching logic unchanged after the switch.
     *
     * @return array list of {unique_name, payload}
     */
    function kop_v2_legacy_shaped_rows() {
        static $rows = null;
        if ($rows !== null) return $rows;
        global $wpdb;
        $rows = array();
        if (!kop_v2_tables_ready()) return $rows;

        $facilities = array();
        foreach ((array)$wpdb->get_results("SELECT id, unique_name, json_data FROM facilities_v2 ORDER BY id", ARRAY_A) as $row) {
            $doc = kop_v2_decode($row['json_data']);
            if ($doc === null) continue;
            $facilities[(int)$row['id']] = array('unique_name' => (string)$row['unique_name'], 'doc' => $doc);
        }

        $by_operator = array();
        foreach ((array)$wpdb->get_results("SELECT operator_id, facility_id FROM {$wpdb->prefix}kop_operator_facilities ORDER BY operator_id, sort_order, facility_id", ARRAY_A) as $r) {
            $fid = (int)$r['facility_id'];
            if (isset($facilities[$fid])) $by_operator[(int)$r['operator_id']][] = kop_facility_to_legacy($facilities[$fid]['doc']);
        }
        foreach ((array)$wpdb->get_results("SELECT id, unique_name, name, json_data FROM {$wpdb->prefix}kop_operators ORDER BY id", ARRAY_A) as $op) {
            $stored = json_decode((string)$op['json_data'], true);
            $blocks = (is_array($stored) && isset($stored['legacy_blocks']) && is_array($stored['legacy_blocks'])) ? $stored['legacy_blocks'] : array();
            $data = array();
            foreach ($blocks as $k => $v) {
                if (!in_array($k, array('name', 'category', 'timestamp', 'currentFacilityIndex', '__facility_ref'), true)) $data[$k] = $v;
            }
            $data['operator'] = (is_array($stored) && isset($stored['operator']) && is_array($stored['operator'])) ? $stored['operator'] : array();
            $data['facilities'] = $by_operator[(int)$op['id']] ?? array();
            $rows[] = array(
                'unique_name' => (string)$op['unique_name'],
                'payload' => array('name' => (string)$op['unique_name'], 'category' => 'companies', 'data' => $data),
            );
        }

        // The legacy rows carried the state as its full name ("UTAH"), and a
        // search for a state name matched on it; the document stores the code.
        $state_names = kop_state_abbrev_to_name();
        foreach ($facilities as $entry) {
            $doc = $entry['doc'];
            $code = (string)($doc['location']['state'] ?? '');
            $place = $code !== '' && isset($state_names[$code])
                ? mb_strtoupper($state_names[$code])
                : mb_strtoupper((string)($doc['location']['country'] ?? ''));
            $facility = kop_facility_to_legacy($doc);
            $data = array('facility' => $facility);
            // Curated matchAliases sat beside the facility on a legacy row, and
            // that is where the name resolvers look for them.
            if (!empty($facility['matchAliases'])) $data['matchAliases'] = $facility['matchAliases'];
            $rows[] = array(
                'unique_name' => $entry['unique_name'],
                'payload' => array(
                    '__facility_ref' => true,
                    'name' => $entry['unique_name'],
                    'displayName' => (string)$doc['identification']['name'],
                    'city' => (string)$doc['location']['city'],
                    'state' => $place,
                    'data' => $data,
                ),
            );
        }

        return $rows;
    }
}

if (!function_exists('kop_v2_name_id_map')) {
    /**
     * Facility and operator names to row ids, for the tables that link by id
     * (news_facility_links, lawsuit_facility_links). Keyed by the lowercase
     * name and by kop_normalize_facility_name(), like the legacy map built
     * from facilities_master.unique_name, and additionally by each facility's
     * own name so a renamed facility still resolves.
     *
     * @return array<string,int>
     */
    function kop_v2_name_id_map() {
        static $map = null;
        if ($map !== null) return $map;
        global $wpdb;
        $map = array();
        if (!kop_v2_tables_ready()) return $map;

        $add = function ($name, $id, $normalized) use (&$map) {
            $name = trim((string)$name);
            if ($name === '' || $id <= 0) return;
            $key = $normalized ? kop_normalize_facility_name($name) : strtolower($name);
            if ($key !== '' && !isset($map[$key])) $map[$key] = $id;
        };

        // The legacy map took whichever row the name index happened to return
        // first, so its tie-breaks were incidental. The rule here is stated:
        // an exact name beats a normalized one ("Three Points Center" is the
        // facility of that name, not "Three Points Center, LLC"), a row name
        // beats a display name, and a facility beats an operator of the same
        // name. Within a pass the lowest id wins.
        $by_id = function ($a, $b) { return (int)$a['id'] <=> (int)$b['id']; };
        $facilities = (array)$wpdb->get_results("SELECT id, unique_name, name FROM facilities_v2 ORDER BY id", ARRAY_A);
        $operators = (array)$wpdb->get_results("SELECT id, unique_name, name FROM {$wpdb->prefix}kop_operators ORDER BY id", ARRAY_A);
        usort($facilities, $by_id);
        usort($operators, $by_id);
        foreach (array('unique_name', 'name') as $field) {
            foreach (array(false, true) as $normalized) {
                foreach (array($facilities, $operators) as $set) {
                    foreach ($set as $row) {
                        $add($row[$field], (int)$row['id'], $normalized);
                    }
                }
            }
        }
        return $map;
    }
}

if (!function_exists('kop_v2_facility_state_map')) {
    /**
     * Normalized facility name => the state codes facilities of that name are
     * in. Replaces the scan of every nested facility in facilities_master that
     * decides which state page an inspection row belongs on.
     *
     * Only each facility's own state counts, as in the legacy map: a former or
     * additional location is not where the facility is inspected, and counting
     * it would make the name ambiguous and stop the row being placed at all.
     *
     * @return array<string,string[]>
     */
    function kop_v2_facility_state_map() {
        static $map = null;
        if ($map !== null) return $map;
        global $wpdb;
        $map = array();
        if (!kop_v2_tables_ready()) return $map;

        $sets = array();
        $rows = $wpdb->get_results("SELECT name, state FROM facilities_v2 WHERE state IS NOT NULL AND state <> ''", ARRAY_A);
        foreach ((array)$rows as $row) {
            $key = kop_normalize_facility_name($row['name'] ?? '');
            if ($key === '') continue;
            $sets[$key][strtoupper($row['state'])] = true;
        }
        foreach ($sets as $key => $set) $map[$key] = array_keys($set);
        return $map;
    }
}

if (!function_exists('kop_v2_decode')) {
    /** A stored v2 document, or null. */
    function kop_v2_decode($json) {
        $doc = json_decode((string)$json, true);
        return (is_array($doc) && isset($doc['location'], $doc['identification'])) ? $doc : null;
    }
}

// ---------------------------------------------------------------------------
// location_pages
// ---------------------------------------------------------------------------

if (!function_exists('kop_v2_collect_programs')) {
    /**
     * Program records for one state or country page from the v2 tables.
     * One record per facility id: no name-based merging.
     *
     * @param string $page_name 'Utah' or 'Mexico'
     * @param string $kind      'state' or 'country'
     */
    function kop_v2_collect_programs($page_name, $kind) {
        global $wpdb;
        $locations = $wpdb->prefix . 'kop_facility_locations';

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT f.id, f.unique_name, f.json_data, f.updated_at
               FROM facilities_v2 f
              WHERE f.id IN (SELECT l.facility_id FROM {$locations} l WHERE l.location_key = %s)
              ORDER BY f.id",
            mb_strtoupper($page_name)
        ), ARRAY_A);
        if (!is_array($rows) || !$rows) return array();

        $operators = kop_v2_operators_for_facilities(array_map('intval', wp_list_pluck($rows, 'id')));

        $programs = array();
        foreach ($rows as $row) {
            $doc = kop_v2_decode($row['json_data']);
            if ($doc === null) continue;
            $legacy = kop_facility_to_legacy($doc);
            $data = array('facilities' => array($legacy));
            $fid = (int)$row['id'];
            if (isset($operators[$fid])) {
                $data['operator'] = $operators[$fid]['operator'];
                // Only past links: the card names the latest company the page does (kop_state_build_program_record()).
                if ($operators[$fid]['relationship'] === 'past' && function_exists('kop_facility_pages_latest_operator')) {
                    $data['operator_latest'] = kop_facility_pages_latest_operator($fid, is_array($doc['identification'] ?? null) ? $doc['identification'] : array());
                }
            }

            $meta = array('master_id' => $fid, 'facility_count' => 1, 'updated_at' => (string)$row['updated_at']);
            if ($kind === 'country') {
                $meta['default_country'] = $page_name;
                $built = kop_state_build_program_record($row['unique_name'], $legacy, $data, '', $meta);
            } else {
                $built = kop_state_build_program_record($row['unique_name'], $legacy, $data, $page_name, $meta);
            }
            if ($built !== null) {
                $program = $built['program'];
                // The generated facility page, when the record has one (inc/facility-pages.php).
                $program['profile_url'] = function_exists('kop_facility_page_url') ? kop_facility_page_url($fid) : '';
                $programs[] = $program;
            }
        }

        usort($programs, static function ($a, $b) {
            return strnatcasecmp($a['facility_name'] ?: $a['project_name'], $b['facility_name'] ?: $b['project_name']);
        });
        return $programs;
    }
}

if (!function_exists('kop_v2_operators_for_facilities')) {
    /**
     * First operator of each facility: facility id => {id, name, operator, relationship}.
     * A 'current' link comes before a 'past' one, so relationship 'past' means
     * every company the facility is linked to ran it in the past.
     *
     * @param int[] $ids
     */
    function kop_v2_operators_for_facilities(array $ids) {
        global $wpdb;
        $out = array();
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) return $out;
        $rows = $wpdb->get_results(
            "SELECT ofc.facility_id, ofc.relationship, o.id, o.name, o.json_data
               FROM {$wpdb->prefix}kop_operator_facilities ofc
               JOIN {$wpdb->prefix}kop_operators o ON o.id = ofc.operator_id
              WHERE ofc.facility_id IN (" . implode(',', $ids) . ")
              ORDER BY CASE WHEN ofc.relationship = 'past' THEN 1 ELSE 0 END, ofc.sort_order, o.id",
            ARRAY_A
        );
        foreach ((array)$rows as $r) {
            $fid = (int)$r['facility_id'];
            if (isset($out[$fid])) continue;
            $decoded = json_decode($r['json_data'], true);
            $out[$fid] = array(
                'id'       => (int)$r['id'],
                'name'     => (string)$r['name'],
                'operator' => (is_array($decoded) && isset($decoded['operator']) && is_array($decoded['operator'])) ? $decoded['operator'] : array(),
                'relationship' => (string)$r['relationship'] === 'past' ? 'past' : 'current',
            );
        }
        return $out;
    }
}

// ---------------------------------------------------------------------------
// program_index
// ---------------------------------------------------------------------------

if (!function_exists('kop_v2_get_facilities_projects')) {
    /**
     * The kop/v1/facilities payload built from v2, in the legacy shape the
     * directory scripts read: {source, projects: {unique_name: project}}.
     *
     * - One project per operator (kop_operators), its facilities from
     *   kop_operator_facilities, each the legacy projection with facility_id.
     * - One project per location key (the state/country aggregates), from
     *   kop_facility_locations.
     * - Referrers and transporters are out of scope and still come from their
     *   legacy tables.
     * News, lawsuits, memorials and inspection stats are attached by the same
     * functions as before; ids are unchanged by the migration.
     */
    function kop_v2_get_facilities_projects() {
        global $wpdb;

        $legacy = kop_get_facilities_projects_from_database(array('referrers_master', 'transporters_master'), false);
        $projects = (is_array($legacy) && isset($legacy['projects'])) ? $legacy['projects'] : array();

        // Every facility once, projected to the legacy nested shape.
        $facilities = array();
        // Renamed records' names, to list each under the name it had while a
        // company ran it (kop_facility_eras_name_under()).
        $eras = function_exists('kop_facility_eras_name_under');
        $era_map = $eras ? kop_facility_eras_map() : array('facility' => array());
        $era_docs = array();
        $has_pages = function_exists('kop_facility_page_url');
        foreach ((array)$wpdb->get_results("SELECT id, json_data FROM facilities_v2", ARRAY_A) as $row) {
            $doc = kop_v2_decode($row['json_data']);
            if ($doc === null) continue;
            if ($eras && (isset($era_map['facility'][(int)$row['id']]) || !empty($doc['legacy']['mergedFacilities'])
                || !empty($doc['identification']['pastNames']) || !empty($doc['identification']['otherNames']))) {
                $era_docs[(int)$row['id']] = array(
                    'facility_id'     => (int)$row['id'],
                    'identification'  => $doc['identification'],
                    'operatingPeriod' => $doc['operatingPeriod'] ?? array(),
                    'legacy'          => array('mergedFacilities' => $doc['legacy']['mergedFacilities'] ?? array()),
                );
            }
            $facilities[(int)$row['id']] = kop_facility_to_legacy($doc);
            if ($has_pages) {
                // Link to the generated facility page for the directory cards.
                $page_url = kop_facility_page_url((int)$row['id']);
                if ($page_url !== '') $facilities[(int)$row['id']]['profile_url'] = $page_url;
            }
        }

        $operator_rows = (array)$wpdb->get_results("SELECT id, unique_name, name, json_data, document_folder_id, updated_at FROM {$wpdb->prefix}kop_operators ORDER BY id", ARRAY_A);
        $operator_names = array();
        // Names set by hand to the company that ran them (inc/name-eras.php), read before the guesses.
        $set_eras = function_exists('kop_name_eras_all') ? kop_name_eras_all() : array();
        foreach ($set_eras as $fid => $unused) {
            if (isset($facilities[$fid])) $facilities[$fid]['nameEras'] = kop_name_eras_feed($fid);
        }
        if ($era_docs || $set_eras) {
            foreach ($operator_rows as $op) {
                $stored = json_decode($op['json_data'], true);
                $o = (is_array($stored) && isset($stored['operator']) && is_array($stored['operator'])) ? $stored['operator'] : array();
                $names = array((string)$op['name'], (string)$op['unique_name'], (string)($o['name'] ?? ''));
                foreach (array('otherNames', 'pastNames') as $field) {
                    foreach ((array)($o[$field] ?? array()) as $n) if (is_string($n)) $names[] = $n;
                }
                $operator_names[(int)$op['id']] = $names;
            }
        }

        $by_operator = array();
        $links = (array)$wpdb->get_results("SELECT operator_id, facility_id, relationship FROM {$wpdb->prefix}kop_operator_facilities ORDER BY operator_id, sort_order, facility_id", ARRAY_A);
        // Each company's names then, settled within its list (two programs never share one).
        $then_by = array();
        foreach ($links as $r) {
            $fid = (int)$r['facility_id'];
            if (!isset($facilities[$fid], $operator_names[(int)$r['operator_id']])) continue;
            $set = isset($set_eras[$fid]) ? kop_name_eras_name_under($fid, (int)$r['operator_id'], $operator_names[(int)$r['operator_id']]) : null;
            if ($set !== null) {
                // Its own name under that company: listed as it is.
                $own = (string)($facilities[$fid]['identification']['name'] ?? ($facilities[$fid]['name'] ?? ''));
                $then_by[(int)$r['operator_id']][$fid] = kop_name_eras_key($set['name']) === kop_name_eras_key($own) ? null : $set;
                continue;
            }
            if (!isset($era_docs[$fid])) continue;
            $then_by[(int)$r['operator_id']][$fid] = kop_facility_eras_name_under($fid, $era_docs[$fid], $operator_names[(int)$r['operator_id']], (string)$r['relationship']);
        }
        foreach ($then_by as $oid => $list) $then_by[$oid] = kop_facility_eras_name_under_settle($list);
        foreach ($links as $r) {
            $fid = (int)$r['facility_id'];
            if (!isset($facilities[$fid])) continue;
            $copy = $facilities[$fid];
            if (isset($then_by[(int)$r['operator_id']][$fid])) {
                $then = $then_by[(int)$r['operator_id']][$fid];
                if ($then !== null) {
                    // The card heads with the name then and says what it is called now.
                    $copy['nameUnderOperator'] = $then['name'];
                    if ($then['years'] !== '') $copy['nameUnderOperatorYears'] = $then['years'];
                    // Its other names under the same company (a program often had several).
                    if (!empty($then['also'])) $copy['nameUnderOperatorAlso'] = array_values($then['also']);
                }
            }
            $by_operator[(int)$r['operator_id']][] = $copy;
        }

        $wrapper_keys = array('name', 'category', 'timestamp', 'currentFacilityIndex', '__facility_ref');
        foreach ($operator_rows as $op) {
            $stored = json_decode($op['json_data'], true);
            $blocks = (is_array($stored) && isset($stored['legacy_blocks']) && is_array($stored['legacy_blocks'])) ? $stored['legacy_blocks'] : array();
            $data = array();
            foreach ($blocks as $k => $v) {
                if (!in_array($k, $wrapper_keys, true)) $data[$k] = $v;
            }
            $data['operator'] = (is_array($stored) && isset($stored['operator']) && is_array($stored['operator'])) ? $stored['operator'] : array();
            if ($op['document_folder_id'] !== null) $data['documentFolderId'] = (int)$op['document_folder_id'];
            $data['facilities'] = $by_operator[(int)$op['id']] ?? array();

            $projects[$op['unique_name']] = array(
                'id'                   => (int)$op['id'],
                'source_table'         => 'facilities_master',
                'name'                 => isset($blocks['name']) && is_string($blocks['name']) ? $blocks['name'] : $op['unique_name'],
                'label'                => $op['unique_name'],
                'data'                 => $data,
                'category'             => isset($blocks['category']) && is_string($blocks['category']) ? $blocks['category'] : 'companies',
                'timestamp'            => isset($blocks['timestamp']) && is_string($blocks['timestamp']) ? $blocks['timestamp'] : (string)$op['updated_at'],
                'currentFacilityIndex' => isset($blocks['currentFacilityIndex']) ? (int)$blocks['currentFacilityIndex'] : 0,
            );
            // The company's own page, linked from its directory card (Claude note #2).
            if (function_exists('kop_operator_page_url')) {
                $op_url = kop_operator_page_url((int)$op['id']);
                if ($op_url !== '') $projects[$op['unique_name']]['profile_url'] = $op_url;
            }
        }

        $by_location = array();
        foreach ((array)$wpdb->get_results("SELECT location_key, facility_id FROM {$wpdb->prefix}kop_facility_locations WHERE role <> 'unknown' ORDER BY location_key, facility_id", ARRAY_A) as $r) {
            if (isset($facilities[(int)$r['facility_id']])) {
                $by_location[$r['location_key']][(int)$r['facility_id']] = $facilities[(int)$r['facility_id']];
            }
        }
        foreach ($by_location as $key => $list) {
            $projects[$key] = array(
                'id'                   => null,
                'source_table'         => 'locations_master',
                'name'                 => $key,
                'label'                => $key,
                'data'                 => array('facilities' => array_values($list)),
                'category'             => 'locations',
                'timestamp'            => current_time('mysql'),
                'currentFacilityIndex' => 0,
            );
        }

        kop_attach_linked_news_to_projects($wpdb, $projects);
        kop_attach_linked_lawsuits_to_projects($wpdb, $projects);
        kop_attach_memorials_to_projects($wpdb, $projects);
        kop_attach_inspection_stats_to_projects($wpdb, $projects);
        kop_attach_research_to_projects($projects);

        return array('source' => 'database-v2', 'projects' => $projects);
    }
}

if (!function_exists('kop_attach_research_to_projects')) {
    /**
     * Research & Reports documents tagged with a facility or parent company
     * (inc/research-library.php), attached as research[]: to each nested
     * facility by its facilities_v2 id, and to each operator project by its
     * kop_operators id. The same items the facility and operator pages list
     * (kop_facility_pages_research_item), newest first, read with one meta
     * query for the whole feed.
     */
    function kop_attach_research_to_projects(array &$projects) {
        global $wpdb;
        if (!defined('KOP_RESEARCH_FACILITY_META') || !defined('KOP_RESEARCH_OPERATOR_META')
            || !function_exists('kop_facility_pages_research_item')) {
            return;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT pm.post_id, pm.meta_key, pm.meta_value
               FROM {$wpdb->postmeta} pm
               JOIN {$wpdb->posts} p ON p.ID = pm.post_id
              WHERE pm.meta_key IN (%s, %s)
                AND p.post_type = 'attachment' AND p.post_status = 'inherit'
              ORDER BY p.post_date DESC, p.ID DESC",
            KOP_RESEARCH_FACILITY_META,
            KOP_RESEARCH_OPERATOR_META
        ), ARRAY_A);
        if (!$rows) return;

        $by_facility = array();
        $by_operator = array();
        $post_ids = array();
        foreach ($rows as $r) {
            $pid = (int) $r['post_id'];
            $id  = (int) $r['meta_value'];
            if ($pid <= 0 || $id <= 0) continue;
            $post_ids[$pid] = true;
            if ($r['meta_key'] === KOP_RESEARCH_FACILITY_META) {
                $by_facility[$id][$pid] = true;
            } else {
                $by_operator[$id][$pid] = true;
            }
        }
        if (!$post_ids) return;

        // Load the posts and their meta in two queries, not one per document.
        $post_ids = array_keys($post_ids);
        _prime_post_caches($post_ids, false, true);
        $library_url = kop_facility_pages_research_library_url();
        $item = static function ($pid, $facility_id) use ($library_url) {
            $post = get_post($pid);
            return $post ? kop_facility_pages_research_item($post, $facility_id, $library_url) : null;
        };
        $items_for = static function (array $pids, $facility_id) use ($item) {
            $out = array();
            foreach (array_slice(array_keys($pids), 0, 20) as $pid) {
                $one = $item($pid, $facility_id);
                if ($one !== null) $out[] = $one;
            }
            return $out;
        };

        foreach ($projects as &$project) {
            if (($project['source_table'] ?? '') === 'facilities_master' && !empty($project['id'])
                && isset($by_operator[(int) $project['id']])) {
                $project['research'] = $items_for($by_operator[(int) $project['id']], 0);
            }
            if (!isset($project['data']['facilities']) || !is_array($project['data']['facilities'])) continue;
            foreach ($project['data']['facilities'] as $i => $nested) {
                $fid = is_array($nested) && !empty($nested['facility_id']) ? (int) $nested['facility_id'] : 0;
                if ($fid > 0 && isset($by_facility[$fid])) {
                    $project['data']['facilities'][$i]['research'] = $items_for($by_facility[$fid], $fid);
                }
            }
        }
        unset($project);
    }
}

// ---------------------------------------------------------------------------
// facility_profiles
// ---------------------------------------------------------------------------

if (!function_exists('kop_v2_profile_record')) {
    /**
     * The record a facility profile page shows, by unique_name.
     *
     * @return array|null {id, facility (legacy projection)}
     */
    function kop_v2_profile_record(PDO $pdo, $unique_name) {
        $stmt = $pdo->prepare('SELECT id, json_data FROM facilities_v2 WHERE unique_name = ? LIMIT 1');
        $stmt->execute(array($unique_name));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $doc = kop_v2_decode($row['json_data']);
        if ($doc === null) return null;
        return array('id' => (int)$row['id'], 'facility' => kop_facility_to_legacy($doc));
    }
}

// ---------------------------------------------------------------------------
// search
// ---------------------------------------------------------------------------

if (!function_exists('kop_v2_place_page_url')) {
    /** Permalink of the published state or country hub page for a place, or ''. */
    function kop_v2_place_page_url($state_code, $country) {
        static $cache = array();
        $slug = '';
        if ($state_code && function_exists('kop_state_slug') && function_exists('kop_state_canonical_name')) {
            $slug = kop_state_slug(kop_state_canonical_name($state_code));
        } elseif ($country && $country !== 'United States' && function_exists('kop_country_slug')) {
            $slug = kop_country_slug($country);
        }
        if ($slug === '') return '';
        if (!array_key_exists($slug, $cache)) {
            $page = get_page_by_path($slug);
            $cache[$slug] = ($page && $page->post_status === 'publish') ? get_permalink($page) : '';
        }
        return $cache[$slug];
    }
}

if (!function_exists('kop_v2_search_name_list')) {
    /**
     * A names field (identification.pastNames / otherNames) as a flat list of
     * display strings. Defers to kop_facility_pages_text_items() when it is
     * already loaded (handles the object-shaped entries that function also
     * covers); falls back to a plain-string reader so this file does not
     * depend on inc/facility-pages.php's load order.
     */
    function kop_v2_search_name_list($value) {
        if (function_exists('kop_facility_pages_text_items')) {
            return kop_facility_pages_text_items($value);
        }
        $out = array();
        if (is_string($value)) {
            if (trim($value) !== '') $out[] = trim($value);
            return $out;
        }
        if (!is_array($value)) return $out;
        foreach ($value as $item) {
            if (is_string($item) || is_numeric($item)) {
                $t = trim((string)$item);
                if ($t !== '') $out[] = $t;
            }
        }
        return $out;
    }
}

if (!function_exists('kop_facility_popular_names')) {
    /**
     * id => popular name (identification.popularName) for every facility
     * that has one picked: few records, so one small query, kept for the
     * request and in a transient keyed by facilities_v2's row count and last
     * update. For lists that read only the name column.
     */
    function kop_facility_popular_names() {
        global $wpdb;
        static $map = null;
        if ($map !== null) return $map;
        $fp = $wpdb->get_row("SELECT COUNT(*), MAX(id), MAX(updated_at) FROM facilities_v2", ARRAY_N);
        $key = 'kop_fac_popular_' . md5(implode('|', (array) $fp));
        $cached = function_exists('get_transient') ? get_transient($key) : false;
        if (is_array($cached)) return $map = $cached;
        $map = array();
        $rows = $wpdb->get_results(
            "SELECT id, json_data FROM facilities_v2
              WHERE json_data LIKE '%popularName%'",
            ARRAY_A
        );
        foreach ((array) $rows as $r) {
            $doc = kop_v2_decode($r['json_data']);
            $p = is_array($doc) ? trim((string) ($doc['identification']['popularName'] ?? '')) : '';
            if ($p !== '') $map[(int) $r['id']] = $p;
        }
        if (function_exists('set_transient')) set_transient($key, $map, DAY_IN_SECONDS);
        return $map;
    }
}

if (!function_exists('kop_facility_shown_name')) {
    /** The name facility $id is shown under: its popular name, else $name (its name column). */
    function kop_facility_shown_name($id, $name) {
        $map = kop_facility_popular_names();
        return isset($map[(int) $id]) ? $map[(int) $id] : (string) $name;
    }
}

if (!function_exists('kop_v2_alias_index')) {
    /**
     * Every alternate name on file, for search: {facilities: [[id, alias,
     * kind]], operators: [[id, alias, kind]]}, kind being 'past'
     * (identification.pastNames; an operator's pastNames/previousNames),
     * 'other' (otherNames) or 'current' (identification.currentName: the
     * record carries the old name, this is what it is called now). One pass
     * over facilities_v2 and kop_operators, kept in a transient keyed by both
     * tables' row count and last update, so an edited name is searchable on
     * the next request. A facility also takes the names the network map's
     * rename lines join to it that have no record of their own (earlier ones
     * 'past', later ones 'current'; inc/facility-eras.php), so the key also
     * follows the map's build and Map Renames' decisions.
     */
    function kop_v2_alias_index() {
        global $wpdb;
        static $index = null;
        if ($index !== null) return $index;
        $ops_table = $wpdb->prefix . 'kop_operators';
        $fp_f = $wpdb->get_row("SELECT COUNT(*), MAX(id), MAX(updated_at) FROM facilities_v2", ARRAY_N);
        $fp_o = $wpdb->get_row("SELECT COUNT(*), MAX(id), MAX(updated_at) FROM {$ops_table}", ARRAY_N);
        $fp_map = (function_exists('kop_network_map_cache_key') ? kop_network_map_cache_key() : '')
            . (function_exists('kop_network_renames_decisions') ? md5(serialize(kop_network_renames_decisions())) : '');
        $cache_key = 'kop_v2_alias_idx_' . md5(implode('|', (array)$fp_f) . '#' . implode('|', (array)$fp_o) . '#' . $fp_map);
        $cached = get_transient($cache_key);
        if (is_array($cached) && isset($cached['facilities'], $cached['operators'])) {
            return $index = $cached;
        }

        $collect = function ($id, $name, $fields, $current) {
            $out = array();
            $seen = array(mb_strtolower(trim((string)$name)) => true);
            foreach ($fields as $kind => $names) {
                foreach ($names as $alias) {
                    $k = mb_strtolower($alias);
                    if (isset($seen[$k])) continue;
                    $seen[$k] = true;
                    $out[] = array($id, $alias, $kind);
                }
            }
            if (is_string($current) && trim($current) !== '' && !isset($seen[mb_strtolower(trim($current))])) {
                $out[] = array($id, trim($current), 'current');
            }
            return $out;
        };

        $index = array('facilities' => array(), 'operators' => array());
        $rows = $wpdb->get_results(
            "SELECT id, name, json_data FROM facilities_v2
              WHERE json_data LIKE '%pastNames%' OR json_data LIKE '%otherNames%' OR json_data LIKE '%currentName%'",
            ARRAY_A
        );
        $map_names = array();
        if (function_exists('kop_facility_eras_map') && function_exists('kop_facility_eras_map_names')) {
            foreach (array_keys(kop_facility_eras_map()['facility']) as $fid) {
                foreach (kop_facility_eras_map_names($fid) as $m) {
                    if (!$m['facility_id']) $map_names[(int)$fid][$m['relation'] === 'earlier' ? 'past' : 'current'][] = $m['name'];
                }
            }
            if ($map_names) {
                $ids = implode(',', array_map('intval', array_keys($map_names)));
                $rows = array_merge((array)$rows, (array)$wpdb->get_results("SELECT id, name, json_data FROM facilities_v2 WHERE id IN ({$ids})", ARRAY_A));
            }
        }
        $done = array();
        foreach ((array)$rows as $r) {
            if (isset($done[(int)$r['id']])) continue;
            $done[(int)$r['id']] = true;
            $doc = kop_v2_decode($r['json_data']);
            if (!$doc) continue;
            $ident = isset($doc['identification']) && is_array($doc['identification']) ? $doc['identification'] : array();
            $from_map = $map_names[(int)$r['id']] ?? array();
            foreach ($collect((int)$r['id'], $r['name'], array(
                'past'  => array_merge(kop_v2_search_name_list($ident['pastNames'] ?? null), $from_map['past'] ?? array()),
                'other' => kop_v2_search_name_list($ident['otherNames'] ?? null),
                // Later names the map knows and the record does not ("Now known as").
                'current' => $from_map['current'] ?? array(),
            ), $ident['currentName'] ?? null) as $hit) {
                $index['facilities'][] = $hit;
            }
        }
        $rows = $wpdb->get_results(
            "SELECT id, name, json_data FROM {$ops_table}
              WHERE json_data LIKE '%Names%' OR json_data LIKE '%aliases%' OR json_data LIKE '%currentName%'",
            ARRAY_A
        );
        foreach ((array)$rows as $r) {
            $stored = json_decode((string)$r['json_data'], true);
            $op = (is_array($stored) && isset($stored['operator']) && is_array($stored['operator'])) ? $stored['operator'] : array();
            foreach ($collect((int)$r['id'], $r['name'], array(
                'past'  => array_merge(
                    kop_v2_search_name_list($op['pastNames'] ?? null),
                    kop_v2_search_name_list($op['previousNames'] ?? null),
                    kop_v2_search_name_list($op['formerNames'] ?? null)
                ),
                'other' => array_merge(
                    kop_v2_search_name_list($op['otherNames'] ?? null),
                    kop_v2_search_name_list($op['aliases'] ?? null)
                ),
            ), $op['currentName'] ?? null) as $hit) {
                $index['operators'][] = $hit;
            }
        }
        set_transient($cache_key, $index, DAY_IN_SECONDS);
        return $index;
    }
}

if (!function_exists('kop_v2_alias_match_ids')) {
    /**
     * id => "Formerly X" (kop_alias_label()) for every record with an
     * alternate name containing $phrase. $kind: 'facilities' or 'operators'.
     * For list filters, so a renamed record is found by its old name too.
     */
    function kop_v2_alias_match_ids($kind, $phrase) {
        $phrase = trim((string)$phrase);
        $out = array();
        if ($phrase === '') return $out;
        foreach (kop_v2_alias_index()[$kind] ?? array() as $a) {
            if (!isset($out[$a[0]]) && mb_stripos($a[1], $phrase) !== false) {
                $out[$a[0]] = kop_alias_label($a[2], $a[1]);
            }
        }
        return $out;
    }
}

if (!function_exists('kop_v2_alias_hint_for')) {
    /**
     * "Formerly X" / "Also known as X" / "Now known as X" when $phrase matches
     * one of a record's alternate names but not $own_name, '' otherwise.
     * $kind: 'facilities' or 'operators' (kop_v2_alias_index() keys). For
     * search boxes that find records their own way and still say why a
     * differently-named record is listed.
     */
    function kop_v2_alias_hint_for($kind, $id, $phrase, $own_name = '') {
        $phrase = trim((string)$phrase);
        if (mb_strlen($phrase) < 3) return '';
        if ($own_name !== '' && kop_v2_search_score($own_name, $phrase) !== null) return '';
        $index = kop_v2_alias_index();
        $best = null;
        foreach ($index[$kind] ?? array() as $a) {
            if ((int)$a[0] !== (int)$id) continue;
            $score = kop_v2_search_score($a[1], $phrase);
            if ($score !== null && ($best === null || $score < $best[0])) $best = array($score, $a[1], $a[2]);
        }
        return $best ? kop_alias_label($best[2], $best[1]) : '';
    }
}

if (!function_exists('kop_v2_search_score')) {
    /**
     * How well a name matches a phrase, lower is better: 0 the same name,
     * 1 starts with it, 2 a word in it starts with it, 3 anywhere inside,
     * null no match. Also compared on kop_facility_name_key(), so
     * "St. Mary's" finds "St Marys".
     */
    function kop_v2_search_score($name, $phrase) {
        $n = mb_strtolower(trim((string)$name));
        $p = mb_strtolower(trim((string)$phrase));
        if ($p === '' || $n === '') return null;
        $nk = kop_facility_name_key((string)$name);
        $pk = kop_facility_name_key((string)$phrase);
        if ($n === $p || ($pk !== '' && $nk === $pk)) return 0;
        if (mb_strpos($n, $p) === 0 || ($pk !== '' && strpos($nk, $pk) === 0)) return 1;
        if (preg_match('/(^|[^\p{L}\p{N}])' . preg_quote($p, '/') . '/u', $n)
            || ($pk !== '' && strpos(' ' . $nk, ' ' . $pk) !== false)) return 2;
        if (mb_strpos($n, $p) !== false || ($pk !== '' && strpos($nk, $pk) !== false)) return 3;
        // Every word typed, in any order, each at the start of a word in the
        // name: "ohio wilderness camp" finds "Ohio Wilderness Boys Camp".
        if (kop_v2_search_words_in(kop_v2_search_words($p), $n)) return 4;
        return null;
    }
}

if (!function_exists('kop_v2_search_tokens')) {
    /**
     * The words of a name or a typed search, lower case, apostrophes and
     * other marks dropped ("St. Mary's" -> st, marys), & read as "and".
     */
    function kop_v2_search_tokens($text) {
        $s = mb_strtolower((string)$text);
        $s = str_replace(array("'", "\u{2019}", "\u{2018}", '.'), '', $s);
        $s = preg_replace('/\s*&\s*/u', ' and ', $s);
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
        return preg_split('/\s+/u', trim($s), -1, PREG_SPLIT_NO_EMPTY);
    }
}

if (!function_exists('kop_v2_search_words')) {
    /**
     * The words of a typed search that a word-by-word match needs: two or
     * more letters, "the" left out, each once. A search of one word returns
     * that word; the caller decides whether one word is a word match.
     */
    function kop_v2_search_words($phrase) {
        $out = array();
        foreach (kop_v2_search_tokens($phrase) as $w) {
            if (mb_strlen($w) < 2 || $w === 'the') continue;
            $out[$w] = true;
        }
        return array_keys($out);
    }
}

if (!function_exists('kop_v2_search_words_in')) {
    /**
     * True when there are two or more words and each starts a word of
     * $text (or of one of $extra, for a city or state that is not in the
     * name). "wild" matches "Wilderness"; "erness" does not.
     */
    function kop_v2_search_words_in(array $words, $text, array $extra = array()) {
        if (count($words) < 2) return false;
        $hay = ' ' . implode(' ', kop_v2_search_tokens($text . ' ' . implode(' ', $extra))) . ' ';
        foreach ($words as $w) {
            if (mb_strpos($hay, ' ' . $w) === false) return false;
        }
        return true;
    }
}

if (!function_exists('kop_v2_search_word_cost')) {
    /**
     * Close spellings (fuzzy search): how many letters a typed word is off
     * from the nearest of $tokens, 0 when a token starts with it, null when
     * none is close enough. Allowed: none under 4 letters, 1 for 4 to 7, 2
     * for 8 or more; two letters swapped side by side count as one; the
     * first letter must be right in a word under 6 letters ("camo" never
     * finds "lamp"). A 4-letter word is compared with whole words only, a
     * longer one also with the start of a longer word ("wildrness" finds
     * "Wilderness", "wildrn" finds it too). Same rules as
     * directoryWordCost() in js/tti-program-index.js.
     */
    function kop_v2_search_word_cost($w, array $tokens) {
        $wl = strlen($w);
        $allowed = $wl < 4 ? 0 : ($wl < 8 ? 1 : 2);
        $best = null;
        foreach ($tokens as $t) {
            if (strncmp($t, $w, $wl) === 0) return 0;
            if (!$allowed) continue;
            if ($wl < 6 && $t[0] !== $w[0]) continue;
            $tl = strlen($t);
            $try = array();
            if (abs($tl - $wl) <= $allowed) $try[] = $t;
            if ($wl >= 5 && $tl > $wl) $try[] = substr($t, 0, $wl);
            foreach ($try as $u) {
                $d = levenshtein($w, $u);
                if ($d === 2 && strlen($u) === $wl) {
                    // One swap of two letters side by side ("wilderenss").
                    $diff = array();
                    for ($i = 0; $i < $wl && count($diff) <= 2; $i++) if ($w[$i] !== $u[$i]) $diff[] = $i;
                    if (count($diff) === 2 && $diff[1] === $diff[0] + 1
                        && $w[$diff[0]] === $u[$diff[1]] && $w[$diff[1]] === $u[$diff[0]]) $d = 1;
                }
                if ($d <= $allowed && ($best === null || $d < $best)) $best = $d;
            }
        }
        return $best;
    }
}

if (!function_exists('kop_v2_search_close_cost')) {
    /**
     * The letters off, in all, for every typed word against a name's words
     * (and a facility's city and state, $extra); null when a word has no
     * close match. Needs a word of 5+ letters for a one-word search and of
     * 4+ letters otherwise, so short searches never spell-correct.
     */
    function kop_v2_search_close_cost(array $words, array $tokens, array $extra = array()) {
        if (!$words) return null;
        $longest = max(array_map('strlen', $words));
        if ($longest < (count($words) === 1 ? 5 : 4)) return null;
        $all = $extra ? array_merge($tokens, $extra) : $tokens;
        // Two words of the name run together too ("turnabout" finds "Turn-About").
        for ($i = 1, $n = count($tokens); $i < $n; $i++) $all[] = $tokens[$i - 1] . $tokens[$i];
        $sum = 0;
        foreach ($words as $w) {
            $c = kop_v2_search_word_cost($w, $all);
            if ($c === null) return null;
            $sum += $c;
        }
        return $sum;
    }
}

if (!function_exists('kop_v2_search_name_index')) {
    /**
     * Every facility and company name, and their past and other names,
     * already cut into words, for close spellings: {facilities: [[id, words,
     * place words, alias name or '', kind]], operators: [[id, words, '', ...]]}.
     * Words are space-joined. Cached like kop_v2_alias_index().
     */
    function kop_v2_search_name_index() {
        global $wpdb;
        static $index = null;
        if ($index !== null) return $index;
        $ops_table = $wpdb->prefix . 'kop_operators';
        $fp_f = $wpdb->get_row("SELECT COUNT(*), MAX(id), MAX(updated_at) FROM facilities_v2", ARRAY_N);
        $fp_o = $wpdb->get_row("SELECT COUNT(*), MAX(id), MAX(updated_at) FROM {$ops_table}", ARRAY_N);
        $cache_key = 'kop_v2_name_idx_' . md5(implode('|', (array)$fp_f) . '#' . implode('|', (array)$fp_o) . '#1');
        $cached = get_transient($cache_key);
        if (is_array($cached) && isset($cached['facilities'], $cached['operators'])) return $index = $cached;

        $words = function ($text) { return implode(' ', kop_v2_search_tokens($text)); };
        $index = array('facilities' => array(), 'operators' => array());
        $places = array();
        foreach ((array)$wpdb->get_results("SELECT id, name, city, state FROM facilities_v2", ARRAY_A) as $r) {
            $state = (string)$r['state'];
            $full = ($state !== '' && function_exists('kop_state_canonical_name')) ? (string)kop_state_canonical_name($state) : '';
            $places[(int)$r['id']] = $words($r['city'] . ' ' . $full);
            $index['facilities'][] = array((int)$r['id'], $words($r['name']), $places[(int)$r['id']], '', '');
        }
        foreach ((array)$wpdb->get_results("SELECT id, name FROM {$ops_table}", ARRAY_A) as $r) {
            $index['operators'][] = array((int)$r['id'], $words($r['name']), '', '', '');
        }
        $aliases = kop_v2_alias_index();
        foreach (array('facilities', 'operators') as $kind) {
            foreach ((array)$aliases[$kind] as $a) {
                $index[$kind][] = array((int)$a[0], $words($a[1]), $kind === 'facilities' ? ($places[(int)$a[0]] ?? '') : '', (string)$a[1], (string)$a[2]);
            }
        }
        set_transient($cache_key, $index, DAY_IN_SECONDS);
        return $index;
    }
}

if (!function_exists('kop_v2_search_close_hits')) {
    /**
     * Close spellings of a search (fuzzy search) among facilities or
     * companies ($kind), leaving out $skip ids: at most $max, only the
     * closest (the fewest letters off, and one letter more only while fewer
     * than 3 are that close), then the names with the fewest extra words.
     * Each: {id, score 6 + letters off, alias, name, kind, close: true}.
     */
    function kop_v2_search_close_hits($phrase, $kind, array $skip, $max) {
        if ($max <= 0) return array();
        $words = kop_v2_search_words($phrase);
        if (!$words) return array();
        $found = array();
        foreach (kop_v2_search_name_index()[$kind] as $e) {
            if (isset($skip[$e[0]])) continue;
            $tokens = $e[1] === '' ? array() : explode(' ', $e[1]);
            $extra = $e[2] === '' ? array() : explode(' ', $e[2]);
            $cost = kop_v2_search_close_cost($words, $tokens, $extra);
            if ($cost === null) continue;
            $extra_words = max(0, count($tokens) - count($words));
            if (!isset($found[$e[0]]) || $cost < $found[$e[0]]['cost']) {
                $found[$e[0]] = array('id' => $e[0], 'cost' => $cost, 'extra' => $extra_words,
                    'alias' => $e[3] !== '', 'name' => $e[3], 'kind' => $e[4]);
            }
        }
        if (!$found) return array();
        usort($found, function ($a, $b) {
            if ($a['cost'] !== $b['cost']) return $a['cost'] - $b['cost'];
            if ($a['alias'] !== $b['alias']) return $a['alias'] ? 1 : -1;
            return $a['extra'] - $b['extra'];
        });
        $best = $found[0]['cost'];
        $at_best = count(array_filter($found, function ($f) use ($best) { return $f['cost'] === $best; }));
        $cut = $at_best >= 3 ? $best : $best + 1;
        $out = array();
        foreach ($found as $f) {
            if ($f['cost'] > $cut || count($out) >= $max) break;
            $out[] = array('id' => $f['id'], 'score' => 6 + $f['cost'], 'alias' => $f['alias'], 'name' => $f['name'], 'kind' => $f['kind'], 'close' => true);
        }
        return $out;
    }
}

if (!function_exists('kop_v2_search_match_note')) {
    /**
     * Why a kop_v2_search() result is there when it is not a name match:
     * "Close spelling" (fuzzy search) or "Mentioned in its record" (found in
     * its text only); '' for a name, word or alternate-name match.
     */
    function kop_v2_search_match_note($r) {
        $m = (string)($r['match'] ?? '');
        if ($m === 'close') return 'Close spelling';
        if ($m === 'text') return 'Mentioned in its record';
        return '';
    }
}

if (!function_exists('kop_v2_search_rank')) {
    /**
     * Direct name hits and alternate-name hits merged into $limit results.
     * Each candidate: {id, score, alias, name[, kind]}. Sorted by score, an
     * alias hit half a step behind a direct hit with the same score (the
     * docs/PLAN.md 3.7 name-era rule: a name's own record comes first), then
     * by name; one entry per id, its best match kept. Alternate names always
     * show up: when any match, a third of the slots (at least one) go to the
     * best of them even when direct hits alone would fill the list.
     */
    function kop_v2_search_rank(array $candidates, $limit) {
        if ($limit <= 0) return array();
        usort($candidates, function ($a, $b) {
            $sa = $a['score'] + ($a['alias'] ? 0.5 : 0);
            $sb = $b['score'] + ($b['alias'] ? 0.5 : 0);
            if ($sa != $sb) return $sa < $sb ? -1 : 1;
            return strcasecmp($a['name'], $b['name']);
        });
        $best = array();
        foreach ($candidates as $c) {
            if (!isset($best[$c['id']])) $best[$c['id']] = $c;
        }
        $all = array_values($best);
        $top = array_slice($all, 0, $limit);
        $waiting = array_values(array_filter(array_slice($all, $limit), function ($c) { return $c['alias']; }));
        $have = count(array_filter($top, function ($c) { return $c['alias']; }));
        $reserve = max(1, intdiv($limit, 3));
        while ($have < $reserve && $waiting) {
            // The weakest direct hit makes room for the next alias hit.
            for ($i = count($top) - 1; $i >= 0 && $top[$i]['alias']; $i--);
            if ($i < 0) break;
            array_splice($top, $i, 1);
            $top[] = array_shift($waiting);
            $have++;
        }
        return $top;
    }
}

if (!function_exists('kop_v2_search_place_line')) {
    /** "Hebron, KY" for one location entry (city and state code, else country, else its raw line cut short); '' when empty. */
    function kop_v2_search_place_line($l) {
        if (!is_array($l)) return is_string($l) ? trim(mb_substr(trim($l), 0, 60)) : '';
        $city = trim((string) ($l['city'] ?? ''));
        $state = trim((string) ($l['state'] ?? ''));
        $country = trim((string) ($l['country'] ?? ''));
        // A city that is really a sentence fragment ("OH in 1993") is left out.
        if ($city !== '' && (preg_match('/\d/', $city) || mb_strlen($city) > 40)) $city = '';
        $where = $state !== '' ? $state : (($country !== '' && strcasecmp($country, 'United States') !== 0) ? $country : '');
        $line = trim($city . ($city !== '' && $where !== '' ? ', ' : '') . $where);
        if ($line === '') {
            $raw = trim((string) ($l['raw'] ?? ($l['text'] ?? '')));
            $line = mb_strlen($raw) > 60 ? rtrim(mb_substr($raw, 0, 57)) . '...' : $raw;
        }
        return $line;
    }
}

if (!function_exists('kop_v2_search_name_lines')) {
    /**
     * A record's other names as search previews word them, the name that
     * matched first: ["Formerly X", "Now known as Y", "Also known as Z"].
     * $display is the result's title (left out); $lists = {current[], past[],
     * other[]}.
     */
    function kop_v2_search_name_lines($display, array $lists, $matched_name = '', $matched_kind = '') {
        $seen = array(mb_strtolower(trim((string) $display)) => true);
        $out = array();
        $add = static function ($kind, $n) use (&$seen, &$out) {
            $n = trim((string) $n);
            if ($n === '' || isset($seen[mb_strtolower($n)])) return;
            $seen[mb_strtolower($n)] = true;
            $out[] = kop_alias_label($kind, $n);
        };
        if ((string) $matched_name !== '') $add((string) $matched_kind, $matched_name);
        foreach ((array) ($lists['current'] ?? array()) as $n) $add('current', $n);
        foreach ((array) ($lists['past'] ?? array()) as $n) $add('past', $n);
        foreach ((array) ($lists['other'] ?? array()) as $n) $add('other', $n);
        return $out;
    }
}

if (!function_exists('kop_v2_search_facility_preview')) {
    /**
     * What a facility search result shows besides its name: {display (its
     * popular name, else its name), names (kop_v2_search_name_lines(), the
     * record's own name among them when the popular name is the title),
     * places ("Also at Ogden, UT", "Formerly in Hebron, KY (until 1990)"),
     * matched_name (null when the name that matched is the title), matched_kind}.
     * $direct: the record's own name matched; under a popular name that name
     * is then the match to explain (first in names). The main city and state
     * stay the result's `location`.
     */
    function kop_v2_search_facility_preview(array $doc, $row_name, $matched_name = '', $matched_kind = '', $direct = false) {
        $ident = is_array($doc['identification'] ?? null) ? $doc['identification'] : array();
        $name = trim((string) ($ident['name'] ?? '')) ?: trim((string) $row_name);
        $current = trim((string) ($ident['currentName'] ?? ''));
        $past = kop_v2_search_name_list($ident['pastNames'] ?? null);
        $other = kop_v2_search_name_list($ident['otherNames'] ?? null);
        $popular = function_exists('kop_facility_popular_name_clean') ? kop_facility_popular_name_clean($ident['popularName'] ?? '', array('name' => $name) + $ident) : '';
        $display = $name;
        if ($popular !== '' && function_exists('kop_facility_pages_popular_name_lists')) {
            list($display, $current, $past, , $other) = kop_facility_pages_popular_name_lists($popular, $name, $current, $past, array(), $other);
            $current = (string) $current;
        } elseif ($popular !== '') {
            $display = $popular;
            $other[] = $name;
        }
        // The record's own name matched while the title is its popular name: that name is what found it.
        if ($direct && (string) $matched_name === '' && mb_strtolower($display) !== mb_strtolower($name)) {
            $matched_name = $name;
            $matched_kind = mb_strtolower($current) === mb_strtolower($name) ? 'current'
                : (in_array(mb_strtolower($name), array_map('mb_strtolower', $past), true) ? 'past' : 'other');
        }
        // The name that matched is the title itself: nothing to explain.
        if ((string) $matched_name !== '' && mb_strtolower(trim((string) $matched_name)) === mb_strtolower($display)) $matched_name = '';
        $names = kop_v2_search_name_lines($display, array('current' => $current !== '' ? array($current) : array(), 'past' => $past, 'other' => $other), (string) $matched_name, (string) $matched_kind);

        $loc = is_array($doc['location'] ?? null) ? $doc['location'] : array();
        $places = array();
        $seen = array(mb_strtolower(kop_v2_search_place_line($loc)) => true, '' => true);
        foreach ((array) ($loc['additionalLocations'] ?? array()) as $l) {
            $line = kop_v2_search_place_line($l);
            if (isset($seen[mb_strtolower($line)])) continue;
            $seen[mb_strtolower($line)] = true;
            $places[] = 'Also at ' . $line;
        }
        foreach ((array) ($loc['formerLocations'] ?? array()) as $l) {
            $line = kop_v2_search_place_line($l);
            if (isset($seen[mb_strtolower($line)])) continue;
            $seen[mb_strtolower($line)] = true;
            $from = is_array($l) && !empty($l['fromYear']) ? (string) $l['fromYear'] : '';
            $to = is_array($l) && !empty($l['toYear']) ? (string) $l['toYear'] : '';
            $years = ($from !== '' && $to !== '') ? $from . ' to ' . $to : ($from !== '' ? 'from ' . $from : ($to !== '' ? 'until ' . $to : ''));
            $places[] = 'Formerly in ' . $line . ($years !== '' ? ' (' . $years . ')' : '');
        }
        $matched = (string) $matched_name !== '' ? (string) $matched_name : null;
        return array('display' => $display, 'names' => $names, 'places' => $places, 'matched_name' => $matched, 'matched_kind' => $matched !== null ? (string) $matched_kind : null);
    }
}

if (!function_exists('kop_v2_search_operator_preview')) {
    /**
     * The same for a company: {display, names, places}, display being its popular name (operator.popularName)
     * when one is picked, else $name, and places its headquarters ("Based in Nashville, TN"). $direct as for
     * a facility: the record's own name matched while the result is titled by the popular name.
     */
    function kop_v2_search_operator_preview(array $op, $name, $matched_name = '', $matched_kind = '', $direct = false) {
        $name = (string) $name;
        $current = kop_v2_search_name_list($op['currentName'] ?? null);
        $past = array_merge(kop_v2_search_name_list($op['pastNames'] ?? null), kop_v2_search_name_list($op['previousNames'] ?? null), kop_v2_search_name_list($op['formerNames'] ?? null));
        $other = array_merge(kop_v2_search_name_list($op['otherNames'] ?? null), kop_v2_search_name_list($op['aliases'] ?? null));
        $popular = function_exists('kop_operator_popular_name_clean') ? kop_operator_popular_name_clean($op['popularName'] ?? '', array('name' => $name) + $op) : '';
        $display = $name;
        if ($popular !== '' && function_exists('kop_facility_pages_popular_name_lists')) {
            list($display, $now, $past, , $other) = kop_facility_pages_popular_name_lists($popular, $name, (string) ($current[0] ?? ''), $past, array(), $other);
            $current = (string) $now !== '' ? array((string) $now) : array();
            if ($direct && (string) $matched_name === '') {
                $matched_name = $name;
                $matched_kind = $current && mb_strtolower($current[0]) === mb_strtolower($name) ? 'current'
                    : (in_array(mb_strtolower($name), array_map('mb_strtolower', $past), true) ? 'past' : 'other');
            }
        }
        if ((string) $matched_name !== '' && mb_strtolower(trim((string) $matched_name)) === mb_strtolower($display)) $matched_name = '';
        $names = kop_v2_search_name_lines($display, array('current' => $current, 'past' => $past, 'other' => $other), (string) $matched_name, (string) $matched_kind);
        $hq = is_string($op['headquarters'] ?? null) ? trim($op['headquarters']) : '';
        if ($hq === '') {
            $hq = kop_v2_search_place_line(array(
                'city'  => is_string($op['headquartersCity'] ?? null) ? $op['headquartersCity'] : '',
                'state' => is_string($op['headquartersState'] ?? null) ? $op['headquartersState'] : '',
            ));
        }
        if (mb_strlen($hq) > 80) $hq = rtrim(mb_substr($hq, 0, 77)) . '...';
        $matched = (string) $matched_name !== '' ? (string) $matched_name : null;
        return array('display' => $display, 'names' => $names, 'places' => $hq !== '' ? array('Based in ' . $hq) : array(), 'matched_name' => $matched, 'matched_kind' => $matched !== null ? (string) $matched_kind : null);
    }
}

if (!function_exists('kop_v2_search_preview_lines')) {
    /**
     * A kop_v2_search() result's names and places as at most two short lines
     * ("Formerly X; Also known as Y", "Also at A; Formerly in B (until 1990)"),
     * $max_names / $max_places of each, "and N more" after. For the renderers
     * that print text (the header dropdown, search.php); the popup gets the
     * lists themselves. $location_shown: the caller prints `location` already,
     * so a company's "Based in" line (the same headquarters) is left out.
     */
    function kop_v2_search_preview_lines(array $r, $max_names = 4, $max_places = 3, $location_shown = false) {
        $out = array();
        $places = (array) ($r['places'] ?? array());
        if ($location_shown && ($r['kind'] ?? '') === 'operator') {
            $places = array_values(array_filter($places, static function ($p) { return strpos((string) $p, 'Based in ') !== 0; }));
        }
        foreach (array(array((array) ($r['names'] ?? array()), $max_names), array($places, $max_places)) as $part) {
            list($list, $max) = $part;
            if (!$list) continue;
            $line = implode('; ', array_slice($list, 0, $max));
            if (count($list) > $max) $line .= '; and ' . (count($list) - $max) . ' more';
            $out[] = $line;
        }
        return $out;
    }
}

if (!function_exists('kop_v2_search')) {
    /**
     * Operators, facilities and places matching a phrase, from v2.
     * Each operator/facility item: {kind, display, operator, location,
     * fac_count, url, profile_url, matched_name, matched_kind}. `url` is
     * the facility's state or country page when one exists, '' otherwise (the
     * caller then links to the program index search).
     *
     * Facilities and operators match on their own name and on every
     * alternate name in kop_v2_alias_index(), so a renamed program ("Copper
     * Canyon" -> Sedona Sky Academy) is always found. An alternate-name hit
     * carries `matched_name` (the name that matched) and `matched_kind`
     * ('past', 'other' or 'current'; kop_v2_search_alias_hint() words it).
     * Ranking and the slots kept for alternate names: kop_v2_search_rank().
     * Facilities matched only in other record fields fill what is left.
     */
    function kop_v2_search($phrase, $facility_limit = 10, $operator_limit = 5, $place_limit = 3) {
        global $wpdb;
        $phrase = trim((string)$phrase);
        $out = array('operators' => array(), 'facilities' => array(), 'places' => array());
        if ($phrase === '') return $out;
        $like = '%' . $wpdb->esc_like($phrase) . '%';
        $key_like = '%' . $wpdb->esc_like(kop_facility_name_key($phrase)) . '%';
        $aliases = mb_strlen($phrase) >= 3 ? kop_v2_alias_index() : array('facilities' => array(), 'operators' => array());

        // Alternate-name candidates, the best-matching name per id.
        $alias_hits = function ($list) use ($phrase) {
            $hits = array();
            foreach ($list as $a) {
                $score = kop_v2_search_score($a[1], $phrase);
                if ($score === null) continue;
                if (!isset($hits[$a[0]]) || $score < $hits[$a[0]]['score']) {
                    $hits[$a[0]] = array('id' => $a[0], 'score' => $score, 'alias' => true, 'name' => $a[1], 'kind' => $a[2]);
                }
            }
            return array_values($hits);
        };
        $direct_hits = function ($rows) use ($phrase) {
            $out = array();
            foreach ((array)$rows as $r) {
                $score = kop_v2_search_score($r['name'], $phrase);
                $out[] = array('id' => (int)$r['id'], 'score' => $score === null ? 3 : $score, 'alias' => false, 'name' => (string)$r['name']);
            }
            return $out;
        };

        // Word by word: a search of two or more words also finds a name that
        // has every word in any order, with words left out between them
        // ("ohio wilderness camp", "boys camp ohio wilderness"). For a
        // facility a word can also be its city or its state ("boys camp
        // summerfield", "wilderness camp ohio"). Ranked after every whole-
        // phrase hit (kop_v2_search_score() 4, a city or state word 5).
        $words = kop_v2_search_words($phrase);
        $word_hits = function ($table, $is_facility) use ($wpdb, $words) {
            if (count($words) < 2) return array();
            $where = array();
            $args = array();
            $states = array();
            foreach ($words as $w) {
                $wl = '%' . $wpdb->esc_like($w) . '%';
                $or = array('name LIKE %s', 'unique_name LIKE %s');
                array_push($args, $wl, $wl);
                if ($is_facility) {
                    $or[] = 'name_key LIKE %s';
                    $or[] = 'city LIKE %s';
                    array_push($args, $wl, $wl);
                    // A full state name ("ohio"), never a two-letter word ("in", "or").
                    $code = mb_strlen($w) > 2 && function_exists('kop_facility_state_code') ? kop_facility_state_code($w) : null;
                    if ($code) {
                        $or[] = 'state = %s';
                        $args[] = $code;
                        $states[$w] = $code;
                    }
                }
                $where[] = '(' . implode(' OR ', $or) . ')';
            }
            $cols = $is_facility ? 'id, name, city, state' : 'id, name';
            $args[] = 60;
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT {$cols} FROM {$table} WHERE " . implode(' AND ', $where) . " ORDER BY name LIMIT %d",
                $args
            ), ARRAY_A);
            $out = array();
            foreach ((array)$rows as $r) {
                if (kop_v2_search_words_in($words, $r['name'])) {
                    $score = 4;
                } elseif ($is_facility && kop_v2_search_words_in($words, $r['name'], array_merge(
                    array((string)$r['city'], (string)$r['state']),
                    array_keys(array_filter($states, function ($code) use ($r) { return $code === $r['state']; }))
                ))) {
                    $score = 5;
                } else {
                    continue; // a word found inside another word only ("camp" in "Scampi")
                }
                $out[] = array('id' => (int)$r['id'], 'score' => $score, 'alias' => false, 'name' => (string)$r['name']);
            }
            return $out;
        };

        // Close spellings (fuzzy search), only when the search found fewer
        // than 3 by name, so a search that works is never padded with near
        // misses: at most $max (5 facilities, 2 companies), after every name
        // match, each marked match 'close' for the search boxes to label.
        $with_close = function (array $picked, $kind, $limit, $max) use ($phrase) {
            if (count($picked) >= 3 || mb_strlen($phrase) < 4 || !function_exists('kop_v2_search_close_hits')) return $picked;
            $skip = array();
            foreach ($picked as $c) $skip[$c['id']] = true;
            return array_merge($picked, kop_v2_search_close_hits($phrase, $kind, $skip, min($max, $limit - count($picked))));
        };
        // What found it, for the search boxes: name, words (word by word),
        // alias (a past or other name), close (close spelling), text (found
        // only in its record's text, kop_v2_search_match_note()).
        $match_of = function ($c) {
            if (!empty($c['close'])) return 'close';
            if (!empty($c['alias'])) return 'alias';
            if (!isset($c['score'])) return 'text';
            return $c['score'] >= 4 ? 'words' : 'name';
        };

        if ($operator_limit > 0) {
            $ops_table = $wpdb->prefix . 'kop_operators';
            $direct = $wpdb->get_results($wpdb->prepare(
                "SELECT id, name FROM {$ops_table}
                  WHERE name LIKE %s OR unique_name LIKE %s
                  ORDER BY name LIMIT %d",
                $like, $like, max(30, $operator_limit * 4)
            ), ARRAY_A);
            $picked = $with_close(kop_v2_search_rank(array_merge($direct_hits($direct), $word_hits($ops_table, false), $alias_hits($aliases['operators'])), $operator_limit), 'operators', $operator_limit, 2);
            $op_rows = array();
            if ($picked) {
                $ids = implode(',', array_map('intval', wp_list_pluck($picked, 'id')));
                $found = $wpdb->get_results(
                    "SELECT o.id, o.name, o.json_data,
                            (SELECT COUNT(*) FROM {$wpdb->prefix}kop_operator_facilities ofc WHERE ofc.operator_id = o.id) AS n
                       FROM {$ops_table} o
                      WHERE o.id IN ({$ids})",
                    ARRAY_A
                );
                foreach ((array)$found as $o) $op_rows[(int)$o['id']] = $o;
            }
            foreach ($picked as $c) {
                if (!isset($op_rows[$c['id']])) continue;
                $o = $op_rows[$c['id']];
                $stored = json_decode($o['json_data'], true);
                $op = (is_array($stored) && isset($stored['operator'])) ? $stored['operator'] : array();
                $hq = isset($op['headquarters']) && is_string($op['headquarters']) ? $op['headquarters'] : '';
                $preview = kop_v2_search_operator_preview($op, (string) $o['name'], $c['alias'] ? $c['name'] : '', $c['alias'] ? $c['kind'] : '', !$c['alias']);
                $out['operators'][] = array(
                    'id' => (int)$o['id'],
                    // Shown under its popular name, if picked; `operator` stays the record's name.
                    'kind' => 'operator', 'display' => $preview['display'], 'operator' => $o['name'],
                    'location' => $hq, 'fac_count' => (int)$o['n'], 'url' => '',
                    'profile_url' => function_exists('kop_operator_page_url') ? kop_operator_page_url((int)$o['id']) : '',
                    'matched_name' => $preview['matched_name'],
                    'matched_kind' => $preview['matched_kind'],
                    'match' => $match_of($c),
                    // Its other names and headquarters, for the previews (kop_v2_search_preview_lines()).
                    'names' => $preview['names'],
                    'places' => $preview['places'],
                );
            }
        }

        $rows = array();
        if ($facility_limit > 0) {
            $direct = $wpdb->get_results($wpdb->prepare(
                "SELECT id, name FROM facilities_v2
                  WHERE name LIKE %s OR name_key LIKE %s OR unique_name LIKE %s
                  ORDER BY (name LIKE %s) DESC, name
                  LIMIT %d",
                $like, $key_like, $like, $wpdb->esc_like($phrase) . '%', max(40, $facility_limit * 4)
            ), ARRAY_A);
            $picked = $with_close(kop_v2_search_rank(array_merge($direct_hits($direct), $word_hits('facilities_v2', true), $alias_hits($aliases['facilities'])), $facility_limit), 'facilities', $facility_limit, 5);

            // Search the remaining record fields after names and aliases. Keep
            // the candidate set bounded; these JSON blobs are not indexed.
            $ids = array_map('intval', wp_list_pluck($picked, 'id'));
            $remaining = $facility_limit - count($picked);
            if ($remaining > 0 && mb_strlen($phrase) >= 4) {
                $detail_pool = $wpdb->get_col($wpdb->prepare(
                    "SELECT id FROM facilities_v2
                      WHERE json_data LIKE %s
                      ORDER BY name
                      LIMIT %d",
                    $like, min(500, max(100, $facility_limit * 20))
                ));
                foreach ((array)$detail_pool as $id) {
                    $id = (int)$id;
                    if (in_array($id, $ids, true)) continue;
                    $picked[] = array('id' => $id, 'alias' => false);
                    $ids[] = $id;
                    if (--$remaining <= 0) break;
                }
            }
            if ($ids) {
                $by_id = array();
                $found = $wpdb->get_results(
                    "SELECT id, name, state, city, country, status, json_data FROM facilities_v2 WHERE id IN (" . implode(',', $ids) . ")",
                    ARRAY_A
                );
                foreach ((array)$found as $r) $by_id[(int)$r['id']] = $r;
                foreach ($picked as $c) {
                    if (!isset($by_id[$c['id']])) continue;
                    $r = $by_id[$c['id']];
                    $r['matched_name'] = $c['alias'] ? $c['name'] : null;
                    $r['matched_kind'] = $c['alias'] ? $c['kind'] : null;
                    $r['direct'] = !$c['alias'] && isset($c['score']);
                    $r['match'] = $match_of($c);
                    $rows[] = $r;
                }
            }
        }

        $operators = kop_v2_operators_for_facilities(array_map('intval', wp_list_pluck($rows, 'id')));
        foreach ($rows as $r) {
            $place = $r['state'] ? trim($r['city'] . ', ' . $r['state'], ', ') : trim($r['city'] . ', ' . $r['country'], ', ');
            $op_name = isset($operators[(int)$r['id']]) ? $operators[(int)$r['id']]['name'] : '';
            // Shown under its popular name, with its other names and places for the preview.
            $doc = kop_v2_decode($r['json_data']);
            $preview = kop_v2_search_facility_preview(is_array($doc) ? $doc : array(), (string) $r['name'], (string) $r['matched_name'], (string) $r['matched_kind'], !empty($r['direct']));
            $out['facilities'][] = array(
                'id' => (int)$r['id'],
                'kind' => 'facility', 'display' => $preview['display'], 'operator' => $op_name,
                'location' => $place . ($r['status'] && $r['status'] !== 'Unknown' ? ' (' . $r['status'] . ')' : ''),
                'fac_count' => 0, 'url' => kop_v2_place_page_url($r['state'], $r['country']),
                'profile_url' => function_exists('kop_facility_page_url') ? kop_facility_page_url((int)$r['id']) : '',
                'matched_name' => $preview['matched_name'],
                'matched_kind' => $preview['matched_kind'],
                'match' => $r['match'],
                'names' => $preview['names'],
                'places' => $preview['places'],
            );
        }

        if ($place_limit <= 0) return $out;

        $keys = $wpdb->get_col($wpdb->prepare(
            "SELECT location_key FROM {$wpdb->prefix}kop_facility_locations
              WHERE location_key LIKE %s AND location_key <> 'UNKNOWN'
              GROUP BY location_key LIMIT %d",
            $like, $place_limit
        ));
        foreach ((array)$keys as $key) {
            $code = kop_facility_state_code($key);
            $name = function_exists('kop_state_canonical_name') && $code ? kop_state_canonical_name($code) : ucwords(strtolower($key));
            $count = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(DISTINCT facility_id) FROM {$wpdb->prefix}kop_facility_locations WHERE location_key = %s", $key
            ));
            $out['places'][] = array(
                'kind' => 'place', 'display' => $name, 'operator' => '', 'location' => '',
                'fac_count' => $count, 'url' => kop_v2_place_page_url($code, $code ? null : $name),
            );
        }
        return $out;
    }
}

if (!function_exists('kop_alias_label')) {
    /**
     * The words every search box puts before an alternate name: 'past' ->
     * "Formerly X", 'current' -> "Now known as X", anything else -> "Also
     * known as X". The search boxes' scripts word it the same.
     */
    function kop_alias_label($kind, $name) {
        $name = trim((string)$name);
        if ($name === '') return '';
        if ($kind === 'past') return 'Formerly ' . $name;
        if ($kind === 'current') return 'Now known as ' . $name;
        return 'Also known as ' . $name;
    }
}

if (!function_exists('kop_v2_search_alias_hint')) {
    /**
     * "Formerly X" / "Also known as X" for a kop_v2_search() facility/operator
     * result hit on a past or other name, '' for a direct name match. Shared
     * by every renderer of kop_v2_search() results (the header search, the
     * site-wide search widget, and the full search results page) so the hint
     * reads the same everywhere.
     */
    function kop_v2_search_alias_hint($result) {
        if (empty($result['matched_name'])) return '';
        return kop_alias_label($result['matched_kind'] ?? '', $result['matched_name']);
    }
}

// ---------------------------------------------------------------------------
// homepage_stats
// ---------------------------------------------------------------------------

if (!function_exists('kop_v2_facility_count')) {
    /** Distinct facilities (operators and duplicate copies are not facilities). */
    function kop_v2_facility_count() {
        global $wpdb;
        return (int)$wpdb->get_var("SELECT COUNT(*) FROM facilities_v2");
    }
}

if (!function_exists('kop_v2_recent_facilities')) {
    /** Most recently updated facilities: list of {name, meta}. */
    function kop_v2_recent_facilities($limit) {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT name, city, state, country FROM facilities_v2 ORDER BY updated_at DESC, id DESC LIMIT %d",
            $limit
        ), ARRAY_A);
        $out = array();
        foreach ((array)$rows as $r) {
            $out[] = array(
                'name' => $r['name'],
                'meta' => $r['state'] ? trim($r['city'] . ', ' . $r['state'], ', ') : trim($r['city'] . ', ' . $r['country'], ', '),
            );
        }
        return $out;
    }
}

<?php
/**
 * Global search REST endpoint.
 *
 * Backs the site-wide search bar (js/global-search.js). One query fans out
 * across every KOP data source and returns grouped, dropdown-sized results:
 *
 *   - facilities_master / referrers_master / transporters_master / locations_master
 *   - wiki_submissions (approved/published)
 *   - news_submissions (approved/published)
 *   - inspection_facilities (state report pages)
 *   - WP media library attachments (documents)
 *   - {prefix}kop_addresses + {prefix}kop_facility_addresses
 *   - the TTI glossary (inc/glossary-store.php)
 *   - WP pages/posts
 *   - suggested_edits (admins only — requires the wp_rest nonce the widget sends)
 *
 * Reuses kop_asl_table_exists() / kop_asl_page_url_by_template() from
 * inc/ajax-search-lite.php. Full-page results remain search.php (?s=).
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    register_rest_route('kop/v1', '/global-search', array(
        'methods'             => 'GET',
        'callback'            => 'kop_global_search_rest_callback',
        'permission_callback' => '__return_true',
        'args'                => array(
            'q' => array(
                'required'          => true,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            // part=reports: only the inspection report text matches. That
            // search reads every report's full text (seconds, not
            // milliseconds), so the search bar and search page ask for it
            // separately and show everything else first.
            'part' => array(
                'required'          => false,
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_key',
            ),
        ),
    ));
});

function kop_global_search_rest_callback(WP_REST_Request $request) {
    $phrase = trim((string) $request->get_param('q'));

    if (strlen($phrase) < 2) {
        return new WP_REST_Response(array(
            'query'  => $phrase,
            'total'  => 0,
            'groups' => array(),
        ), 200);
    }

    if ($request->get_param('part') === 'reports') {
        $items  = kop_global_search_inspection_text_matches($phrase, 10);
        $groups = $items ? array(array('key' => 'inspection_text', 'label' => 'Inspection report text', 'items' => $items)) : array();
    } else {
        $groups = kop_global_search_collect($phrase);
    }
    $total  = 0;
    foreach ($groups as $group) {
        $total += count($group['items']);
    }

    return new WP_REST_Response(array(
        'query'          => $phrase,
        'total'          => $total,
        'groups'         => $groups,
        'allResultsUrl'  => add_query_arg('s', rawurlencode($phrase), home_url('/')),
    ), 200);
}

/**
 * Fan a phrase out across every data source. Returns non-empty groups only:
 * [ ['key' => ..., 'label' => ..., 'items' => [['title','url','meta'], ...]], ... ]
 */
function kop_global_search_collect($phrase) {
    global $wpdb;

    $like   = '%' . $wpdb->esc_like($phrase) . '%';
    $groups = array();

    // --- Master tables -----------------------------------------------------
    $master_tables = array(
        array('key' => 'referrers',    'label' => 'Referrers',             'table' => 'referrers_master',    'template' => 'page-referrer-index.php',    'limit' => 4),
        array('key' => 'transporters', 'label' => 'Transporters',          'table' => (function_exists('kop_transporters_table') ? kop_transporters_table() : 'transporters_master'), 'template' => 'page-transporter-index.php', 'limit' => 4),
        array('key' => 'marketers',    'label' => 'Marketing companies',   'table' => 'marketers_master',    'template' => 'page-marketer-index.php',    'limit' => 4),
        array('key' => 'tradeorgs',    'label' => 'Trade organizations',   'table' => 'tradeorgs_master',    'template' => 'page-tradeorg-index.php',    'limit' => 4),
        array('key' => 'locations',    'label' => 'Locations',             'table' => 'locations_master',    'template' => 'page-location-index.php',    'limit' => 4),
    );

    $v2 = (function_exists('kop_v2_active') && kop_v2_active('search')) ? kop_v2_search($phrase, 6, 3, 4) : null;
    if ($v2 !== null) {
        $to_item = function ($r) {
            // Its own /facility/ or /operator/ page; else its state hub, then
            // the directory filtered to the name (kop_search_v2_result_url()).
            $url = kop_search_v2_result_url($r);
            if ($url === '') $url = add_query_arg('s', rawurlencode($r['display']), home_url('/'));
            $meta = $r['kind'] === 'operator'
                ? ($r['fac_count'] . ' facilit' . ($r['fac_count'] === 1 ? 'y' : 'ies'))
                : ($r['kind'] === 'place' ? ($r['fac_count'] . ' facilities') : $r['location']);
            // names / places: its other names (the one that matched first) and its other and former places,
            // each a line under the result in the popup (js/global-search.js); the alias hint is the first name.
            $names = array_values((array) ($r['names'] ?? array()));
            $places = array_values((array) ($r['places'] ?? array()));
            $alias_hint = function_exists('kop_v2_search_alias_hint') ? kop_v2_search_alias_hint($r) : '';
            if ($alias_hint !== '' && !$names) {
                $meta = $meta !== '' ? $meta . ' - ' . $alias_hint : $alias_hint;
            }
            // A record found only in its text says so (kop_v2_search_match_note()).
            if (($r['match'] ?? '') === 'text') {
                $meta = $meta !== '' ? $meta . ' - Mentioned in its record' : 'Mentioned in its record';
            }
            // kind: the popup pills companies and facilities (inc/kind-pill.php),
            // one name can be both
            return array('title' => $r['display'], 'url' => $url, 'meta' => $meta, 'kind' => $r['kind'], 'names' => $names, 'places' => $places);
        };
        // Name matches first; close spellings (fuzzy search, only when few
        // names match) in a group of their own, so a near miss never reads
        // as a match.
        $named = array();
        $close = array();
        foreach (array_merge($v2['operators'], $v2['facilities']) as $r) {
            if (($r['match'] ?? '') === 'close') $close[] = $r; else $named[] = $r;
        }
        $items = array_map($to_item, $named);
        if ($items) {
            $groups[] = array('key' => 'facilities', 'label' => 'Facilities & programs', 'items' => array_slice($items, 0, 8));
        }
        if ($close) {
            $groups[] = array('key' => 'close', 'label' => 'Did you mean', 'items' => array_map($to_item, $close));
        }
        $places = array_map($to_item, $v2['places']);
        if ($places) {
            $groups[] = array('key' => 'locations', 'label' => 'Locations', 'items' => $places);
        }
        // Referrers and transporters are not part of the facility model.
        $master_tables = array_values(array_filter($master_tables, function ($cfg) {
            return in_array($cfg['key'], array('referrers', 'transporters', 'marketers', 'tradeorgs'), true);
        }));
    }

    foreach ($master_tables as $cfg) {
        if (!kop_asl_table_exists($cfg['table'])) {
            continue;
        }
        $index_url = kop_asl_page_url_by_template($cfg['template']);
        // Over-fetch: some LIKE hits are __facility_ref stubs that get skipped.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, unique_name, json_data FROM `{$cfg['table']}`
                 WHERE unique_name LIKE %s OR json_data LIKE %s
                 LIMIT %d",
                $like,
                $like,
                $cfg['limit'] * 3
            ),
            ARRAY_A
        );
        $items = array();
        foreach ((array) $rows as $row) {
            if (count($items) >= $cfg['limit']) {
                break;
            }
            $data = json_decode($row['json_data'], true);
            if (isset($data['__facility_ref'])) {
                continue; // promotion stub
            }
            $inner    = (isset($data['data']) && is_array($data['data'])) ? $data['data'] : $data;
            $operator = '';
            if (isset($inner['operator']['name']) && is_string($inner['operator']['name'])) {
                $operator = $inner['operator']['name'];
            } elseif (isset($inner['referrerAgency']['name']) && is_string($inner['referrerAgency']['name'])) {
                $operator = $inner['referrerAgency']['name'];
            }
            if (isset($inner['marketerCompany']['name']) && is_string($inner['marketerCompany']['name']) && trim($inner['marketerCompany']['name']) !== '') {
                $operator = trim($inner['marketerCompany']['name']);
            }
            if (isset($inner['tradeOrg']['name']) && is_string($inner['tradeOrg']['name']) && trim($inner['tradeOrg']['name']) !== '') {
                $operator = trim($inner['tradeOrg']['name']);
            }
            $display = $operator !== '' ? $operator : $row['unique_name'];
            $profile_url = '';
            if ($cfg['key'] === 'tradeorgs' && $index_url) {
                // The organization's own entry on /trade-organizations/ (inc/tradeorgs.php)
                $profile_url = $index_url . '#kop-tro-' . (int) $row['id'];
            }
            if ($cfg['key'] === 'marketers' && $index_url) {
                // The company's own entry on /marketing-companies/ (inc/marketers.php)
                $profile_url = $index_url . '#kop-mkt-' . (int) $row['id'];
            }
            $items[] = array(
                'title' => $display,
                'url'   => $profile_url ?: ($index_url ? add_query_arg('search', rawurlencode($display), $index_url) : add_query_arg('s', rawurlencode($display), home_url('/'))),
                'meta'  => '',
            );
        }
        if ($items) {
            $groups[] = array('key' => $cfg['key'], 'label' => $cfg['label'], 'items' => $items);
        }
    }

    // --- Investors (inc/investors.php): no page of their own, so the company or program they put money in
    if (function_exists('kop_inv_search')) {
        $items = array();
        foreach (kop_inv_search($phrase, 4) as $r) {
            $items[] = array('title' => $r['title'], 'url' => $r['url'], 'meta' => $r['meta']);
        }
        if ($items) {
            $groups[] = array('key' => 'investors', 'label' => 'Investors', 'items' => $items);
        }
    }

    // --- Wiki submissions --------------------------------------------------
    if (kop_asl_table_exists('wiki_submissions')) {
        $wiki_url = kop_asl_page_url_by_template('page-wiki-feed.php');
        $rows     = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT program_name, organization, city_state FROM wiki_submissions
                 WHERE status IN ('approved','published')
                   AND (program_name LIKE %s OR organization LIKE %s OR city_state LIKE %s)
                 ORDER BY created_at DESC LIMIT 4",
                $like, $like, $like
            ),
            ARRAY_A
        );
        $items = array();
        foreach ((array) $rows as $row) {
            // The program's own page when it has one; else its wiki entry.
            $profile_url = kop_search_record_page_url($row['program_name']);
            $items[] = array(
                'title' => $row['program_name'],
                'url'   => $profile_url !== '' ? $profile_url : ($wiki_url ? add_query_arg('search', rawurlencode($row['program_name']), $wiki_url) : add_query_arg('s', rawurlencode($row['program_name']), home_url('/'))),
                'meta'  => (string) $row['city_state'],
            );
        }
        if ($items) {
            $groups[] = array('key' => 'wiki', 'label' => 'Wiki entries', 'items' => $items);
        }
    }

    // --- Inspection facilities (state report pages) ------------------------
    if (kop_asl_table_exists('inspection_facilities')) {
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, facility_name, state FROM inspection_facilities
                 WHERE facility_name LIKE %s OR program_name LIKE %s
                 ORDER BY facility_name LIMIT 8",
                $like, $like
            ),
            ARRAY_A
        );
        $items = array();
        foreach ((array) $rows as $row) {
            if (count($items) >= 5) {
                break;
            }
            $state      = strtoupper((string) $row['state']);
            $profile_url = kop_search_inspection_page_url($row['id'], $row['facility_name'], $state);
            $state_page = $state ? get_page_by_path(strtolower($state) . '-reports') : null;
            if ($profile_url === '' && !$state_page) {
                continue; // no public page for this state's reports
            }
            $items[] = array(
                'title' => $row['facility_name'],
                'url'   => $profile_url !== '' ? $profile_url : add_query_arg('search', rawurlencode($row['facility_name']), get_permalink($state_page)),
                'meta'  => $state,
            );
        }
        if ($items) {
            $groups[] = array('key' => 'inspections', 'label' => 'Inspection records', 'items' => $items);
        }

        // Extracted inspection PDF text is not searched here: it is slow, so
        // callers fetch it on its own (?part=reports on the REST route).
    }

    // --- News submissions --------------------------------------------------
    if (kop_asl_table_exists('news_submissions')) {
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT article_title, alternate_title, article_url, publication_name FROM news_submissions
                 WHERE status IN ('approved','published')
                   AND (article_title LIKE %s OR alternate_title LIKE %s OR facilities_mentioned LIKE %s)
                 ORDER BY publication_date DESC LIMIT 5",
                $like, $like, $like
            ),
            ARRAY_A
        );
        $items = array();
        foreach ((array) $rows as $row) {
            if (empty($row['article_url'])) {
                continue;
            }
            $title   = !empty($row['alternate_title']) ? $row['alternate_title'] : $row['article_title'];
            $items[] = array(
                'title' => $title,
                'url'   => $row['article_url'],
                'meta'  => (string) $row['publication_name'],
            );
        }
        if ($items) {
            $groups[] = array('key' => 'news', 'label' => 'News coverage', 'items' => $items);
        }
    }

    // --- Documents (media library) -----------------------------------------
    $attachments = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT ID, post_title, post_mime_type FROM {$wpdb->posts}
             WHERE post_type = 'attachment' AND post_title LIKE %s
             ORDER BY post_date DESC LIMIT 5",
            $like
        ),
        ARRAY_A
    );
    // Words inside the document: the OCR text of news clippings (inc/news-clippings.php).
    $seen = array();
    foreach ((array) $attachments as $row) {
        $seen[(int) $row['ID']] = true;
    }
    $inside = array();
    if (function_exists('kop_clip_search_ids') && count($attachments) < 5) {
        foreach (kop_clip_search_ids($phrase, 5 - count($attachments)) as $aid) {
            if (isset($seen[$aid]) || get_post_status($aid) === false) {
                continue;
            }
            $inside[$aid] = true;
            $attachments[] = array('ID' => $aid, 'post_title' => get_the_title($aid), 'post_mime_type' => get_post_mime_type($aid));
        }
    }
    $items = array();
    foreach ((array) $attachments as $row) {
        $url = wp_get_attachment_url((int) $row['ID']);
        if (!$url) {
            continue;
        }
        $mime    = (string) $row['post_mime_type'];
        $meta    = $mime ? strtoupper(preg_replace('#^.*/#', '', $mime)) : '';
        if (isset($inside[(int) $row['ID']])) {
            $snippet = kop_clip_snippet(kop_clip_doc_text((int) $row['ID']), $phrase, 50);
            $meta    = trim($meta . ($snippet !== '' ? ' · "' . $snippet . '"' : ' · found in the text'));
        }
        $items[] = array(
            'title' => $row['post_title'] !== '' ? $row['post_title'] : basename($url),
            'url'   => $url,
            'meta'  => $meta,
        );
    }
    if ($items) {
        $groups[] = array('key' => 'documents', 'label' => 'Documents & media', 'items' => $items);
    }

    // --- Addresses ---------------------------------------------------------
    $addresses_table  = $wpdb->prefix . 'kop_addresses';
    $fac_addr_table   = $wpdb->prefix . 'kop_facility_addresses';
    if (kop_asl_table_exists($addresses_table)) {
        $has_join  = kop_asl_table_exists($fac_addr_table);
        $index_url = kop_location_index_url();
        $rows      = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, street, city, state, zip FROM `{$addresses_table}`
                 WHERE street LIKE %s OR city LIKE %s OR zip LIKE %s
                 LIMIT 4",
                $like, $like, $like
            ),
            ARRAY_A
        );
        $items = array();
        foreach ((array) $rows as $row) {
            $title = implode(', ', array_filter(array($row['street'], $row['city'], trim($row['state'] . ' ' . $row['zip']))));
            $facilities = array();
            if ($has_join) {
                $facilities = $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT DISTINCT facility FROM `{$fac_addr_table}` WHERE address_id = %d LIMIT 3",
                        (int) $row['id']
                    )
                );
            }
            $first_facility = $facilities ? (string) $facilities[0] : '';
            $profile_url = $first_facility !== '' ? kop_search_record_page_url($first_facility) : '';
            $items[] = array(
                'title' => $title,
                'url'   => $profile_url !== '' ? $profile_url : (($first_facility && $index_url)
                    ? add_query_arg('search', rawurlencode($first_facility), $index_url)
                    : add_query_arg('s', rawurlencode($title), home_url('/'))),
                'meta'  => $facilities ? implode(', ', $facilities) : 'Address record',
            );
        }
        if ($items) {
            $groups[] = array('key' => 'addresses', 'label' => 'Addresses', 'items' => $items);
        }
    }

    // --- Glossary (inc/glossary-store.php) -------------------------
    if (function_exists('kop_glossary_search')) {
        $items = array();
        foreach (kop_glossary_search($phrase, 5) as $hit) {
            $items[] = array('title' => $hit['term'], 'url' => $hit['url'], 'meta' => $hit['section']);
        }
        if ($items) {
            $groups[] = array('key' => 'glossary', 'label' => 'Glossary', 'items' => $items);
        }
    }

    // --- WP pages & posts --------------------------------------------------
    $wp_query = new WP_Query(array(
        's'              => $phrase,
        'post_type'      => array('page', 'post'),
        'post_status'    => 'publish',
        'posts_per_page' => 4,
        'no_found_rows'  => true,
    ));
    $items = array();
    foreach ($wp_query->posts as $post) {
        $items[] = array(
            'title' => get_the_title($post),
            'url'   => get_permalink($post),
            'meta'  => $post->post_type === 'page' ? 'Page' : 'Post',
        );
    }
    if ($items) {
        $groups[] = array('key' => 'site', 'label' => 'Site pages', 'items' => $items);
    }

    // --- Suggested edits (admins only; needs the wp_rest nonce) ------------
    if (current_user_can('manage_options') && kop_asl_table_exists('suggested_edits')) {
        $admin_url = kop_asl_page_url_by_template('page-admin-data.php');
        $rows      = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT master_id, status, created_at FROM suggested_edits
                 WHERE master_id LIKE %s OR edited_json_data LIKE %s
                 ORDER BY created_at DESC LIMIT 4",
                $like, $like
            ),
            ARRAY_A
        );
        $items = array();
        foreach ((array) $rows as $row) {
            $items[] = array(
                'title' => $row['master_id'],
                'url'   => $admin_url ? add_query_arg('search', rawurlencode($row['master_id']), $admin_url) : admin_url(),
                'meta'  => ucfirst((string) $row['status']) . ' suggestion',
            );
        }
        if ($items) {
            $groups[] = array('key' => 'suggestions', 'label' => 'Suggested edits (admin)', 'items' => $items);
        }
    }

    return $groups;
}

/**
 * Search extracted report text, summaries and structured citation fields.
 *
 * A LIKE over every report's full text (~480 MB) takes about 7 seconds on
 * the host, so results are cached per phrase for 12 hours (the scrapers add
 * reports nightly) and the search bar and page load them after the rest.
 */
function kop_global_search_inspection_text_matches($phrase, $limit = 5) {
    global $wpdb;

    if (strlen(trim((string)$phrase)) < 4 || !kop_asl_table_exists('inspection_reports') || !kop_asl_table_exists('inspection_facilities')) {
        return array();
    }

    $cache_key = 'kop_gs_reports_v2_' . md5(strtolower(trim((string)$phrase)) . '|' . (int)$limit);
    $cached = get_transient($cache_key);
    if (is_array($cached)) {
        return $cached;
    }

    $like = '%' . $wpdb->esc_like(trim((string)$phrase)) . '%';
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT f.id AS inspection_id, f.facility_name, f.state, r.report_date
           FROM inspection_reports r
           JOIN inspection_facilities f ON f.id = r.facility_id
          WHERE r.raw_content LIKE %s OR r.summary LIKE %s OR r.categories_json LIKE %s
          ORDER BY r.report_date DESC
          LIMIT %d",
        $like, $like, $like, max(1, (int)$limit)
    ), ARRAY_A);

    $items = array();
    foreach ((array)$rows as $row) {
        $facility = (string)$row['facility_name'];
        $state = strtoupper((string)$row['state']);
        $profile_url = kop_search_inspection_page_url($row['inspection_id'], $facility, $state);
        $state_page = $state ? get_page_by_path(strtolower($state) . '-reports') : null;
        $url = $profile_url ?: ($state_page ? add_query_arg('search', rawurlencode($facility), get_permalink($state_page)) : '');
        if ($url === '') continue;
        $meta = array_filter(array('Inspection report text', $state, (string)$row['report_date']));
        $items[] = array('title' => $facility, 'url' => $url, 'meta' => implode(' · ', $meta));
    }
    set_transient($cache_key, $items, 12 * HOUR_IN_SECONDS);
    return $items;
}

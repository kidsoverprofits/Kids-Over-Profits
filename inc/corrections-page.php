<?php
/**
 * /corrections/: the public list of corrections to facility and company
 * records, newest first, as they are logged (inc/record-corrections.php).
 *
 *   routing   a route like /site-map/: /corrections/, ?record=facility-123 or
 *             company-45 for one record, ?pg=2 for older rows
 *   feed      GET kop/v1/corrections (?record=, ?since=YYYY-MM-DD, ?page=) as JSON;
 *             the open data build reads kop_corrections_public_rows() too
 *   fresh     every logged correction purges the page (LiteSpeed) at the end of
 *             the request, so the list is never older than the last change
 *   admins    see a Hide button on each row (a row that carried something
 *             private); a hidden row leaves the page, the feed and open data,
 *             and Show puts it back (POST kop/v1/corrections/hide)
 *
 * Never shown: who made the change, rows taken back by an Undo, hidden rows.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('KOP_CORRECTIONS_REWRITE_VERSION')) {
    define('KOP_CORRECTIONS_REWRITE_VERSION', '1');
}
if (!defined('KOP_CORRECTIONS_PER_PAGE')) {
    define('KOP_CORRECTIONS_PER_PAGE', 50);
}

function kop_corrections_base() {
    return apply_filters('kop_corrections_base', 'corrections');
}

function kop_corrections_url(array $args = array()) {
    $url = home_url('/' . kop_corrections_base() . '/');
    return $args ? add_query_arg($args, $url) : $url;
}

/** The page link for one record's corrections. */
function kop_corrections_record_url($kind, $id) {
    return kop_corrections_url(array('record' => ($kind === 'company' ? 'company' : 'facility') . '-' . (int) $id));
}

add_action('init', function () {
    add_rewrite_rule('^' . preg_quote(kop_corrections_base(), '#') . '/?$', 'index.php?kop_corrections=1', 'top');
    if (get_option('kop_corrections_rewrite') !== KOP_CORRECTIONS_REWRITE_VERSION) {
        flush_rewrite_rules(false);
        update_option('kop_corrections_rewrite', KOP_CORRECTIONS_REWRITE_VERSION);
    }
}, 30);

add_filter('query_vars', function ($vars) {
    $vars[] = 'kop_corrections';
    return $vars;
});

function kop_corrections_is_request($query = null) {
    if ($query === null) return function_exists('get_query_var') && (string) get_query_var('kop_corrections') === '1';
    return (string) $query->get('kop_corrections') === '1';
}

function kop_corrections_is_page() {
    return isset($GLOBALS['kop_corrections_page']) && is_array($GLOBALS['kop_corrections_page']);
}

add_action('pre_get_posts', function ($query) {
    if (is_admin() || !$query->is_main_query() || !kop_corrections_is_request($query)) return;
    $query->is_home = false;
    $query->is_posts_page = false;
    $query->set('posts_per_page', 1);
    $query->set('no_found_rows', true);
});

add_filter('posts_pre_query', function ($posts, $query) {
    if (is_admin() || !$query->is_main_query() || !kop_corrections_is_request($query)) return $posts;
    return array();
}, 10, 2);

add_filter('pre_handle_404', function ($preempt, $query) {
    return kop_corrections_is_request($query) ? true : $preempt;
}, 10, 2);

add_action('template_redirect', function () {
    if (!kop_corrections_is_request()) return;
    $record = kop_corrections_parse_record(isset($_GET['record']) ? (string) wp_unslash($_GET['record']) : '');
    $page = max(1, (int) ($_GET['pg'] ?? 1));
    $admin = current_user_can('manage_options');
    $GLOBALS['kop_corrections_page'] = kop_corrections_public_rows($record, $page, KOP_CORRECTIONS_PER_PAGE, '', $admin)
        + array('record' => $record, 'admin' => $admin);
    if ($admin) {
        do_action('litespeed_control_set_nocache', 'kop corrections: admin view with Hide buttons');
    }
    status_header(200);
}, 0);

add_filter('template_include', function ($template) {
    if (!kop_corrections_is_page()) return $template;
    $own = get_stylesheet_directory() . '/templates/corrections.php';
    return file_exists($own) ? $own : $template;
}, 99);

add_filter('body_class', function ($classes) {
    if (kop_corrections_is_page()) $classes[] = 'kop-corrections-page';
    return $classes;
});

add_action('wp_enqueue_scripts', function () {
    if (!kop_corrections_is_page()) return;
    $dir = get_stylesheet_directory();
    $uri = get_stylesheet_directory_uri();
    foreach (array('site-map', 'corrections') as $name) {
        $css = $dir . '/css/' . $name . '.css';
        if (file_exists($css)) wp_enqueue_style('kop-' . $name, $uri . '/css/' . $name . '.css', array('kop-colors'), filemtime($css));
    }
    if (current_user_can('manage_options') && file_exists($dir . '/js/corrections.js')) {
        wp_enqueue_script('kop-corrections', $uri . '/js/corrections.js', array(), filemtime($dir . '/js/corrections.js'), true);
        wp_localize_script('kop-corrections', 'KOP_CORRECTIONS', array(
            'hideUrl' => rest_url('kop/v1/corrections/hide'),
            'nonce'   => wp_create_nonce('wp_rest'),
        ));
    }
}, 20);

function kop_corrections_summary() {
    return 'Every correction to a program or company record on Kids Over Profits: what a record said before, what it says now, and the source, listed as each change is made.';
}

add_filter('pre_get_document_title', function ($title) {
    return kop_corrections_is_page() ? 'Corrections | ' . get_bloginfo('name') : $title;
}, 20);
add_filter('wpseo_title', function ($title) {
    return kop_corrections_is_page() ? 'Corrections | ' . get_bloginfo('name') : $title;
}, 20);
add_filter('wpseo_metadesc', function ($desc) {
    return kop_corrections_is_page() ? kop_corrections_summary() : $desc;
}, 20);
add_filter('wpseo_canonical', function ($url) {
    return kop_corrections_is_page() ? kop_corrections_url() : $url;
}, 20);

/* ---- Reading the log ------------------------------------------------------------------- */

/** The table exists: its installer (inc/record-corrections.php) sets the option only once it does. */
function kop_corrections_ready() {
    return function_exists('get_option') && get_option('kop_corrections_db') === KOP_CORRECTIONS_DB_VERSION;
}

/** "facility-123" / "company-45" => [kind, id], or null. */
function kop_corrections_parse_record($s) {
    if (!preg_match('/^(facility|company)-(\d+)$/', trim((string) $s), $m)) return null;
    return array($m[1], (int) $m[2]);
}

/**
 * The rows readers see: neither undone nor hidden, newest first.
 * Returns rows, total, page, pages.
 */
function kop_corrections_public_rows($record = null, $page = 1, $per = 50, $since = '', $admin = false) {
    global $wpdb;
    $t = kop_corrections_table();
    $out = array('rows' => array(), 'total' => 0, 'page' => (int) $page, 'pages' => 0);
    if (!kop_corrections_ready()) return $out;
    // An admin also sees the rows hidden from readers, to put one back.
    $where = "undone_at IS NULL AND change_kind <> 'added'" . ($admin ? '' : ' AND hidden = 0');
    $args = array();
    if (is_array($record)) {
        $where .= ' AND record_kind = %s AND record_id = %d';
        $args[] = $record[0];
        $args[] = (int) $record[1];
    }
    if ($since !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $since)) {
        $where .= ' AND created_at >= %s';
        $args[] = substr($since, 0, 19);
    }
    $count_sql = "SELECT COUNT(*) FROM $t WHERE $where";
    $out['total'] = (int) $wpdb->get_var($args ? $wpdb->prepare($count_sql, $args) : $count_sql);
    $out['pages'] = $per > 0 ? (int) ceil($out['total'] / $per) : 1;
    $sql = "SELECT id, record_kind, record_id, record_name, field, field_label, change_kind, before_value, after_value,
                   source_label, source_url, via, created_at, hidden
            FROM $t WHERE $where ORDER BY created_at DESC, id DESC";
    if ($per > 0) {
        $sql .= ' LIMIT %d OFFSET %d';
        $args[] = (int) $per;
        $args[] = (int) (max(1, (int) $page) - 1) * (int) $per;
    }
    $rows = (array) $wpdb->get_results($args ? $wpdb->prepare($sql, $args) : $sql, ARRAY_A);
    foreach ($rows as $r) {
        $row = kop_corrections_public_row($r);
        if ($admin) $row['hidden'] = !empty($r['hidden']);
        $out['rows'][] = $row;
    }
    return $out;
}

/** One row as the page, the feed and open data give it. */
function kop_corrections_public_row(array $r) {
    $kind = (string) $r['record_kind'];
    $id = (int) $r['record_id'];
    $page = '';
    if ($kind === 'company') {
        $page = function_exists('kop_operator_page_url') ? (string) kop_operator_page_url($id) : '';
    } elseif (function_exists('kop_facility_page_url_quick')) {
        $page = (string) kop_facility_page_url_quick($id);
    }
    $when = (string) $r['created_at'];
    return array(
        'id'           => (int) $r['id'],
        'date'         => $when !== '' ? gmdate('Y-m-d\TH:i:s\Z', strtotime($when . ' UTC')) : '',
        'record_kind'  => $kind,
        'record_id'    => $id,
        'record_name'  => (string) $r['record_name'],
        'record_url'   => $page,
        'field'        => (string) $r['field_label'],
        'change'       => (string) $r['change_kind'],
        'before'       => (string) $r['before_value'],
        'after'        => (string) $r['after_value'],
        'how'          => kop_corrections_via_label((string) $r['via']),
        'source'       => (string) $r['source_label'],
        'source_url'   => (string) $r['source_url'],
    );
}

/**
 * How many corrections readers can see on one record, for the "Corrections to
 * this record" link in the footer of its page and in the app (0 = no link).
 */
function kop_corrections_count($kind, $id) {
    global $wpdb;
    $t = kop_corrections_table();
    if (!kop_corrections_ready() || (int) $id <= 0) return 0;
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $t WHERE record_kind = %s AND record_id = %d AND undone_at IS NULL AND hidden = 0 AND change_kind <> 'added'",
        $kind === 'company' ? 'company' : 'facility', (int) $id));
}

/** The footer link's words: "Corrections to this record (3)", or '' when there are none. */
function kop_corrections_link_label($count) {
    return (int) $count > 0 ? 'Corrections to this record (' . (int) $count . ')' : '';
}

/** The sentence for one row: what the record said and what it says now. */
function kop_corrections_change_words(array $row) {
    switch ($row['change']) {
        case 'removed':
            return array('Removed', $row['before'], '');
        case 'moved':
            return array('Moved', $row['before'], $row['after']);
        case 'merged':
            return array('Same program', $row['before'], $row['after']);
        default:
            return array('Changed', $row['before'], $row['after']);
    }
}

/* ---- Freshness ------------------------------------------------------------------------- */

add_action('shutdown', function () {
    if (empty($GLOBALS['kop_corrections_dirty'])) return;
    do_action('litespeed_purge_url', kop_corrections_url());
});

/* ---- REST ------------------------------------------------------------------------------ */

add_action('rest_api_init', function () {
    register_rest_route('kop/v1', '/corrections', array(
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => function (WP_REST_Request $req) {
            $record = kop_corrections_parse_record((string) $req->get_param('record'));
            $page = max(1, (int) ($req->get_param('page') ?: 1));
            $data = kop_corrections_public_rows($record, $page, 100, (string) $req->get_param('since'));
            return rest_ensure_response(array(
                'about'   => kop_corrections_summary(),
                'page_url'=> kop_corrections_url(),
                'license' => defined('KOP_OPEN_DATA_LICENSE') ? KOP_OPEN_DATA_LICENSE : '',
            ) + $data);
        },
    ));
    register_rest_route('kop/v1', '/corrections/hide', array(
        'methods'             => 'POST',
        'permission_callback' => function () { return current_user_can('manage_options'); },
        'callback'            => function (WP_REST_Request $req) {
            global $wpdb;
            $id = (int) $req->get_param('id');
            $hide = (bool) $req->get_param('hidden');
            $user = wp_get_current_user();
            $done = $wpdb->update(kop_corrections_table(), array(
                'hidden'      => $hide ? 1 : 0,
                'hidden_by'   => $hide ? (string) $user->user_login : '',
                'hidden_note' => $hide ? mb_substr(sanitize_text_field((string) $req->get_param('note')), 0, 255) : '',
            ), array('id' => $id));
            if ($done === false) return new WP_Error('kop_corrections', 'That row could not be changed.', array('status' => 500));
            do_action('litespeed_purge_url', kop_corrections_url());
            return rest_ensure_response(array('ok' => true, 'id' => $id, 'hidden' => $hide));
        },
    ));
});

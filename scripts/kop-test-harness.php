<?php
/**
 * WordPress stubs and a $wpdb over PDO/SQLite for the offline page tests
 * (scripts/test-facility-pages.php, scripts/test-operator-pages.php).
 *
 * Set $db_path before requiring this file. It loads the theme modules the
 * generated pages need and leaves $wpdb in $GLOBALS; nothing is written to
 * the mirror.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

error_reporting(E_ALL);
set_error_handler(function ($no, $str, $file, $line) {
    // An @-silenced call (a scratch copy's @unlink at shutdown, still open on Windows) stays silent, as in production.
    if (!(error_reporting() & $no)) return false;
    throw new ErrorException($str, 0, $no, $file, $line);
});

// ---------------------------------------------------------------------------
// WordPress stubs
// ---------------------------------------------------------------------------

define('ABSPATH', dirname(__DIR__) . '/');
define('ARRAY_A', 'ARRAY_A');
define('ARRAY_N', 'ARRAY_N');
define('OBJECT', 'OBJECT');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);
define('WEEK_IN_SECONDS', 604800);

$GLOBALS['kop_test_query_vars'] = array();
$GLOBALS['kop_test_transients'] = array();
$GLOBALS['kop_test_status'] = 0;

class KOP_Test_Redirect extends Exception {
    public $url;
    public $status;
    public function __construct($url, $status) { parent::__construct("redirect $status -> $url"); $this->url = $url; $this->status = $status; }
}

function add_action() {}
function add_filter() {}
function remove_filter() {}
function has_action() { return false; }
function do_action() {}
// A test sets $GLOBALS['kop_test_filters'][tag] to what that filter returns.
function apply_filters($tag, $value) { return array_key_exists($tag, $GLOBALS['kop_test_filters'] ?? array()) ? $GLOBALS['kop_test_filters'][$tag] : $value; }
function register_rest_route() {}
function rest_ensure_response($v) { return $v; }
function rest_url($path = '') { return 'https://example.test/wp-json/' . ltrim($path, '/'); }
function home_url($path = '') { return 'https://example.test' . ($path === '' ? '' : '/' . ltrim($path, '/')); }
function admin_url($path = '') { return home_url('wp-admin/' . $path); }
function site_url($path = '') { return home_url($path); }
function get_stylesheet_directory() { return dirname(__DIR__); }
function get_stylesheet_directory_uri() { return 'https://example.test/theme'; }
function trailingslashit($s) { return rtrim((string) $s, '/\\') . '/'; }
function untrailingslashit($s) { return rtrim((string) $s, '/\\'); }
function sanitize_text_field($s) { return is_string($s) ? trim(strip_tags($s)) : $s; }
function remove_accents($s) {
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $s);
    return $t === false ? preg_replace('/[^\x20-\x7E]/', '', (string) $s) : $t;
}
function sanitize_title($s) {
    $s = remove_accents(strip_tags((string) $s));
    $s = strtolower($s);
    $s = preg_replace('/&[a-z]+;/', '', $s);
    $s = preg_replace("/['\x{2018}\x{2019}]/u", '', $s);   // WordPress drops apostrophes: "Camp O'Neal" -> camp-oneal
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
}
function sanitize_html_class($s) { return preg_replace('/[^A-Za-z0-9_-]/', '', (string) $s); }
function esc_url_raw($s) { return $s; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return esc_html($s); }
function esc_url($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function wp_parse_url($url, $component = -1) { return parse_url((string) $url, $component); }
function add_query_arg($key, $value = null, $url = null) {
    if (is_array($key)) { $pairs = $key; $url = (string) $value; } else { $pairs = array($key => $value); }
    $q = array();
    foreach ($pairs as $k => $v) $q[] = rawurlencode((string) $k) . '=' . (string) $v;
    return $url . (strpos($url, '?') === false ? '?' : '&') . implode('&', $q);
}
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function wp_list_pluck($list, $field) {
    $out = array();
    foreach ((array) $list as $k => $item) $out[$k] = is_object($item) ? ($item->$field ?? null) : ($item[$field] ?? null);
    return $out;
}
function is_wp_error($t) { return $t instanceof WP_Error; }
function current_time($type = 'mysql') { return $type === 'timestamp' ? time() : gmdate('Y-m-d H:i:s'); }
function absint($v) { return abs((int) $v); }
function wp_cache_get() { return false; }
function wp_cache_set() { return true; }
function get_transient($k) { return $GLOBALS['kop_test_transients'][$k] ?? false; }
function set_transient($k, $v, $ttl = 0) { $GLOBALS['kop_test_transients'][$k] = $v; return true; }
function delete_transient($k) { unset($GLOBALS['kop_test_transients'][$k]); return true; }
$GLOBALS['kop_test_options'] = array();
function get_option($name, $default = false) {
    if (array_key_exists($name, $GLOBALS['kop_test_options'])) return $GLOBALS['kop_test_options'][$name];
    if ($name === 'kop_data_model_areas') return array('location_pages', 'program_index', 'search', 'homepage_stats', 'facility_profiles');
    if ($name === 'date_format') return 'F j, Y';
    return $default;
}
// Stored only for a test on a scratch copy (kop_test_wpdb_writes); a no-op everywhere else, as before.
function update_option($name = '', $value = null) { if (!empty($GLOBALS['kop_test_wpdb_writes'])) $GLOBALS['kop_test_options'][$name] = $value; return true; }
if (!function_exists('delete_option')) {
    function delete_option($name = '') { unset($GLOBALS['kop_test_options'][$name]); return true; }
}
/* Only the pages the templates actually look up by slug. Returning null for
 * everything used to mean the facility page's "where to report this" callout
 * was never rendered by this harness at all, so a break in it would have gone
 * unnoticed until it reached the site. */
function get_page_by_path($slug = '') {
    if ($slug === 'report-abuse') return (object) array('ID' => 1, 'post_name' => 'report-abuse');
    if (!empty($GLOBALS['kop_test_search_report_pages']) && preg_match('/^[a-z]{2}-reports$/', (string)$slug)) {
        return (object) array('ID' => 2, 'post_name' => $slug);
    }
    return null;
}
function get_permalink($post = null) { return is_object($post) && isset($post->post_name) ? home_url('/' . $post->post_name . '/') : ''; }
function get_posts($args = array()) {
    global $wpdb;
    // Research documents tagged with a facility or a parent company
    // (kop_facility_pages_research_tagged).
    $mq = $args['meta_query'][0] ?? null;
    if (is_array($mq) && in_array($mq['key'] ?? '', array('kop_research_facilities', 'kop_research_operators'), true)) {
        $values = array_map('strval', (array) $mq['value']);
        if (!$values) return array();
        $in = implode(',', array_fill(0, count($values), '%s'));
        return $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT p.ID, p.post_title, p.post_excerpt FROM wpdl_posts p JOIN wpdl_postmeta m ON m.post_id = p.ID
              WHERE m.meta_key = %s AND m.meta_value IN ($in) AND p.post_type = 'attachment' ORDER BY p.post_date DESC",
            array_merge(array($mq['key']), $values)
        ));
    }
    // A document library's files (kop_get_attachments_in_folder_ids).
    if (($args['post_type'] ?? '') === 'attachment' && !empty($args['post__in'])) {
        $ids = array_map('intval', (array) $args['post__in']);
        $in = implode(',', array_fill(0, count($ids), '%d'));
        return $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_title, post_name, post_mime_type FROM wpdl_posts WHERE post_type = 'attachment' AND ID IN ($in) ORDER BY post_title",
            $ids
        ));
    }
    if (($args['meta_key'] ?? '') !== '_wp_page_template') return array();
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT p.ID, p.post_name, p.post_title FROM wpdl_posts p JOIN wpdl_postmeta m ON m.post_id = p.ID AND m.meta_key = '_wp_page_template'
          WHERE m.meta_value = %s AND p.post_status = 'publish' AND p.post_type IN ('post','page') ORDER BY p.ID",
        $args['meta_value']
    ));
    return $rows;
}
function get_post_meta($id, $key = '', $single = false) {
    global $wpdb;
    // An explicit $single = false asks for every row, as in WordPress.
    if (func_num_args() >= 3 && !$single) {
        return $wpdb->get_col($wpdb->prepare('SELECT meta_value FROM wpdl_postmeta WHERE post_id = %d AND meta_key = %s ORDER BY meta_id', $id, $key));
    }
    $v =$wpdb->get_var($wpdb->prepare('SELECT meta_value FROM wpdl_postmeta WHERE post_id = %d AND meta_key = %s LIMIT 1', $id, $key));
    if ($v === null) return '';
    // Arrays come back unserialized, as WordPress returns them.
    if (is_string($v) && preg_match('/^a:\d+:\{/', $v)) {
        $u = @unserialize($v, array('allowed_classes' => false));
        if ($u !== false) return $u;
    }
    return $v;
}
function get_post($id) {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT ID, post_title, post_excerpt, post_name, post_content, post_modified, post_status, post_type, post_date_gmt FROM wpdl_posts WHERE ID = %d', $id)) ?: null;
}
// A post printed inside another template (a merged Facility Profile on its facility page).
if (!function_exists('setup_postdata')) { function setup_postdata($post) { $GLOBALS['post'] = $post; $GLOBALS['page'] = 1; $GLOBALS['pages'] = array((string) ($post->post_content ?? '')); return true; } }
if (!function_exists('wp_reset_postdata')) { function wp_reset_postdata() {} }
if (!function_exists('the_content')) { function the_content() { echo isset($GLOBALS['post']->post_content) ? $GLOBALS['post']->post_content : ''; } }
if (!function_exists('get_the_post_thumbnail')) { function get_the_post_thumbnail() { return ''; } }
if (!function_exists('get_the_modified_date')) {
function get_the_modified_date($format = '', $post = null) {
    $t = strtotime((string) ($post->post_modified ?? '')) ?: time();
    return date($format === 'c' ? 'c' : 'F j, Y', $t);
}
}
if (!function_exists('edit_post_link')) { function edit_post_link() {} }
if (!function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($s) { return trim(strip_tags((string) preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s))); } }
if (!function_exists('wp_kses_post')) { function wp_kses_post($s) { return (string) $s; } }
if (!function_exists('wp_trim_words')) {
    function wp_trim_words($text, $num_words = 55, $more = null) {
        $words = preg_split('/\s+/', trim(wp_strip_all_tags($text)), -1, PREG_SPLIT_NO_EMPTY);
        return count($words) > $num_words ? implode(' ', array_slice($words, 0, $num_words)) . ($more ?? '&hellip;') : implode(' ', $words);
    }
}
function _prime_post_caches() {}
function wp_get_attachment_url($id) {
    $file = get_post_meta($id, '_wp_attached_file', true);
    return $file === '' ? false : home_url('wp-content/uploads/' . ltrim($file, '/'));
}
function get_the_title() { return ''; }
function has_post_thumbnail() { return false; }
function wp_next_scheduled() { return true; }
function wp_schedule_event() {}
function wp_schedule_single_event() {}
function spawn_cron() {}
function wp_verify_nonce() { return true; }
function wp_create_nonce() { return 'nonce'; }
function current_user_can() { return false; }
function is_user_logged_in() { return false; }
function is_admin() { return false; }
function get_bloginfo() { return 'KOP'; }
function get_query_var($k, $d = '') { return $GLOBALS['kop_test_query_vars'][$k] ?? $d; }
function status_header($code) { $GLOBALS['kop_test_status'] = (int) $code; }
function nocache_headers() {}
function wp_safe_redirect($url, $status = 302) { throw new KOP_Test_Redirect($url, $status); }
function date_i18n($format, $ts = null) { return date($format, $ts ?? time()); }
function shortcode_exists() { return false; }
function do_shortcode($s) { return ''; }
function get_header() { echo "<!doctype html><html><head><meta charset=\"utf-8\"><link rel=\"stylesheet\" href=\"../../css/colors.css\"><link rel=\"stylesheet\" href=\"../../css/facility-profile.css\"></head><body>\n"; }
function get_footer() { echo "\n</body></html>\n"; }
class WP_Error {
    public $code; public $message; public $data;
    public function __construct($code = '', $message = '', $data = null) { $this->code = $code; $this->message = $message; $this->data = $data; }
    public function get_error_message() { return $this->message; }
}
class WP_REST_Server { const READABLE = 'GET'; const CREATABLE = 'POST'; const EDITABLE = 'POST'; const DELETABLE = 'DELETE'; }
class WP_Query { public $is_404 = false; public $posts = array(); public function set_404() { $this->is_404 = true; } }

/** $wpdb over PDO/SQLite: WordPress-style prepare(), MySQL SHOW TABLES rewritten. */
class wpdb {
    public $prefix = 'wpdl_';
    public $posts = 'wpdl_posts';
    public $postmeta = 'wpdl_postmeta';
    public $last_error = '';
    public $queries = 0;
    public $insert_id = 0;
    private $pdo;
    public function __construct(PDO $pdo) { $this->pdo = $pdo; }
    public function suppress_errors($suppress = true) { return false; }
    public function prepare($query, ...$args) {
        if (count($args) === 1 && is_array($args[0])) $args = array_values($args[0]);
        $i = 0;
        $pdo = $this->pdo;
        $query = str_replace('%%', "\0PCT\0", $query);
        $out = preg_replace_callback('/%[sdfF]/', function ($m) use (&$i, $args, $pdo) {
            $v = $args[$i++] ?? '';
            if ($m[0] === '%d') return (string) (int) $v;
            if ($m[0] === '%f' || $m[0] === '%F') return (string) (float) $v;
            return $pdo->quote((string) $v);
        }, $query);
        return str_replace("\0PCT\0", '%', $out);
    }
    private function rows($sql) {
        $this->queries++;
        if (preg_match("/^\s*SHOW TABLES LIKE\s+('[^']*')/i", $sql, $m)) {
            // An attached database's tables count too (a scratch copy over the mirror: scripts/test-wiki-auto-updates.php).
            $masters = array('sqlite_master');
            foreach ($this->pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC) as $db) {
                if (!in_array($db['name'], array('main', 'temp'), true)) $masters[] = '"' . $db['name'] . '".sqlite_master';
            }
            $sql = implode(' UNION ', array_map(function ($t) use ($m) { return "SELECT name FROM $t WHERE type = 'table' AND name LIKE $m[1]"; }, $masters));
        } elseif (preg_match('/^\s*SHOW COLUMNS FROM\s+`?(\w+)`?\s*$/i', $sql, $m)) {
            $sql = "SELECT name AS Field FROM pragma_table_info('$m[1]')";
        }
        try {
            $st = $this->pdo->query($sql);
            return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : array();
        } catch (Throwable $e) {
            $this->last_error = $e->getMessage();
            fwrite(STDERR, "SQL error: {$e->getMessage()}\n  " . substr($sql, 0, 300) . "\n");
            return array();
        }
    }
    public function get_results($sql, $output = OBJECT) {
        $rows = $this->rows($sql);
        if ($output === ARRAY_A) return $rows;
        if ($output === ARRAY_N) return array_map('array_values', $rows);
        return array_map(function ($r) { return (object) $r; }, $rows);
    }
    public function get_row($sql, $output = OBJECT, $y = 0) { $rows = $this->get_results($sql, $output); return $rows[$y] ?? null; }
    public function get_var($sql, $x = 0, $y = 0) { $rows = $this->rows($sql); if (!isset($rows[$y])) return null; $v = array_values($rows[$y]); return $v[$x] ?? null; }
    public function get_col($sql, $x = 0) { $out = array(); foreach ($this->rows($sql) as $r) { $v = array_values($r); $out[] = $v[$x] ?? null; } return $out; }
    public function esc_like($s) { return addcslashes((string) $s, '_%\\'); }
    public function query($sql) { return empty($GLOBALS['kop_test_wpdb_writes']) ? 0 : $this->write($sql, array()); }
    // Writes run only for a test that set $GLOBALS['kop_test_wpdb_writes'] on a scratch copy
    // (scripts/test-review-inbox.php); everywhere else they do nothing, so tmp/prod.sqlite stays as synced.
    private function write($sql, array $vals) {
        if (empty($GLOBALS['kop_test_wpdb_writes'])) return false;
        try {
            $st = $this->pdo->prepare($sql);
            $st->execute($vals);
            return $st->rowCount();
        } catch (Throwable $e) {
            $this->last_error = $e->getMessage();
            return false;
        }
    }
    public function insert($table, array $data) {
        $n = $this->write("INSERT INTO `$table` (`" . implode('`, `', array_keys($data)) . '`) VALUES (' . implode(', ', array_fill(0, count($data), '?')) . ')', array_values($data));
        if ($n) $this->insert_id = (int) $this->pdo->lastInsertId();
        return $n;
    }
    public function update($table, array $data, array $where) {
        $set = implode(', ', array_map(function ($k) { return "`$k` = ?"; }, array_keys($data)));
        $w = implode(' AND ', array_map(function ($k) { return "`$k` = ?"; }, array_keys($where)));
        return $this->write("UPDATE `$table` SET $set WHERE $w", array_merge(array_values($data), array_values($where)));
    }
    public function delete($table, array $where) {
        $w = implode(' AND ', array_map(function ($k) { return "`$k` = ?"; }, array_keys($where)));
        return $this->write("DELETE FROM `$table` WHERE $w", array_values($where));
    }
}

// Scratch copies left by earlier runs. On Windows a test's shutdown @unlink fails while a handle is still open
// (kop_seed_pdo() keeps the PDO in a static), so each run leaves a 200-450 MB kop-*.sqlite in %TEMP%; 60 of them
// filled the C: drive on 2026-10-20. Sweep the ones untouched for 2 hours (a test running now keeps its own; on
// Windows an open file refuses the unlink anyway).
foreach (glob(sys_get_temp_dir() . '/kop-*.sqlite*') ?: array() as $old) {
    if (realpath($old) === realpath($db_path)) continue;
    if (@filemtime($old) > time() - 2 * HOUR_IN_SECONDS) continue;
    @unlink($old);
}
// And this run's copy: a detached PowerShell deletes it once this process has exited and let go of the file.
// Only a kop-* copy in %TEMP%: many tests read tmp/prod.sqlite itself as $db_path, and deleting that wiped the
// mirror on 2026-10-20 (the junction carried the delete into kop-pipeline/tmp).
$kop_scratch_copy = basename($db_path) !== '' && strpos(basename($db_path), 'kop-') === 0
    && realpath(dirname($db_path)) === realpath(sys_get_temp_dir());
if (PHP_OS_FAMILY === 'Windows' && $kop_scratch_copy) {
    register_shutdown_function(function () use ($db_path) {
        if (!file_exists($db_path)) return;
        $p = str_replace("'", "''", $db_path);
        $ps = "for(\$i=0;\$i -lt 120;\$i++){Remove-Item -LiteralPath '$p','$p-journal' -Force -ErrorAction SilentlyContinue;"
            . "if(-not(Test-Path -LiteralPath '$p')){break};Start-Sleep -Milliseconds 500}";
        $h = @popen('start "" /B powershell -NoProfile -NonInteractive -WindowStyle Hidden -Command "' . $ps . '"', 'r');
        if ($h) pclose($h);
    });
}

$pdo = new PDO('sqlite:' . $db_path);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateFunction('REGEXP', function ($pattern, $value) {
    return preg_match('/' . str_replace('/', '\/', (string) $pattern) . '/', (string) $value) ? 1 : 0;
}, 2);
$wpdb = new wpdb($pdo);
$GLOBALS['wpdb'] = $wpdb;

require_once dirname(__DIR__) . '/inc/facility-store.php';
require_once dirname(__DIR__) . '/inc/facility-v2-readers.php';
require_once dirname(__DIR__) . '/inc/database.php';
require_once dirname(__DIR__) . '/inc/rest-api.php';
require_once dirname(__DIR__) . '/inc/country-rest-api.php';
require_once dirname(__DIR__) . '/inc/unsilenced-archive.php';
require_once dirname(__DIR__) . '/inc/survivor-archives.php';
if (!function_exists('wp_upload_dir')) {
    function wp_upload_dir($time = null, $create = true) { return array('basedir' => sys_get_temp_dir() . '/kop-uploads', 'baseurl' => 'https://example.test/wp-content/uploads'); }
}
require_once dirname(__DIR__) . '/inc/inspection-highlights.php';
require_once dirname(__DIR__) . '/inc/news-images.php';
require_once dirname(__DIR__) . '/inc/heal-archive.php';   // facility pages route heal-online.org links to Wayback
require_once dirname(__DIR__) . '/inc/facility-pages.php';
// Related-category records (related_facilities; kop_test_related_table(), scripts/kop-test-related.php, makes the table).
if (!function_exists('add_rewrite_rule')) { function add_rewrite_rule() {} }
if (!function_exists('flush_rewrite_rules')) { function flush_rewrite_rules() {} }
require_once dirname(__DIR__) . '/inc/related-facilities.php';
require_once dirname(__DIR__) . '/inc/profile-notes.php';
require_once dirname(__DIR__) . '/inc/facility-eras.php';
require_once dirname(__DIR__) . '/inc/operator-pages.php';
require_once dirname(__DIR__) . '/inc/operator-history.php';
// Year-by-year timelines on both kinds of page.
require_once dirname(__DIR__) . '/inc/profile-timeline.php';
require_once dirname(__DIR__) . '/inc/defer-folds.php';
// Loaded before the index is built: a facility the network map draws
// qualifies for a page, and the page lists its connections.
require_once dirname(__DIR__) . '/inc/network-map.php';
// The facility template asks this for the "where to report" deep link.
require_once dirname(__DIR__) . '/inc/reporting-directory.php';
// Facility and company prose links its first mentions to our pages.
require_once dirname(__DIR__) . '/inc/content-links.php';

// kop_test_related_table(): the related_facilities table for a test (and the young adult programs moved in).
require_once __DIR__ . '/kop-test-related.php';

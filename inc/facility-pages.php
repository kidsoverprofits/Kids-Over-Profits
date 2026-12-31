<?php
/**
 * Facility pages: a public profile page for every facility record that
 * holds more than a name and an address.
 *
 * URL: /facility/<slug>/ (kop_facility_pages_base()). The page is rendered
 * from facilities_v2 by templates/facility-page.php on each request, so it
 * never goes stale and nothing is written to wp_posts. Records that carry
 * only a name, an address and the default "Open" status have no page of
 * their own; their URL sends the visitor to the state or country hub.
 *
 * The hand-written Facility Profile posts (templates/single-facility-profile.php)
 * stay the canonical page for their facility: the generated URL 301s to them.
 * The ones in kop_facility_pages_merged_profiles() are the other way round:
 * the generated page prints the post's content as it stands and the post
 * 301s to it.
 *
 * Pieces, in file order:
 *   routing      rewrite rule, query var, the template_redirect handler
 *   index        slug <-> id map of the facilities that have a page (transient)
 *   eligibility  kop_facility_page_signals(): what counts as "meaningful"
 *   view model   kop_facility_page_data(): everything the template prints
 *   links        kop_facility_page_url() for cards, search and the sitemap
 *   sitemap      Yoast (facility-sitemap.xml) with a core-sitemaps fallback
 *
 * Every function is guarded with function_exists so the file can be loaded
 * by the offline test harness (scripts/test-facility-pages.php) next to
 * WordPress stubs.
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/choice-lists.php';   // checklist labels added at KOP Tools > Dropdown Lists

if (!defined('KOP_FACILITY_PAGES_REWRITE_VERSION')) {
    // Bump when the rewrite rule changes; the rules are re-flushed once.
    define('KOP_FACILITY_PAGES_REWRITE_VERSION', '1');
}

// ---------------------------------------------------------------------------
// Routing
// ---------------------------------------------------------------------------

if (!function_exists('kop_facility_pages_base')) {
    /** URL segment the pages live under ("facility"). */
    function kop_facility_pages_base() {
        return apply_filters('kop_facility_pages_base', 'facility');
    }
}

if (!function_exists('kop_facility_pages_register_rewrite')) {
    function kop_facility_pages_register_rewrite() {
        $base = kop_facility_pages_base();
        add_rewrite_rule('^' . preg_quote($base, '#') . '/([^/]+)/?$', 'index.php?kop_facility=$matches[1]', 'top');
        if (get_option('kop_facility_pages_rewrite') !== KOP_FACILITY_PAGES_REWRITE_VERSION) {
            flush_rewrite_rules(false);
            update_option('kop_facility_pages_rewrite', KOP_FACILITY_PAGES_REWRITE_VERSION);
        }
    }
    add_action('init', 'kop_facility_pages_register_rewrite', 30);
}

if (!function_exists('kop_facility_pages_query_vars')) {
    function kop_facility_pages_query_vars($vars) {
        $vars[] = 'kop_facility';
        return $vars;
    }
    add_filter('query_vars', 'kop_facility_pages_query_vars');
}

if (!function_exists('kop_facility_pages_requested_slug')) {
    /** The slug in the current request, or '' when this is not a facility page request. */
    function kop_facility_pages_requested_slug() {
        if (!function_exists('get_query_var')) return '';
        $slug = get_query_var('kop_facility');
        return is_string($slug) ? trim($slug) : '';
    }
}

if (!function_exists('kop_facility_pages_is_page')) {
    /** True while a facility page is being rendered (the view model is loaded). */
    function kop_facility_pages_is_page() {
        return !empty($GLOBALS['kop_facility_page']) && is_array($GLOBALS['kop_facility_page']);
    }
}

if (!function_exists('kop_facility_pages_pre_get_posts')) {
    /**
     * The request carries no post query var, so WordPress would treat it as
     * the blog home and load the latest posts. Unset the home flag and skip
     * the query; the page reads facilities_v2 instead.
     */
    function kop_facility_pages_pre_get_posts($query) {
        if (is_admin() || !$query->is_main_query()) return;
        if (trim((string) $query->get('kop_facility')) === '') return;
        $query->is_home = false;
        $query->is_posts_page = false;
        $query->set('posts_per_page', 1);
        $query->set('no_found_rows', true);
    }
    add_action('pre_get_posts', 'kop_facility_pages_pre_get_posts');
}

if (!function_exists('kop_facility_pages_posts_pre_query')) {
    function kop_facility_pages_posts_pre_query($posts, $query) {
        if (is_admin() || !$query->is_main_query()) return $posts;
        if (trim((string) $query->get('kop_facility')) === '') return $posts;
        return array();
    }
    add_filter('posts_pre_query', 'kop_facility_pages_posts_pre_query', 10, 2);
}

if (!function_exists('kop_facility_pages_pre_handle_404')) {
    /** An empty main query must not become a 404 here; the handler decides. */
    function kop_facility_pages_pre_handle_404($preempt, $query) {
        if (trim((string) $query->get('kop_facility')) !== '') return true;
        return $preempt;
    }
    add_filter('pre_handle_404', 'kop_facility_pages_pre_handle_404', 10, 2);
}

if (!function_exists('kop_facility_pages_route')) {
    /**
     * Resolve the requested slug and either load the view model, redirect,
     * or 404. Runs before the theme's slug redirect map has a chance to
     * misread the path (that map only looks at single-segment paths).
     */
    function kop_facility_pages_route() {
        $slug = kop_facility_pages_requested_slug();
        if ($slug === '') return;

        $index = kop_facility_pages_index();
        $id = 0;
        if (ctype_digit($slug)) {
            $id = (int) $slug;
        } else {
            $key = strtolower($slug);
            $id = isset($index['slugs'][$key]) ? (int) $index['slugs'][$key] : 0;
            if ($id === 0 && preg_match('/-(\d+)$/', $key, $m) && isset($index['ids'][(int) $m[1]])) {
                // A slug whose name part is stale still carries the id.
                $id = (int) $m[1];
            }
            // The address a record had before its name was corrected (old_slugs in the index): 301 below.
            if ($id === 0 && isset($index['old_slugs'][$key])) $id = (int) $index['old_slugs'][$key];
        }

        if ($id > 0 && isset($index['ids'][$id])) {
            $entry = $index['ids'][$id];
            if ($entry['editorial'] !== '') {
                wp_safe_redirect($entry['editorial'], 301);
                exit;
            }
            if ($slug !== $entry['slug']) {
                wp_safe_redirect(kop_facility_pages_url_for_slug($entry['slug']), 301);
                exit;
            }
            $data = kop_facility_page_data($id);
            if ($data) {
                $GLOBALS['kop_facility_page'] = $data;
                status_header(200);
                return;
            }
        } elseif ($id > 0) {
            // A real record without enough on file for a page of its own.
            $thin = kop_facility_pages_thin_target($id);
            if ($thin !== '') {
                wp_safe_redirect($thin, 302);
                exit;
            }
        } elseif ($id === 0) {
            // A record whose state was corrected (VisionQuest CA -> AZ, 2026-11-18) keeps its old address working.
            $moved = kop_facility_pages_moved_state_slug($slug, array_keys($index['slugs']));
            if ($moved !== '') {
                wp_safe_redirect(kop_facility_pages_url_for_slug($moved), 301);
                exit;
            }
        }

        // A record moved to the young adult programs page (inc/young-adult-programs.php).
        if (function_exists('kop_ya_moved_facility_target')) {
            $old = ctype_digit($slug) ? (int) $slug : (preg_match('/-(\d+)$/', $slug, $m) ? (int) $m[1] : 0);
            $ya = kop_ya_moved_facility_target($slug, $old) ?: ($old > 0 ? kop_ya_moved_facility_target($slug) : '');
            if ($ya !== '') {
                wp_safe_redirect($ya, 301);
                exit;
            }
        }

        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
    }
    add_action('template_redirect', 'kop_facility_pages_route', 0);
}

if (!function_exists('kop_facility_pages_merged_profile_redirect')) {
    /**
     * A merged profile post (kop_facility_pages_merged_profiles()) sends its
     * readers to the facility page that now prints its content. Previews
     * still show the post, so an editor can check a change before saving.
     */
    function kop_facility_pages_merged_profile_redirect() {
        if (is_admin() || is_preview() || !is_singular()) return;
        $post = get_queried_object();
        if (!is_object($post) || empty($post->ID)) return;
        if (!in_array((string) $post->post_name, kop_facility_pages_merged_profiles(), true)) return;
        $url = kop_facility_pages_merged_profile_url((int) $post->ID);
        if ($url !== '') {
            wp_safe_redirect($url, 301);
            exit;
        }
    }
    add_action('template_redirect', 'kop_facility_pages_merged_profile_redirect', 1);
}

if (!function_exists('kop_facility_pages_merged_profile_url')) {
    /** The facility page a merged profile post now lives on, or ''. */
    function kop_facility_pages_merged_profile_url($post_id) {
        $index = kop_facility_pages_index();
        foreach ($index['ids'] as $e) {
            if ((int) ($e['profile_post'] ?? 0) === (int) $post_id) {
                return kop_facility_pages_url_for_slug($e['slug']);
            }
        }
        return '';
    }
}

if (!function_exists('kop_facility_pages_merged_profile_sitemap')) {
    /** The merged posts leave Yoast's post sitemap; their facility page is listed instead. */
    function kop_facility_pages_merged_profile_sitemap($ids) {
        $index = kop_facility_pages_index();
        foreach ($index['ids'] as $e) {
            if (!empty($e['profile_post'])) $ids[] = (int) $e['profile_post'];
        }
        return $ids;
    }
    add_filter('wpseo_exclude_from_sitemap_by_post_ids', 'kop_facility_pages_merged_profile_sitemap');
}

if (!function_exists('kop_facility_pages_template_include')) {
    function kop_facility_pages_template_include($template) {
        if (!kop_facility_pages_is_page()) return $template;
        $own = get_stylesheet_directory() . '/templates/facility-page.php';
        return file_exists($own) ? $own : $template;
    }
    add_filter('template_include', 'kop_facility_pages_template_include', 99);
}

if (!function_exists('kop_facility_pages_body_class')) {
    function kop_facility_pages_body_class($classes) {
        if (kop_facility_pages_is_page()) {
            $classes[] = 'kop-facility-page';
        }
        return $classes;
    }
    add_filter('body_class', 'kop_facility_pages_body_class');
}

if (!function_exists('kop_facility_pages_enqueue')) {
    function kop_facility_pages_enqueue() {
        if (!kop_facility_pages_is_page()) return;
        $theme_dir = get_stylesheet_directory();
        $theme_uri = get_stylesheet_directory_uri();
        if (function_exists('kop_enqueue_shared_facility_ui')) {
            kop_enqueue_shared_facility_ui();
        }
        $css = $theme_dir . '/css/facility-profile.css';
        if (file_exists($css)) {
            wp_enqueue_style('kop-facility-profile', $theme_uri . '/css/facility-profile.css', array('kop-colors', 'kop-components'), filemtime($css));
        }
        if (function_exists('kop_ptl_enqueue')) kop_ptl_enqueue();
        if (function_exists('kop_defer_folds_enqueue')) kop_defer_folds_enqueue();
        // The document viewer: the library's tiles and the page's other PDF
        // links (Woodbury pages, cited reports) open in its modal, so it loads
        // even on pages with no library.
        $doc_css = $theme_dir . '/css/document-library.css';
        if (file_exists($doc_css)) {
            wp_enqueue_style('kop-document-library-style', $theme_uri . '/css/document-library.css', array('kop-colors'), filemtime($doc_css));
        }
        $doc_js = $theme_dir . '/js/document-library.js';
        if (file_exists($doc_js)) {
            wp_enqueue_script('kop-document-library-script', $theme_uri . '/js/document-library.js', array('jquery'), filemtime($doc_js), true);
        }
        // The map in the Network section (inc/network-map.php); its scripts
        // follow in the footer once the section has printed it.
        if (!empty($GLOBALS['kop_facility_page']['network']) && function_exists('kop_network_map_embed_style')) {
            kop_network_map_embed_style();
        }
        $js = $theme_dir . '/js/submit-info.js';
        if (file_exists($js)) {
            wp_enqueue_script('kop-submit-info', $theme_uri . '/js/submit-info.js', array(), filemtime($js), true);
        }
        $fp_js = $theme_dir . '/js/facility-profile.js';
        if (file_exists($fp_js)) {
            wp_enqueue_script('kop-facility-profile', $theme_uri . '/js/facility-profile.js', array(), filemtime($fp_js), true);
        }
        if (function_exists('kop_q_box_enqueue')) kop_q_box_enqueue();   // "We have questions about ..." (inc/questions.php)
    }
    add_action('wp_enqueue_scripts', 'kop_facility_pages_enqueue', 20);
}

// ---------------------------------------------------------------------------
// Titles, canonical and robots
// ---------------------------------------------------------------------------

if (!function_exists('kop_facility_pages_document_title')) {
    function kop_facility_pages_document_title($title) {
        if (!kop_facility_pages_is_page()) return $title;
        return $GLOBALS['kop_facility_page']['seo_title'];
    }
    add_filter('pre_get_document_title', 'kop_facility_pages_document_title', 20);
    add_filter('wpseo_title', 'kop_facility_pages_document_title', 20);
    add_filter('wpseo_opengraph_title', 'kop_facility_pages_document_title', 20);
}

if (!function_exists('kop_facility_pages_meta_description')) {
    function kop_facility_pages_meta_description($desc) {
        if (!kop_facility_pages_is_page()) return $desc;
        return $GLOBALS['kop_facility_page']['seo_description'];
    }
    add_filter('wpseo_metadesc', 'kop_facility_pages_meta_description', 20);
    add_filter('wpseo_opengraph_desc', 'kop_facility_pages_meta_description', 20);
}

if (!function_exists('kop_facility_pages_canonical')) {
    function kop_facility_pages_canonical($url) {
        if (!kop_facility_pages_is_page()) return $url;
        return $GLOBALS['kop_facility_page']['url'];
    }
    add_filter('wpseo_canonical', 'kop_facility_pages_canonical', 20);
    add_filter('wpseo_opengraph_url', 'kop_facility_pages_canonical', 20);
}

if (!function_exists('kop_facility_pages_robots')) {
    function kop_facility_pages_robots($robots) {
        if (!kop_facility_pages_is_page()) return $robots;
        return 'index, follow, max-image-preview:large';
    }
    add_filter('wpseo_robots', 'kop_facility_pages_robots', 20);
}

if (!function_exists('kop_facility_pages_head_fallback')) {
    /** Canonical and description tags when Yoast is not printing them. */
    function kop_facility_pages_head_fallback() {
        if (!kop_facility_pages_is_page() || defined('WPSEO_VERSION')) return;
        $page = $GLOBALS['kop_facility_page'];
        echo '<link rel="canonical" href="' . esc_url($page['url']) . '" />' . "\n";
        echo '<meta name="description" content="' . esc_attr($page['seo_description']) . '" />' . "\n";
    }
    add_action('wp_head', 'kop_facility_pages_head_fallback', 5);
}

// ---------------------------------------------------------------------------
// Index: which facilities have a page, and at which slug
// ---------------------------------------------------------------------------

if (!function_exists('kop_facility_pages_table_exists')) {
    function kop_facility_pages_table_exists($table) {
        global $wpdb;
        static $cache = array();
        if (!isset($cache[$table])) {
            $cache[$table] = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        }
        return $cache[$table];
    }
}

if (!function_exists('kop_facility_pages_fingerprint')) {
    /**
     * Changes whenever a facility or one of the linked tables changes, so the
     * cached index is rebuilt on the next request instead of waiting for the
     * transient to expire.
     */
    function kop_facility_pages_fingerprint() {
        global $wpdb;
        $parts = array();
        $counts = array(
            'facilities_v2'                          => 'COUNT(*), MAX(id), MAX(updated_at)',
            // The sum too: an article marked as naming a program only in passing keeps the count the same.
            'news_facility_links'                    => kop_facility_pages_news_passing_sql() === 'l.passing' ? 'COUNT(*), SUM(passing)' : 'COUNT(*)',
            'lawsuit_facility_links'                 => 'COUNT(*)',
            'lawsuits'                               => 'COUNT(*), MAX(updated_at)',
            'wiki_submissions'                       => 'COUNT(*), MAX(updated_at)',
            'memorial_victims'                       => 'COUNT(*), MAX(updated_at)',
            'inspection_facilities'                  => 'COUNT(*), MAX(id)',
            'inspection_reports'                     => 'MAX(id)',
            // Sums too, not only the count: a facility moved to another company, or
            // a link switched between current and past, keeps the count the same.
            $wpdb->prefix . 'kop_operator_facilities' => "COUNT(*), SUM(facility_id), SUM(operator_id), SUM(CASE WHEN relationship = 'current' THEN facility_id ELSE 0 END)",
            // Company names and fields print on every facility page and state card.
            $wpdb->prefix . 'kop_operators'           => 'COUNT(*), MAX(updated_at)',
            // Which state and city pages list a facility (a placement changes no facility row).
            $wpdb->prefix . 'kop_facility_locations'  => 'COUNT(*), MAX(created_at), SUM(facility_id)',
            // Approved serious findings print on the facility page.
            'inspection_highlights'                  => 'COUNT(*), MAX(updated_at)',
            // Names set to the company that ran them (inc/name-eras.php).
            $wpdb->prefix . 'kop_name_eras'           => 'COUNT(*), MAX(updated_at)',
            $wpdb->prefix . 'fbv'                     => 'COUNT(*), MAX(id)',
            $wpdb->prefix . 'fbv_attachment_folder'   => 'COUNT(*)',
        );
        foreach ($counts as $table => $select) {
            if (!kop_facility_pages_table_exists($table)) {
                $parts[] = $table . ':-';
                continue;
            }
            $row = $wpdb->get_row("SELECT {$select} FROM `{$table}`", ARRAY_N);
            $parts[] = $table . ':' . (is_array($row) ? implode('|', array_map('strval', $row)) : '?');
        }
        // The editorial profiles decide which ids redirect to a post.
        $posts = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*), MAX(p.post_modified_gmt) FROM {$wpdb->posts} p
               JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_page_template'
              WHERE m.meta_value = %s AND p.post_status = 'publish'",
            'templates/single-facility-profile.php'
        ), ARRAY_N);
        $parts[] = 'posts:' . (is_array($posts) ? implode('|', array_map('strval', $posts)) : '?');
        // Research documents tagged with a facility give it a page.
        $research = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s",
            'kop_research_facilities'
        ));
        $parts[] = 'research:' . (string) $research;
        // A new build of the network map changes which facilities it draws.
        $parts[] = 'network:' . (function_exists('kop_network_map_cache_key') ? kop_network_map_cache_key() : '-');
        // A new build of the Unsilenced archive lists (inc/unsilenced-archive.php).
        $parts[] = 'unsilenced:' . (function_exists('kop_unsilenced_cache_key') ? kop_unsilenced_cache_key() : '-');
        // ...and of the survivor site lists (inc/survivor-archives.php).
        $parts[] = 'survivor-sites:' . (function_exists('kop_survivor_archives_cache_key') ? kop_survivor_archives_cache_key() : '-');
        // Approved record <-> inspection row links (inc/inspection-links.php).
        $parts[] = 'inspection-links:' . (function_exists('kop_inspection_links_cache_key') ? kop_inspection_links_cache_key() : '-');
        // Which profile posts print on their facility page instead of redirecting.
        $parts[] = 'merged:' . implode(',', kop_facility_pages_merged_profiles());
        // Homes grouped under a program record (inc/program-homes.php).
        $parts[] = 'program-homes:' . (function_exists('kop_program_homes_cache_key') ? kop_program_homes_cache_key() : '-');
        // ...and companies converted into a program, whose history prints there (inc/program-homes-convert.php).
        $parts[] = 'program-conversions:' . (function_exists('kop_phc_cache_key') ? kop_phc_cache_key() : '-');
        // Separate programs on one campus (inc/campus-programs.php).
        $parts[] = 'campus:' . (function_exists('kop_campus_cache_key') ? kop_campus_cache_key() : '-');
        // What kop_record_changed() counts (api/lib-record-resync.php): an
        // approval, reject or edit of a news article, case or bill moves no count.
        $rev = array();
        foreach (array('news', 'lawsuit', 'bill', 'wiki', 'facility', 'operator') as $k) {
            $rev[] = $k . ':' . (function_exists('get_option') ? (int) get_option('kop_rev_' . $k, 0) : 0);
        }
        $parts[] = 'rev:' . implode('|', $rev);
        // People merges regroup staff; Map Renames and Map Years change a page's names and years.
        if (function_exists('get_option')) {
            $parts[] = 'people:' . (int) get_option('kop_people_version', 0);
            $parts[] = 'map-review:' . md5(serialize(array(get_option('kop_network_rename_review'), get_option('kop_network_years_review'))));
        }
        // New records held until their write-up is approved (inc/record-writeups.php).
        $parts[] = 'unlisted:' . (function_exists('kop_wu_unlisted_key') ? kop_wu_unlisted_key() : '-');
        $parts[] = 'v:12';  // 8-9: own_folder for names shared across states; 10-12: Utah checklist and KOP-made PDF links, every report listed (the app's ETag reads this)
        return md5(implode(';', $parts));
    }
}

if (!function_exists('kop_facility_pages_index')) {
    /**
     * {fingerprint, built, ids: {id: {slug, name, updated, editorial, folder,
     * signals}}, slugs: {slug: id}} for every facility that has a page.
     * Cached in a transient for a day and rebuilt when the fingerprint
     * moves. Empty until the v2 tables exist.
     */
    function kop_facility_pages_index($force = false) {
        static $index = null;
        if ($index !== null && !$force) return $index;

        $empty = array('fingerprint' => '', 'built' => 0, 'ids' => array(), 'slugs' => array());
        if (!function_exists('kop_v2_tables_ready') || !kop_v2_tables_ready()) {
            return $index = $empty;
        }
        $fingerprint = kop_facility_pages_fingerprint();
        if (!$force) {
            $cached = get_transient('kop_facility_pages_index');
            if (is_array($cached) && ($cached['fingerprint'] ?? '') === $fingerprint && isset($cached['ids'], $cached['slugs'])) {
                return $index = $cached;
            }
        }
        $index = kop_facility_pages_build_index($fingerprint);
        set_transient('kop_facility_pages_index', $index, DAY_IN_SECONDS);
        return $index;
    }
}

if (!function_exists('kop_facility_pages_flush_index')) {
    function kop_facility_pages_flush_index() {
        delete_transient('kop_facility_pages_index');
    }
    add_action('kop_facility_v2_sync', 'kop_facility_pages_flush_index', 20);
}

if (!function_exists('kop_facility_page_slug_candidate')) {
    /**
     * "hyde-school-ct": the name plus the state code, or the country for a
     * facility outside the US. The place is always included so a slug does
     * not change when a same-named facility is added elsewhere.
     */
    function kop_facility_page_slug_candidate($name, $state, $country) {
        $slug = sanitize_title((string) $name);
        if ($slug === '') $slug = 'facility';
        $state = strtoupper(trim((string) $state));
        $country = trim((string) $country);
        if ($state !== '') {
            $slug .= '-' . strtolower($state);
        } elseif ($country !== '' && strcasecmp($country, 'United States') !== 0) {
            $place = function_exists('kop_country_slug') ? kop_country_slug($country) : sanitize_title($country);
            if ($place !== '') $slug .= '-' . $place;
        }
        return $slug;
    }
}

if (!function_exists('kop_facility_pages_moved_state_slug')) {
    /**
     * "visionquest-ca" when no page has that slug: the one live slug with the same name part and another
     * two-letter state ("visionquest-az"), or '' when there is none or more than one (Hyde School ME and CT).
     */
    function kop_facility_pages_moved_state_slug($slug, array $slugs) {
        $slug = strtolower((string) $slug);
        // A record that had no state on file had no state in its address; once it gains one
        // (New Directions Home for Boys, 2026-11-27) the old address is the new one without its ending.
        if (!preg_match('/^(.+)-[a-z]{2}$/', $slug, $m)) $m = array($slug, $slug);
        if ($m[1] === '') return '';
        $found = '';
        foreach ($slugs as $s) {
            $s = (string) $s;
            if ($s === $slug || !preg_match('/^' . preg_quote($m[1], '/') . '-[a-z]{2}$/', $s)) continue;
            if ($found !== '') return '';
            $found = $s;
        }
        return $found;
    }
}

if (!function_exists('kop_facility_pages_url_for_slug')) {
    function kop_facility_pages_url_for_slug($slug) {
        return home_url('/' . kop_facility_pages_base() . '/' . rawurlencode($slug) . '/');
    }
}

if (!function_exists('kop_facility_pages_build_index')) {
    function kop_facility_pages_build_index($fingerprint) {
        global $wpdb;
        $rows = $wpdb->get_results("SELECT id, unique_name, name, state, city, country, updated_at, json_data FROM facilities_v2 ORDER BY id", ARRAY_A);
        $links = kop_facility_pages_link_sets();
        $editorial = kop_facility_pages_editorial_map();
        $merged = kop_facility_pages_merged_profile_posts();

        $unlisted = function_exists('kop_wu_unlisted_ids') ? array_flip(kop_wu_unlisted_ids()) : array();
        // Names records in two or more states carry (Lakeside Academy, MI and MN): a folder of that name is not
        // assumed to be either's (kop_facility_pages_homonym_folder()). Homes of one program share a state and stay as they were.
        // Records grouped as one program (Program Homes: homes or campuses, e.g. Hyde School ME and CT) count once.
        $name_states = array();
        $name_roots = array();
        foreach ((array) $rows as $row) {
            $k = kop_facility_pages_name_key((string) $row['name']);
            if ($k === '') continue;
            $name_states[$k][strtoupper(trim((string) $row['state']))] = true;
            $up = function_exists('kop_program_homes_program_of') ? kop_program_homes_program_of((int) $row['id']) : null;
            $name_roots[$k][$up ? (int) $up[0] : (int) $row['id']] = true;
        }
        foreach (array_keys($name_states) as $k) {
            if (count($name_roots[$k] ?? array()) < 2) $name_states[$k] = array_slice($name_states[$k], 0, 1, true);
        }
        $folder_candidates = !empty($links['folders']) ? kop_facility_pages_folder_candidates() : array();
        $companies = array();   // company name key => true; operator id => name
        $company_names = array();
        $ops_table = $wpdb->prefix . 'kop_operators';
        if ($folder_candidates && kop_facility_pages_table_exists($ops_table)) {
            foreach ((array) $wpdb->get_results("SELECT id, name FROM `{$ops_table}`", ARRAY_A) as $o) {
                $company_names[(int) $o['id']] = (string) $o['name'];
                $k = kop_facility_pages_name_key($o['name']);
                if ($k !== '') $companies[$k] = true;
            }
        }
        $entries = array();
        $groups = array();
        foreach ((array) $rows as $row) {
            $id = (int) $row['id'];
            $doc = kop_v2_decode($row['json_data']);
            if ($doc === null) continue;
            $name = trim((string) $row['name']);
            if ($name === '') $name = trim((string) ($doc['identification']['name'] ?? ''));
            if ($name === '') continue;
            if (isset($unlisted[$id])) continue;
            $state = strtoupper(trim((string) $row['state']));
            $country = trim((string) $row['country']);
            $candidate = kop_facility_page_slug_candidate($name, $state, $country);
            // The document folder is settled here, once, so a page render
            // never has to scan the FileBird tree.
            $folder = !empty($doc['documentFolderId']) ? (int) $doc['documentFolderId'] : 0;
            $homonym = count($name_states[kop_facility_pages_name_key($name)] ?? array()) > 1;
            if ($folder <= 0 && !empty($links['folders'])) {
                foreach (kop_facility_pages_doc_name_keys($doc, (string) $row['unique_name']) as $fk) {
                    if (!isset($links['folders'][$fk])) continue;
                    if (count($name_states[$fk] ?? array()) > 1) {
                        $op_id = (int) ($links['operators'][$id] ?? 0);
                        $folder = kop_facility_pages_homonym_folder($folder_candidates[$fk] ?? array(), $state, $doc, $companies,
                            isset($company_names[$op_id]) ? array($company_names[$op_id]) : array());
                        if ($folder > 0) break;
                        continue;
                    }
                    $folder = (int) $links['folders'][$fk];
                    break;
                }
            }
            $entries[$id] = array(
                'slug'      => $candidate,
                'name'      => $name,
                'city'      => trim((string) $row['city']),
                'updated'   => (string) $row['updated_at'],
                'editorial' => isset($editorial[$id]) ? $editorial[$id] : '',
                'profile_post' => isset($merged[$id]) ? $merged[$id] : 0,
                'folder'    => $folder,
                // Another record shares the name: the page shows this folder alone, not every folder of that name.
                'own_folder' => $homonym,
                'signals'   => kop_facility_page_signals($doc, $id, $links, (string) $row['unique_name']),
            );
            $groups[$candidate][] = $id;
        }

        // Same name in the same place: add the city, then the id.
        foreach ($groups as $candidate => $ids) {
            if (count($ids) < 2) continue;
            $sub = array();
            foreach ($ids as $id) {
                $with_city = $candidate;
                $city = sanitize_title($entries[$id]['city']);
                if ($city !== '') $with_city .= '-' . $city;
                $sub[$with_city][] = $id;
            }
            foreach ($sub as $with_city => $sids) {
                foreach ($sids as $id) {
                    $entries[$id]['slug'] = count($sids) > 1 ? $with_city . '-' . $id : $with_city;
                }
            }
        }

        $ids = array();
        $slugs = array();
        foreach ($entries as $id => $e) {
            if (empty($e['signals']) && $e['editorial'] === '' && !$e['profile_post']) continue;
            $slug = $e['slug'];
            if (isset($slugs[$slug])) $slug .= '-' . $id;
            $slugs[$slug] = $id;
            $ids[$id] = array(
                'slug'      => $slug,
                'name'      => $e['name'],
                'updated'   => $e['updated'],
                'editorial' => $e['editorial'],
                'profile_post' => $e['profile_post'],
                'folder'    => $e['folder'],
                'own_folder' => !empty($e['own_folder']),
                'signals'   => count($e['signals']),
            );
        }
        // A record whose name was corrected keeps its old address working (Ain Dah Yung Cener -> Center, 2026-11-26):
        // the slug its record key (unique_name, which a name fix leaves alone) gives, when no page has it, 301s to the page.
        $old_slugs = array();
        foreach ((array) $rows as $row) {
            $id = (int) $row['id'];
            if (!isset($ids[$id])) continue;
            $old = kop_facility_page_slug_candidate((string) $row['unique_name'], strtoupper(trim((string) $row['state'])), trim((string) $row['country']));
            if ($old !== $ids[$id]['slug'] && !isset($slugs[$old]) && !isset($old_slugs[$old])) $old_slugs[$old] = $id;
        }
        return array('fingerprint' => $fingerprint, 'built' => time(), 'ids' => $ids, 'slugs' => $slugs, 'old_slugs' => $old_slugs);
    }
}

if (!function_exists('kop_facility_profile_record_names')) {
    /**
     * Editorial profile post slug => facilities_v2 unique_name, for profiles
     * whose title is not spelled the way the record is. Shared with
     * templates/single-facility-profile.php.
     */
    function kop_facility_profile_record_names() {
        return apply_filters('kop_facility_profile_record_names', array(
            'the-ridge-rtc-maine' => 'The Ridge Maine',
        ));
    }
}

if (!function_exists('kop_facility_pages_merged_profiles')) {
    /**
     * Slugs of the Facility Profile posts moved onto the generated facility
     * page: the page prints the post's content unchanged inside its own
     * layout, and the post 301s there. The post stays the place its words
     * are edited.
     */
    function kop_facility_pages_merged_profiles() {
        return array_values(array_unique(array_map('strval', (array) apply_filters('kop_facility_pages_merged_profiles', array(
            'hyde',
            'elan',
            'elevations-rtc',
        )))));
    }
}

if (!function_exists('kop_facility_pages_merged_profile_posts')) {
    /** facilities_v2 id => post ID, for the merged profiles only. */
    function kop_facility_pages_merged_profile_posts() {
        $map = array();
        foreach (kop_facility_pages_profile_posts() as $id => $p) {
            if ($p['merged']) $map[$id] = $p['post_id'];
        }
        return $map;
    }
}

if (!function_exists('kop_facility_pages_editorial_map')) {
    /**
     * facilities_v2 id => permalink of the published post or page that uses
     * the hand-written Facility Profile template for that facility (except the
     * merged ones, which do not take over the facility's URL).
     */
    function kop_facility_pages_editorial_map() {
        $map = array();
        foreach (kop_facility_pages_profile_posts() as $id => $p) {
            if (!$p['merged']) $map[$id] = $p['url'];
        }
        return $map;
    }
}

if (!function_exists('kop_facility_pages_profile_posts')) {
    /**
     * facilities_v2 id => {post_id, url, merged} for every published post or
     * page on the Facility Profile template.
     */
    function kop_facility_pages_profile_posts() {
        global $wpdb;
        static $cache = null;
        if ($cache !== null) return $cache;
        $map = array();
        if (!function_exists('get_posts')) return $map;
        $merged = kop_facility_pages_merged_profiles();
        $posts = get_posts(array(
            'post_type'      => array('post', 'page'),
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'meta_key'       => '_wp_page_template',
            'meta_value'     => 'templates/single-facility-profile.php',
            'no_found_rows'  => true,
        ));
        $overrides = kop_facility_profile_record_names();
        foreach ((array) $posts as $post) {
            $name = trim((string) get_post_meta($post->ID, 'facility_name', true));
            if (isset($overrides[$post->post_name])) {
                $name = $overrides[$post->post_name];
            } elseif ($name === '') {
                $name = trim((string) $post->post_title);
            }
            if ($name === '') continue;
            $id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM facilities_v2 WHERE unique_name = %s ORDER BY id LIMIT 1', $name));
            if ($id === 0) {
                $id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM facilities_v2 WHERE name = %s ORDER BY id LIMIT 1', $name));
            }
            if ($id > 0 && !isset($map[$id])) {
                $map[$id] = array(
                    'post_id' => (int) $post->ID,
                    'url'     => get_permalink($post),
                    'merged'  => in_array((string) $post->post_name, $merged, true),
                );
            }
        }
        return $cache = $map;
    }
}

if (!function_exists('kop_facility_profile_split_blocks')) {
    /**
     * The top-level blocks of a block-editor string, in order:
     * [{name, attrs, raw, inner}]. raw is the whole block with its comments,
     * inner the markup between its opening and closing comment. Text outside
     * any block (wrapper divs) is skipped.
     */
    function kop_facility_profile_split_blocks($content) {
        $blocks = array();
        $depth = 0;
        $start = 0;
        $inner_start = 0;
        $name = '';
        $attrs = array();
        if (!preg_match_all('/<!--\s+(\/?)wp:([a-z0-9\/-]+)(\s+(\{.*?\}))?\s+(\/?)-->/s', (string) $content, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return $blocks;
        }
        foreach ($m as $tag) {
            $closing = $tag[1][0] === '/';
            $self = isset($tag[5]) && $tag[5][0] === '/';
            $offset = $tag[0][1];
            $end = $offset + strlen($tag[0][0]);
            if ($closing) {
                $depth--;
                if ($depth === 0) {
                    $blocks[] = array(
                        'name'  => $name,
                        'attrs' => $attrs,
                        'raw'   => substr($content, $start, $end - $start),
                        'inner' => substr($content, $inner_start, $offset - $inner_start),
                    );
                }
                continue;
            }
            if ($depth === 0) {
                $name = $tag[2][0];
                $decoded = isset($tag[4][0]) && $tag[4][0] !== '' ? json_decode($tag[4][0], true) : array();
                $attrs = is_array($decoded) ? $decoded : array();
                $start = $offset;
                $inner_start = $end;
                if ($self) {
                    $blocks[] = array('name' => $name, 'attrs' => $attrs, 'raw' => $tag[0][0], 'inner' => '');
                    continue;
                }
            }
            if (!$self) $depth++;
        }
        return $blocks;
    }
}

if (!function_exists('kop_facility_profile_link_card')) {
    /**
     * A Visual Link Preview block's link as a card in the facility page's
     * news-card shape: the title, summary and picture the block stores.
     */
    function kop_facility_profile_link_card(array $attrs) {
        $data = array();
        if (!empty($attrs['encoded'])) {
            $decoded = json_decode((string) base64_decode((string) $attrs['encoded'], true), true);
            if (is_array($decoded)) $data = $decoded;
        }
        $url = (string) ($attrs['url'] ?? ($data['url'] ?? ''));
        $post_id = (int) ($attrs['post'] ?? ($data['post'] ?? 0));
        if (($attrs['type'] ?? '') === 'internal' && $post_id > 0 && function_exists('get_post')) {
            $p = get_post($post_id);
            if ($p) $url = (string) get_permalink($p);
        }
        $image = '';
        $image_id = (int) ($attrs['image_id'] ?? ($data['image_id'] ?? 0));
        if ($image_id > 0 && function_exists('wp_get_attachment_image_url')) {
            $image = (string) wp_get_attachment_image_url($image_id, 'medium_large');
        }
        if ($image === '' && !empty($data['image_url'])) $image = (string) $data['image_url'];
        $host = (string) preg_replace('/^www\./', '', (string) wp_parse_url($url, PHP_URL_HOST));
        $home = (string) preg_replace('/^www\./', '', (string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        return array(
            'id'         => 0,
            'url'        => $url,
            'title'      => trim((string) ($data['title'] ?? '')),
            'summary'    => trim((string) ($data['summary'] ?? '')),
            'outlet'     => ($host === '' || $host === $home) ? 'Kids Over Profits' : $host,
            'date_label' => '',
            'type'       => '',
            'image'      => $image !== '' ? array('src' => $image, 'kind' => 'photo') : null,
        );
    }
}

if (!function_exists('kop_facility_profile_items')) {
    /**
     * A section's blocks as items in order: link preview blocks become
     * {type: card}, every other block {type: html, raw}. Column blocks are
     * opened so the cards inside them line up with the page's own cards.
     */
    function kop_facility_profile_items(array $blocks) {
        $items = array();
        foreach ($blocks as $b) {
            if ($b['name'] === 'visual-link-preview/link') {
                $items[] = array('type' => 'card', 'card' => kop_facility_profile_link_card($b['attrs']));
            } elseif ($b['name'] === 'columns' || $b['name'] === 'column') {
                $items = array_merge($items, kop_facility_profile_items(kop_facility_profile_split_blocks($b['inner'])));
            } else {
                $items[] = array('type' => 'html', 'raw' => $b['raw']);
            }
        }
        return $items;
    }
}

if (!function_exists('kop_facility_profile_render')) {
    /**
     * One piece of a profile post through the_content (blocks, shortcodes,
     * embeds, typography), without the AddToAny share bar that filter adds
     * to the end of every call: the page is printed in a dozen pieces.
     */
    function kop_facility_profile_render($raw) {
        $share = function_exists('has_filter') ? has_filter('the_content', 'A2A_SHARE_SAVE_add_to_content') : false;
        if ($share !== false) remove_filter('the_content', 'A2A_SHARE_SAVE_add_to_content', $share);
        $html = apply_filters('the_content', (string) $raw);
        if ($share !== false) add_filter('the_content', 'A2A_SHARE_SAVE_add_to_content', $share);
        return $html;
    }
}

if (!function_exists('kop_facility_profile_parts')) {
    /**
     * A Facility Profile post's content cut into the parts the facility page
     * template places (templates/facility-page.php), every word kept:
     *   facts     the columns block before the first heading, one
     *             {label, lines[]} per paragraph, for the At a glance rail
     *   nav       the Index box's links, href => label, for the jump links
     *   lead      other blocks before the first heading
     *   sections  one per h2: {id, title, kind, blocks, items}; kind is
     *             lawsuits, news, testimony, documents, videos, related or
     *             prose, so the template can join a section to its own
     *   updated   the "Last updated: ..." line
     * The "Back to index" lines are navigation and are left out; the jump
     * links take their place. null when the post has no h2 to cut at.
     */
    function kop_facility_profile_parts($content) {
        $parts = array('facts' => array(), 'nav' => array(), 'lead' => array(), 'sections' => array(), 'updated' => '');
        $kinds = array(
            'lawsuits' => 'lawsuits', 'news' => 'news', 'survivors' => 'testimony', 'testimony' => 'testimony',
            'doclibrary' => 'documents', 'documents' => 'documents', 'videoplaylist' => 'videos', 'videos' => 'videos',
            'related' => 'related',
        );
        $current = null;
        foreach (kop_facility_profile_split_blocks($content) as $b) {
            $text = trim(html_entity_decode(wp_strip_all_tags($b['raw']), ENT_QUOTES, 'UTF-8'));
            if ($b['name'] === 'heading' && preg_match('/<h2\b([^>]*)>(.*?)<\/h2>/s', $b['raw'], $h)) {
                $id = preg_match('/\bid="([^"]+)"/', $h[1], $im) ? $im[1] : sanitize_title(wp_strip_all_tags($h[2]));
                $title = trim(html_entity_decode(wp_strip_all_tags($h[2]), ENT_QUOTES, 'UTF-8'));
                $key = strtolower($id);
                if (!isset($kinds[$key]) && preg_match('/^(lawsuits|news|survivor|document|video|related)/i', $title, $km)) {
                    $key = array('lawsuits' => 'lawsuits', 'news' => 'news', 'survivor' => 'survivors', 'document' => 'doclibrary', 'video' => 'videoplaylist', 'related' => 'related')[strtolower($km[1])];
                }
                $parts['sections'][] = array('id' => $id, 'title' => $title, 'kind' => $kinds[$key] ?? 'prose', 'blocks' => array());
                $current = count($parts['sections']) - 1;
                continue;
            }
            if ($b['name'] === 'paragraph' && preg_match('/^Back to index$/i', $text)) continue;
            if ($b['name'] === 'paragraph' && preg_match('/^Last updated:/i', $text)) {
                $parts['updated'] = $text;
                continue;
            }
            if ($current === null) {
                if ($b['name'] === 'group' && preg_match('/\bid="index"/', $b['raw'])) {
                    preg_match_all('/<a href="#([^"]+)">(.*?)<\/a>/s', $b['raw'], $links, PREG_SET_ORDER);
                    foreach ($links as $l) $parts['nav'][$l[1]] = trim(html_entity_decode(wp_strip_all_tags($l[2]), ENT_QUOTES, 'UTF-8'));
                    continue;
                }
                if ($b['name'] === 'columns' && !$parts['facts']) {
                    preg_match_all('/<p[^>]*>(.*?)<\/p>/s', $b['raw'], $ps);
                    foreach ($ps[1] as $p) {
                        $lines = array_values(array_filter(array_map('trim', preg_split('/<br\s*\/?>/i', $p)), 'strlen'));
                        $label = '';
                        if ($lines && preg_match('/^<strong>(.*?)<\/strong>$/s', $lines[0], $sm)) {
                            $label = trim($sm[1]);
                            array_shift($lines);
                        } elseif ($lines && count($lines) > 1 && substr(wp_strip_all_tags($lines[0]), -1) === ':') {
                            $label = rtrim(trim($lines[0]), ':');
                            array_shift($lines);
                        }
                        if ($lines) $parts['facts'][] = array('label' => $label, 'lines' => $lines);
                    }
                    continue;
                }
                $parts['lead'][] = $b;
                continue;
            }
            $parts['sections'][$current]['blocks'][] = $b;
        }
        if (!$parts['sections']) return null;
        foreach ($parts['sections'] as $i => $s) {
            $parts['sections'][$i]['items'] = kop_facility_profile_items($s['blocks']);
        }
        return $parts;
    }
}

if (!function_exists('kop_facility_pages_name_key')) {
    /** Name key used to match a facility against other tables' free-text names. */
    function kop_facility_pages_name_key($name) {
        $name = trim((string) $name);
        if ($name === '') return '';
        if (function_exists('kop_project_facility_name_key')) return kop_project_facility_name_key($name);
        $name = preg_replace('/\s*\([^)]*\)\s*$/u', '', $name);
        $s = strtolower($name);
        $s = preg_replace('/[^\w\s]/u', '', $s);
        return trim(preg_replace('/\s+/', ' ', $s));
    }
}

if (!function_exists('kop_facility_pages_place_state')) {
    /**
     * The US state code a name or place names, or ''. $paren_only: read only a trailing "(City, State)" on a
     * program name ("Lakeside Academy (Kalamazoo, Michigan)" -> MI); otherwise the whole text is a place
     * ("Michigan", "Kalamazoo, MI").
     */
    function kop_facility_pages_place_state($text, $paren_only = true) {
        $text = trim((string) $text);
        if ($text === '' || !function_exists('kop_state_abbrev_to_name')) return '';
        if (preg_match('/\(([^()]*)\)\s*$/u', $text, $m)) {
            $place = $m[1];
        } elseif ($paren_only) {
            return '';
        } else {
            $place = $text;
        }
        $parts = array_map('trim', explode(',', $place));
        $last = (string) end($parts);
        if ($last === '') return '';
        // A two-letter code counts after a comma ("Kalamazoo, MI"), in capitals ("Lakeside Academy (MI)") or as a whole place.
        $code_ok = count($parts) > 1 || !$paren_only || preg_match('/^[A-Z]{2}$/', $last);
        foreach (kop_state_abbrev_to_name() as $code => $state) {
            if (strcasecmp($last, $state) === 0) return strtoupper((string) $code);
            if ($code_ok && strcasecmp($last, (string) $code) === 0) return strtoupper((string) $code);
        }
        return '';
    }
}

if (!function_exists('kop_facility_pages_place_elsewhere')) {
    /**
     * True when a name or place names a state other than the record's. Two programs can share a name
     * (Lakeside Academy in Kalamazoo, MI and in Buffalo, MN): a lawsuit, death or milestone that says
     * which state it is about never lands on the other one.
     */
    function kop_facility_pages_place_elsewhere($text, $state_code, $paren_only = true) {
        $state_code = trim((string) $state_code);
        if ($state_code === '') return false;
        if (strlen($state_code) > 2) {   // a state name ("Minnesota")
            $state_code = kop_facility_pages_place_state($state_code, false);
            if ($state_code === '') return false;
        }
        $state_code = strtoupper($state_code);
        $named = kop_facility_pages_place_state($text, $paren_only);
        return $named !== '' && $named !== $state_code;
    }
}

if (!function_exists('kop_facility_pages_dedupe_name_lists')) {
    /**
     * The same name never displays in two of "Formerly", "Later called", "Also known as", "Other names" (or twice in one),
     * nor next to the page's own name. $skip = names already shown (title, "Now known as"); $lists = the lists in priority
     * order, the first list keeping a name. Names compare by kop_facility_pages_name_key(); returns the lists, same order.
     */
    function kop_facility_pages_dedupe_name_lists(array $skip, array $lists) {
        $seen = array();
        foreach ($skip as $n) {
            $k = kop_facility_pages_name_key($n);
            if ($k !== '') $seen[$k] = true;
        }
        $out = array();
        foreach ($lists as $list) {
            $keep = array();
            foreach ((array) $list as $n) {
                $k = kop_facility_pages_name_key($n);
                if ($k === '' || isset($seen[$k])) continue;
                $seen[$k] = true;
                $keep[] = $n;
            }
            $out[] = $keep;
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_popular_name_lists')) {
    /**
     * The page's names with the popular name (identification.popularName, the name people know it by) as the title:
     * [title, now known as, formerly, later called, also known as]. The popular name leaves the list it was in and the
     * record's own name takes a line by what the popular name was: a past name -> the record's name is "Now known as"
     * (or "Formerly", when the record has a currentName that stays "Now known as"); the currentName -> the record's
     * name joins "Formerly"; an other name -> the record's name joins "Also known as". $popular '' (or the record's
     * name) gives the lists back unchanged. Then kop_facility_pages_dedupe_name_lists() as always.
     */
    function kop_facility_pages_popular_name_lists($popular, $name, $current, array $formerly, array $later, array $aka) {
        $popular = trim((string) $popular);
        $pk = kop_facility_pages_name_key($popular);
        if ($pk === '' || $pk === kop_facility_pages_name_key($name)) return array($name, $current, $formerly, $later, $aka);
        $in = static function (array $list) use ($pk) {
            foreach ($list as $n) if (kop_facility_pages_name_key($n) === $pk) return true;
            return false;
        };
        $drop = static function (array $list) use ($pk) {
            return array_values(array_filter($list, static function ($n) use ($pk) { return kop_facility_pages_name_key($n) !== $pk; }));
        };
        if ($current !== '' && kop_facility_pages_name_key($current) === $pk) {
            $current = '';
            array_unshift($formerly, $name);
        } elseif ($in($formerly) || $in($later)) {
            if ($current === '') $current = $name;
            else array_unshift($formerly, $name);
        } else {
            array_unshift($aka, $name);
        }
        list($formerly, $later, $aka) = kop_facility_pages_dedupe_name_lists(
            array($popular, $current),
            array($drop($formerly), $drop($later), $drop($aka))
        );
        return array($popular, $current, $formerly, $later, $aka);
    }
}

if (!function_exists('kop_facility_pages_key_matches')) {
    /** Exact match, or the record name extends the facility name (12+ chars). */
    function kop_facility_pages_key_matches($facility_key, $record_key) {
        if (function_exists('kop_state_related_key_matches')) return kop_state_related_key_matches($facility_key, $record_key);
        if ($facility_key === '' || $record_key === '') return false;
        if ($facility_key === $record_key) return true;
        if (mb_strlen($facility_key) < 12 || mb_strlen($record_key) < 12) return false;
        return mb_strpos($record_key, $facility_key) === 0;
    }
}

if (!function_exists('kop_facility_pages_doc_name_keys')) {
    /**
     * Name keys of the facility's current, other and past names, and of the
     * names with no record of their own that the network map's rename lines
     * join to this record alone (kop_facility_eras_map_own_names()).
     */
    function kop_facility_pages_doc_name_keys(array $doc, $unique_name = '') {
        $ident = isset($doc['identification']) && is_array($doc['identification']) ? $doc['identification'] : array();
        $names = array($ident['name'] ?? '', $ident['currentName'] ?? '', $unique_name);
        foreach (array('otherNames', 'pastNames') as $k) {
            foreach (kop_facility_pages_text_items($ident[$k] ?? null) as $n) $names[] = $n;
        }
        if (function_exists('kop_facility_eras_map_own_names') && (int) ($doc['facility_id'] ?? 0) > 0) {
            foreach (kop_facility_eras_map_own_names()[(int) $doc['facility_id']] ?? array() as $n) $names[] = $n;
        }
        $keys = array();
        foreach ($names as $n) {
            $k = kop_facility_pages_name_key($n);
            if ($k !== '') $keys[$k] = true;
        }
        return array_keys($keys);
    }
}

if (!function_exists('kop_facility_pages_link_sets')) {
    /**
     * Everything outside facilities_v2 that can make a record worth a page,
     * loaded once for the index build:
     *   news, lawsuits   facility id => count of published records linked by id
     *   lawsuit_keys     name key => lawsuit ids (facilities_mentioned)
     *   memorial_keys    name key => [{location}] (published deaths)
     *   wiki             lowercase name => count (approved wiki entries)
     *   inspections      state code => name key => {rows, reports}
     *   operators        facility id => operator id
     *   folders          name key => FileBird folder id (folders holding files)
     *   unsilenced       facility id => Unsilenced archive documents KOP lacks
     *   survivor_sites   facility id => survivor site documents KOP lacks
     */
    function kop_facility_pages_link_sets() {
        global $wpdb;
        $sets = array('news' => array(), 'lawsuits' => array(), 'lawsuit_keys' => array(), 'memorial_keys' => array(),
                      'wiki' => array(), 'inspections' => array(), 'operators' => array(), 'folders' => array(),
                      'network' => array(), 'research' => array(), 'unsilenced' => array(), 'survivor_sites' => array());

        if (kop_facility_pages_table_exists('news_facility_links') && kop_facility_pages_table_exists('news_submissions')) {
            $rows = $wpdb->get_results("SELECT l.facility_id, COUNT(*) AS n FROM news_facility_links l JOIN news_submissions n ON n.id = l.news_id WHERE n.status IN ('approved','published') GROUP BY l.facility_id", ARRAY_A);
            foreach ((array) $rows as $r) $sets['news'][(int) $r['facility_id']] = (int) $r['n'];
        }
        if (kop_facility_pages_table_exists('lawsuits')) {
            if (kop_facility_pages_table_exists('lawsuit_facility_links')) {
                $rows = $wpdb->get_results("SELECT lf.facility_id, COUNT(*) AS n FROM lawsuit_facility_links lf JOIN lawsuits l ON l.id = lf.lawsuit_id WHERE l.publication_status IN ('approved','published') GROUP BY lf.facility_id", ARRAY_A);
                foreach ((array) $rows as $r) $sets['lawsuits'][(int) $r['facility_id']] = (int) $r['n'];
            }
            $rows = $wpdb->get_results("SELECT id, facilities_mentioned FROM lawsuits WHERE publication_status IN ('approved','published')", ARRAY_A);
            foreach ((array) $rows as $r) {
                foreach (kop_facility_pages_mentioned_names($r['facilities_mentioned']) as $n) {
                    $k = kop_facility_pages_name_key($n);
                    if ($k !== '') $sets['lawsuit_keys'][$k][] = (int) $r['id'];
                }
            }
        }
        if (kop_facility_pages_table_exists('memorial_victims')) {
            $rows = $wpdb->get_results("SELECT program, location FROM memorial_victims WHERE publication_status = 'published'", ARRAY_A);
            foreach ((array) $rows as $r) {
                $k = kop_facility_pages_name_key($r['program']);
                if ($k !== '') $sets['memorial_keys'][$k][] = array('location' => trim((string) $r['location']));
            }
        }
        if (kop_facility_pages_table_exists('wiki_submissions')) {
            $rows = $wpdb->get_results("SELECT facility_unique_name, program_name FROM wiki_submissions WHERE status IN ('approved','published')", ARRAY_A);
            foreach ((array) $rows as $r) {
                // An entry linked to a record counts for that record only; its title matches by name only while unlinked.
                foreach (trim((string) $r['facility_unique_name']) !== '' ? array($r['facility_unique_name']) : array($r['program_name']) as $n) {
                    $n = strtolower(trim((string) $n));
                    if ($n !== '') $sets['wiki'][$n] = ($sets['wiki'][$n] ?? 0) + 1;
                }
            }
        }
        if (kop_facility_pages_table_exists('inspection_facilities')) {
            $reports_join = kop_facility_pages_table_exists('inspection_reports')
                ? 'LEFT JOIN inspection_reports r ON r.facility_id = f.id'
                : '';
            $count = $reports_join !== '' ? 'COUNT(r.id)' : '0';
            $rows = $wpdb->get_results("SELECT f.state, f.facility_name, {$count} AS reports FROM inspection_facilities f {$reports_join} GROUP BY f.id", ARRAY_A);
            foreach ((array) $rows as $r) {
                $name = trim((string) $r['facility_name']);
                if ($name === '' || (function_exists('kop_facility_name_looks_junky') && kop_facility_name_looks_junky($name))) continue;
                $k = kop_facility_pages_name_key($name);
                if ($k === '') continue;
                $state = strtoupper(trim((string) $r['state']));
                if (!isset($sets['inspections'][$state][$k])) $sets['inspections'][$state][$k] = array('rows' => 0, 'reports' => 0);
                $sets['inspections'][$state][$k]['rows']++;
                $sets['inspections'][$state][$k]['reports'] += (int) $r['reports'];
            }
        }
        $ofc = $wpdb->prefix . 'kop_operator_facilities';
        if (kop_facility_pages_table_exists($ofc)) {
            $rows = $wpdb->get_results("SELECT facility_id, operator_id FROM `{$ofc}` ORDER BY sort_order, operator_id", ARRAY_A);
            foreach ((array) $rows as $r) {
                $fid = (int) $r['facility_id'];
                if (!isset($sets['operators'][$fid])) $sets['operators'][$fid] = (int) $r['operator_id'];
            }
        }
        $sets['folders'] = kop_facility_pages_folder_map();
        // Research documents tagged with the facility at /researchreports/.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT meta_value AS facility_id, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key = %s GROUP BY meta_value",
            'kop_research_facilities'
        ), ARRAY_A);
        foreach ((array) $rows as $r) $sets['research'][(int) $r['facility_id']] = (int) $r['n'];
        // Facilities the network map draws, with how many connections each has.
        if (function_exists('kop_network_map_facility_connections')) {
            foreach (kop_network_map_facility_connections() as $fid => $entry) {
                if (!empty($entry['links'])) $sets['network'][(int) $fid] = count($entry['links']);
            }
        }
        // Documents in Unsilenced's archive that KOP has no copy of.
        if (function_exists('kop_unsilenced_index')) {
            $sets['unsilenced'] = kop_unsilenced_index()['facilities'];
        }
        // ...and on Surviving Straight Inc. and WWASP Survivors.
        if (function_exists('kop_survivor_archives_facility_counts')) {
            $sets['survivor_sites'] = kop_survivor_archives_facility_counts();
        }
        return $sets;
    }
}

if (!function_exists('kop_facility_pages_mentioned_names')) {
    /** Names out of a facilities_mentioned column (JSON list of strings or {name}). */
    function kop_facility_pages_mentioned_names($value) {
        if (function_exists('kop_normalize_facility_mentions')) {
            $out = array();
            foreach (kop_normalize_facility_mentions($value) as $m) {
                $n = is_array($m) ? ($m['name'] ?? '') : $m;
                if (is_string($n) && trim($n) !== '') $out[] = trim($n);
            }
            return $out;
        }
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        $out = array();
        foreach ((array) $decoded as $m) {
            $n = is_array($m) ? ($m['name'] ?? '') : $m;
            if (is_string($n) && trim($n) !== '') $out[] = trim($n);
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_folder_map')) {
    /**
     * FileBird folder name key => folder id, for folders that hold at least
     * one document. Where the tree has duplicates of a name (most of it does,
     * see the media restore notes), the copy with the most files wins.
     */
    function kop_facility_pages_folder_map() {
        $map = array();
        foreach (kop_facility_pages_folder_candidates() as $k => $list) {
            $best = null;
            foreach ($list as $f) {
                if ($best === null || $f['files'] > $best['files']) $best = $f;
            }
            if ($best) $map[$k] = $best['id'];
        }
        return $map;
    }
}

if (!function_exists('kop_facility_pages_folder_candidates')) {
    /** name key => [{id, files, parent}] for every folder holding files; parent = the parent folder's name. */
    function kop_facility_pages_folder_candidates() {
        static $cache = null;
        if ($cache !== null) return $cache;
        $cache = array();
        if (!function_exists('kop_get_filebird_folders') || !function_exists('kop_attach_folder_file_counts')) return $cache;
        $folders = kop_get_filebird_folders();
        if (empty($folders)) return $cache;
        $names = array();
        foreach ($folders as $f) {
            $f = (array) $f;
            $names[(int) $f['id']] = (string) ($f['name'] ?? '');
        }
        foreach (kop_attach_folder_file_counts($folders) as $f) {
            $f = (array) $f;
            $files = (int) ($f['files'] ?? 0);
            if ($files <= 0) continue;
            $k = kop_facility_pages_name_key($f['name'] ?? '');
            if ($k === '') continue;
            $cache[$k][] = array('id' => (int) $f['id'], 'files' => $files, 'parent' => $names[(int) ($f['parent'] ?? 0)] ?? '');
        }
        return $cache;
    }
}

if (!function_exists('kop_facility_pages_homonym_folder')) {
    /**
     * The folder of a record whose name a record in another state shares (Lakeside Academy, MI and MN). A
     * same-name folder filed under another state's folder ("MICHIGAN") or under a company that never ran this
     * one ("Sequel TSI" for the Minnesota program) belongs to the other program; of the rest, one under this
     * record's state or company wins, then the fullest. $companies = name keys of every company on file;
     * $operators = names of the companies linked to this record. 0 when none is left.
     */
    function kop_facility_pages_homonym_folder(array $candidates, $state_code, array $doc, array $companies, array $operators = array()) {
        $states = array();
        if (function_exists('kop_state_abbrev_to_name')) {
            foreach (kop_state_abbrev_to_name() as $code => $state) $states[kop_facility_pages_name_key($state)] = strtoupper((string) $code);
        }
        $own = array();
        $ident = (array) ($doc['identification'] ?? array());
        $ops = array_merge($operators, array((string) ($ident['currentOperator'] ?? '')), (array) ($ident['pastOperators'] ?? array()), (array) ($ident['otherOperators'] ?? array()));
        foreach ($ops as $op) {
            if (!is_string($op)) continue;
            $op = trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $op));
            if ($op !== '') $own[kop_facility_pages_name_key($op)] = true;
        }
        $state_code = strtoupper(trim((string) $state_code));
        $best = null;
        $best_rank = -1;
        foreach ($candidates as $f) {
            $pk = kop_facility_pages_name_key($f['parent']);
            if (isset($states[$pk])) {
                if ($states[$pk] !== $state_code) continue;
                $rank = 1;
            } elseif (isset($own[$pk])) {
                $rank = 1;
            } elseif (isset($companies[$pk])) {
                continue;
            } else {
                $rank = 0;
            }
            if ($rank > $best_rank || ($rank === $best_rank && $f['files'] > $best['files'])) {
                $best = $f;
                $best_rank = $rank;
            }
        }
        return $best ? (int) $best['id'] : 0;
    }
}

// ---------------------------------------------------------------------------
// Eligibility
// ---------------------------------------------------------------------------

if (!function_exists('kop_facility_pages_has_value')) {
    /** Non-blank string, number, true, or an array holding one of those. */
    function kop_facility_pages_has_value($v) {
        if ($v === null || $v === false || $v === '') return false;
        if (is_string($v)) return trim($v) !== '';
        if (is_bool($v)) return $v;
        if (is_int($v) || is_float($v)) return $v != 0;
        if (is_array($v)) {
            foreach ($v as $item) {
                if (kop_facility_pages_has_value($item)) return true;
            }
        }
        return false;
    }
}

if (!function_exists('kop_facility_pages_text_items')) {
    /**
     * A list field as a flat list of display strings. Entries may be strings
     * or objects ({name, role}, {url, displayText}, {current: [], past: []}).
     * Blank entries (the form's empty rows) are dropped.
     */
    function kop_facility_pages_text_items($value) {
        $out = array();
        if (is_string($value)) {
            if (trim($value) !== '') $out[] = trim($value);
            return $out;
        }
        if (!is_array($value)) return $out;
        foreach ($value as $item) {
            if (is_string($item) || is_numeric($item)) {
                $t = trim((string) $item);
                if ($t !== '') $out[] = $t;
            } elseif (is_array($item)) {
                $text = kop_facility_pages_entry_text($item);
                if ($text !== '') $out[] = $text;
            }
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_entry_text')) {
    /**
     * One object entry as "Name (Role), employer" style text. Known keys are
     * printed in a fixed order; other scalar values follow.
     */
    function kop_facility_pages_entry_text(array $item) {
        $get = static function ($k) use ($item) {
            return isset($item[$k]) && is_scalar($item[$k]) ? trim((string) $item[$k]) : '';
        };
        $name = $get('name') ?: $get('displayText') ?: $get('title') ?: $get('text') ?: $get('value');
        $role = $get('role');
        $org = $get('organization') ?: $get('employer');
        $employer = ($get('organization') !== '' && $get('employer') !== '' && $get('employer') !== $org) ? $get('employer') : '';
        $past = $get('pastJobs');
        $url = $get('url') ?: $get('href') ?: $get('link');

        $parts = array();
        if ($name !== '') $parts[] = $name;
        if ($role !== '') $parts[] = $name !== '' ? '(' . $role . ')' : $role;
        $text = implode(' ', $parts);
        if ($org !== '') $text = $text !== '' ? $text . ', ' . $org : $org;
        if ($employer !== '') $text .= ' at ' . $employer;
        if ($past !== '') $text = $text !== '' ? $text . '. Previously: ' . $past : $past;
        if ($text === '' && $url !== '') $text = $url;
        if ($text === '') {
            // Nothing recognizable: print the scalar values in order.
            $vals = array();
            foreach ($item as $k => $v) {
                if (is_scalar($v) && !is_bool($v) && trim((string) $v) !== '' && !in_array($k, array('id', 'timestamp'), true)) $vals[] = trim((string) $v);
            }
            $text = implode(' - ', $vals);
        }
        return $text;
    }
}

if (!function_exists('kop_facility_pages_clean_notes')) {
    /** Free-text notes, minus the migration bookkeeping lines. */
    function kop_facility_pages_clean_notes($value) {
        $out = array();
        foreach (kop_facility_pages_text_items($value) as $t) {
            if (stripos($t, 'migration:') === 0) continue;
            $out[] = $t;
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_source_label')) {
    /**
     * The publication and its date, as a link names a source:
     * "Woodbury Reports, October 2010, p. 2" -> "Woodbury Reports, Oct 2010";
     * "r/troubledteens wiki, page "X" (as of 2025-12-18)" -> "r/troubledteens wiki, as of Dec 2025";
     * "HEAL, staff list for X (archived 2012-05-17)" -> "HEAL, archived May 2012";
     * "Fornits forum, post by X, March 2005" -> "Fornits, Mar 2005".
     */
    function kop_facility_pages_source_label($cite) {
        $cite = trim((string) $cite);
        $pub = '';
        foreach (array('Woodbury Reports', 'HEAL', 'r/troubledteens wiki', 'Fornits') as $p) {
            if (stripos($cite, $p) === 0) { $pub = $p; break; }
        }
        if ($pub === '') {
            $pub = trim(strtok($cite, ',('));
            if ($pub === '') $pub = 'Source';
        }
        $months = array('January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December');
        $when = '';
        if (preg_match('/\b(\d{4})-(\d{2})(?:-\d{2})?\b/', $cite, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            $when = substr($months[(int) $m[2] - 1], 0, 3) . ' ' . $m[1];
        } elseif (preg_match('/\b(' . implode('|', $months) . ')\s+(\d{4})\b/', $cite, $m)) {
            $when = substr($m[1], 0, 3) . ' ' . $m[2];
        } elseif (preg_match('/\b(1[89]\d{2}|20\d{2})\b/', $cite, $m)) {
            $when = $m[1];
        }
        if ($when !== '' && preg_match('/\b(as of|archived)\b/i', $cite, $w)) $when = strtolower($w[1]) . ' ' . $when;
        return $when !== '' ? $pub . ', ' . $when : $pub;
    }
}

if (!function_exists('kop_facility_pages_drop_left')) {
    /**
     * "Therapist (2007-2021, r/troubledteens wiki), left" -> without the ", left" the facts build used to add
     * (owner, 2026-10-08: a past date range already says they left).
     */
    function kop_facility_pages_drop_left($text) {
        return trim((string) preg_replace('/,\s*left\s*$/i', '', (string) $text));
    }
}

if (!function_exists('kop_facility_pages_role_plain')) {
    /**
     * A staff directory's "Category/Title" in plain words (Claude note #30, Provo Canyon School's former staff,
     * owner 2026-11-19): "Nurse/LPN" = "Nurse (LPN)", "Med/PAC" = "Physician Assistant (PA-C)", "Psych/Ph.D." =
     * "Psychologist (PhD)", "Therapy/ Supervisor" = "Therapy Supervisor", "Admissions/Dir." = "Admissions Director",
     * "Admin/CFO" = "CFO". Only those shapes: "Owner/Founder" or "Teacher/Coach" is two jobs and stays.
     * Each comma-separated title is read alone; a bracket after it stays. Display only.
     */
    function kop_facility_pages_role_plain($role) {
        $role = (string) $role;
        // A department alone is the whole line ("Former Therapy", "Admissions"): "Therapy staff", not a job title the
        // source never gave. Beside other titles it is left to the role tidy ("Therapy" beside "Therapist" goes).
        if (strpos($role, ',') === false && preg_match('/^(\s*(?:former\s+)?)(therapy|admissions|nursing|education|medical|maintenance|kitchen|recreation|marketing|admin|administration|residential|clinical|security|transport)(\s*(?:\([^()]*\))?\s*)$/i', $role, $m)) {
            $dept = strtolower($m[2]) === 'admin' ? 'Administration' : ucfirst(strtolower($m[2]));
            return $m[1] . $dept . ' staff' . $m[3];
        }
        if (strpos($role, '/') === false) return $role;
        $creds = array(
            'rn' => 'Nurse (RN)', 'r n' => 'Nurse (RN)', 'lpn' => 'Nurse (LPN)', 'l p n' => 'Nurse (LPN)', 'cna' => 'Nursing Assistant (CNA)',
            'aprn' => 'Nurse Practitioner (APRN)', 'np' => 'Nurse Practitioner', 'pac' => 'Physician Assistant (PA-C)', 'pa c' => 'Physician Assistant (PA-C)',
            'pa' => 'Physician Assistant', 'md' => 'Doctor (MD)', 'psychiatrist' => 'Psychiatrist', 'physician' => 'Physician',
            'phd' => 'Psychologist (PhD)', 'ph d' => 'Psychologist (PhD)', 'psyd' => 'Psychologist (PsyD)', 'psy d' => 'Psychologist (PsyD)',
            'trs' => 'Recreational Therapist (CTRS)', 'ctrs' => 'Recreational Therapist (CTRS)',
        );
        $key = static function ($s) { return trim(preg_replace('/[^a-z]+/', ' ', strtolower($s))); };
        $parts = preg_split('/(,(?![^()]*\)))/', $role, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $n => $part) {
            if ($part === ',' || strpos($part, '/') === false) continue;
            if (!preg_match('/^(\s*(?:former\s+)?)([A-Za-z.]{2,12})\s*\/\s*([A-Za-z.\- ]{2,30}?)(\s*(?:\([^()]*\))?\s*)$/i', $part, $m)) continue;
            list(, $lead, $cat, $title, $tail) = $m;
            $c = $key($cat);
            $t = $key($title);
            $out = null;
            if (in_array($c, array('nurse', 'nursing', 'med', 'medical', 'psych', 'psychiatry', 'ctrs', 'rec', 'recreation'), true) && isset($creds[$t])) {
                $out = $t === 'md' && preg_match('/^psych/', $c) ? 'Psychiatrist (MD)' : $creds[$t];
            } elseif (in_array($t, array('md', 'm d'), true) && in_array($c, array('psychiatrist', 'physician', 'doctor'), true)) {
                $out = ucfirst($c) . ' (MD)';
            } elseif (in_array($c, array('admin', 'administration'), true) && preg_match('/^[A-Z]{2,4}$/', trim($title))) {
                $out = trim($title);   // "Admin/CFO": the title is the job
            } elseif (in_array($t, array('dir', 'director', 'supervisor', 'coordinator', 'manager'), true)
                && in_array($c, array('therapy', 'admissions', 'group', 'education', 'clinical', 'medical', 'nursing', 'residential', 'program', 'recreation', 'rec', 'academic', 'school'), true)) {
                $out = ucfirst($c === 'rec' ? 'recreation' : $c) . ' ' . ($t === 'dir' ? 'Director' : ucfirst($t));
            }
            if ($out !== null) $parts[$n] = $lead . $out . $tail;
        }
        return implode('', $parts);
    }
}

if (!function_exists('kop_facility_pages_role_tidy')) {
    /**
     * One role line with each job said once (Claude notes #28, #29, owner 2026-11-19). Titles are split at commas
     * outside brackets; a title is dropped when another title says it all ("Director of Business Development/
     * Admissions" beside "Director of Business Development and Admissions", "Marketing Director" and "Admissions
     * Director" beside "Marketing/Admissions Director", "Therapy" beside "Therapist", "CEO" beside "Chief Executive
     * Officer"), unless the longer one only adds a rank ("Director" beside "Assistant Director" stays: two jobs).
     * A bare "Staff", "Management Staff" or "Management team" goes when a real title is there. "(Former)" goes. A
     * dropped title's dates move to the title that stays (unless it has its own, when both stay); a dropped title's
     * note ("Therapy (2005 became Director of Bus. Dev.)") goes when the line already names that job, else the title
     * stays. A line that started "Former " still does. Display only: records keep their text.
     */
    function kop_facility_pages_role_tidy($role) {
        $role = kop_facility_pages_role_plain(trim((string) $role));
        if ($role === '' || strpos($role, ',') === false && !preg_match('/\(\s*former\s*\)/i', $role)) return $role;
        $former = (bool) preg_match('/^former\s/i', $role);
        // A title's words, abbreviations spelled out: "Dir. of Bus. Dev." = "Director of Business Development".
        $words_of = static function ($text) {
            $core = strtolower((string) $text);
            // "Co-Founder" is one job, not "co" + "Founder": "Executive Director" beside "Co-Founder and Executive
            // Director" goes, "Owner" beside "Co-owner" stays.
            $core = preg_replace('/\bco-\s*(?=[a-z])/', 'co', $core);
            $core = preg_replace(
                array('/\bvice\s+pres\b\.?/', '/\bvp\b\.?/', '/\bpres\b\.?/'),
                array(' vice president ', ' vice president ', ' president '),
                $core);
            $core = preg_replace(
                array('/\bbus\.?\s*dev\b\.?/', '/\bdir\b\.?/', '/\bsvcs?\b\.?/', '/\brec\b\.?/', '/\brecreation\b/', '/\bexec\b\.?/',
                    '/\bmgmt\b\.?/', '/\btherapy\b/', '/\bceo\b/', '/\bcoo\b/', '/\bcfo\b/', '/&/'),
                array(' business development ', ' director ', ' services ', ' recreational ', 'recreational', ' executive ',
                    ' management ', 'therapist', ' chief executive officer ', ' chief operating officer ', ' chief financial officer ', ' and '),
                $core);
            $words = preg_split('/[^a-z0-9]+/', $core, -1, PREG_SPLIT_NO_EMPTY);
            return array_values(array_unique(array_diff($words, array('of', 'and', 'the', 'for', 'a', 'former', 'formerly', 'later', 'then', 'now', 'previously'))));
        };
        $titles = array();
        foreach (preg_split('/,(?![^()]*\))/', $role) as $t) {
            $t = trim(preg_replace('/\s*\(\s*former\s*\)/i', '', $t));
            if ($t === '') continue;
            $bracket = preg_match('/\(([^()]*)\)\s*$/', $t, $m) ? trim($m[1]) : '';
            $titles[] = array('text' => $t, 'bracket' => $bracket, 'words' => $words_of(preg_replace('/\([^()]*\)/', ' ', $t)));
        }
        $generic = static function (array $w) {
            sort($w);
            return in_array(implode(' ', $w), array('', 'staff', 'management staff', 'management team', 'employee', 'unit staff'), true);
        };
        $plain = static function ($text) {
            return preg_match_all('/\btherapy\b|\b[a-z]{2,5}\.|\(/i', preg_replace('/\([^()]*\)\s*$/', '', (string) $text));
        };
        $ranks = array('assistant', 'associate', 'deputy', 'vice', 'co', 'interim', 'acting', 'senior', 'junior', 'regional', 'lead', 'head');
        $real = array_filter($titles, static function ($t) use ($generic) { return !$generic($t['words']); });
        $keep = array();
        foreach ($titles as $i => $t) {
            if ($generic($t['words'])) {
                if ($real) continue;
                $keep[$i] = $t;
                continue;
            }
            $by = null;
            foreach ($titles as $j => $o) {
                if ($j === $i || $generic($o['words'])) continue;
                if (array_diff($t['words'], $o['words'])) continue;
                $extra = array_diff($o['words'], $t['words']);
                // The same words: the plainer one stays ("Therapist" over "Therapy", "Director" over "Dir."), else the first.
                if (!$extra && ($plain($o['text']) > $plain($t['text']) || ($plain($o['text']) === $plain($t['text']) && $j > $i))) continue;
                if (array_intersect($extra, $ranks)) continue; // "Assistant Director" is not "Director"
                $by = $j;
                break;
            }
            if ($by === null) { $keep[$i] = $t; continue; }
            $keep[$i] = $t + array('into' => $by);
        }
        // A bracket of dates ("2002-2022", "from 1998, r/troubledteens wiki") may move to another title; a note
        // ("2005 became Director of Bus. Dev.") reads wrong anywhere else (owner, 2026-11-19).
        $dates_only = static function ($bracket) {
            if (!preg_match('/\b(?:19|20)\d{2}\b/', $bracket)) return false;
            $w = preg_split('/[^a-z]+/', strtolower(preg_replace('#r/troubledteens#i', ' ', $bracket)), -1, PREG_SPLIT_NO_EMPTY);
            return !array_diff($w, array('from', 'until', 'since', 'to', 'before', 'after', 'circa', 'c', 's', 'about', 'wiki', 'heal', 'woodbury', 'reports', 'fornits'));
        };
        // Follow each drop to the title that stays; carry its dates there when that one has none. A note naming
        // a job the line already says goes with its title; any other note keeps its title.
        $out = array();
        foreach ($keep as $i => $t) if (!isset($t['into'])) $out[$i] = $t;
        foreach ($keep as $i => $t) {
            if (!isset($t['into'])) continue;
            $to = $t['into'];
            $seen = array();
            while (!isset($out[$to]) && isset($keep[$to]['into']) && !isset($seen[$to])) { $seen[$to] = true; $to = $keep[$to]['into']; }
            if (!isset($out[$to])) { $out[$i] = $t; continue; }
            if ($t['bracket'] === '' || $t['bracket'] === $out[$to]['bracket']) continue;
            if (!$dates_only($t['bracket'])) {
                $note = array_values(array_diff($words_of($t['bracket']), array('became', 'promoted', 'to', 'in', 'as', 'from', 'until', 'since', 'was', 'named')));
                $note = array_filter($note, static function ($w) { return !ctype_digit($w); });
                $said = false;
                foreach ($out as $o) if ($note && !array_diff($note, $o['words'])) { $said = true; break; }
                if (!$said) $out[$i] = $t;
                continue;
            }
            if ($out[$to]['bracket'] === '') {
                $out[$to]['text'] .= ' (' . $t['bracket'] . ')';
                $out[$to]['bracket'] = $t['bracket'];
                continue;
            }
            $out[$i] = $t;
        }
        ksort($out);
        $line = implode(', ', array_map(static function ($t) { return $t['text']; }, $out));
        if ($former && !preg_match('/^former\s/i', $line)) $line = 'Former ' . preg_replace('/^(?:later|then|now|previously|formerly)\s+/i', '', $line);
        return $line;
    }
}

if (!function_exists('kop_facility_pages_staff_items')) {
    /**
     * The staff lists as the page shows them: {text, source, url} per entry,
     * the source being where the entry came from (Woodbury Facts, Fornits).
     */
    /**
     * The staff lists as display items. A person ({name, role, pastJobs}) also
     * carries 'name', 'role' and 'career': the other places in the industry
     * they worked, read from their pastJobs, the staff lists of the other
     * records and the network map (kop_facility_pages_person_career()).
     * $facility_id leaves this program out of the career.
     */
    function kop_facility_pages_staff_items($staff, $facility_id = 0) {
        $out = array();
        if (!is_array($staff)) return $out;
        foreach (array('administrator', 'notableStaff', 'pastTTIJobs') as $k) {
            $items = array();
            foreach (kop_facility_list($staff[$k] ?? null) as $item) {
                $text = kop_facility_pages_text_items(array($item));
                if (!$text) continue;
                $cite = is_array($item) ? trim((string) ($item['source'] ?? '')) : '';
                $url = is_array($item) ? trim((string) ($item['sourceUrl'] ?? '')) : '';
                $entry = array('text' => $text[0], 'source' => $cite !== '' ? kop_facility_pages_source_label($cite) : '',
                    'cite' => $cite, 'url' => preg_match('#^https?://#i', $url) ? $url : '');
                if ($k !== 'pastTTIJobs' && is_array($item) && trim((string) ($item['name'] ?? '')) !== '') {
                    $name = trim((string) $item['name']);
                    // "Admissions: Jane Doe" from the old forms: the label is her role.
                    $role = kop_facility_pages_drop_left((string) ($item['role'] ?? ''));
                    // Its years and source as the card cites them, not "(2017, r/troubledteens wiki)" (Claude note #20).
                    if (function_exists('kop_scy_role_display')) $role = kop_scy_role_display($role, $cite);
                    $role = kop_facility_pages_role_tidy($role);
                    $entry['text'] = kop_facility_pages_drop_left($entry['text']);
                    if (preg_match('/^([A-Za-z][A-Za-z &\/-]{2,40}):\s*(\S.*)$/', $name, $m)) {
                        $name = $m[2];
                        if ($role === '') $role = $m[1];
                    }
                    $entry['name'] = $name;
                    $entry['role'] = $role;
                    $entry['personId'] = (int) ($item['personId'] ?? 0);
                    $entry['career'] = kop_facility_pages_person_career($name, (string) ($item['pastJobs'] ?? ''), (int) $facility_id, $entry['personId']);
                    // Family, business partners (KOP Tools > People, inc/person-relations.php).
                    $entry['relations'] = function_exists('kop_prel_public_lines') ? kop_prel_public_lines($entry['personId']) : array();
                }
                $items[] = $entry;
            }
            if ($items) $out[$k] = $items;
        }
        // One person entered twice (both lists, or two spellings under one person id): the first entry stays.
        $seen = array();
        foreach (array('administrator', 'notableStaff') as $k) {
            if (empty($out[$k])) continue;
            $out[$k] = array_values(array_filter($out[$k], static function ($e) use (&$seen) {
                if (!isset($e['name'])) return true;
                $key = kop_facility_pages_group_key($e['name'], (int) $e['personId']);
                if ($key === '') return true;
                if (isset($seen[$key])) return false;
                return $seen[$key] = true;
            }));
            if (!$out[$k]) unset($out[$k]);
        }
        // "Staff who came from other programs" repeats the cards when a line ("Robert H. Crist and Kreg Gillman: founded
        // Silverado Academy") is only about people listed above whose card already has their other jobs (Claude note #16).
        if (!empty($out['pastTTIJobs'])) {
            $shown = array();
            foreach (array('administrator', 'notableStaff') as $k) {
                foreach ($out[$k] ?? array() as $e) {
                    if (!isset($e['name']) || empty($e['career'])) continue;
                    $shown[kop_facility_pages_person_line_key($e['name'])] = true;
                    // "Brent Hall" in a line is the card's "Brent R. Hall" (kop_people's name key drops the initial).
                    $kop_loose = kop_facility_pages_person_key($e['name']);
                    if ($kop_loose !== '') $shown['loose:' . $kop_loose] = true;
                }
            }
            $out['pastTTIJobs'] = array_values(array_filter($out['pastTTIJobs'], static function ($e) use ($shown) {
                if (!preg_match('/^([^:]{3,160}):\s*\S/', (string) $e['text'], $m)) return true;
                $names = preg_split('/\s*,\s*(?:and\s+)?|\s+and\s+/', trim($m[1]));
                foreach ($names as $n) {
                    if (isset($shown[kop_facility_pages_person_line_key($n)])) continue;
                    // A line name with no middle initial matches a card that has one; "Robert B." never matches "Robert W.".
                    $has_initial = preg_match('/\s[A-Za-z]\.?\s/', ' ' . $n . ' ');
                    if (!$has_initial && isset($shown['loose:' . kop_facility_pages_person_key($n)])) continue;
                    return true;
                }
                return false;
            }));
            if (!$out['pastTTIJobs']) unset($out['pastTTIJobs']);
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_person_line_key')) {
    /** A person's name as a match key: lower case, no "Dr.", no punctuation or spaces. */
    function kop_facility_pages_person_line_key($name) {
        $name = preg_replace('/^(?:dr|mr|mrs|ms)\.?\s+/i', '', trim((string) $name));
        return preg_replace('/[^a-z0-9]+/', '', strtolower($name));
    }
}

if (!function_exists('kop_facility_pages_incidents')) {
    /**
     * The criticalIncidents lines as a timeline, oldest first:
     * [{when, year, kind, text, source, cite, url}]. A line reads
     * "[Reported] <date>: [<Kind>:] text [(<citation>: url)]"; anything that
     * does not is kept whole, undated, at the end.
     */
    function kop_facility_pages_incidents(array $lines) {
        $out = array();
        foreach ($lines as $i => $line) {
            $text = trim((string) $line);
            if ($text === '') continue;
            $cite = '';
            $url = '';
            // Two brackets inside: 'page "National Association of Therapeutic Schools and Programs (NATSAP)" (as of 2025-12-18)' (Claude note #21).
            if (preg_match('#\s*\(((?:Fornits|Woodbury Reports|HEAL|r/troubledteens wiki)[^()]*(?:\([^()]*\)[^()]*)*)\)\s*\.?$#', $text, $m)) {
                $text = trim(substr($text, 0, -strlen($m[0])));
                if (preg_match('#:?\s*(https?://\S+)$#', $m[1], $u)) {
                    $url = rtrim($u[1], ').');
                    $cite = trim(substr($m[1], 0, -strlen($u[0])));
                } else {
                    $cite = trim($m[1]);
                }
            }
            $when = '';
            $reported = false;
            $sort = 0;
            $names = array('January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December');
            $months = 'Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|June?|July?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?';
            if (preg_match('/^(Reported\s+)?(\d{4})-(\d{2})(?:-(\d{2}))?\s*:\s*/u', $text, $m) && (int) $m[3] >= 1 && (int) $m[3] <= 12) {
                // 2000-02-06 / 2025-12, as the wiki and Woodbury facts write them: "February 6, 2000" / "December 2025".
                $reported = $m[1] !== '';
                $day = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : 0;
                $when = $names[(int) $m[3] - 1] . ($day ? ' ' . $day . ',' : '') . ' ' . $m[2];
                $sort = (int) $m[3] * 100 + $day;
                $text = substr($text, strlen($m[0]));
            } elseif (preg_match('/^(Reported\s+)?((?:(' . $months . ')\.?\s+(?:(\d{1,2}),?\s+)?)?\d{4}(?:\s*(?:-|to|\x{2013})\s*\d{2,4})?)\s*:\s*/u', $text, $m)) {
                $reported = $m[1] !== '';
                $when = trim($m[2]);
                if (!empty($m[3])) {
                    foreach ($names as $n => $name) {
                        if (stripos($name, substr($m[3], 0, 3)) === 0) $sort = ($n + 1) * 100 + (int) ($m[4] ?? 0);
                    }
                }
                $text = substr($text, strlen($m[0]));
            }
            $kind = '';
            if (preg_match('/^([A-Z][a-z]+(?:\s[a-z]+){0,2}):\s+(?=\S)/', $text, $m)) {
                $kind = $m[1];
                $text = substr($text, strlen($m[0]));
            }
            // "Reported" + the date a wiki page was read ("as of 2025-12-18") or a
            // Wayback capture ("archived 2006-07-20") says when we copied the page,
            // not when it happened or was reported: the item's own words date it,
            // else it has no date (placed beside the item it is about, below).
            $snap = false;
            if ($reported && preg_match('/\((?:as of|archived) \d{4}-\d{2}(?:-\d{2})?\)$/', $cite)) {
                list($when, $sort) = kop_facility_pages_incident_text_date($text);
                $reported = false;
                $snap = $when === '';
            }
            $year = preg_match('/\d{4}/', $when, $y) ? (int) $y[0] : 9999;
            $out[] = array(
                'when'   => $when !== '' ? ($reported ? 'Reported ' . $when : $when) : '',
                'year'   => $year,
                'kind'   => $kind,
                'text'   => function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1) : ucfirst($text),
                'source' => $cite !== '' ? kop_facility_pages_source_label($cite) : '',
                'cite'   => $cite,
                'url'    => $url,
                'i'      => $i,
                'sort'   => $sort,
                'snap'   => $snap,
            );
        }
        kop_facility_pages_incidents_place_undated($out);
        usort($out, static function ($a, $b) { return ($a['year'] <=> $b['year']) ?: ($a['sort'] <=> $b['sort']) ?: (($a['after'] ?? $a['i']) <=> ($b['after'] ?? $b['i'])); });
        foreach ($out as &$o) unset($o['snap'], $o['after']);
        unset($o);
        return kop_facility_pages_incidents_dedupe($out);
    }
}

if (!function_exists('kop_facility_pages_incident_text_date')) {
    /**
     * The date an incident's own words give: [when, sort] ("September 2008",
     * "2018-2019", "2017"), the first one named; ['', 0] when none. A year after
     * "since", "until", "before" or "by" is not when it happened.
     */
    function kop_facility_pages_incident_text_date($text) {
        $names = array('January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December');
        $yr = '(?:19[4-9]\d|20[0-4]\d)';
        $re = '/\b(?:(' . implode('|', $names) . ')\s+(?:(\d{1,2}),?\s+)?(' . $yr . ')|(' . $yr . ')\s*(?:-|\x{2013}|to)\s*(' . $yr . ')|(' . $yr . '))\b/u';
        if (!preg_match_all($re, (string) $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return array('', 0);
        $now = (int) gmdate('Y');
        foreach ($all as $m) {
            $before = substr((string) $text, max(0, $m[0][1] - 8), min(8, $m[0][1]));
            if (preg_match('/\b(?:since|until|before|by)\s*$/i', $before)) continue;
            if (!empty($m[3][0]) && $m[3][1] >= 0) {
                if ((int) $m[3][0] > $now) continue;
                $mo = array_search($m[1][0], $names, true) + 1;
                $day = !empty($m[2][0]) && $m[2][1] >= 0 ? (int) $m[2][0] : 0;
                return array($m[1][0] . ($day ? ' ' . $day . ',' : '') . ' ' . $m[3][0], $mo * 100 + $day);
            }
            if (!empty($m[4][0]) && $m[4][1] >= 0) {
                if ((int) $m[4][0] > $now || (int) $m[5][0] < (int) $m[4][0]) continue;
                return array($m[4][0] . "\u{2013}" . $m[5][0], 0);
            }
            if (!empty($m[6][0]) && (int) $m[6][0] <= $now) return array($m[6][0], 0);
        }
        return array('', 0);
    }
}

if (!function_exists('kop_facility_pages_incidents_place_undated')) {
    /**
     * An incident left with no date (marked 'snap') that plainly follows on
     * from a dated one (the lawsuit over a paralysed resident and the injury
     * itself) is placed right after it, still undated; the rest stay at the end.
     * "Plainly": shared lowercase words that are not the usual ones (names do
     * not count: every line about a program names it), worth 2 or more with a
     * word of 8+ letters worth 2, and no other dated item scoring as much.
     * Survivors' summaries of the program as a whole are never placed.
     */
    function kop_facility_pages_incidents_place_undated(array &$out) {
        static $common = null;
        if ($common === null) {
            $common = array_flip(explode(' ', 'about after also another away been being but by could did does during each from had has have her him his into its more most other over said same says some staff such than that their them then there these they this those through under were what when where which while who with would years year program programs school schools survivor survivors resident residents student students students\' youth child children teen teens parent parents report reports reported reportedly alleged alleges allegation review reviews former abuse abused physical emotional verbal sexual restraint restraints used made make forced including include page wiki facility center academy ranch treatment restrained restraining restrain isolation isolated solitary confinement punishment punished punishments allegedly according deprivation deprived neglect neglected medical manual labor labour communication restrictions conditions including violent excessive multiple several members member behavior behavioral therapy therapist counselor counselors negligence negligent wilderness lack lacking'));
        }
        $words = static function ($t) use ($common) {
            preg_match_all("/(?<![A-Za-z'])[a-z]{4,}(?![A-Za-z])/", str_replace("'s", '', (string) $t), $m);
            return array_diff_key(array_flip($m[0]), $common);
        };
        $dated = array();
        foreach ($out as $k => $o) {
            if ($o['year'] !== 9999) $dated[$k] = $words($o['text']);
        }
        if (!$dated) return;
        foreach ($out as $k => &$o) {
            // "Survivors report ...": the program in general, not one event.
            if (empty($o['snap']) || preg_match('/^(?:Survivors|Parents and survivors|Survivors and parents|Allegations include)b/', $o['text'])) continue;
            $mine = $words($o['text']);
            $best = 0;
            $at = -1;
            $tie = false;
            foreach ($dated as $dk => $w) {
                $n = 0;
                foreach (array_intersect_key($mine, $w) as $word => $_) $n += strlen($word) >= 8 ? 2 : 1;
                if ($n > $best) { $best = $n; $at = $dk; $tie = false; }
                elseif ($n === $best) $tie = true;
            }
            if ($best >= 2 && !$tie) {
                $o['year'] = $out[$at]['year'];
                $o['sort'] = $out[$at]['sort'] + 0.5;
                $o['after'] = $out[$at]['i'] + 0.5;
            }
        }
        unset($o);
    }
}

if (!function_exists('kop_facility_pages_wiki_url')) {
    /**
     * The address of the r/troubledteens wiki page a citation names
     * ('r/troubledteens wiki, page "<title>" (as of <date>)'), from
     * js/data/reddit-wiki/page-urls.json (scripts/build-wiki-page-urls.py):
     * the page of that title and date, else the only page of that title.
     * '' when the citation names none or the title is not known.
     */
    function kop_facility_pages_wiki_url($cite) {
        static $map = null;
        if (!preg_match('/r\/troubledteens wiki, page "([^"]+)"(?: \(as of (\d{4}-\d{2}-\d{2})\))?/', (string) $cite, $m)) return '';
        if ($map === null) {
            $file = dirname(__DIR__) . '/js/data/reddit-wiki/page-urls.json';
            $map = is_readable($file) ? (array) json_decode((string) file_get_contents($file), true) : array();
        }
        $title = trim($m[1]);
        if (!empty($m[2]) && isset($map['dated'][$title . '|' . $m[2]])) return (string) $map['dated'][$title . '|' . $m[2]];
        return (string) ($map['titles'][$title] ?? '');
    }
}

if (!function_exists('kop_facility_pages_woodbury_url')) {
    /**
     * Our copy of the Woodbury Reports issue a citation names, at its page: "Woodbury Reports, March 2007,
     * p. 3" -> .../woodbury-0307.pdf#page=3. The issues are in the media library as woodbury-MMYY.pdf
     * (read once from the attachment list, cached a day). '' when the citation names no issue we hold.
     */
    function kop_facility_pages_woodbury_url($cite) {
        static $issues = null;
        $months = array('jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12);
        if (!preg_match('/Woodbury Reports,?\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s+((?:19|20)\d{2})(?:\s*\(#\d+\))?(?:,\s*pp?\.\s*(\d+))?/i', (string) $cite, $m)) return '';
        if ($issues === null) {
            $issues = function_exists('get_transient') ? get_transient('kop_fp_woodbury_issues') : false;
            if (!is_array($issues)) {
                global $wpdb;
                $issues = array();
                $files = isset($wpdb) ? (array) $wpdb->get_col("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE '%woodbury-%.pdf'") : array();
                $base = function_exists('wp_upload_dir') ? rtrim((string) (wp_upload_dir(null, false)['baseurl'] ?? ''), '/') : '';
                foreach ($files as $f) {
                    if (!preg_match('/(?:^|\/)woodbury-(\d{4})\.pdf$/i', (string) $f, $fm)) continue;
                    // The 2024/12 import is the full run; keep it over a stray copy elsewhere.
                    if (!isset($issues[$fm[1]]) || strpos((string) $f, '2024/12/') === 0) $issues[$fm[1]] = $base . '/' . ltrim((string) $f, '/');
                }
                if (function_exists('set_transient')) set_transient('kop_fp_woodbury_issues', $issues, DAY_IN_SECONDS);
            }
        }
        $key = sprintf('%02d%02d', $months[strtolower(substr($m[1], 0, 3))], (int) $m[2] % 100);
        if (!isset($issues[$key])) return '';
        return $issues[$key] . (!empty($m[3]) ? '#page=' . (int) $m[3] : '');
    }
}

if (!function_exists('kop_facility_pages_cite_url')) {
    /** Where a citation with no address can still link: the wiki page it names, else our copy of the Woodbury issue. */
    function kop_facility_pages_cite_url($cite) {
        $url = kop_facility_pages_wiki_url($cite);
        if ($url === '') $url = kop_facility_pages_woodbury_url($cite);
        return $url !== '' ? $url : kop_facility_pages_heal_url($cite);
    }
}

if (!function_exists('kop_facility_pages_heal_url')) {
    /**
     * The archived HEAL page a citation names ("HEAL, staff list for ViewPoint Center (archived 2025-07-12)"),
     * where any record gives that same citation with its Wayback address. Read from facilities_v2 once a day.
     */
    function kop_facility_pages_heal_url($cite) {
        static $map = null;
        $cite = trim((string) $cite);
        if (strpos($cite, 'HEAL, ') !== 0) return '';
        if ($map === null) {
            $map = function_exists('get_transient') ? get_transient('kop_fp_heal_cites') : false;
            if (!is_array($map)) {
                global $wpdb;
                $map = array();
                $docs = isset($wpdb) ? (array) $wpdb->get_col("SELECT json_data FROM facilities_v2 WHERE json_data LIKE '%HEAL, %archived%http%'") : array();
                foreach ($docs as $d) {
                    // In the stored JSON a quote is \" and a slash may be \/.
                    $d = str_replace(array('\\/', '\\"'), array('/', '"'), (string) $d);
                    if (!preg_match_all('#\((HEAL, [^()"]*\(archived \d{4}-\d{2}-\d{2}\)):\s*(https?://[^\s"()]+)\)#', $d, $mm, PREG_SET_ORDER)) continue;
                    foreach ($mm as $m) if (!isset($map[$m[1]])) $map[$m[1]] = rtrim($m[2], '.,;');
                }
                if (function_exists('set_transient')) set_transient('kop_fp_heal_cites', $map, DAY_IN_SECONDS);
            }
        }
        return (string) ($map[$cite] ?? '');
    }
}

if (!function_exists('kop_facility_pages_sources_html')) {
    /**
     * Where a fact, staff entry or incident came from: the word "source" (source 1, source 2 ...) linking to
     * the page it cites, the full citation in the link's preview. $sources: [{source, cite, url}]. A citation
     * that only points back to us is not shown; the Woodbury Reports wording is never the preview.
     */
    function kop_facility_pages_sources_html($sources, $tag = 'dd') {
        $sources = array_values(array_filter((array) $sources, static function ($s) { return is_array($s) && !kop_facility_pages_is_own_source($s); }));
        if (!$sources) return '';
        $links = array();
        foreach ($sources as $n => $src) {
            $label = 'source' . (count($sources) > 1 ? ' ' . ($n + 1) : '');
            $cite = (string) ($src['cite'] ?? '');
            $preview = $cite !== '' ? $cite : (string) ($src['source'] ?? '');
            if (stripos($preview, 'Woodbury Reports') !== false) $preview = '';
            $url = (string) ($src['url'] ?? '');
            if ($url === '') $url = kop_facility_pages_cite_url($cite);
            $links[] = $url !== '' && function_exists('kop_citation_link')
                ? kop_citation_link($url, $label, $preview, true, '', true)
                // No address: js/citation-previews.js still numbers it and lists the citation text under Sources.
                : '<span class="kop-cite-text" title="' . esc_attr($preview) . '">' . esc_html($label) . '</span>';
        }
        return '<' . $tag . ' class="kop-fp-src">' . implode(', ', $links) . '</' . $tag . '>';
    }
}

if (!function_exists('kop_facility_pages_woodbury_clean')) {
    /**
     * Text without the Woodbury Reports wording: "(Woodbury Reports, February 2009, p. 20)" goes,
     * "(2009-2010, Woodbury Reports)" keeps its years. The citation is the "source" link, which opens our
     * copy of the issue; the newsletter's name, date and page add nothing a reader needs beside it.
     */
    function kop_facility_pages_woodbury_clean($text) {
        $text = (string) $text;
        if (stripos($text, 'Woodbury Reports') === false) return $text;
        $words = '#(?:,\s*)?Woodbury Reports(?:,\s*[A-Za-z]+\.?\s+\d{4})?(?:\s*\(\#\d+\))?(?:,\s*pp?\.\s*[\d\x{2013}-]+)?(?:,\s*)?#iu';
        $out = preg_replace_callback('#\(((?:[^()]|\([^()]*\))*)\)#', static function ($m) use ($words) {
            if (stripos($m[1], 'Woodbury Reports') === false) return $m[0];
            // "(Woodbury Reports, August 2000: https://...)" leaves ": https://...": the colon goes with the wording.
            $kept = trim(preg_replace('/\s+/', ' ', (string) preg_replace($words, ' ', $m[1])), " \t\n,;:");
            return $kept !== '' ? '(' . $kept . ')' : '';
        }, $text);
        $out = preg_replace('/[ \t]{2,}/', ' ', (string) $out);
        return trim((string) preg_replace('/\s+([.,;:])/', '$1', $out));
    }
}

if (!function_exists('kop_facility_pages_is_own_source')) {
    /**
     * A citation that only points back to us ("Kids Over Profits network map", a page of this site) says
     * nothing a reader can check, so it is not shown. Our copies of other people's documents in the media
     * library (/wp-content/uploads/) still count: they are the issue, report or filing itself.
     * $src: {source, cite, url}.
     */
    function kop_facility_pages_is_own_source($src) {
        if (!is_array($src)) return false;
        $words = trim((string) ($src['cite'] ?? '') . ' ' . (string) ($src['source'] ?? ''));
        if ($words !== '' && stripos($words, 'woodbury') === false && preg_match('/kids over profits|\bnetwork map\b|\bKOP\b/i', $words)) return true;
        $url = trim((string) ($src['url'] ?? ''));
        if ($url === '') return false;
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $own = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $relative = $host === '' && strpos($url, '/') === 0;
        if (!$relative && ($host === '' || preg_replace('/^www\./', '', $host) !== preg_replace('/^www\./', '', $own))) return false;
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        return strpos($path, '/wp-content/') !== 0;
    }
}

if (!function_exists('kop_facility_pages_tidy_citations')) {
    /**
     * Entries ({text, source, cite, url, also[]}) with the citations that are just us removed and the
     * Woodbury wording taken out of their text. A list of plain strings is cleaned the same way.
     */
    function kop_facility_pages_tidy_citations(array $items) {
        foreach ($items as $k => $it) {
            if (is_string($it)) {
                $items[$k] = kop_facility_pages_woodbury_clean($it);
                continue;
            }
            if (!is_array($it)) continue;
            if (isset($it['text']) && is_string($it['text'])) $it['text'] = kop_facility_pages_woodbury_clean($it['text']);
            if (isset($it['role']) && is_string($it['role'])) $it['role'] = kop_facility_pages_woodbury_clean($it['role']);
            if (kop_facility_pages_is_own_source($it)) {
                foreach (array('source', 'cite', 'url') as $f) if (array_key_exists($f, $it)) $it[$f] = '';
            }
            if (isset($it['also']) && is_array($it['also'])) {
                $it['also'] = array_values(array_filter($it['also'], static function ($a) { return !kop_facility_pages_is_own_source($a); }));
            }
            $items[$k] = $it;
        }
        return $items;
    }
}

if (!function_exists('kop_facility_pages_cited_html')) {
    /**
     * A note's text as HTML with each web address shown as a "source" link
     * (kop_citation_link(), the citation before it as the preview), never the
     * address itself: "(Form 10-K for 2003: https://...)" reads
     * "(Form 10-K for 2003, source)". Everything else is escaped. A Woodbury Reports
     * citation is only the link: "(Woodbury Reports, May 2007, p. 20) https://..." and
     * "(Woodbury Reports, May 2007, p. 20: https://...)" both read "(source)".
     */
    function kop_facility_pages_cited_html($text) {
        $text = (string) $text;
        if (!preg_match_all('#(:\s*)?(https?://[^\s<>"]+)#', $text, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            return esc_html(kop_facility_pages_woodbury_clean($text));
        }
        $out = '';
        $at = 0;
        $link = static function ($url, $cite) {
            return function_exists('kop_citation_link')
                ? kop_citation_link($url, 'source', $cite, true, '', true)
                : '<a href="' . esc_url($url) . '" target="_blank" rel="noopener nofollow">source</a>';
        };
        $woodbury_open = '#\(\s*(?:[^()]|\([^()]*\))*Woodbury Reports(?:[^()]|\([^()]*\))*$#i';        // "(Woodbury Reports, ...: " then the address
        $woodbury_closed = '#\s*\((?:[^()]|\([^()]*\))*Woodbury Reports(?:[^()]|\([^()]*\))*\)\s*$#i'; // "(Woodbury Reports, ...) " then the address
        foreach ($m as $hit) {
            $url = rtrim($hit[2][0], '.,;)');
            $start = $hit[0][1];
            $before = substr($text, $at, $start - $at);
            if ($hit[1][0] !== '' && preg_match($woodbury_open, $before)) {
                $before = preg_replace($woodbury_open, '', $before);
                $out .= esc_html(kop_facility_pages_woodbury_clean($before)) . '(' . $link($url, '');
                $at = $hit[2][1] + strlen($url);
                continue;
            }
            if ($hit[1][0] === '' && preg_match($woodbury_closed, $before)) {
                $before = preg_replace($woodbury_closed, '', $before);
                $out .= esc_html(kop_facility_pages_woodbury_clean($before)) . ' (' . $link($url, '') . ')';
                $at = $hit[2][1] + strlen($url);
                continue;
            }
            // The citation the address belongs to: from the last "(" or ";" before it.
            $cite = trim(preg_replace('#^.*[(;]#s', '', $before), " \t\n)");
            $out .= esc_html(kop_facility_pages_woodbury_clean($before)) . ($hit[1][0] !== '' ? ', ' : '');
            $out .= $link($url, stripos($cite, 'Woodbury Reports') !== false ? '' : $cite);
            $at = $hit[2][1] + strlen($url);
        }
        return $out . esc_html(kop_facility_pages_woodbury_clean(substr($text, $at)));
    }
}

if (!function_exists('kop_facility_pages_incidents_dedupe')) {
    /**
     * One event written twice (two records merged, two wiki pages): the same
     * year, the same "N-year-old", and three more words in common. The fuller
     * one stays (exact date first, then the longer text); the other's source
     * is added to it. Anything less alike is kept as it is.
     * Also (Claude note #21, owner 2026-11-17: "a vague version and a detailed version of the same event keep
     * getting stacked back to back"): the same year and most of the shorter one's own words in the longer one
     * ("1974: shut down over child abuse and neglect allegations; reopened the same year" beside the wiki's
     * "Provo Canyon School was shut down and quickly reopened in 1974 due to child abuse and neglect"),
     * kop_facility_pages_incident_same().
     */
    function kop_facility_pages_incidents_dedupe(array $items) {
        $stop = array_flip(explode(' ', 'that this with from after into their were have been staff facility program center treatment about which while there where when what they them his her him she'));
        $words = static function ($t) use ($stop) {
            preg_match_all('/[a-z]{4,}/', strtolower((string) $t), $m);
            return array_diff_key(array_flip($m[0]), $stop);
        };
        $common = kop_facility_pages_incident_common(array_column($items, 'text'));
        $keep = array();
        foreach ($items as $inc) {
            $dupe = null;
            if ($inc['year'] !== 9999 && preg_match('/\b(\d{1,2})[- ]year[- ]old\b/i', $inc['text'], $age)) {
                foreach ($keep as $k => $other) {
                    if ($other['year'] !== $inc['year'] || !preg_match('/\b' . $age[1] . '[- ]year[- ]old\b/i', $other['text'])) continue;
                    if (count(array_intersect_key($words($inc['text']), $words($other['text']))) >= 3) { $dupe = $k; break; }
                }
            }
            if ($dupe === null && $inc['year'] !== 9999) {
                foreach ($keep as $k => $other) {
                    // Two months named and not the same one: two events (Cinnamon Hills: a January and an October 2008 arrest).
                    if ((int) $inc['sort'] >= 100 && (int) $other['sort'] >= 100 && intdiv((int) $inc['sort'], 100) !== intdiv((int) $other['sort'], 100)) continue;
                    if ($other['year'] === $inc['year'] && kop_facility_pages_incident_same($inc['text'], $other['text'], $common)) { $dupe = $k; break; }
                }
            }
            if ($dupe === null) { $keep[] = $inc; continue; }
            $a = $keep[$dupe];
            $fuller = ((int) $inc['sort'] % 100 > 0) !== ((int) $a['sort'] % 100 > 0) ? ((int) $inc['sort'] % 100 > 0 ? $inc : $a)
                : (mb_strlen($inc['text']) > mb_strlen($a['text']) ? $inc : $a);
            $other = $fuller === $inc ? $a : $inc;
            if ($fuller['kind'] === '') $fuller['kind'] = $other['kind'];
            $fuller['also'] = array_merge($fuller['also'] ?? array(), array($other), $other['also'] ?? array());
            $keep[$dupe] = $fuller;
        }
        return $keep;
    }
}

if (!function_exists('kop_facility_pages_incident_words')) {
    /**
     * An incident's own words for telling two lines apart: words of four letters or more cut to their first six
     * ("injection" = "injections", "licensers" = "licensing"), and numbers ("341", "27"), less the everyday words
     * of incident lines and $common (words on many of the page's lines, like its own name).
     */
    function kop_facility_pages_incident_words($text, array $common = array()) {
        static $everyday = null;
        if ($everyday === null) {
            $everyday = array_flip(explode(' ', 'about after also another away been being but could did does during each from had has have her him his into its more most other over said same says some such than that their them then there these they this those through under were what when where which while who with would year years program school staff student students resident residents youth child children teen teens parent report reported alleged alleges allegation former abuse physical emotional sexual restraint forced including facility center academy treatment isolation according neglect medical behavior member members against'));
        }
        preg_match_all("/[a-z]{4,}|\\d+/", strtolower(str_replace("'s", '', (string) $text)), $m);
        $out = array();
        foreach ($m[0] as $w) {
            if (isset($everyday[$w])) continue;
            if (!ctype_digit($w)) $w = substr($w, 0, 6);
            if (!isset($common[$w])) $out[$w] = true;
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_incident_common')) {
    /** The words on more than a quarter of a page's incident lines (its name, "HEAL"): too common to match two lines by. */
    function kop_facility_pages_incident_common(array $texts) {
        $n = array();
        foreach ($texts as $t) {
            foreach (kop_facility_pages_incident_words($t) as $w => $_) $n[$w] = ($n[$w] ?? 0) + 1;
        }
        $limit = max(2, (int) ceil(count($texts) / 4));
        return array_filter($n, static function ($c) use ($limit) { return $c > $limit; });
    }
}

if (!function_exists('kop_facility_pages_incident_same')) {
    /**
     * Whether two lines tell one event (Claude note #21): three of their own words in common, and those are at
     * least 40% of the shorter one's. "Staff member arrested for striking a 15-year-old" and "Staff member struck a
     * client during a restraint" share none, and stay two.
     */
    function kop_facility_pages_incident_same($a, $b, array $common = array()) {
        $wa = kop_facility_pages_incident_words($a, $common);
        $wb = kop_facility_pages_incident_words($b, $common);
        $shared = count(array_intersect_key($wa, $wb));
        return $shared >= 3 && $shared >= 0.4 * min(count($wa), count($wb));
    }
}

if (!function_exists('kop_facility_pages_add_map_people')) {
    /**
     * Everyone the network map ties to this program who is not already on
     * its staff lists, as staff cards with their careers: leadership and
     * corporate roles under 'administrator', the rest under 'notableStaff'.
     * Their source is the map (the page's Network section then lists only
     * companies and programs, kop_facility_pages_network()).
     */
    function kop_facility_pages_add_map_people(array $staff, $facility_id) {
        if (!function_exists('kop_network_map_facility_connections')) return $staff;
        // A record merged in keeps its map name's people until the map is rebuilt with the kept id.
        $ids = function_exists('kop_facility_merge_expand_ids') ? kop_facility_merge_expand_ids(array((int) $facility_id)) : array((int) $facility_id);
        $connections = kop_network_map_facility_connections();
        $entry = array('links' => array());
        foreach ($ids as $id) {
            foreach ((array) ($connections[(int) $id]['links'] ?? array()) as $link) $entry['links'][] = $link;
        }
        if (!$entry['links']) return $staff;
        $have = array();
        foreach (array('administrator', 'notableStaff') as $k) {
            foreach ($staff[$k] ?? array() as $p) {
                $key = kop_facility_pages_group_key($p['name'] ?? $p['text'], (int) ($p['personId'] ?? 0));
                if ($key !== '') $have[$key] = true;
            }
        }
        $people = array();
        foreach ($entry['links'] as $link) {
            if (($link['kind'] ?? '') !== 'person' || ($link['relation'] ?? '') !== '') continue;
            $node_pid = kop_facility_pages_map_person_ids()[(string) $link['node']] ?? 0;
            $key = kop_facility_pages_group_key($link['name'], $node_pid);
            if ($key === '' || isset($have[$key])) continue;
            $group = in_array($link['category'], array('leadership', 'corporate'), true) ? 'administrator' : 'notableStaff';
            if (!isset($people[$key])) {
                $people[$key] = array('name' => (string) $link['name'], 'roles' => array(), 'group' => $group, 'node' => (string) $link['node'], 'personId' => $node_pid);
            } elseif ($group === 'administrator') {
                $people[$key]['group'] = 'administrator';
            }
            foreach (explode(' / ', (string) $link['role']) as $r) {
                $r = trim($r);
                if ($r !== '' && strcasecmp($r, 'staff') !== 0 && !in_array($r, $people[$key]['roles'], true)) $people[$key]['roles'][] = $r;
            }
        }
        uasort($people, static function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        $map_url = kop_facility_pages_page_url_by_template('page-network-map.php', '/network-map/');
        foreach ($people as $p) {
            $role = $p['roles'] ? ucfirst(implode(', ', $p['roles'])) : '';
            $staff[$p['group']][] = array(
                'text'   => $p['name'] . ($role !== '' ? ' (' . $role . ')' : ''),
                'source' => 'Network map',
                'cite'   => 'Kids Over Profits network map',
                'url'    => $map_url . '#open=' . rawurlencode($p['node']),
                'name'   => $p['name'],
                'role'   => $role,
                'career' => kop_facility_pages_person_career($p['name'], '', (int) $facility_id, (int) $p['personId']),
                'relations' => function_exists('kop_prel_public_lines') ? kop_prel_public_lines((int) $p['personId']) : array(),
                'from_map' => true,
            );
        }
        return $staff;
    }
}

if (!function_exists('kop_facility_pages_person_key')) {
    /**
     * A person's name reduced to "first last" for matching across records:
     * "Dr. Robert H. Crist, MD" and "Robert Crist" are one key; nicknames in
     * quotes, initials, titles and credentials are dropped. '' when fewer than
     * two names remain.
     */
    function kop_facility_pages_person_key($name) {
        $name = (string) $name;
        $name = preg_replace('/^[A-Za-z][A-Za-z &\/-]{2,40}:\s*/', '', $name);
        $name = preg_replace('/["\x{201C}\x{201D}][^"\x{201C}\x{201D}]*["\x{201C}\x{201D}]|\([^)]*\)/u', ' ', $name);
        $name = preg_replace('/,.*$/', '', $name);
        $name = function_exists('remove_accents') ? remove_accents($name) : $name;
        $tokens = preg_split('/[^a-z\']+/', strtolower($name), -1, PREG_SPLIT_NO_EMPTY);
        $drop = array('dr', 'mr', 'mrs', 'ms', 'rev', 'jr', 'sr', 'ii', 'iii', 'iv', 'phd', 'md', 'psyd', 'lcsw', 'lpc', 'lmft', 'rn', 'ma', 'ms', 'msw', 'edd');
        $tokens = array_values(array_filter($tokens, static function ($t) use ($drop) {
            return strlen(trim($t, "'")) > 1 && !in_array($t, $drop, true);
        }));
        if (count($tokens) < 2) return '';
        // "Steve Roach" and "Steven Roach" are one person. Only names that
        // cannot belong to someone else are folded (not Jack/John, Sam, Pat).
        static $nick = array(
            'steve' => 'steven', 'stephen' => 'steven', 'clint' => 'clinton', 'liz' => 'elizabeth', 'beth' => 'elizabeth',
            'bill' => 'william', 'billy' => 'william', 'will' => 'william', 'bob' => 'robert', 'bobby' => 'robert', 'rob' => 'robert',
            'jim' => 'james', 'jimmy' => 'james', 'mike' => 'michael', 'dave' => 'david', 'dan' => 'daniel', 'danny' => 'daniel',
            'tom' => 'thomas', 'tommy' => 'thomas', 'tony' => 'anthony', 'jeff' => 'jeffrey', 'geoff' => 'jeffrey', 'jerry' => 'gerald',
            'joe' => 'joseph', 'chris' => 'christopher', 'matt' => 'matthew', 'andy' => 'andrew', 'nick' => 'nicholas',
            'ken' => 'kenneth', 'kenny' => 'kenneth', 'larry' => 'lawrence', 'ron' => 'ronald', 'ronnie' => 'ronald',
            'don' => 'donald', 'greg' => 'gregory', 'tim' => 'timothy', 'ben' => 'benjamin', 'kathy' => 'kathleen',
            'katie' => 'katherine', 'kate' => 'katherine', 'sue' => 'susan', 'jenny' => 'jennifer', 'jen' => 'jennifer',
            'becky' => 'rebecca', 'debbie' => 'deborah', 'deb' => 'deborah', 'pam' => 'pamela', 'patty' => 'patricia',
            'trish' => 'patricia', 'barb' => 'barbara', 'vicki' => 'victoria', 'mandy' => 'amanda', 'abby' => 'abigail',
            'fred' => 'frederick', 'rick' => 'richard', 'rich' => 'richard', 'dick' => 'richard', 'doug' => 'douglas',
            'josh' => 'joshua', 'zach' => 'zachary', 'ed' => 'edward', 'eddie' => 'edward', 'jon' => 'jonathan',
            'cindy' => 'cynthia', 'sandy' => 'sandra', 'terri' => 'teresa', 'terry' => 'terrence', 'randy' => 'randall',
            'brad' => 'bradley', 'phil' => 'phillip', 'philip' => 'phillip', 'walt' => 'walter',
        );
        $first = $nick[$tokens[0]] ?? $tokens[0];
        return $first . ' ' . $tokens[count($tokens) - 1];
    }
}

if (!function_exists('kop_facility_pages_group_key')) {
    /**
     * What one person's records are grouped by: their person id when the
     * people table knows them (inc/people.php kop_people_group_key: merged
     * names join, separated namesakes split), else the name key.
     */
    function kop_facility_pages_group_key($name, $person_id = 0) {
        return function_exists('kop_people_group_key') ? kop_people_group_key($name, (int) $person_id) : kop_facility_pages_person_key($name);
    }
}

if (!function_exists('kop_facility_pages_map_person_ids')) {
    /** Map node id => personId (stamped by the map build), for the map's person nodes. */
    function kop_facility_pages_map_person_ids() {
        static $memo = null;
        if ($memo !== null) return $memo;
        $memo = array();
        $graph = function_exists('kop_network_map_graph') ? kop_network_map_graph() : null;
        foreach ((array) ($graph['nodes'] ?? array()) as $node) {
            if (($node['kind'] ?? '') === 'person' && !empty($node['personId'])) $memo[(string) $node['id']] = (int) $node['personId'];
        }
        return $memo;
    }
}

if (!function_exists('kop_facility_pages_people_index')) {
    /**
     * person key => [[facility id, facility name, role], ...] from the staff
     * lists of every facility record. Cached with the page index's
     * fingerprint, so an edit to any record rebuilds it.
     */
    function kop_facility_pages_people_index() {
        global $wpdb;
        static $memo = null;
        if ($memo !== null) return $memo;
        $index = kop_facility_pages_index();
        $fingerprint = (string) ($index['fingerprint'] ?? '');
        // A merge or a separation of people (inc/people.php) regroups them.
        if ($fingerprint !== '') $fingerprint .= '|' . (string) get_option('kop_people_version', '');
        // Company staff are read too: a company edit rebuilds it.
        if ($fingerprint !== '') $fingerprint .= '|' . (string) $wpdb->get_var("SELECT CONCAT(COUNT(*), ':', COALESCE(MAX(updated_at), '')) FROM `{$wpdb->prefix}kop_operators`");
        $cached = get_transient('kop_facility_pages_people');
        if ($fingerprint !== '' && is_array($cached) && ($cached['fingerprint'] ?? '') === $fingerprint) {
            return $memo = $cached['people'];
        }
        $people = array();
        $rows = $wpdb->get_results("SELECT id, name, json_data FROM facilities_v2 WHERE json_data LIKE '%\"name\"%'", ARRAY_A);
        foreach ((array) $rows as $row) {
            $doc = json_decode((string) $row['json_data'], true);
            if (!is_array($doc) || empty($doc['staff']) || !is_array($doc['staff'])) continue;
            foreach (array('administrator', 'notableStaff') as $k) {
                foreach ((array) ($doc['staff'][$k] ?? array()) as $person) {
                    if (!is_array($person)) continue;
                    $key = kop_facility_pages_group_key($person['name'] ?? '', (int) ($person['personId'] ?? 0));
                    if ($key === '') continue;
                    $role = trim((string) ($person['role'] ?? ''));
                    $people[$key][] = array((int) $row['id'], (string) $row['name'], $role);
                }
            }
        }
        // Company staff (keyStaff founders and keyExecutives, a named CEO) as [0, company, role, company page]:
        // a career line to a company links its page, as a facility record's staff line does
        // (Aspen Education Group's head office staff, folded off a facility record 2026-11-17).
        $ops = $wpdb->prefix . 'kop_operators';
        foreach ((array) $wpdb->get_results("SELECT id, name, json_data FROM `{$ops}` WHERE json_data LIKE '%keyStaff%'", ARRAY_A) as $row) {
            $doc = json_decode((string) $row['json_data'], true);
            $ks = is_array($doc['operator']['keyStaff'] ?? null) ? $doc['operator']['keyStaff'] : array();
            if (!$ks) continue;
            $company = function_exists('kop_operator_pages_display_name') ? kop_operator_pages_display_name((string) $row['name']) : (string) $row['name'];
            $url = function_exists('kop_operator_page_url') ? (string) kop_operator_page_url((int) $row['id']) : '';
            $list = array();
            if (is_string($ks['ceo'] ?? null) && trim($ks['ceo']) !== '') $list[] = array('name' => $ks['ceo'], 'role' => 'CEO');
            foreach ((array) ($ks['founders'] ?? array()) as $p) $list[] = is_array($p) ? $p + array('role' => 'Founder') : array('name' => (string) $p, 'role' => 'Founder');
            foreach ((array) ($ks['keyExecutives'] ?? array()) as $p) if (is_array($p)) $list[] = $p;
            foreach ($list as $person) {
                $key = kop_facility_pages_group_key($person['name'] ?? '', (int) ($person['personId'] ?? 0));
                if ($key === '') continue;
                $people[$key][] = array(0, $company, trim((string) ($person['role'] ?? '')), $url);
            }
        }
        if ($fingerprint !== '') set_transient('kop_facility_pages_people', array('fingerprint' => $fingerprint, 'people' => $people), DAY_IN_SECONDS);
        return $memo = $people;
    }
}

if (!function_exists('kop_facility_pages_map_people')) {
    /**
     * person key => [[place name, role, facility id, kind], ...] from the
     * network map's person nodes and their lines to programs and companies.
     */
    function kop_facility_pages_map_people() {
        static $memo = null;
        if ($memo !== null) return $memo;
        $memo = array();
        $graph = function_exists('kop_network_map_graph') ? kop_network_map_graph() : null;
        if (!$graph) return $memo;
        $nodes = array();
        foreach ($graph['nodes'] as $node) $nodes[(string) $node['id']] = $node;
        foreach ((array) ($graph['edges'] ?? array()) as $edge) {
            foreach (array('source', 'target') as $end) {
                $person = $nodes[(string) $edge[$end]] ?? null;
                $place = $nodes[(string) $edge[$end === 'source' ? 'target' : 'source']] ?? null;
                if (!$person || !$place || ($person['kind'] ?? '') !== 'person' || ($place['kind'] ?? '') === 'person') continue;
                $roles = array_filter(array_map('trim', array_map('strval', (array) ($edge['roles'] ?? array()))), static function ($r) {
                    return $r !== '' && strcasecmp($r, 'affiliated') !== 0 && strcasecmp($r, 'staff') !== 0;
                });
                $names = array_merge(array((string) $person['name']), array_map('strval', (array) ($person['aliases'] ?? array())));
                $pid = (int) ($person['personId'] ?? 0);
                $keys = array();
                foreach ($names as $n) $keys[] = kop_facility_pages_group_key($n, $pid);
                foreach (array_unique(array_filter($keys)) as $key) {
                    $memo[$key][] = array((string) $place['name'], implode(', ', $roles), (int) ($place['facilityId'] ?? 0), (string) ($place['kind'] ?? ''));
                }
            }
        }
        return $memo;
    }
}

if (!function_exists('kop_facility_pages_facility_url_by_name')) {
    /**
     * The facility page for a program named in free text (its name, or a
     * past or other name), else the company page by that name, or ''. One
     * lookup table per request.
     */
    function kop_facility_pages_facility_url_by_name($name) {
        static $exact = null, $loose = null;
        if ($exact === null) {
            $exact = $loose = array();
            foreach (kop_facility_pages_index()['ids'] ?? array() as $id => $entry) {
                $n = (string) $entry['name'];
                $exact[strtolower($n)] = $exact[strtolower($n)] ?? (int) $id;
                $k = kop_facility_pages_name_key($n);
                if ($k !== '' && !isset($loose[$k])) $loose[$k] = (int) $id;
            }
            // Past and other names ("Stone Mountain School" for Talisman), after every record's own name.
            $ids = kop_facility_pages_index()['ids'] ?? array();
            foreach ((function_exists('kop_v2_alias_index') ? kop_v2_alias_index()['facilities'] ?? array() : array()) as $a) {
                $id = function_exists('kop_facility_merge_resolve') ? (int) kop_facility_merge_resolve((int) $a[0]) : (int) $a[0];
                if (!isset($ids[$id])) continue;
                $k = kop_facility_pages_name_key((string) $a[1]);
                if ($k !== '' && !isset($loose[$k])) $loose[$k] = $id;
            }
        }
        $name = trim((string) $name);
        if ($name === '') return '';
        $id = $exact[strtolower($name)] ?? ($loose[kop_facility_pages_name_key($name)] ?? 0);
        if ($id) return kop_facility_page_url($id);
        return function_exists('kop_operator_page_url_for_name') ? (string) kop_operator_page_url_for_name($name) : '';
    }
}

if (!function_exists('kop_facility_pages_person_career')) {
    /**
     * Where else in the industry a person worked: [{role, place, years, url}],
     * one entry per place, grouped by the person ($person_id, the entry's
     * personId) when the people table knows them, else by the name. Their own pastJobs text ("Role - Place (years);
     * ...") comes first, then the other records that list them as staff and
     * the network map. This program ($facility_id) is left out.
     */
    function kop_facility_pages_person_career($name, $past_jobs, $facility_id, $person_id = 0) {
        $key = kop_facility_pages_group_key($name, $person_id);
        $here = (int) $facility_id;
        $index_ids = kop_facility_pages_index()['ids'] ?? array();
        $here_names = array();
        if ($here && isset($index_ids[$here])) $here_names[] = kop_facility_pages_name_key($index_ids[$here]['name']);
        // A place that links to this program under another of its names ("Southern Oaks Therapeutic Boarding School"
        // on Wake Up Call for Teens) is this program too.
        $here_url = ($here && isset($index_ids[$here]) && function_exists('kop_facility_page_url')) ? (string) kop_facility_page_url($here) : '';
        $out = array();
        // $kind: 'industry' or 'other' as set on KOP Tools > People ($set), else kop_facility_pages_job_kind()'s guess.
        $add = static function ($place, $role, $years, $url, $kind = '', $set = false) use (&$out, $here_names, $here_url) {
            $place = trim((string) $place);
            if ($place === '') return;
            $pk = kop_facility_pages_name_key($place);
            if ($pk === '' || in_array($pk, $here_names, true)) return;
            if ($here_url !== '' && (string) $url === $here_url) return;
            if ($kind !== 'industry' && $kind !== 'other') {
                $kind = $url !== '' ? 'industry' : kop_facility_pages_job_kind($place, (string) $role);
                $set = false;
            }
            if (isset($out[$pk])) {
                if ($out[$pk]['role'] === '' && $role !== '') $out[$pk]['role'] = $role;
                if ($out[$pk]['url'] === '' && $url !== '') $out[$pk]['url'] = $url;
                $out[$pk] = kop_facility_pages_career_kind_merge($out[$pk], array('kind' => $kind, 'kind_set' => $set));
                return;
            }
            $out[$pk] = array('role' => trim((string) $role), 'place' => $place, 'years' => trim((string) $years), 'url' => $url, 'kind' => $kind, 'kind_set' => $set);
        };

        // The person's jobs, held once on the person (inc/person-jobs.php): every profile shows the same ones,
        // this entry's own pastJobs text included (the hourly sync reads it in). No id or no table: the text.
        $held = ((int) $person_id > 0 && function_exists('kop_pjobs_for_person')) ? kop_pjobs_for_person((int) $person_id) : null;
        if ($held !== null) {
            foreach ($held as $job) {
                $set = in_array($job['kind'] ?? '', array('industry', 'other'), true);
                $add($job['place'], $job['role'], $job['years'], kop_facility_pages_facility_url_by_name($job['place']), $set ? $job['kind'] : '', $set);
            }
            // Text the sync has not read in yet still shows; a job read in (and perhaps taken off since) does not.
            $fresh = array();
            foreach (kop_pjobs_parse($past_jobs) as $job) {
                if (!kop_pjobs_known((int) $person_id, $job)) $fresh[] = $job['role'] . ' - ' . $job['place'] . ($job['years'] !== '' ? ' (' . $job['years'] . ')' : '');
            }
            $past_jobs = implode('; ', $fresh);
        }
        // Notes go first: "[joined 2008-07; joined 2008-10-13]" holds the separator too.
        $past_jobs = preg_replace('/\s*\[[^\]]*\]\s*/', ' ', (string) $past_jobs);
        foreach (preg_split('/\s*;\s*/', trim($past_jobs), -1, PREG_SPLIT_NO_EMPTY) as $job) {
            $job = trim($job);
            $job = preg_replace('/^(?:later|then|now|previously|formerly)\s+/i', '', $job);
            $role = '';
            $place = $job;
            $pos = strrpos($job, ' - ');
            if ($pos !== false) {
                $role = trim(substr($job, 0, $pos));
                $place = trim(substr($job, $pos + 3));
            }
            $years = '';
            if (preg_match('/\s*\(([^)]*\d{4}[^)]*)\)\s*$/', $place, $m)) {
                $years = $m[1];
                $place = trim(substr($place, 0, -strlen($m[0])));
            }
            $add($place, $role, $years, kop_facility_pages_facility_url_by_name($place));
        }
        if ($key === '') return array_values($out);

        foreach (kop_facility_pages_people_index()[$key] ?? array() as $hit) {
            list($fid, $fname, $role) = $hit;
            // A company's staff list (fid 0) carries the company page; a company page leaves its own names out itself.
            $company_url = isset($hit[3]) ? (string) $hit[3] : null;
            // A record merged into this one (until the hourly people sync moves its roles) is this place.
            if ($company_url === null && ($fid === $here || (function_exists('kop_facility_merge_resolve') && kop_facility_merge_resolve($fid) === $here))) continue;
            // "Director (2008, Woodbury Reports), left": the year stays, the citation and the "left" go.
            $role = trim(preg_replace_callback('/\s*\(([^()]*)\)/', static function ($m) {
                if (!preg_match('/Woodbury|HEAL|wiki|Fornits/i', $m[1])) return $m[0];
                return preg_match('/\d{4}(?:-\d{4})?/', $m[1], $y) ? ' (' . $y[0] . ')' : '';
            }, kop_facility_pages_drop_left($role)), ' ,');
            $add($fname, $role, '', $company_url !== null ? $company_url : (isset($index_ids[$fid]) ? kop_facility_page_url($fid) : ''), 'industry');
        }
        foreach (kop_facility_pages_map_people()[$key] ?? array() as $hit) {
            list($place, $role, $fid, $kind) = $hit;
            if ($fid && ($fid === $here || (function_exists('kop_facility_merge_resolve') && kop_facility_merge_resolve($fid) === $here))) continue;
            $url = '';
            if ($fid && isset($index_ids[$fid])) {
                $url = kop_facility_page_url($fid);
            } elseif ($kind === 'parent' && function_exists('kop_operator_page_url_for_name')) {
                $url = (string) kop_operator_page_url_for_name($place);
            }
            // A government body on the map (a state department, a sheriff's office) is a noteworthy job, not the industry.
            // The map's "other" places are mixed (Bootcamps for Teens, the Gates Foundation): the guess decides those.
            $add($place, $role, '', $url, $kind === 'government' ? 'other' : ($url !== '' || ($kind !== '' && $kind !== 'other') ? 'industry' : ''));
        }
        // The owner's tick on KOP Tools > People: they became an educational consultant (inc/people.php).
        if ((int) $person_id > 0 && function_exists('kop_people_is_ed_consultant') && kop_people_is_ed_consultant((int) $person_id)) {
            $add('Educational consultant', '', '', (string) kop_facility_pages_page_url_by_template('page-referrer-index.php', '/referrers-educational-consultants/'), 'industry');
        }
        return array_map(static function ($job) {
            unset($job['kind_set']);
            $job['role'] = kop_facility_pages_role_tidy($job['role']);
            return $job;
        }, kop_facility_pages_career_fold(array_values($out)));
    }
}

if (!function_exists('kop_facility_pages_job_kind')) {
    /**
     * Is a job somewhere in the industry, or another noteworthy position (a state department, a sheriff's office,
     * a legislature, a university, a church, coaching)? A guess for jobs nobody has marked on KOP Tools > People;
     * a place with a page of its own is always the industry. Programs win over the weaker signs: "Riverside
     * Military Academy" and "Baldwin County Residential Wilderness Facility" are the industry, "Sober College" too.
     */
    function kop_facility_pages_job_kind($place, $role = '') {
        $place = (string) $place;
        $role = (string) $role;
        $strong = '/\b(?:department of|dept\.? of|division of|DHHS|DCFS|health and human services|'
            . 'sheriff|police|national guard|army|navy|air force|marine corps|CIA|FBI|central intelligence|'
            . 'senate|legislature|congress|house of representatives|city council|county commission|governor|mayor|'
            . 'board of education|school district|public schools|university|community college|career college|'
            . 'state hospital|juvenile court|probation department|correctional facility|youth commission)\b/i';
        if (preg_match($strong, $place)) return 'other';
        $program = '/\b(?:academy|ranch|wilderness|treatment|RTC|residential|boys|girls|youth home|programs?|camp|transports?|'
            . 'school(?!\s+district)|recovery|therapy|therapeutic|lodge|teens?|adolescent|expeditions?|outdoor|behavioral|psychiatric|college excel|sober college)\b/i';
        if (preg_match($program, $place)) return 'industry';
        // Not "hospital" (Benchmark, Charter, Cross Creek Hospital are the industry), "ministries" (Roloff) or "coach" (parent coaching).
        $weak = '/\b(?:corrections?|juvenile justice|health and welfare|public health|human services|county|state of|church|'
            . 'football|basketball|baseball|real estate|realty|bank|law firm|insurance|army medical)\b/i';
        if (preg_match($weak, $place)) return 'other';
        $roles = '/\b(?:senator|state representative|legislator|governor|mayor|city council(?:man| member)?|'
            . 'county commissioner|judge|sheriff|police|(?:football|basketball|baseball|athletic|head) coach|pastor|bishop)\b/i';
        if (preg_match($roles, $role)) return 'other';
        return 'industry';
    }
}

if (!function_exists('kop_facility_pages_career_kind_merge')) {
    /** Two lines of one place: a kind set by hand wins (the first one set), else the industry wins. */
    function kop_facility_pages_career_kind_merge(array $into, array $from) {
        $ik = $into['kind'] ?? 'industry';
        $fk = $from['kind'] ?? 'industry';
        if (!empty($into['kind_set'])) return $into;
        if (!empty($from['kind_set'])) {
            $into['kind'] = $fk;
            $into['kind_set'] = true;
            return $into;
        }
        $into['kind'] = ($ik === 'industry' || $fk === 'industry') ? 'industry' : 'other';
        return $into;
    }
}

if (!function_exists('kop_facility_pages_career_groups')) {
    /**
     * A career split for the person cards: [['label' => 'Elsewhere in the industry', 'jobs' => [...]],
     * ['label' => 'Other notable positions', 'jobs' => [...]]], each group only when it has jobs.
     */
    function kop_facility_pages_career_groups(array $career) {
        $groups = array('industry' => array(), 'other' => array());
        foreach ($career as $job) $groups[($job['kind'] ?? 'industry') === 'other' ? 'other' : 'industry'][] = $job;
        $out = array();
        if ($groups['industry']) $out[] = array('label' => 'Elsewhere in the industry', 'jobs' => $groups['industry']);
        if ($groups['other']) $out[] = array('label' => 'Other notable positions', 'jobs' => $groups['other']);
        return $out;
    }
}

if (!function_exists('kop_facility_pages_career_fold')) {
    /**
     * One line per place in a career: entries linking the same page are one
     * place (a renamed program, "Silverado Boys Ranch" and "Silverado
     * Academy"), and an unlinked name that is a shorter or longer form of
     * exactly one linked place ("Provo Canyon", "Auldern" for Auldern
     * Academy) or the same words spaced differently ("Heart Cry"/"HeartCry")
     * joins it. Two unlinked names of two words or more where one starts the
     * other join too, when nothing else matches ("Legacy Outdoor" and "Legacy
     * Outdoor Adventures"), unless the longer one names a campus ("New Leaf
     * Academy at Rock Mesa", "Fulshear Treatment to Transition - The Ranch").
     * The first entry keeps its place in the list; a linked record's name
     * wins over free text; two unlinked names keep the longer name and both
     * roles (each title once); empty role and years are filled.
     * Last, an unlinked line that another line's role already says in full
     * goes ("NATSAP: Board member" beside "Executive Director, NATSAP Board
     * member"; "WWASPS: President" beside "President of WWASPS").
     */
    function kop_facility_pages_career_fold(array $jobs) {
        $words = static function ($place) {
            $k = preg_replace('/^the\s+/', '', kop_facility_pages_name_key($place));
            $k = trim(preg_replace('/\s+(inc|llc|corp|corporation|company|co|ltd)$/', '', $k));
            return $k === '' ? array() : explode(' ', $k);
        };
        // A role's titles: "Former Director (2008), Founder" -> ["Former Director (2008)", "Founder"]; commas inside brackets stay.
        $titles = static function ($role) {
            return array_values(array_filter(array_map('trim', preg_split('/,(?![^()]*\))/', (string) $role)), 'strlen'));
        };
        // A title compared without "Former"/"later", its brackets, case and punctuation.
        $title_key = static function ($title) {
            $t = strtolower(preg_replace('/\([^)]*\)/', ' ', (string) $title));
            $t = trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
            return trim(preg_replace('/^(?:former|later|then|now|previously)\s+/', '', $t));
        };
        $join_roles = static function ($a, $b) use ($titles, $title_key) {
            $a = trim((string) $a);
            $b = trim((string) $b);
            if ($a === '' || $b === '') return $a !== '' ? $a : $b;
            $have = $titles($a);
            $keys = array_map($title_key, $have);
            foreach ($titles($b) as $t) {
                $k = $title_key($t);
                if ($k === '') continue;
                $dup = false;
                foreach ($keys as $hk) if ($hk === $k || strpos(' ' . $hk . ' ', ' ' . $k . ' ') !== false) { $dup = true; break; }
                if ($dup) continue;
                $have[] = $t;
                $keys[] = $k;
            }
            return implode(', ', $have);
        };
        // $a's words start $b's, spaces aside ("Blue Fire" starts "BlueFire Wilderness"), ending where a word of $b ends.
        $is_prefix = static function (array $a, array $b) {
            $short = implode('', $a);
            if ($short === '') return false;
            $joined = '';
            foreach ($b as $w) {
                $joined .= $w;
                if ($joined === $short) return true;
                if (strlen($joined) >= strlen($short)) return false;
            }
            return false;
        };
        $merge = static function (array $into, array $from) use ($join_roles) {
            if ($into['url'] === '' && $from['url'] !== '') {
                $into['url'] = $from['url'];
                $into['place'] = $from['place'];
            } elseif ($into['url'] === '' && $from['url'] === '') {
                // Two unlinked names of one place: the fuller name, both roles.
                if (strlen($from['place']) > strlen($into['place'])) $into['place'] = $from['place'];
                $into['role'] = $join_roles($into['role'], $from['role']);
            }
            if ($into['role'] === '' && $from['role'] !== '') $into['role'] = $from['role'];
            if ($into['years'] === '' && $from['years'] !== '') $into['years'] = $from['years'];
            if (isset($into['kind']) || isset($from['kind'])) $into = kop_facility_pages_career_kind_merge($into, $from);
            return $into;
        };
        $out = array();
        foreach ($jobs as $job) {
            if ($job['url'] === '') { $out[] = $job; continue; }
            $done = false;
            foreach ($out as $i => $have) {
                if ($have['url'] === $job['url']) { $out[$i] = $merge($have, $job); $done = true; break; }
            }
            if (!$done) $out[] = $job;
        }
        // Other spellings of one place, matched exactly (Claude note #19 follow-up, owner 2026-11-17): each half of
        // "Silverado Boys Ranch/Silverado Academy", the name in brackets ("Heritage Schools (Heritage RTC)",
        // "...(WWASPS)"), without "the/of/at/and" and the generic "RTC, residential, treatment, program, inc, llc"
        // words (not "center": "Cross Creek" beside a Center and a Manor stays), doubled letters and a plural "s"
        // ("Wwasp" = "WWASPS", "Sommerset" = "Somerset Program", "Three Springs Duck River" = "...of Duck River",
        // "Telos Residential Treatment" = "Telos RTC"). Two linked places sharing a spelling leave the line alone.
        $variants = static function ($place) {
            $parts = array((string) $place);
            if (preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/', $place, $m)) { $parts = array($m[1], $m[2]); }
            foreach ($parts as $p) {
                if (strpos($p, '/') === false) continue;
                foreach (explode('/', $p) as $half) $parts[] = $half;
            }
            $out = array();
            foreach ($parts as $p) {
                $p = strtolower(preg_replace('/[^\w\s]+/u', ' ', $p));
                $ws = preg_split('/\s+/', trim($p), -1, PREG_SPLIT_NO_EMPTY);
                $ws = array_values(array_diff($ws, array('the', 'of', 'at', 'and', 'a')));
                $core = array_values(array_diff($ws, array('rtc', 'residential', 'treatment', 'program', 'programs', 'inc', 'llc', 'corp')));
                if ($core) $ws = $core;
                $ws = array_map(static function ($w) {
                    $w = preg_replace('/(.)\1+/', '$1', $w);
                    return strlen($w) > 3 ? preg_replace('/s$/', '', $w) : $w;
                }, $ws);
                // A one-word half is only an acronym ("CALO", "WWASPS"), never "Boys Ranch" alone or a bare word.
                $k = implode(' ', $ws);
                if ($k === '' || (count($ws) === 1 && strlen($k) < 3)) continue;
                $out[$k] = true;
            }
            return array_keys($out);
        };
        // "the Director of Clinical Services at Telos RTC": a role written into the place.
        foreach ($out as $i => $job) {
            if ($job['url'] === '') $out[$i]['place'] = preg_replace('/^the\s+[\w\s]*?\b(?:director|manager|officer|coordinator|therapist|supervisor)\b[\w\s]*?\s+at\s+/i', '', $job['place']);
        }
        // Each line's spellings, kept across merges so a folded pair still meets its linked page ("The Change Academy
        // at Lake of the Ozarks" + "Change Academy Lake of the Ozarks (CALO)" -> "CALO Programs").
        $alts = array();
        foreach ($out as $i => $job) $alts[$i] = $variants($job['place']);
        do {
            $changed = false;
            foreach ($out as $i => $job) {
                if (!isset($out[$i]) || $job['url'] !== '' || !$alts[$i]) continue;
                $hit_urls = array();
                $first_unlinked = null;
                foreach ($out as $j => $other) {
                    if ($j === $i || !isset($out[$j]) || !array_intersect($alts[$i], $alts[$j])) continue;
                    if ($other['url'] !== '') $hit_urls[$other['url']][] = $j;
                    elseif ($first_unlinked === null) $first_unlinked = $j;
                }
                if (count($hit_urls) > 1) continue;   // two linked places share the name: leave it
                $target = $hit_urls ? reset($hit_urls)[0] : $first_unlinked;
                if ($target === null) continue;
                $keep = min($i, $target);
                $drop = max($i, $target);
                $out[$keep] = $merge($out[$keep], $out[$drop]);
                $alts[$keep] = array_values(array_unique(array_merge($alts[$keep], $alts[$drop])));
                unset($out[$drop], $alts[$drop]);
                $changed = true;
            }
        } while ($changed);
        // Unlinked names against the linked places (and each other).
        $linked = array();
        foreach ($out as $i => $job) if ($job['url'] !== '') $linked[$i] = $words($job['place']);
        foreach ($out as $i => $job) {
            if (!isset($out[$i]) || $job['url'] !== '') continue;
            $w = $words($job['place']);
            if (!$w) continue;
            $hits = array();
            foreach ($linked as $j => $lw) {
                if ($is_prefix($w, $lw) || $is_prefix($lw, $w)) $hits[$out[$j]['url']] = $j;
            }
            $target = count($hits) === 1 ? reset($hits) : null;
            if ($target === null && !$hits) {
                foreach ($out as $j => $other) {
                    if ($j === $i || !isset($out[$j]) || $other['url'] !== '') continue;
                    if (implode('', $words($other['place'])) === implode('', $w)) { $target = $j; break; }
                }
            }
            if ($target === null && !$hits && count($w) >= 2) {
                // Another unlinked name this one starts (or that starts this one), when the shorter of the two starts
                // no other name in the list ("Friends of Families" beside two longer Friends of Families names stays).
                $starts = static function (array $short, $self) use (&$out, $words, $is_prefix) {
                    $n = 0;
                    foreach ($out as $k => $o) if ($k !== $self && isset($out[$k]) && $is_prefix($short, $words($o['place']))) $n++;
                    return $n;
                };
                $cands = array();
                foreach ($out as $j => $other) {
                    if ($j === $i || !isset($out[$j]) || $out[$j]['url'] !== '') continue;
                    $ow = $words($out[$j]['place']);
                    if (count($ow) < 2 || $ow === $w) continue;
                    if ($is_prefix($w, $ow)) { $long = $out[$j]['place']; $short = $w; $self = $i; }
                    elseif ($is_prefix($ow, $w)) { $long = $job['place']; $short = $ow; $self = $j; }
                    else continue;
                    if (preg_match('/\s(?:at|–|—)\s|\s-\s/u', $long)) continue;   // a campus of it
                    if ($starts($short, $self) !== 1) continue;
                    $cands[] = $j;
                }
                if (count($cands) === 1) $target = $cands[0];
            }
            if ($target === null) continue;
            // The earlier of the two keeps its place in the list.
            $keep = min($i, $target);
            $drop = max($i, $target);
            $out[$keep] = $merge($out[$keep], $out[$drop]);
            unset($out[$drop]);
            if (isset($linked[$target])) { unset($linked[$target]); $linked[$keep] = $words($out[$keep]['place']); }
        }
        // An unlinked line another line's role already says: "NATSAP" + "Board member" inside "NATSAP Board member",
        // "President of WWASPS", "Admissions Coordinator for High Impact". Every title of the line is said there, and its years.
        $out = array_values($out);
        $role_keys = array();
        foreach ($out as $i => $job) $role_keys[$i] = ' ' . trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($job['role'] . ' ' . $job['years']))) . ' ';
        foreach ($out as $i => $job) {
            if ($job['url'] !== '') continue;
            $p = implode(' ', $words($job['place']));
            if ($p === '') continue;
            $ts = array_values(array_filter(array_map($title_key, $titles($job['role'])), 'strlen'));
            $years = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($job['years'])));
            foreach ($out as $j => $other) {
                if ($j === $i || !isset($out[$j])) continue;
                $rk = $role_keys[$j];
                if ($years !== '' && strpos($rk, ' ' . $years . ' ') === false) continue;
                $said = $ts ? true : (strpos($rk, ' ' . $p . ' ') !== false);
                foreach ($ts as $t) {
                    $found = false;
                    foreach (array("$p $t", "$t $p", "$t of $p", "$t for $p", "$t at $p", "$t with $p", "$t of the $p", "$t at the $p") as $phrase) {
                        if (strpos($rk, ' ' . $phrase . ' ') !== false) { $found = true; break; }
                    }
                    if (!$found) { $said = false; break; }
                }
                if ($said) { unset($out[$i]); break; }
            }
        }
        return array_values($out);
    }
}

if (!function_exists('kop_facility_pages_note_sources')) {
    /**
     * Where the facts came from, read off the lines Woodbury Facts leaves in
     * the notes ("Start year: 1998 (r/troubledteens wiki, page "X" (as of
     * 2025-12-18): https://...)"): fact label => [{source, cite, url}].
     */
    function kop_facility_pages_note_sources(array $notes) {
        $by = array(
            'Type: ' => 'Type', 'Start year: ' => 'Operated', 'Closed in ' => 'Operated', 'Ages ' => 'Serves',
            'Serves: ' => 'Serves', 'Capacity: ' => 'Capacity', 'Operator/owner: ' => 'Past operators',
            'Past name: ' => 'formerly', 'Former location: ' => 'former_locations',
        );
        $out = array();
        foreach ($notes as $line) {
            $line = trim((string) $line);
            foreach ($by as $prefix => $key) {
                if (strpos($line, $prefix) !== 0) continue;
                if (!preg_match('#\(((?:Woodbury Reports|HEAL|r/troubledteens wiki|Fornits)[^()]*(?:\([^()]*\)[^()]*)?)\)#', $line, $m)) break;
                $cite = trim(preg_replace('#:?\s*https?://\S+$#', '', $m[1]));
                $url = preg_match('#(https?://\S+?)[).]*$#', $line, $u) ? $u[1] : '';
                $seen = false;
                foreach ($out[$key] ?? array() as $have) {
                    if ($have['cite'] === $cite) $seen = true;
                }
                if (!$seen) $out[$key][] = array('source' => kop_facility_pages_source_label($cite), 'cite' => $cite, 'url' => $url);
                break;
            }
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_staff_entries')) {
    /** {administrator: [...], notableStaff: [...], pastTTIJobs: [...]} as text lists, empty groups removed. */
    function kop_facility_pages_staff_entries($staff) {
        $out = array();
        if (!is_array($staff)) return $out;
        foreach (array('administrator', 'notableStaff', 'pastTTIJobs') as $k) {
            $items = kop_facility_pages_text_items($staff[$k] ?? null);
            if ($items) $out[$k] = $items;
        }
        return $out;
    }
}

if (!function_exists('kop_facility_checklist_labels')) {
    /** Checklist key => label, as worded in templates/data-form-admin.php. */
    function kop_facility_checklist_labels() {
        $labels = array(
            'ttiPractices.hasLevelSystem'             => 'Level system',
            'ttiPractices.hasRestraint'               => 'Restraint',
            'ttiPractices.hasSeclusion'               => 'Seclusion or isolation',
            'ttiPractices.hasStripSearches'           => 'Strip searches',
            'ttiPractices.hasCommunicationRestrictions' => 'Limits on contact with family',
            'ttiPractices.hasConfrontationGroups'     => 'Confrontation groups',
            'ttiPractices.hasBehaviorContracts'       => 'Behavior contracts',
            'ttiPractices.hasForcedMedication'        => 'Forced medication',
            'treatmentTypes.hasABA'                   => 'Applied Behavior Analysis',
            'treatmentTypes.hasEquineTherapy'         => 'Equine therapy',
            'treatmentTypes.hasWorkTherapy'           => 'Work therapy',
            'treatmentTypes.hasWildernessTherapy'     => 'Wilderness therapy',
            'treatmentTypes.hasRealityTherapy'        => 'Reality therapy',
            'treatmentTypes.hasLGATSeminars'          => 'Large Group Awareness Training seminars',
            'treatmentTypes.hasFeedbackHotseatGroups' => 'Feedback or hotseat groups (the Game)',
            'treatmentTypes.hasPrimalScreamTherapy'   => 'Primal scream therapy',
            'treatmentTypes.hasRepressedMemoryTherapy' => 'Repressed memory therapy',
            'treatmentTypes.hasBehaviorModification'  => 'Behavior modification',
            'treatmentTypes.hasKetamineTherapy'       => 'Ketamine therapy',
            'treatmentTypes.hasExposureTherapy'       => 'Exposure therapy',
            'treatmentTypes.hasUnlicensedProvider'    => 'Therapy with an unlicensed provider',
            'treatmentTypes.hasConversionTherapy'     => 'Conversion therapy (SOGICE)',
            'treatmentTypes.hasAttachmentTherapy'     => 'Attachment therapy',
            'treatmentTypes.hasRebirthingTherapy'     => 'Rebirthing therapy',
            'treatmentTypes.hasTappingTherapy'        => 'Tapping or Thought Field Therapy',
            'treatmentTypes.hasPsychoanalysis'        => 'Psychoanalysis',
            'treatmentTypes.hasEMDR'                  => 'EMDR',
            'treatmentTypes.hasHypnosis'              => 'Hypnosis',
            'philosophy.hasPositivePeerCulture'       => 'Positive Peer Culture',
            'philosophy.has12Steps'                   => '12 Steps',
            'philosophy.hasFundamentalistBaptist'     => 'Fundamentalist Baptist',
            'philosophy.hasPentecostal'               => 'Pentecostal',
            'philosophy.hasScientology'               => 'Scientology',
            'philosophy.hasTherapeuticCommunity'      => 'Therapeutic Community',
            'philosophy.hasWildernessRoad'            => 'Wilderness Road',
            'philosophy.hasPsychoanalytic'            => 'Psychoanalytic',
            'philosophy.hasLawOfAttraction'           => 'Law of Attraction',
            'philosophy.hasHumanPotentialMovement'    => 'Human Potential Movement',
            'criticalIncidents.hasDeaths'             => 'Deaths',
            'criticalIncidents.hasStaffArrests'       => 'Staff arrests',
            'criticalIncidents.hasStudentHospitalizations' => 'Student hospitalizations',
            'criticalIncidents.hasRiots'              => 'Riots',
        );
        // Boxes added or renamed at KOP Tools > Dropdown Lists (inc/choice-lists/data-form.php).
        if (function_exists('kop_df_checklist_label_overrides')) {
            $labels = array_merge($labels, kop_df_checklist_label_overrides());
        }
        return $labels;
    }
}

if (!function_exists('kop_facility_pages_humanize_key')) {
    /** "hasWildernessTherapy" -> "Wilderness therapy". */
    function kop_facility_pages_humanize_key($key) {
        $text = preg_replace('/^has(?=[A-Z0-9])/', '', (string) $key);
        $text = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $text);
        $text = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1 $2', $text);
        $text = trim($text);
        if ($text === '') return '';
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_strtolower(mb_substr($text, 1));
    }
}

if (!function_exists('kop_facility_pages_checklist_items')) {
    /**
     * Labels of the checked entries in a checklist map (treatmentTypes,
     * philosophy, conditions, criticalIncidents), plus any custom or legacy
     * free-text entries it carries.
     */
    function kop_facility_pages_checklist_items($map, $section = '') {
        $out = array();
        if (!is_array($map)) return $out;
        $labels = kop_facility_checklist_labels();
        foreach ($map as $k => $v) {
            if ($k === '_legacy' || strpos((string) $k, 'custom') === 0) {
                foreach (kop_facility_pages_text_items($v) as $t) $out[] = $t;
                continue;
            }
            if ($v === true || (is_string($v) && strtolower(trim($v)) === 'true')) {
                $label = $labels[$section . '.' . $k] ?? kop_facility_pages_humanize_key($k);
                if ($label !== '') $out[] = $label;
            } elseif (is_string($v) && trim($v) !== '' && !in_array(strtolower(trim($v)), array('false', '0', 'no'), true)) {
                $label = $labels[$section . '.' . $k] ?? kop_facility_pages_humanize_key($k);
                $out[] = $label !== '' ? $label . ': ' . trim($v) : trim($v);
            }
        }
        return array_values(array_unique($out));
    }
}

if (!function_exists('kop_facility_pages_testimony')) {
    /**
     * Published survivor testimony as [{text, date_label, submitted}]. Only
     * entries an admin marked "OK to publish" (publish === true) are
     * returned. The source stays internal; submitted says it came from a
     * survivor's own submission ("Submitted by a survivor (submission #50)",
     * or the older "Submission #50"), which the caption names.
     */
    function kop_facility_pages_testimony($value) {
        $out = array();
        if (!is_array($value)) return $out;
        foreach ($value as $entry) {
            if (!is_array($entry) || ($entry['publish'] ?? false) !== true) continue;
            $text = trim((string) ($entry['text'] ?? ''));
            if ($text === '') continue;
            $date = trim((string) ($entry['date'] ?? ''));
            $time = $date !== '' ? strtotime($date) : false;
            $out[] = array(
                'text'       => $text,
                'date_label' => $time ? date('F Y', $time) : '',
                'submitted'  => (bool) preg_match('/^(Submitted by a survivor|Submission #\d+)/i', trim((string) ($entry['source'] ?? ''))),
                // A quote from where the person published it (inc/about-rewrites.php): its credit line, address and note.
                'credit'     => strpos((string) ($entry['id'] ?? ''), 'about:') === 0 ? trim((string) ($entry['source'] ?? '')) : '',
                'url'        => preg_match('#^https?://#i', (string) ($entry['url'] ?? '')) ? (string) $entry['url'] : '',
                'note'       => strpos((string) ($entry['id'] ?? ''), 'about:') === 0 ? trim((string) ($entry['note'] ?? '')) : '',
            );
        }
        return kop_testimony_group_by_speaker($out);
    }
}

if (!function_exists('kop_testimony_speaker')) {
    /**
     * Who a credited quote is from: the credit's first part when it is a name ("Jennifer Msumba"), the name a role
     * gives in brackets ("Former student (Rob Santana)"), or '' when it names no one ("Former student",
     * "Former student (2020 to 2022)", "Former student (anonymous)", "Parent of a student").
     */
    function kop_testimony_speaker($credit) {
        $who = trim((string) strtok((string) $credit, ','));
        $role = '/\b(former|current|student|resident|staff|employee|parent|mother|father|teen|survivor|graduate|alumn\w*|client|patient|camper|counselor|therapist|member|reader|anonymous|unnamed|unidentified)\b/i';
        if (preg_match($role, $who)) {
            $who = preg_match('/\(([^()]*)\)/', $who, $m) ? trim($m[1]) : '';
            if (preg_match('/\d/', $who) || preg_match($role, $who)) $who = '';
        }
        return $who === '' ? '' : mb_strtolower($who);
    }
}

if (!function_exists('kop_testimony_group_by_speaker')) {
    /**
     * One person's quotes together (owner, Claude note #36): a named speaker's later quotes move up behind their
     * first, a quote from the same source as the one before it joins that quote as a new paragraph, and one from
     * another source is marked joins_previous, so the page and the app show it in the same box under its own credit.
     * Items: [{text, credit, url, note, ...}]; items with no named speaker stay where they are.
     */
    function kop_testimony_group_by_speaker(array $items) {
        $order = array();
        foreach (array_values($items) as $i => $t) {
            $who = kop_testimony_speaker($t['credit'] ?? '');
            $order[$who !== '' ? 's:' . $who : 'i:' . $i][] = $t;
        }
        $out = array();
        foreach ($order as $group) {
            $first = count($out);
            foreach ($group as $t) {
                $t['joins_previous'] = false;
                if (count($out) > $first) {
                    $prev = &$out[count($out) - 1];
                    if ((string) ($prev['credit'] ?? '') === (string) ($t['credit'] ?? '') && (string) ($prev['url'] ?? '') === (string) ($t['url'] ?? '')
                        && (string) ($prev['note'] ?? '') === (string) ($t['note'] ?? '')) {
                        $prev['text'] = rtrim((string) $prev['text']) . "\n\n" . trim((string) $t['text']);
                        unset($prev);
                        continue;
                    }
                    unset($prev);
                    $t['joins_previous'] = true;
                }
                $out[] = $t;
            }
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_field_notes')) {
    /**
     * Per-field research notes as [{label, text}]. Keys are dotted field
     * paths ("treatmentTypes.hasABA") or generated "field-<id>" keys with no
     * readable label; values are strings, lists of strings, or lists of
     * {id, text} objects.
     */
    function kop_facility_pages_field_notes($value) {
        $out = array();
        if (!is_array($value)) return $out;
        $labels = kop_facility_checklist_labels();
        foreach ($value as $key => $v) {
            $key = (string) $key;
            $label = '';
            if (!preg_match('/^field-\d/', $key) && $key !== '_legacy') {
                if (isset($labels[$key])) {
                    $label = $labels[$key];
                } else {
                    $bits = array();
                    foreach (explode('.', $key) as $part) {
                        $h = kop_facility_pages_humanize_key($part);
                        if ($h !== '') $bits[] = $h;
                    }
                    $label = implode(': ', $bits);
                }
            }
            $texts = array();
            if (is_string($v)) {
                if (trim($v) !== '') $texts[] = trim($v);
            } elseif (is_array($v)) {
                foreach ($v as $note) {
                    if (is_string($note) && trim($note) !== '') {
                        $texts[] = trim($note);
                    } elseif (is_array($note) && isset($note['text']) && is_string($note['text']) && trim($note['text']) !== '') {
                        $texts[] = trim($note['text']);
                    }
                }
            }
            foreach ($texts as $t) $out[] = array('label' => $label, 'text' => $t);
        }
        return $out;
    }
}

if (!function_exists('kop_facility_resource_catalog')) {
    /**
     * resources.* flag => [label, group]. Mirrors the CATALOG in
     * js/shared/facility-resources.js; keep the two in step.
     */
    function kop_facility_resource_catalog() {
        return array(
            'hasNews'                   => array('News articles', 'News and media'),
            'hasPressReleases'          => array('Press releases', 'News and media'),
            'hasSocialMedia'            => array('Social media', 'News and media'),
            'hasVideo'                  => array('Video', 'News and media'),
            'hasAudio'                  => array('Audio', 'News and media'),
            'hasInspections'            => array('Inspection reports', 'Official documentation'),
            'hasStateReports'           => array('State reports', 'Official documentation'),
            'hasRegulatoryFilings'      => array('Regulatory filings', 'Official documentation'),
            'hasLawsuits'               => array('Lawsuits', 'Legal and compliance'),
            'hasPoliceReports'          => array('Police reports', 'Legal and compliance'),
            'hasSettlements'            => array('Settlements', 'Legal and compliance'),
            'hasViolations'             => array('Documented violations', 'Legal and compliance'),
            'hasArticlesOfOrganization' => array('Articles of organization', 'Business and property'),
            'hasPropertyRecords'        => array('Property records', 'Business and property'),
            'hasPromotionalMaterials'   => array('Promotional materials', 'Business and property'),
            'hasEnrollmentDocuments'    => array('Enrollment documents', 'Business and property'),
            'hasFinancial'              => array('Financial reports', 'Business and property'),
            'hasStudent'                => array('Student or resident manual', 'Manuals and handbooks'),
            'hasStaff'                  => array('Staff manual', 'Manuals and handbooks'),
            'hasParent'                 => array('Parent manual', 'Manuals and handbooks'),
            'hasResearch'               => array('Academic research', 'Other documentation'),
            'hasSurvivorStories'        => array('Survivor stories', 'Other documentation'),
            'hasNATSAP'                 => array('NATSAP profile', 'Other documentation'),
            'hasWebsite'                => array('Archived website', 'Other documentation'),
            'hasOther'                  => array('Other documentation', 'Other documentation'),
        );
    }
}

if (!function_exists('kop_facility_pages_resources_held')) {
    /**
     * Materials the project holds for this facility: [{label, group, detail}].
     * Only flags set true, detail text, custom entries and notes count.
     */
    function kop_facility_pages_resources_held($resources) {
        $out = array();
        if (!is_array($resources)) return $out;
        $catalog = kop_facility_resource_catalog();
        $seen = array();
        foreach ($resources as $k => $v) {
            if (strpos((string) $k, 'has') === 0) {
                if ($v !== true) continue;
                $meta = $catalog[$k] ?? array(kop_facility_pages_humanize_key($k), 'Other documentation');
                $detail_key = preg_replace('/^has/', '', $k);
                $detail_key = lcfirst($detail_key) . 'Details';
                $detail = isset($resources[$detail_key]) && is_string($resources[$detail_key]) ? trim($resources[$detail_key]) : '';
                $out[] = array('label' => $meta[0], 'group' => $meta[1], 'detail' => $detail, 'key' => (string) $k, 'anchors' => kop_facility_pages_resource_anchors($k));
                $seen[$detail_key] = true;
            }
        }
        foreach ($resources as $k => $v) {
            if (substr((string) $k, -7) === 'Details' && !isset($seen[$k]) && is_string($v) && trim($v) !== '') {
                $flag = 'has' . ucfirst(substr($k, 0, -7));
                $meta = $catalog[$flag] ?? array(kop_facility_pages_humanize_key($flag), 'Other documentation');
                $out[] = array('label' => $meta[0], 'group' => $meta[1], 'detail' => trim($v), 'key' => $flag, 'anchors' => kop_facility_pages_resource_anchors($flag));
            }
        }
        foreach (kop_facility_pages_text_items($resources['customResources'] ?? null) as $t) {
            $out[] = array('label' => $t, 'group' => 'Other documentation', 'detail' => '', 'key' => '', 'anchors' => kop_facility_pages_resource_anchors(''));
        }
        foreach (kop_facility_pages_text_items($resources['notes'] ?? null) as $t) {
            $out[] = array('label' => 'Note', 'group' => 'Other documentation', 'detail' => $t, 'key' => '', 'anchors' => kop_facility_pages_resource_anchors(''));
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_resource_anchors')) {
    /**
     * The page sections a held material links to under "At a glance", best first; the page (and the app) takes
     * the first one it shows (Claude note #18). Anything else goes to the documents, then "Materials and links".
     */
    function kop_facility_pages_resource_anchors($flag) {
        $map = array(
            'hasNews' => array('news'), 'hasPressReleases' => array('news'), 'hasVideo' => array('videos', 'news'),
            'hasInspections' => array('inspections', 'violations'), 'hasStateReports' => array('inspections', 'violations'),
            'hasRegulatoryFilings' => array('inspections', 'business-filings'), 'hasViolations' => array('violations', 'inspections'),
            'hasLawsuits' => array('lawsuits'), 'hasSettlements' => array('lawsuits'), 'hasPoliceReports' => array('incidents'),
            'hasArticlesOfOrganization' => array('business-filings'), 'hasPropertyRecords' => array('business-filings'),
            'hasFinancial' => array('tax-filings', 'business-filings'), 'hasSurvivorStories' => array('testimony'),
            'hasStudent' => array('practices'), 'hasStaff' => array('practices'), 'hasParent' => array('practices'),
        );
        return array_merge($map[(string) $flag] ?? array(), array('documents', 'resources'));
    }
}

if (!function_exists('kop_facility_page_signals')) {
    /**
     * What a record has beyond its name, address and the default status.
     * A facility gets a page when this list is not empty. Each entry names
     * the field or linked table that qualified it, which the test harness
     * reports and 'kop_facility_page_signals' can filter.
     *
     * @param array  $doc         v2 document
     * @param int    $id          facilities_v2 id
     * @param array  $links       kop_facility_pages_link_sets()
     * @param string $unique_name the row's unique_name (matched against wiki entries)
     * @return string[]
     */
    function kop_facility_page_signals(array $doc, $id, array $links = array(), $unique_name = '') {
        $s = array();
        $ident = isset($doc['identification']) && is_array($doc['identification']) ? $doc['identification'] : array();
        $name = trim((string) ($ident['name'] ?? ''));

        foreach (array('otherNames', 'pastNames', 'dbaNames', 'currentOwners', 'otherOperators', 'pastOperators', 'knownReferrers', 'investors') as $k) {
            if (kop_facility_pages_text_items($ident[$k] ?? null)) $s[] = 'identification.' . $k;
        }
        if (kop_facility_pages_has_value($ident['currentOperator'] ?? null)) $s[] = 'identification.currentOperator';
        $current = trim((string) ($ident['currentName'] ?? ''));
        if ($current !== '' && strcasecmp($current, $name) !== 0) $s[] = 'identification.currentName';
        if (kop_facility_pages_has_value($ident['legalName'] ?? null)) $s[] = 'identification.legalName';
        if (!empty($ident['registrants'])) $s[] = 'identification.registrants';

        $op = isset($doc['operatingPeriod']) && is_array($doc['operatingPeriod']) ? $doc['operatingPeriod'] : array();
        if (!empty($op['startYear'])) $s[] = 'operatingPeriod.startYear';
        if (!empty($op['endYear'])) $s[] = 'operatingPeriod.endYear';
        if (kop_facility_pages_has_value($op['yearsOfOperation'] ?? null)) $s[] = 'operatingPeriod.yearsOfOperation';
        // "Open" is the default and "Closed" without a year is a one-word
        // page; a suspended license or a transfer is worth stating.
        $status = trim((string) ($op['status'] ?? ''));
        if (in_array($status, array('Suspended', 'Transferred'), true)) $s[] = 'operatingPeriod.status';
        if (kop_facility_pages_clean_notes($op['notes'] ?? null)) $s[] = 'operatingPeriod.notes';

        $fd = isset($doc['facilityDetails']) && is_array($doc['facilityDetails']) ? $doc['facilityDetails'] : array();
        foreach (array('type', 'capacity', 'currentCensus', 'gender') as $k) {
            if (kop_facility_pages_has_value($fd[$k] ?? null)) $s[] = 'facilityDetails.' . $k;
        }
        if (kop_facility_pages_has_value($fd['ageRange'] ?? null)) $s[] = 'facilityDetails.ageRange';

        if (kop_facility_pages_staff_entries($doc['staff'] ?? null)) $s[] = 'staff';
        foreach (array('accreditations', 'memberships', 'certifications', 'licensing', 'profileLinks', 'notes') as $k) {
            $v = $doc[$k] ?? null;
            $items = $k === 'accreditations' && is_array($v)
                ? array_merge(kop_facility_pages_text_items($v['current'] ?? null), kop_facility_pages_text_items($v['past'] ?? null))
                : ($k === 'notes' ? kop_facility_pages_clean_notes($v) : kop_facility_pages_text_items($v));
            if ($items) $s[] = $k;
        }
        foreach (array('treatmentTypes', 'philosophy', 'conditions', 'criticalIncidents') as $k) {
            if (kop_facility_pages_checklist_items($doc[$k] ?? null, $k)) $s[] = $k;
        }
        if (kop_facility_pages_field_notes($doc['fieldNotes'] ?? null)) $s[] = 'fieldNotes';
        if (kop_facility_pages_testimony($doc['survivorTestimony'] ?? null)) $s[] = 'survivorTestimony';
        if (kop_facility_pages_resources_held($doc['resources'] ?? null)) $s[] = 'resources';
        if (kop_facility_pages_resource_links($doc['resourceLinks'] ?? null)) $s[] = 'resourceLinks';
        if (kop_facility_pages_federal_funding($doc['federalFunding'] ?? null)) $s[] = 'federalFunding';

        $loc = isset($doc['location']) && is_array($doc['location']) ? $doc['location'] : array();
        if (kop_facility_pages_has_value($loc['additionalLocations'] ?? null)) $s[] = 'location.additionalLocations';
        if (kop_facility_pages_has_value($loc['formerLocations'] ?? null)) $s[] = 'location.formerLocations';
        if (!empty($doc['documentFolderId'])) $s[] = 'documentFolderId';

        // Linked records.
        $id = (int) $id;
        if (!empty($links['news'][$id])) $s[] = 'news';
        if (!empty($links['lawsuits'][$id])) $s[] = 'lawsuits';
        if (!empty($links['operators'][$id])) $s[] = 'operator';
        if (!empty($links['network'][$id])) $s[] = 'network';
        if (!empty($links['research'][$id])) $s[] = 'research';
        if (!empty($links['unsilenced'][$id])) $s[] = 'unsilenced';
        if (!empty($links['survivor_sites'][$id])) $s[] = 'survivorSites';

        $keys = kop_facility_pages_doc_name_keys($doc, $unique_name);
        $state_code = strtoupper(trim((string) ($loc['state'] ?? '')));
        $state_name = ($state_code !== '' && function_exists('kop_state_canonical_name')) ? kop_state_canonical_name($state_code) : $state_code;

        if (!in_array('lawsuits', $s, true) && !empty($links['lawsuit_keys'])) {
            foreach ($keys as $fk) {
                foreach ($links['lawsuit_keys'] as $rk => $ids) {
                    if (kop_facility_pages_key_matches($fk, $rk)) { $s[] = 'lawsuits'; break 2; }
                }
            }
        }
        if (!empty($links['memorial_keys'])) {
            foreach ($keys as $fk) {
                foreach ($links['memorial_keys'] as $rk => $entries) {
                    $exact = ($fk === $rk);
                    if (!$exact && !kop_facility_pages_key_matches($fk, $rk)) continue;
                    foreach ($entries as $e) {
                        if (!$exact && $state_name !== '' && $e['location'] !== '') {
                            $loc_name = function_exists('kop_state_canonical_name') ? kop_state_canonical_name($e['location']) : $e['location'];
                            if (strcasecmp($loc_name, $state_name) !== 0) continue;
                        }
                        if ($exact && kop_facility_pages_place_elsewhere($e['location'], $state_code, false)) continue;
                        $s[] = 'memorials';
                        break 3;
                    }
                }
            }
        }
        if (!empty($links['wiki'])) {
            foreach (array($name, $unique_name, $current) as $n) {
                $n = strtolower(trim((string) $n));
                if ($n !== '' && isset($links['wiki'][$n])) { $s[] = 'wiki'; break; }
            }
        }
        if (!empty($links['inspections'])) {
            $pools = $state_code !== '' ? array($state_code) : array_keys($links['inspections']);
            foreach ($pools as $pool) {
                foreach ($keys as $fk) {
                    if (isset($links['inspections'][$pool][$fk])) { $s[] = 'inspections'; break 2; }
                }
            }
        }
        if (!empty($links['folders']) && !in_array('documentFolderId', $s, true)) {
            foreach ($keys as $fk) {
                if (isset($links['folders'][$fk])) { $s[] = 'documents'; break; }
            }
        }

        return apply_filters('kop_facility_page_signals', array_values(array_unique($s)), $doc, $id);
    }
}

// ---------------------------------------------------------------------------
// Links
// ---------------------------------------------------------------------------

if (!function_exists('kop_facility_page_url')) {
    /**
     * The page for a facilities_v2 id: the editorial profile when one exists,
     * the generated page when the record qualifies, '' otherwise.
     */
    function kop_facility_page_url($facility_id) {
        $facility_id = (int) $facility_id;
        if ($facility_id <= 0) return '';
        if (kop_facility_is_related_id($facility_id)) return function_exists('kop_related_url') ? kop_related_url($facility_id) : '';
        $index = kop_facility_pages_index();
        if (!isset($index['ids'][$facility_id])) return '';
        $entry = $index['ids'][$facility_id];
        if ($entry['editorial'] !== '') return $entry['editorial'];
        return kop_facility_pages_url_for_slug($entry['slug']);
    }
}

if (!function_exists('kop_facility_page_url_quick')) {
    /**
     * kop_facility_page_url() from the last index built, even when a record
     * changed since (its fingerprint moved): for links on admin cards and the
     * LiteSpeed purge after a save, where the page's address is what matters.
     * Every facility save moves the fingerprint, so the full lookup rebuilt the
     * whole index (every record's json) on the next request: once per card in a
     * Review inbox bulk run (owner 2026-11-11: bulk approving took minutes).
     * A record not in that index (new, or newly qualifying) gets the full lookup.
     */
    function kop_facility_page_url_quick($facility_id) {
        static $stale = null;
        $facility_id = (int) $facility_id;
        if ($facility_id <= 0) return '';
        if (kop_facility_is_related_id($facility_id)) return kop_facility_page_url($facility_id);
        if ($stale === null) {
            $cached = function_exists('get_transient') ? get_transient('kop_facility_pages_index') : false;
            $stale = is_array($cached) && isset($cached['ids']) ? $cached['ids'] : array();
        }
        if (!isset($stale[$facility_id])) return kop_facility_page_url($facility_id);
        $entry = $stale[$facility_id];
        if ((string) ($entry['editorial'] ?? '') !== '') return $entry['editorial'];
        return kop_facility_pages_url_for_slug($entry['slug']);
    }
}

if (!function_exists('kop_facility_page_url_for_name')) {
    /**
     * Profile URL for a facility named in free text (a story arc's facility
     * label, a mention in an article), or '' when no record of that name has
     * a page. Only records in the page index are considered, so an operator
     * of the same name can never be mistaken for the facility. An exact
     * (case-insensitive) name match wins over the normalized spelling; within
     * a pass the lowest id wins, as in kop_v2_name_id_map().
     */
    function kop_facility_page_url_for_name($name) {
        $name = trim((string) $name);
        if ($name === '') return '';
        $index = kop_facility_pages_index();
        if (empty($index['ids'])) return '';
        $exact = function_exists('mb_strtolower') ? mb_strtolower($name) : strtolower($name);
        $loose = kop_facility_pages_name_key($name);
        $loose_hit = 0;
        foreach ($index['ids'] as $id => $entry) {
            $entry_name = (string) $entry['name'];
            $entry_exact = function_exists('mb_strtolower') ? mb_strtolower($entry_name) : strtolower($entry_name);
            if ($entry_exact === $exact) return kop_facility_page_url((int) $id);
            if ($loose_hit === 0 && $loose !== '' && kop_facility_pages_name_key($entry_name) === $loose) $loose_hit = (int) $id;
        }
        return $loose_hit > 0 ? kop_facility_page_url($loose_hit) : '';
    }
}

if (!function_exists('kop_facility_pages_operator_url')) {
    /**
     * Where a facility page's operator name links: the operator's own page
     * (inc/operator-pages.php) when there is one, else the program index
     * filtered to the name.
     */
    function kop_facility_pages_operator_url($operator_row, $operator_name) {
        if (function_exists('kop_operator_page_url')) {
            $url = $operator_row ? kop_operator_page_url((int) $operator_row['id']) : '';
            if ($url === '' && $operator_name !== '' && function_exists('kop_operator_page_url_for_name')) {
                $url = kop_operator_page_url_for_name($operator_name);
            }
            if ($url !== '') return $url;
        }
        return $operator_name !== '' ? kop_facility_pages_index_search_url($operator_name) : '';
    }
}

if (!function_exists('kop_facility_pages_thin_target')) {
    /** Where a record without a page of its own sends the visitor. */
    function kop_facility_pages_thin_target($facility_id) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT name, state, country FROM facilities_v2 WHERE id = %d', (int) $facility_id), ARRAY_A);
        if (!$row) return '';
        $hub = function_exists('kop_v2_place_page_url') ? kop_v2_place_page_url($row['state'] ?: null, $row['country'] ?: null) : '';
        // No hub for the place: the location index lists every facility, the
        // program index only operators and chains.
        if ($hub === '') return kop_facility_pages_location_search_url($row['name']);
        return add_query_arg('search', rawurlencode((string) $row['name']), $hub);
    }
}

// ---------------------------------------------------------------------------
// View model
// ---------------------------------------------------------------------------

if (!function_exists('kop_facility_pages_format_address')) {
    /** One address line from a {raw, street, city, state, zip, country} part. */
    function kop_facility_pages_format_address(array $part) {
        $raw = trim((string) ($part['raw'] ?? ''));
        if ($raw !== '') return $raw;
        $bits = array();
        foreach (array('street', 'city') as $k) {
            $v = trim((string) ($part[$k] ?? ''));
            if ($v !== '') $bits[] = $v;
        }
        $state = trim((string) ($part['state'] ?? ''));
        $zip = trim((string) ($part['zip'] ?? ''));
        if ($state !== '' || $zip !== '') $bits[] = trim($state . ' ' . $zip);
        $country = trim((string) ($part['country'] ?? ''));
        if ($country !== '' && strcasecmp($country, 'United States') !== 0) $bits[] = $country;
        return implode(', ', $bits);
    }
}

if (!function_exists('kop_facility_pages_parse_date')) {
    /** First date in a report_date value (M/D/YYYY, YYYY-MM-DD, ranges) as a timestamp, or 0. */
    function kop_facility_pages_parse_date($value) {
        $value = trim((string) $value);
        if ($value === '') return 0;
        if (preg_match('/(\d{1,2})\/(\d{1,2})\/(\d{4})/', $value, $m)) {
            $ts = mktime(0, 0, 0, (int) $m[1], (int) $m[2], (int) $m[3]);
            return $ts ?: 0;
        }
        if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
            $ts = mktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
            return $ts ?: 0;
        }
        $ts = strtotime($value);
        return $ts ?: 0;
    }
}

if (!function_exists('kop_facility_pages_date_label')) {
    function kop_facility_pages_date_label($value) {
        $ts = kop_facility_pages_parse_date($value);
        return $ts ? date('M j, Y', $ts) : trim((string) $value);
    }
}

if (!function_exists('kop_facility_pages_archive_exempt_domains')) {
    /**
     * Domains whose links stay live: the archives themselves, this site, the
     * places survivors and researchers gather. Shared with the page scripts
     * through js/shared/program-links.js, so PHP and JS apply one list.
     */
    function kop_facility_pages_archive_exempt_domains() {
        return array(
            'archive.org', 'archive.today', 'archive.ph', 'archive.is',
            'kidsoverprofits.org',
            'reddit.com', 'redd.it', 'wikipedia.org', 'wikimedia.org',
            'linktr.ee',
            'facebook.com', 'instagram.com', 'twitter.com', 'x.com',
            'youtube.com', 'youtu.be', 'linkedin.com',
        );
    }
}

if (!function_exists('kop_facility_pages_archive_exempt_host')) {
    /**
     * True for a host that must keep its live link: the archives themselves,
     * this site, the places survivors and researchers gather, and public
     * records. Every other host in a facility's links is taken to belong to
     * the program or its operator. Add a host here when a link turns out to
     * belong to somebody other than the industry.
     */
    function kop_facility_pages_archive_exempt_host($host) {
        $host = strtolower(preg_replace('/^www\./', '', (string) $host));
        if ($host === '') return true;

        foreach (kop_facility_pages_archive_exempt_domains() as $domain) {
            if ($host === $domain || substr($host, -(strlen($domain) + 1)) === '.' . $domain) {
                return true;
            }
        }

        // Public records: the federal and military domains, and the state,
        // county and school portals that publish licensing and inspections.
        if (preg_match('/\.(gov|mil)$/', $host)) return true;
        if (preg_match('/\.(state|co|ci|k12)\.[a-z]{2}\.us$/', $host)) return true;

        return false;
    }
}

if (!function_exists('kop_facility_pages_archive_link')) {
    /**
     * A program's own website, rewritten to an archived snapshot. Sending a
     * reader to the live marketing page hands the program the traffic, and
     * that page changes or disappears, while the snapshot keeps what it said.
     * Wayback resolves /web/<url> to its newest snapshot (and offers to take
     * one when it holds none).
     *
     * Returns url, label, live_url and go_url; live_url and go_url are ''
     * when the link was left alone, which is also when url and label come
     * back unchanged. go_url is the only way the live site is linked: see
     * kop_program_go_url().
     */
    function kop_facility_pages_archive_link($url, $label = '') {
        $url   = trim((string) $url);
        $label = trim((string) $label);
        $out   = array('url' => $url, 'label' => $label, 'live_url' => '', 'go_url' => '');

        if ($url === '' || !preg_match('#^https?://#i', $url)) return $out;
        $host = wp_parse_url($url, PHP_URL_HOST);
        if (kop_facility_pages_archive_exempt_host($host)) return $out;

        $name = $label !== '' ? $label : preg_replace('/^www\./', '', strtolower((string) $host));
        return array(
            'url'      => 'https://web.archive.org/web/' . $url,
            'label'    => $name . ' (archived copy)',
            'live_url' => $url,
            'go_url'   => kop_program_go_url($url),
        );
    }
}

if (!function_exists('kop_facility_pages_video_parse')) {
    /** [provider, id] for a YouTube or Vimeo address, or null. */
    function kop_facility_pages_video_parse($url) {
        $url = trim((string) $url);
        if (preg_match('#^https?://(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:[^\#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})#i', $url, $m)) {
            return array('youtube', $m[1]);
        }
        if (preg_match('#^https?://(?:www\.)?vimeo\.com/(?:video/)?(\d{6,})#i', $url, $m)) {
            return array('vimeo', $m[1]);
        }
        return null;
    }
}

if (!function_exists('kop_facility_pages_videos')) {
    /**
     * Videos for a record's video library: the record's "videos" list
     * ({url, title, source}) plus any YouTube or Vimeo address already in its
     * resourceLinks or profileLinks. Each: {provider, id, title, url, source,
     * thumb}. Deduplicated; embeds play only after a click (templates/facility-page.php).
     */
    function kop_facility_pages_videos($doc) {
        $candidates = array();
        foreach ((array) ($doc['videos'] ?? array()) as $v) {
            if (is_string($v)) $v = array('url' => $v);
            if (is_array($v)) $candidates[] = $v;
        }
        foreach ((array) ($doc['resourceLinks'] ?? array()) as $v) {
            if (is_array($v) && stripos((string) ($v['source'] ?? ''), 'Fornits') !== 0) $candidates[] = $v;
        }
        foreach ((array) ($doc['profileLinks'] ?? array()) as $v) {
            $candidates[] = is_array($v) ? $v : array('url' => $v);
        }
        $out = array();
        foreach ($candidates as $c) {
            $url = trim((string) ($c['url'] ?? ''));
            $p = kop_facility_pages_video_parse($url);
            if (!$p || isset($out[$p[0] . $p[1]])) continue;
            $title = trim((string) ($c['title'] ?? $c['label'] ?? ''));
            if ($title === '' || preg_match('#^https?://#i', $title)) $title = 'Video';
            $out[$p[0] . $p[1]] = array(
                'provider' => $p[0],
                'id'       => $p[1],
                'title'    => $title,
                'url'      => $url,
                'source'   => trim((string) ($c['source'] ?? '')),
                'thumb'    => $p[0] === 'youtube' ? 'https://i.ytimg.com/vi/' . $p[1] . '/hqdefault.jpg' : '',
            );
        }
        return array_values($out);
    }
}

if (!function_exists('kop_facility_pages_resource_links')) {
    /**
     * A record's resourceLinks, grouped by kind in kop_facility_resource_link_kinds()
     * order: [{kind, label, links: [{url, label, live_url, go_url}]}]. They are
     * the project's sources (reports, court records, survivors, reference) and
     * keep their live address; only an 'other' link, which may be the
     * program's own page, is shown as a snapshot like the external links.
     */
    function kop_facility_pages_resource_links($value) {
        if (!is_array($value) || !function_exists('kop_facility_resource_link_list')) return array();
        $kinds = kop_facility_resource_link_kinds('all', true);
        $by = array();
        foreach (kop_facility_resource_link_list($value) as $l) {
            $label = $l['label'];
            if ($label === '' || preg_match('#^https?://#i', $label)) {
                $host = wp_parse_url($l['url'], PHP_URL_HOST);
                $label = $host ? preg_replace('/^www\./', '', strtolower($host)) : $l['url'];
            }
            $link = $l['kind'] === 'other'
                ? kop_facility_pages_archive_link($l['url'], $label)
                : array('url' => kop_heal_archive_url($l['url']), 'label' => $label, 'live_url' => '', 'go_url' => '');
            $link['credit'] = kop_facility_pages_resource_link_credit($l['source']);
            $by[$l['kind']][] = $link;
        }
        $out = array();
        foreach ($kinds as $kind => $kind_label) {
            if (!empty($by[$kind])) {
                // Each archive that asked to be credited, once under the group, with how many of its links it holds.
                $credits = array();
                foreach ($by[$kind] as $link) {
                    if ($link['credit']) {
                        $key = $link['credit']['url'];
                        $credits[$key] = $credits[$key] ?? $link['credit'] + array('count' => 0);
                        $credits[$key]['count']++;
                    }
                }
                $out[] = array('kind' => $kind, 'label' => $kind_label, 'links' => $by[$kind], 'credits' => array_values($credits));
            }
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_federal_funding')) {
    /**
     * A record's federalFunding (inc/federal-funding.php), grouped by stream in
     * the order of kop_facility_federal_funding_streams(): [{stream, label,
     * entries [{detail, years, sources [{url, label}]}]}].
     */
    function kop_facility_pages_federal_funding($value) {
        if (!is_array($value) || !function_exists('kop_facility_federal_funding_list')) return array();
        $groups = array();
        foreach (kop_facility_federal_funding_list($value) as $e) {
            $groups[$e['stream']][] = array('detail' => $e['detail'], 'years' => $e['years'], 'sources' => $e['sources']);
        }
        $out = array();
        foreach (kop_facility_federal_funding_streams() as $stream => $label) {
            if (!empty($groups[$stream])) $out[] = array('stream' => $stream, 'label' => $label, 'entries' => $groups[$stream]);
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_resource_link_credit')) {
    /**
     * The credit a resource link's source asks for, linked: SCIAD NET, to its
     * archived page (owner decision 2026-10-01, added through KOP Tools > Drive
     * Docs; records added before 2026-10-05 carry a longer source label, which
     * the prefix still matches). Null for every other source.
     *
     * @return array{label: string, url: string}|null
     */
    function kop_facility_pages_resource_link_credit($source) {
        if (stripos((string) $source, 'SCIAD NET') === 0) {
            return array('label' => 'SCIAD NET', 'url' => 'https://web.archive.org/web/20221007171605/https://www.sciad.net/');
        }
        return null;
    }
}

// ---------------------------------------------------------------------------
// /go/: the one way a page links a program's live site
// ---------------------------------------------------------------------------
//
// The archived snapshot is always the primary link. A reader who wants the
// live site gets it through /go/?u=<url>, which answers noindex/nofollow,
// forwards with no referrer, so the program gets no ranking and no referral
// from us. It is not disallowed in robots.txt: Google has to fetch it to read
// the noindex (inc/robots.php). It only forwards to hosts that
// appear in our own records, so it cannot be used as an open redirect.

if (!function_exists('kop_program_go_url')) {
    function kop_program_go_url($url) {
        return home_url('/go/') . '?u=' . rawurlencode(trim((string) $url));
    }
}

if (!function_exists('kop_program_go_hosts')) {
    /**
     * Every host any of our records links to: facilities, operators,
     * referrers and transporters, anywhere in the record, so any link a page
     * draws from our data can go through /go/. Cached for six hours.
     *
     * @return array<string,bool> host (lowercase, no www.) => true
     */
    function kop_program_go_hosts($refresh = false) {
        $cached = $refresh ? false : get_transient('kop_program_go_hosts');
        if (is_array($cached)) return $cached;
        global $wpdb;
        $hosts = array();
        $add = function ($value) use (&$hosts, &$add) {
            if (is_array($value)) {
                foreach ($value as $v) $add($v);
                return;
            }
            if (!is_string($value) || !preg_match('#^https?://#i', trim($value))) return;
            $host = strtolower(preg_replace('/^www\./', '', (string) wp_parse_url(trim($value), PHP_URL_HOST)));
            if ($host !== '') $hosts[$host] = true;
        };
        if (function_exists('kop_v2_tables_ready') && kop_v2_tables_ready()) {
            foreach ((array) $wpdb->get_col("SELECT json_data FROM facilities_v2") as $json) {
                $doc = json_decode((string) $json, true);
                if (is_array($doc)) $add($doc);
            }
            foreach ((array) $wpdb->get_col("SELECT json_data FROM {$wpdb->prefix}kop_operators") as $json) {
                $doc = json_decode((string) $json, true);
                if (is_array($doc)) $add($doc);
            }
        }
        foreach (array('referrers_master', (function_exists('kop_transporters_table') ? kop_transporters_table() : 'transporters_master'), 'marketers_master', 'tradeorgs_master') as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) continue;
            foreach ((array) $wpdb->get_col("SELECT json_data FROM {$table}") as $json) {
                $doc = json_decode((string) $json, true);
                if (is_array($doc)) $add($doc);
            }
        }
        set_transient('kop_program_go_hosts', $hosts, 6 * HOUR_IN_SECONDS);
        return $hosts;
    }
}

if (!function_exists('kop_program_go_target')) {
    /**
     * The URL /go/ may forward to, or '' when it must not: not http(s), or a
     * host none of our records links to. A miss rebuilds the host list once
     * (at most every ten minutes) so a link added since the last build works.
     */
    function kop_program_go_target($raw) {
        $url = trim((string) $raw);
        if ($url === '' || !preg_match('#^https?://#i', $url) || preg_match('/[\s<>"]/', $url)) return '';
        $host = strtolower(preg_replace('/^www\./', '', (string) wp_parse_url($url, PHP_URL_HOST)));
        if ($host === '') return '';
        $hosts = kop_program_go_hosts();
        if (!isset($hosts[$host]) && !get_transient('kop_program_go_rebuilt')) {
            set_transient('kop_program_go_rebuilt', 1, 10 * MINUTE_IN_SECONDS);
            $hosts = kop_program_go_hosts(true);
        }
        return isset($hosts[$host]) ? $url : '';
    }
}

if (!function_exists('kop_program_go_route')) {
    function kop_program_go_route() {
        $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (rtrim($path, '/') !== rtrim((string) wp_parse_url(home_url('/go/'), PHP_URL_PATH), '/')) return;

        header('X-Robots-Tag: noindex, nofollow', true);
        header('Referrer-Policy: no-referrer', true);
        nocache_headers();

        $target = kop_program_go_target(wp_unslash($_GET['u'] ?? ''));
        if ($target === '') {
            status_header(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo "This link is not one of ours.\n";
            exit;
        }
        // wp_redirect, not wp_safe_redirect: the target is external by design
        // and was checked against our own records above.
        wp_redirect($target, 302, 'Kids Over Profits');
        exit;
    }
    add_action('template_redirect', 'kop_program_go_route', -10);
}

if (!function_exists('kop_program_links_register_script')) {
    /**
     * js/shared/program-links.js, registered for any page script to depend
     * on as 'kop-program-links', with the exempt list and the /go/ base.
     */
    function kop_program_links_register_script() {
        $rel = '/js/shared/program-links.js';
        $path = get_stylesheet_directory() . $rel;
        if (!file_exists($path)) return;
        // kop-url-labels (inc/url-labels.php) gives the links words instead of addresses.
        wp_register_script('kop-program-links', get_stylesheet_directory_uri() . $rel, array('kop-url-labels'), filemtime($path), true);
        wp_localize_script('kop-program-links', 'KOP_PROGRAM_LINKS', array(
            'goBase' => home_url('/go/'),
            'exempt' => kop_facility_pages_archive_exempt_domains(),
        ));
    }
    add_action('wp_enqueue_scripts', 'kop_program_links_register_script', 1);
}

if (!function_exists('kop_facility_pages_location_search_url')) {
    /** The directory's location tab filtered to a facility name. Every facility is listed there. */
    function kop_facility_pages_location_search_url($name) {
        $index_url = function_exists('kop_location_index_url') ? kop_location_index_url() : home_url('/tti-program-index/?view=location');
        return add_query_arg('search', rawurlencode((string) $name), $index_url);
    }
}

if (!function_exists('kop_facility_pages_index_search_url')) {
    /** The program index filtered to a name. Operators and chains only; never a facility. */
    function kop_facility_pages_index_search_url($name) {
        $index_url = function_exists('kop_asl_page_url_by_template') ? kop_asl_page_url_by_template('page-tti-program-index.php') : '';
        if ($index_url === '') $index_url = home_url('/tti-program-index/');
        return add_query_arg('search', rawurlencode((string) $name), $index_url);
    }
}

if (!function_exists('kop_facility_pages_page_url_by_template')) {
    function kop_facility_pages_page_url_by_template($template, $fallback) {
        $url = function_exists('kop_asl_page_url_by_template') ? kop_asl_page_url_by_template($template) : '';
        return $url !== '' ? $url : home_url($fallback);
    }
}

if (!function_exists('kop_facility_pages_type_phrase')) {
    /** "Residential Treatment Center" -> "residential treatment center"; acronyms keep their case. */
    function kop_facility_pages_type_phrase($type) {
        $words = preg_split('/\s+/', trim((string) $type));
        $out = array();
        foreach ($words as $w) {
            if ($w === '') continue;
            $out[] = preg_match('/[A-Z].*[A-Z]/', $w) ? $w : mb_strtolower($w);
        }
        $out = implode(' ', $out);
        return function_exists('kop_proper_names_apply') ? kop_proper_names_apply($out) : $out;
    }
}

if (!function_exists('kop_facility_pages_summary_sentence')) {
    /**
     * A factual opening line built only from fields on file:
     * "Provo Canyon School is a residential treatment center in Provo, Utah,
     * operated by Universal Health Services. It has operated since 1971."
     */
    function kop_facility_pages_summary_sentence($name, $type, $place, $operator, $status, $start, $end, $years_text, $operator_past = false) {
        $closed = in_array($status, array('Closed', 'Transferred'), true) || ($end !== '' && $end !== null);
        $verb = $closed ? 'was' : 'is';
        // The type "Other" is a form choice, not a noun: "was a program", never "was an other".
        $noun = $type !== '' && strcasecmp(trim((string) $type), 'Other') !== 0 ? kop_facility_pages_type_phrase($type) : 'program';
        $article = preg_match('/^[aeiou]/i', $noun) ? 'an' : 'a';
        $first = $name . ' ' . $verb . ' ' . $article . ' ' . $noun;
        if ($place !== '') $first .= ' in ' . $place;
        if ($operator !== '') $first .= ($operator_past ? ', formerly run by ' : ', operated by ') . $operator;
        if (substr($first, -1) !== '.') $first .= '.';   // "Three Springs Inc." already ends the sentence

        $second = '';
        $start = trim((string) $start);
        $end = trim((string) $end);
        if ($start !== '' && $end !== '') {
            $second = 'It operated from ' . $start . ' to ' . $end . '.';
        } elseif ($start !== '') {
            $second = $closed ? 'It opened in ' . $start . '.' : 'It has operated since ' . $start . '.';
        } elseif ($end !== '') {
            $second = 'It closed in ' . $end . '.';
        } elseif ($years_text !== '') {
            $second = 'Years of operation: ' . $years_text . '.';
        }
        if ($status === 'Suspended') $second = trim($second . ' Its license is listed as suspended.');
        if ($status === 'Transferred') $second = trim($second . ' The program was transferred to another operator.');
        return trim($first . ' ' . $second);
    }
}

if (!function_exists('kop_facility_pages_latest_operator')) {
    /**
     * Who ran a facility last, for a record with no currentOperator whose company links
     * ({prefix}kop_operator_facilities) are all 'past': {name, id, past, others}, or null.
     * Candidates are the linked companies, identification.pastOperators and the network
     * map's operator lines. A map line marked current ("operates (current)") makes that
     * company the operator (past false). Otherwise the one that comes after every other:
     * a later year (map "operated 1999-2004", "(1999-2002)" in pastOperators), or, when
     * either has no year, the map saying it bought the other. When none does, the first
     * link. others = the rest, latest year first.
     */
    function kop_facility_pages_latest_operator($facility_id, array $ident) {
        global $wpdb;
        $facility_id = (int) $facility_id;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT o.id, o.name, ofc.relationship
               FROM {$wpdb->prefix}kop_operator_facilities ofc
               JOIN {$wpdb->prefix}kop_operators o ON o.id = ofc.operator_id
              WHERE ofc.facility_id = %d
              ORDER BY ofc.sort_order, o.id",
            $facility_id
        ), ARRAY_A);
        if (!$rows) return null;
        foreach ($rows as $r) if ((string) $r['relationship'] !== 'past') return null;

        $key_of = static function ($name) {
            return function_exists('kop_ptl_company_key') ? kop_ptl_company_key($name) : 'name:' . kop_facility_pages_name_key($name);
        };
        $years = static function ($text) {
            if (!function_exists('kop_operator_history_years')) return 0;
            list($from, $to) = kop_operator_history_years((string) $text);
            return max($from, $to);
        };
        $cands = array();
        $add = static function ($name, $id, $year, $current, $node_id = '') use (&$cands, $key_of) {
            // "Youth Services International (1999-2002)": the years are not part of the name.
            $name = trim(preg_replace('/\s*\([^()]*\b(1[89]\d\d|20\d\d)\b[^()]*\)\s*$/', '', trim((string) $name)));
            $key = $name !== '' ? $key_of($name) : '';
            if ($key === '' || $key === 'name:') return;
            if (!isset($cands[$key])) {
                $cands[$key] = array('name' => $name, 'id' => 0, 'year' => 0, 'current' => false, 'node' => '', 'order' => count($cands));
            }
            $c =& $cands[$key];
            if ($id > 0 && $c['id'] === 0) { $c['id'] = (int) $id; $c['name'] = $name; }
            $c['year'] = max($c['year'], (int) $year);
            $c['current'] = $c['current'] || $current;
            if ($node_id !== '' && $c['node'] === '') $c['node'] = $node_id;
        };
        foreach ($rows as $r) $add($r['name'], (int) $r['id'], 0, false);
        foreach (kop_facility_pages_text_items($ident['pastOperators'] ?? null) as $p) $add($p, 0, $years($p), false);
        $g = function_exists('kop_ptl_graph') ? kop_ptl_graph() : null;
        foreach ($g ? ($g['by_fid'][$facility_id] ?? array()) : array() as $nid) {
            foreach (kop_ptl_runners($nid) as $run) {
                if (!preg_match('/operat/i', $run['role'])) continue;   // not "affiliated", "shared campus"
                $add((string) $run['node']['name'], 0, max($run['from'], $run['to']), (bool) preg_match('/\bcurrent\b/i', $run['role']), (string) $run['node']['id']);
            }
        }
        // Company nodes of the map by name, for candidates the map has no line to this facility for.
        static $node_by_key = null;
        if ($node_by_key === null) {
            $node_by_key = array();
            foreach ($g ? $g['nodes'] : array() as $n) {
                if (($n['kind'] ?? '') !== 'parent') continue;
                foreach (array_merge(array((string) ($n['name'] ?? '')), (array) ($n['aliases'] ?? array())) as $nm) {
                    if (trim((string) $nm) !== '') $node_by_key += array($key_of($nm) => (string) $n['id']);
                }
            }
        }
        foreach ($cands as $k => &$c) {
            if ($c['id'] === 0 && function_exists('kop_operator_page_id_for_name')) $c['id'] = kop_operator_page_id_for_name($c['name']);
            if ($c['node'] === '' && isset($node_by_key[$k])) $c['node'] = $node_by_key[$k];
        }
        unset($c);
        // A company the record lists under otherOperators keeps that line only.
        $other_keys = array();
        foreach (kop_facility_pages_text_items($ident['otherOperators'] ?? null) as $o) $other_keys[$key_of($o)] = true;

        // Company nodes the map says bought another: "a bought b".
        $bought = array();
        foreach ($cands as $k => $c) {
            if ($c['node'] === '' || !function_exists('kop_ptl_company_deals')) continue;
            foreach (kop_ptl_company_deals($c['node']) as $d) {
                if ($d['as'] === 'bought') $bought[$k][$key_of((string) $d['node']['name'])] = true;
            }
        }
        $after = static function ($a, $b) use ($cands, $bought) {
            $ya = $cands[$a]['year'];
            $yb = $cands[$b]['year'];
            if ($ya > 0 && $yb > 0) return $ya > $yb;
            return isset($bought[$a][$b]);
        };

        $pick = '';
        foreach ($cands as $k => $c) {
            if ($c['current']) { $pick = $k; break; }
        }
        if ($pick === '') {
            foreach (array_keys($cands) as $a) {
                $last = true;
                foreach (array_keys($cands) as $b) {
                    if ($a !== $b && !$after($a, $b)) { $last = false; break; }
                }
                if ($last) { $pick = $a; break; }
            }
        }
        if ($pick === '') $pick = array_key_first($cands);
        $others = array_values(array_diff_key($cands, array($pick => true), $other_keys));
        usort($others, static function ($a, $b) {
            return $b['year'] <=> $a['year'] ?: $a['order'] <=> $b['order'];
        });
        return array(
            'name'   => $cands[$pick]['name'],
            'id'     => $cands[$pick]['id'],
            'past'   => !$cands[$pick]['current'],
            'others' => array_map(static function ($c) { return $c['name']; }, $others),
        );
    }
}

if (!function_exists('kop_facility_page_data')) {
    /**
     * Everything templates/facility-page.php prints for one facility, or
     * null when the row is missing. Reads facilities_v2 and the linked
     * tables; nothing here writes.
     */
    function kop_facility_page_data($facility_id) {
        global $wpdb;
        $facility_id = (int) $facility_id;
        // A related-category record (inc/related-facilities.php) is the same document in its own table.
        $related = kop_facility_is_related_id($facility_id) && function_exists('kop_related_page_info') ? kop_related_page_info($facility_id) : null;
        if (kop_facility_is_related_id($facility_id) && !$related) return null;
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT id, unique_name, name, state, city, country, status, updated_at, json_data FROM ' . ($related ? 'related_facilities' : 'facilities_v2') . ' WHERE id = %d',
            $facility_id
        ), ARRAY_A);
        if (!$row) return null;
        $doc = kop_v2_decode($row['json_data']);
        if ($doc === null) return null;
        // Submissions Review's preview of a waiting data suggestion (inc/suggestion-preview.php): the record as Approve would leave it.
        $preview = $GLOBALS['kop_facility_doc_override'][$facility_id] ?? null;
        if (is_array($preview)) {
            $doc = $preview;
            $row['name'] = (string) ($doc['identification']['name'] ?? $row['name']);
        }

        $index = kop_facility_pages_index();
        $entry = isset($index['ids'][$facility_id]) ? $index['ids'][$facility_id] : null;

        $ident = $doc['identification'];
        $loc = $doc['location'];
        $op = isset($doc['operatingPeriod']) && is_array($doc['operatingPeriod']) ? $doc['operatingPeriod'] : array();
        $fd = isset($doc['facilityDetails']) && is_array($doc['facilityDetails']) ? $doc['facilityDetails'] : array();

        $name = trim((string) $row['name']) ?: trim((string) ($ident['name'] ?? ''));
        $unique_name = (string) $row['unique_name'];
        $current_name = trim((string) ($ident['currentName'] ?? ''));
        if (strcasecmp($current_name, $name) === 0) $current_name = '';

        $state_code = strtoupper(trim((string) ($loc['state'] ?? '')));
        $state_name = ($state_code !== '' && function_exists('kop_state_canonical_name')) ? kop_state_canonical_name($state_code) : '';
        if (strlen($state_name) <= 2) $state_name = '';
        $country = trim((string) ($loc['country'] ?? ''));
        $city = trim((string) ($loc['city'] ?? ''));
        $place_bits = array();
        if ($city !== '') $place_bits[] = $city;
        if ($state_name !== '') {
            $place_bits[] = $state_name;
        } elseif ($country !== '' && strcasecmp($country, 'United States') !== 0) {
            $place_bits[] = $country;
        }
        $place = implode(', ', $place_bits);
        $hub_name = $state_name !== '' ? $state_name : (($country !== '' && strcasecmp($country, 'United States') !== 0) ? $country : '');
        // A related record is on no TTI place page: the trail goes to its category's list.
        $hub_url = $related ? '' : (function_exists('kop_v2_place_page_url') ? kop_v2_place_page_url($state_code ?: null, $country ?: null) : '');

        $status = trim((string) ($op['status'] ?? ''));
        if ($status === '' ) $status = 'Unknown';
        $start = $op['startYear'] ?? null;
        $end = $op['endYear'] ?? null;
        $start = ($start === null || $start === '') ? '' : (string) $start;
        $end = ($end === null || $end === '') ? '' : (string) $end;
        $years_text = trim((string) ($op['yearsOfOperation'] ?? ''));
        if ($start !== '' && $end !== '') {
            $operated = $start . ' to ' . $end;
        } elseif ($start !== '') {
            $operated = $status === 'Closed' ? 'Opened ' . $start : $start . ' to present';
        } elseif ($end !== '') {
            $operated = 'Closed ' . $end;
        } else {
            $operated = $years_text;
        }

        // ---- Operator and sibling programs --------------------------------
        $operator_name = trim((string) ($ident['currentOperator'] ?? ''));
        $operator_row = null;
        if (function_exists('kop_v2_operators_for_facilities')) {
            $ops = kop_v2_operators_for_facilities(array($facility_id));
            if (isset($ops[$facility_id])) $operator_row = $ops[$facility_id];
        }
        // No currentOperator and every company link is 'past': the page names the latest company it
        // knows of as the former operator (or as the operator, when the map says one runs it now).
        $operator_past = false;
        $operator_latest = null;
        if ($operator_name === '' && $operator_row) {
            $operator_name = trim((string) $operator_row['name']);
            if (($operator_row['relationship'] ?? '') === 'past') {
                $operator_past = true;
                $operator_latest = kop_facility_pages_latest_operator($facility_id, $ident);
            }
        }
        if ($operator_latest) {
            $operator_name = $operator_latest['name'];
            $operator_past = $operator_latest['past'];
            $operator_row = $operator_latest['id'] > 0 ? array('id' => $operator_latest['id'], 'name' => $operator_latest['name']) : null;
        }
        $siblings = array();
        if ($operator_row) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT f.id, f.name, f.city, f.state, f.country, f.status
                   FROM {$wpdb->prefix}kop_operator_facilities ofc
                   JOIN facilities_v2 f ON f.id = ofc.facility_id
                  WHERE ofc.operator_id = %d AND f.id <> %d
                  ORDER BY f.name
                  LIMIT 80",
                (int) $operator_row['id'], $facility_id
            ), ARRAY_A);
            foreach ((array) $rows as $r) {
                $s_state = ($r['state'] && function_exists('kop_state_canonical_name')) ? kop_state_canonical_name($r['state']) : '';
                $s_place = trim(($r['city'] ? $r['city'] . ', ' : '') . ($s_state ?: ($r['country'] && $r['country'] !== 'United States' ? $r['country'] : '')), ', ');
                $siblings[] = array(
                    'name'   => function_exists('kop_facility_shown_name') ? kop_facility_shown_name((int) $r['id'], (string) $r['name']) : (string) $r['name'],
                    'place'  => $s_place,
                    'status' => (string) $r['status'],
                    'url'    => kop_facility_page_url((int) $r['id']),
                );
            }
            // The company's records in the related categories, named as such.
            foreach (function_exists('kop_related_for_operators') ? kop_related_for_operators(array((int) $operator_row['id'])) : array() as $r) {
                if ($r['id'] === $facility_id) continue;
                $siblings[] = array(
                    'name'   => $r['name'],
                    'place'  => trim($r['label'] . ($r['place'] !== '' ? ' | ' . $r['place'] : '')),
                    'status' => $r['status'],
                    'url'    => $r['url'],
                );
            }
        }

        // ---- Addresses ------------------------------------------------------
        $addresses = array();
        $primary = kop_facility_pages_format_address($loc);
        if ($primary === '' && trim((string) ($loc['text'] ?? '')) !== '') $primary = trim((string) $loc['text']);
        if ($primary !== '') $addresses[] = $primary;
        foreach ((array) ($loc['additionalLocations'] ?? array()) as $alt) {
            if (!is_array($alt)) continue;
            $line = kop_facility_pages_format_address($alt);
            if ($line !== '' && !in_array(strtolower($line), array_map('strtolower', $addresses), true)) $addresses[] = $line;
        }
        $former = array();
        foreach ((array) ($loc['formerLocations'] ?? array()) as $fl) {
            if (!is_array($fl)) continue;
            $line = kop_facility_pages_format_address($fl);
            if ($line === '') {
                $fl_state = ($fl['state'] ?? '') && function_exists('kop_state_canonical_name') ? kop_state_canonical_name($fl['state']) : (string) ($fl['state'] ?? '');
                $line = trim(implode(', ', array_filter(array($fl['city'] ?? '', $fl_state, $fl['country'] ?? ''))));
            }
            $from = ($fl['fromYear'] ?? null) ? (string) $fl['fromYear'] : '';
            $to = ($fl['toYear'] ?? null) ? (string) $fl['toYear'] : '';
            $years = ($from !== '' && $to !== '') ? $from . ' to ' . $to : ($from !== '' ? 'from ' . $from : ($to !== '' ? 'until ' . $to : ''));
            if ($line !== '') $former[] = array('line' => $line, 'years' => $years);
        }

        // ---- Names ------------------------------------------------------------
        $lower_name = strtolower($name);
        $formerly = array();
        foreach (kop_facility_pages_text_items($ident['pastNames'] ?? null) as $n) {
            if (strtolower($n) !== $lower_name) $formerly[] = $n;
        }
        $aka = array();
        foreach (kop_facility_pages_text_items($ident['otherNames'] ?? null) as $n) {
            if (strtolower($n) !== $lower_name && !in_array($n, $formerly, true)) $aka[] = $n;
        }
        $formerly = array_values(array_unique($formerly));
        $aka = array_values(array_unique($aka));
        // The names the network map's rename lines join to this one, whether or not the page is cut by name
        // (inc/facility-eras.php): earlier ones join "Formerly", later ones are "Later called", each linked to its own page.
        $later = array();
        $name_urls = array();
        if (function_exists('kop_facility_eras_map_names')) {
            $have = array();
            foreach (array_merge(array($name, $current_name), $formerly, $aka) as $n) $have[kop_facility_pages_name_key($n)] = true;
            foreach (kop_facility_eras_map_names($facility_id) as $m) {
                $url = $m['facility_id'] ? kop_facility_page_url($m['facility_id']) : '';
                if ($url !== '') $name_urls[$m['name']] = $url;
                $k = kop_facility_pages_name_key($m['name']);
                if ($k === '' || isset($have[$k])) continue;
                $have[$k] = true;
                if ($m['relation'] === 'earlier') $formerly[] = $m['name'];
                else $later[] = $m['name'];
            }
        }

        // One name shows once: Formerly wins over Later called, which wins over Also known as; none repeats the page's own name.
        list($formerly, $later, $aka) = kop_facility_pages_dedupe_name_lists(array($name, $current_name), array($formerly, $later, $aka));
        // The name people know it by heads the page; the record's own name moves to a names line
        // (kop_facility_pages_popular_name_lists()). $name stays the record's name for matching below.
        list($shown_name, $shown_current, $shown_formerly, $shown_later, $shown_aka) = kop_facility_pages_popular_name_lists(
            function_exists('kop_facility_popular_name_clean') ? kop_facility_popular_name_clean($ident['popularName'] ?? '', array('name' => $name) + $ident) : '',
            $name, $current_name, $formerly, $later, $aka
        );

        // ---- Facts rail -------------------------------------------------------
        $facts = array();
        $add_fact = static function ($label, $value) use (&$facts) {
            if (is_array($value)) {
                $value = array_values(array_filter(array_map('strval', $value), 'strlen'));
                if (!$value) return;
            } else {
                $value = trim((string) $value);
                if ($value === '') return;
            }
            $facts[] = array('label' => $label, 'value' => $value);
        };
        $type = trim((string) ($fd['type'] ?? ''));
        $add_fact('Type', $type);
        if ($operated !== '') $add_fact('Operated', $operated);
        $ages = '';
        $age_min = $fd['ageRange']['min'] ?? null;
        $age_max = $fd['ageRange']['max'] ?? null;
        if ($age_min !== null && $age_min !== '' && $age_max !== null && $age_max !== '') {
            $ages = $age_min . ' to ' . $age_max;
        } elseif ($age_min !== null && $age_min !== '') {
            $ages = $age_min . ' and up';
        } elseif ($age_max !== null && $age_max !== '') {
            $ages = 'up to ' . $age_max;
        }
        $gender = trim((string) ($fd['gender'] ?? ''));
        $serves = trim(($gender !== '' ? $gender : '') . ($ages !== '' ? ($gender !== '' ? ', ages ' : 'Ages ') . $ages : ''), ', ');
        $add_fact('Serves', $serves);
        $add_fact('Capacity', isset($fd['capacity']) && $fd['capacity'] !== null && $fd['capacity'] !== '' ? (string) $fd['capacity'] : '');
        $add_fact('Current census', isset($fd['currentCensus']) && $fd['currentCensus'] !== null && $fd['currentCensus'] !== '' ? (string) $fd['currentCensus'] : '');
        if (isset($fd['isPrivatelyOwned']) && $fd['isPrivatelyOwned'] !== null) {
            $add_fact('Ownership', $fd['isPrivatelyOwned'] ? 'Privately owned' : 'Publicly operated');
        }
        // The state business filing: its legal name, trade names, and who is named on it.
        $legal_name = trim((string) ($ident['legalName'] ?? ''));
        $add_fact('Legal name', strcasecmp($legal_name, $name) === 0 ? '' : $legal_name);
        $add_fact('Doing business as', kop_facility_pages_text_items($ident['dbaNames'] ?? null));
        $registrants = array();
        foreach ((array) ($ident['registrants'] ?? array()) as $r) {
            $r_name = is_array($r) ? trim((string) ($r['name'] ?? '')) : trim((string) $r);
            $r_role = is_array($r) ? trim((string) ($r['role'] ?? '')) : '';
            if ($r_name !== '') $registrants[] = $r_role !== '' ? $r_name . ' (' . $r_role . ')' : $r_name;
        }
        $add_fact('Registrants', $registrants);
        // The latest company's others hold pastOperators too, latest first.
        $past_operators = $operator_latest ? $operator_latest['others'] : kop_facility_pages_text_items($ident['pastOperators'] ?? null);
        $add_fact($operator_past ? 'Former operator' : 'Operator', $operator_name);
        $add_fact('Owners', kop_facility_pages_text_items($ident['currentOwners'] ?? null));
        $add_fact('Other operators', kop_facility_pages_text_items($ident['otherOperators'] ?? null));
        $add_fact($operator_past ? 'Other past operators' : 'Past operators', $past_operators);
        // Linked investors, its companies' too (inc/investors.php), then free-text entries no link holds.
        $add_fact('Investors', function_exists('kop_inv_fact_items')
            ? kop_inv_fact_items('facility', array($facility_id), kop_facility_pages_text_items($ident['investors'] ?? null))
            : kop_facility_pages_text_items($ident['investors'] ?? null));
        $add_fact('Known referrers', kop_facility_pages_text_items($ident['knownReferrers'] ?? null));
        $accr = isset($doc['accreditations']) && is_array($doc['accreditations']) ? $doc['accreditations'] : array();
        $add_fact('Accreditation', kop_facility_pages_text_items($accr['current'] ?? null));
        $add_fact('Past accreditation', kop_facility_pages_text_items($accr['past'] ?? null));
        $add_fact('Memberships', kop_facility_pages_text_items($doc['memberships'] ?? null));
        $add_fact('Certifications', kop_facility_pages_text_items($doc['certifications'] ?? null));
        $add_fact('Licensing', kop_facility_pages_text_items($doc['licensing'] ?? null));

        // ---- Practices, staff, notes, links --------------------------------------
        $practices = array();
        foreach (array('ttiPractices' => 'Practices', 'treatmentTypes' => 'Treatment methods', 'philosophy' => 'Program philosophy', 'conditions' => 'Conditions treated') as $k => $label) {
            $items = kop_facility_pages_checklist_items($doc[$k] ?? null, $k);
            if ($items) $practices[] = array('label' => $label, 'items' => $items);
        }
        $incidents = kop_facility_pages_incidents(kop_facility_pages_checklist_items($doc['criticalIncidents'] ?? null, 'criticalIncidents'));
        $staff = kop_facility_pages_add_map_people(kop_facility_pages_staff_items($doc['staff'] ?? null, $facility_id), $facility_id);
        $notes = array_merge(kop_facility_pages_clean_notes($doc['notes'] ?? null), kop_facility_pages_clean_notes($op['notes'] ?? null));
        $fact_sources = kop_facility_pages_note_sources($notes);
        foreach ($fact_sources as $key => $list) {
            $fact_sources[$key] = array_values(array_filter($list, static function ($s) { return !kop_facility_pages_is_own_source($s); }));
            if (!$fact_sources[$key]) unset($fact_sources[$key]);
        }
        $field_notes = kop_facility_pages_field_notes($doc['fieldNotes'] ?? null);
        // Citations that are just us leave and the Woodbury wording goes from the text; the "source" link stays.
        $incidents = kop_facility_pages_tidy_citations($incidents);
        $field_notes = kop_facility_pages_tidy_citations($field_notes);
        foreach ($staff as $group => $people) $staff[$group] = kop_facility_pages_tidy_citations($people);
        $testimony = kop_facility_pages_testimony($doc['survivorTestimony'] ?? null);
        // What survivors and families wrote on the Fornits forum is testimony, not a finding of the record:
        // its leads and discussion links leave their sections and join the survivor testimony. Its incident lines
        // leave the record's incidents and are not shown at all: no dated timeline of forum posts (owner, 2026-11-17).
        foreach ($incidents as $i => $inc) {
            if (stripos((string) $inc['cite'], 'Fornits') === 0) unset($incidents[$i]);
        }
        $incidents = array_values($incidents);
        $forum_leads = array();
        foreach ($notes as $i => $note) {
            if (stripos($note, 'Fornits lead') === 0 || stripos($note, 'Reported closed on Fornits') === 0) {
                $forum_leads[] = $note;
                unset($notes[$i]);
            }
        }
        $notes = array_values($notes);
        $forum_links = array();
        $other_resource_links = array();
        if (is_array($doc['resourceLinks'] ?? null) && function_exists('kop_facility_resource_link_list')) {
            foreach (kop_facility_resource_link_list($doc['resourceLinks']) as $rl) {
                if (stripos((string) $rl['source'], 'Fornits') === 0) {
                    $forum_links[] = array('url' => $rl['url'], 'label' => $rl['label'] !== '' ? $rl['label'] : 'Forum thread');
                } else {
                    $other_resource_links[] = $rl;
                }
            }
        }
        $forum = ($forum_leads || $forum_links)
            ? array('leads' => $forum_leads, 'links' => $forum_links)
            : array();
        $profile_links = array();
        foreach ((array) ($doc['profileLinks'] ?? array()) as $link) {
            $url = '';
            $label = '';
            if (is_string($link)) {
                $url = trim($link);
            } elseif (is_array($link)) {
                foreach (array('url', 'href', 'link') as $k) {
                    if (!empty($link[$k]) && is_string($link[$k])) { $url = trim($link[$k]); break; }
                }
                foreach (array('displayText', 'label', 'title', 'name') as $k) {
                    if (!empty($link[$k]) && is_string($link[$k])) { $label = trim($link[$k]); break; }
                }
            }
            if ($url === '' || !preg_match('#^https?://#i', $url)) continue;
            if ($label === '') {
                $host = wp_parse_url($url, PHP_URL_HOST);
                $label = $host ? preg_replace('/^www\./', '', $host) : $url;
                if (stripos($url, 'web.archive.org') !== false) $label = 'Archived website (Wayback Machine)';
            }
            // The program's own site is shown as a snapshot, with the live
            // page offered second (kop_facility_pages_archive_link).
            $profile_links[] = kop_facility_pages_archive_link($url, $label);
        }
        $resources = kop_facility_pages_resources_held($doc['resources'] ?? null);
        $resource_links = kop_facility_pages_resource_links($other_resource_links);

        // ---- Linked records ----------------------------------------------------
        $name_keys = kop_facility_pages_doc_name_keys($doc, $unique_name);
        $news = kop_facility_pages_news($facility_id);
        $research = kop_facility_pages_research($facility_id);
        $lawsuits = kop_facility_pages_lawsuits($facility_id, $name_keys, $state_code);
        $memorials = kop_facility_pages_memorials($name_keys, $state_name);
        $wiki = kop_facility_pages_wiki($name, $unique_name, $current_name);
        $inspections = kop_facility_pages_inspections($name_keys, $state_code, $state_name, $facility_id);
        $documents = kop_facility_pages_documents($doc, $entry ? $entry['folder'] : 0, $entry && !empty($entry['own_folder']));
        $unsilenced = function_exists('kop_unsilenced_archive') ? kop_unsilenced_archive('f', $facility_id) : null;
        $survivor_sites = function_exists('kop_survivor_archives') ? kop_survivor_archives('f', $facility_id) : array();

        // ---- Homes of a program (inc/program-homes.php) ------------------------
        // A program record lists its homes and takes in their news, lawsuits
        // and serious findings; a home names its program and the other homes,
        // which then leave the "Same operator" list.
        $program_homes = null;
        $home_of = null;
        if (function_exists('kop_program_homes_homes_of') && kop_program_homes_homes_of($facility_id)) {
            $own_findings = array();
            foreach ((array) ($inspections['violations'] ?? array()) as $v) $own_findings[] = (int) $v['id'];
            $program_homes = kop_program_homes_rollup($facility_id, $state_code, array(
                'news'       => array_map(static function ($n) { return (int) $n['id']; }, $news),
                'lawsuits'   => array_map(static function ($l) { return (int) $l['id']; }, $lawsuits),
                'violations' => $own_findings,
            ));
            $news = array_merge($news, $program_homes['news']);
            usort($news, static function ($a, $b) { return strcmp((string) $b['date'], (string) $a['date']) ?: $b['id'] - $a['id']; });
            $lawsuits = array_merge($lawsuits, $program_homes['lawsuits']);
        } elseif (function_exists('kop_program_homes_for_home')) {
            $home_of = kop_program_homes_for_home($facility_id);
        }
        if ($program_homes || $home_of) {
            $family = array();
            foreach (($program_homes ? $program_homes['homes'] : $home_of['others']) as $h) $family[(string) $h['url']] = true;
            if ($home_of) $family[(string) $home_of['program']['url']] = true;
            $siblings = array_values(array_filter($siblings, static function ($s) use ($family) {
                return $s['url'] === '' || !isset($family[(string) $s['url']]);
            }));
        }

        // ---- Separate programs on one campus (inc/campus-programs.php) ----------
        // Listed on their own, so they leave the "Same operator" list too.
        $campus = function_exists('kop_campus_for_page') ? kop_campus_for_page($facility_id) : null;
        if ($campus) {
            $on_campus = array();
            foreach ($campus['others'] as $c) $on_campus[(string) $c['url']] = true;
            $siblings = array_values(array_filter($siblings, static function ($s) use ($on_campus) {
                return $s['url'] === '' || !isset($on_campus[(string) $s['url']]);
            }));
        }

        // ---- Copy ----------------------------------------------------------------
        $summary = kop_facility_pages_summary_sentence($shown_name, $type, $place, $operator_name, $status, $start, $end, $years_text, $operator_past);
        if ($related) $summary = trim($summary . ' It is not a troubled teen program; it is listed under ' . $related['label'] . '.');
        $seo_title = $shown_name . ($place !== '' ? ' (' . $place . ')' : '') . ' | Kids Over Profits';
        $seo_description = $summary;
        // A merged profile post's content is printed on the page; its excerpt is the description it had.
        $profile_post = $entry ? (int) ($entry['profile_post'] ?? 0) : 0;
        $profile = $profile_post > 0 && function_exists('get_post') ? get_post($profile_post) : null;
        if ($profile && trim((string) $profile->post_excerpt) !== '') {
            $seo_description = trim((string) $profile->post_excerpt);
        }
        if (mb_strlen($seo_description) > 155) {
            $seo_description = rtrim(mb_substr($seo_description, 0, 152), " ,;:") . '...';
        }

        $slug = $related ? $related['slug'] : ($entry ? $entry['slug'] : kop_facility_page_slug_candidate($name, $state_code, $country));
        $updated = (string) $row['updated_at'];

        // ---- One section per name of a renamed program (inc/facility-eras.php) ----
        // A merged profile post writes its own sections, so its page stays whole.
        $eras = null;
        if (!$profile && function_exists('kop_facility_eras_build')) {
            $violations = (array) ($inspections['violations'] ?? array());
            if (!empty($program_homes['violations'])) $violations = array_merge($violations, $program_homes['violations']);
            $eras = kop_facility_eras_build($facility_id, array(
                'memorials' => $memorials, 'violations' => $violations, 'lawsuits' => $lawsuits,
                'incidents' => $incidents, 'news' => $news, 'staff' => $staff,
            ), $doc);
        }
        // A merged renamed program's earlier names carry their own years ("Copper Canyon Academy, 1998 to 2014").
        $formerly_years = array();
        if (function_exists('kop_facility_eras_former_years')) {
            $by_name = kop_facility_eras_former_years($doc);
            foreach ($shown_formerly as $n) {
                if (isset($by_name[strtolower($n)])) $formerly_years[$n] = $by_name[strtolower($n)];
            }
        }
        // A name set by hand to the company that ran it (inc/name-eras.php): "Three Springs Inc., 1998 to 2008".
        if (function_exists('kop_name_eras_for')) {
            $set = kop_name_eras_for($facility_id);
            foreach ($shown_formerly as $n) {
                $e = $set[kop_name_eras_key($n)] ?? null;
                if ($e && ($label = kop_name_eras_label($e)) !== '') $formerly_years[$n] = $label;
            }
        }

        return array(
            'id'            => $facility_id,
            'slug'          => $slug,
            'url'           => $related ? kop_related_url($facility_id) : kop_facility_pages_url_for_slug($slug),
            // {category, label, one, url} for a related-category record, else null.
            'related'       => $related,
            // The name it is shown under (its popular name, else the record's name); record_name is the record's own.
            'name'          => $shown_name,
            'record_name'   => $name,
            'unique_name'   => $unique_name,
            'current_name'  => $shown_current,
            'formerly'      => $shown_formerly,
            'formerly_years' => $formerly_years,
            'later'         => $shown_later,
            'name_urls'     => $name_urls,
            'aka'           => $shown_aka,
            'status'        => $status,
            'status_class'  => sanitize_html_class(strtolower($status)),
            'end_year'      => $end,
            'place'         => $place,
            'city'          => $city,
            'state_code'    => $state_code,
            'state_name'    => $state_name,
            'country'       => $country,
            'hub_name'      => $hub_name,
            'hub_url'       => $hub_url,
            'operator'      => array(
                'name' => $operator_name,
                'url'  => kop_facility_pages_operator_url($operator_row, $operator_name),
                // It ran the program before; nobody is on file as running it now.
                'past' => $operator_past,
            ),
            'siblings'      => $siblings,
            'program_homes' => $program_homes,
            // A company converted into this program: its written history (inc/program-homes-convert.php).
            'program_history' => function_exists('kop_phc_program_history') ? kop_phc_program_history($facility_id) : null,
            'home_of'       => $home_of,
            'campus'        => $campus,
            'addresses'     => $addresses,
            'former_locations' => $former,
            'operated'      => $operated,
            'summary'       => $summary,
            'facts'         => $facts,
            'fact_sources'  => $fact_sources,
            'practices'     => $practices,
            'incidents'     => $incidents,
            'staff'         => $staff,
            'notes'         => $notes,
            // The notes as paragraphs with their sources (inc/profile-notes.php), printed as the page's "About".
            // A citation the staff or incident lists give with its address lends it to the same citation there.
            // An approved write-up (inc/record-writeups.php) takes its place, with the notes added since under it.
            'about'         => (static function () use ($facility_id, $notes, $staff, $incidents, $status, $operator_name, $operator_past) {
                if (!function_exists('kop_pnotes_build')) return null;
                $known = array();
                foreach (array_merge($incidents, ...array_values($staff ?: array(array()))) as $it) {
                    if (is_array($it) && ($it['cite'] ?? '') !== '' && ($it['url'] ?? '') !== '' && !isset($known[$it['cite']])) $known[$it['cite']] = $it['url'];
                }
                // An open program's current company: its "Operator: X" note reads "It is run by X".
                $current = (strtolower((string) $status) === 'open' && !$operator_past && (string) $operator_name !== '') ? array((string) $operator_name) : array();
                $build = static function (array $lines) use ($known, $current) { return kop_pnotes_build($lines, array('known' => $known, 'current' => $current)); };
                $about = $build($notes);
                return function_exists('kop_wu_page_about') ? kop_wu_page_about($facility_id, $notes, $about, $build) : $about;
            })(),
            'field_notes'   => $field_notes,
            'testimony'     => $testimony,
            'forum'         => $forum,
            'videos'        => kop_facility_pages_videos($doc),
            'profile_links' => $profile_links,
            'resources'     => $resources,
            'resource_links' => $resource_links,
            'federal_funding' => kop_facility_pages_federal_funding($doc['federalFunding'] ?? null),
            'news'          => $news,
            'lawsuits'      => $lawsuits,
            'memorials'     => $memorials,
            'eras'          => $eras,
            'wiki'          => $wiki,
            'inspections'   => $inspections,
            'documents'     => $documents,
            'research'      => $research,
            'unsilenced'    => $unsilenced,
            'survivor_sites' => $survivor_sites,
            'network'       => kop_facility_pages_network($facility_id, array_merge(array($operator_name),
                kop_facility_pages_text_items($ident['currentOwners'] ?? null), kop_facility_pages_text_items($ident['otherOperators'] ?? null),
                kop_facility_pages_text_items($ident['pastOperators'] ?? null), kop_facility_pages_text_items($ident['investors'] ?? null))),
            'updated_at'    => $updated,
            'updated_label' => $updated !== '' ? date_i18n(get_option('date_format') ?: 'F j, Y', strtotime($updated) ?: time()) : '',
            'index_url'     => kop_facility_pages_location_search_url($name),
            'lawsuits_url'  => kop_facility_pages_page_url_by_template('page-lawsuits.php', '/lawsuits/'),
            'memorial_url'  => kop_facility_pages_page_url_by_template('page-memorial.php', '/memorial/'),
            'news_url'      => kop_facility_pages_page_url_by_template('page-news-feed.php', '/news/'),
            'wiki_url'      => add_query_arg('search', rawurlencode($name), kop_facility_pages_page_url_by_template('page-wiki-feed.php', '/wiki-feed/')),
            'submit_url'    => add_query_arg('find', rawurlencode($name), home_url('/tti-data-submission/')),
            'seo_title'     => $seo_title,
            'seo_description' => $seo_description,
            'profile_post'  => $profile ? $profile_post : 0,
            'doc'           => $doc,
        );
    }
}

if (!function_exists('kop_facility_pages_research')) {
    /**
     * Research & Reports documents tagged with this facility, newest first.
     * An editor sets the tag on the card at /researchreports/, which stores one
     * kop_research_facilities meta row per facility (inc/research-library.php),
     * so this is a plain meta query.
     */
    function kop_facility_pages_research($facility_id) {
        $facility_id = (int) $facility_id;
        if ($facility_id <= 0 || !defined('KOP_RESEARCH_FACILITY_META')) {
            return array();
        }
        return kop_facility_pages_research_tagged(KOP_RESEARCH_FACILITY_META, array($facility_id), $facility_id);
    }
}

if (!function_exists('kop_facility_pages_research_tagged')) {
    /**
     * Research documents carrying any of $ids under the tag meta $meta_key
     * (a facility's, or a parent company's: kop_operator_pages_research).
     * $cite_id picks the "named on p. N" entry from the seeded page cites,
     * which exist for facilities only; 0 skips them.
     */
    function kop_facility_pages_research_tagged($meta_key, array $ids, $cite_id = 0) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return array();
        }
        $facility_id = (int) $cite_id;

        $attachments = get_posts(array(
            'post_type'        => 'attachment',
            'post_status'      => 'inherit',
            'posts_per_page'   => 20,
            'orderby'          => 'date',
            'order'            => 'DESC',
            'suppress_filters' => false,
            'meta_query'       => array(
                array(
                    'key'     => $meta_key,
                    'value'   => $ids,
                    'compare' => 'IN',
                ),
            ),
        ));

        $library_url = kop_facility_pages_research_library_url();
        $out = array();
        foreach ((array) $attachments as $attachment) {
            $out[] = kop_facility_pages_research_item($attachment, $facility_id, $library_url);
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_research_library_url')) {
    /** The Research & Reports hub, where every tagged document is listed. */
    function kop_facility_pages_research_library_url() {
        $library_url = kop_facility_pages_page_url_by_template('page-hub.php', '/researchreports/');
        if (defined('KOP_RESEARCH_SLUG')) {
            $page = get_page_by_path(KOP_RESEARCH_SLUG);
            if ($page) $library_url = (string) get_permalink($page);
        }
        return $library_url;
    }
}

if (!function_exists('kop_facility_pages_research_item')) {
    /**
     * One tagged research document as {title, url, byline, why, pages,
     * library}. Shared by the facility and operator pages and the program
     * index feed (kop_attach_research_to_projects). $facility_id picks the
     * seeded page cite; 0 skips it.
     */
    function kop_facility_pages_research_item($attachment, $facility_id, $library_url) {
        $facility_id = (int) $facility_id;
        $url = (string) wp_get_attachment_url($attachment->ID);
        $why = trim((string) get_post_meta($attachment->ID, 'kop_research_relevance_note', true));
        // Where in the document this facility is named, from
        // seeds/research-facility-tags.json: {id: {pages, pdf_page}}.
        $cites = get_post_meta($attachment->ID, 'kop_research_facility_pages', true);
        $cite = is_array($cites) && isset($cites[$facility_id]) && is_array($cites[$facility_id]) ? $cites[$facility_id] : array();
        $pages = trim((string) ($cite['pages'] ?? ''));
        if ($url !== '' && !empty($cite['pdf_page'])) $url .= '#page=' . (int) $cite['pdf_page'];
        // The research library's own title and byline for the card, unless
        // an editor has since edited it (inc/research-library.php).
        $title = (string) $attachment->post_title;
        $byline = trim(preg_replace('/^by\s+/i', '', (string) $attachment->post_excerpt));
        if (function_exists('kop_research_library_overrides')) {
            $overrides = kop_research_library_overrides();
            $base = strtolower(pathinfo(basename((string) get_post_meta($attachment->ID, '_wp_attached_file', true)), PATHINFO_FILENAME));
            $override = $overrides['id:' . $attachment->ID] ?? ($overrides[$base] ?? array());
            $edited = defined('KOP_RESEARCH_EDITED_META') && (string) get_post_meta($attachment->ID, KOP_RESEARCH_EDITED_META, true) !== '';
            if (!$edited && isset($override['title'])) $title = (string) $override['title'];
            if (isset($override['byline'])) $byline = (string) $override['byline'];
        }
        return array(
            'id'      => (int) $attachment->ID,
            'title'   => $title,
            'url'     => $url !== '' ? $url : $library_url,
            'byline'  => $byline,
            'why'     => $why,
            'pages'   => $pages === '' ? '' : (preg_match('/[,\-]/', $pages) ? 'pp. ' : 'p. ') . $pages,
            'library' => $library_url,
        );
    }
}

if (!function_exists('kop_facility_pages_news_passing_sql')) {
    /** "l.passing" when news_facility_links has the column (inc/news-passing.php), else "0". */
    function kop_facility_pages_news_passing_sql() {
        global $wpdb;
        static $has = null;
        if ($has === null) {
            $has = kop_facility_pages_table_exists('news_facility_links')
                && (bool) $wpdb->get_var("SHOW COLUMNS FROM news_facility_links LIKE 'passing'");
        }
        return $has ? 'l.passing' : '0';
    }
}

if (!function_exists('kop_facility_pages_news')) {
    /** Published articles linked to the facility by id, newest first. */
    function kop_facility_pages_news($facility_id) {
        global $wpdb;
        if (!kop_facility_pages_table_exists('news_facility_links') || !kop_facility_pages_table_exists('news_submissions')) return array();
        $passing_sql = kop_facility_pages_news_passing_sql();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT n.id, n.article_title, n.alternate_title, n.publication_name, n.publication_date, n.article_url, n.archive_url, n.article_type, n.summary, n.tags, l.link_type, {$passing_sql} AS passing
               FROM news_facility_links l
               JOIN news_submissions n ON n.id = l.news_id
              WHERE l.facility_id = %d AND n.status IN ('approved','published')
              ORDER BY n.publication_date DESC, n.id DESC",
            (int) $facility_id
        ), ARRAY_A);
        require_once get_stylesheet_directory() . '/api/news-tags.php';
        require_once get_stylesheet_directory() . '/api/lib-news-archive.php';
        $out = array();
        foreach ((array) $rows as $r) {
            // The title links the real article; 'archive' is the archived copy printed beside it.
            $links = kop_news_links((string) $r['article_url'], (string) ($r['archive_url'] ?? ''));
            $out[] = array(
                'id'        => (int) $r['id'],
                'title'     => trim((string) ($r['alternate_title'] ?: $r['article_title'])),
                'outlet'    => trim((string) $r['publication_name']),
                'date'      => (string) $r['publication_date'],
                'date_label' => $r['publication_date'] ? kop_facility_pages_date_label($r['publication_date']) : '',
                'url'       => $links['original'] !== '' ? $links['original'] : ($links['archive'] !== '' ? $links['archive'] : (string) $r['article_url']),
                'archive'   => $links['original'] !== '' ? $links['archive'] : '',
                'type'      => trim((string) $r['article_type']),
                'summary'   => trim((string) $r['summary']),
                'link_type' => (string) $r['link_type'],
                // Celebrity or Viral tag: listed apart, collapsed (kop_news_is_aside()).
                'aside'     => kop_news_is_aside((string) $r['tags']),
                // Names the program only in passing (inc/news-passing.php): listed apart, folded; not on the timeline.
                'passing'   => !empty($r['passing']),
                'image'     => function_exists('kop_news_image') ? kop_news_image((int) $r['id'], (string) $r['article_url']) : null,
            );
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_lawsuits')) {
    /**
     * Published cases linked by id or naming the facility, newest first. A name match is left out when the
     * mention names another state ("Lakeside Academy (Kalamazoo, Michigan)") or the case is linked by id to
     * another record of the same name (two programs called Lakeside Academy: the link says which one).
     */
    function kop_facility_pages_lawsuits($facility_id, array $name_keys, $state_code = '') {
        global $wpdb;
        if (!kop_facility_pages_table_exists('lawsuits')) return array();
        $rows = $wpdb->get_results(
            "SELECT id, case_name, case_number, court, jurisdiction, filing_date, status, outcome, settlement_amount, summary, facilities_mentioned
               FROM lawsuits WHERE publication_status IN ('approved','published')
              ORDER BY filing_date DESC, id DESC",
            ARRAY_A
        );
        if (!$rows) return array();
        $linked = array();
        if (kop_facility_pages_table_exists('lawsuit_facility_links')) {
            $links = $wpdb->get_results($wpdb->prepare('SELECT lawsuit_id, link_type FROM lawsuit_facility_links WHERE facility_id = %d', (int) $facility_id), ARRAY_A);
            foreach ((array) $links as $l) $linked[(int) $l['lawsuit_id']] = (string) $l['link_type'];
        }
        // Cases tied by id to another record carrying one of this record's names.
        $taken = array();
        if ($name_keys && kop_facility_pages_table_exists('lawsuit_facility_links') && kop_facility_pages_table_exists('facilities_v2')) {
            $others = $wpdb->get_results($wpdb->prepare(
                'SELECT lf.lawsuit_id, f.name FROM lawsuit_facility_links lf JOIN facilities_v2 f ON f.id = lf.facility_id WHERE lf.facility_id <> %d',
                (int) $facility_id
            ), ARRAY_A);
            $own = array_flip($name_keys);
            foreach ((array) $others as $o) {
                if (isset($own[kop_facility_pages_name_key($o['name'])])) $taken[(int) $o['lawsuit_id']] = true;
            }
        }
        $out = array();
        foreach ($rows as $r) {
            $lid = (int) $r['id'];
            $link_type = isset($linked[$lid]) ? $linked[$lid] : '';
            if ($link_type === '' && !isset($taken[$lid])) {
                foreach (kop_facility_pages_mentioned_names($r['facilities_mentioned']) as $n) {
                    if (kop_facility_pages_place_elsewhere($n, $state_code)) continue;
                    $rk = kop_facility_pages_name_key($n);
                    foreach ($name_keys as $fk) {
                        if (kop_facility_pages_key_matches($fk, $rk)) { $link_type = 'mentioned'; break 2; }
                    }
                }
            }
            if ($link_type === '') continue;
            $year = $r['filing_date'] ? substr((string) $r['filing_date'], 0, 4) : '';
            $out[] = array(
                'id'         => $lid,
                'case_name'  => trim((string) $r['case_name']),
                'case_number' => trim((string) $r['case_number']),
                'court'      => trim((string) $r['court']),
                'year'       => $year,
                'status'     => kop_lawsuit_status_label($r['status']),   // KOP Tools > Dropdown Lists
                'outcome'    => trim((string) $r['outcome']),
                'summary'    => trim((string) $r['summary']),
                'link_type'  => $link_type,
            );
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_memorials')) {
    /** Published memorial entries whose program names this facility. */
    function kop_facility_pages_memorials(array $name_keys, $state_name) {
        global $wpdb;
        if (!kop_facility_pages_table_exists('memorial_victims') || !$name_keys) return array();
        $rows = $wpdb->get_results(
            "SELECT id, name, age, program, date_of_death, date_precision, cause_of_death, cause_category, location, source_name, source_url, kop_url
               FROM memorial_victims WHERE publication_status = 'published'
              ORDER BY date_of_death DESC, id DESC",
            ARRAY_A
        );
        $out = array();
        $seen = array();
        foreach ((array) $rows as $r) {
            $rk = kop_facility_pages_name_key($r['program']);
            if ($rk === '') continue;
            $hit = false;
            foreach ($name_keys as $fk) {
                $exact = ($fk === $rk);
                if (!$exact && !kop_facility_pages_key_matches($fk, $rk)) continue;
                if (!$exact && $state_name !== '' && trim((string) $r['location']) !== '') {
                    $loc = function_exists('kop_state_canonical_name') ? kop_state_canonical_name($r['location']) : $r['location'];
                    if (strcasecmp($loc, $state_name) !== 0) continue;
                }
                // The same name in another state is another program (Lakeside Academy, MI and MN).
                if ($exact && (kop_facility_pages_place_elsewhere($r['location'], $state_name, false)
                        || kop_facility_pages_place_elsewhere($r['program'], $state_name))) continue;
                $hit = true;
                break;
            }
            if (!$hit || isset($seen[(int) $r['id']])) continue;
            $seen[(int) $r['id']] = true;
            $date = trim((string) $r['date_of_death']);
            $precision = trim((string) $r['date_precision']);
            $date_label = '';
            if ($date !== '') {
                $ts = strtotime($date);
                if ($precision === 'year') $date_label = $ts ? date('Y', $ts) : substr($date, 0, 4);
                elseif ($precision === 'month') $date_label = $ts ? date('F Y', $ts) : $date;
                else $date_label = $ts ? date('F j, Y', $ts) : $date;
            }
            $out[] = array(
                'id'         => (int) $r['id'],
                'name'       => trim((string) $r['name']),
                'age'        => ($r['age'] === null || $r['age'] === '') ? '' : (string) (int) $r['age'],
                'program'    => trim((string) $r['program']),
                'date'       => $date,
                'date_label' => $date_label,
                'cause'      => trim((string) $r['cause_of_death']),
                'category'   => trim((string) $r['cause_category']),
                'source_name' => trim((string) $r['source_name']),
                'source_url' => trim((string) $r['source_url']),
                'kop_url'    => trim((string) $r['kop_url']),
            );
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_wiki')) {
    /** Approved wiki entries filed under this facility: linked to it, or unlinked with one of its names as title. */
    function kop_facility_pages_wiki($name, $unique_name, $current_name) {
        global $wpdb;
        if (!kop_facility_pages_table_exists('wiki_submissions')) return array();
        $names = array_values(array_unique(array_filter(array_map('trim', array((string) $name, (string) $unique_name, (string) $current_name)), 'strlen')));
        if (!$names) return array();
        $placeholders = implode(',', array_fill(0, count($names), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, program_name, city_state, organization, program_type, years_active, updated_at
               FROM wiki_submissions
              WHERE status IN ('approved','published')
                AND (facility_unique_name IN ($placeholders)
                     OR (COALESCE(facility_unique_name, '') = '' AND program_name IN ($placeholders)))
              ORDER BY updated_at DESC, id DESC",
            array_merge($names, $names)
        ), ARRAY_A);
        $out = array();
        foreach ((array) $rows as $r) {
            $out[] = array(
                'id'      => (int) $r['id'],
                'title'   => trim((string) $r['program_name']),
                'place'   => trim((string) $r['city_state']),
                'organization' => trim((string) $r['organization']),
                'type'    => trim((string) $r['program_type']),
                'years'   => trim((string) $r['years_active']),
            );
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_inspections')) {
    /**
     * Licensing record and inspection reports from the state scrapes:
     * {summary: {...}, reports: [...], total, page_url} or null. Rows are
     * matched by name key within the facility's state (any state when the
     * record has none), plus the rows an admin linked to the record at KOP
     * Tools > Inspection Links (inc/inspection-links.php).
     */
    function kop_facility_pages_inspections(array $name_keys, $state_code, $state_name, $facility_id = 0) {
        global $wpdb;
        $linked_ids = ($facility_id && function_exists('kop_inspection_links_for')) ? kop_inspection_links_for($facility_id) : array();
        if (!kop_facility_pages_table_exists('inspection_facilities') || (!$name_keys && !$linked_ids)) return null;
        $where = '';
        $params = array();
        if ($state_code !== '') {
            $where = 'WHERE state = %s';
            $params[] = $state_code;
        }
        $sql = "SELECT id, state, facility_name, full_address, phone, program_category, program_name, executive_director, bed_capacity, license_exp_date, relicense_visit_date, action FROM inspection_facilities {$where}";
        $rows = $params ? $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);
        $matched = array();
        foreach ((array) $rows as $r) {
            $fname = trim((string) $r['facility_name']);
            if ($fname === '' || (function_exists('kop_facility_name_looks_junky') && kop_facility_name_looks_junky($fname))) continue;
            $rk = kop_facility_pages_name_key($fname);
            if ($rk === '') continue;
            foreach ($name_keys as $fk) {
                if ($fk === $rk || kop_facility_pages_key_matches($fk, $rk)) { $matched[(int) $r['id']] = $r; break; }
            }
        }
        if ($linked_ids) {
            $placeholders = implode(',', array_fill(0, count($linked_ids), '%d'));
            $linked = $wpdb->get_results($wpdb->prepare(
                "SELECT id, state, facility_name, full_address, phone, program_category, program_name, executive_director, bed_capacity, license_exp_date, relicense_visit_date, action FROM inspection_facilities WHERE id IN ($placeholders)",
                $linked_ids
            ), ARRAY_A);
            foreach ((array) $linked as $r) $matched[(int) $r['id']] = $r;
        }
        if (!$matched) return null;

        $abbrev_to_name = function_exists('kop_state_abbrev_to_name') ? kop_state_abbrev_to_name() : array();
        $page_map = function_exists('kop_state_inspection_page_map') ? kop_state_inspection_page_map() : array();
        $summary = array(
            'licensed_names' => array(), 'addresses' => array(), 'phone' => '', 'program_category' => '',
            'licensed_program_name' => '', 'executive_director' => '', 'bed_capacity' => '',
            'license_expiration' => '', 'relicense_visit_date' => '', 'licensing_action' => '', 'states' => array(),
        );
        $page_urls = array();
        foreach ($matched as $r) {
            $abbrev = strtoupper(trim((string) $r['state']));
            $sname = $abbrev_to_name[$abbrev] ?? $abbrev;
            if ($sname !== '' && !in_array($sname, $summary['states'], true)) $summary['states'][] = $sname;
            if (isset($page_map[$sname])) $page_urls[home_url('/' . $page_map[$sname] . '/')] = $sname;
            $fname = trim((string) $r['facility_name']);
            if ($fname !== '' && !in_array($fname, $summary['licensed_names'], true)) $summary['licensed_names'][] = $fname;
            $addr = trim((string) $r['full_address']);
            if ($addr !== '' && !in_array($addr, $summary['addresses'], true)) $summary['addresses'][] = $addr;
            $licensed = trim((string) $r['program_name']);
            if (strcasecmp($licensed, $fname) === 0 || ctype_digit($licensed)) $licensed = '';
            $fields = array(
                'phone' => trim((string) $r['phone']), 'program_category' => trim((string) $r['program_category']),
                'licensed_program_name' => $licensed, 'executive_director' => trim((string) $r['executive_director']),
                'bed_capacity' => trim((string) $r['bed_capacity']), 'license_expiration' => trim((string) $r['license_exp_date']),
                'relicense_visit_date' => trim((string) $r['relicense_visit_date']), 'licensing_action' => trim((string) $r['action']),
            );
            foreach ($fields as $k => $v) {
                if ($summary[$k] === '' && $v !== '') $summary[$k] = $v;
            }
        }

        $reports = array();
        $total = 0;
        if (kop_facility_pages_table_exists('inspection_reports')) {
            $ids = array_keys($matched);
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, facility_id, report_id, report_date, report_url, summary, content_length FROM inspection_reports WHERE facility_id IN ($placeholders)",
                $ids
            ), ARRAY_A);
            $total = count((array) $rows);
            foreach ((array) $rows as $r) {
                $url = trim((string) $r['report_url']);
                // California's CCL site has been offline since October 2026 (kop_ih_source_url()).
                if (stripos($url, 'ccld.dss.ca.gov') !== false) $url = '';
                $reports[] = array(
                    'id'         => (int) $r['id'],
                    'facility_id' => (int) $r['facility_id'],
                    'ts'         => kop_facility_pages_parse_date($r['report_date']),
                    'date'       => trim((string) $r['report_date']),
                    'date_label' => kop_facility_pages_date_label($r['report_date']),
                    'url'        => $url,
                    'summary'    => trim((string) $r['summary']),
                    'report_id'  => trim((string) $r['report_id']),
                    'licensed_as' => trim((string) ($matched[(int) $r['facility_id']]['facility_name'] ?? '')),
                );
            }
            usort($reports, static function ($a, $b) {
                if ($a['ts'] !== $b['ts']) return $b['ts'] <=> $a['ts'];
                return $b['id'] <=> $a['id'];
            });
            // Every report is listed (owner, 2026-12-26); before that only the newest 25 were.
            $reports = kop_facility_pages_report_findings($reports, $matched);
        }

        return array(
            'summary'    => $summary,
            'reports'    => $reports,
            'total'      => $total,
            'violations' => kop_facility_pages_violations(array_keys($matched)),
            'page_urls'  => $page_urls,
            'page_url'   => $page_urls ? array_key_first($page_urls) : '',
        );
    }
}

if (!defined('KOP_FACILITY_PAGES_FINDINGS_MAX')) {
    /** The newest reports whose findings are printed; the page folds the older ones. */
    define('KOP_FACILITY_PAGES_FINDINGS_MAX', 100);
}

if (!function_exists('kop_facility_pages_report_findings')) {
    /**
     * What each listed report found, in the state's own words: the
     * deficiencies, citations, allegations and non-compliances that the
     * serious-findings scanner reads (kop_ih_extract() in
     * inc/inspection-highlights.php, for the states it supports). Every
     * finding is listed, not only the serious ones an admin approved; those
     * still lead the page under "Serious findings". Adds 'findings' [{text,
     * standard, label}] to each report; reports from other states get none
     * and keep their "Open report" link. A Utah report has no address of its
     * own, so it also gets 'links' [{label, url}] to the checklist PDFs its
     * text names, and the first of them as its 'url' (what the app opens);
     * its findings are kop_facility_pages_ut_findings(), whole, and 'clean'
     * says the state recorded none.
     *
     * Findings are read for the newest KOP_FACILITY_PAGES_FINDINGS_MAX reports
     * only (an Arkansas hospital has 850, 6 MB of text); older ones keep their
     * date, kind and link. The text is read 50 reports at a time.
     */
    function kop_facility_pages_report_findings(array $reports, array $matched) {
        global $wpdb;
        if (!$reports || !function_exists('kop_ih_extract') || !function_exists('kop_ih_supported_states')) return $reports;
        $supported = kop_ih_supported_states();
        $read = array();   // position in $reports => report row id
        foreach ($reports as $i => $r) {
            $reports[$i]['findings'] = array();
            $state = strtoupper(trim((string) ($matched[$r['facility_id']]['state'] ?? '')));
            // Utah's links are in the text too, so its reports are all read.
            if ($state === 'UT' || ($i < KOP_FACILITY_PAGES_FINDINGS_MAX && in_array($state, $supported, true))) $read[$i] = (int) $r['id'];
        }
        foreach (array_chunk($read, 50, true) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
            $suppress = $wpdb->suppress_errors(true);
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, facility_id, report_id, report_date, categories_json, raw_content FROM inspection_reports WHERE id IN ($placeholders)",
                array_values($chunk)
            ), ARRAY_A);
            $wpdb->suppress_errors($suppress);
            $by_id = array();
            foreach ((array) $rows as $row) $by_id[(int) $row['id']] = $row;
            foreach ($chunk as $i => $id) {
                if (!isset($by_id[$id])) continue;
                $state = strtoupper(trim((string) ($matched[$reports[$i]['facility_id']]['state'] ?? '')));
                if ($state === 'UT') {
                    $reports[$i] = kop_facility_pages_ut_report($reports[$i], $by_id[$id], $matched[$reports[$i]['facility_id']]['program_name'] ?? '');
                } else {
                    $reports[$i]['findings'] = kop_facility_pages_findings_of($state, $by_id[$id]);
                }
            }
        }
        return $reports;
    }
}

if (!function_exists('kop_facility_pages_findings_of')) {
    /** One report's findings as the serious-findings scanner reads them, each cut at about 1,500 characters. */
    function kop_facility_pages_findings_of($state, array $row) {
        $out = array();
        $seen = array();
        foreach ((array) kop_ih_extract($state, $row) as $f) {
            $text = trim(strip_tags(preg_replace('#<br\s*/?>#i', "\n", (string) ($f['text'] ?? ''))));
            if ($text === '') continue;
            $key = md5(mb_strtolower(preg_replace('/\s+/u', ' ', $text)));
            if (isset($seen[$key])) continue; // scrapers sometimes store one finding twice
            $seen[$key] = true;
            if (mb_strlen($text) > 1500) {
                $cut = mb_substr($text, 0, 1500);
                $space = mb_strrpos($cut, ' ');
                $text = rtrim($space > 1200 ? mb_substr($cut, 0, $space) : $cut, ' ,;:') . ' ...';
            }
            $out[] = array(
                'text'     => $text,
                'standard' => trim((string) ($f['standard'] ?? '')),
                'label'    => trim((string) ($f['state_label'] ?? '')),
            );
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_ut_report')) {
    /** A Utah report with its checklist and KOP-made PDF links, its findings and whether the state recorded none. */
    function kop_facility_pages_ut_report(array $report, array $row, $state_id = '') {
        if ($report['url'] === '' && function_exists('kop_ih_ut_checklist_links')) {
            $links = kop_ih_ut_checklist_links($row['raw_content']);
            // The state has no document for an investigation or a visit with no checklist: KOP's own PDF of its data
            // (inc/ut-investigation-pdfs.php).
            $made = function_exists('kop_utinv_url') ? kop_utinv_url($state_id, $report['report_id'], $report['summary'], (string) $row['raw_content']) : '';
            if ($made !== '') $links[] = array('label' => 'KOP-made copy (PDF)', 'url' => $made);
            if ($links) {
                $report['links'] = $links;
                $report['url'] = $links[0]['url'];
            }
        }
        $data = json_decode((string) $row['categories_json'], true);
        $data = is_array($data) ? $data : array();
        $report['findings'] = kop_facility_pages_ut_findings((string) $row['raw_content'], $data);
        $report['clean'] = !$report['findings'] && (string) ($data['Findings Count'] ?? '') === '0';
        return $report;
    }
}

if (!function_exists('kop_facility_pages_ut_findings')) {
    /**
     * Every finding of a Utah report, in the state's full words: one line per
     * rule cited, "R380-80-5(10): Title \u2014 Statement", with any further lines
     * of the statement under it. A line may cite the Utah Code instead of a
     * rule ("26B-2-123(1)(a)-(b): Use of a cruel ... practice on a child"),
     * which kop_ih_extract_ut() reads as part of the finding before it.
     *
     * categories_json "Findings" lists the same rules in the same order, with
     * what the state decided: 'facts' is its severity level, the fine
     * (cmp_amount; warn_cmp_amount is what a warning would carry, not a fine),
     * a repeat citation and an appeal; 'correction' is what was done about it
     * and whether the state checked. Left out where the two lists differ.
     */
    function kop_facility_pages_ut_findings($raw, array $data) {
        $out = array();
        $type = trim((string) ($data['Inspection Type'] ?? ''));
        $label = 'Out of compliance' . ($type !== '' ? ', ' . strtolower($type) : '');
        foreach (preg_split('/\r?\n/', (string) $raw) as $line) {
            $line = trim(preg_replace('#<br\s*/?>#i', ' ', $line));
            if ($line === '' || preg_match('/^Checklist\s+\d+:/', $line)) continue;
            if (preg_match('/^([A-Z0-9][\w.()\-]*\d[\w.()\-]*):\s+(.*?)\s+\x{2014}\s+(.*)$/u', $line, $m)) {
                $out[] = array('text' => kop_ih_clean_text($m[3]), 'standard' => kop_ih_clean_text($m[1] . ' ' . $m[2]), 'label' => $label, 'rule' => $m[1]);
            } elseif ($out) {
                $out[count($out) - 1]['text'] .= "\n" . kop_ih_clean_text($line);
            }
        }
        $verdicts = array_values(array_filter((array) ($data['Findings'] ?? array()), 'is_array'));
        $same = $out && array_column($out, 'rule') === array_map(function ($v) { return trim((string) ($v['rule'] ?? '')); }, $verdicts);
        foreach ($out as $i => $f) {
            unset($out[$i]['rule']);
            if (!$same) continue;
            $v = $verdicts[$i];
            $facts = array();
            if (trim((string) ($v['level'] ?? '')) !== '') $facts[] = 'Severity: ' . trim((string) $v['level']);
            if ((float) ($v['cmp_amount'] ?? 0) > 0) $facts[] = 'Fine: $' . number_format((float) $v['cmp_amount']);
            if (stripos((string) ($v['category'] ?? ''), 'REPEAT') === 0) $facts[] = 'Repeat citation';
            if (!empty($v['under_appeal'])) $facts[] = 'Under appeal';
            $out[$i]['facts'] = $facts;
            $done = kop_ih_clean_text((string) ($v['correction_action'] ?? ''));
            $check = kop_ih_clean_text((string) ($v['correction_verification'] ?? ''));
            $on = trim((string) ($v['correction_date'] ?? ''));
            if ($check !== '' && $on !== '') $check .= ', ' . kop_facility_pages_date_label($on);
            $out[$i]['correction'] = trim($done . ($done !== '' && $check !== '' ? ' (' . $check . ')' : ($done === '' ? $check : '')));
        }
        return $out;
    }
}

if (!function_exists('kop_facility_pages_purge_deployed')) {
    /**
     * Once after a deploy that changed what every facility page shows: purge
     * the copies LiteSpeed keeps (up to a week), 50 pages a request, so the
     * site is not redrawn all at once as litespeed_purge_all would. The option
     * holds "<round>:<last facility id done>", then "<round>:done". Raise the
     * round to run it again. Rounds 2-3 (2026-12-26): every report listed,
     * Utah's findings whole, KOP-made PDFs of its investigations. Round 4
     * (2026-12-31): KOP-made PDFs of Utah visits with no checklist.
     */
    function kop_facility_pages_purge_deployed($round = 4) {
        global $wpdb;
        $at = (string) get_option('kop_fp_deploy_purge', '');
        if ($at === $round . ':done') return array();
        $last = strpos($at, $round . ':') === 0 ? (int) substr($at, strlen($round . ':')) : 0;
        $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare('SELECT id FROM facilities_v2 WHERE id > %d ORDER BY id LIMIT 50', $last)));
        if (!$ids && $wpdb->last_error !== '') return array();   // try again on the next request
        update_option('kop_fp_deploy_purge', $round . ':' . (count($ids) < 50 ? 'done' : end($ids)), true);
        $urls = array();
        foreach (array_intersect_key(kop_facility_pages_index()['ids'], array_flip($ids)) as $id => $entry) {
            $url = kop_facility_pages_url_for_slug($entry['slug']);
            do_action('litespeed_purge_url', $url);
            $urls[] = $url;
        }
        return $urls;
    }
    // The purge goes out as a response header: not from the command line or cron (inc/page-text-editor.php).
    add_action('init', function () {
        if (PHP_SAPI === 'cli' || (defined('DOING_CRON') && DOING_CRON) || headers_sent() || !has_action('litespeed_purge_url')) return;
        kop_facility_pages_purge_deployed();
    }, 40);
}

if (!function_exists('kop_facility_pages_violations')) {
    /**
     * The serious findings state inspectors confirmed at this facility's
     * licensed rows: the inspection_highlights an admin approved
     * (inc/inspection-highlights.php), the worst kinds of harm first and the
     * newest first within them. Pending and rejected rows never show. The
     * scrapers sometimes store one report twice, so a finding text is shown once.
     */
    function kop_facility_pages_violations(array $inspection_ids) {
        global $wpdb;
        $inspection_ids = array_values(array_filter(array_map('intval', $inspection_ids)));
        if (!$inspection_ids || !kop_facility_pages_table_exists('inspection_highlights') || !function_exists('kop_ih_categories')) return array();
        $placeholders = implode(',', array_fill(0, count($inspection_ids), '%d'));
        $suppress = $wpdb->suppress_errors(true);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT h.id, h.report_id, h.state, h.category, h.categories, h.score, h.finding_date, h.excerpt, h.state_label, h.text_hash,
                    r.report_date, r.report_url, r.report_id AS source_report_id
               FROM inspection_highlights h
               JOIN inspection_reports r ON r.id = h.report_id
              WHERE h.facility_id IN ($placeholders) AND h.status = 'approved' AND h.score >= " . (int) kop_ih_min_score(),
            $inspection_ids
        ), ARRAY_A);
        $wpdb->suppress_errors($suppress);
        $categories = kop_ih_categories();
        $severe = kop_ih_severe_score();
        // Plain-language summaries a reviewer approved for the hard-to-read ones (inc/highlight-summaries.php).
        $plain = function_exists('kop_hs_public_summaries') ? kop_hs_public_summaries((array) $rows) : array();
        $out = array();
        foreach ((array) $rows as $r) {
            $hash = (string) $r['text_hash'];
            if ($hash !== '' && isset($out[$hash])) continue;
            $kinds = array();
            foreach (array_unique(array_filter(array_map('trim', explode(',', (string) $r['categories'])))) as $kind) {
                if (isset($categories[$kind])) $kinds[] = $categories[$kind]['label'];
            }
            $date = (string) $r['finding_date'];
            // Some states' text carries their markup ("<br/>"); a line break is all it means.
            $excerpt = trim(strip_tags(preg_replace('#<br\s*/?>#i', "\n", (string) $r['excerpt'])));
            $out[$hash !== '' ? $hash : 'id' . $r['id']] = array(
                'id'         => (int) $r['id'],
                'state'      => strtoupper((string) $r['state']),
                'category'   => (string) $r['category'],
                'label'      => $categories[$r['category']]['label'] ?? 'Serious finding',
                'kinds'      => $kinds,
                'weight'     => (int) ($categories[$r['category']]['weight'] ?? 0),
                'severe'     => (int) $r['score'] >= $severe,
                'date'       => $date,
                'date_label' => $date !== '' ? kop_facility_pages_date_label($date) : trim((string) $r['report_date']),
                'excerpt'    => $excerpt,
                'plain'      => (string) ($plain[(int) $r['id']] ?? ''),
                'short'      => kop_ih_card_excerpt($excerpt, 360),
                'state_label' => trim((string) $r['state_label']),
                'source_url' => kop_ih_source_url($r),
                'full_url'   => function_exists('kop_ih_severe_page_url') ? kop_ih_severe_page_url((int) $r['id']) : '',
            );
        }
        $out = array_values($out);
        usort($out, static function ($a, $b) {
            return ($b['severe'] <=> $a['severe']) ?: ($b['weight'] <=> $a['weight']) ?: strcmp($b['date'], $a['date']) ?: ($b['id'] <=> $a['id']);
        });
        return $out;
    }
}

if (!function_exists('kop_facility_pages_documents')) {
    /**
     * The facility's FileBird folder (documentFolderId, or the folder named
     * after it that the index build matched) rendered through the theme's
     * folder shortcode.
     */
    function kop_facility_pages_documents(array $doc, $folder_id, $own_folder = false) {
        $folder_id = (int) $folder_id;
        if ($folder_id <= 0 && !empty($doc['documentFolderId'])) $folder_id = (int) $doc['documentFolderId'];
        if ($folder_id <= 0) return array('folder_id' => 0, 'html' => '');
        $html = '';
        if (function_exists('shortcode_exists') && shortcode_exists('filebird_folder')) {
            // merge="own": the folder and its subfolders only, when other records share the folder's name.
            $merge = $own_folder ? 'own' : 'name';
            $html = do_shortcode('[filebird_folder folder_id="' . $folder_id . '" merge="' . $merge . '" layout="grid" title="Documents on file" show_count="yes"]');
            if (stripos($html, 'no-documents') !== false) $html = '';
        }
        return array('folder_id' => $folder_id, 'html' => $html);
    }
}

// ---------------------------------------------------------------------------
// Sitemaps
// ---------------------------------------------------------------------------

if (!function_exists('kop_facility_pages_sitemap_entries')) {
    /**
     * [{loc, mod}] for every generated page, editorial ones excluded (their
     * posts are already in the post sitemap). Newest first.
     */
    function kop_facility_pages_sitemap_entries() {
        $index = kop_facility_pages_index();
        $out = array();
        foreach ($index['ids'] as $id => $e) {
            if ($e['editorial'] !== '') continue;
            $out[] = array(
                'loc' => kop_facility_pages_url_for_slug($e['slug']),
                'mod' => $e['updated'] !== '' ? $e['updated'] : gmdate('Y-m-d H:i:s', (int) $index['built']),
            );
        }
        // The generated parent company pages ride in the same sitemap.
        if (function_exists('kop_operator_pages_index')) {
            $ops = kop_operator_pages_index();
            foreach ($ops['ids'] as $e) {
                $out[] = array('loc' => kop_operator_pages_url_for_slug($e['slug']), 'mod' => gmdate('Y-m-d H:i:s', (int) $index['built']));
            }
        }
        usort($out, static function ($a, $b) { return strcmp($b['mod'], $a['mod']); });
        return $out;
    }
}

if (!function_exists('kop_facility_pages_yoast_index')) {
    function kop_facility_pages_yoast_index($xml) {
        $entries = kop_facility_pages_sitemap_entries();
        if (!$entries) return $xml;
        $per_page = 1000;
        $pages = (int) ceil(count($entries) / $per_page);
        for ($n = 1; $n <= $pages; $n++) {
            $chunk = array_slice($entries, ($n - 1) * $per_page, $per_page);
            $mod = $chunk ? $chunk[0]['mod'] : '';
            $ts = $mod !== '' ? strtotime($mod) : false;
            $xml .= '<sitemap>' . "\n"
                . "\t" . '<loc>' . esc_url(home_url('/facility-sitemap' . ($n > 1 ? $n : '') . '.xml')) . '</loc>' . "\n"
                . ($ts ? "\t" . '<lastmod>' . esc_html(date('c', $ts)) . '</lastmod>' . "\n" : '')
                . '</sitemap>' . "\n";
        }
        return $xml;
    }
    add_filter('wpseo_sitemap_index', 'kop_facility_pages_yoast_index');
}

if (!function_exists('kop_facility_pages_yoast_sitemap')) {
    function kop_facility_pages_yoast_sitemap() {
        if (empty($GLOBALS['wpseo_sitemaps']) || !is_object($GLOBALS['wpseo_sitemaps'])) return;
        $sitemaps = $GLOBALS['wpseo_sitemaps'];
        $page = max(1, (int) get_query_var('sitemap_n'));
        $entries = kop_facility_pages_sitemap_entries();
        $chunk = array_slice($entries, ($page - 1) * 1000, 1000);
        $links = array();
        foreach ($chunk as $e) {
            $links[] = array('loc' => $e['loc'], 'mod' => $e['mod'], 'chf' => 'weekly', 'pri' => 0.6);
        }
        $xml = '';
        if (isset($sitemaps->renderer) && is_object($sitemaps->renderer) && method_exists($sitemaps->renderer, 'get_sitemap')) {
            $xml = $sitemaps->renderer->get_sitemap($links, 'facility', $page);
        } else {
            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            foreach ($links as $l) {
                $ts = strtotime($l['mod']);
                $xml .= '<url><loc>' . esc_url($l['loc']) . '</loc>' . ($ts ? '<lastmod>' . date('c', $ts) . '</lastmod>' : '') . '</url>' . "\n";
            }
            $xml .= '</urlset>';
        }
        if (method_exists($sitemaps, 'set_sitemap')) $sitemaps->set_sitemap($xml);
    }
    add_action('wpseo_do_sitemap_facility', 'kop_facility_pages_yoast_sitemap');
}

if (class_exists('WP_Sitemaps_Provider') && !class_exists('KOP_Facility_Pages_Sitemap_Provider')) {
    /** Core sitemaps provider (used when Yoast's sitemaps are off; Yoast disables core's when on). */
    class KOP_Facility_Pages_Sitemap_Provider extends WP_Sitemaps_Provider {
        public function __construct() {
            $this->name = 'facility';
            $this->object_type = 'facility';
        }
        public function get_url_list($page_num, $object_subtype = '') {
            $entries = kop_facility_pages_sitemap_entries();
            $chunk = array_slice($entries, ($page_num - 1) * 1000, 1000);
            $out = array();
            foreach ($chunk as $e) {
                $ts = strtotime($e['mod']);
                $item = array('loc' => $e['loc']);
                if ($ts) $item['lastmod'] = date('c', $ts);
                $out[] = $item;
            }
            return $out;
        }
        public function get_max_num_pages($object_subtype = '') {
            return max(1, (int) ceil(count(kop_facility_pages_sitemap_entries()) / 1000));
        }
    }
}

if (!function_exists('kop_facility_pages_register_core_sitemap')) {
    function kop_facility_pages_register_core_sitemap() {
        if (!class_exists('KOP_Facility_Pages_Sitemap_Provider') || !function_exists('wp_sitemaps_add_provider')) return;
        wp_sitemaps_add_provider('facility', new KOP_Facility_Pages_Sitemap_Provider());
    }
    add_action('init', 'kop_facility_pages_register_core_sitemap', 40);
}

if (!function_exists('kop_facility_pages_network')) {
    /**
     * The facility's connections on the network map, for its page:
     * array('map_url', 'groups' => array(array('label', 'items' => array(
     * array('name', 'url', 'role')))) ), or null when the map does not draw it.
     * Grouped as the map's drawer groups them, largest group first; a
     * facility that has its own page links to it, and a rename or an
     * acquisition says which way it went. $named: the companies the page
     * already names as operator, owner or investor (from the record), left
     * out here so ownership is said once, in the record's words.
     */
    function kop_facility_pages_network($facility_id, array $named = array()) {
        if (!function_exists('kop_network_map_facility_connections')) return null;
        $all = kop_network_map_facility_connections();
        $entry = $all[(int) $facility_id] ?? null;
        if (!$entry || empty($entry['links'])) return null;

        $named_keys = array();
        foreach ($named as $n) {
            $k = kop_facility_pages_name_key($n);
            if ($k !== '') $named_keys[$k] = true;
        }
        $groups = array();
        foreach ($entry['links'] as $link) {
            // People are on the page as staff cards (kop_facility_pages_add_map_people()).
            if (($link['kind'] ?? '') === 'person' && ($link['relation'] ?? '') === '') continue;
            if (($link['relation'] ?? '') === '' && ($link['category'] ?? '') === 'corporate' && ($link['kind'] ?? '') !== 'facility'
                && isset($named_keys[kop_facility_pages_name_key($link['name'] ?? '')])) continue;
            if ($link['relation'] === 'became' || $link['relation'] === 'formerly') {
                $label = 'Names';
            } elseif ($link['relation'] === 'acquired by') {
                // Its buyer apart from what it bought, so neither reads the wrong way round (Claude note #17).
                $label = 'Acquired by';
            } elseif ($link['relation'] !== '') {
                $label = 'Programs it acquired';
            } else {
                $label = function_exists('kop_network_map_label') ? kop_network_map_label($link['category'], 'category') : ucfirst($link['category']);
            }
            $role = $link['role'];
            if ($link['relation'] === 'became') $role = 'Later known as';
            elseif ($link['relation'] === 'formerly') $role = 'Earlier name';
            elseif ($link['relation'] === 'acquired' || $link['relation'] === 'acquired by') $role = strcasecmp($role, 'acquired') === 0 ? '' : $role;
            $url = !empty($link['facilityId']) && (int) $link['facilityId'] !== (int) $facility_id
                ? kop_facility_page_url((int) $link['facilityId'])
                : '';
            $key = $link['node'];
            if (isset($groups[$label]['items'][$key])) {
                $seen = &$groups[$label]['items'][$key];
                if ($role !== '' && stripos($seen['role'], $role) === false) {
                    $seen['role'] = $seen['role'] === '' ? $role : $seen['role'] . '; ' . $role;
                }
                unset($seen);
                continue;
            }
            $groups[$label]['label'] = $label;
            $groups[$label]['items'][$key] = array('name' => $link['name'], 'url' => $url, 'role' => $role);
        }
        foreach ($groups as &$group) {
            $group['items'] = array_values($group['items']);
            usort($group['items'], static function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        }
        unset($group);
        $groups = array_values($groups);
        usort($groups, static function ($a, $b) {
            return count($b['items']) - count($a['items']) ?: strcasecmp($a['label'], $b['label']);
        });
        $map = kop_facility_pages_page_url_by_template('page-network-map.php', '/network-map/');
        return array(
            'map_url' => $map . '#open=' . rawurlencode($entry['node']),
            'groups'  => $groups,
        );
    }
}

<?php
/**
 * Enqueueing functions for the Kadence Child theme.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Enqueue parent theme styles
 */
function kadence_child_enqueue_styles() {
    // Enqueue parent theme stylesheet
    wp_enqueue_style(
        'kadence-parent-style',
        get_template_directory_uri() . '/style.css',
        array(),
        wp_get_theme()->get('Version')
    );

    // Enqueue shared color variables for all pages
    $colors_path = get_stylesheet_directory() . '/css/colors.css';

    if (file_exists($colors_path)) {
        wp_enqueue_style(
            'kop-colors',
            get_stylesheet_directory_uri() . '/css/colors.css',
            array('kadence-parent-style'),
            filemtime($colors_path)
        );
    }

    // Long text stops at a comfortable line length on every page (css/reading-measure.css)
    $measure_css = get_stylesheet_directory() . '/css/reading-measure.css';
    if (file_exists($measure_css)) {
        wp_enqueue_style('kop-reading-measure', get_stylesheet_directory_uri() . '/css/reading-measure.css', array('kop-colors'), filemtime($measure_css));
    }

    // Room above every section and subsection heading on every page (css/section-spacing.css)
    $sections_css = get_stylesheet_directory() . '/css/section-spacing.css';
    if (file_exists($sections_css)) {
        wp_enqueue_style('kop-section-spacing', get_stylesheet_directory_uri() . '/css/section-spacing.css', array('kop-colors'), filemtime($sections_css));
    }

    // Citation links use the saved source details for a lightweight preview.
    $citation_css = get_stylesheet_directory() . '/css/citation-previews.css';
    if (file_exists($citation_css)) {
        wp_enqueue_style(
            'kop-citation-previews',
            get_stylesheet_directory_uri() . '/css/citation-previews.css',
            array('kop-colors'),
            filemtime($citation_css)
        );
    }
    $citation_js = get_stylesheet_directory() . '/js/citation-previews.js';
    if (file_exists($citation_js)) {
        wp_enqueue_script(
            'kop-citation-previews',
            get_stylesheet_directory_uri() . '/js/citation-previews.js',
            array(),
            filemtime($citation_js),
            true
        );
        // The Sources list asks inc/citation-lookup.php for each cited address's proper citation.
        wp_localize_script('kop-citation-previews', 'kopCitations', array('lookupUrl' => rest_url('kop/v1/citations')));
    }

    // Primary sidebar tweaks (newsletter embed spacing, sticky column on desktop)
    $sidebar_css = get_stylesheet_directory() . '/css/sidebar.css';
    if (is_active_sidebar('sidebar-primary') && file_exists($sidebar_css)) {
        wp_enqueue_style('kop-sidebar', get_stylesheet_directory_uri() . '/css/sidebar.css', array('kadence-parent-style'), filemtime($sidebar_css));
    }

    // Homepage widget styles (loaded whenever the homepage sidebar has active widgets)
    if (is_active_sidebar('kop-homepage-sidebar')) {
        $hp_css = get_stylesheet_directory() . '/css/homepage.css';
        if (file_exists($hp_css)) {
            wp_enqueue_style('kop-homepage', get_stylesheet_directory_uri() . '/css/homepage.css', array('kop-colors'), filemtime($hp_css));
        }
        // The Ongoing Stories widget's cards share the news feed stylesheet;
        // load it in <head> so the widget doesn't flash unstyled while its
        // render-time enqueue lands in the footer.
        $nf_css = get_stylesheet_directory() . '/css/news-feed.css';
        if (file_exists($nf_css)) {
            wp_enqueue_style('news-feed-css', get_stylesheet_directory_uri() . '/css/news-feed.css', array('kop-colors'), filemtime($nf_css));
        }
    }

    // Search results page styles
    if (is_search()) {
        $sr_css = get_stylesheet_directory() . '/css/search-results.css';
        if (file_exists($sr_css)) {
            wp_enqueue_style('kop-search-results', get_stylesheet_directory_uri() . '/css/search-results.css', array('kop-colors'), filemtime($sr_css));
        }
    }

    // Deep-link support: pre-fills #searchInput from ?search= on the
    // JS-rendered index/report pages (linked from the search results page).
    // Loaded site-wide; no-ops unless the param and a search box are present.
    $deeplink_js = get_stylesheet_directory() . '/js/search-deeplink.js';
    if (file_exists($deeplink_js)) {
        wp_enqueue_script(
            'kop-search-deeplink',
            get_stylesheet_directory_uri() . '/js/search-deeplink.js',
            array(),
            filemtime($deeplink_js),
            true
        );
    }

    // Public record pages: Lawsuits, Legislation, Volunteer, In Loving Memory, and the public
    // submission forms for legislation/lawsuits.
    $record_templates = [
        'templates/page-lawsuits.php',
        'templates/page-legislation.php',
        'templates/page-volunteers.php',
        'templates/page-memorial.php',
        'templates/page-submit-legislation.php',
        'templates/page-submit-lawsuit.php',
    ];
    if (is_page_template($record_templates)) {
        $pr_css = get_stylesheet_directory() . '/css/public-records.css';
        if (file_exists($pr_css)) {
            wp_enqueue_style('kop-public-records', get_stylesheet_directory_uri() . '/css/public-records.css', array('kop-colors'), filemtime($pr_css));
        }
    }
}
add_action('wp_enqueue_scripts', 'kadence_child_enqueue_styles');

/**
 * LiteSpeed caches pages whole, so cached copies keep their old script tags:
 * when how the sidebar loads changes, clear the cache once so no cached page
 * still carries the old tags (version 2 drops js/sidebar-float.js).
 * Bump KOP_SIDEBAR_FLOAT_VERSION with any such change.
 */
if (!defined('KOP_SIDEBAR_FLOAT_VERSION')) define('KOP_SIDEBAR_FLOAT_VERSION', '2');
add_action('init', function () {
    if (get_option('kop_sidebar_float_version') === KOP_SIDEBAR_FLOAT_VERSION) return;
    update_option('kop_sidebar_float_version', KOP_SIDEBAR_FLOAT_VERSION, false);
    do_action('litespeed_purge_all');
}, 40);

/**
 * Same for one state report page: its cached copy keeps the old address of js/inspections/states/<st>.js, so a change
 * there only shows once the page is cleared. Bump the version and name the page (2: the Maryland school labels).
 * The purge goes out as a response header: never from the command line or cron, which would use it up unseen.
 */
if (!defined('KOP_REPORT_PAGE_PURGE')) define('KOP_REPORT_PAGE_PURGE', '2:md-reports');
add_action('init', function () {
    if (PHP_SAPI === 'cli' || (defined('DOING_CRON') && DOING_CRON) || headers_sent() || !has_action('litespeed_purge_url')) return;
    if (get_option('kop_report_page_purge') === KOP_REPORT_PAGE_PURGE) return;
    update_option('kop_report_page_purge', KOP_REPORT_PAGE_PURGE, false);
    list(, $slug) = explode(':', KOP_REPORT_PAGE_PURGE, 2);
    do_action('litespeed_purge_url', home_url('/' . $slug . '/'));
}, 40);

/**
 * Enqueue admin submissions page scripts and styles
 */
function kop_enqueue_admin_submissions() {
    if (is_page_template('page-admin-submissions.php') || is_page_template('templates/page-admin-submissions.php')) {
        wp_enqueue_style(
            'kop-admin-submissions',
            get_stylesheet_directory_uri() . '/css/admin-submissions.css',
            array(),
            filemtime(get_stylesheet_directory() . '/css/admin-submissions.css')
        );

        wp_enqueue_script(
            'kop-admin-submissions',
            get_stylesheet_directory_uri() . '/js/admin-submissions.js',
            array(),
            filemtime(get_stylesheet_directory() . '/js/admin-submissions.js'),
            true
        );

        // Identify the reviewer from the logged-in WordPress user so the admin
        // isn't asked to type a name/email for every approval. Prefer display
        // name, fall back to email.
        $reviewer = '';
        if (is_user_logged_in()) {
            $current_user = wp_get_current_user();
            $reviewer = $current_user->display_name ?: $current_user->user_email;
        }

        wp_localize_script(
            'kop-admin-submissions',
            'adminSubmissionsConfig',
            array(
                'apiBase' => get_stylesheet_directory_uri() . '/api',
                'manageApi' => get_stylesheet_directory_uri() . '/api/manage-submissions.php',
                'scanApi' => get_stylesheet_directory_uri() . '/api/scan-submission-urls.php',
                // "Send the update email" switch on follow-up notes (inc/submission-followup.php kop_followup_set_send()).
                'followupApi' => esc_url_raw(rest_url('kop/v1/followup-send')),
                'restNonce' => wp_create_nonce('wp_rest'),
                // Admin data form; ?submission=<id> opens a data submission in it.
                'dataFormUrl' => function_exists('kop_find_template_page_url') ? kop_find_template_page_url('page-admin-data.php') : '',
                'reviewer' => $reviewer
            )
        );
    }
}
add_action('wp_enqueue_scripts', 'kop_enqueue_admin_submissions');

/**
 * Enqueue the Data Manager admin page assets.
 */
function kop_enqueue_admin_data_manager() {
    if (!is_page_template('page-admin-data-manager.php')
        && !is_page_template('templates/page-admin-data-manager.php')) {
        return;
    }

    $theme_uri = get_stylesheet_directory_uri();
    $theme_dir = get_stylesheet_directory();

    $css_rel = '/css/admin-data-manager.css';
    if (file_exists($theme_dir . $css_rel)) {
        wp_enqueue_style(
            'kop-admin-data-manager',
            $theme_uri . $css_rel,
            array('kop-colors'),
            filemtime($theme_dir . $css_rel)
        );
    }

    // Shared FileBird folder browser (modal) — load before the manager script.
    kop_enqueue_filebird_folder_browser();

    $js_rel = '/js/admin-data-manager.js';
    wp_enqueue_script(
        'kop-admin-data-manager',
        $theme_uri . $js_rel,
        array('kop-filebird-folder-browser-script'),
        file_exists($theme_dir . $js_rel) ? filemtime($theme_dir . $js_rel) : time(),
        true
    );

    wp_localize_script(
        'kop-admin-data-manager',
        'dmConfig',
        array(
            'dataManagerApi'    => $theme_uri . '/api/data-manager.php',
            'saveMasterApi'     => $theme_uri . '/api/save-master.php',
            'facilityPickerApi' => $theme_uri . '/api/facility-picker.php',
            'linkWikiApi'       => $theme_uri . '/api/link-wiki-facility.php',
            'facilitySearchApi' => $theme_uri . '/api/facility-search.php',
            'foldersUrl'        => rest_url('kop/v1/folders'),
            'foldersAdminApi'   => $theme_uri . '/api/filebird-folders.php',
        )
    );
}
add_action('wp_enqueue_scripts', 'kop_enqueue_admin_data_manager');

/**
 * Disable the Kadence sticky-header "shrink" option site-wide.
 *
 * Root cause of the repeated "Cannot read properties of null (reading
 * 'getAttribute')" errors from Kadence's navigation.min.js: this site's
 * desktop header has no main row, so the sticky element contains no
 * .site-main-header-inner-wrap. Kadence's shrink code (initStickyHeader)
 * calls e.querySelector('.site-main-header-inner-wrap').getAttribute(...)
 * without a null check whenever data-shrink="true", so every scroll/resize
 * event throws and the sticky header never engages (verified against
 * Kadence 1.5.2, still unfixed upstream). Forcing the theme mod off renders
 * data-shrink="false", which skips the broken code path entirely; the
 * commented-out workarounds above only masked the symptom.
 */
add_filter('theme_mod_header_sticky_shrink', '__return_false');

/**
 * Load facilities data for TTI program index page.
 * NOTE: This function is now disabled for pages using the page-tti-program-index.php template,
 * as they now use the full data form instead of the read-only display.
 */
/**
 * Shared facility UI: the single resources catalog (js/shared/facility-resources.js)
 * and the component stylesheet it renders into. Every surface that shows
 * "materials on file" pulls from here instead of keeping its own key -> label
 * map, which is what let the three copies drift apart.
 *
 * Safe to call more than once per request; wp_enqueue_* dedupes by handle.
 */
function kop_enqueue_shared_facility_ui() {
    $theme_dir = get_stylesheet_directory();
    $theme_uri = get_stylesheet_directory_uri();

    $components_css = $theme_dir . '/css/kop-components.css';
    if (file_exists($components_css)) {
        wp_enqueue_style(
            'kop-components',
            $theme_uri . '/css/kop-components.css',
            array('kop-colors'),
            filemtime($components_css)
        );
    }

    $resources_js = $theme_dir . '/js/shared/facility-resources.js';
    if (file_exists($resources_js)) {
        wp_enqueue_script(
            'kop-facility-resources',
            $theme_uri . '/js/shared/facility-resources.js',
            array(),
            filemtime($resources_js),
            true
        );
    }
}

function load_facilities_data() {
    // Skip if using the page template (which uses the full data form)
    if (is_page_template('page-tti-program-index.php') || is_page_template('templates/page-tti-program-index.php')) {
        return;
    }

    if (!kop_is_tti_program_index_context()) {
        return;
    }

    $dataset_urls = kop_get_facility_projects_dataset_urls();
    $rest_endpoint = kop_get_facilities_rest_endpoint_url();

    $script_path = get_stylesheet_directory() . '/js/inspections/facilities-display.js';
    $script_version = file_exists($script_path) ? filemtime($script_path) : time();

    $primary_dataset = !empty($rest_endpoint) ? $rest_endpoint : '';

    if ($primary_dataset === '' && !empty($dataset_urls)) {
        $primary_dataset = $dataset_urls[0];
    }

    $reports_style_path = get_stylesheet_directory() . '/css/facility-reports.css';
    if (file_exists($reports_style_path)) {
        wp_enqueue_style(
            'kop-facility-reports-style',
            get_stylesheet_directory_uri() . '/css/facility-reports.css',
            array('kop-colors'),
            filemtime($reports_style_path)
        );
    }

    kop_enqueue_shared_facility_ui();

    wp_enqueue_script(
        'facilities-display',
        get_stylesheet_directory_uri() . '/js/inspections/facilities-display.js',
        array('kop-facility-resources', 'kop-program-links'),
        $script_version,
        true
);
    $json_sources = array();

    if (!empty($rest_endpoint)) {
        $json_sources[] = $rest_endpoint;
    }

    if (!empty($dataset_urls)) {
        $json_sources = array_merge($json_sources, $dataset_urls);
    }

    wp_localize_script(
        'facilities-display',
        'facilitiesConfig',
        array(
            'jsonDataUrl' => $primary_dataset,
            'jsonFileUrls' => array_values(array_filter(array_unique($json_sources)))
        )
    );
}
add_action('wp_enqueue_scripts', 'load_facilities_data');

function kop_enqueue_report_scripts() {
    $reports = array(
        'ca-reports' => array(
            'script_handle' => 'ca-reports-script',
            'script_path'   => '/js/inspections/ca-reports.js',
            'data_object'   => 'caReportsData',
            'json_glob'     => get_stylesheet_directory() . '/js/data/ccl*.json',
        ),
        'ut-reports' => array(
            'script_handle' => 'ut-reports-script',
            'script_path'   => '/js/inspections/states/ut.js',
            'data_object'   => 'utReportsData',
            'json_glob'     => array(
                array(
                    get_stylesheet_directory() . '/js/data/ut_checklists/ut_reports*.json',
                ),
                array(
                    get_stylesheet_directory() . '/js/data/ut_reports*.json',
                ),
            ),
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/ut_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'az-reports' => array(
            'script_handle' => 'az-reports-script',
            'script_path'   => '/js/inspections/states/az.js',
            'data_object'   => 'azReportsData',
            'json_glob'     => get_stylesheet_directory() . '/js/data/az_reports/*.json',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/az_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'tx-reports' => array(
            'script_handle' => 'tx-reports-script',
            'script_path'   => '/js/inspections/tx_reports.js',
            'data_object'   => 'txReportsData',
            'json_glob'     => '', // API only (inspections-read.php); no tx_reports.json exists
        ),
        'mt-reports' => array(
            'script_handle' => 'mt-reports-script',
            'script_path'   => '/js/inspections/states/mt.js',
            'data_object'   => 'mtReportsData',
            'json_glob'     => get_stylesheet_directory() . '/js/data/mt_reports.json',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/mt_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'ct-reports' => array(
            'script_handle' => 'ct-reports-script',
            'script_path'   => '/js/inspections/states/ct.js',
            'data_object'   => 'ctReportsData',
            'json_glob'     => get_stylesheet_directory() . '/js/data/ct_reports.json',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/ct_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'wa-reports' => array(
            'script_handle' => 'wa-reports-script',
            'script_path'   => '/js/inspections/states/wa.js',
            'data_object'   => 'waReportsData',
            'json_glob'     => get_stylesheet_directory() . '/js/data/wa_reports.json',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/wa_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'ar-reports' => array(
            'script_handle' => 'ar-reports-script',
            'script_path'   => '/js/inspections/states/ar.js',
            'data_object'   => 'arReportsData',
            'json_glob'     => '', // API only (inspections-read.php); no ar_reports.json exists
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/ar_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'mn-reports' => array(
            'script_handle' => 'mn-reports-script',
            'script_path'   => '/js/inspections/states/mn.js',
            'data_object'   => 'mnReportsData',
            'json_glob'     => get_stylesheet_directory() . '/js/data/mn_reports.json',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/mn_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'mi-reports' => array(
            'script_handle' => 'mi-reports-script',
            'script_path'   => '/js/inspections/states/mi.js',
            'data_object'   => 'miReportsData',
            'json_glob'     => '', // API only (inspections-read.php)
            // Adapter for the shared js/inspections/report-page.js engine.
            'report_page'   => true,
        ),
        'ok-reports' => array(
            'script_handle' => 'ok-reports-script',
            'script_path'   => '/js/inspections/states/ok.js',
            'data_object'   => 'okReportsData',
            'json_glob'     => '', // API only (inspections-read.php)
            // Adapter for the shared js/inspections/report-page.js engine.
            'report_page'   => true,
        ),
        'pa-reports' => array(
            'script_handle' => 'pa-reports-script',
            'script_path'   => '/js/inspections/states/pa.js',
            'data_object'   => 'paReportsData',
            'json_glob'     => '', // API only (inspections-read.php)
            // Adapter for the shared js/inspections/report-page.js engine.
            'report_page'   => true,
        ),
        'nh-reports' => array(
            'script_handle' => 'nh-reports-script',
            'script_path'   => '/js/inspections/states/nh.js',
            'data_object'   => 'nhReportsData',
            'json_glob'     => '', // API only (inspections-read.php)
            // Adapter for the shared js/inspections/report-page.js engine.
            'report_page'   => true,
        ),
        'wy-reports' => array(
            'script_handle' => 'wy-reports-script',
            'script_path'   => '/js/inspections/states/wy.js',
            'data_object'   => 'wyReportsData',
            'json_glob'     => '', // API only (inspections-read.php)
            // Adapter for the shared js/inspections/report-page.js engine.
            'report_page'   => true,
        ),
        'id-reports' => array(
            'script_handle' => 'id-reports-script',
            'script_path'   => '/js/inspections/states/id.js',
            'data_object'   => 'idReportsData',
            'json_glob'     => '', // API only (inspections-read.php)
            // Adapter for the shared js/inspections/report-page.js engine.
            'report_page'   => true,
        ),
        'me-reports' => array(
            'script_handle' => 'me-reports-script',
            'script_path'   => '/js/inspections/states/me.js',
            'data_object'   => 'meReportsData',
            'json_glob'     => '', // API only (inspections-read.php)
            // Adapter for the shared js/inspections/report-page.js engine.
            'report_page'   => true,
        ),
        'oh-reports' => array(
            'script_handle' => 'oh-reports-script',
            'script_path'   => '/js/inspections/states/oh.js',
            'data_object'   => 'ohReportsData',
            'json_glob'     => '', // API only (inspections-read.php)
            // Adapter for the shared js/inspections/report-page.js engine.
            'report_page'   => true,
        ),
        'nc-reports' => array(
            'script_handle' => 'nc-reports-script',
            'script_path'   => '/js/inspections/states/nc.js',
            'data_object'   => 'ncReportsData',
            'json_glob'     => '',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/nc_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'nv-reports' => array(
            'script_handle' => 'nv-reports-script',
            'script_path'   => '/js/inspections/states/nv.js',
            'data_object'   => 'nvReportsData',
            'json_glob'     => '',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/nv_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'or-reports' => array(
            'script_handle' => 'or-reports-script',
            'script_path'   => '/js/inspections/states/or.js',
            'data_object'   => 'orReportsData',
            'json_glob'     => '',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/or_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'fl-reports' => array(
            'script_handle' => 'fl-reports-script',
            'script_path'   => '/js/inspections/states/fl.js',
            'data_object'   => 'flReportsData',
            'json_glob'     => '',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/fl_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'ga-reports' => array(
            'script_handle' => 'ga-reports-script',
            'script_path'   => '/js/inspections/states/ga.js',
            'data_object'   => 'gaReportsData',
            'json_glob'     => '',
            // Adapter for the shared js/inspections/report-page.js engine.
            // Rollback: point script_path back at /js/inspections/ga_reports.js
            // and drop this flag.
            'report_page'   => true,
        ),
        'wv-reports' => array(
            'script_handle' => 'wv-reports-script',
            'script_path'   => '/js/inspections/states/wv.js',
            'data_object'   => 'wvReportsData',
            'json_glob'     => '',
            'report_page'   => true,
        ),
        'ia-reports' => array(
            'script_handle' => 'ia-reports-script',
            'script_path'   => '/js/inspections/states/ia.js',
            'data_object'   => 'iaReportsData',
            'json_glob'     => '',
            'report_page'   => true,
        ),
        'md-reports' => array(
            'script_handle' => 'md-reports-script',
            'script_path'   => '/js/inspections/states/md.js',
            'data_object'   => 'mdReportsData',
            'json_glob'     => '',
            'report_page'   => true,
        ),
        'sd-reports' => array(
            'script_handle' => 'sd-reports-script',
            'script_path'   => '/js/inspections/states/sd.js',
            'data_object'   => 'sdReportsData',
            'json_glob'     => '',
            'report_page'   => true,
        ),
        'va-reports' => array(
            'script_handle' => 'va-reports-script',
            'script_path'   => '/js/inspections/states/va.js',
            'data_object'   => 'vaReportsData',
            'json_glob'     => '',
            'report_page'   => true,
        ),
        'hi-reports' => array(
            'script_handle' => 'hi-reports-script',
            'script_path'   => '/js/inspections/states/hi.js',
            'data_object'   => 'hiReportsData',
            'json_glob'     => '',
            'report_page'   => true,
        ),
        'co-reports' => array(
            'script_handle' => 'co-reports-script',
            'script_path'   => '/js/inspections/states/co.js',
            'data_object'   => 'coReportsData',
            'json_glob'     => '',
            'report_page'   => true,
        ),
    );

    foreach ($reports as $page_slug => $config) {
        if (is_page($page_slug)) {
            $script_full_path = get_stylesheet_directory() . $config['script_path'];
            if (!file_exists($script_full_path)) {
                continue;
            }

            $reports_style_path = get_stylesheet_directory() . '/css/facility-reports.css';
            if (file_exists($reports_style_path)) {
                wp_enqueue_style(
                    'kop-facility-reports-style',
                    get_stylesheet_directory_uri() . '/css/facility-reports.css',
                    array('kop-colors'),
                    filemtime($reports_style_path)
                );
            }

            $script_deps = array('jquery');

            // States migrated to the shared report engine load it first; their
            // script_path is a small adapter that calls KOP.reportPage.mount().
            if (!empty($config['report_page'])) {
                $engine_path = get_stylesheet_directory() . '/js/inspections/report-page.js';
                if (!file_exists($engine_path)) {
                    continue;
                }
                wp_enqueue_script(
                    'kop-report-page',
                    get_stylesheet_directory_uri() . '/js/inspections/report-page.js',
                    array(),
                    filemtime($engine_path),
                    true
                );
                $script_deps[] = 'kop-report-page';

                // Engine layout. Loads after facility-reports.css so its
                // .kop-rp-scoped rules win; kop-components supplies the tokens.
                $components_css = get_stylesheet_directory() . '/css/kop-components.css';
                if (file_exists($components_css)) {
                    wp_enqueue_style(
                        'kop-components',
                        get_stylesheet_directory_uri() . '/css/kop-components.css',
                        array('kop-colors'),
                        filemtime($components_css)
                    );
                }
                $skeleton_css = get_stylesheet_directory() . '/css/skeleton.css';
                if (file_exists($skeleton_css)) {
                    wp_enqueue_style(
                        'kop-skeleton',
                        get_stylesheet_directory_uri() . '/css/skeleton.css',
                        array('kop-colors'),
                        filemtime($skeleton_css)
                    );
                }
                $engine_css = get_stylesheet_directory() . '/css/report-page.css';
                if (file_exists($engine_css)) {
                    wp_enqueue_style(
                        'kop-report-page-style',
                        get_stylesheet_directory_uri() . '/css/report-page.css',
                        array('kop-colors', 'kop-components', 'kop-facility-reports-style'),
                        filemtime($engine_css)
                    );
                }
            }

            wp_enqueue_script(
                $config['script_handle'],
                get_stylesheet_directory_uri() . $config['script_path'],
                $script_deps,
                filemtime($script_full_path),
                true
            );

            $glob_groups = is_array($config['json_glob']) ? $config['json_glob'] : array(array($config['json_glob']));
            if (!empty($glob_groups) && !is_array(reset($glob_groups))) {
                $glob_groups = array($glob_groups);
            }

            $json_files = array();

            foreach ($glob_groups as $glob_group) {
                $matched_group_files = array();

                foreach ($glob_group as $glob_pattern) {
                    $matched_files = glob($glob_pattern);
                    if ($matched_files) {
                        $matched_group_files = array_merge($matched_group_files, $matched_files);
                    }
                }

                if (!empty($matched_group_files)) {
                    $json_files = $matched_group_files;
                    break;
                }
            }

            if (!empty($json_files)) {
                $json_files = array_values(array_unique($json_files));
                usort($json_files, static function ($left, $right) {
                    $left_mtime = filemtime($left);
                    $right_mtime = filemtime($right);
                    return ($right_mtime ?: 0) <=> ($left_mtime ?: 0);
                });
            }

            $json_urls  = array();
            if ($json_files) {
                foreach ($json_files as $file) {
                    // Construct URL relative to the theme root.
                    $relative_path = str_replace(get_stylesheet_directory(), '', $file);
                    $json_urls[]   = get_stylesheet_directory_uri() . $relative_path;
                }
            }

            wp_localize_script(
                $config['script_handle'],
                $config['data_object'],
                array('jsonFileUrls' => $json_urls)
            );

            // Flags the reports an admin approved as severe findings
            // (api/review-inspection-highlights.php) in this state's feed.
            // It reads the rendered page, so it needs nothing from the viewer.
            $severe_js  = get_stylesheet_directory() . '/js/inspections/severe-flags.js';
            $severe_css = get_stylesheet_directory() . '/css/severe-reports.css';
            if (file_exists($severe_js) && file_exists($severe_css)) {
                wp_enqueue_style('kop-severe-reports', get_stylesheet_directory_uri() . '/css/severe-reports.css', array('kop-colors'), filemtime($severe_css));
                wp_enqueue_script('kop-severe-flags', get_stylesheet_directory_uri() . '/js/inspections/severe-flags.js', array(), filemtime($severe_js), true);
                wp_localize_script('kop-severe-flags', 'KOP_SEVERE_FLAGS', array(
                    'url'     => get_stylesheet_directory_uri() . '/api/inspection-highlights-read.php?state=' . rawurlencode(strtoupper(substr($page_slug, 0, 2))),
                    'pageUrl' => home_url('/severe-reports/'),
                ));
            }

            // Guided tour for the pages on the shared engine (its facility
            // rows are what the last step points at).
            if (!empty($config['report_page'])) {
                kop_enqueue_tour('kop-inspection-reports-tutorial', '/js/inspection-reports-tutorial.js', array($config['script_handle']));
            }

            // Stop after finding the first matching page to avoid unnecessary checks.
            break;
        }
    }
}
add_action('wp_enqueue_scripts', 'kop_enqueue_report_scripts');

function kop_state_reports_body_class($classes) {
    $state_report_slugs = array(
        'ca-reports', 'ut-reports', 'az-reports', 'tx-reports',
        'mt-reports', 'ct-reports', 'wa-reports', 'ar-reports', 'mi-reports', 'mn-reports', 'nc-reports', 'nv-reports', 'ok-reports', 'or-reports', 'pa-reports', 'fl-reports', 'ga-reports',
        'nh-reports', 'wy-reports', 'id-reports', 'me-reports', 'oh-reports', 'wv-reports',
        'ia-reports', 'md-reports', 'sd-reports', 'va-reports', 'hi-reports', 'co-reports',
    );
    foreach ($state_report_slugs as $slug) {
        if (is_page($slug)) {
            $classes[] = 'kop-state-reports-page';
            break;
        }
    }
    return $classes;
}
add_filter('body_class', 'kop_state_reports_body_class');

/**
 * Enqueue shared scripts that power the autocomplete module.
 */
function kop_enqueue_autocomplete_dependencies() {
    static $enqueued = false;
    if ($enqueued) {
        return;
    }
    $enqueued = true;

    $theme_dir = get_stylesheet_directory();
    $theme_uri = get_stylesheet_directory_uri();

    $utilities_relative_path = '/js/data-form/utilities.js';
    $utilities_file_path = $theme_dir . $utilities_relative_path;
    $utilities_uri = $theme_uri . $utilities_relative_path;

    wp_enqueue_script(
        'utilities-module-script',
        $utilities_uri,
        array('jquery'),
        file_exists($utilities_file_path) ? filemtime($utilities_file_path) : time(),
        true
    );

    $loader_relative_path = '/js/data-form/db-form-loader.js';
    $loader_file_path = $theme_dir . $loader_relative_path;
    $loader_uri = $theme_uri . $loader_relative_path;

    wp_enqueue_script(
        'db-form-loader',
        $loader_uri,
        array('jquery', 'utilities-module-script'),
        file_exists($loader_file_path) ? filemtime($loader_file_path) : time(),
        true
    );

    $autocomplete_relative_path = '/js/autocomplete.js';
    $autocomplete_file_path = $theme_dir . $autocomplete_relative_path;
    $autocomplete_uri = $theme_uri . $autocomplete_relative_path;

    wp_enqueue_script(
        'autocomplete-module-script',
        $autocomplete_uri,
        array('jquery', 'utilities-module-script', 'db-form-loader'),
        file_exists($autocomplete_file_path) ? filemtime($autocomplete_file_path) : time(),
        true
    );
}

/**
 * Load data form script
 */
function enqueue_data_form_script() {
    // Only run on singular pages (posts, pages), not on archive pages.
    if (!is_singular()) {
        return;
    }

    // Check for data form templates (multiple possible paths WordPress might store)
    // Also check by slug for pages that may not have template meta set correctly
    $is_data_template  = is_page_template('page-data.php')
        || is_page_template('templates/page-data.php')
        || is_page_template('child/page-data.php')
        || is_page_template('templates/data-form-public.php')
        || is_page('tti-data-submission')
        || is_page('data');
    $is_admin_template = is_page_template('page-admin-data.php')
        || is_page_template('templates/page-admin-data.php')
        || is_page_template('child/page-admin-data.php')
        || is_page_template('templates/data-form-admin.php')
        || is_page('admin-data')
        || is_page('tti-admin-data');
    $is_data_form_page = $is_data_template || $is_admin_template;

    if (!$is_data_form_page) {
        return;
    }

    kop_enqueue_autocomplete_dependencies();

    // Ensure the data-form stylesheet is queued before header output.
    $data_form_css = get_stylesheet_directory() . '/css/data-form.css';
    if (file_exists($data_form_css)) {
        wp_enqueue_style(
            'kop-data-form-style',
            get_stylesheet_directory_uri() . '/css/data-form.css',
            array('kadence-parent-style', 'kop-colors'),
            filemtime($data_form_css)
        );
    }

    // Enqueue tutorial overlay styles and script
    $tutorial_css = get_stylesheet_directory() . '/css/tutorial-overlay.css';
    if (file_exists($tutorial_css)) {
        wp_enqueue_style(
            'kop-tutorial-overlay-style',
            get_stylesheet_directory_uri() . '/css/tutorial-overlay.css',
            array('kop-data-form-style'),
            filemtime($tutorial_css)
        );
    }

    $tutorial_js = get_stylesheet_directory() . '/js/tutorial-overlay.js';
    if (file_exists($tutorial_js)) {
        wp_enqueue_script(
            'kop-tutorial-overlay-script',
            get_stylesheet_directory_uri() . '/js/tutorial-overlay.js',
            array('jquery'),
            filemtime($tutorial_js),
            true
        );
    }

    // Enqueue field tooltips script
    $tooltips_script = get_stylesheet_directory() . '/js/field-tooltips.js';
    if (file_exists($tooltips_script)) {
        wp_enqueue_script(
            'kop-field-tooltips',
            get_stylesheet_directory_uri() . '/js/field-tooltips.js',
            array('jquery', 'kop-tutorial-overlay-script'),
            filemtime($tooltips_script),
            true
        );
    }

    // Admin-only: Linked News Articles panel for the facility editor.
    if ($is_admin_template) {
        $admin_news_links_js = get_stylesheet_directory() . '/js/admin-news-links.js';
        if (file_exists($admin_news_links_js)) {
            wp_enqueue_script(
                'kop-admin-news-links',
                get_stylesheet_directory_uri() . '/js/admin-news-links.js',
                array(),
                filemtime($admin_news_links_js),
                true
            );
            wp_localize_script(
                'kop-admin-news-links',
                'KOP_AdminNewsLinks',
                array(
                    'facilitySearchUrl' => get_stylesheet_directory_uri() . '/api/facility-search.php',
                    'newsSearchUrl'     => get_stylesheet_directory_uri() . '/api/news-search.php',
                    'linkUrl'           => get_stylesheet_directory_uri() . '/api/link-news-to-facility.php',
                    'unlinkUrl'         => get_stylesheet_directory_uri() . '/api/unlink-news-from-facility.php',
                )
            );
        }
    }

    // Enqueue the toolbar stylesheet
    $toolbar_css = get_stylesheet_directory() . '/css/toolbar.css';
    if (file_exists($toolbar_css)) {
        wp_enqueue_style(
            'kop-toolbar-style',
            get_stylesheet_directory_uri() . '/css/toolbar.css',
            array('kop-data-form-style'),
            filemtime($toolbar_css)
        );
    }

        // Enqueue the new configuration module

        $config_module_relative_path = '/js/data-form-modules/config.js';

        $config_module_file_path = get_stylesheet_directory() . $config_module_relative_path;

        $config_module_uri = get_stylesheet_directory_uri() . $config_module_relative_path;

    

        wp_enqueue_script(

            'kop-form-config-script',

            $config_module_uri,

            array('jquery'), // It accesses window but doesn't depend on other form modules

            file_exists($config_module_file_path) ? filemtime($config_module_file_path) : time(),

            true

        );

    

        // Enqueue the new data normalizer module

        $normalizer_module_relative_path = '/js/data-form-modules/data-normalizer.js';

        $normalizer_module_file_path = get_stylesheet_directory() . $normalizer_module_relative_path;

        $normalizer_module_uri = get_stylesheet_directory_uri() . $normalizer_module_relative_path;

    

        wp_enqueue_script(

            'kop-data-normalizer-script',

            $normalizer_module_uri,

            array('jquery', 'referrer-form-script', 'transporter-form-script'), // Depends on referrer + transporter forms for create functions

            file_exists($normalizer_module_file_path) ? filemtime($normalizer_module_file_path) : time(),

            true

        );

    

        // Enqueue the new API module

        $api_module_relative_path = '/js/data-form-modules/api.js';

        $api_module_file_path = get_stylesheet_directory() . $api_module_relative_path;

        $api_module_uri = get_stylesheet_directory_uri() . $api_module_relative_path;

    

        wp_enqueue_script(

            'kop-api-script',

            $api_module_uri,

            array('jquery', 'kop-form-config-script', 'kop-data-normalizer-script', 'autocomplete-module-script'),

            file_exists($api_module_file_path) ? filemtime($api_module_file_path) : time(),

            true

        );

    

        // Enqueue location form

        $location_form_relative = '/js/data-form/location-form.js';

        $location_form_path = get_stylesheet_directory() . $location_form_relative;

        wp_enqueue_script(

            'location-form-script',

            get_stylesheet_directory_uri() . $location_form_relative,

            array('jquery'),

            file_exists($location_form_path) ? filemtime($location_form_path) : time(),

            true

        );

    

        // Enqueue referrer form

        $referrer_form_relative = '/js/data-form/referrer-form.js';

        $referrer_form_path = get_stylesheet_directory() . $referrer_form_relative;

        wp_enqueue_script(

            'referrer-form-script',

            get_stylesheet_directory_uri() . $referrer_form_relative,

            array('jquery', 'utilities-module-script', 'autocomplete-module-script'),

            file_exists($referrer_form_path) ? filemtime($referrer_form_path) : time(),

            true

        );



        // Enqueue transporter form

        $transporter_form_relative = '/js/data-form/transporter-form.js';

        $transporter_form_path = get_stylesheet_directory() . $transporter_form_relative;

        wp_enqueue_script(

            'transporter-form-script',

            get_stylesheet_directory_uri() . $transporter_form_relative,

            array('jquery', 'utilities-module-script', 'autocomplete-module-script'),

            file_exists($transporter_form_path) ? filemtime($transporter_form_path) : time(),

            true

        );

        // Enqueue mental health provider form (providers category)

        $provider_form_relative = '/js/data-form/provider-form.js';

        $provider_form_path = get_stylesheet_directory() . $provider_form_relative;

        wp_enqueue_script(

            'provider-form-script',

            get_stylesheet_directory_uri() . $provider_form_relative,

            array('jquery', 'utilities-module-script', 'autocomplete-module-script'),

            file_exists($provider_form_path) ? filemtime($provider_form_path) : time(),

            true

        );

        // Enqueue marketer form (marketing companies; api/lib-marketers.php)
        $marketer_form_relative = '/js/data-form/marketer-form.js';
        $marketer_form_path = get_stylesheet_directory() . $marketer_form_relative;
        wp_enqueue_script(
            'marketer-form-script',
            get_stylesheet_directory_uri() . $marketer_form_relative,
            array('jquery', 'utilities-module-script', 'autocomplete-module-script'),
            file_exists($marketer_form_path) ? filemtime($marketer_form_path) : time(),
            true
        );

        // Enqueue trade organization form (api/lib-tradeorgs.php)
        $tradeorg_form_relative = '/js/data-form/tradeorg-form.js';
        $tradeorg_form_path = get_stylesheet_directory() . $tradeorg_form_relative;
        wp_enqueue_script(
            'tradeorg-form-script',
            get_stylesheet_directory_uri() . $tradeorg_form_relative,
            array('jquery', 'utilities-module-script', 'autocomplete-module-script'),
            file_exists($tradeorg_form_path) ? filemtime($tradeorg_form_path) : time(),
            true
        );

    

        // Enqueue notes module

        $notes_module_relative = '/js/data-form/notes.js';

        $notes_module_path = get_stylesheet_directory() . $notes_module_relative;

        wp_enqueue_script(

            'notes-module-script',

            get_stylesheet_directory_uri() . $notes_module_relative,

            array('jquery'),

            file_exists($notes_module_path) ? filemtime($notes_module_path) : time(),

            true

        );

    

                // Enqueue report config

    

                $report_config_relative = '/js/data-form/report-config.js';

    

                $report_config_path = get_stylesheet_directory() . $report_config_relative;

    

                wp_enqueue_script(

    

                    'kop-report-config',

    

                    get_stylesheet_directory_uri() . $report_config_relative,

    

                    array(),

    

                    file_exists($report_config_path) ? filemtime($report_config_path) : time(),

    

                    true

    

                );

    

        

    

                // Enqueue report generator

    

                $report_generator_relative = '/js/data-form/data-report-generator.js';

    

                $report_generator_path = get_stylesheet_directory() . $report_generator_relative;
                kop_enqueue_shared_facility_ui();

    

                wp_enqueue_script(

    

                    'data-report-generator',

    

                    get_stylesheet_directory_uri() . $report_generator_relative,

    

                    array('jquery', 'kop-report-config', 'kop-facility-resources'),

    

                    file_exists($report_generator_path) ? filemtime($report_generator_path) : time(),

    

                    true

    

                );

    

        // Enqueue project module

        $project_module_relative_path = '/js/data-form-modules/project.js';

        $project_module_file_path = get_stylesheet_directory() . $project_module_relative_path;

        $project_module_uri = get_stylesheet_directory_uri() . $project_module_relative_path;

    

        wp_enqueue_script(

            'kop-project-script',

            $project_module_uri,

            array('jquery', 'kop-api-script'),

            file_exists($project_module_file_path) ? filemtime($project_module_file_path) : time(),

            true

        );

    

        // Enqueue UI modules

        /*

        $ui_modules = ['tab-manager', 'form-population', 'event-handlers'];

        $ui_deps = ['jquery', 'kop-form-config-script', 'kop-project-script'];

    

        foreach ($ui_modules as $module) {

            $module_relative_path = "/js/data-form-modules/ui.{$module}.js";

            $module_file_path = get_stylesheet_directory() . $module_relative_path;

            $module_uri = get_stylesheet_directory_uri() . $module_relative_path;

    

            wp_enqueue_script(

                "kop-ui-{$module}-script",

                $module_uri,

                $ui_deps,

                file_exists($module_file_path) ? filemtime($module_file_path) : time(),

                true

            );

            $ui_deps[] = "kop-ui-{$module}-script"; // Each subsequent module depends on previous ones

        }

        */

        

        // Enqueue UI Render module (Core dependency)

        $ui_render_path = '/js/data-form-modules/ui-render.js';

        $ui_render_file = get_stylesheet_directory() . $ui_render_path;

        $ui_render_uri = get_stylesheet_directory_uri() . $ui_render_path;

        

        wp_enqueue_script(

            'kop-ui-render-script',

            $ui_render_uri,

            array('jquery', 'autocomplete-module-script'),

            file_exists($ui_render_file) ? filemtime($ui_render_file) : time(),

            true

        );

    

        // Enqueue UI State module (project status panels + referrer relabeling).
        // Depends on utilities.js for window.escapeHtmlForAttr.
        $ui_state_relative_path = '/js/data-form-modules/ui-state.js';
        $ui_state_file_path = get_stylesheet_directory() . $ui_state_relative_path;
        $ui_state_uri = get_stylesheet_directory_uri() . $ui_state_relative_path;

        wp_enqueue_script(
            'kop-ui-state-script',
            $ui_state_uri,
            array('jquery', 'utilities-module-script'),
            file_exists($ui_state_file_path) ? filemtime($ui_state_file_path) : time(),
            true
        );

        $ui_deps = ['jquery', 'kop-form-config-script', 'kop-project-script', 'kop-ui-render-script', 'autocomplete-module-script'];



        // Enqueue UI Events module
        $ui_events_relative_path = '/js/data-form-modules/ui-events.js';
        $ui_events_file_path = get_stylesheet_directory() . $ui_events_relative_path;
        $ui_events_uri = get_stylesheet_directory_uri() . $ui_events_relative_path;

        wp_enqueue_script(
            'kop-ui-events-script',
            $ui_events_uri,
            array('jquery', 'kop-form-config-script'),
            file_exists($ui_events_file_path) ? filemtime($ui_events_file_path) : time(),
            true
        );

        // Enqueue UI Actions module (toolbar button handlers)
        $ui_actions_relative_path = '/js/data-form-modules/ui-actions.js';
        $ui_actions_file_path = get_stylesheet_directory() . $ui_actions_relative_path;
        $ui_actions_uri = get_stylesheet_directory_uri() . $ui_actions_relative_path;

        wp_enqueue_script(
            'kop-ui-actions-script',
            $ui_actions_uri,
            array('jquery', 'kop-ui-render-script'),
            file_exists($ui_actions_file_path) ? filemtime($ui_actions_file_path) : time(),
            true
        );

        // Enqueue Data Search module
        $data_search_relative_path = '/js/data-form/data-search.js';
        $data_search_file_path = get_stylesheet_directory() . $data_search_relative_path;
        $data_search_uri = get_stylesheet_directory_uri() . $data_search_relative_path;

        wp_enqueue_script(
            'kop-data-search-script',
            $data_search_uri,
            array('jquery', 'kop-ui-render-script'),
            file_exists($data_search_file_path) ? filemtime($data_search_file_path) : time(),
            true
        );

        $data_page_relative_path = '/js/data-form-modules/data-page.js';

        $data_page_file_path = get_stylesheet_directory() . $data_page_relative_path;

        $data_page_uri = get_stylesheet_directory_uri() . $data_page_relative_path;



        wp_enqueue_script(

            'kop-data-page-script',

            $data_page_uri,

            array_merge($ui_deps, ['kop-ui-render-script', 'kop-ui-events-script']), // Ensure UI Render and UI Events are dependencies

            file_exists($data_page_file_path) ? filemtime($data_page_file_path) : time(),

            true

        );



        // Enqueue the new admin data page module (if on admin page)

        if ($is_admin_template) {

            $admin_page_relative_path = '/js/data-form-modules/admin-data-page.js';

            $admin_page_file_path = get_stylesheet_directory() . $admin_page_relative_path;

            $admin_page_uri = get_stylesheet_directory_uri() . $admin_page_relative_path;



                    wp_enqueue_script(



                        'kop-admin-data-page-script',



                        $admin_page_uri,



                        array_merge($ui_deps, ['data-report-generator', 'kop-ui-render-script', 'kop-data-page-script']),



                        file_exists($admin_page_file_path) ? filemtime($admin_page_file_path) : time(),



                        true



                    );

            // Survivor Testimony section (js/data-form/testimony.js).
            $testimony_path = get_stylesheet_directory() . '/js/data-form/testimony.js';
            wp_enqueue_script(
                'kop-testimony',
                get_stylesheet_directory_uri() . '/js/data-form/testimony.js',
                array('kop-admin-data-page-script'),
                file_exists($testimony_path) ? filemtime($testimony_path) : time(),
                true
            );

            // ?submission=<id> opens a pending data submission in this form
            // (js/data-form/submission-editor.js); saves go to the submission.
            $submission_editor_path = get_stylesheet_directory() . '/js/data-form/submission-editor.js';
            wp_enqueue_script(
                'kop-submission-editor',
                get_stylesheet_directory_uri() . '/js/data-form/submission-editor.js',
                array('kop-admin-data-page-script'),
                file_exists($submission_editor_path) ? filemtime($submission_editor_path) : time(),
                true
            );
            wp_localize_script('kop-submission-editor', 'KOP_SUBMISSION_EDITOR', array(
                'manageApi'      => get_stylesheet_directory_uri() . '/api/manage-submissions.php',
                'processEditApi' => get_stylesheet_directory_uri() . '/api/process-edit.php',
                'reviewUrl'      => function_exists('kop_submissions_review_url') ? kop_submissions_review_url('data') : '',
            ));

        }

    

        
        // Enqueue custom modals CSS
        $custom_modals_css = get_stylesheet_directory() . '/css/custom-modals.css';
        if (file_exists($custom_modals_css)) {
            wp_enqueue_style(
                'kop-custom-modals-style',
                get_stylesheet_directory_uri() . '/css/custom-modals.css',
                array('kop-data-form-style'),
                filemtime($custom_modals_css)
            );
        }

        // Enqueue custom modals JS (modern UI replacement for alert/confirm)
        $custom_modals_relative = '/js/data-form/custom-modals.js';
        $custom_modals_path = get_stylesheet_directory() . $custom_modals_relative;

        if (file_exists($custom_modals_path)) {
            wp_enqueue_script(
                'kop-custom-modals',
                get_stylesheet_directory_uri() . $custom_modals_relative,
                array('jquery'),
                filemtime($custom_modals_path),
                true
            );
        }

        // Enqueue legacy script to handle remaining functionality until fully migrated

    

                $legacy_script_relative = '/js/data-form/data-form.v4.js';



                $legacy_script_path = get_stylesheet_directory() . $legacy_script_relative;



                wp_enqueue_script(



                    'data-form-legacy',



                    get_stylesheet_directory_uri() . $legacy_script_relative,



                    array('jquery', 'utilities-module-script', 'autocomplete-module-script', 'location-form-script', 'referrer-form-script', 'transporter-form-script', 'provider-form-script', 'marketer-form-script', 'tradeorg-form-script', 'notes-module-script', 'data-report-generator', 'kop-ui-render-script', 'kop-ui-state-script', 'kop-ui-events-script', 'kop-project-script', 'kop-ui-actions-script', 'kop-data-search-script', 'kop-custom-modals'),



                    file_exists($legacy_script_path) ? filemtime($legacy_script_path) : time(),



                    true



                );

    

        

    

            // Enqueue data toolbar script

    

            $toolbar_script_relative = '/js/data-form/data-toolbar.js';

    

            $toolbar_script_path = get_stylesheet_directory() . $toolbar_script_relative;

    

            wp_enqueue_script(

    

                'kop-data-toolbar-script',

    

                get_stylesheet_directory_uri() . $toolbar_script_relative,

    

                array('jquery', 'data-form-legacy'),

    

                file_exists($toolbar_script_path) ? filemtime($toolbar_script_path) : time(),

    

                true

    

            );

            // Both forms: resources.* boxes the media library proves are ticked and locked (js/data-form/library-resources.js).
            $library_resources_js = get_stylesheet_directory() . '/js/data-form/library-resources.js';
            if (file_exists($library_resources_js)) {
                wp_enqueue_script('kop-library-resources', get_stylesheet_directory_uri() . '/js/data-form/library-resources.js', array('data-form-legacy'), filemtime($library_resources_js), true);
            }

            // Public form only: the guided start in front of the full form.
            if (!$is_admin_template) {
                $wizard_js = get_stylesheet_directory() . '/js/data-form/data-wizard.js';
                $wizard_css = get_stylesheet_directory() . '/css/data-wizard.css';
                if (file_exists($wizard_css)) {
                    wp_enqueue_style('kop-data-wizard', get_stylesheet_directory_uri() . '/css/data-wizard.css', array('kop-data-form-style'), filemtime($wizard_css));
                }
                if (file_exists($wizard_js)) {
                    wp_enqueue_script('kop-data-wizard', get_stylesheet_directory_uri() . '/js/data-form/data-wizard.js', array('data-form-legacy', 'kop-data-toolbar-script'), filemtime($wizard_js), true);
                    // "Short on time? Answer a few questions instead" links to /questions/.
                    wp_add_inline_script('kop-data-wizard', 'window.kopWizardConfig = ' . wp_json_encode(array('questionsUrl' => home_url('/questions/'))) . ';', 'before');
                }
            }

    

        

    

            $data_form_config = array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'restUrl' => esc_url_raw(rest_url('kop/v1/')),
                'nonce' => wp_create_nonce('wp_rest'),
                'isAdmin' => current_user_can('manage_options'),
                'isMockData' => false,
                'mode' => $is_admin_template ? 'admin' : 'suggestions',
                'api' => array(
                    'root' => esc_url_raw(rest_url('kop/v1/')),
                    'nonce' => wp_create_nonce('wp_rest')
                ),
                'endpoints' => array(
                    'SAVE_PROJECT' => get_stylesheet_directory_uri() . '/api/save-master.php',
                    'SAVE_SUGGESTION' => get_stylesheet_directory_uri() . '/api/save-suggestion.php',
                    'LOAD_PROJECTS' => get_stylesheet_directory_uri() . '/api/get-master-data.php',
                    'AUTOCOMPLETE' => get_stylesheet_directory_uri() . '/api/get-autocomplete.php'
                )
            );

            wp_localize_script(
                'db-form-loader',
                'KOP_DATA_FORM_CONFIG',
                $data_form_config
            );

            wp_localize_script(

                'kop-form-config-script',

                'dataFormConfig',
                $data_form_config
            );
        }
add_action('wp_enqueue_scripts', 'enqueue_data_form_script');

/**
 * Enqueue assets for the News Processor page.
 */
function enqueue_news_processor_scripts() {
    // Only run on the news processor page template
    if (!is_page_template('page-news-processor.php') && !is_page_template('templates/page-news-processor.php')) {
        return;
    }

    $theme_uri = get_stylesheet_directory_uri();
    $theme_dir = get_stylesheet_directory();

    // Enqueue Styles
    $style_path = '/css/news-processor.css';
    if (file_exists($theme_dir . $style_path)) {
        wp_enqueue_style(
            'news-processor-styles',
            $theme_uri . $style_path,
            array('kop-colors'),
            filemtime($theme_dir . $style_path)
        );
    }

    // Enqueue Scripts
    $script_path = '/js/news-processor.js';
    if (file_exists($theme_dir . $script_path)) {
        wp_enqueue_script(
            'news-processor-script',
            $theme_uri . $script_path,
            array('jquery'),
            filemtime($theme_dir . $script_path),
            true
        );

        // Localize script with API details
        wp_localize_script(
            'news-processor-script',
            'KOP_NewsProcessor_Settings',
            array(
                'apiUrl' => $theme_uri . '/api/process-news-ai.php',
                'submissionUrl' => $theme_uri . '/api/save-news-submission.php',
                'savedValuesUrl' => $theme_uri . '/api/saved-values.php',
                'duplicateCheckUrl' => $theme_uri . '/api/check-duplicate-url.php',
                'facilitySearchUrl' => $theme_uri . '/api/facility-search.php',
                'nonce' => wp_create_nonce('news_processor_nonce')
            )
        );
    }
}
add_action('wp_enqueue_scripts', 'enqueue_news_processor_scripts');

/**
 * Guided tours for the contribution tools that don't bundle their own
 * (js/tool-tutorials.js): the News Processor, the lawsuit and legislation
 * submission forms, and any page carrying the anonymous document portal
 * shortcode. The data form and wiki editor keep their existing tutorials.
 */
function kop_enqueue_tool_tutorials() {
    $tour_templates = [
        'page-news-processor.php',
        'templates/page-news-processor.php',
        'templates/page-submit-legislation.php',
        'templates/page-submit-lawsuit.php',
    ];
    global $post;
    $has_portal = is_a($post, 'WP_Post') && has_shortcode($post->post_content, 'anonymous_doc_portal');
    // /questions/ is a rewrite route with no page template (inc/questions.php).
    $is_questions = function_exists('kop_q_is_page') && kop_q_is_page();
    if (!is_page_template($tour_templates) && !$has_portal && !$is_questions) {
        return;
    }

    $theme_uri = get_stylesheet_directory_uri();
    $theme_dir = get_stylesheet_directory();

    if (file_exists($theme_dir . '/css/tutorial-overlay.css')) {
        wp_enqueue_style(
            'kop-tutorial-overlay-style',
            $theme_uri . '/css/tutorial-overlay.css',
            array(),
            filemtime($theme_dir . '/css/tutorial-overlay.css')
        );
    }
    if (file_exists($theme_dir . '/js/tutorial-overlay.js')) {
        wp_enqueue_script(
            'kop-tutorial-overlay-script',
            $theme_uri . '/js/tutorial-overlay.js',
            array('jquery'),
            filemtime($theme_dir . '/js/tutorial-overlay.js'),
            true
        );
    }
    if (file_exists($theme_dir . '/js/tool-tutorials.js')) {
        wp_enqueue_script(
            'kop-tool-tutorials',
            $theme_uri . '/js/tool-tutorials.js',
            array('kop-tutorial-overlay-script'),
            filemtime($theme_dir . '/js/tool-tutorials.js'),
            true
        );
    }
}
add_action('wp_enqueue_scripts', 'kop_enqueue_tool_tutorials');

/**
 * Enqueue scripts for TTI Program Index page
 */
function enqueue_tti_processor_scripts() {
    if (!is_page_template('page-tti-program-index.php') && !is_page_template('templates/page-tti-program-index.php')) {
        return;
    }

    $theme_uri = get_stylesheet_directory_uri();
    $theme_dir = get_stylesheet_directory();

    // Styles
    wp_enqueue_style(
        'kop-skeleton',
        $theme_uri . '/css/skeleton.css',
        array('kop-colors'),
        file_exists($theme_dir . '/css/skeleton.css') ? filemtime($theme_dir . '/css/skeleton.css') : time()
    );
    wp_enqueue_style(
        'tti-program-index-styles',
        $theme_uri . '/css/tti-program-index.css',
        array('kadence-parent-style', 'kop-colors'),
        file_exists($theme_dir . '/css/tti-program-index.css') ? filemtime($theme_dir . '/css/tti-program-index.css') : time()
    );

    // Document library styles (used by FileBird folder render in TTI index)
    $doc_style_path = '/css/document-library.css';
    if (file_exists($theme_dir . $doc_style_path)) {
        wp_enqueue_style(
            'kop-document-library-style',
            $theme_uri . $doc_style_path,
            array('kop-colors', 'tti-program-index-styles'),
            filemtime($theme_dir . $doc_style_path) . '-6'
        );
    }

    wp_enqueue_script(
        'kop-facility-merge',
        $theme_uri . '/js/facility-merge.js',
        array(),
        file_exists($theme_dir . '/js/facility-merge.js') ? filemtime($theme_dir . '/js/facility-merge.js') : time(),
        true
    );

    // Per-entry "Submit info" mini-form (delegated click handler; also used on
    // state pages and the location/referrer/transporter indexes)
    wp_enqueue_script(
        'kop-submit-info',
        $theme_uri . '/js/submit-info.js',
        array(),
        file_exists($theme_dir . '/js/submit-info.js') ? filemtime($theme_dir . '/js/submit-info.js') : time(),
        true
    );

    // Unified display script (shows all database fields) - standalone, no dependencies
    kop_enqueue_shared_facility_ui();

    wp_enqueue_script(
        'tti-program-index-script',
        $theme_uri . '/js/tti-program-index.js',
        array('jquery', 'kop-facility-merge', 'kop-facility-resources', 'kop-program-links'),
        file_exists($theme_dir . '/js/tti-program-index.js') ? filemtime($theme_dir . '/js/tti-program-index.js') : time(),
        true
    );

    // The "By location" tab (was the separate /location-index/ page). Its
    // config (locationConfig, locationIndexConfig) is inline in the template.
    // It shares the parent company tab's data load (window.kopDirectoryData)
    // and document modal, so js/document-library.js is not loaded here: its
    // click handler opened a second modal over the index's own.
    wp_enqueue_script(
        'kop-location-index',
        $theme_uri . '/js/location-index.js',
        array('kop-facility-merge', 'kop-submit-info', 'kop-facility-resources', 'kop-program-links', 'tti-program-index-script'),
        file_exists($theme_dir . '/js/location-index.js') ? filemtime($theme_dir . '/js/location-index.js') : time(),
        true
    );

    // Build dataset URLs
    $rest_endpoint = esc_url_raw(rest_url('kop/v1/facilities'));
    $api_endpoint = $theme_uri . '/api/get-master-data.php';

    $json_sources = array($rest_endpoint, $api_endpoint);

    // Localize facilitiesConfig for the script
    wp_localize_script(
        'tti-program-index-script',
        'facilitiesConfig',
        array(
            'jsonDataUrl' => $rest_endpoint,
            'jsonFileUrls' => $json_sources
        )
    );

    // Additional config
    wp_localize_script(
        'tti-program-index-script',
        'ttiIndexConfig',
        array(
            'isAdmin' => current_user_can('manage_options'),
            'restUrl' => esc_url_raw(rest_url('kop/v1/'))
        )
    );

    // Guided tour (js/program-index-tutorial.js) on the shared overlay.
    kop_enqueue_tour('kop-program-index-tutorial', '/js/program-index-tutorial.js', array('tti-program-index-script', 'kop-location-index'));
}
add_action('wp_enqueue_scripts', 'enqueue_tti_processor_scripts');

/**
 * Loads the shared tutorial overlay (css + class) and one page's tour script
 * (public pages; the tour script guards on its own page's markup).
 */
function kop_enqueue_tour($handle, $rel, $deps = array()) {
    $theme_dir = get_stylesheet_directory();
    $theme_uri = get_stylesheet_directory_uri();
    if (!file_exists($theme_dir . '/css/tutorial-overlay.css') || !file_exists($theme_dir . '/js/tutorial-overlay.js') || !file_exists($theme_dir . $rel)) {
        return;
    }
    wp_enqueue_style('kop-tutorial-overlay-style', $theme_uri . '/css/tutorial-overlay.css', array(), filemtime($theme_dir . '/css/tutorial-overlay.css'));
    wp_enqueue_script('kop-tutorial-overlay-script', $theme_uri . '/js/tutorial-overlay.js', array('jquery'), filemtime($theme_dir . '/js/tutorial-overlay.js'), true);
    wp_enqueue_script($handle, $theme_uri . $rel, array_merge(array('kop-tutorial-overlay-script'), $deps), filemtime($theme_dir . $rel), true);
}

/**
 * Enqueue the wiki editor generator assets when its template is used.
 */
function kop_enqueue_wiki_editor_assets() {
    if (!is_page_template('page-wiki-editor.php') && !is_page_template('templates/page-wiki-editor.php')) {
        return;
    }

    kop_enqueue_autocomplete_dependencies();

    $style_relative = '/css/wiki-editor.css';
    $style_path = get_stylesheet_directory() . $style_relative;
    wp_enqueue_style(
        'kop-wiki-editor-style',
        get_stylesheet_directory_uri() . $style_relative,
        array('kop-colors'),
        file_exists($style_path) ? filemtime($style_path) : time()
    );

    // Enqueue auto-linker first (wiki-editor depends on it)
    $autolinker_relative = '/js/auto-linker.js';
    $autolinker_path = get_stylesheet_directory() . $autolinker_relative;
    wp_enqueue_script(
        'kop-auto-linker-script',
        get_stylesheet_directory_uri() . $autolinker_relative,
        array(),
        file_exists($autolinker_path) ? filemtime($autolinker_path) : time(),
        true
    );
    wp_localize_script(
        'kop-auto-linker-script',
        'autoLinkerSettings',
        array(
            'basePath' => get_stylesheet_directory_uri() . '/js/data/reddit-wiki'
        )
    );

    // Enqueue wiki-parser (wiki-editor depends on it)
    $parser_relative = '/js/wiki-parser.js';
    $parser_path = get_stylesheet_directory() . $parser_relative;
    wp_enqueue_script(
        'kop-wiki-parser-script',
        get_stylesheet_directory_uri() . $parser_relative,
        array(),
        file_exists($parser_path) ? filemtime($parser_path) : time(),
        true
    );

    // Enqueue wiki-generation (wiki-editor depends on it)
    $generation_relative = '/js/wiki-generation.js';
    $generation_path = get_stylesheet_directory() . $generation_relative;
    wp_enqueue_script(
        'kop-wiki-generation-script',
        get_stylesheet_directory_uri() . $generation_relative,
        array('kop-wiki-parser-script'),
        file_exists($generation_path) ? filemtime($generation_path) : time(),
        true
    );
    // Every known other name and nickname of a person, for the staff check (inc/name-variants.php).
    if (function_exists('kop_name_variants_data')) {
        wp_add_inline_script('kop-wiki-generation-script', 'window.KOP_NAME_VARIANTS = ' . wp_json_encode(kop_name_variants_data()) . ';', 'before');
    }

    // FileBird folder browser (shared) — load before the picker that uses it.
    kop_enqueue_filebird_folder_browser();

    // Program picker popup styles + module (must load before wiki-editor.js).
    $picker_style_relative = '/css/wiki-program-picker.css';
    $picker_style_path = get_stylesheet_directory() . $picker_style_relative;
    if (file_exists($picker_style_path)) {
        wp_enqueue_style(
            'kop-wiki-program-picker-style',
            get_stylesheet_directory_uri() . $picker_style_relative,
            array('kop-colors'),
            filemtime($picker_style_path)
        );
    }

    $picker_script_relative = '/js/wiki-program-picker.js';
    $picker_script_path = get_stylesheet_directory() . $picker_script_relative;
    wp_enqueue_script(
        'kop-wiki-program-picker-script',
        get_stylesheet_directory_uri() . $picker_script_relative,
        array('kop-filebird-folder-browser-script'),
        file_exists($picker_script_path) ? filemtime($picker_script_path) : time(),
        true
    );

    $script_relative = '/js/wiki-editor.js';
    $script_path = get_stylesheet_directory() . $script_relative;
    wp_enqueue_script(
        'kop-wiki-editor-script',
        get_stylesheet_directory_uri() . $script_relative,
        array('kop-auto-linker-script', 'kop-wiki-parser-script', 'kop-wiki-generation-script', 'autocomplete-module-script', 'kop-wiki-program-picker-script'),
        file_exists($script_path) ? filemtime($script_path) : time(),
        true
    );
    wp_localize_script(
        'kop-wiki-editor-script',
        'wikiEditorSettings',
        array(
            'isAdmin' => current_user_can('manage_options'),
            'nonce' => wp_create_nonce('kop_wiki_editor'),
            'saveApi' => get_stylesheet_directory_uri() . '/api/save-wiki-submission.php',
            'stubsApi' => get_stylesheet_directory_uri() . '/api/wiki-stubs.php',
            'redditDiffApi' => get_stylesheet_directory_uri() . '/api/wiki-reddit-diff.php',
            'facilitySearchUrl' => get_stylesheet_directory_uri() . '/api/facility-search.php',
            'facilityPickerApi' => get_stylesheet_directory_uri() . '/api/facility-picker.php',
            'foldersUrl' => rest_url('kop/v1/folders'),
            'markdownBaseUrl' => get_stylesheet_directory_uri() . '/markdown_output/'
        )
    );

    // Shared tutorial overlay (class + styles) and the wiki-editor tour steps.
    $tutorial_css = get_stylesheet_directory() . '/css/tutorial-overlay.css';
    if (file_exists($tutorial_css)) {
        wp_enqueue_style(
            'kop-tutorial-overlay-style',
            get_stylesheet_directory_uri() . '/css/tutorial-overlay.css',
            array('kop-wiki-editor-style'),
            filemtime($tutorial_css)
        );
    }

    $tutorial_js = get_stylesheet_directory() . '/js/tutorial-overlay.js';
    if (file_exists($tutorial_js)) {
        wp_enqueue_script(
            'kop-tutorial-overlay-script',
            get_stylesheet_directory_uri() . '/js/tutorial-overlay.js',
            array('jquery'),
            filemtime($tutorial_js),
            true
        );
    }

    $wiki_tutorial_js = get_stylesheet_directory() . '/js/wiki-editor-tutorial.js';
    if (file_exists($wiki_tutorial_js)) {
        wp_enqueue_script(
            'kop-wiki-editor-tutorial-script',
            get_stylesheet_directory_uri() . '/js/wiki-editor-tutorial.js',
            array('kop-tutorial-overlay-script'),
            filemtime($wiki_tutorial_js),
            true
        );
    }
}
add_action('wp_enqueue_scripts', 'kop_enqueue_wiki_editor_assets');

/**
 * Bug reporter widget: floating "Report a problem" button + modal, loaded
 * site-wide on the front end so every feature is covered — the public data
 * form, the anonymous document portal (shortcode pages a template check
 * would miss), state report pages, the program index, and everything else.
 * Auto-captures recent JS/API errors so reports arrive with technical
 * context. Exclude a page via:
 *   add_filter('kop_bug_reporter_enabled', fn($on) => !is_page('slug') && $on);
 */
function kop_enqueue_bug_reporter() {
    if (is_embed() || !apply_filters('kop_bug_reporter_enabled', true)) {
        return;
    }

    $css_rel = '/css/bug-reporter.css';
    $css_path = get_stylesheet_directory() . $css_rel;
    if (file_exists($css_path)) {
        wp_enqueue_style(
            'kop-bug-reporter-style',
            get_stylesheet_directory_uri() . $css_rel,
            array('kop-colors'),
            filemtime($css_path)
        );
    }

    $js_rel = '/js/bug-reporter.js';
    $js_path = get_stylesheet_directory() . $js_rel;
    wp_enqueue_script(
        'kop-bug-reporter-script',
        get_stylesheet_directory_uri() . $js_rel,
        array(),
        file_exists($js_path) ? filemtime($js_path) : time(),
        true
    );
    wp_localize_script(
        'kop-bug-reporter-script',
        'kopBugReporterSettings',
        array(
            'endpoint' => get_stylesheet_directory_uri() . '/api/save-bug-report.php',
            // Mailto fallback shown if the API is unreachable. Defaults to the
            // site admin email (the same address bug notifications go to).
            // Note: this appears in the page source, so use an address that's
            // OK being public. Override or disable via:
            //   add_filter('kop_bug_reporter_fallback_email', fn() => 'you@example.org');
            'fallbackEmail' => apply_filters('kop_bug_reporter_fallback_email', get_option('admin_email')),
        )
    );
}
add_action('wp_enqueue_scripts', 'kop_enqueue_bug_reporter');

/**
 * Global search bar: floating button + overlay, loaded site-wide on the front
 * end. One box queries every database at once (master tables, wiki, news,
 * inspections, documents, addresses, pages) via the kop/v1/global-search REST
 * endpoint (inc/global-search.php). Opens with the button, "/" or Ctrl+K.
 * Exclude a page via:
 *   add_filter('kop_global_search_enabled', fn($on) => !is_page('slug') && $on);
 */
function kop_enqueue_global_search() {
    if (is_embed() || !apply_filters('kop_global_search_enabled', true)) {
        return;
    }

    $css_rel = '/css/global-search.css';
    $css_path = get_stylesheet_directory() . $css_rel;
    if (file_exists($css_path)) {
        wp_enqueue_style(
            'kop-global-search-style',
            get_stylesheet_directory_uri() . $css_rel,
            array('kop-colors'),
            filemtime($css_path)
        );
    }

    $js_rel = '/js/global-search.js';
    $js_path = get_stylesheet_directory() . $js_rel;
    wp_enqueue_script(
        'kop-global-search-script',
        get_stylesheet_directory_uri() . $js_rel,
        array(),
        file_exists($js_path) ? filemtime($js_path) : time(),
        true
    );
    wp_localize_script(
        'kop-global-search-script',
        'KOP_GLOBAL_SEARCH',
        array(
            'endpoint' => esc_url_raw(rest_url('kop/v1/global-search')),
            // Lets the endpoint recognize logged-in admins (adds the
            // suggested-edits group); harmless for anonymous visitors.
            'nonce'    => wp_create_nonce('wp_rest'),
            'minChars' => 2,
            // Shown before anything is typed (inc/site-map.php).
            'quickLinks' => function_exists('kop_site_map_quick_links')
                ? array_map(function ($l) { return array('label' => $l['label'], 'note' => $l['note'], 'url' => $l['url']); }, kop_site_map_quick_links())
                : array(),
            'siteMapUrl' => function_exists('kop_site_map_url') ? kop_site_map_url() : '',
        )
    );
}
add_action('wp_enqueue_scripts', 'kop_enqueue_global_search');

/**
 * Enqueue the reusable FileBird folder browser (modal). Idempotent — safe to
 * call from multiple page-specific enqueue functions.
 */
function kop_enqueue_filebird_folder_browser() {
    $css_rel = '/css/filebird-folder-browser.css';
    $css_path = get_stylesheet_directory() . $css_rel;
    if (file_exists($css_path)) {
        wp_enqueue_style(
            'kop-filebird-folder-browser-style',
            get_stylesheet_directory_uri() . $css_rel,
            array('kop-colors'),
            filemtime($css_path)
        );
    }
    $js_rel = '/js/filebird-folder-browser.js';
    $js_path = get_stylesheet_directory() . $js_rel;
    wp_enqueue_script(
        'kop-filebird-folder-browser-script',
        get_stylesheet_directory_uri() . $js_rel,
        array(),
        file_exists($js_path) ? filemtime($js_path) : time(),
        true
    );
}

/**
 * Enqueue the docked document-viewer panel on the editor pages so users can
 * read FileBird documents while filling in the form (easy copy/paste).
 */
function kop_enqueue_document_viewer_panel() {
    $is_wiki = is_page_template('page-wiki-editor.php')
        || is_page_template('templates/page-wiki-editor.php');
    $is_data = is_page_template('page-admin-data.php')
        || is_page_template('templates/page-admin-data.php')
        || is_page_template('child/page-admin-data.php')
        || is_page_template('templates/data-form-admin.php')
        || is_page('admin-data')
        || is_page('tti-admin-data')
        // Public data form too (open data project — nothing to hide).
        || is_page_template('page-data.php')
        || is_page_template('templates/page-data.php')
        || is_page_template('child/page-data.php')
        || is_page_template('templates/data-form-public.php')
        || is_page('data')
        || is_page('tti-data');

    if (!$is_wiki && !$is_data) {
        return;
    }

    // Reuses the folder browser to pick a folder.
    kop_enqueue_filebird_folder_browser();

    $css_rel = '/css/document-viewer-panel.css';
    $css_path = get_stylesheet_directory() . $css_rel;
    if (file_exists($css_path)) {
        wp_enqueue_style(
            'kop-document-viewer-panel',
            get_stylesheet_directory_uri() . $css_rel,
            array('kop-colors'),
            filemtime($css_path)
        );
    }

    $js_rel = '/js/document-viewer-panel.js';
    $js_path = get_stylesheet_directory() . $js_rel;
    wp_enqueue_script(
        'kop-document-viewer-panel',
        get_stylesheet_directory_uri() . $js_rel,
        array('kop-filebird-folder-browser-script'),
        file_exists($js_path) ? filemtime($js_path) : time(),
        true
    );
    wp_localize_script(
        'kop-document-viewer-panel',
        'kopDocViewer',
        array(
            'foldersUrl' => rest_url('kop/v1/folders'),
            'restBase'   => rest_url('kop/v1/'),
        )
    );
}
add_action('wp_enqueue_scripts', 'kop_enqueue_document_viewer_panel');

function kop_enqueue_document_library_assets() {
    // Check if we are on a page with document library shortcodes
    global $post;
    if (is_a($post, 'WP_Post') && (
        has_shortcode($post->post_content, 'filebird_library') || 
        has_shortcode($post->post_content, 'kop_document_library') || 
        has_shortcode($post->post_content, 'filebird_folder') ||
        has_shortcode($post->post_content, 'kop_folder') ||
        has_shortcode($post->post_content, 'kop_document') ||
        is_page('document-library') ||
        is_page_template('templates/page-document-folder.php') ||
        is_page_template('templates/page-document-archive.php')
    )) {
        
        $theme_uri = get_stylesheet_directory_uri();
        $theme_dir = get_stylesheet_directory();

        // Enqueue Styles
        $style_path = '/css/document-library.css';
        if (file_exists($theme_dir . $style_path)) {
            wp_enqueue_style(
                'kop-document-library-style',
                $theme_uri . $style_path,
                array('kop-colors'),
                filemtime($theme_dir . $style_path)
            );
        }

        // Enqueue Scripts
        $script_path = '/js/document-library.js';
        if (file_exists($theme_dir . $script_path)) {
            wp_enqueue_script(
                'kop-document-library-script',
                $theme_uri . $script_path,
                array('jquery'),
                filemtime($theme_dir . $script_path),
                true
            );

            // Localize script
            wp_localize_script(
                'kop-document-library-script',
                'docLibraryConfig',
                array(
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('kop_doc_library_nonce')
                )
            );
        }
    }
}
add_action('wp_enqueue_scripts', 'kop_enqueue_document_library_assets');

/**
 * Document Archive (templates/page-document-archive.php): its own layout, the
 * breadcrumb trail, and the A to Z filter. The folder listings and document
 * viewer come from kop_enqueue_document_library_assets() above.
 */
function kop_enqueue_document_archive_assets() {
    if (!is_page_template('templates/page-document-archive.php')) {
        return;
    }
    $dir = get_stylesheet_directory();
    $uri = get_stylesheet_directory_uri();
    foreach (array('kop-trail' => '/css/trail.css', 'kop-document-archive' => '/css/document-archive.css') as $handle => $rel) {
        if (file_exists($dir . $rel)) {
            wp_enqueue_style($handle, $uri . $rel, array('kop-colors'), filemtime($dir . $rel));
        }
    }
    if (file_exists($dir . '/js/document-archive.js')) {
        wp_enqueue_script('kop-document-archive', $uri . '/js/document-archive.js', array(), filemtime($dir . '/js/document-archive.js'), true);
    }
}
add_action('wp_enqueue_scripts', 'kop_enqueue_document_archive_assets');

/**
 * True when the current singular page uses one of the given child templates
 * (WordPress may store the slug with or without the templates/ prefix).
 */
function kop_page_uses_template($names) {
    foreach ((array) $names as $name) {
        if (is_page_template($name) || is_page_template('templates/' . $name)) {
            return true;
        }
    }
    return false;
}

/**
 * Assets for the templates that used to print raw <link>/<script> tags with
 * ?v=time(). That defeated browser and LiteSpeed caching on every request
 * and, for the stylesheets, caused a flash of unstyled content because the
 * tag sat in the body. Styles now load in the head with a filemtime version
 * and scripts in the footer, which still runs after the inline window.*Config
 * objects the templates print in the body.
 */
function kop_enqueue_template_assets() {
    if (!is_singular()) {
        return;
    }

    $theme_dir = get_stylesheet_directory();
    $theme_uri = get_stylesheet_directory_uri();

    $style = static function ($handle, $rel, $deps = array('kop-colors')) use ($theme_dir, $theme_uri) {
        $path = $theme_dir . $rel;
        if (file_exists($path)) {
            wp_enqueue_style($handle, $theme_uri . $rel, $deps, filemtime($path));
        }
    };
    $script = static function ($handle, $rel, $deps = array()) use ($theme_dir, $theme_uri) {
        $path = $theme_dir . $rel;
        if (file_exists($path)) {
            wp_enqueue_script($handle, $theme_uri . $rel, $deps, filemtime($path), true);
        }
    };

    if (kop_page_uses_template('page-utility.php')) {
        $style('kop-utility', '/css/utility.css');
        return;
    }

    if (kop_page_uses_template('page-legal-document.php')) {
        // utility.css carries the breadcrumb both templates share.
        $style('kop-utility', '/css/utility.css');
        $style('kop-legal-document', '/css/legal-document.css', array('kop-colors', 'kop-utility'));
        return;
    }

    if (kop_page_uses_template('page-network-map.php')
        && !(is_singular() && post_password_required(get_queried_object_id()))) {
        $style('kop-network-map', '/css/network-map.css');

        // The same force bundle the layout build uses. It ships to the browser
        // because a focused neighbourhood re-settles live; the 900-node map
        // itself is precomputed and never simulated here.
        $script('kop-d3-force', '/js/vendor/d3-force.bundle.min.js');

        // Each module depends on every module before it, so load order is the
        // list order and no module has to guard against a missing neighbour.
        // Files that do not exist yet are skipped, which is what lets the page
        // shell ship before the modules do.
        $deps = array('kop-d3-force');
        foreach (array('store', 'canvas', 'viewport', 'focus', 'connection', 'search', 'filters', 'drawer', 'card', 'list', 'timeline', 'members', 'path', 'keys', 'url-state', 'app') as $module) {
            $handle = 'kop-network-' . $module;
            $script($handle, '/js/network-map/' . $module . '.js', $deps);
            if (wp_script_is($handle, 'enqueued')) {
                $deps[] = $handle;
            }
        }

        if (wp_script_is('kop-network-app', 'enqueued') && function_exists('kop_network_map_config')) {
            wp_localize_script('kop-network-app', 'KOP_NETWORK_CONFIG', kop_network_map_config());
            kop_enqueue_tour('kop-network-map-tutorial', '/js/network-map-tutorial.js', array('kop-network-app'));
        }
        return;
    }

    $is_state   = kop_page_uses_template('page-state.php');
    $is_country = kop_page_uses_template('page-country.php');
    if ($is_state || $is_country) {
        kop_enqueue_shared_facility_ui(); // kop-components css + kop-facility-resources js
        $style('kop-skeleton', '/css/skeleton.css', array('kop-colors'));
        $style('kop-state-page', '/css/state-page.css', array('kop-colors', 'kop-components'));
        $script('kop-submit-info', '/js/submit-info.js');
        if ($is_state) {
            $script('kop-state-page', '/js/state-page.js', array('kop-submit-info', 'kop-facility-resources'));
        } else {
            $script('kop-country-page', '/js/country-page.js', array('kop-submit-info', 'kop-facility-resources'));
        }
        return;
    }

    if (kop_page_uses_template('page-location-index.php')) {
        $style('kop-skeleton', '/css/skeleton.css', array('kop-colors'));
        $style('tti-program-index-styles', '/css/tti-program-index.css', array('kadence-parent-style', 'kop-colors'));
        $style('kop-document-library-style', '/css/document-library.css', array('kop-colors', 'tti-program-index-styles'));
        kop_enqueue_shared_facility_ui();
        $script('kop-document-library-script', '/js/document-library.js', array('jquery'));
        $script('kop-facility-merge', '/js/facility-merge.js');
        $script('kop-submit-info', '/js/submit-info.js');
        $script('kop-location-index', '/js/location-index.js',
            array('kop-document-library-script', 'kop-facility-merge', 'kop-submit-info', 'kop-facility-resources', 'kop-program-links'));
        return;
    }

    if (kop_page_uses_template('page-referrer-index.php')) {
        $style('kop-referrer-index', '/css/referrer-index.css');
        $style('kop-directory-documents', '/css/directory-documents.css', array('kop-colors'));
        $script('kop-directory-documents', '/js/directory-documents.js');
        $script('kop-submit-info', '/js/submit-info.js');
        $script('kop-referrer-index', '/js/referrer-index-v2.js', array('kop-submit-info', 'kop-program-links', 'kop-directory-documents'));
        return;
    }

    if (kop_page_uses_template('page-provider-index.php')) {
        $style('kop-provider-index', '/css/provider-index.css');
        $style('kop-directory-documents', '/css/directory-documents.css', array('kop-colors'));
        $script('kop-directory-documents', '/js/directory-documents.js');
        $script('kop-submit-info', '/js/submit-info.js');
        $script('kop-provider-index', '/js/provider-index.js', array('kop-submit-info', 'kop-program-links', 'kop-directory-documents'));
        return;
    }

    if (kop_page_uses_template('page-transporter-index.php')) {
        $style('kop-transporter-index', '/css/transporter-index.css');
        $style('kop-directory-documents', '/css/directory-documents.css', array('kop-colors'));
        $script('kop-directory-documents', '/js/directory-documents.js');
        $script('kop-submit-info', '/js/submit-info.js');
        $script('kop-transporter-index', '/js/transporter-index-v2.js', array('kop-submit-info', 'kop-program-links', 'kop-directory-documents'));
        return;
    }

    if (kop_page_uses_template(array('page-admin-lawsuits.php', 'page-admin-legislation.php', 'page-admin-volunteers.php'))) {
        $style('kop-admin-state-content', '/css/admin-state-content.css');
        if (!kop_page_uses_template('page-admin-volunteers.php')) {
            // The volunteers screen carries its own inline script.
            $script('kop-admin-state-content', '/js/admin-state-content.js');
        }
    }
}
add_action('wp_enqueue_scripts', 'kop_enqueue_template_assets');

/**
 * Readable colours for plugin output (FileBird Document Library, MailerLite,
 * AddToAny, Kadence comments, the Givebutter button), on every front-end page. Priority 99 so it
 * prints after the plugins' own stylesheets; see css/plugin-contrast.css.
 */
function kop_enqueue_plugin_contrast() {
    $path = get_stylesheet_directory() . '/css/plugin-contrast.css';
    if (file_exists($path)) {
        wp_enqueue_style('kop-plugin-contrast', get_stylesheet_directory_uri() . '/css/plugin-contrast.css', array(), filemtime($path));
    }
    // The Givebutter donate button sits in a shadow root CSS cannot reach.
    $gb = get_stylesheet_directory() . '/js/givebutter-contrast.js';
    if (file_exists($gb)) {
        wp_enqueue_script('kop-givebutter-contrast', get_stylesheet_directory_uri() . '/js/givebutter-contrast.js', array(), filemtime($gb), true);
    }
}
add_action('wp_enqueue_scripts', 'kop_enqueue_plugin_contrast', 99);

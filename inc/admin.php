<?php
/**
 * Admin menu and page rendering functions.
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/choice-lists.php';   // lawsuit and bill statuses (KOP Tools > Dropdown Lists)

/**
 * Submissions Review, opened on one type's tab (news, data, wiki, lawsuit,
 * legislation). The one page for approving submissions; '' if no page uses
 * the template.
 */
function kop_submissions_review_url($type = '') {
    $url = kop_find_template_page_url('page-admin-submissions.php');
    if ($url === '' || $type === '') {
        return $url;
    }
    return add_query_arg('type', $type, $url);
}

/**
 * The old "Approve Edits" screen (an iframe of api/approve-edits.php, a
 * read-only list) is retired: its wp-admin URL forwards to the Data tab of
 * Submissions Review, which approves, rejects and edits the same rows.
 */
function kop_redirect_retired_approve_edits() {
    if (isset($_GET['page']) && $_GET['page'] === 'approve-facility-edits') {
        $url = kop_submissions_review_url('data');
        wp_redirect($url !== '' ? $url : admin_url('admin.php?page=' . kop_tools_parent_slug()));
        exit;
    }
}
add_action('admin_init', 'kop_redirect_retired_approve_edits');

/**
 * The front-end tool pages (Data Manager, Wiki Editor, etc.) are WordPress
 * Pages with a page template assigned, so their URL depends on the page slug
 * the editor chose. Resolve the permalink for whichever page uses a template.
 *
 * Several pages can share one template (prod has three on the submissions
 * template and two on the wiki editor's), so the pick is fixed rather than
 * left to query order: the page at the slug kop_tool_page_specs() gives the
 * template, then any published or private page, then a draft, oldest first.
 * Every menu, dashboard and notification link goes through here, so they all
 * land on the same page.
 *
 * Returns the permalink, or '' if no page currently uses that template.
 */
function kop_find_template_page_url($template) {
    static $cache = array();
    if (isset($cache[$template])) {
        return $cache[$template];
    }
    $slug = '';
    foreach (kop_tool_page_specs() as $spec) {
        if ($spec['template'] === $template) {
            $slug = $spec['slug'];
            break;
        }
    }
    $pages = get_posts(array(
        'post_type'        => 'page',
        'post_status'      => array('publish', 'private', 'draft'),
        'posts_per_page'   => -1,
        'orderby'          => 'ID',
        'order'            => 'ASC',
        'suppress_filters' => true,
        'meta_query'       => array(array(
            'key'     => '_wp_page_template',
            'value'   => array($template, 'templates/' . $template),
            'compare' => 'IN',
        )),
    ));
    $best = null;
    $best_rank = 99;
    foreach ($pages as $page) {
        if ($slug !== '' && $page->post_name === $slug) {
            $rank = 0;
        } else {
            $rank = $page->post_status === 'draft' ? 2 : 1;
        }
        if ($rank < $best_rank) {
            $best = $page;
            $best_rank = $rank;
        }
    }
    $cache[$template] = $best ? (string) get_permalink($best->ID) : '';
    return $cache[$template];
}

/**
 * The KOP tool pages, keyed by their page template. Order = menu order, A to Z
 * like the KOP Tools plugin's menu.
 */
function kop_data_tool_pages() {
    return array(
        'page-admin-data.php'         => 'Admin Data Form',
        'page-admin-data-manager.php' => 'Data Manager',
        'page-admin-lawsuits.php'     => 'Lawsuit Admin',
        'page-admin-legislation.php'  => 'Legislation Admin',
        'page-news-processor.php'     => 'News Processor',
        'page-admin-submissions.php'  => 'Review Inbox',
        'page-admin-volunteers.php'   => 'Volunteer Admin',
        'page-wiki-editor.php'        => 'Wiki Editor',
    );
}

/**
 * The KOP Tools plugin (wp-plugins/kop-tools) owns the full tool registry:
 * every api/ tool plus the admin pages. When it is active the theme hangs its
 * own screens off the plugin's "KOP Tools" menu instead of registering a
 * second, thinner "KOP Data Tools" menu and admin bar dropdown.
 */
function kop_tools_plugin_active() {
    return function_exists('kop_tools_registry');
}

/**
 * Parent menu slug for the theme's wp-admin screens (Bug Reports).
 */
function kop_tools_parent_slug() {
    return kop_tools_plugin_active() ? 'kop-tools' : 'kop-data-tools';
}

/**
 * Add a "KOP Data Tools" group to the wp-admin sidebar with links straight to
 * the front-end tool pages. WordPress treats a full URL passed as the submenu
 * slug as an external link, so these jump directly to the pages.
 *
 * Fallback only: with the KOP Tools plugin active, the plugin's menu already
 * lists these pages and everything else.
 */
function kop_register_data_tools_menu() {
    if (kop_tools_plugin_active()) {
        return;
    }
    add_menu_page(
        'KOP Data Tools',
        'KOP Data Tools',
        'manage_options',
        'kop-data-tools',
        'kop_render_data_tools_landing',
        'dashicons-database-view',
        6
    );

    foreach (kop_data_tool_pages() as $template => $title) {
        $url = kop_find_template_page_url($template);
        add_submenu_page(
            'kop-data-tools',
            $title,
            $title,
            'manage_options',
            $url ? $url : 'kop-data-tools',
            $url ? '' : 'kop_render_data_tools_landing'
        );
    }
}
add_action('admin_menu', 'kop_register_data_tools_menu');

/**
 * Bug Reports triage screen under KOP Data Tools. Reads the bug_reports table
 * written by api/save-bug-report.php (front-end widget).
 */
function kop_register_bug_reports_menu() {
    add_submenu_page(
        kop_tools_parent_slug(),
        'Bug Reports',
        'Bug Reports',
        'manage_options',
        'kop-bug-reports',
        'kop_render_bug_reports_page'
    );
}
add_action('admin_menu', 'kop_register_bug_reports_menu', 20);

function kop_render_bug_reports_page() {
    global $wpdb;

    if (!current_user_can('manage_options')) {
        wp_die('Not authorized', 'Access Denied', array('response' => 403));
    }

    $statuses = array('new', 'in_progress', 'resolved', 'dismissed');

    // Handle a triage action (status change) from the buttons below.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kop_bug_id'], $_POST['kop_bug_status'])) {
        check_admin_referer('kop_bug_triage');
        $id = (int) $_POST['kop_bug_id'];
        $new_status = sanitize_key($_POST['kop_bug_status']);
        if ($id > 0 && in_array($new_status, $statuses, true)) {
            if (function_exists('kop_bug_ensure_notify_column')) {
                kop_bug_ensure_notify_column();
            }
            $existing = $wpdb->get_row($wpdb->prepare('SELECT * FROM bug_reports WHERE id = %d', $id));
            $data = array('status' => $new_status);
            // A report moved by hand off In progress leaves Claude Code's queue (inc/bug-reports-claude.php).
            if ($new_status !== 'in_progress' && $existing && property_exists($existing, 'claude_queued_at')) {
                $data['claude_queued_at'] = null;
            }
            $wpdb->update('bug_reports', $data, array('id' => $id));
            $notified = false;
            if ($existing && function_exists('kop_bug_report_notify_status_change')) {
                $notified = kop_bug_report_notify_status_change($existing, $new_status, (string) $existing->status);
            }
            echo '<div class="notice notice-success is-dismissible"><p>Report #' . esc_html($id)
                . ' marked as ' . esc_html(str_replace('_', ' ', $new_status)) . '.'
                . ($notified ? ' The reporter was emailed about the change.' : '')
                . '</p></div>';
        }
    }

    // Send to / take back from Claude Code's /fix-bugs queue (inc/bug-reports-claude.php).
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kop_bug_id'], $_POST['kop_bug_claude'])
        && function_exists('kop_bug_claude_send')) {
        check_admin_referer('kop_bug_triage');
        $id = (int) $_POST['kop_bug_id'];
        try {
            if ($_POST['kop_bug_claude'] === 'cancel') {
                kop_bug_claude_cancel($id);
                $msg = 'Report #' . $id . ' taken back from Claude Code; it stays In progress.';
            } else {
                $notified = kop_bug_claude_send($id);
                $msg = 'Report #' . $id . ' sent to Claude Code. Run /fix-bugs in a session to work the queue.'
                    . ($notified ? ' The reporter was emailed that it is in progress.' : '');
            }
            if (function_exists('kop_rinbox_flush_counts')) {
                kop_rinbox_flush_counts();
            }
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($msg) . '</p></div>';
        } catch (RuntimeException $e) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($e->getMessage()) . '</p></div>';
        }
    }

    $filter = isset($_GET['bug_status']) ? sanitize_key($_GET['bug_status']) : '';
    if (!in_array($filter, $statuses, true)) {
        $filter = '';
    }

    // Table may not exist until the first report is submitted.
    $table_exists = $wpdb->get_var("SHOW TABLES LIKE 'bug_reports'") === 'bug_reports';

    echo '<div class="wrap"><h1>Bug Reports</h1>';

    if (!$table_exists) {
        echo '<p>No reports yet — the <code>bug_reports</code> table is created automatically when the first report is submitted from the site.</p></div>';
        return;
    }

    // Tables created before feature-scoped reporting lack the column; add it
    // here (admin context) so the public insert path never needs to run DDL.
    if (!$wpdb->get_var("SHOW COLUMNS FROM bug_reports LIKE 'feature'")) {
        $wpdb->query('ALTER TABLE bug_reports ADD COLUMN feature VARCHAR(120) NULL AFTER id');
    }
    if (function_exists('kop_bug_ensure_notify_column')) {
        kop_bug_ensure_notify_column();
    }
    if (function_exists('kop_bug_claude_ensure_quietly')) {
        kop_bug_claude_ensure_quietly();
    }

    // Status filter tabs with counts.
    $counts = array();
    foreach ($wpdb->get_results('SELECT status, COUNT(*) AS n FROM bug_reports GROUP BY status') as $row) {
        $counts[$row->status] = (int) $row->n;
    }
    $base_url = admin_url('admin.php?page=kop-bug-reports');
    echo '<ul class="subsubsub">';
    echo '<li><a href="' . esc_url($base_url) . '"' . ($filter === '' ? ' class="current"' : '') . '>All ('
        . array_sum($counts) . ')</a> | </li>';
    foreach ($statuses as $i => $s) {
        $label = ucwords(str_replace('_', ' ', $s));
        echo '<li><a href="' . esc_url(add_query_arg('bug_status', $s, $base_url)) . '"'
            . ($filter === $s ? ' class="current"' : '') . '>' . esc_html($label) . ' ('
            . (isset($counts[$s]) ? $counts[$s] : 0) . ')</a>'
            . ($i < count($statuses) - 1 ? ' | ' : '') . '</li>';
    }
    echo '</ul><div style="clear:both"></div>';

    if ($filter !== '') {
        $reports = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM bug_reports WHERE status = %s ORDER BY created_at DESC LIMIT 200',
            $filter
        ));
    } else {
        $reports = $wpdb->get_results('SELECT * FROM bug_reports ORDER BY created_at DESC LIMIT 200');
    }

    if (empty($reports)) {
        echo '<p>No reports' . ($filter ? ' with this status' : '') . '.</p></div>';
        return;
    }

    $category_labels = array(
        'save-failed' => 'Saving/submitting failed',
        'load-failed' => 'Something didn’t load',
        'broken-ui'   => 'Broken UI',
        'wrong-data'  => 'Wrong/missing data',
        'other'       => 'Other',
    );

    echo '<table class="widefat striped"><thead><tr>'
        . '<th style="width:60px">#</th><th style="width:130px">When</th><th style="width:170px">Feature / Category</th>'
        . '<th>Report</th><th style="width:120px">Status</th><th style="width:220px">Actions</th>'
        . '</tr></thead><tbody>';

    foreach ($reports as $r) {
        $tech = json_decode($r->console_errors ? $r->console_errors : 'null', true);
        echo '<tr>';
        echo '<td>' . (int) $r->id . '</td>';
        echo '<td>' . esc_html(mysql2date('M j, Y g:ia', $r->created_at)) . '</td>';
        echo '<td>';
        if (!empty($r->feature)) {
            echo '<strong>' . esc_html($r->feature) . '</strong><br>';
        }
        echo '<span style="color:#666">' . esc_html(isset($category_labels[$r->category]) ? $category_labels[$r->category] : $r->category) . '</span></td>';

        echo '<td>';
        echo '<p style="margin:0 0 6px"><strong>' . nl2br(esc_html($r->description)) . '</strong></p>';
        if (!empty($r->steps)) {
            echo '<p style="margin:0 0 6px"><em>Steps:</em> ' . nl2br(esc_html($r->steps)) . '</p>';
        }
        if (!empty($r->page_url)) {
            echo '<p style="margin:0 0 6px"><em>Page:</em> <a href="' . esc_url($r->page_url) . '" target="_blank" rel="noopener">'
                . esc_html($r->page_url) . '</a></p>';
        }
        if (!empty($r->contact)) {
            echo '<p style="margin:0 0 6px"><em>Contact:</em> ' . esc_html($r->contact);
            if (!empty($r->notify_updates)) {
                echo ' <span style="display:inline-block;padding:1px 6px;border-radius:3px;background:#e6f4ea;color:#1b7e3c;font-size:11px;vertical-align:middle">wants status updates</span>';
            }
            echo '</p>';
        }
        if (!empty($tech) || !empty($r->user_agent)) {
            echo '<details><summary style="cursor:pointer">Technical details</summary><div style="font-size:12px;padding:6px 0">';
            if (!empty($r->user_agent)) {
                echo '<p style="margin:0 0 4px"><em>Browser:</em> ' . esc_html($r->user_agent)
                    . ($r->viewport ? ' — ' . esc_html($r->viewport) : '') . '</p>';
            }
            if (!empty($tech) && is_array($tech)) {
                echo '<ul style="margin:4px 0 0 16px;list-style:disc">';
                foreach ($tech as $err) {
                    if (is_array($err)) {
                        echo '<li><code>[' . esc_html(isset($err['type']) ? $err['type'] : '?') . ']</code> '
                            . esc_html(isset($err['message']) ? $err['message'] : '') . '</li>';
                    }
                }
                echo '</ul>';
            }
            echo '</div></details>';
        }
        if (trim((string) ($r->admin_note ?? '')) !== '') {
            echo '<p style="margin:6px 0 0"><em>Notes:</em> ' . nl2br(esc_html(trim((string) $r->admin_note))) . '</p>';
        }
        echo '</td>';

        $queued = !empty($r->claude_queued_at) && $r->status === 'in_progress';
        echo '<td>' . esc_html(ucwords(str_replace('_', ' ', $r->status)));
        if ($queued) {
            echo '<br><span style="display:inline-block;margin-top:4px;padding:1px 6px;border-radius:3px;background:#e8eefc;color:#1d3a8a;font-size:11px">'
                . 'Waiting for Claude Code since ' . esc_html($r->claude_queued_at) . ' UTC</span>';
        }
        echo '</td>';

        echo '<td>';
        foreach ($statuses as $s) {
            if ($s === $r->status) {
                continue;
            }
            echo '<form method="post" style="display:inline-block;margin:0 4px 4px 0">';
            wp_nonce_field('kop_bug_triage');
            echo '<input type="hidden" name="kop_bug_id" value="' . (int) $r->id . '">';
            echo '<input type="hidden" name="kop_bug_status" value="' . esc_attr($s) . '">';
            echo '<button type="submit" class="button button-small">' . esc_html(ucwords(str_replace('_', ' ', $s))) . '</button>';
            echo '</form>';
        }
        if (function_exists('kop_bug_claude_send') && ($queued || in_array($r->status, array('new', 'in_progress'), true))) {
            echo '<form method="post" style="display:inline-block;margin:0 4px 4px 0">';
            wp_nonce_field('kop_bug_triage');
            echo '<input type="hidden" name="kop_bug_id" value="' . (int) $r->id . '">';
            echo '<input type="hidden" name="kop_bug_claude" value="' . ($queued ? 'cancel' : 'send') . '">';
            echo '<button type="submit" class="button button-small' . ($queued ? '' : ' button-primary') . '" title="'
                . esc_attr($queued
                    ? 'Takes the report out of the Claude Code queue; it stays In progress. No email goes out.'
                    : 'Queues the report for the next /fix-bugs session. Read the report first: Claude works from its text.')
                . '">' . ($queued ? 'Take back from Claude' : 'Send to Claude Code') . '</button>';
            echo '</form>';
        }
        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody></table></div>';
}

/**
 * Landing page for the KOP Data Tools menu. Lists each tool and flags any that
 * don't yet have a Page assigned to their template (with setup guidance).
 */
function kop_render_data_tools_landing() {
    echo '<div class="wrap"><h1>KOP Data Tools</h1>';
    echo '<p>Quick links to the front-end data management tools.</p>';
    echo '<table class="widefat striped" style="max-width:760px"><thead><tr>'
        . '<th>Tool</th><th>Status</th><th>Link</th></tr></thead><tbody>';

    foreach (kop_data_tool_pages() as $template => $title) {
        $url = kop_find_template_page_url($template);
        echo '<tr><td><strong>' . esc_html($title) . '</strong></td>';
        if ($url) {
            echo '<td style="color:#1b7e3c">Ready</td>';
            echo '<td><a class="button button-primary" href="' . esc_url($url) . '">Open</a></td>';
        } else {
            echo '<td style="color:#b8860b">No page yet</td>';
            echo '<td><span style="color:#4A5568">Create a Page and set its template to '
                . '“' . esc_html(kop_template_display_name($template)) . '”.</span></td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

/**
 * Human-readable "Template Name" for the guidance text above.
 */
function kop_template_display_name($template) {
    $names = array(
        'page-admin-data-manager.php' => 'Admin - Data Manager',
        'page-wiki-editor.php'        => 'Wiki Editor',
        'page-admin-data.php'         => 'Admin Data Form',
        'page-admin-submissions.php'  => 'Admin - Submissions Review',
        'page-news-processor.php'     => 'News Article Processor',
        'page-admin-lawsuits.php'     => 'Admin - Lawsuits',
        'page-admin-legislation.php'  => 'Admin - Legislation',
        'page-admin-volunteers.php'   => 'Admin - Volunteer Projects',
    );
    return isset($names[$template]) ? $names[$template] : $template;
}

/**
 * Also expose the tools in the front-end/admin toolbar so they're reachable
 * while browsing the site, not just from wp-admin. Only existing pages appear.
 */
function kop_add_admin_bar_tool_links($wp_admin_bar) {
    if (!current_user_can('manage_options') || kop_tools_plugin_active()) {
        return;
    }
    $wp_admin_bar->add_node(array(
        'id'    => 'kop-data-tools',
        'title' => 'KOP Tools',
        'href'  => admin_url('admin.php?page=kop-data-tools'),
    ));
    foreach (kop_data_tool_pages() as $template => $title) {
        $url = kop_find_template_page_url($template);
        if (!$url) {
            continue;
        }
        $wp_admin_bar->add_node(array(
            'parent' => 'kop-data-tools',
            'id'     => 'kop-tool-' . sanitize_title($title),
            'title'  => $title,
            'href'   => $url,
        ));
    }
}
add_action('admin_bar_menu', 'kop_add_admin_bar_tool_links', 90);

/**
 * Old bookmarks to the theme's landing page keep working when the plugin has
 * taken over the menu.
 */
function kop_redirect_legacy_tools_page() {
    if (kop_tools_plugin_active() && isset($_GET['page']) && $_GET['page'] === 'kop-data-tools') {
        wp_safe_redirect(admin_url('admin.php?page=kop-tools'));
        exit;
    }
}
add_action('admin_init', 'kop_redirect_legacy_tools_page');

/**
 * Pages the theme will auto-create if they don't already exist. WordPress
 * stores a subdirectory template's path relative to the theme root, so the
 * meta value carries the "templates/" prefix.
 *
 * 'status' is 'private' for admin-only screens so they aren't publicly listed
 * (the templates also gate access in PHP). Pages that almost always already
 * exist on the site are listed too, but the ensure step skips any whose
 * template is already in use, so nothing gets duplicated.
 */
function kop_tool_page_specs() {
    return array(
        array('template' => 'page-admin-data-manager.php', 'title' => 'Data Manager',       'slug' => 'data-manager',       'status' => 'private'),
        array('template' => 'page-admin-data.php',         'title' => 'Admin Data Form',     'slug' => 'admin-data',         'status' => 'private'),
        array('template' => 'page-admin-submissions.php',  'title' => 'Submissions Review',  'slug' => 'admin-submissions',  'status' => 'private'),
        array('template' => 'page-news-processor.php',     'title' => 'News Processor',      'slug' => 'news-processor',     'status' => 'private'),
        array('template' => 'page-admin-lawsuits.php',     'title' => 'Lawsuit Admin',       'slug' => 'admin-lawsuits',     'status' => 'private'),
        array('template' => 'page-admin-legislation.php',  'title' => 'Legislation Admin',   'slug' => 'admin-legislation',  'status' => 'private'),
        array('template' => 'page-admin-volunteers.php',   'title' => 'Volunteer Admin',     'slug' => 'admin-volunteers',   'status' => 'private'),
        array('template' => 'page-wiki-editor.php',        'title' => 'Wiki Editor',         'slug' => 'wiki-editor',        'status' => 'publish'),
        array('template' => 'page-submit-legislation.php', 'title' => 'Submit Legislation',  'slug' => 'submit-legislation', 'status' => 'publish'),
        array('template' => 'page-submit-lawsuit.php',     'title' => 'Submit a Lawsuit',    'slug' => 'submit-lawsuit',     'status' => 'publish'),
        array('template' => 'page-memorial.php',           'title' => 'In Loving Memory',    'slug' => 'in-loving-memory',   'status' => 'publish'),
        array('template' => 'page-inspection-reports.php', 'title' => 'Inspection Reports',  'slug' => 'inspection-reports', 'status' => 'publish'),
        // Every severe finding an admin has approved; empty until the first approval.
        array('template' => 'page-severe-reports.php',     'title' => 'Severe Reports',      'slug' => 'severe-reports',     'status' => 'publish'),
        // Published (it was behind a beta password until 2026-09-21).
        array('template' => 'page-network-map.php',        'title' => 'Network Map',         'slug' => 'network-map',        'status' => 'publish'),
        // Where to report an abusive therapist or program, state by state.
        // Published: it is a reference list of public agencies, and every
        // entry carries the source and the date it was checked.
        array('template' => 'page-report-abuse.php',       'title' => 'Report Abuse',        'slug' => 'report-abuse',       'status' => 'publish'),
        // The TTI glossary, rendered from the glossary tables (inc/glossary-store.php).
        array('template' => 'page-glossary.php',           'title' => 'TTI Glossary',        'slug' => 'glossary',           'status' => 'publish'),
        // Bulk downloads of every public dataset, built daily by inc/open-data.php.
        array('template' => 'page-open-data.php',          'title' => 'Open Data',           'slug' => 'open-data',          'status' => 'publish'),
        // The record shapes and blank templates for outside researchers (files in researcher-kit/).
        array('template' => 'page-researcher-kit.php',     'title' => 'Researcher Data Kit', 'slug' => 'researcher-kit',     'status' => 'publish'),
        // Youth transport companies, from transporters_master (records made in the data
        // form or from a Woodbury report), with each one's documents on file.
        array('template' => 'page-transporter-index.php',  'title' => 'Youth Transport Companies', 'slug' => 'youth-transport-companies', 'status' => 'publish'),
        // Mental health providers outside the TTI, from providers_master.
        array('template' => 'page-provider-index.php',     'title' => 'Mental Health Providers', 'slug' => 'mental-health-providers', 'status' => 'publish'),
        // Marketing companies, from marketers_master (the data forms' Marketers tab, inc/marketers.php).
        array('template' => 'page-marketer-index.php',     'title' => 'Marketing Companies', 'slug' => 'marketing-companies', 'status' => 'publish'),
        // Trade organizations, from tradeorgs_master (the data forms' Trade Organizations tab, inc/tradeorgs.php).
        array('template' => 'page-tradeorg-index.php',     'title' => 'Trade Organizations', 'slug' => 'trade-organizations', 'status' => 'publish'),
        // Indian boarding schools and residential schools: not our story, so it is
        // mostly directions to Indigenous-led organizations. Published by the owner.
        array('template' => 'page-indian-boarding-schools.php', 'title' => 'Indian Boarding Schools and Residential Schools', 'slug' => 'indian-boarding-schools', 'status' => 'publish'),
        // Frequently asked questions; text in js/data/pages/faq.json (Page Text editor).
        // Published by the owner.
        array('template' => 'page-faq.php', 'title' => 'Frequently Asked Questions', 'slug' => 'faq', 'status' => 'publish'),
        // Programs for people 18 and older, kept apart from the TTI facilities
        // (inc/young-adult-programs.php). Published by the owner.
        array('template' => 'page-young-adult-programs.php', 'title' => 'Young Adult Programs', 'slug' => 'young-adult-programs', 'status' => 'publish'),
        // Industries outside the TTI connected to it (foster care, adult disability group
        // homes, nursing homes, psychiatric hospitals, elite boarding schools) and their index. One shared
        // template; text in js/data/pages/<slug>.json. Drafts until the owner publishes.
        array('template' => 'page-related-industry.php', 'title' => 'Related Industries', 'slug' => 'related-industries', 'status' => 'draft', 'shared' => true),
        array('template' => 'page-related-industry.php', 'title' => 'Foster Care', 'slug' => 'foster-care', 'status' => 'draft', 'shared' => true),
        array('template' => 'page-related-industry.php', 'title' => 'Group Homes for Adults with Developmental Disabilities', 'slug' => 'disability-group-homes', 'status' => 'draft', 'shared' => true),
        array('template' => 'page-related-industry.php', 'title' => 'Nursing Homes', 'slug' => 'nursing-homes', 'status' => 'draft', 'shared' => true),
        array('template' => 'page-related-industry.php', 'title' => 'Psychiatric Hospitals and Psych Wards', 'slug' => 'psychiatric-hospitals', 'status' => 'draft', 'shared' => true),
        array('template' => 'page-related-industry.php', 'title' => 'Elite Boarding Schools', 'slug' => 'elite-boarding-schools', 'status' => 'draft', 'shared' => true),
        // State trackers share one template, so 'shared' creates the page by slug
        // even though other pages use the template. Oklahoma (owner, 2026-09-30).
        array('template' => 'page-state-reports.php', 'title' => 'Oklahoma Inspection Reports', 'slug' => 'ok-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the Oklahoma Department of Human Services, Child Care Services, which licenses residential programs and shelters for children and posts every monitoring visit and substantiated complaint at <a href="http://www.publicview.okdhs.org/ResidentialLocator/Default.aspx">its residential locator</a>. Oklahoma shows only the last 36 months at a time; visits that age out of the state&#8217;s window stay here. The state publishes only substantiated complaints, and complaints that rise to the level of abuse or neglect go to Child Welfare Services and are not published, so a program with no complaints listed may still have had them.</p><!-- /wp:paragraph -->'),
        // Pennsylvania (owner, 2026-09-30).
        array('template' => 'page-state-reports.php', 'title' => 'Pennsylvania Inspection Reports', 'slug' => 'pa-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the Pennsylvania Department of Human Services, Office of Children, Youth and Families, which licenses residential programs, group homes, psychiatric residential treatment facilities, secure detention and secure care units, transitional living, and outdoor and mobile programs for children. Each licensed unit is listed on its own, with its legal entity&#8217;s name in front, because the state inspects and cites every cottage or building separately. The state publishes a Licensing Inspection Summary for each inspection in <a href="https://www.humanservices.dhs.pa.gov/HUMAN_SERVICE_PROVIDER_DIRECTORY/">its Human Services Provider Directory</a>, going back to 2009: each regulation cited, what the inspector found, and the provider&#8217;s plan of correction.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>The state blanks names and most dates before publishing, so gaps in the text are in the original. Summaries from before mid-2019 are scans; their text was read by software and has reading errors, and the state&#8217;s PDF is always linked. The state lists only currently licensed units; units that close stay here with their reports.</p><!-- /wp:paragraph -->'),
        // New Hampshire (owner, 2026-10-01).
        array('template' => 'page-state-reports.php', 'title' => 'New Hampshire Inspection Reports', 'slug' => 'nh-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the New Hampshire Department of Health and Human Services, Child Care Licensing Unit, which licenses residential child care programs and posts every licensing visit in <a href="https://new-hampshire.my.site.com/nhccis/NH_ChildCareSearch">its child care search</a>: the rules reviewed, the inspector&#8217;s observations on each one not met, and the program&#8217;s corrective action plan. Most visits are complaint visits. The state shows only the last three years and removes a program that loses its licence; visits that age out of the state&#8217;s window stay here.</p><!-- /wp:paragraph -->'),
        // Wyoming (owner, 2026-10-01).
        array('template' => 'page-state-reports.php', 'title' => 'Wyoming Inspection Reports', 'slug' => 'wy-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from two Wyoming agencies. The Department of Family Services certifies residential treatment centers, group homes, crisis centers and residential schools and posts <a href="https://dfs.wyo.gov/providers/substitute-care/notice-of-non-compliance-findings-and-facility-visits/">notices of non-compliance and facility visits</a>: a notice records an allegation, whether the evidence supports it, and the rules broken. The Department of Health posts federal surveys of psychiatric residential treatment facilities in <a href="https://ohlssurvey.health.wyo.gov/PublicSearch">its survey search</a>.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>The state&#8217;s documents are scans. Notices are typed and their text was read by software, which makes reading errors; facility visits are handwritten forms and are shown as documents only, so a visit listed here may or may not have found violations. The state removes a provider&#8217;s documents when it leaves the list; the copies here stay.</p><!-- /wp:paragraph -->'),
        // Idaho (owner, 2026-10-01).
        array('template' => 'page-state-reports.php', 'title' => 'Idaho Inspection Reports', 'slug' => 'id-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the Idaho Department of Health and Welfare, Division of Licensing and Certification, which licenses children&#8217;s residential care facilities and outdoor programs and posts every survey in <a href="https://publicdocuments.dhw.idaho.gov/WebLink/Browse.aspx?id=19853&amp;dbid=0&amp;repo=PUBLIC-DOCUMENTS">its public documents library</a>: a statement of deficiencies with each rule broken, what the surveyor found and the facility&#8217;s plan of correction, or a letter saying no deficiencies were found. The state does not say which surveys followed a complaint. Facilities that have left the state&#8217;s provider list keep their reports here.</p><!-- /wp:paragraph -->'),
        // Maine (owner, 2026-10-02).
        array('template' => 'page-state-reports.php', 'title' => 'Maine Inspection Reports', 'slug' => 'me-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the Maine Department of Health and Human Services, Division of Licensing and Certification, which licenses behavioral health organizations and lists every survey in <a href="https://www.pfr.maine.gov/almsonline/almsquery/searchcompany.aspx?board=6706">the state&#8217;s licence lookup</a>: full agency surveys, desk reviews and complaint surveys with their outcome since about 2013, and since late 2024 the documents themselves, with each deficiency and the organization&#8217;s plan of correction. The licence covers a whole organization, not one site, so a survey can concern any of its programs; surveys about adult programs are hidden unless you choose to see them.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Only organizations that run programs for young people are listed here. Maine&#8217;s separate licence for children&#8217;s residential care facilities has nothing online, and a survey listed as having an accepted plan of correction found deficiencies even where its statement is not online.</p><!-- /wp:paragraph -->'),
        // Ohio (owner, 2026-10-02).
        array('template' => 'page-state-reports.php', 'title' => 'Ohio Inspection Reports', 'slug' => 'oh-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the Ohio Department of Children and Youth, which certifies group homes and children&#8217;s residential centers and, since July 2025, posts each agency&#8217;s compliance review reports in <a href="https://odjfs2.my.site.com/FindFosterCareAdoptionAgencies/s/">its agency search</a>: each rule found not in compliance, with any additional findings. Earlier reports are not online and need a public records request.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>A review belongs to the agency, not to one of its facilities. Where an agency also certifies foster or adoptive homes, those findings appear beside the residential ones, and the report does not say which facility a record came from. Technical assistance the state gives is shown apart and never counted as a finding. Ohio&#8217;s behavioral health licence has no public reports.</p><!-- /wp:paragraph -->'),
        // West Virginia (owner, 2026-10-05).
        array('template' => 'page-state-reports.php', 'title' => 'West Virginia Inspection Reports', 'slug' => 'wv-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the West Virginia Department of Health and Human Resources, Office of Health Facility Licensure and Certification (OHFLAC), which licenses psychiatric residential treatment facilities and behavioral health services and publishes surveys in <a href="https://ohflac.wvdhhr.org/Apps/Lookup/FacilitySearch">its facility lookup</a>.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>OHFLAC licenses a provider&#8217;s health services. A group home&#8217;s own licence is held by the Bureau for Social Services, which does not publish inspection reports. Some surveys cover an agency rather than one location.</p><!-- /wp:paragraph -->'),
        // Iowa (owner, 2026-10-05).
        array('template' => 'page-state-reports.php', 'title' => 'Iowa Inspection Reports', 'slug' => 'ia-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the Iowa Department of Inspections, Appeals and Licensing, which surveys psychiatric medical institutions for children (PMICs) and posts every survey visit since 2018 in <a href="https://dia-hfd.iowa.gov/">its health facilities database</a>, including complaint and incident investigations: the federal statement of deficiencies, with what the surveyors found and the institution&#8217;s plan of correction. Institutions that have closed keep their reports here.</p><!-- /wp:paragraph -->'),
        // Maryland (owner, 2026-10-05).
        array('template' => 'page-state-reports.php', 'title' => 'Maryland Inspection Reports', 'slug' => 'md-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the Maryland Department of Human Services, Office of Licensing and Monitoring, which posts a summary of each licensing inspection of a residential child care program in <a href="https://dhs.maryland.gov/licensing-and-monitoring/">its public reports folder</a>.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Each summary is one or two pages: the sites inspected, the type of inspection and each regulation cited with a one-line comment, split into violations that may present safety risks to children and those that do not. They are not full inspection narratives.</p><!-- /wp:paragraph -->'),
        // South Dakota (owner, 2026-10-05).
        array('template' => 'page-state-reports.php', 'title' => 'South Dakota Inspection Reports', 'slug' => 'sd-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the South Dakota Department of Social Services, Office of Licensing and Accreditation, which posts each youth care provider&#8217;s licensing studies, corrective action and compliance plans and fire, health and safety inspections in <a href="https://olapublic.sd.gov/youth-care-provider-search/">its public provider search</a>. Residential treatment, intensive residential treatment, group care, shelter care and independent living programs are listed. The state posts no complaint or investigation documents, and providers that leave its list keep their reports here.</p><!-- /wp:paragraph -->'),
        // Virginia (owner, 2026-10-05).
        array('template' => 'page-state-reports.php', 'title' => 'Virginia Inspection Reports', 'slug' => 'va-reports', 'status' => 'publish', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from two Virginia agencies. The Department of Behavioral Health and Developmental Services licenses psychiatric residential treatment facilities, therapeutic group homes and other residential services for children and posts its inspections and investigations, with the provider&#8217;s corrective action plan once finalized, in <a href="https://vadbhdsv7prod.glsuite.us/GLSuiteWeb/Clients/vadbhds/Public/ProviderSearch/ProviderSearchSearch.aspx">its provider search</a>. The Department of Social Services licenses the other children&#8217;s residential facilities and posts each inspection with the violations cited in <a href="https://www.dss.virginia.gov/licensed-care/search-licensing-programs/childrens-residential-facility-search/">its facility search</a>.</p><!-- /wp:paragraph -->'),
        // Hawaii: a draft until the owner approves the first post (hi_scraper.py --no-post run 2026-10-05).
        // Colorado: a draft until the owner approves the first post (co_scraper.py --no-post, 2026-10-05).
        array('template' => 'page-state-reports.php', 'title' => 'Colorado Inspection Reports', 'slug' => 'co-reports', 'status' => 'draft', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the Colorado Department of Public Health and Environment, which inspects health-licensed facilities and shows every inspection of the last three years, with each citation&#8217;s text and the facility&#8217;s plan of correction, in <a href="https://cdphe.colorado.gov/health-facilities/find-and-compare-facilities">its Find and Compare Facilities tool</a>. Only facilities licensed by the health department are covered: psychiatric residential treatment facilities and psychiatric hospitals with units for children or adolescents. Most Colorado youth programs hold a child-welfare licence instead, and that licence publishes nothing.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>The psychiatric hospitals listed here also treat adults, and the state does not say which unit a citation concerns; the surveyor&#8217;s text usually does, so it is shown whole. The state keeps three years; older inspections stay here once read. Self-reported incidents (&#8220;occurrences&#8221;) are not included.</p><!-- /wp:paragraph -->'),
        array('template' => 'page-state-reports.php', 'title' => 'Hawaii Inspection Reports', 'slug' => 'hi-reports', 'status' => 'draft', 'shared' => true,
              'content' => '<!-- wp:paragraph --><p>These reports come from the Hawaii Department of Health, Office of Health Care Assurance, which licenses special treatment facilities and therapeutic living programs and posts each licensing inspection since 2023 on <a href="https://health.hawaii.gov/ohca/inspection-reports/">its inspection reports page</a>: a statement of deficiencies with each rule broken, what the inspector found and the facility&#8217;s plan of correction, or a statement that no deficiencies were found. The same licences cover adult programs; only programs for young people are listed here.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Most statements with deficiencies are scans of the signed form. Their text was read by software and may contain reading errors, and plans of correction written by hand are not transcribed; the state&#8217;s document is linked with every report. The state does not say which inspections followed a complaint, and posts no complaint investigations.</p><!-- /wp:paragraph -->'),
    );
}

/**
 * Ensure each tool Page exists with the correct template assigned.
 *
 * Order of preference, per tool:
 *   1. If any Page already uses the template, leave it alone.
 *   2. If a Page with the intended slug exists, just assign the template.
 *   3. Otherwise create the Page and assign the template.
 *
 * Safe to run repeatedly.
 */
/**
 * Nav menu entries that should exist, as page slug => where to hang it.
 *
 * The menu itself is curated in wp-admin and this list does not try to own it:
 * it only adds an entry that is missing, matched on the page it points at, so
 * dragging one somewhere else or renaming it sticks. Nothing here ever moves
 * or deletes an item somebody has arranged by hand.
 *
 *   slug   - the page the item links to
 *   url    - instead of slug, a site path for a route with no Page (a
 *            rewrite rule such as /questions/); added as a custom link and
 *            matched on its path
 *   parent - the label of the top-level item to nest under, matched
 *            case-insensitively; the item goes in whichever menu that
 *            parent lives in, so no menu or item ID is hard-coded
 *   title  - the label to give the new item
 */
function kop_nav_item_specs() {
    return array(
        array(
            'slug'   => KOP_REPORTING_SLUG,
            'parent' => 'Get Involved',
            'title'  => 'Report Abuse',
        ),
        array(
            'slug'   => KOP_GLOSSARY_SLUG,
            'parent' => 'Learn More',
            'title'  => 'TTI Glossary',
        ),
        array(
            'slug'   => KOP_OPEN_DATA_SLUG,
            'parent' => 'Learn More',
            'title'  => 'Open Data',
        ),
        array(
            'slug'   => 'severe-reports',
            'parent' => 'Monitor',
            'title'  => 'Severe Reports',
        ),
        array(
            'slug'   => 'youth-transport-companies',
            'parent' => 'Monitor',
            'title'  => 'Youth Transport Companies',
        ),
        array(
            'slug'   => 'mental-health-providers',
            'parent' => 'Monitor',
            'title'  => 'Mental Health Providers',
        ),
        array(
            'slug'   => 'marketing-companies',
            'parent' => 'Monitor',
            'title'  => 'Marketing Companies',
        ),
        array(
            'slug'   => 'trade-organizations',
            'parent' => 'Monitor',
            'title'  => 'Trade Organizations',
        ),
        array(
            'url'    => '/questions/',
            'parent' => 'Get Involved',
            'title'  => 'We Have Questions',
        ),
    );
}

/**
 * Add any missing entry from kop_nav_item_specs() to the menu its parent is in.
 *
 * Appended after the parent's existing children rather than inserted at a
 * chosen position, because reordering siblings means rewriting menu_order for
 * items an editor placed deliberately. Moving it afterwards is one drag in
 * wp-admin and this will not undo it.
 *
 * @return array Human-readable summary lines, for the manual runs.
 */
function kop_ensure_nav_items() {
    $done = array();
    if (!function_exists('wp_get_nav_menus') || !function_exists('wp_update_nav_menu_item')) {
        return $done;
    }

    foreach (kop_nav_item_specs() as $spec) {
        $path = isset($spec['url']) ? rtrim($spec['url'], '/') : null;
        $page = $path === null ? get_page_by_path($spec['slug']) : null;
        if ($path === null && !$page) {
            $done[] = $spec['slug'] . ': page does not exist yet';
            continue;
        }

        foreach (wp_get_nav_menus() as $menu) {
            $items = wp_get_nav_menu_items($menu->term_id);
            if (!$items) {
                continue;
            }

            // The top-level item to nest under, by label.
            $parent = null;
            foreach ($items as $item) {
                if ((int) $item->menu_item_parent === 0
                    && strcasecmp(trim(wp_strip_all_tags($item->title)), $spec['parent']) === 0) {
                    $parent = $item;
                    break;
                }
            }
            if (!$parent) {
                continue;
            }

            // Already linked from this menu, wherever it sits — leave it alone.
            $exists = false;
            $last_position = (int) $parent->menu_order;
            foreach ($items as $item) {
                if ($page && $item->object === 'page' && (int) $item->object_id === (int) $page->ID) {
                    $exists = true;
                    break;
                }
                if ($path !== null && isset($item->url)
                    && rtrim((string) parse_url($item->url, PHP_URL_PATH), '/') === $path) {
                    $exists = true;
                    break;
                }
                if ((int) $item->menu_item_parent === (int) $parent->ID) {
                    $last_position = max($last_position, (int) $item->menu_order);
                }
            }
            if ($exists) {
                continue;
            }

            $link = $page ? array(
                'menu-item-object-id' => (int) $page->ID,
                'menu-item-object'    => 'page',
                'menu-item-type'      => 'post_type',
            ) : array(
                'menu-item-url'       => function_exists('home_url') ? home_url($spec['url']) : $spec['url'],
                'menu-item-type'      => 'custom',
            );
            $new_id = wp_update_nav_menu_item($menu->term_id, 0, $link + array(
                'menu-item-title'     => $spec['title'],
                'menu-item-parent-id' => (int) $parent->ID,
                'menu-item-status'    => 'publish',
                'menu-item-position'  => $last_position + 1,
            ));
            if ($new_id && !is_wp_error($new_id)) {
                $done[] = sprintf('%s => %s > %s', $spec['slug'] ?? $spec['url'], $menu->name, $spec['parent']);
            }
        }
    }

    return $done;
}

function kop_ensure_tool_pages() {
    foreach (kop_tool_page_specs() as $spec) {
        $template_value = 'templates/' . $spec['template'];

        // 1. A page already uses this template anywhere — nothing to do
        //    (a shared template, such as the state trackers', goes by slug).
        if (empty($spec['shared']) && kop_find_template_page_url($spec['template'])) {
            continue;
        }

        // 2. A page with the intended slug exists — assign the template to it.
        $existing = get_page_by_path($spec['slug']);
        if ($existing) {
            update_post_meta($existing->ID, '_wp_page_template', $template_value);
            continue;
        }

        // 3. Create the page.
        $page_id = wp_insert_post(array(
            'post_title'   => $spec['title'],
            'post_name'    => $spec['slug'],
            'post_status'  => $spec['status'],
            'post_type'    => 'page',
            'post_content' => $spec['content'] ?? '',
        ));
        if ($page_id && !is_wp_error($page_id)) {
            update_post_meta($page_id, '_wp_page_template', $template_value);
        }
    }
}
add_action('after_switch_theme', 'kop_ensure_tool_pages');

/**
 * The theme is already active, so after_switch_theme won't fire again. Run the
 * ensure step once (version-flagged) so existing sites get the pages without
 * needing to re-activate the theme.
 *
 * On init as well as admin_init: a page in this list can be linked from the
 * front end (the home page links the inspection hub), and waiting for someone
 * to open wp-admin would leave that link pointing at a 404. Both hooks are
 * guarded by the same option, so the work still happens once.
 */
function kop_maybe_ensure_tool_pages() {
    $version = '29';
    if (get_option('kop_tool_pages_ensured') === $version) {
        return;
    }
    kop_ensure_tool_pages();
    update_option('kop_tool_pages_ensured', $version);
}
add_action('admin_init', 'kop_maybe_ensure_tool_pages');
add_action('init', 'kop_maybe_ensure_tool_pages', 20);

/**
 * kop_ensure_tool_pages() never changes a page that already exists, so the
 * trackers first created as drafts stay drafts after their spec says publish.
 * Publish them once (owner, 2026-10-05), and drop the "under review" sentence
 * West Virginia's draft was created with. A page someone has since trashed or
 * set private is left alone.
 */
function kop_maybe_publish_draft_trackers() {
    $version = '1';
    if (get_option('kop_draft_trackers_published') === $version) {
        return;
    }
    $review_note = ' This tracker is under review and will be published after its coverage is confirmed.';
    foreach (array('wv-reports', 'ia-reports', 'md-reports', 'sd-reports', 'va-reports') as $slug) {
        $page = get_page_by_path($slug);
        if (!$page || $page->post_status !== 'draft') {
            continue;
        }
        $update  = array('ID' => $page->ID, 'post_status' => 'publish');
        $content = str_replace($review_note, '', $page->post_content);
        if ($content !== $page->post_content) {
            $update['post_content'] = wp_slash($content);
        }
        if (!is_wp_error(wp_update_post($update, true))) {
            kop_seed_purge_post($page->ID);
        }
    }
    update_option('kop_draft_trackers_published', $version);
}
add_action('admin_init', 'kop_maybe_publish_draft_trackers');
add_action('init', 'kop_maybe_publish_draft_trackers', 21);

/**
 * Pages whose template is fixed by slug. Unlike kop_tool_page_specs(), several
 * pages can share one template here (state and country hubs), so nothing is
 * skipped because "a page already uses this template". Pages that do not exist
 * are left alone; this list never creates pages.
 *
 * Slug => template file inside templates/ (a page), or
 * slug => array('template' => file, 'post_type' => 'post') for a post that
 * uses a "Template Post Type: post" template.
 */
function kop_template_assignments() {
    return array(
        // Facility Profile posts (phase 2). Hyde School was the pilot; the
        // rest followed once its render diff against the stock layout passed.
        'hyde'                       => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'long-creek'                 => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'the-buckeye-ranch'          => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'asheville-academy'          => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'robert-land-academy'        => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'sweetser'                   => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'me-new-horizons'            => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'good-will-hinckley-roundel' => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'elan'                       => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'summit-achievement'         => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'pathway-family-center'      => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),

        // Hand-written facility pages (phase 4): same profile treatment, content untouched.
        'elevations-rtc'             => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'havenwood-academy'          => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),
        'the-ridge-rtc-maine'        => array('template' => 'single-facility-profile.php', 'post_type' => 'page'),

        // Per-organization document libraries (phase 4). Three of these relied
        // on the inactive CatFolders block and rendered nothing.
        'document-library-discovery-ranch'     => 'page-document-folder.php',
        'document-library-hidden-lake-academy' => 'page-document-folder.php',
        'document-library-montana-academy'     => 'page-document-folder.php',
        'document-library-natsap'              => 'page-document-folder.php',
        'document-library-newport-healthcare'  => 'page-document-folder.php',

        // Navigation hub pages (phase 5): curated editor content plus live modules.
        'history'              => 'page-hub.php',
        'survivors'            => 'page-hub.php',
        'researchreports'      => 'page-hub.php',
        'families'             => 'page-hub.php',
        'where-are-the-kids'   => 'page-hub.php',
        'advocates'            => 'page-hub.php',
        'journalists'          => 'page-hub.php',
        // Its own template since 2026-10-23: the ways to help, written in code (editable in place), not editor copy.
        'volunteer'            => 'page-volunteer.php',
        'law-policy'           => 'page-hub.php',
        'resources'            => 'page-hub.php',
        // Category landing pages that were a bare query block (2026-09-25):
        // the posts list is inc/hub-posts.php.
        'editorials'              => 'page-hub.php',
        'investigatory-spotlight' => 'page-hub.php',
        // How the industry manages its reputation (2026-10-02): the series' articles are below.
        'reputation-management'   => 'page-hub.php',

        // The library's front door (2026-09-25): inc/document-archive.php.
        'document-archive'        => 'page-document-archive.php',

        // Utility and legal pages (2026-09-25): integrations and case metadata
        // remain in editor content / the lawsuits table.
        'links'                                           => 'page-utility.php',
        'anon-submit'                                     => 'page-utility.php',
        'donate'                                          => 'page-utility.php',
        'contact'                                         => 'page-utility.php',
        'no-access'                                       => 'page-utility.php',
        'richardson-v-elevations-rtc-prelitigation-panel-opinion' => 'page-legal-document.php',

        // Long-form articles, timelines and case analyses (phase 6): reading layout only.
        'telling-ai-what-to-say' => 'page-article.php',
        'how-troubled-teen-programs-market-themselves-online' => 'page-article.php',
        'new-names-same-programs' => 'page-article.php',
        'silencing-critics-and-survivors' => 'page-article.php',
        'the-brochure-and-the-record' => 'page-article.php',
        'free-help-paid-by-programs' => 'page-article.php',
        'deceptive-marketing-then-and-now' => 'page-article.php',
        'research-shows' => 'page-article.php',
        'natsap-reputation-plans' => 'page-article.php',
        'advocacy-history'                                             => 'page-article.php',
        'antiquity'                                                    => 'page-article.php',
        'birth-of-the-tti'                                             => 'page-article.php',
        'challenges-in-maine'                                          => 'page-article.php',
        'child-welfare'                                                => 'page-article.php',
        'common-survivor-experiences'                                  => 'page-article.php',
        'corporatization'                                              => 'page-article.php',
        'early-child-control'                                          => 'page-article.php',
        'experimental-group-psychology'                                => 'page-article.php',
        'fundamentalist'                                               => 'page-article.php',
        'gao-2007-report'                                              => 'page-article.php',
        'idd-timeline'                                                 => 'page-article.php',
        'juvenile-justice-timeline'                                    => 'page-article.php',
        'medieval-child-oblation-and-monastic-schools'                 => 'page-article.php',
        'more-than-troubling'                                          => 'page-article.php',
        'notes-quotes-summary'                                         => 'page-article.php',
        'orphanages'                                                   => 'page-article.php',
        'sicaa'                                                        => 'page-article.php',
        'spiritual-abuse'                                              => 'page-article.php',
        'survivor-resources-nature'                                    => 'page-article.php',
        'the-kids-are-not-alright'                                     => 'page-article.php',
        'tti-history-part-one'                                         => 'page-article.php',
        'war-on-drugs'                                                 => 'page-article.php',
        'warehouses-of-neglect'                                        => 'page-article.php',
        'wilderness-therapy-timeline'                                  => 'page-article.php',
        'doe-v-trails-motions'                                         => 'page-article.php',
        'jane-june-doe-v-trails-carolina-et-al-summary'                => 'page-article.php',
        'john-doe-v-trails-complaint-summary-defendant-information'    => 'page-article.php',
        'overview'                                                     => 'page-article.php',

        'wyoming'        => 'page-state.php',
        'australia'      => 'page-country.php',
        'canada'         => 'page-country.php',
        'costa-rica'     => 'page-country.php',
        'fiji'           => 'page-country.php',
        'jamaica'        => 'page-country.php',
        'mexico'         => 'page-country.php',
        'samoa'          => 'page-country.php',
        'united-kingdom' => 'page-country.php',
        'czech-republic'     => 'page-country.php',
        'dominican-republic' => 'page-country.php',
        'italy'              => 'page-country.php',
        'new-zealand'        => 'page-country.php',
        'netherlands'        => 'page-country.php',

        'network-map'        => 'page-network-map.php',
    );
}

/**
 * Slug renames applied before the assignments above. The country template
 * derives the country name from the slug, so "uk" would resolve to "Uk" and
 * match the wrong facilities. WordPress records the old slug and 301s it.
 *
 * Old slug => new slug. Only applied when the old page exists and no page
 * already owns the new slug.
 */
function kop_slug_renames() {
    return array(
        'uk' => 'united-kingdom',
    );
}

/**
 * Pages to move to the trash: empty shells and test scaffolding that a
 * template-driven page has replaced (inc/redirects.php carries their 301s).
 * Trash, not delete, so anything here can be restored from wp-admin.
 *
 * Slug => post type.
 */
function kop_pages_to_trash() {
    return array(
        'test-scripts' => 'page', // inline copy of the facility report viewer
        'admin-tools'  => 'page', // five buttons; the KOP Tools menu lists every tool
        '405-2'        => 'page', // a heading reading "Kids Over Profits" and nothing else

        // 2026-09-25: one file block each, already 301ing to the file
        // (inc/redirects.php keeps working once they are gone). WordPress
        // empties the trash after 30 days, so pages holding hand-written text
        // (international, news, news-2) stay published behind their redirects.
        'edcons'                                                                        => 'page',
        'a-survivors-guide-to-legal-action-against-troubled-teen-industry-programs'     => 'page',
        'overt-and-covert-conversion-therapy-practices-in-therapeutic-boarding-schools' => 'page',
        'doe-v-hyde-complaint'                                                          => 'page',
        'doe-v-hyde-complaint-amended'                                                  => 'page',
        'richardson-complaint'                                                          => 'page',
        'shiver-v-southstone-complaint'                                                 => 'page',
        'shiver-v-southstone-summons'                                                   => 'page',
        'shiver-v-southstone-motion-for-default-judgement'                              => 'page',
        'trinity-teen-solutions-trinity-cross-ranch'                                    => 'page',
        'trinity-teen-trinity-cross-complaint'                                          => 'page',

        // 2026-10-02: the one-post draft of the reputation investigation, split into
        // the /reputation-management/ hub and its four articles.
        'investigatory-spotlight-reputation-management'                                 => 'post',
    );
}

/**
 * Lawsuit records whose document_urls still point at the retired single-file
 * pages on the staging path. Replaced with the files themselves (or the live
 * page, for the Richardson panel opinion, which is four images). Applied only
 * while the stored value still contains "/staging/", so a later manual edit
 * in the lawsuit admin is never overwritten.
 *
 * lawsuits.id => array of URLs.
 */
function kop_lawsuit_document_fixes() {
    return array(
        // Sherman v. Trinity Teen Solutions. The complaint PDF
        // (gov.uscourts.wyd.56518.106.0) is missing from uploads; re-add it
        // in the lawsuit admin once re-uploaded.
        6  => array(
            'https://kidsoverprofits.org/wp-content/uploads/2024/08/Class-Action-Approval-TTS-TCR.pdf',
        ),
        // Anonymous v. Hyde School at South Woodstock
        7  => array(
            'https://kidsoverprofits.org/wp-content/uploads/2024/11/doe-v-hyde-woodstock-complaint.pdf',
            'https://kidsoverprofits.org/wp-content/uploads/2024/11/doe-v-hyde-woodstock-amended-complaint-2.pdf',
        ),
        // Richardson v. Elevations RTC
        10 => array(
            'https://kidsoverprofits.org/wp-content/uploads/2024/08/Ryan-Faust_Elevations-Lawsuit-2024.pdf',
            'https://kidsoverprofits.org/richardson-v-elevations-rtc-prelitigation-panel-opinion/',
        ),
        // Shiver v. Southstone Behavioral Health and Acadia Healthcare
        11 => array(
            'https://kidsoverprofits.org/wp-content/uploads/2024/08/Shiver-v.-Southstone-Complaint.pdf',
            'https://kidsoverprofits.org/wp-content/uploads/2024/08/Shiver-v.-Southstone-Summons.pdf',
            'https://kidsoverprofits.org/wp-content/uploads/2024/08/SouthstoneDefaultMotion.pdf',
        ),
    );
}

/**
 * PDO handle for the init-step data fixes. api/config.php defines $pdo in
 * whatever scope includes it, so a require_once from a second function sees
 * nothing. This helper includes the file (plain require; its function
 * definitions are guarded) once per request, caches the handle, and publishes
 * it as the global $pdo so templates that include config.php at global scope
 * later in the same request still find a connection.
 */
function kop_seed_pdo() {
    static $handle = false;
    if ($handle !== false) {
        return $handle;
    }
    $handle = null;
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        $handle = $GLOBALS['pdo'];
        return $handle;
    }
    $config = get_stylesheet_directory() . '/api/config.php';
    if (!file_exists($config)) {
        return $handle;
    }
    require $config;
    if (isset($pdo) && $pdo instanceof PDO) {
        $handle         = $pdo;
        $GLOBALS['pdo'] = $pdo;
    }
    return $handle;
}

function kop_apply_lawsuit_document_fixes() {
    $fixed = array();
    $pdo   = kop_seed_pdo();
    if (!$pdo) {
        return $fixed;
    }
    try {
        $read  = $pdo->prepare('SELECT document_urls FROM lawsuits WHERE id = ?');
        $write = $pdo->prepare('UPDATE lawsuits SET document_urls = ? WHERE id = ?');
        foreach (kop_lawsuit_document_fixes() as $id => $urls) {
            $read->execute(array((int) $id));
            $current = (string) $read->fetchColumn();
            if ($current === '' || strpos($current, '/staging/') === false) {
                continue;
            }
            $write->execute(array(wp_json_encode(array_values($urls)), (int) $id));
            $fixed[] = (int) $id;
        }
    } catch (Throwable $e) {
        // Leave the records alone; the lawsuit admin can fix them by hand.
    }
    return $fixed;
}

/**
 * Seed posts: drafts assembled offline (seeds/<slug>.json + .html) that are
 * created once so an editor can review and publish them in wp-admin. A seed
 * is skipped when any post or page already owns its slug, so re-running is
 * safe and a trashed or renamed draft is never recreated with the same slug
 * while the original exists.
 *
 * JSON keys: title, slug, post_type, status, content_file, excerpt,
 * categories (slugs), template (file in templates/), meta (key => string),
 * meta_arrays (key => list), acf_field_keys (key => field_xxx so ACF shows
 * the value in the editor), seed_version (bump to refresh again).
 *
 * allow_published (bool) + last_seed_modified_gmt: refresh a published page
 * too, but only while its post_modified_gmt still equals the stamp the seed
 * was assembled against, so a wp-admin edit made since is never overwritten.
 *
 * overwrite_existing (bool): replace the content of a post that already
 * exists, published or not, once per seed_version. Used for makeovers of
 * hand-written pages; WordPress keeps the previous content as a revision.
 */
function kop_seed_posts() {
    return array(
        // Personnel Profile research drafts; remain unpublished until reviewed.
        'matthew-israel.json',
        'tom-bratter.json',
        'mel-wasserman.json',
        'mel-sembler.json',
        'larry-dean-olsen.json',
        'david-gilcrease.json',
        'joe-ricci.json',
        'jared-balmer.json',
        'robert-lichfield.json',
        'jan-moss-courtney.json',
        'sue-crowell.json',
        'lester-roloff.json',
        // TTI figure profiles from the Oct 2026 research document (drafts).
        'jay-ripley.json',
        'rosemary-tippett.json',
        'joe-gauld.json',
        'chuck-dederich.json',
        'art-barker.json',
        'brad-reedy.json',
        'kimball-delamare.json',
        'tim-dupell.json',
        'shayne-and-sheri-gallagher.json',
        'ken-huey.json',
        'kreg-gillman.json',
        'don-vardell.json',
        'david-lepere.json',
        'steve-cartisano.json',
        'ken-kay.json',
        'robert-crist.json',
        'jack-eckerd.json',
        'david-wilkerson.json',
        'wiley-cameron.json',
        'boyd-and-stephanie-householder.json',
        'argiros-family.json',
        'michael-gass.json',
        'lon-woodbury.json',
        'john-santa.json',
        'kent-tasso.json',
        'cheryl-kehl.json',
        'cat-jennings.json',
        'john-mercer.json',
        'tim-brace.json',
        'karr-farnsworth.json',
        'j-ralph-atkin.json',
        'larry-carter.json',
        'jeff-smith.json',
        'miller-newton.json',
        'graham-shannonhouse.json',
        'tammy-behrman-darren-prince.json',
        'john-singleton.json',
        'bill-lane.json',
        'andy-erkis.json',
        'provo-canyon-school.json', // Facility Profile draft assembled 2026-09-11
        'discovery-ranch.json',      // Facility Profile draft assembled 2026-09-11
        'nc-reports.json',           // /nc-reports/ page for the NC adapter, 2026-09-16
        // Country hubs the International map links to but that had no page
        // (2026-09-17). Slugs match the country names the facility data uses.
        'country-czech-republic.json',              
        'country-dominican-republic.json',          
        'country-italy.json',                       
        'country-new-zealand.json',                 
        'country-netherlands.json',                 
        'hyde.json',                                // Hyde School profile makeover (overwrite_existing), 2026-09-17
        'network-map.json',                         // /network-map/ page for the network map, 2026-09-17
        // History section reformatted 2026-09-17: hub, two index pages, ten
        // timelines, and the prose overview. Published pages; each seed
        // carries the post_modified_gmt it was assembled against and is
        // skipped if the page was edited since (allow_published).
        'history/history.json',
        'history/early-child-control.json',
        'history/birth-of-the-tti.json',
        'history/antiquity.json',
        'history/medieval-child-oblation-and-monastic-schools.json',
        'history/orphanages.json',
        'history/idd-timeline.json',
        'history/juvenile-justice-timeline.json',
        'history/fundamentalist.json',
        'history/wilderness-therapy-timeline.json',
        'history/experimental-group-psychology.json',
        'history/war-on-drugs.json',
        'history/corporatization.json',
        'history/advocacy-history.json',
        'history/tti-history-part-one.json',
        // Links page: one link card's image pointed at a deleted attachment (2026-09-25).
        'links.json',
        // How the industry manages its reputation: a hub and four articles, drafts
        // until the owner publishes them (2026-10-02; replaces the single post of 2026-10-01).
        'reputation/reputation-management.json',
        'reputation/telling-ai-what-to-say.json',
        'reputation/how-troubled-teen-programs-market-themselves-online.json',
        'reputation/new-names-same-programs.json',
        'reputation/silencing-critics-and-survivors.json',
        'reputation/the-brochure-and-the-record.json',
        'reputation/natsap-reputation-plans.json',
        'reputation/free-help-paid-by-programs.json',
        'reputation/deceptive-marketing-then-and-now.json',
        'reputation/research-shows.json',
        // Manipulation Watch: what changed on program websites since the last scan
        // (scripts/seo-scan.py --out, scripts/seo-scan-compare.py), a draft for the owner (2026-10-13).
        'reputation/manipulation-watch-2026-10.json',
        // Backgrounder for reporters: what each state publishes about its programs, from the
        // state-by-state check in docs/state-inspection-reports/plans/research-log.md (2026-10-13).
        'law-policy/what-states-publish.json',
    );
}

/**
 * Purge a page a seed just changed from the LiteSpeed page cache. Seeds write
 * the post outside the editor, and a cached copy is kept up to a week, so
 * without this the public page goes on showing the old text (2026-11-30:
 * /natsap-reputation-plans/ kept a sentence the owner had asked to remove).
 * The hook does nothing when LiteSpeed Cache is not active (Flywheel, tests).
 * A slug rename passes the old address too, which is cached under that URL.
 */
function kop_seed_purge_post($post_id, $old_url = '') {
    $post_id = (int) $post_id;
    if ($post_id <= 0 || !function_exists('do_action')) {
        return;
    }
    clean_post_cache($post_id);
    do_action('litespeed_purge_post', $post_id);
    if ($old_url !== '') {
        do_action('litespeed_purge_url', $old_url);
    }
}

function kop_apply_seed_posts() {
    $created = array();
    $dir = trailingslashit(get_stylesheet_directory()) . 'seeds/';
    // This runs on init for whoever made the request, usually nobody logged
    // in, and WordPress then passes post content through kses, which strips
    // iframes (video embeds) and other markup an editor with unfiltered_html
    // could save. The seed files are trusted theme files, so save them the
    // way an administrator would.
    $kses_active = (bool) has_filter('content_save_pre', 'wp_filter_post_kses');
    if ($kses_active) {
        kses_remove_filters();
    }
    foreach (kop_seed_posts() as $file) {
        $path = $dir . $file;
        if (!file_exists($path)) {
            continue;
        }
        $spec = json_decode((string) file_get_contents($path), true);
        if (!is_array($spec) || empty($spec['slug']) || empty($spec['content_file'])) {
            continue;
        }
        $post_type    = !empty($spec['post_type']) ? $spec['post_type'] : 'post';
        $seed_version = (int) ($spec['seed_version'] ?? 1);
        $content_path = $dir . $spec['content_file'];
        if (!file_exists($content_path)) {
            continue;
        }
        $existing = get_page_by_path($spec['slug'], OBJECT, array('post', 'page'));
        if ($existing) {
            // Refresh only a draft nobody has edited since the seed made it
            // (post_modified still equals post_date) and only when the seed
            // file carries a newer seed_version. Anything an editor touched
            // is left alone, unless the seed says overwrite_existing: then
            // the content is replaced once per seed_version and the old
            // content survives as a post revision.
            $applied   = (int) get_post_meta($existing->ID, '_kop_seed_version', true);
            $seed_mod  = (string) get_post_meta($existing->ID, '_kop_seed_modified', true);
            $overwrite = !empty($spec['overwrite_existing']);
            $stamp_ok  = $existing->post_modified_gmt === $existing->post_date_gmt
                || ($seed_mod !== '' && $existing->post_modified_gmt === $seed_mod)
                || (!empty($spec['last_seed_modified_gmt']) && $existing->post_modified_gmt === $spec['last_seed_modified_gmt']);
            // A published page is refreshed when the seed says allow_published
            // and the page still carries the modified stamp the seed was
            // assembled against, so an edit made in wp-admin after the seed
            // was written is never overwritten. overwrite_existing skips the
            // stamp check entirely.
            $untouched = $stamp_ok && ($existing->post_status === 'draft' || !empty($spec['allow_published']));
            if ($seed_version <= $applied || (!$untouched && !$overwrite)) {
                continue;
            }
            $update = array(
                'ID'           => $existing->ID,
                'post_title'   => (string) ($spec['title'] ?? $existing->post_title),
                'post_content' => wp_slash((string) file_get_contents($content_path)),
                'post_excerpt' => wp_slash((string) ($spec['excerpt'] ?? $existing->post_excerpt)),
            );
            if ($overwrite || $existing->post_status !== 'draft') {
                // Keep the previous content in the revision history.
                wp_save_post_revision($existing->ID);
            } else {
                // Keep post_modified equal to post_date so the draft still
                // counts as untouched for the next seed_version.
                $update['post_date']         = $existing->post_date;
                $update['post_date_gmt']     = $existing->post_date_gmt;
                $update['post_modified']     = $existing->post_date;
                $update['post_modified_gmt'] = $existing->post_date_gmt;
            }
            $result = wp_update_post($update, true);
            if (!$result || is_wp_error($result)) {
                continue;
            }
            $post_id = $existing->ID;
        } else {
            $post_id = wp_insert_post(array(
                'post_title'   => (string) ($spec['title'] ?? $spec['slug']),
                'post_name'    => (string) $spec['slug'],
                'post_type'    => $post_type,
                'post_status'  => !empty($spec['status']) ? $spec['status'] : 'draft',
                'post_content' => wp_slash((string) file_get_contents($content_path)),
                'post_excerpt' => wp_slash((string) ($spec['excerpt'] ?? '')),
            ), true);
            if (!$post_id || is_wp_error($post_id)) {
                continue;
            }
        }
        update_post_meta($post_id, '_kop_seed_version', $seed_version);
        $saved = get_post($post_id);
        if ($saved) {
            update_post_meta($post_id, '_kop_seed_modified', $saved->post_modified_gmt);
        }
        if (!empty($spec['categories']) && is_array($spec['categories'])) {
            $term_ids = array();
            foreach ($spec['categories'] as $cat_slug) {
                $term = get_term_by('slug', $cat_slug, 'category');
                if ($term && !is_wp_error($term)) {
                    $term_ids[] = (int) $term->term_id;
                }
            }
            if ($term_ids) {
                wp_set_post_categories($post_id, $term_ids);
            }
        }
        if (!empty($spec['template'])) {
            update_post_meta($post_id, '_wp_page_template', 'templates/' . $spec['template']);
        }
        $keys = !empty($spec['acf_field_keys']) && is_array($spec['acf_field_keys']) ? $spec['acf_field_keys'] : array();
        foreach (array('meta', 'meta_arrays') as $bucket) {
            if (empty($spec[$bucket]) || !is_array($spec[$bucket])) {
                continue;
            }
            foreach ($spec[$bucket] as $key => $value) {
                update_post_meta($post_id, $key, $value);
                if (isset($keys[$key])) {
                    update_post_meta($post_id, '_' . $key, $keys[$key]);
                }
            }
        }
        // Last, after the meta and categories, so the next visitor gets the
        // finished page.
        kop_seed_purge_post($post_id);
        $created[] = $spec['slug'];
    }
    if ($kses_active) {
        kses_init_filters();
    }
    return $created;
}
/**
 * The table prefix when admin saves write the v2 facility tables
 * (inc/facility-v2-writer.php), else null. The facility seeds below write
 * there instead of the frozen legacy tables.
 */
function kop_seed_v2_prefix(PDO $pdo) {
    global $wpdb;
    require_once trailingslashit(get_stylesheet_directory()) . 'inc/facility-v2-writer.php';
    return kop_v2_writes_active($pdo, $wpdb->prefix) ? $wpdb->prefix : null;
}
/**
 * facility records filled in offline (seeds/facility-records.json).
 * Each entry names a row by id and unique_name and carries the facility
 * object fields to merge in. The merge replaces each listed top-level field
 * of data.facility (identification, staff, ...) and leaves the rest of the
 * row alone. Applied once per entry version, tracked by
 * data.facility.kopProfileVersion, so later edits in the data form persist.
 */
/**
 * Once per KOP_STAFF_DEDUPE_VERSION: re-save every facility whose staff lists
 * name one person twice under one role, so kop_facility_save() folds them
 * (kop_facility_staff_dedupe(); 16 lists, 59 entries on 2026-10-13).
 * Returns the ids it rewrote.
 */
define('KOP_STAFF_DEDUPE_VERSION', 1);
function kop_apply_staff_dedupe() {
    $done = array();
    if ((int) get_option('kop_staff_dedupe_version', 0) >= KOP_STAFF_DEDUPE_VERSION) {
        return $done;
    }
    $pdo = kop_seed_pdo();
    $prefix = $pdo ? kop_seed_v2_prefix($pdo) : null;
    if (!$pdo || $prefix === null || !function_exists('kop_facility_staff_dedupe')) {
        return $done;
    }
    $opts = array('pdo' => $pdo, 'prefix' => $prefix);
    try {
        $rows = $pdo->query('SELECT id, json_data FROM ' . kop_facility_table('facilities', $opts))->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $doc = json_decode((string) $row['json_data'], true);
            $hit = false;
            foreach (array('administrator', 'notableStaff') as $list) {
                $l = (array) ($doc['staff'][$list] ?? array());
                if (count(kop_facility_staff_dedupe($l)) !== count($l)) $hit = true;
            }
            if (!$hit) continue;
            $id = (int) $row['id'];
            kop_v2_with_write_lock($pdo, function () use ($id, $opts) {
                $stored = kop_facility_load($id, $opts);
                if (!$stored) return;
                $doc = kop_facility_normalize(kop_facility_to_legacy($stored['doc']), array('facility_id' => $stored['id'], 'unique_name' => $stored['unique_name']));
                $doc['provenance'] = $stored['doc']['provenance'];
                kop_facility_save($doc, $opts + array('skip_memberships' => true));
            });
            $done[] = $id;
        }
        update_option('kop_staff_dedupe_version', KOP_STAFF_DEDUPE_VERSION, false);
    } catch (Throwable $e) {
        error_log('kop_apply_staff_dedupe: ' . $e->getMessage());
    }
    return $done;
}

/**
 * Once per KOP_STAFF_COPY_YEARS_VERSION: take off the staff years that are only the
 * date a wiki page was copied (inc/staff-copy-years.php, kop_scy_pass(); undo with kop_scy_undo()).
 */
define('KOP_STAFF_COPY_YEARS_VERSION', 6);   // 2: HEAL years too (owner, 2026-10-30); 3: every "before" year, copy-year ranges; 4: undated wiki sources are 2025 copies; 5: ranges ending at the copy year (Claude note #19); 6: a wiki-tagged range on an entry citing another page (Claude note #20)
function kop_apply_staff_copy_years() {
    if ((int) get_option('kop_staff_copy_years_version', 0) >= KOP_STAFF_COPY_YEARS_VERSION || !function_exists('kop_scy_pass')) {
        return array();
    }
    $pdo = kop_seed_pdo();
    $prefix = $pdo ? kop_seed_v2_prefix($pdo) : null;
    if (!$pdo || $prefix === null) {
        return array();
    }
    try {
        $done = kop_scy_pass(array('pdo' => $pdo, 'prefix' => $prefix));
        update_option('kop_staff_copy_years_version', KOP_STAFF_COPY_YEARS_VERSION, false);
        return $done;
    } catch (Throwable $e) {
        error_log('kop_apply_staff_copy_years: ' . $e->getMessage());
        return array();
    }
}

/**
 * Corrections to people's past jobs (seeds/person-job-fixes.json, kop_pjobs_apply_fixes()), each once by its key;
 * the keys applied are kept in the option kop_person_job_fixes_done. Undo per job on KOP Tools > People > Past jobs.
 */
function kop_apply_person_job_fixes() {
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/person-job-fixes.json';
    $seed = file_exists($path) ? json_decode((string) file_get_contents($path), true) : null;
    if (!is_array($seed) || empty($seed['fixes']) || !function_exists('kop_pjobs_apply_fixes')) {
        return array();
    }
    $done = (array) get_option('kop_person_job_fixes_done', array());
    try {
        $out = kop_pjobs_apply_fixes((array) $seed['fixes'], $done);
    } catch (Throwable $e) {
        error_log('kop_apply_person_job_fixes: ' . $e->getMessage());
        return array();
    }
    update_option('kop_person_job_fixes_done', $done, false);
    return $out;
}

function kop_apply_facility_record_seeds() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/facility-records.json';
    if (!file_exists($path)) {
        return $done;
    }
    $entries = json_decode((string) file_get_contents($path), true);
    if (!is_array($entries)) {
        return $done;
    }
    $pdo = kop_seed_pdo();
    if (!$pdo) {
        return $done;
    }
    $v2_prefix = kop_seed_v2_prefix($pdo);
    if ($v2_prefix !== null) {
        foreach ($entries as $entry) {
            try {
                $seed_ctx = array('via' => 'seed', 'source_label' => (string) ($entry['source'] ?? ''), 'source_url' => (string) ($entry['source_url'] ?? ''));
                if (function_exists('kop_corrections_context_push')) kop_corrections_context_push($seed_ctx);
                try {
                    $applied = kop_v2_apply_facility_record_seed($pdo, $v2_prefix, (array) $entry);
                } finally {
                    if (function_exists('kop_corrections_context_pop')) kop_corrections_context_pop();
                }
                if ($applied) {
                    $done[] = (int) $entry['id'];
                }
            } catch (Throwable $e) {
                // Leave the record alone; the data form can fill it by hand.
            }
        }
        return $done;
    }
    return $done;
}

/**
 * Document folders for directory records (consultants, transporters,
 * providers), so each card's "Documents on file" shows them
 * (js/directory-documents.js). Keyed by table and unique_name. Sets
 * documentFolderId only where the record has none, so a folder chosen
 * later in the data form is never overwritten.
 */
function kop_directory_folder_links() {
    return array(
        // Matched by name against the media library, 2026-09-30. The only
        // consultants with a folder of their own; Tippett's (under Three
        // Springs Inc) holds 10 documents, Johnson's is empty so far.
        'referrers_master' => array(
            'Rosemary Tippett' => 24,
            'Angela Johnson'   => 2391,
        ),
    );
}

function kop_apply_directory_folder_links() {
    $done = array();
    $pdo = function_exists('kop_seed_pdo') ? kop_seed_pdo() : null;
    if (!$pdo) {
        return $done;
    }
    foreach (kop_directory_folder_links() as $table => $links) {
        foreach ($links as $name => $folder) {
            $stmt = $pdo->prepare("SELECT id, json_data FROM `{$table}` WHERE unique_name = ?");
            $stmt->execute(array($name));
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $record = $row ? json_decode((string) $row['json_data'], true) : null;
            if (!is_array($record)) {
                continue;
            }
            if (!empty($record['documentFolderId']) || !empty($record['data']['documentFolderId'])) {
                continue;
            }
            $record['documentFolderId'] = (int) $folder;
            if (isset($record['data']) && is_array($record['data'])) {
                $record['data']['documentFolderId'] = (int) $folder;
            }
            $pdo->prepare("UPDATE `{$table}` SET json_data = ?, updated_at = NOW() WHERE id = ?")
                ->execute(array(wp_json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $row['id']));
            $done[] = $name . ' => folder ' . (int) $folder;
        }
    }
    return $done;
}
/**
 * Alternate names for operator (company) projects (seeds/operator-aliases.json).
 * Each entry names a facilities_v2 row by id and unique_name and lists
 * names to add to operator.otherNames. Names already present (any case) are
 * skipped, so the step is idempotent and never removes a name.
 */
/**
 * A misspelled name corrected on deploy (seeds/name-corrections.json): each
 * entry replaces "from" with "to" in the listed columns of a few known tables
 * (pending Woodbury/wiki fact proposals, a wiki entry's editor copy). Records,
 * People and the network map are fixed at their own sources; this reaches the
 * copies they never read. Idempotent: once replaced, nothing matches.
 */
function kop_apply_name_correction_seeds() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/name-corrections.json';
    $entries = file_exists($path) ? json_decode((string) file_get_contents($path), true) : null;
    $pdo = kop_seed_pdo();
    if (!is_array($entries) || !$pdo) {
        return $done;
    }
    $prefix = kop_seed_v2_prefix($pdo);
    if ($prefix === null) {
        return $done;
    }
    // Only these tables and columns, each with its row filter.
    $allowed = array(
        'woodbury_facts'   => array('table' => $prefix . 'kop_woodbury_facts', 'columns' => array('value', 'label', 'extra'), 'where' => "status = 'pending'"),
        'wiki_submissions' => array('table' => 'wiki_submissions', 'columns' => array('json_data', 'generated_markdown'), 'where' => '1 = 1'),
    );
    foreach ($entries as $e) {
        $from = (string) ($e['from'] ?? '');
        $to   = (string) ($e['to'] ?? '');
        if (mb_strlen($from) < 5 || $to === '' || $from === $to) {
            continue;
        }
        foreach ((array) ($e['targets'] ?? array()) as $t) {
            $spec = $allowed[$t['in'] ?? ''] ?? null;
            if (!$spec) {
                continue;
            }
            $where = $spec['where'];
            $args  = array();
            if (!empty($t['ids'])) {
                $ids = array_map('intval', (array) $t['ids']);
                $where .= ' AND id IN (' . implode(',', $ids) . ')';
            }
            foreach ($spec['columns'] as $col) {
                try {
                    $st = $pdo->prepare("UPDATE `{$spec['table']}` SET `$col` = REPLACE(`$col`, ?, ?) WHERE $where AND `$col` LIKE ?");
                    $st->execute(array($from, $to, '%' . $from . '%'));
                    if ($st->rowCount()) {
                        $done[] = $spec['table'] . '.' . $col . ': ' . $st->rowCount();
                    }
                } catch (Throwable $ex) {
                    error_log('kop_apply_name_correction_seeds: ' . $ex->getMessage());
                }
            }
        }
    }
    return $done;
}

/**
 * Two records merged on deploy (seeds/facility-merges.json), for a pair the
 * Merge Duplicates screen never offers. Each runs once: only while both
 * records are on file under the names given and the dropped one was never
 * merged; logged like a merge from the screen, so its Merged tab can undo it.
 * 'as_duplicate': true merges a pair whose names read as a rename as one
 * program (the owner says it is the same place, no years per name); 'alias'
 * files the dropped name as an other name (kop_fmerge_do_merge()); 'rename':
 * {"year": N} merges a renamed pair as a rename (keep = the later name).
 */
function kop_apply_facility_merge_seeds() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/facility-merges.json';
    if (!file_exists($path) || !function_exists('kop_fmerge_do_merge')) {
        return $done;
    }
    $entries = json_decode((string) file_get_contents($path), true);
    $pdo     = kop_seed_pdo();
    if (!is_array($entries) || !$pdo) {
        return $done;
    }
    $prefix = kop_seed_v2_prefix($pdo);
    if ($prefix === null) {
        return $done;
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $name = $pdo->prepare('SELECT unique_name FROM facilities_v2 WHERE id = ?');
    foreach ($entries as $e) {
        $keep = (int) ($e['keep'] ?? 0);
        $drop = (int) ($e['drop'] ?? 0);
        $merged = kop_facility_merged_into();
        if (!$keep || !$drop || $keep === $drop || isset($merged['ids'][$drop])) {
            continue;
        }
        $name->execute(array($keep));
        $k = $name->fetchColumn();
        $name->execute(array($drop));
        $d = $name->fetchColumn();
        if ($k !== (string) ($e['keep_name'] ?? '') || $d !== (string) ($e['drop_name'] ?? '')) {
            continue;
        }
        try {
            $dup = $e['as_duplicate'] ?? false;
            // 'rename': {"year": N} merges as a rename, the way Merge Duplicates > Renamed programs does: 'keep' is the
            // later name, 'drop' the earlier one, which keeps its own years and what was filed under it.
            $rename = null;
            if (!empty($e['rename']) && is_array($e['rename'])) {
                $year = (int) ($e['rename']['year'] ?? 0);
                $rename = array('year' => $year, 'earlier' => array('end' => $year ?: null), 'later' => array('start' => $year ?: null));
            }
            $done[] = $rename
                ? kop_fmerge_do_merge($pdo, $prefix, $keep, $drop, 'seed', $rename)
                : kop_fmerge_do_merge($pdo, $prefix, $keep, $drop, 'seed', null, $dup === 'alias' ? 'alias' : !empty($dup));
        } catch (Throwable $ex) {
            error_log('kop_apply_facility_merge_seeds: ' . $ex->getMessage());
        }
    }
    if ($done && function_exists('kop_fmerge_flush')) {
        kop_fmerge_flush();
    }
    return $done;
}

/**
 * Company records added offline (seeds/operator-records.json). Each entry is
 * created once, the way KOP Tools creates a company (kop_v2_save_form_project),
 * when no company has its name, then tied to the facility records it lists in
 * kop_operator_facilities. The links carry the entry's relationship ('past'
 * for a company that no longer runs the place) and a high sort order, so each
 * facility keeps its own current company first. Idempotent: an existing
 * company of that name is reused and existing links are left alone; a listed
 * facility is linked only when its unique_name still matches; one marked
 * 'drop' has its link taken off instead. An entry's 'drop_notes' takes those
 * notes off an existing company (a seeded note later found wrong). Its
 * 'fix_fields' ({field: {from, to}}) corrects one of an existing company's
 * operator fields, only while it still holds exactly the wrong value, so a
 * hand edit made since is never overwritten.
 *
 * A company named like one of its programs (Three Points Center) gives its
 * own 'unique_name' ("Three Points Center (company)"): the record key must
 * differ from the program's, the name people read stays the same, as for
 * Embark (key "Embark", name "Embark Behavioral Health").
 */
function kop_apply_operator_record_seeds() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/operator-records.json';
    if (!file_exists($path)) {
        return $done;
    }
    $entries = json_decode((string) file_get_contents($path), true);
    $pdo     = kop_seed_pdo();
    if (!is_array($entries) || !$pdo) {
        return $done;
    }
    $prefix = kop_seed_v2_prefix($pdo);
    if ($prefix === null) {
        return $done;
    }
    $find  = $pdo->prepare("SELECT id FROM `{$prefix}kop_operators` WHERE name = ? ORDER BY id LIMIT 1");
    $check = $pdo->prepare('SELECT unique_name FROM facilities_v2 WHERE id = ?');
    $has   = $pdo->prepare("SELECT COUNT(*) FROM `{$prefix}kop_operator_facilities` WHERE operator_id = ? AND facility_id = ?");
    $link  = $pdo->prepare("INSERT INTO `{$prefix}kop_operator_facilities` (operator_id, facility_id, relationship, sort_order) VALUES (?, ?, ?, ?)");
    foreach ($entries as $entry) {
        $name = trim((string) ($entry['name'] ?? ''));
        if ($name === '' || empty($entry['operator']) || !is_array($entry['operator'])) {
            continue;
        }
        try {
            $find->execute(array($name));
            $id = (int) $find->fetchColumn();
            if (!$id) {
                $key = trim((string) ($entry['unique_name'] ?? '')) ?: $name;
                if (kop_v2_name_taken($pdo, $prefix, $key)) {
                    continue; // a program record has this key: leave it for a person to sort out
                }
                $data = array(
                    'operator'   => array('name' => $name) + $entry['operator'],
                    'facilities' => array(),
                );
                $result = kop_v2_save_form_project($pdo, $prefix, $key, $data, 'companies', array('partial' => true, 'timestamp' => gmdate('c')));
                $id = (int) ($result['operator_id'] ?? 0);
            } else {
                // An existing company only gains the seed's notes it does not have yet; nothing else is touched.
                $read = $pdo->prepare("SELECT json_data FROM `{$prefix}kop_operators` WHERE id = ?");
                $read->execute(array($id));
                $json = json_decode((string) $read->fetchColumn(), true);
                if (is_array($json) && isset($json['operator']) && is_array($json['operator'])) {
                    $notes = array_values((array) ($json['operator']['notes'] ?? array()));
                    // "drop_notes": notes an earlier seed wrote that turned out wrong; they come off before the new ones go in.
                    $kept = array_values(array_diff($notes, (array) ($entry['drop_notes'] ?? array())));
                    $add = array_values(array_diff((array) ($entry['operator']['notes'] ?? array()), $kept));
                    $fixed = false;
                    foreach ((array) ($entry['fix_fields'] ?? array()) as $field => $fix) {
                        if (is_array($fix) && array_key_exists('to', $fix)
                            && (string) ($json['operator'][$field] ?? '') === (string) ($fix['from'] ?? '')) {
                            $json['operator'][$field] = $fix['to'];
                            $fixed = true;
                        }
                    }
                    if ($add || $fixed || count($kept) !== count($notes)) {
                        if ($add || count($kept) !== count($notes)) {
                            $notes = $kept;
                            // In the seed's (date) order, notes added by hand after them.
                            $seed = array_values((array) ($entry['operator']['notes'] ?? array()));
                            $json['operator']['notes'] = array_merge($seed, array_values(array_diff($notes, $seed)));
                        }
                        if (function_exists('kop_corrections_record_json')) {
                            $was = $pdo->prepare("SELECT json_data FROM `{$prefix}kop_operators` WHERE id = ?");
                            $was->execute(array($id));
                            kop_corrections_with(array('via' => 'seed'), function () use ($pdo, $prefix, $id, $was, $json) {
                                return kop_corrections_record_json(array('pdo' => $pdo, 'prefix' => $prefix), 'company', $id, '', (string) $was->fetchColumn(), $json);
                            });
                        }
                        $pdo->prepare("UPDATE `{$prefix}kop_operators` SET json_data = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?")
                            ->execute(array(json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id));
                        if ($fixed && function_exists('kop_record_changed')) kop_record_changed('operator', array($id));
                    }
                }
            }
            if (!$id) {
                continue;
            }
            foreach ((array) ($entry['facilities'] ?? array()) as $f) {
                $fid = (int) ($f['id'] ?? 0);
                $check->execute(array($fid));
                if (!$fid || $check->fetchColumn() !== (string) ($f['unique_name'] ?? '')) {
                    continue;
                }
                // "drop": true takes a seeded link off again (and keeps it off on later runs).
                if (!empty($f['drop'])) {
                    $pdo->prepare("DELETE FROM `{$prefix}kop_operator_facilities` WHERE operator_id = ? AND facility_id = ?")
                        ->execute(array($id, $fid));
                    if (function_exists('kop_record_changed')) kop_record_changed('facility', array($fid));
                    continue;
                }
                $rel = in_array($f['relationship'] ?? '', array('current', 'past', 'other'), true) ? $f['relationship'] : 'past';
                $has->execute(array($id, $fid));
                if ((int) $has->fetchColumn()) {
                    // "update": true corrects an existing link's relationship (a merge can carry one over as current).
                    if (!empty($f['update'])) {
                        $pdo->prepare("UPDATE `{$prefix}kop_operator_facilities` SET relationship = ?, sort_order = ? WHERE operator_id = ? AND facility_id = ? AND relationship <> ?")
                            ->execute(array($rel, 90, $id, $fid, $rel));
                    }
                    continue;
                }
                $link->execute(array($id, $fid, $rel, 90));
            }
            $done[] = $id;
        } catch (Throwable $e) {
            // Leave it; the company can be made by hand at KOP Tools.
        }
    }
    if ($done && function_exists('kop_operator_pages_index')) {
        kop_operator_pages_index(true);
    }
    return $done;
}

function kop_apply_operator_alias_seeds() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/operator-aliases.json';
    if (!file_exists($path)) {
        return $done;
    }
    $entries = json_decode((string) file_get_contents($path), true);
    $pdo     = kop_seed_pdo();
    if (!is_array($entries) || !$pdo) {
        return $done;
    }
    $v2_prefix = kop_seed_v2_prefix($pdo);
    if ($v2_prefix !== null) {
        foreach ($entries as $entry) {
            if (empty($entry['id']) || empty($entry['unique_name']) || empty($entry['add_other_names'])) {
                continue;
            }
            try {
                if (kop_v2_add_operator_other_names($pdo, $v2_prefix, (int) $entry['id'], (string) $entry['unique_name'], (array) $entry['add_other_names'])) {
                    $done[] = (int) $entry['id'];
                }
            } catch (Throwable $e) {
                // Leave the operator alone; the data form can add the names by hand.
            }
        }
        return $done;
    }
    return $done;
}
/**
 * Facilities researched offline that are missing from the data
 * (seeds/new-facilities.json). Each entry names a state profile in
 * locations_master by id and unique_name and carries a full facility object.
 * The facility is appended to that profile's data.facilities unless an entry
 * with the same name is already there, and gets a __facility_ref row through
 * the same promotion path the data form uses. Idempotent by name. A name
 * that is a young adult program's (kop_ya_find_by_name()) is never added: it
 * was moved out of the facility records, and on 2026-09-30 this seed put two
 * moved programs back as facilities the same night.
 *
 * Two optional keys, used only when the entry's record is created (never on a
 * record already on file): "provenance_source" names the list it came from in
 * provenance.source (the form path writes 'admin-form'), and "home_of"
 * {id, unique_name} makes it a home of that record, as KOP Tools > Program
 * Homes does (kop_program_homes_group(); undone on its Grouped tab). The tie
 * is left off when that id no longer carries that unique_name.
 */
function kop_new_facility_seed_extras(PDO $pdo, $prefix, $id, array $entry) {
    $id = (int) $id;
    if ($id <= 0) {
        return;
    }
    $opts   = array('pdo' => $pdo, 'prefix' => $prefix);
    $source = trim((string) ($entry['provenance_source'] ?? ''));
    if ($source !== '') {
        try {
            kop_v2_with_write_lock($pdo, function () use ($id, $opts, $source) {
                $stored = kop_facility_load($id, $opts);
                if (!$stored) {
                    return;
                }
                $doc = $stored['doc'];
                $doc['provenance']['source'] = $source;
                kop_facility_save($doc, $opts + array('skip_memberships' => true));
            });
        } catch (Throwable $e) {
            error_log('kop_new_facility_seed_extras: source of #' . $id . ': ' . $e->getMessage());
        }
    }
    $parent_id = (int) ($entry['home_of']['id'] ?? 0);
    if ($parent_id > 0 && $parent_id !== $id && function_exists('kop_program_homes_group')) {
        try {
            $t = kop_migration_tables($prefix);
            $q = $pdo->prepare("SELECT unique_name FROM `{$t['facilities']}` WHERE id = ?");
            $q->execute(array($parent_id));
            $found = $q->fetchColumn();
            $q->closeCursor();
            if ($found !== false && (string) $found === (string) ($entry['home_of']['unique_name'] ?? '')) {
                kop_program_homes_group(array($id => (string) $entry['facility']['identification']['name']), $parent_id, '', $opts);
            } else {
                error_log('kop_new_facility_seed_extras: #' . $id . ' not tied, #' . $parent_id . ' is not "' . ($entry['home_of']['unique_name'] ?? '') . '"');
            }
        } catch (Throwable $e) {
            error_log('kop_new_facility_seed_extras: home tie of #' . $id . ': ' . $e->getMessage());
        }
    }
}

function kop_apply_new_facility_seeds() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/new-facilities.json';
    if (!file_exists($path)) {
        return $done;
    }
    $entries = json_decode((string) file_get_contents($path), true);
    $pdo     = kop_seed_pdo();
    if (!is_array($entries) || !$pdo) {
        return $done;
    }
    $v2_prefix = kop_seed_v2_prefix($pdo);
    if ($v2_prefix !== null) {
        // The facility is saved once and placed on the named profile. One that
        // is already in the data (same name, same state) is left alone: saving
        // the seed's copy again on every run put back whatever it said, so an
        // edit made since, in the data form or in seeds/facility-records.json,
        // was undone at the next deploy. Corrections go in facility-records.
        $t = kop_migration_tables($v2_prefix);
        $exists = $pdo->prepare("SELECT id FROM `{$t['facilities']}` WHERE name_key = ? AND (? = '' OR state IS NULL OR state = '' OR state = ?) LIMIT 1");
        $ya = function_exists('kop_ya_pdo') ? kop_ya_pdo() : null;
        $ya = $ya && kop_ya_ready($ya) ? $ya : null;
        foreach ($entries as $entry) {
            $facility = $entry['facility'] ?? null;
            if (empty($entry['location_name']) || !is_array($facility) || trim((string) ($facility['identification']['name'] ?? '')) === '') {
                continue;
            }
            if ($ya && kop_ya_find_by_name($ya, (string) $facility['identification']['name'])) {
                continue; // a young adult program now
            }
            $state = strtoupper(trim((string) ($facility['locationDetails']['state'] ?? '')));
            $exists->execute(array(kop_facility_name_key((string) $facility['identification']['name']), $state, $state));
            $found = $exists->fetchColumn();
            $exists->closeCursor();
            if ($found) {
                continue;
            }
            try {
                $result = kop_v2_save_form_project($pdo, $v2_prefix, (string) $entry['location_name'], array('facilities' => array($facility)), 'locations', array('partial' => true));
                if ($result['created'] || $result['placed']) {
                    $done[] = (int) reset($result['ids']);
                }
                if ($result['created']) {
                    kop_new_facility_seed_extras($pdo, $v2_prefix, (int) reset($result['ids']), $entry);
                }
            } catch (Throwable $e) {
                // Leave it out; the data form can add the facility by hand.
                error_log('kop_apply_new_facility_seeds: "' . $facility['identification']['name'] . '" not added: ' . $e->getMessage());
            }
        }
        return $done;
    }
    require_once trailingslashit(get_stylesheet_directory()) . 'api/facility-promotion.php';
    try {
        $read  = $pdo->prepare('SELECT unique_name, json_data FROM locations_master WHERE id = ?');
        $write = $pdo->prepare('UPDATE locations_master SET json_data = ?, updated_at = NOW() WHERE id = ?');
        foreach ($entries as $entry) {
            $facility = $entry['facility'] ?? null;
            $name     = trim((string) ($facility['identification']['name'] ?? ''));
            if (empty($entry['location_id']) || empty($entry['location_name']) || $name === '') {
                continue;
            }
            $read->execute(array((int) $entry['location_id']));
            $row = $read->fetch(PDO::FETCH_ASSOC);
            if (!$row || $row['unique_name'] !== $entry['location_name']) {
                continue;
            }
            $record = json_decode((string) $row['json_data'], true);
            if (!is_array($record) || !isset($record['data']['facilities']) || !is_array($record['data']['facilities'])) {
                continue;
            }
            $key = kop_promote_name_key($name);
            foreach ($record['data']['facilities'] as $existing) {
                if (is_array($existing) && kop_promote_name_key((string) ($existing['identification']['name'] ?? '')) === $key) {
                    continue 2; // already added (by this seed or by hand)
                }
            }
            $id = kop_promote_single_nested_facility($pdo, $facility);
            if ($id === null) {
                continue;
            }
            $record['data']['facilities'][] = $facility;
            $record['timestamp'] = gmdate('c');
            $write->execute(array(wp_json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $entry['location_id']));
            $done[] = $id;
        }
    } catch (Throwable $e) {
        // Leave the records alone; the data form can add the facilities by hand.
    }
    return $done;
}
/**
 * Wording fixes in stored text (seeds/text-fixes.json): each entry names a
 * row by table and id, the columns to change, and the words to swap. Only
 * the tables and columns listed here can be touched, and a swap that has
 * already been made finds nothing to replace, so running it again changes
 * nothing.
 */
function kop_apply_text_fixes() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/text-fixes.json';
    if (!file_exists($path)) {
        return $done;
    }
    $entries = json_decode((string) file_get_contents($path), true);
    $pdo     = kop_seed_pdo();
    if (!is_array($entries) || !$pdo) {
        return $done;
    }
    $allowed = array(
        'news_submissions' => array('summary', 'json_data', 'generated_output', 'facilities_mentioned'),
    );
    $news_changed = array();
    $posts_done = get_option('kop_post_text_fixes_done');
    $posts_done = is_array($posts_done) ? $posts_done : array();
    foreach ($entries as $entry) {
        // A page or post by slug: its swaps, in order, each phrase found
        // exactly once, all or none; once per 'fix' id, the old text kept as
        // a revision.
        if (!empty($entry['post'])) {
            $fix = (string) ($entry['fix'] ?? '');
            if ($fix === '' || in_array($fix, $posts_done, true)) {
                continue;
            }
            $post = get_page_by_path((string) $entry['post'], OBJECT, array('page', 'post'));
            $new  = $post ? kop_text_fix_swaps($post->post_content, (array) ($entry['replace'] ?? array())) : null;
            if ($new === null) {
                continue;
            }
            wp_save_post_revision($post->ID);
            $result = wp_update_post(array('ID' => $post->ID, 'post_content' => wp_slash($new)), true);
            if ($result && !is_wp_error($result)) {
                kop_seed_purge_post($post->ID);
                $posts_done[] = $fix;
                update_option('kop_post_text_fixes_done', $posts_done, false);
                $done[] = $entry['post'] . ':' . $fix;
            }
            continue;
        }
        $table = (string) ($entry['table'] ?? '');
        $id    = (int) ($entry['id'] ?? 0);
        $swaps = is_array($entry['replace'] ?? null) ? $entry['replace'] : array();
        if (!isset($allowed[$table]) || $id <= 0 || !$swaps) {
            continue;
        }
        foreach ((array) ($entry['columns'] ?? array()) as $column) {
            if (!in_array($column, $allowed[$table], true)) {
                continue;
            }
            foreach ($swaps as $from => $to) {
                try {
                    $q = $pdo->prepare("UPDATE `{$table}` SET `{$column}` = REPLACE(`{$column}`, ?, ?) WHERE id = ? AND `{$column}` LIKE ?");
                    $q->execute(array((string) $from, (string) $to, $id, '%' . $from . '%'));
                    if ($q->rowCount() > 0) {
                        $done[] = $table . '#' . $id . '.' . $column;
                        if ($table === 'news_submissions') $news_changed[$id] = $id;
                    }
                } catch (Throwable $e) {
                    // Leave the row alone; the admin can edit it by hand.
                }
            }
        }
    }
    // A changed article's facility links, story group and case links follow it, as on every other write path.
    if ($news_changed) {
        require_once get_stylesheet_directory() . '/api/lib-record-resync.php';
        kop_resync_news($pdo, array_values($news_changed), 'seed');
    }
    return array_values(array_unique($done));
}

/**
 * $content with each [from, to] pair swapped in order, or null when any
 * 'from' is not there exactly once at its turn (the page was edited, or the
 * fix is in already), so a page that changed is never half-fixed.
 */
function kop_text_fix_swaps($content, array $pairs) {
    $content = str_replace(array("\r\n", "\r"), "\n", (string) $content);
    if (!$pairs) {
        return null;
    }
    foreach ($pairs as $pair) {
        if (!is_array($pair) || count($pair) !== 2) {
            return null;
        }
        $from = str_replace(array("\r\n", "\r"), "\n", (string) $pair[0]);
        if ($from === '' || substr_count($content, $from) !== 1) {
            return null;
        }
        $content = str_replace($from, str_replace(array("\r\n", "\r"), "\n", (string) $pair[1]), $content);
    }
    return $content;
}
/**
 * Lawsuit records assembled offline (seeds/lawsuits.json). Each case is
 * inserted once, matched by case_name, as a published record with the
 * facility links and news links the seed names. Existing cases are never
 * modified, so edits made in the lawsuit admin persist.
 */
function kop_apply_lawsuit_seeds() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/lawsuits.json';
    if (!file_exists($path)) {
        return $done;
    }
    $spec = json_decode((string) file_get_contents($path), true);
    if (!is_array($spec) || empty($spec['lawsuits']) || !is_array($spec['lawsuits'])) {
        return $done;
    }
    $pdo = kop_seed_pdo();
    if (!$pdo) {
        return $done;
    }
    $submitted_by = (string) ($spec['submitted_by'] ?? 'seed');
    $default_links = is_array($spec['facility_links'] ?? null) ? $spec['facility_links'] : array();
    $json = static function ($v) {
        return wp_json_encode(is_array($v) ? array_values($v) : array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    };
    try {
        $exists = $pdo->prepare('SELECT id FROM lawsuits WHERE case_name = ? LIMIT 1');
        $insert = $pdo->prepare(
            'INSERT INTO lawsuits (case_name, case_number, court, jurisdiction, filing_date, status,
                plaintiffs, defendants, facilities_mentioned, staff_mentioned, organizations_mentioned,
                claims, outcome, settlement_amount, summary, source_urls, document_urls, tags,
                filebird_folder_id, publication_status, submitted_by, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'published\', ?, NOW())'
        );
        $link_fac  = $pdo->prepare('INSERT IGNORE INTO lawsuit_facility_links (lawsuit_id, facility_id, link_type, created_by) VALUES (?, ?, ?, ?)');
        $link_news = $pdo->prepare('INSERT IGNORE INTO lawsuit_news_links (lawsuit_id, news_id, link_type, match_reason, created_by) VALUES (?, ?, \'manual\', \'seed\', ?)');
        $allowed_status = kop_lawsuit_status_values('all');   // KOP Tools > Dropdown Lists
        foreach ($spec['lawsuits'] as $case) {
            if (empty($case['case_name'])) {
                continue;
            }
            $exists->execute(array($case['case_name']));
            if ($exists->fetchColumn()) {
                continue;
            }
            $status = in_array($case['status'] ?? '', $allowed_status, true) ? $case['status'] : 'unknown';
            $insert->execute(array(
                (string) $case['case_name'],
                (string) ($case['case_number'] ?? ''),
                (string) ($case['court'] ?? ''),
                (string) ($case['jurisdiction'] ?? ''),
                !empty($case['filing_date']) ? $case['filing_date'] : null,
                $status,
                $json($case['plaintiffs'] ?? array()),
                $json($case['defendants'] ?? array()),
                $json($case['facilities_mentioned'] ?? array()),
                $json($case['staff_mentioned'] ?? array()),
                $json($case['organizations_mentioned'] ?? array()),
                $json($case['claims'] ?? array()),
                (string) ($case['outcome'] ?? ''),
                (string) ($case['settlement_amount'] ?? ''),
                (string) ($case['summary'] ?? ''),
                $json($case['source_urls'] ?? array()),
                $json($case['document_urls'] ?? array()),
                $json($case['tags'] ?? array()),
                !empty($case['filebird_folder_id']) ? (int) $case['filebird_folder_id'] : null,
                $submitted_by,
            ));
            $lawsuit_id = (int) $pdo->lastInsertId();
            if (!$lawsuit_id) {
                continue;
            }
            $links = is_array($case['facility_links'] ?? null) ? $case['facility_links'] : $default_links;
            foreach ($links as $link) {
                if (empty($link['facility_id'])) {
                    continue;
                }
                $type = in_array($link['link_type'] ?? '', array('mentioned', 'primary', 'related'), true) ? $link['link_type'] : 'related';   // picked by hand: the name sync keeps it
                $link_fac->execute(array($lawsuit_id, (int) $link['facility_id'], $type, $submitted_by));
            }
            foreach ((array) ($case['news_ids'] ?? array()) as $news_id) {
                if ((int) $news_id > 0) {
                    $link_news->execute(array($lawsuit_id, (int) $news_id, $submitted_by));
                }
            }
            $done[] = $lawsuit_id;
        }
        // One-off corrections to cases this seed inserted earlier, matched by
        // their old case_name; skipped once the name has changed.
        foreach ((array) ($spec['updates'] ?? array()) as $upd) {
            if (empty($upd['match_case_name']) || empty($upd['set']) || !is_array($upd['set'])) {
                continue;
            }
            $exists->execute(array($upd['match_case_name']));
            $target_id = (int) $exists->fetchColumn();
            if (!$target_id) {
                continue;
            }
            $allowed = array('case_name', 'case_number', 'court', 'jurisdiction', 'filing_date', 'status', 'plaintiffs', 'defendants',
                'facilities_mentioned', 'staff_mentioned', 'organizations_mentioned', 'claims', 'outcome', 'settlement_amount', 'summary',
                'source_urls', 'document_urls', 'tags', 'filebird_folder_id');
            $sets = array();
            $vals = array();
            foreach ($upd['set'] as $col => $val) {
                if (!in_array($col, $allowed, true)) {
                    continue;
                }
                $sets[] = "`{$col}` = ?";
                $vals[] = is_array($val) ? $json($val) : $val;
            }
            if ($sets) {
                $vals[] = $target_id;
                $pdo->prepare('UPDATE lawsuits SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
                $done[] = 'updated:' . $target_id;
            }
        }
        // Second copies of a case the seed inserted twice. Only dropped while the
        // kept row still carries the same case_name, so a later rename is safe.
        $name_of = $pdo->prepare('SELECT case_name FROM lawsuits WHERE id = ?');
        foreach ((array) ($spec['delete_duplicates'] ?? array()) as $dup) {
            $keep = (int) ($dup['keep_id'] ?? 0);
            $drop = (int) ($dup['drop_id'] ?? 0);
            if ($keep <= 0 || $drop <= 0 || $keep === $drop) {
                continue;
            }
            $name_of->execute(array($keep));
            $keep_name = $name_of->fetchColumn();
            $name_of->execute(array($drop));
            $drop_name = $name_of->fetchColumn();
            if ($keep_name === false || $keep_name !== $drop_name) {
                continue;
            }
            $pdo->prepare('DELETE FROM lawsuits WHERE id = ?')->execute(array($drop));
            require_once get_stylesheet_directory() . '/api/lib-record-resync.php';
            kop_records_deleted($pdo, 'lawsuit', array($drop));
            $done[] = 'deleted:' . $drop;
        }
        // Cases the seed corrected: links and coverage follow the new values.
        $updated = array();
        foreach ($done as $d) {
            if (is_string($d) && strpos($d, 'updated:') === 0) $updated[] = (int) substr($d, 8);
        }
        if ($updated) {
            require_once get_stylesheet_directory() . '/api/lib-record-resync.php';
            kop_resync_lawsuit($pdo, $updated, 'seed');
        }
        foreach ((array) ($spec['facility_links_add'] ?? array()) as $link) {
            if (empty($link['lawsuit_id']) || empty($link['facility_id'])) {
                continue;
            }
            $type = in_array($link['link_type'] ?? '', array('mentioned', 'primary', 'related'), true) ? $link['link_type'] : 'related';   // picked by hand: the name sync keeps it
            $pdo->prepare('INSERT INTO lawsuit_facility_links (lawsuit_id, facility_id, link_type, created_by) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE link_type = VALUES(link_type)')->execute(array((int) $link['lawsuit_id'], (int) $link['facility_id'], $type, $submitted_by));
        }
    } catch (Throwable $e) {
        // Leave the table alone; the lawsuit admin can add cases by hand.
    }
    return $done;
}
/**
 * In Loving Memory entries assembled offline (seeds/memorial.json). Each is
 * inserted once as a published row, skipped when memorial_victims already has
 * the same name, program and date, so edits made on the page persist.
 */
function kop_apply_memorial_seeds() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/memorial.json';
    if (!file_exists($path)) {
        return $done;
    }
    $spec = json_decode((string) file_get_contents($path), true);
    if (!is_array($spec) || empty($spec['entries']) || !is_array($spec['entries'])) {
        return $done;
    }
    $pdo = kop_seed_pdo();
    if (!$pdo) {
        return $done;
    }
    $causes = array_keys(kop_memorial_causes('all'));   // KOP Tools > Dropdown Lists
    try {
        // Corrections run before the inserts, so an entry renamed in both places (the Crossroads row, 2026-12-04)
        // is renamed on the page first and then matched by its new name instead of inserted again.
        // Corrections to rows already on the page: {id, expect: {col: value}, set: {col: value}, why}. Applied only
        // while the row still holds every `expect` value, so each runs once and never overwrites a later edit; saved
        // through the pencil's kop_ie_row_save(), which fires kop_record_changed('memorial') and purges the page.
        if (!empty($spec['corrections']) && is_array($spec['corrections']) && function_exists('kop_ie_row_save')) {
            $row_q = $pdo->prepare('SELECT * FROM memorial_victims WHERE id = ?');
            foreach ($spec['corrections'] as $c) {
                $row_q->execute(array((int) ($c['id'] ?? 0)));
                $row = $row_q->fetch(PDO::FETCH_ASSOC);
                if (!$row || empty($c['set']) || !is_array($c['set']) || empty($c['expect']) || !is_array($c['expect'])) {
                    continue;
                }
                $matches = true;
                foreach ($c['expect'] as $col => $val) {
                    if (!array_key_exists($col, $row) || (string) $row[$col] !== (string) $val) {
                        $matches = false;
                        break;
                    }
                }
                if ($matches) {
                    kop_ie_row_save(array('memorial', (int) $row['id']), $c['set'], array('source' => 'seed-correction'));
                }
            }
        }
        $exists = $pdo->prepare('SELECT id FROM memorial_victims WHERE name = ? AND COALESCE(program, \'\') = ? AND COALESCE(date_of_death, \'\') = ? LIMIT 1');
        $insert = $pdo->prepare(
            'INSERT INTO memorial_victims
                (name, age, program, date_of_death, date_precision, cause_of_death, cause_category,
                 location, source_name, source_url, kop_url, notes, publication_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'published\')'
        );
        foreach ($spec['entries'] as $e) {
            $name = trim((string) ($e['name'] ?? '')) ?: 'Unknown';
            $program = trim((string) ($e['program'] ?? ''));
            $date = !empty($e['date_of_death']) ? (string) $e['date_of_death'] : '';
            $exists->execute(array($name, $program, $date));
            if ($exists->fetchColumn()) {
                continue;
            }
            $precision = in_array($e['date_precision'] ?? '', array('day', 'month', 'year', 'unknown'), true) ? $e['date_precision'] : ($date !== '' ? 'day' : 'unknown');
            $insert->execute(array(
                $name,
                isset($e['age']) && $e['age'] !== null ? (int) $e['age'] : null,
                $program !== '' ? $program : null,
                $date !== '' ? $date : null,
                $precision,
                ($e['cause_of_death'] ?? '') !== '' ? (string) $e['cause_of_death'] : null,
                in_array($e['cause_category'] ?? '', $causes, true) ? $e['cause_category'] : null,
                ($e['location'] ?? '') !== '' ? (string) $e['location'] : null,
                ($e['source_name'] ?? '') !== '' ? (string) $e['source_name'] : null,
                ($e['source_url'] ?? '') !== '' ? (string) $e['source_url'] : null,
                ($e['kop_url'] ?? '') !== '' ? (string) $e['kop_url'] : null,
                ($e['notes'] ?? '') !== '' ? (string) $e['notes'] : null,
            ));
            $done[] = (int) $pdo->lastInsertId();
        }
        // The Death Toll sheet's rows get their dagger on /in-loving-memory/ (inc/memorial-sheet.php).
        $sheet_marked = function_exists('kop_ms_mark_sheet_rows') ? kop_ms_mark_sheet_rows($pdo) : 0;
        if ($done || $sheet_marked) {
            if ($done && function_exists('kop_record_changed')) {
                kop_record_changed('memorial', $done, array('source' => 'seed'));
            }
            do_action('litespeed_purge_url', home_url('/in-loving-memory/'));
        }
    } catch (Throwable $e) {
        error_log('kop_apply_memorial_seeds: ' . $e->getMessage());
    }
    return $done;
}
/**
 * Bill statuses the legislation table accepts. 'proposed' covers a bill
 * released as a discussion draft that has no bill number yet.
 */
function kop_legislation_statuses() {
    return kop_bill_status_values('all');   // Bill statuses, KOP Tools > Dropdown Lists (inc/choice-lists/statuses.php)
}
/**
 * The status columns were ENUMs, which refuse a status added on the Dropdown
 * Lists screen (or 'proposed', on tables made before it): they become
 * VARCHAR(40) once (kop_status_columns_to_varchar(), inc/choice-lists/statuses.php).
 */
function kop_legislation_status_enum(PDO $pdo) {
    if (function_exists('kop_status_columns_to_varchar')) {
        kop_status_columns_to_varchar($pdo);
    }
}
/**
 * Legislation records assembled offline (seeds/legislation.json). Each bill
 * is inserted once, matched by bill_title and jurisdiction, as a published
 * record. Existing bills are never modified, so edits made in the
 * legislation admin persist.
 */
function kop_apply_legislation_seeds() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/legislation.json';
    if (!file_exists($path)) {
        return $done;
    }
    $spec = json_decode((string) file_get_contents($path), true);
    if (!is_array($spec) || empty($spec['legislation']) || !is_array($spec['legislation'])) {
        return $done;
    }
    $pdo = kop_seed_pdo();
    if (!$pdo) {
        return $done;
    }
    $submitted_by = (string) ($spec['submitted_by'] ?? 'seed');
    $json = static function ($v) {
        return wp_json_encode(is_array($v) ? array_values($v) : array(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    };
    try {
        kop_legislation_status_enum($pdo);
    } catch (Throwable $e) {
        error_log('kop_legislation_status_enum: ' . $e->getMessage());
    }
    try {
        $exists = $pdo->prepare('SELECT id FROM legislation WHERE bill_title = ? AND jurisdiction = ? LIMIT 1');
        $insert = $pdo->prepare(
            'INSERT INTO legislation (bill_number, bill_title, jurisdiction, chamber, session_year, bill_type, sponsors,
                status, introduced_date, last_action_date, last_action_text, subject_tags, summary, full_text_url,
                official_url, position, facilities_affected, tags, publication_status, submitted_by, reviewer_notes, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'published\', ?, ?, NOW())'
        );
        $chambers  = array('house', 'senate', 'assembly', 'joint', 'federal_house', 'federal_senate', 'other', 'unknown');
        $positions = kop_bill_position_values('all');
        foreach ($spec['legislation'] as $bill) {
            if (empty($bill['bill_title'])) {
                continue;
            }
            $jurisdiction = (string) ($bill['jurisdiction'] ?? '');
            $exists->execute(array($bill['bill_title'], $jurisdiction));
            if ($exists->fetchColumn()) {
                continue;
            }
            $insert->execute(array(
                (string) ($bill['bill_number'] ?? ''),
                (string) $bill['bill_title'],
                $jurisdiction,
                in_array($bill['chamber'] ?? '', $chambers, true) ? $bill['chamber'] : 'unknown',
                (string) ($bill['session_year'] ?? ''),
                (string) ($bill['bill_type'] ?? ''),
                $json($bill['sponsors'] ?? array()),
                in_array($bill['status'] ?? '', kop_legislation_statuses(), true) ? $bill['status'] : 'unknown',
                !empty($bill['introduced_date']) ? $bill['introduced_date'] : null,
                !empty($bill['last_action_date']) ? $bill['last_action_date'] : null,
                (string) ($bill['last_action_text'] ?? ''),
                $json($bill['subject_tags'] ?? array()),
                (string) ($bill['summary'] ?? ''),
                (string) ($bill['full_text_url'] ?? ''),
                (string) ($bill['official_url'] ?? ''),
                in_array($bill['position'] ?? '', $positions, true) ? $bill['position'] : 'unknown',
                $json($bill['facilities_affected'] ?? array()),
                $json($bill['tags'] ?? array()),
                $submitted_by,
                (string) ($bill['reviewer_notes'] ?? ''),
            ));
            $done[] = (int) $pdo->lastInsertId();
        }
    } catch (Throwable $e) {
        error_log('kop_apply_legislation_seeds: ' . $e->getMessage());
    }
    return $done;
}
/**
 * Document folder corrections (seeds/media-folder-fixes.json): tags_add rows
 * go into the theme's extra-membership table so a document shows in a
 * second folder; moves and removals rewrite FileBird's own membership table.
 * Every operation is idempotent.
 */
/**
 * The folder named $name directly under $parent (0 = top level): the copy
 * holding the most files when there are several, created when there is none,
 * the way api/import-documents.php creates folders. 0 on failure.
 */
function kop_media_folder_child($parent, $name) {
    global $wpdb;
    $fbv = $wpdb->prefix . 'fbv';
    $rel = $wpdb->prefix . 'fbv_attachment_folder';
    $parent = (int) $parent;
    $name   = trim((string) $name);
    if ($name === '' || ($parent > 0 && !$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$fbv} WHERE id = %d AND type = 0", $parent)))) {
        return 0;
    }
    $id = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT f.id FROM {$fbv} f LEFT JOIN {$rel} r ON r.folder_id = f.id
         WHERE f.type = 0 AND f.parent = %d AND LOWER(TRIM(f.name)) = LOWER(%s)
         GROUP BY f.id ORDER BY COUNT(r.attachment_id) DESC, f.id ASC LIMIT 1",
        $parent, $name
    ));
    if ($id) {
        return $id;
    }
    $columns = (array) $wpdb->get_col("SHOW COLUMNS FROM {$fbv}");
    $row = array('name' => $name, 'parent' => $parent, 'type' => 0);
    $formats = array('%s', '%d', '%d');
    if (in_array('created_by', $columns, true)) { $row['created_by'] = 0; $formats[] = '%d'; }
    if (in_array('ord', $columns, true))        { $row['ord'] = 0;        $formats[] = '%d'; }
    return $wpdb->insert($fbv, $row, $formats) === false ? 0 : (int) $wpdb->insert_id;
}

/**
 * Subfolders for the largest flat FileBird folders (seeds/media-subfolders.json,
 * written by scripts/build-media-subfolders.py). Each entry: parent folder id,
 * subfolder name, attachment ids. The subfolder is reused when the parent
 * already has one of that name (the copy holding the most files), created
 * otherwise the way api/import-documents.php creates folders. An attachment
 * moves only while it still sits directly in the parent, so a re-run, or a
 * document someone has since filed elsewhere, is left alone.
 */
function kop_apply_media_subfolders() {
    global $wpdb;
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/media-subfolders.json';
    if (!file_exists($path)) {
        return $done;
    }
    $spec = json_decode((string) file_get_contents($path), true);
    $fbv  = $wpdb->prefix . 'fbv';
    $rel  = $wpdb->prefix . 'fbv_attachment_folder';
    if (!is_array($spec) || empty($spec['folders']) || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $rel)) !== $rel) {
        return $done;
    }
    foreach ($spec['folders'] as $entry) {
        $parent = (int) ($entry['parent'] ?? 0);
        $name   = trim((string) ($entry['name'] ?? ''));
        $ids    = array_filter(array_map('intval', (array) ($entry['attachments'] ?? array())));
        if ($parent <= 0 || $name === '' || !$ids) {
            continue;
        }
        if (!$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$fbv} WHERE id = %d AND type = 0", $parent))) {
            continue;
        }
        // Only worth a folder while something is still waiting in the parent.
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $waiting = (array) $wpdb->get_col($wpdb->prepare(
            "SELECT attachment_id FROM {$rel} WHERE folder_id = %d AND attachment_id IN ($placeholders)",
            array_merge(array($parent), $ids)
        ));
        if (!$waiting) {
            continue;
        }
        $folders_before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$fbv}");
        $child = kop_media_folder_child($parent, $name);
        if (!$child) {
            continue;
        }
        if ((int) $wpdb->get_var("SELECT COUNT(*) FROM {$fbv}") > $folders_before) {
            $done[] = 'folder:' . $parent . '/' . $name;
        }
        foreach ($waiting as $aid) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$rel} WHERE attachment_id = %d AND folder_id = %d", (int) $aid, $parent));
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$rel} (folder_id, attachment_id) VALUES (%d, %d)", $child, (int) $aid));
        }
        $done[] = 'moved:' . count($waiting) . ' to ' . $name;
    }
    if ($done && function_exists('kop_doc_archive_flush')) {
        kop_doc_archive_flush();
    }
    return $done;
}

/**
 * Research documents tagged with the facilities they name
 * (seeds/research-facility-tags.json): one kop_research_facilities meta row
 * per facility, the same tag the /researchreports/ editor sets, plus the
 * printed pages each facility is named on (kop_research_facility_pages,
 * {id: {pages, pdf_page}}). A tag is added once; the applied pairs are
 * remembered so one an editor later removes is not put back.
 */
function kop_apply_research_facility_tags() {
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/research-facility-tags.json';
    if (!file_exists($path)) {
        return $done;
    }
    $spec = json_decode((string) file_get_contents($path), true);
    if (!is_array($spec) || empty($spec['documents'])) {
        return $done;
    }
    $meta    = defined('KOP_RESEARCH_FACILITY_META') ? KOP_RESEARCH_FACILITY_META : 'kop_research_facilities';
    $applied = get_option('kop_research_facility_tags_applied', array());
    $applied = is_array($applied) ? $applied : array();
    foreach ($spec['documents'] as $doc) {
        $aid = (int) ($doc['attachment_id'] ?? 0);
        if ($aid <= 0 || get_post_type($aid) !== 'attachment') {
            continue;
        }
        $offset  = (int) ($doc['pdf_page_offset'] ?? 0);
        $current = array_map('intval', (array) get_post_meta($aid, $meta, false));
        // Two requests running this at once (before the runner had a lock) each added every tag: keep one of each.
        $deduped = 0;
        foreach (array_count_values($current) as $fid => $n) {
            if ($n > 1) {
                delete_post_meta($aid, $meta, $fid);
                add_post_meta($aid, $meta, $fid);
                $deduped += $n - 1;
            }
        }
        $current = array_values(array_unique($current));
        $cites   = get_post_meta($aid, 'kop_research_facility_pages', true);
        $cites   = is_array($cites) ? $cites : array();
        $added   = 0;
        foreach ((array) ($doc['facilities'] ?? array()) as $f) {
            $fid = (int) ($f['id'] ?? 0);
            // A record merged away since the seed was written: tag the one it lives in now.
            if ($fid > 0 && function_exists('kop_facility_merge_resolve')) {
                $fid = kop_facility_merge_resolve($fid);
            }
            if ($fid <= 0) {
                continue;
            }
            $pages = trim((string) ($f['pages'] ?? ''));
            if ($pages !== '') {
                $first = preg_match('/\d+/', $pages, $m) ? (int) $m[0] : 0;
                $cites[$fid] = array('pages' => $pages, 'pdf_page' => $first > 0 ? $first + $offset : 0);
            }
            $pair = $aid . ':' . $fid;
            if (isset($applied[$pair])) {
                continue;
            }
            if (!in_array($fid, $current, true)) {
                add_post_meta($aid, $meta, $fid);
                $current[] = $fid;
                $added++;
            }
            $applied[$pair] = 1;
        }
        update_post_meta($aid, 'kop_research_facility_pages', $cites);
        $done[] = 'att:' . $aid . ' +' . $added . ($deduped ? ' -' . $deduped . ' duplicate' . ($deduped > 1 ? 's' : '') : '');
    }
    update_option('kop_research_facility_tags_applied', $applied, false);
    return $done;
}

function kop_apply_media_folder_fixes() {
    global $wpdb;
    $done = array();
    $path = trailingslashit(get_stylesheet_directory()) . 'seeds/media-folder-fixes.json';
    if (!file_exists($path)) {
        return $done;
    }
    $spec = json_decode((string) file_get_contents($path), true);
    if (!is_array($spec)) {
        return $done;
    }
    $tags = $wpdb->prefix . 'kop_media_folder_tags';
    $fbv  = $wpdb->prefix . 'fbv_attachment_folder';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fbv)) !== $fbv) {
        return $done;
    }
    foreach ((array) ($spec['tags_add'] ?? array()) as $t) {
        if (empty($t['folder_id']) || empty($t['attachment_id'])) {
            continue;
        }
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tags)) !== $tags) {
            continue;
        }
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$tags} (folder_id, attachment_id) VALUES (%d, %d)", (int) $t['folder_id'], (int) $t['attachment_id']));
        $done[] = 'tag:' . (int) $t['attachment_id'];
    }
    foreach ((array) ($spec['moves'] ?? array()) as $m) {
        // "to" is a folder id; "to_folder" names one by parent and name
        // instead ({"parent": 0, "name": "..."} for a new top-level folder),
        // found or created only when the move is still pending.
        if (empty($m['attachment_id']) || empty($m['from']) || (empty($m['to']) && empty($m['to_folder']['name']))) {
            continue;
        }
        $aid = (int) $m['attachment_id'];
        if (!$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$fbv} WHERE attachment_id = %d AND folder_id = %d", $aid, (int) $m['from']))) {
            continue; // already moved
        }
        if (empty($m['to'])) {
            $m['to'] = kop_media_folder_child((int) ($m['to_folder']['parent'] ?? 0), (string) $m['to_folder']['name']);
            if (!$m['to']) {
                continue;
            }
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$fbv} WHERE attachment_id = %d AND folder_id = %d", $aid, (int) $m['from']));
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$fbv} (folder_id, attachment_id) VALUES (%d, %d)", (int) $m['to'], $aid));
        $done[] = 'move:' . $aid;
    }
    foreach ((array) ($spec['remove'] ?? array()) as $r) {
        if (empty($r['attachment_id']) || empty($r['folder_id'])) {
            continue;
        }
        $n = $wpdb->query($wpdb->prepare("DELETE FROM {$fbv} WHERE attachment_id = %d AND folder_id = %d", (int) $r['attachment_id'], (int) $r['folder_id']));
        if ($n) {
            $done[] = 'remove:' . (int) $r['attachment_id'];
        }
    }
    if ($done && function_exists('kop_doc_archive_flush')) {
        kop_doc_archive_flush();
    }
    return $done;
}
/**
 * The legacy news posts and the 2024 press index go into the news feed, so
 * /news/ and /news-2/ can redirect to it (inc/redirects.php). Idempotent:
 * api/lib-news-post-import.php skips anything already in the feed.
 */
function kop_apply_news_post_import() {
    $pdo = kop_seed_pdo();
    $lib = get_stylesheet_directory() . '/api/lib-news-post-import.php';
    if (!$pdo || !file_exists($lib)) {
        return array();
    }
    require_once $lib;
    try {
        $stats = kop_news_post_import($pdo, kop_news_post_import_sources());
        unset($stats['rows']);
        return $stats;
    } catch (Throwable $e) {
        return array('error' => $e->getMessage());
    }
}

/**
 * Site content clean-up the owner approved on 2026-10-25 (plan 4.7 item 17): the development posts go back to
 * draft (no link, menu or redirect points at them), Code Snippets snippet 6 ("OG Image", a second set of og: tags
 * on the front page after Yoast's) is turned off, and the cache is cleared once so cached copies of the posts in
 * seeds/post-redirects.json stop answering in place of the redirect. Once; what it did is in option
 * kop_site_content_cleanup (republish a post or turn the snippet back on to undo).
 */
function kop_apply_site_content_cleanup() {
    if (get_option('kop_site_content_cleanup')) {
        return array();
    }
    global $wpdb;
    $done = array('drafted' => array(), 'snippet' => '', 'at' => gmdate('c'));
    $dev_posts = array(5634 => 'facility-form-test', 5702 => 'data-organizer', 3866 => 'data', 5659 => 'data-analysis', 3195 => 'arizona-adhs-inspections');
    foreach ($dev_posts as $id => $slug) {
        $post = get_post($id);
        if ($post && $post->post_type === 'post' && $post->post_name === $slug && $post->post_status === 'publish'
            && !is_wp_error(wp_update_post(array('ID' => $id, 'post_status' => 'draft'), true))) {
            $done['drafted'][] = $id . ':' . $slug;
        }
    }
    $table = $wpdb->prefix . 'snippets';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table
        && $wpdb->get_var("SELECT name FROM {$table} WHERE id = 6 AND active = 1") === 'OG Image') {
        if (function_exists('Code_Snippets\deactivate_snippet')) {
            \Code_Snippets\deactivate_snippet(6);
        } else {
            $wpdb->update($table, array('active' => 0), array('id' => 6));
        }
        if (function_exists('Code_Snippets\clean_snippets_cache')) {
            \Code_Snippets\clean_snippets_cache($table);
        }
        $done['snippet'] = (int) $wpdb->get_var("SELECT active FROM {$table} WHERE id = 6") === 0 ? 'off' : 'still on';
    }
    update_option('kop_site_content_cleanup', $done, false);
    do_action('litespeed_purge_all');
    return $done;
}

/**
 * Apply kop_slug_renames(), kop_template_assignments(), then
 * kop_pages_to_trash(). Idempotent. Returns a summary array for manual runs.
 */
function kop_apply_template_assignments() {
    $summary = array('renamed' => array(), 'assigned' => array(), 'missing' => array(), 'trashed' => array());

    $summary['lawsuit_docs'] = kop_apply_lawsuit_document_fixes();
    $summary['seeded']       = kop_apply_seed_posts();
    $summary['facilities']   = kop_apply_facility_record_seeds();
    $summary['operators']    = kop_apply_operator_alias_seeds();
    // A facility record that is really a company leaves first, so the company seed can take its name (inc/record-to-company.php).
    $summary['to_company']   = function_exists('kop_apply_record_to_company_seeds') ? kop_apply_record_to_company_seeds() : array();
    // A facility record that belongs in a related category (an adults-only rehab) leaves for it (inc/related-move.php).
    $summary['to_related']   = function_exists('kop_apply_related_move_seeds') ? kop_apply_related_move_seeds() : array();
    // Related records and the articles about them (seeds/related-records.json, inc/related-record-seeds.php), after the moves bring theirs over.
    $summary['related_records'] = function_exists('kop_apply_related_record_seeds') ? kop_apply_related_record_seeds() : array();
    $summary['companies']    = kop_apply_operator_record_seeds();
    $summary['merges']       = kop_apply_facility_merge_seeds();
    $summary['names']        = kop_apply_name_correction_seeds();
    $summary['directory_folders'] = kop_apply_directory_folder_links();
    $summary['new_facilities'] = kop_apply_new_facility_seeds();
    $summary['young_adult']  = function_exists('kop_ya_apply_seeds') ? kop_ya_apply_seeds() : array();
    $summary['staff_dedupe'] = kop_apply_staff_dedupe();
    $summary['staff_copy_years'] = kop_apply_staff_copy_years();
    $summary['person_jobs']  = kop_apply_person_job_fixes();
    if (function_exists('kop_facility_v2_request_sync')) {
        kop_facility_v2_request_sync();   // before the write switch the seeds above edit the legacy tables
    }
    $summary['lawsuits']     = kop_apply_lawsuit_seeds();
    $summary['legislation']  = kop_apply_legislation_seeds();
    $summary['memorial']     = kop_apply_memorial_seeds();
    $summary['media']       = kop_apply_media_folder_fixes();
    $summary['research_tags'] = kop_apply_research_facility_tags();
    $summary['subfolders']   = kop_apply_media_subfolders();
    $summary['text']         = kop_apply_text_fixes();
    $summary['news_import']  = kop_apply_news_post_import();
    $summary['site_content'] = kop_apply_site_content_cleanup();

    foreach (kop_pages_to_trash() as $slug => $post_type) {
        $page = get_page_by_path($slug, OBJECT, $post_type);
        $old_url = $page ? (string) get_permalink($page->ID) : '';
        if ($page && $page->post_status !== 'trash' && wp_trash_post($page->ID)) {
            kop_seed_purge_post($page->ID, $old_url);
            $summary['trashed'][] = $slug;
        }
    }

    foreach (kop_slug_renames() as $old => $new) {
        $page = get_page_by_path($old, OBJECT, 'page');
        if (!$page || get_page_by_path($new, OBJECT, 'page')) {
            continue;
        }
        $old_url = get_permalink($page->ID);
        $result = wp_update_post(array('ID' => $page->ID, 'post_name' => $new), true);
        if (!is_wp_error($result)) {
            kop_seed_purge_post($page->ID, (string) $old_url);
            // wp_update_post stores _wp_old_slug when the slug changes, so the
            // old URL keeps working via wp_old_slug_redirect(). Record it
            // explicitly too in case the post_name was already sanitized.
            add_post_meta($page->ID, '_wp_old_slug', $old);
            $summary['renamed'][] = $old . ' -> ' . $new;
        }
    }

    foreach (kop_template_assignments() as $slug => $spec) {
        $template  = is_array($spec) ? $spec['template'] : $spec;
        $post_type = (is_array($spec) && !empty($spec['post_type'])) ? $spec['post_type'] : 'page';
        $page = get_page_by_path($slug, OBJECT, $post_type);
        if (!$page && $post_type === 'page') {
            // Facility profiles were posts; they are pages now. Same ID, slug and content, so the URL stays.
            $old_post = get_page_by_path($slug, OBJECT, 'post');
            if ($old_post && $old_post->post_status !== 'trash') {
                set_post_type($old_post->ID, 'page');
                wp_set_object_terms($old_post->ID, array(), 'category');
                wp_set_object_terms($old_post->ID, array(), 'post_tag');
                clean_post_cache($old_post->ID);
                $summary['converted'][] = $slug;
                $page = get_post($old_post->ID);
            }
        }
        if (!$page) {
            $summary['missing'][] = $slug;
            continue;
        }
        $template_value = 'templates/' . $template;
        if (get_post_meta($page->ID, '_wp_page_template', true) === $template_value) {
            continue;
        }
        update_post_meta($page->ID, '_wp_page_template', $template_value);
        kop_seed_purge_post($page->ID);
        $summary['assigned'][] = $slug . ' => ' . $template;
    }

    // Last, so a menu entry is only added once the page it points at exists.
    $summary['nav'] = kop_ensure_nav_items();

    return $summary;
}

/**
 * Run the assignments once per version on any request, so a deploy takes
 * effect without waiting for someone to open wp-admin. Bump the version when
 * the lists above change.
 */
function kop_maybe_apply_template_assignments() {
    $version = '239';   // 239: Geller House (77 Chicago Avenue, Staten Island; the Jewish Board's short-term residential center for ages 11-16, opened 1971, closing announced February 2023, building sold November 2024) added so its two Child Victims Act suits (61642/2025, 70020/2021E) have a record (owner 2026-12-31, seeds/new-facilities.json); 238: Relaunch (Cedar Hills, Utah licence 142874, Residential Treatment) and Unconditional LOv3 (American Fork, licence 120966, Residential Support) added from Utah's Find a Facility so their inspection rows show on a page (owner 2026-12-31, seeds/new-facilities.json); 237: Campbell Lodge Boys Home (13827): version 2's citations reworded so the page keeps them: Barry Jones's source no longer says "KOP" (the page drops such citations), the incident citation no longer splits in the timeline (seeds/facility-records.json version 3; owner 2026-12-31); 236:Campbell Lodge Boys Home (13827): the Enquirer 2012-06-15 citations (Barry Jones, the 2012 incident) point to KOP's copy of the Wayback capture, attachment 18158 (seeds/facility-records.json version 2; owner 2026-12-31); 235:Center for Success and Independence (Houston, 10681) is closed, not open: its own site says so (tcsi.org) and Texas HHSC's search no longer lists operation 844802; no closing date, end year blank (owner 2026-12-31, seeds/facility-records.json); 234: Henry Ittleson Community Residence (12061) moved to its own address, 2215 Holland Ave, and its second copy (12131) merged in (seeds/facility-records.json, seeds/facility-merges.json); Henry Ittleson Center (Bronx, closed 2021) added as its own record (seeds/new-facilities.json) (owner 2026-12-31); 233: four Glen Mills Schools sexual abuse suits filed Dec 1 2026 in the Philadelphia Court of Common Pleas by Laffey Bucci (D.G., L.C., M.J., A.T. v. The Glen Mills Schools), linked to The Clock Tower Schools (11643) and the Daily Times story (news 11868) (owner 2026-12-31, seeds/lawsuits.json); 232: Campbell Lodge Boys Home (13827): city Cold Spring, not Highland Heights (KY Secretary of State, organization 0007252), closed 2012 (NKyTribune 2021), start year 1958 with sources, the 2012 incidents and Barry Jones cited to WLKY (2012-06-18) and The Enquirer (Jim Hannah, 2012-06-15) in place of HEAL (seeds/facility-records.json); new company Diocese of Covington, linked as current (seeds/operator-records.json) (owner 2026-12-31); 231:duplicate Glen Mills Schools record (100775, made by the news scan 2026-11-19) merged into The Clock Tower Schools (11643) as its earlier name, no year (owner 2026-12-31, seeds/facility-merges.json); 230: Ain Dah Yung Center (12994): "our home" off as operator and owner, legal name Ain Dah Yung (Our Home) Center (GuideStar, EIN 41-1697692) (seeds/facility-records.json version 2; owner 2026-12-31); 229: Horizon Recovery (AZ): the Buckeye home (12235) is open, AZ licence BH10461 Active (AZ Care Check); start year 2011 off the Deer Valley home (12236) and the company record (100328), a Woodbury match to Deer Valley Academy, a different program (seeds/facility-records.json; owner 2026-12-31); 228: six Glen Mills Schools cases linked to The Clock Tower Schools (11643, past name Glen Mills Schools) (owner 2026-12-31, seeds/lawsuits.json): Derrick v. Glen Mills Schools (E.D. Pa. 2:19-cv-01541-HB, settled), Miller v. The Glen Mills Schools (E.D. Pa. 2:19-cv-01292-HB), El-Khashab v. Glen Mills School (E.D. Pa. 19-2224), the Philadelphia Court of Common Pleas mass tort, Chambers v. Glen Mills Schools (E.D. Pa. 24-3250, dismissed) and the Nov 2026 Herman Law suit by four former students; the school's hasLawsuits flag on (seeds/facility-records.json version 2); 227: /natsap-reputation-plans/ dates NATSAP's organizing meeting January 1999, not June (seeds/text-fixes.json; owner 2026-12-30); 226: Crater Lake School (12347) filled in from The Bulletin (2004), the Los Angeles Times and AP (1991), the NATSAP 2003 list and 2019 history, and Woodbury Reports 1997-2002: type, ages, capacity, licensing, operating notes, four incidents, six notes, 13 staff; Bobbi Christensen's entry made fuller (seeds/facility-records.json version 3; owner 2026-12-30); 225: NATSAP dates (owner 2026-12-30): James Meyer was named treasurer for 2009 and 2010 and ran the Oakley School (10349) from 2005, Sharon Laney's ex-officio seat on Kissimmee Youth Academy (11129) is 2009-2010 (seeds/facility-records.json); her NATSAP offices held once, president 2007-2008 (seeds/person-job-fixes.json), and on /three-springs-inc/ (seeds/text-fixes.json); 224: Camp O'Neal (9851) and Crater Lake School (12347): Bobbi Trott Christensen ran both; her 1991 California settlement, NATSAP's first board, the 2004 closure (seeds/facility-records.json; owner 2026-12-30); 223: Cornucopia (St. Mary, KY; Ken Keyes Jr.'s center, 1977-1982), where parents sent children to live (seeds/new-facilities.json; owner 2026-12-27); 222: Hawthorne Cedar Knolls RTC (12059) filled in: operator, 1906-2018, capacity, history, 2017 intake closure, 2018 trafficking charges (seeds/facility-records.json); three sexual abuse suits, P.O. (57585/2020), D.S.P. (61082/2021) and S.T. (950202/2019), linked to it (seeds/lawsuits.json) (owner 2026-12-26); 221: the notes of Linden Hill (100991) and Goldsmith Center (100992) cite their sources by name (seeds/facility-records.json); 220: Linden Hill Residential Treatment Facility (renamed the Sally & Anthony Mann Center in 2015) and Goldsmith Center for Adolescent Treatment, Hawthorne, NY, both closed 2021 (seeds/new-facilities.json); the seven March 2025 sexual abuse suits over Linden Hill and Hawthorne Cedar Knolls (12059) as one case (seeds/lawsuits.json, lawsuit-updates 2026-12-26a) (owner 2026-12-26); 219: Provo Canyon School (10371): Charter from December 1985, not 1986 (owner 2026-12-10, seeds/facility-records.json version 5); 218: company histories fixes (owner 2026-12-10): /corporatization/ dates Charter's Provo Canyon purchase December 1985 (seeds/text-fixes.json); notes on InnerChange, J Bar J, Ramsay, EOSIS and G4S (seeds/operator-records.json); Oakley School (10349), The Approach (100684) and Academy at Sisters (12329) (seeds/facility-records.json); 217: Monkton Combe School (100745, Bath), made a facility by the news scan, moves to Elite Boarding Schools (seeds/related-moves.json); Loretto School (Musselburgh) gets its own record there with articles 11713 and 11723, whose links to Loretta's Place (11822) come off (owner 2026-12-09, seeds/related-records.json); 216:Aurora Center for Healing (12425) linked to a new company, Treanor Consulting, LLC, as current, with its legal name, operator and CMS link (NPI 1609599034, other name Aurora Center for Healing, PRTF taxonomy; owner 2026-12-05, seeds/operator-records.json, seeds/facility-records.json version 3); 215: Chivers-King v. Wyoming Department of Family Services (D. Wyo. 1:24-cv-00039-SWS), the Wyoming Boys' School (13439) isolation and restraint suit with the Nov 19 2026 verdict, linked to the school and 10 of its news articles (owner 2026-12-04, seeds/lawsuits.json); the school's hasLawsuits flag on (seeds/facility-records.json version 2); 214: Aurora Center for Healing (12425): JayDee Porras-Grant, executive director, from the Nov. 2, 2023 COBH-with-DCFS minutes (owner 2026-12-04, seeds/facility-records.json version 2); 213: Aurora Center for Healing (12425): owner McKaye Treanor, KOP's copy (attachment 17885) and the Wayback capture of the Nov. 2, 2023 COBH-with-DCFS minutes beside the dead live link, and a dated note quoting them (owner 2026-12-04, seeds/facility-records.json); 212: new record Okaloosa Youth Development Center (Crestview, FL; closed by DJJ in June 2017, run by Gulf Coast Youth Services; seeds/new-facilities.json), the separate program whose closure had been filed on Okaloosa Youth Academy #11120 (owner 2026-12-04); 211: nine company records for operators of two or more GAO cross-check PRTF records, each linked as current from the state or CMS source that names it (owner 2026-12-04, seeds/operator-records.json): Perseus House Inc. (4), Nevada Division of Child and Family Services (3), Spectrum Care Academy, Inc., Children's Home of Northern Kentucky, Inc., SWIS Purchase, LLC, Trillium Family Services, Inc., K & B Health LLC, KC 1, Inc., Connecticut Department of Children and Families (2 each); 210: Ohio Wilderness Boys Camp (13269) sourced from the 2015 Seventh District opinion (2015-Ohio-2331), the News and Sentinel (2019), The Times Leader (2023) and the Ohio House GOP blog (2012): start-year note, county line, boys 9-16, ODJFS licensing, camp director Joe Thompson, two incidents, the GOP post as a link (owner 2026-12-04, seeds/facility-records.json); the ODJFS injunction case, linked to the Court News Ohio article (news 11856) (seeds/lawsuits.json); 209: seeds now purge the LiteSpeed copy of every page they change (kop_seed_purge_post); /natsap-reputation-plans/ re-seeded unchanged (seed version 10) to check it live; 208: memorial row 271 (Crossroads Juvenile Center, Nov 28 2026) named Omari Harrell from NBC New York, Nov 30 2026 (owner 2026-12-04, seeds/memorial.json correction); memorial corrections now run before the inserts so the renamed entry is not inserted again; 207: /natsap-reputation-plans/ no longer pairs the two missing NATSAP pages as deletions (owner 2026-11-30, seed version 9); 206: /natsap-reputation-plans/ names the March 2024 press release on The Program at every mention (Claude note #45 follow-up, seed version 8); 205: PRTF company links from the 2025 Form 10-K subsidiary lists (owner 2026-11-30, seeds/operator-records.json): Foundations Behavioral Health - Empowerment (100952; 196's entry had an empty operator and was skipped), Crossroads PRTF at Brentwood (100919) and The Crossings - Alliance Health Center (100921) to UHS, current; Millcreek of Pontotoc (100920) to Acadia HealthCare, current; Southern Peaks Regional Treatment Center (100941) to GEO Group and Abraxas, past, with its current operator taken off (GEO 2025 10-K: GEO property, third-party tenant; seeds/facility-records.json); 204: Boys & Girls Village - Kraft House (Milford, CT), a PRTF named in the CT General Assembly committee's PRTF slides (2026-03-04), 12 beds, boys 11-18 (owner 2026-11-30, seeds/new-facilities.json); 203: /natsap-reputation-plans/ unclear sentence on the deleted press release reworded (Claude note #45, seed version 7); 202: /natsap-reputation-plans/ rewritten to the writing guide (Claude note #44, seeds/reputation/natsap-reputation-plans.json version 6); 201: zip fixes from the state sources (owner 2026-11-30; seeds/facility-records.json version 3): Nevada PRTF Oasis (12458) 89416 -> 89146 (DCFS PRTF brochure), Burlington Campus (13825) 41011 -> 41005 (KY OIG directory, DBHDID PRTF list); 200: two more existing records retyped as PRTF (owner 2026-11-30; seeds/facility-records.json version 2): Adolescent Treatment Center (12423, Nevada DCFS's PRTF North, operator DCFS) and Burlington Campus (13825, Children's Home of Northern Kentucky dba OneQuest Health Residential, KY OIG licences 18L041/18L042, 18 beds, boys 7-14); 199: eight existing records retyped as Psychiatric Residential Treatment Facility, with their other names, legal names, licences and state or CMS source links (GAO PRTF cross-check, owner 2026-11-30; seeds/facility-records.json version 2): SandyPines RTC (11122), Parry Center for Children (12400), Children's Farm Home (12342, was RTC), Spectrum Care Academy (13875), Children's Home of Northern Kentucky (13829), Loretta's Place (11822), Nevada PRTF Oasis (12458) and Enterprise (12462); 198: the 12 held GAO PRTFs (owner 2026-11-30: one record per campus or site, state-run ones added): ABH Pennsylvania Children's Services (14 units, one West Chester campus), Harborcreek Youth Services (4 houses), Perseus House's 4 Erie County sites, KC 1's 2 Butler sites, Solnit North and South (CT DCF), Hawthorn Children's Psychiatric Hospital (MO DMH), LRC Whitehall PRTF (NE) (seeds/new-facilities.json); 197: Choate Mental Health and Developmental Center (state-run, southern Illinois) and its 9 news articles, deleted from the news queue as not TTI, filed under I/DD Group Homes (owner 2026-11-30, seeds/related-records.json); 196: Foundations Behavioral Health - Empowerment (100952, Chalfont PA PRTF, licensee UHS of Doylestown LLC) linked to Universal Health Services (UHS) as current (seeds/operator-records.json); 195:40 psychiatric residential treatment facilities from the GAO PRTF cross-check that KOP did not hold, each checked against a state licensing or Medicaid list or a CMS provider record (seeds/new-facilities.json, type PRTF; PA units, state-run and unverified ones held for the owner); 194:Narvin Lichfield's job at "Southern Oaks Center" (person 1723, job 3801) is the Donalds, SC Southern Oaks Therapeutic Boarding School, now another name of Wake Up Call for Teens (14008), not the Pelham, AL program (seeds/person-job-fixes.json); 193: Southern Oaks Therapeutic Boarding School (babe, Jul 27 2018) is another name of Wake Up Call for Teens (14008), taken off Carolina Springs Academy's (13983) past names (owner 2026-11-30, seeds/facility-records.json); 192: run again with the SKIP_DB_CONNECTION guard below: 191 was taken by the hourly enrich POST to api/process-news-ai.php, where kop_seed_pdo() was null, so every PDO seed (the Crossroads memorial row among them) did nothing (plan 3 #51); 191: memorial: unnamed 15-year-old boy, Crossroads Juvenile Center, Brooklyn (Nov 28 2026, seeds/memorial.json); 190: Diamond Ranch Academy (10425), Olympus Academy (10496) and Three Points Center (10545) are three programs again (owner 2026-11-28): the 2026-10-13 rename merges were undone and seeds/facility-records.json puts each program's notes, staff, incidents, testimony and links back on its own record; Diamond Ranch's cases follow (lawsuit-updates 2026-11-28b); 189: elite boarding schools are a related industry (owner 2026-11-28): Gordonstoun (100819) and Aberlour (100820, renamed Aberlour House) move there (seeds/related-moves.json); 15 schools and 23 news articles, most of them deleted from the news queue as not TTI, filed there (seeds/related-records.json); the elite-boarding-schools page is made as a draft; 188: the six Teen Project homes again, now that the id allocator skips the id of a record merged away (100906 into 9641 blocked every new record); 187: Pathway of Madison County (13678) is a Residential Treatment Center for girls; Turning Point's type and 14-18 ages come off (owner 2026-11-27); 186: run the new-facility seeds again (the six Teen Project homes of 185 were not created on the first run; a seed that fails now says why in the error log); 185: six more youth homes from The Teen Project's CSEC home list (seeds/new-facilities.json: Camille Place AL, Shelter Youth & Family Services IL, Casa Sunrise NM, Streetwork and GEMS NY, Children's Home Shelter for Family Safety SD); 184: the boys' New Direction record made in 183 (100906) duplicated New Directions Home for Boys (9641): merged into it as another name (seeds/facility-merges.json), its new-facilities entry taken out; 183: Three Springs New Direction (boys, 1007 Douglas Road, Huntsville) is its own record again (seeds/new-facilities.json), split from Pathway of Madison County (13678), whose past name becomes the girls' "Three Springs New Directions" (owner 2026-11-27); 182: 78 youth homes from The Teen Project's CSEC home list (seeds/new-facilities.json; provenance_source + home_of keys, 18 tied to a parent record); 181: owner record fixes from primary sources: Mollie's House (10045) closed 2024 + CCLD licence + new company Fresh Start Youth Center, Inc.; Letot Center (10605) run by new company Dallas County Juvenile Department, Brown Schools link past; Ain Dah Yung Center (12994) name typo; 180: About batch 5 record fix: New Beginnings Girls Academy (11430) in Pace, FL until 2007 (Tampa Bay Times 2012); 179: Fenster School (100629) closed 2014, legal name (Claude note #38); 178: About batch 4 record fixes: The Ridge NH (11034) from 2002 as Shortridge, all genders 12-20, wiki 'closed 2002' note off; The Ridge Maine (11009) from 2006 as Ironwood, all genders 12-20, capacity 42; 177: Scissor Tail Landing (100806) held boys in 2024 + Dakota Underwood memorial note; 176: memorial: Dakota Underwood (Shawnee, OK, Nov 2 2024) + new facility Scissor Tail Landing (Norman, OK); 175: Sequel facts-to-check: Brighter Path Courtland/Montgomery/Tuskegee owner TrueCore (AL SOS 2023-03-15), Starr Albion Prep incidents, Mingus 2024 penalties, Madison campus to city, Mattie v. Sequel settled (lawsuit-updates 2026-11-20a); 174: Sequel research tasks: Brighter Path Tuskegee (13641) opened 1998, Lakeside Academy (100098) death date/restraint, McLogan sentence, Dec 2021 settlements, Brighter Path Montgomery (13640) stale owner Vivant cleared; 173: Youth For Tomorrow (12825) ORR grant raised to $30.2M (plan 4.6 #18c B); 172: pending public edits review (plan 4.3 #33): Lord's Ranch + Trinity + Lords Ranch BHCS merged, Scissor Tail Point NE street, Heritage School Calistoga staff/links moved to Heritage Schools Inc., Charter past link on Linden Oaks restored; 171: About batch 3 record fixes (Maple Lake LLC open + Girls' Home Oct 2024, Rebekah Home, Asheville Academy 2011, Magnolia Mill 2012, Cleo Wallace 1943, Echo Glen, Carolina Springs names, Northwest Academy 2018, Camp O'Neal 1990, Bethesda 1986; memorial: Asheville age 13, Angela Miller Mar 3)
    if (get_option('kop_template_assignments_applied') === $version) {
        return;
    }
    // Never from a request that skips the records database: api/process-news-ai.php and
    // api/extract-wiki-from-prose.php set SKIP_DB_CONNECTION and still load WordPress, so
    // kop_seed_pdo() was null, every PDO seed returned without a word, and the version was
    // marked applied anyway (191: the hourly enrich POST at 21:26 UTC took the run and the
    // Crossroads memorial row never went in). The next ordinary request runs it.
    if ((defined('SKIP_DB_CONNECTION') && SKIP_DB_CONNECTION) || !(kop_seed_pdo() instanceof PDO)) {
        return;
    }
    // One run at a time: right after a deploy many requests arrive before the
    // first finishes, and each used to apply the seeds (research tags were
    // added twice). add_option() updates on a clash, so the lock is a plain
    // INSERT IGNORE; a lock older than 15 minutes is from a run that died.
    global $wpdb;
    $lock = 'kop_template_assignments_lock';
    $take = function () use ($wpdb, $lock) {
        return (int) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $lock, (string) time())) === 1;
    };
    if (!$take()) {
        $since = (int) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock));
        if ($since > time() - 15 * MINUTE_IN_SECONDS) {
            return;
        }
        $wpdb->delete($wpdb->options, array('option_name' => $lock));
        if (!$take()) {
            return;
        }
    }
    try {
        kop_apply_template_assignments();
        update_option('kop_template_assignments_applied', $version);
    } finally {
        $wpdb->delete($wpdb->options, array('option_name' => $lock));
    }
}
add_action('init', 'kop_maybe_apply_template_assignments', 20);

/**
 * One-time: provider projects named after a bare state or country
 * ("MONTANA") become "MONTANA PROVIDERS". The data form treats a bare state
 * name as the location project, so it opened and saved the provider project
 * as Montana's location project. Pending provider suggestions filed under a
 * bare state name follow. Bump $version to run it again.
 */
function kop_maybe_rename_state_provider_projects() {
    $version = '1';
    if (get_option('kop_state_provider_projects_renamed') === $version) {
        return;
    }
    $pdo = kop_seed_pdo();
    if (!$pdo) {
        return;
    }
    require_once get_stylesheet_directory() . '/api/lib-suggested-edits.php';
    try {
        $table = kop_resolve_table_name($pdo, 'providers_master', '');
        $exists = $pdo->prepare('SHOW TABLES LIKE ?');
        $exists->execute([$table]);
        if ($exists->fetchColumn()) {
            $rows = $pdo->query("SELECT id, unique_name, json_data FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            $taken = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE unique_name = ?");
            $update = $pdo->prepare("UPDATE `{$table}` SET unique_name = ?, json_data = ? WHERE id = ?");
            foreach ($rows as $row) {
                if (!kop_is_location_project_name($row['unique_name'])) {
                    continue;
                }
                $new_name = kop_provider_location_project_name($row['unique_name']);
                $taken->execute([$new_name]);
                if ((int) $taken->fetchColumn() > 0) {
                    error_log("kop_maybe_rename_state_provider_projects: {$new_name} already exists, left {$row['unique_name']} as it is");
                    continue;
                }
                $project = json_decode((string) $row['json_data'], true);
                if (is_array($project)) {
                    $project['name'] = $new_name;
                    if (isset($project['data']) && is_array($project['data'])) {
                        if (isset($project['data']['name'])) $project['data']['name'] = $new_name;
                        if (isset($project['data']['projectName'])) $project['data']['projectName'] = $new_name;
                    }
                    $json = json_encode($project, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                } else {
                    $json = $row['json_data'];
                }
                $update->execute([$new_name, $json, $row['id']]);
            }
        }

        $edits = kop_resolve_table_name($pdo, 'suggested_edits', '');
        $pending = $pdo->query("SELECT id, master_id, edited_json_data FROM `{$edits}` WHERE status = 'pending'")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($pending as $row) {
            if (kop_is_location_project_name($row['master_id'])) {
                kop_rename_placeholder_provider_suggestion($pdo, $edits, $row['id'], $row['master_id'], json_decode((string) $row['edited_json_data'], true));
            }
        }
    } catch (Exception $e) {
        error_log('kop_maybe_rename_state_provider_projects: ' . $e->getMessage());
        return;
    }
    update_option('kop_state_provider_projects_renamed', $version);
}
add_action('init', 'kop_maybe_rename_state_provider_projects', 21);

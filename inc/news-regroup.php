<?php
/**
 * Re-clusters the stored story groups ("Also covered by") once per
 * KOP_NEWS_REGROUP_VERSION, after the matching rules in api/news-story-groups.php
 * change. Version 2 (2026-12-26): undated articles and chains of look-alike
 * titles had run unrelated stories together, up to 94 articles in one group.
 * Groups set by hand (story_group_manual) are kept. The groups as they were are
 * in the option kop_news_regroup_before (id => group), for putting them back.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('KOP_NEWS_REGROUP_VERSION', '2');

add_action('init', 'kop_news_regroup_maybe_run', 33);

function kop_news_regroup_maybe_run() {
    if (get_option('kop_news_regroup_version') === KOP_NEWS_REGROUP_VERSION) {
        return;
    }
    if (get_transient('kop_news_regroup_running')) {
        return;
    }
    set_transient('kop_news_regroup_running', 1, 10 * MINUTE_IN_SECONDS);
    $pdo = function_exists('kop_seed_pdo') ? kop_seed_pdo() : null;
    if (!$pdo) {
        delete_transient('kop_news_regroup_running');
        return;
    }
    require_once get_stylesheet_directory() . '/api/news-story-groups.php';
    try {
        $before = $pdo->query('SELECT id, story_group_id FROM news_submissions WHERE story_group_id IS NOT NULL')->fetchAll(PDO::FETCH_KEY_PAIR);
        update_option('kop_news_regroup_before', $before, false);
        $pdo->beginTransaction();
        $result = kop_news_rebuild_story_groups($pdo);
        $pdo->commit();
        update_option('kop_news_regroup_version', KOP_NEWS_REGROUP_VERSION, true);
        do_action('litespeed_purge_url', home_url('/tti-news-feed/'));
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('kop news regroup: ' . $e->getMessage());
        $result = array('error' => $e->getMessage());
    }
    update_option('kop_news_regroup_last_run', $result + array('at' => gmdate('c')), false);
    delete_transient('kop_news_regroup_running');
}

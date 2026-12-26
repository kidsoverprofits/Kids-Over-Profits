<?php
/**
 * Articles already on file that report criminal cases against program staff,
 * owners or operators get the tags for it, once per KOP_NEWS_JUSTICE_TAGS_VERSION:
 *   Arrest            staff arrested, charged or indicted
 *   Trial             a plea, trial, verdict, sentence or dismissal in that case
 *   Staff Misconduct  what the case is about was done by staff
 * Tags are only added. Not here: arrests of residents, cases about people who
 * never worked at a program, articles where prosecutors brought no charges, and
 * civil suits with no criminal case. A tag removed by hand stays removed until
 * the version is bumped. What each article gained is kept in the option
 * kop_news_justice_tags_last_run ('added': id => tags), for taking it back.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('KOP_NEWS_JUSTICE_TAGS_VERSION', '1');

/** tag => news_submissions ids, read from titles, summaries and news_facts on 2026-12-26. */
function kop_news_justice_tag_seed() {
    return array(
        'Arrest' => array(
            10, 27, 53, 56, 67, 82, 86, 88, 89, 91, 112, 196, 197, 229, 233, 240, 251, 270, 317, 323, 324,
            326, 327, 335, 344, 348, 350, 365, 401, 406, 409, 411, 412, 415, 423, 424, 426, 428, 432, 433,
            438, 444, 447, 448, 450, 453, 457, 464, 468, 469, 477, 481, 493, 495, 498, 532, 544, 550, 572,
            581, 585, 597, 598, 599, 600, 603, 604, 606, 608, 609, 610, 611, 612, 614, 619, 649, 660, 663,
            666, 668, 678, 707, 708, 726, 739, 762, 802, 814, 819, 821, 823, 828, 832, 833, 911, 917, 926,
            939, 945, 952, 975, 988, 994, 995, 996, 997, 998, 1009, 1025, 1038, 1039, 1056, 1079, 1093,
            1094, 1108, 1128, 1137, 1161, 1176, 1177, 1333, 1589, 1594, 1606, 1622, 1636, 1639, 1739, 9295,
            10211, 10354, 10385, 10422, 10447, 10487, 10541, 10547, 10585, 10590, 10603, 10631, 10673,
            10680, 10703, 10713, 10714, 10732, 10757, 10788, 10827, 11008, 11010, 11059, 11088, 11172,
            11189, 11204, 11209, 11233, 11234, 11236, 11244, 11248, 11250, 11252, 11253, 11255, 11259,
            11281, 11282, 11284, 11285, 11289, 11312, 11318, 11319, 11320, 11321, 11322, 11323, 11326,
            11327, 11328, 11331, 11332, 11334, 11337, 11361, 11365, 11366, 11367, 11374, 11390, 11391,
            11417, 11419, 11422, 11434, 11450, 11461, 11474, 11481, 11490, 11501, 11516, 11518, 11519,
            11534, 11556, 11558, 11575, 11585, 11604, 11605, 11618, 11630, 11674, 11675, 11686, 11699,
            11701, 11787, 11788, 11789, 11793, 11820, 11840, 11865, 11866, 11869, 11889, 11899, 11900, 11923,
        ),
        'Trial' => array(
            67, 89, 107, 172, 176, 202, 213, 240, 302, 404, 409, 411, 426, 432, 463, 465, 468, 469, 470,
            478, 491, 495, 533, 536, 538, 572, 598, 600, 603, 609, 660, 667, 668, 707, 724, 726, 762, 917,
            949, 1082, 1087, 1113, 1166, 1589, 1616, 1622, 1639, 1651, 1701, 1744, 9295, 10354, 10367,
            10447, 10468, 10544, 10557, 10591, 10603, 10653, 11002, 11013, 11057, 11065, 11077, 11180,
            11192, 11248, 11313, 11314, 11317, 11321, 11329, 11359, 11365, 11366, 11373, 11391, 11452,
            11461, 11477, 11504, 11510, 11545, 11550, 11555, 11558, 11565, 11575, 11600, 11602, 11606,
            11623, 11629, 11630, 11659, 11660, 11686, 11702, 11768, 11788, 11793, 11820, 11866,
        ),
        'Staff Misconduct' => array(
            10, 27, 53, 56, 67, 72, 82, 86, 88, 112, 172, 176, 179, 196, 197, 202, 213, 218, 229, 240, 291,
            299, 302, 313, 317, 323, 324, 325, 326, 327, 404, 406, 409, 411, 412, 415, 423, 424, 426, 428,
            432, 433, 438, 444, 447, 448, 450, 453, 457, 463, 464, 465, 468, 469, 470, 477, 478, 481, 491,
            493, 495, 544, 649, 799, 821, 949, 1009, 1651, 10219, 10447, 10468, 10541, 10585, 10634, 10653,
            10732, 10827, 11013, 11042, 11043, 11059, 11069, 11072, 11209, 11232, 11233, 11234, 11250,
            11252, 11257, 11285, 11319, 11447, 11448, 11452, 11461, 11516, 11623, 11630, 11659, 11660,
            11675, 11699, 11702, 11703, 11752, 11754, 11768, 11789, 11793, 11796, 11797, 11798, 11799,
            11800, 11801, 11802, 11905, 11916, 11956, 11957,
        ),
    );
}

add_action('init', 'kop_news_justice_tags_maybe_apply', 31);

function kop_news_justice_tags_maybe_apply() {
    if (get_option('kop_news_justice_tags_version') === KOP_NEWS_JUSTICE_TAGS_VERSION) {
        return;
    }
    if (get_transient('kop_news_justice_tags_running')) {
        return;
    }
    set_transient('kop_news_justice_tags_running', 1, 10 * MINUTE_IN_SECONDS);
    $pdo = function_exists('kop_seed_pdo') ? kop_seed_pdo() : null;
    if (!$pdo) {
        delete_transient('kop_news_justice_tags_running');
        return;
    }
    $result = kop_news_justice_tags_apply($pdo, kop_news_justice_tag_seed());
    if (empty($result['error'])) {
        update_option('kop_news_justice_tags_version', KOP_NEWS_JUSTICE_TAGS_VERSION, true);
    }
    update_option('kop_news_justice_tags_last_run', $result + array('at' => gmdate('c')), false);
    delete_transient('kop_news_justice_tags_running');
}

/** Adds the seed's tags to its articles (approved or waiting for review). Returns {tagged, already, missing, added} or {error}. */
function kop_news_justice_tags_apply(PDO $pdo, array $seed) {
    require_once get_stylesheet_directory() . '/api/news-tags.php';
    $want = array();
    foreach ($seed as $tag => $ids) {
        foreach ($ids as $id) $want[(int) $id][] = $tag;
    }
    $out = array('tagged' => 0, 'already' => 0, 'missing' => 0, 'added' => array());
    if (!$want) return $out;
    try {
        $rows = $pdo->query('SELECT id, tags FROM news_submissions WHERE status IN (\'approved\', \'submitted\') AND id IN ('
            . implode(',', array_keys($want)) . ')')->fetchAll(PDO::FETCH_ASSOC);
        $update = $pdo->prepare('UPDATE news_submissions SET tags = ? WHERE id = ?');
        $pdo->beginTransaction();
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $tags = kop_news_tags_normalize((string) $r['tags']);
            $new = array_values(array_diff($want[$id], $tags));
            if (!$new) {
                $out['already']++;
                continue;
            }
            $update->execute(array(json_encode(array_merge($tags, $new), JSON_UNESCAPED_UNICODE), $id));
            $out['added'][$id] = $new;
            $out['tagged']++;
        }
        $pdo->commit();
        $out['missing'] = count($want) - count($rows);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return array('error' => $e->getMessage());
    }
    return $out;
}

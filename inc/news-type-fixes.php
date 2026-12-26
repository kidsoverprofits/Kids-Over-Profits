<?php
/**
 * Articles on file as "Staff Arrest Article" (article_type arrest) that report no
 * staff arrest or charge get the right type, once per KOP_NEWS_TYPE_FIXES_VERSION:
 * residents or former residents arrested, people who never worked at the program,
 * staff accused or fired with no arrest reported. The owner approved the list on
 * 2026-12-26. An article whose type has changed since is left alone. The ids
 * changed are kept in the option kop_news_type_fixes_last_run (all were 'arrest').
 */

if (!defined('ABSPATH')) {
    exit;
}

define('KOP_NEWS_TYPE_FIXES_VERSION', '1');

/** new article_type => news_submissions ids. */
function kop_news_type_fix_seed() {
    return array(
        'event' => array(
            288, 296, 358, 363, 372, 525, 626, 738, 871, 872, 890, 897, 930, 953, 1004, 1055, 1105, 1144,
            1156, 1248, 1273, 1467, 1487, 1494, 1501, 1507, 1508, 1520, 1532, 1533, 1534, 1535, 1536, 1537,
            1538, 1539, 1542, 1556, 10047, 10363, 10679, 10733, 10734, 10745, 10746, 10914, 11038, 11080,
            11106, 11112, 11277, 11387, 11442, 11485, 11499, 11529, 11539, 11621, 11655, 11676, 11698,
            11769, 11804, 11805, 11806, 11821, 11938, 11944, 11954,
        ),
        'expose' => array(
            473, 11946,
        ),
        'general' => array(
            1468, 11711,
        ),
    );
}

add_action('init', 'kop_news_type_fixes_maybe_apply', 32);

function kop_news_type_fixes_maybe_apply() {
    if (get_option('kop_news_type_fixes_version') === KOP_NEWS_TYPE_FIXES_VERSION) {
        return;
    }
    if (get_transient('kop_news_type_fixes_running')) {
        return;
    }
    set_transient('kop_news_type_fixes_running', 1, 10 * MINUTE_IN_SECONDS);
    $pdo = function_exists('kop_seed_pdo') ? kop_seed_pdo() : null;
    if (!$pdo) {
        delete_transient('kop_news_type_fixes_running');
        return;
    }
    $result = kop_news_type_fixes_apply($pdo, kop_news_type_fix_seed());
    if (empty($result['error'])) {
        update_option('kop_news_type_fixes_version', KOP_NEWS_TYPE_FIXES_VERSION, true);
    }
    update_option('kop_news_type_fixes_last_run', $result + array('at' => gmdate('c')), false);
    delete_transient('kop_news_type_fixes_running');
}

/** Moves each article still typed arrest to its new type. Returns {changed: ids, skipped} or {error}. */
function kop_news_type_fixes_apply(PDO $pdo, array $seed) {
    $out = array('changed' => array(), 'skipped' => 0);
    try {
        $update = $pdo->prepare("UPDATE news_submissions SET article_type = ? WHERE id = ? AND article_type = 'arrest'");
        $pdo->beginTransaction();
        foreach ($seed as $type => $ids) {
            foreach ($ids as $id) {
                $update->execute(array($type, (int) $id));
                if ($update->rowCount() > 0) {
                    $out['changed'][] = (int) $id;
                } else {
                    $out['skipped']++;
                }
            }
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return array('error' => $e->getMessage());
    }
    return $out;
}

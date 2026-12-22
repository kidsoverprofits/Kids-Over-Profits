<?php
/**
 * scripts/test-review-inbox.php checks for the 'followups' source
 * (inc/review-inbox/followups.php over inc/submission-followup.php): a
 * follow-up whose item is decided while the owner's switch is off waits here
 * with the letter it would send; a pending item and a switched-on one do not;
 * Send switches it on (and leaves the queue), its Undo switches it off again,
 * Done deletes the address without mail. Mail is caught, never sent.
 */

require_once dirname(__DIR__, 2) . '/inc/submission-followup.php';
$GLOBALS['kop_test_options']['kop_followup_db'] = KOP_FOLLOWUP_DB_VERSION;
if (!function_exists('is_email')) {
    function is_email($e) { return (bool) filter_var($e, FILTER_VALIDATE_EMAIL); }
}
if (!function_exists('wp_mail')) {
    function wp_mail($to, $subject, $body) { $GLOBALS['kop_test_mail'][] = array($to, $subject, $body); return true; }
}

(function () {
    $pdo = $GLOBALS['pdo'];
    $pdo->exec("CREATE TABLE IF NOT EXISTS wpdl_kop_submission_followups (id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL, item_id INTEGER NOT NULL,
        email TEXT NOT NULL DEFAULT '', token TEXT NOT NULL, state TEXT NOT NULL DEFAULT 'waiting', moved INTEGER NOT NULL DEFAULT 0,
        send_ok INTEGER NOT NULL DEFAULT 0, outcome TEXT NULL, decided_seen_at TEXT NULL, created_at TEXT NOT NULL, sent_at TEXT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS wpdl_kop_question_batches (id INTEGER PRIMARY KEY AUTOINCREMENT, who TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'pending', title TEXT NOT NULL DEFAULT '', created_at TEXT)");
    $now = gmdate('Y-m-d H:i:s', time() + 120);
    $ins = $pdo->prepare("INSERT INTO wpdl_kop_question_batches (who, status, title, created_at) VALUES ('followups-test', ?, ?, ?)");
    $ids = array();
    foreach (array(array('added', 'Followups test decided'), array('pending', 'Followups test pending'), array('declined', 'Followups test switched on')) as $b) {
        $ins->execute(array($b[0], $b[1], $now));
        $ids[] = (int) $pdo->lastInsertId();
    }
    $GLOBALS['kop_fu_test_batches'] = $ids;
    $fu = $pdo->prepare("INSERT INTO wpdl_kop_submission_followups (kind, item_id, email, token, state, send_ok, created_at) VALUES ('questions', ?, ?, ?, 'waiting', ?, ?)");
    $fu->execute(array($ids[0], 'decided@example.test', str_repeat('a', 32), 0, $now));
    $GLOBALS['kop_fu_test_row'] = (string) $pdo->lastInsertId();
    $fu->execute(array($ids[1], 'pending@example.test', str_repeat('b', 32), 0, $now));
    $fu->execute(array($ids[2], 'on@example.test', str_repeat('c', 32), 1, $now));
})();

function kop_rinbox_test_followups(array $src, array $item, callable $check) {
    global $wpdb;
    $key = $GLOBALS['kop_fu_test_row'];
    $listed = call_user_func($src['list'], array('view' => 'waiting', 'search' => '', 'offset' => 0, 'limit' => 100));
    $emails = array();
    foreach ($listed['items'] as $it) $emails[] = $it['details'][0]['value'];
    $check('followups: a decided item with the switch off waits here', in_array('decided@example.test', $emails, true));
    $check('followups: a pending item and a switched-on one do not', !in_array('pending@example.test', $emails, true) && !in_array('on@example.test', $emails, true));
    $it = kop_rinbox_get_item('followups', $key);
    $check('followups: the card shows the letter it would send and the decision', strpos($it['text'], 'has been reviewed and added') !== false
        && $it['details'][1]['value'] === 'Approved' && $it['details'][0]['private'] === true);
    $check('followups: volunteers never get this queue', in_array('followups', kop_vol_never_sources(), true));

    $GLOBALS['kop_test_mail'] = array();
    $res = call_user_func($src['act'], $key, 'send', array());
    $row = function () use ($wpdb, $key) { return $wpdb->get_row($wpdb->prepare('SELECT * FROM wpdl_kop_submission_followups WHERE id = %d', (int) $key)); };
    $check('followups: Send switches it on, with an Undo, and sends nothing yet', (int) $row()->send_ok === 1 && ($res['undo']['action'] ?? '') === 'unsend'
        && empty($GLOBALS['kop_test_mail']));
    $after = call_user_func($src['list'], array('view' => 'waiting', 'search' => 'decided@example.test', 'offset' => 0, 'limit' => 10));
    $check('followups: once switched on it leaves the queue', $after['total'] === 0);
    call_user_func($src['act'], $key, 'unsend', array());
    $check('followups: Undo switches it off again and it is back', (int) $row()->send_ok === 0
        && call_user_func($src['list'], array('view' => 'waiting', 'search' => 'decided@example.test', 'offset' => 0, 'limit' => 10))['total'] === 1);
    call_user_func($src['act'], $key, 'done', array());
    $check('followups: Done deletes the address, sends nothing, and leaves the queue', $row()->state === 'stopped' && $row()->email === ''
        && empty($GLOBALS['kop_test_mail'])
        && call_user_func($src['list'], array('view' => 'waiting', 'search' => 'decided@example.test', 'offset' => 0, 'limit' => 10))['total'] === 0);
}

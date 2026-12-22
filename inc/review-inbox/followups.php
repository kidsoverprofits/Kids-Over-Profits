<?php
/**
 * Review inbox source: update emails not sent (owner 2026-12-22).
 *
 * A submitter ticked "Email me when this is reviewed", the item has been
 * approved or rejected, and the owner's "Send the update email" switch is
 * still off (inc/submission-followup.php, send_ok = 0), so nothing went out.
 * Each such follow-up waits here so it is not forgotten: send the email after
 * all, or mark it done (the owner wrote to them, or decided not to), which
 * deletes the address as the submitter's own stop link does.
 *
 * The decision is read from the item's own status at list time (the cron only
 * runs while something is switched on). Admins only: the card shows the
 * address, so volunteers never get this queue (kop_vol_never_sources()).
 */

if (!defined('ABSPATH')) {
    exit;
}

kop_rinbox_register('followups', function () {
    if (!function_exists('kop_followup_kinds')) return null;
    return array(
        'label'    => 'Update emails not sent',
        'group'    => 'Submissions',
        'help'     => 'People who asked to hear back about something that has now been approved or rejected, with the update email still switched off. Send it, or mark it done once you have written to them yourself or decided not to.',
        'views'    => array('waiting' => 'Not sent'),
        'count'    => function () {
            return count(kop_rinbox_followups_decided());
        },
        'list'     => 'kop_rinbox_followups_list',
        'get'      => function ($key) {
            foreach (kop_rinbox_followups_decided() as $d) {
                if ((string) $d['row']->id === (string) $key) return kop_rinbox_followups_item($d);
            }
            return null;
        },
        'act'      => 'kop_rinbox_followups_act',
    );
});

/**
 * The follow-ups switched off whose item is decided, newest first:
 * [['row' => follow-up row, 'outcome' => added|declined|moved, 'title' => the item's title]].
 */
function kop_rinbox_followups_decided() {
    if (get_option('kop_followup_db') !== KOP_FOLLOWUP_DB_VERSION) return array();
    global $wpdb;
    $rows = (array) $wpdb->get_results('SELECT * FROM ' . kop_followup_table()
        . " WHERE state = 'waiting' AND send_ok = 0 AND email <> '' ORDER BY id DESC LIMIT 500");
    $kinds = kop_followup_kinds();
    $by_kind = array();
    foreach ($rows as $r) {
        if (isset($kinds[$r->kind])) $by_kind[$r->kind][] = $r;
    }
    $status = array();
    foreach ($by_kind as $kind => $list) {
        try {
            $status[$kind] = kop_followup_read_items($kind, array_map(function ($r) { return (int) $r->item_id; }, $list));
        } catch (Throwable $e) {
            $status[$kind] = null;
        }
    }
    $out = array();
    foreach ($rows as $r) {
        if (!isset($kinds[$r->kind]) || empty($status[$r->kind][(int) $r->item_id])) continue;
        list($st, $title) = $status[$r->kind][(int) $r->item_id];
        $k = $kinds[$r->kind];
        $outcome = in_array($st, $k['added'], true) ? 'added'
            : (in_array($st, $k['declined'], true) ? ((int) $r->moved ? 'moved' : 'declined') : '');
        if ($outcome === '') continue;   // still pending (its own queue shows it) or gone
        $out[] = array('row' => $r, 'outcome' => $outcome, 'title' => (string) $title);
    }
    return $out;
}

function kop_rinbox_followups_list(array $q) {
    $all = kop_rinbox_followups_decided();
    if ($q['search'] !== '') {
        $s = $q['search'];
        $all = array_values(array_filter($all, function ($d) use ($s) {
            return stripos($d['row']->email, $s) !== false || stripos($d['title'], $s) !== false || (string) $d['row']->item_id === $s;
        }));
    }
    $page = array_slice($all, (int) $q['offset'], (int) $q['limit']);
    return array('items' => array_map('kop_rinbox_followups_item', $page), 'total' => count($all));
}

function kop_rinbox_followups_item(array $d) {
    $r = $d['row'];
    $kinds = kop_followup_kinds();
    $noun = $kinds[$r->kind]['noun'];
    $decided = array('added' => 'Approved', 'declined' => 'Rejected', 'moved' => 'Moved to another queue');
    // A suggested edit's "title" is the record id it was sent for, not a name.
    $name = $r->kind === 'suggested_edit' || trim($d['title']) === '' ? '' : ': ' . trim($d['title']);
    list($subject, $body) = kop_followup_compose($r->kind, (int) $r->item_id, $d['outcome'], $d['outcome'] === 'added' ? $d['title'] : '', $r->token);
    return array(
        'key'          => (string) $r->id,
        'title'        => ucfirst($noun) . ' #' . (int) $r->item_id . $name,
        'subtitle'     => $decided[$d['outcome']] . ', update email not sent',
        'text'         => "The update email, if you send it:\n\nSubject: " . $subject . "\n\n" . $body,
        'created'      => (string) $r->created_at,
        'status'       => 'waiting',
        'status_label' => 'Not sent',
        'fields'       => array(),
        'details'      => array(
            array('label' => 'Asked to hear back', 'value' => (string) $r->email, 'url' => 'mailto:' . $r->email, 'private' => true),
            array('label' => 'Decision', 'value' => $decided[$d['outcome']]),
            array('label' => 'Asked on', 'value' => substr((string) $r->created_at, 0, 10)),
        ),
        'actions'      => array(
            array('id' => 'send', 'label' => 'Send the update email', 'style' => 'approve',
                'help' => 'Switches the email on: the letter shown goes to this address in about 10 minutes. Undo in Recently done before then stops it.'),
            array('id' => 'done', 'label' => 'Done, no email: delete the address', 'style' => 'reject',
                'help' => 'For when you have written to them yourself or decided not to. Nothing is sent and the address is deleted, as their own stop link does; this cannot be undone.'),
        ),
    );
}

function kop_rinbox_followups_act($key, $action, array $params) {
    global $wpdb;
    $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . kop_followup_table() . ' WHERE id = %d', (int) $key));
    if (!$r || $r->state !== 'waiting') throw new RuntimeException('That follow-up has already been sent or stopped.');
    switch ($action) {
        case 'send':
            kop_followup_set_send($r->kind, (int) $r->item_id, true);
            kop_rinbox_flush_counts();
            return array('message' => 'The update email goes out in about 10 minutes.', 'undo' => array('action' => 'unsend', 'params' => array()));
        case 'unsend':
            kop_followup_set_send($r->kind, (int) $r->item_id, false);
            kop_rinbox_flush_counts();
            return array('message' => 'Switched off again: no email, and it is back in Update emails not sent.');
        case 'done':
            $wpdb->update(kop_followup_table(), array('state' => 'stopped', 'email' => ''), array('id' => (int) $r->id));
            kop_rinbox_flush_counts();
            return array('message' => 'Done. No email was sent and the address is deleted.');
    }
    throw new RuntimeException('Unknown action.');
}

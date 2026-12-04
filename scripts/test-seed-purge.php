<?php
/**
 * Page seeds purge the LiteSpeed copy of every page they change (inc/admin.php,
 * kop_seed_purge_post()). Without it the public page kept old text for up to a
 * week (2026-11-30, /natsap-reputation-plans/).
 *
 * Run: php scripts/test-seed-purge.php
 */

$src = file_get_contents(__DIR__ . '/../inc/admin.php');
$fails = 0;
function check($ok, $label) {
    global $fails;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    if (!$ok) $fails++;
}

/* The body of one top-level function, by name. */
function fn_body($src, $name) {
    $start = strpos($src, "function $name(");
    if ($start === false) return '';
    $open = strpos($src, '{', $start);
    $depth = 0;
    for ($i = $open, $n = strlen($src); $i < $n; $i++) {
        if ($src[$i] === '{') $depth++;
        if ($src[$i] === '}' && --$depth === 0) return substr($src, $start, $i - $start + 1);
    }
    return '';
}

// The helper itself, run with WordPress stubbed.
$actions = array();
$cleaned = array();
function do_action($hook, ...$args) { global $actions; $actions[] = array($hook, $args); }
function clean_post_cache($id) { global $cleaned; $cleaned[] = $id; }
$helper = fn_body($src, 'kop_seed_purge_post');
check($helper !== '', 'kop_seed_purge_post exists');
eval($helper);

kop_seed_purge_post(13147);
check($actions === array(array('litespeed_purge_post', array(13147))), 'purges the post');
check($cleaned === array(13147), 'clears the object cache for the post');

$actions = array();
kop_seed_purge_post(42, 'https://kidsoverprofits.org/old-slug/');
check(count($actions) === 2 && $actions[1] === array('litespeed_purge_url', array('https://kidsoverprofits.org/old-slug/')),
    'purges the old address on a rename or trash');

$actions = array();
kop_seed_purge_post(0);
check($actions === array(), 'does nothing without a post');

// Every seed writer that changes a page calls it.
$writers = array(
    'kop_apply_seed_posts'              => 'seed posts',
    'kop_maybe_publish_draft_trackers'  => 'draft trackers',
    'kop_apply_text_fixes'              => 'text fixes',
    'kop_apply_template_assignments'    => 'slug renames, trashed pages and template assignments',
);
foreach ($writers as $fn => $label) {
    check(strpos(fn_body($src, $fn), 'kop_seed_purge_post(') !== false, "$label purge the page ($fn)");
}
check(substr_count(fn_body($src, 'kop_apply_template_assignments'), 'kop_seed_purge_post(') >= 3,
    'renames, trashing and template assignments each purge');

// In the seed loop the purge comes after the meta writes, so the next visitor gets the finished page.
$seed = fn_body($src, 'kop_apply_seed_posts');
check(strrpos($seed, 'kop_seed_purge_post(') > strrpos($seed, "update_post_meta(\$post_id, \$key, \$value)"),
    'seed posts purge after the meta is written');

echo $fails ? "\n$fails failed\n" : "\nseed purge: PASS\n";
exit($fails ? 1 : 0);

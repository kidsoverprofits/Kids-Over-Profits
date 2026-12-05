<?php
/**
 * Offline checks of close spellings (fuzzy search) in kop_v2_search()
 * (inc/facility-v2-readers.php): kop_v2_search_word_cost() and
 * kop_v2_search_close_cost() on names typed with a letter wrong, missing,
 * added or swapped, and that short or unrelated searches stay unmatched.
 * Needs no database.
 *
 *   php scripts/test-search-fuzzy.php
 */

if (PHP_SAPI !== 'cli') exit("CLI only.\n");
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
require_once dirname(__DIR__) . '/inc/facility-v2-readers.php';

$failures = 0;
$cost = function ($typed, $name) {
    return kop_v2_search_close_cost(kop_v2_search_words($typed), kop_v2_search_tokens($name));
};
$expect = function ($typed, $name, $want) use ($cost, &$failures) {
    $got = $cost($typed, $name);
    $ok = $got === $want;
    if (!$ok) $failures++;
    echo ($ok ? 'PASS ' : 'FAIL ') . "\"$typed\" vs \"$name\": " . var_export($got, true) . ($ok ? '' : ' (want ' . var_export($want, true) . ')') . "\n";
};

// A letter missing, added, wrong or two swapped: one letter off.
$expect('ohio wildrness camp', 'Ohio Wilderness Boys Camp', 1);
$expect('ohio wilderenss camp', 'Ohio Wilderness Boys Camp', 1);
$expect('proov canyon', 'Provo Canyon School', 1);
$expect('elevatons', 'Elevations RTC', 1);
$expect('sprng ridge', 'Spring Ridge Academy', 1);
$expect('mingis mountain', 'Mingus Mountain Academy', 1);
$expect('dimond ranch', 'Diamond Ranch Academy', 1);
// Two words of the name run together.
$expect('turnabout ranch', 'Turn-About Ranch', 0);
// Not close: a short word, a wrong first letter in a short word, too far off.
$expect('camo', 'Ohio Wilderness Boys Camp', null);
$expect('lamp', 'Ohio Wilderness Boys Camp', null);
$expect('elevens', 'Elevations RTC', null);
$expect('spring meadow', 'Spring Ridge Academy', null);
// Two letters off is allowed only in a word of 8+ letters.
$expect('wildirnass', 'Wilderness Quest', 2);
$expect('pinicle', 'Pinnacle Peak', null);
$expect('pinacle', 'Pinnacle Peak', 1);

echo $failures ? "\n$failures failed\n" : "\nAll passed\n";
exit($failures ? 1 : 0);

<?php
/**
 * Generated facility page (/facility/<slug>/).
 *
 * Not a selectable page template: inc/facility-pages.php routes the request
 * here with the view model in $GLOBALS['kop_facility_page'] (built by
 * kop_facility_page_data()). Nothing on this page comes from wp_posts; it is
 * the facilities_v2 record plus every table that links to it.
 *
 * Layout mirrors templates/single-facility-profile.php (the hand-written
 * profiles): header, a reading column of sections, a facts rail.
 */

if (!defined('ABSPATH')) {
    exit;
}

$page = isset($GLOBALS['kop_facility_page']) && is_array($GLOBALS['kop_facility_page']) ? $GLOBALS['kop_facility_page'] : null;
if (!$page) {
    get_header();
    echo '<p>Facility not found.</p>';
    get_footer();
    return;
}

// An admin's pencil on a group of the record's fields (inc/inline-edit.php); '' for everyone else.
$kop_fp_edit = static function ($group, $label) use ($page) {
    return function_exists('kop_ie_attr') ? kop_ie_attr('facility:' . (int) $page['id'] . ':' . $group, $label) : '';
};
// Rail fact label => the group of fields behind it.
$kop_fp_fact_groups = array(
    'Type' => 'details', 'Serves' => 'details', 'Capacity' => 'details', 'Current census' => 'details', 'Ownership' => 'details',
    'Operated' => 'status',
    'Operator' => 'people', 'Former operator' => 'people', 'Other past operators' => 'people', 'Owners' => 'people', 'Other operators' => 'people', 'Past operators' => 'people', 'Investors' => 'people', 'Known referrers' => 'people',
    'Legal name' => 'filing', 'Doing business as' => 'filing', 'Registrants' => 'filing',
    'Accreditation' => 'credentials', 'Past accreditation' => 'credentials', 'Memberships' => 'credentials', 'Certifications' => 'credentials', 'Licensing' => 'credentials',
);

$kop_fp_list = static function (array $items, $class = 'kop-fp-list') {
    if (!$items) return;
    echo '<ul class="' . esc_attr($class) . '">';
    foreach ($items as $item) {
        echo '<li>' . esc_html($item) . '</li>';
    }
    echo '</ul>';
};

// Where a fact, staff entry or incident came from: the word "source" (source 1, source 2 ...) linking to
// the page it cites, the full citation in the link's preview.
// A citation with no address links the wiki page or our copy of the Woodbury issue it names (kop_facility_pages_sources_html()).
$kop_fp_sources = static function ($sources, $tag = 'dd') {
    echo kop_facility_pages_sources_html($sources, $tag); // Escaped inside.
};

// A section heading's icon (inc/icons.php), drawn in the heading's colour.
$kop_fp_icon = static function ($name) {
    return function_exists('kop_icon') ? kop_icon($name, array('class' => 'kop-fp-h-icon')) : '';
};

// One serious finding (kop_facility_pages_violations()): the kind of harm, the date, the state's words.
$kop_fp_violation_card = static function (array $v) {
    $long = $v['short'] !== $v['excerpt'];
    $tone = in_array($v['category'], array('death', 'sexual_abuse'), true) ? 'grave' : ($v['severe'] ? 'severe' : 'serious');
    ?>
    <article class="kop-fp-vcard kop-fp-vcard--<?php echo esc_attr($tone); ?>" id="finding-<?php echo (int) $v['id']; ?>">
        <p class="kop-fp-vcard-head">
            <span class="kop-fp-vtag"><?php echo esc_html($v['label']); ?></span>
            <?php if ($v['date_label'] !== '') : ?><span class="kop-fp-vdate">Inspected <?php echo esc_html($v['date_label']); ?></span><?php endif; ?>
        </p>
        <?php if (!empty($v['plain']) && function_exists('kop_hs_plain_html')) echo kop_hs_plain_html($v['plain'], 'kop-plain-summary kop-fp-vplain'); // escaped in the helper ?>
        <blockquote class="kop-fp-vquote"><?php echo function_exists('kop_ih_excerpt_html') ? kop_ih_excerpt_html($v['short']) : '<p>' . esc_html($v['short']) . '</p>'; ?></blockquote>
        <?php if ($long) : ?>
            <details class="kop-fp-vfull">
                <summary>Read the whole finding</summary>
                <blockquote class="kop-fp-vquote"><?php echo function_exists('kop_ih_excerpt_html') ? kop_ih_excerpt_html($v['excerpt']) : '<p>' . esc_html($v['excerpt']) . '</p>'; ?></blockquote>
            </details>
        <?php endif; ?>
        <p class="kop-fp-vfoot">
            <?php if (!empty($v['home'])) : ?><span class="kop-fp-at-home">At <?php echo !empty($v['home_url']) ? '<a href="' . esc_url($v['home_url']) . '">' . esc_html($v['home']) . '</a>' : esc_html($v['home']); ?></span><?php endif; ?>
            <span><?php echo esc_html(trim('From the ' . $v['state'] . ' inspection report' . ($v['state_label'] !== '' ? '. ' . $v['state_label'] : ''))); ?></span>
            <?php if (count($v['kinds']) > 1) : ?><span>Also: <?php echo esc_html(implode(', ', array_diff($v['kinds'], array($v['label'])))); ?></span><?php endif; ?>
            <?php if ($v['source_url'] !== '' && preg_match('#^https?://#i', $v['source_url'])) : ?>
                <?php echo kop_citation_link($v['source_url'], "State's report", $v['short'], true); ?>
            <?php endif; ?>
        </p>
    </article>
    <?php
};

// One news article: its picture (the article's own, else the publication's logo, else the outlet's initial), then the words.
$kop_fp_news_card = static function (array $n) {
    $has_url = $n['url'] !== '' && preg_match('#^https?://#i', $n['url']);
    $img = $n['image'] ?? null;
    $kind = is_array($img) ? $img['kind'] : 'none';
    $outlet = $n['outlet'] !== '' ? $n['outlet'] : (string) preg_replace('/^www\./', '', (string) wp_parse_url($n['url'], PHP_URL_HOST));
    $initial = $outlet !== '' ? strtoupper(mb_substr(preg_replace('/^(?:The|A)\s+/i', '', $outlet), 0, 1)) : '';
    $tag = $has_url ? 'a' : 'span';
    // Picked as essential reporting (inc/featured-reporting.php): flagged, with the note.
    $feat = function_exists('kop_feat_flag_html') && !empty($n['id']) ? kop_feat_flag_html((int) $n['id']) : '';
    ?>
    <li class="kop-fp-news-item<?php echo $feat !== '' ? ' is-featured' : ''; ?>"<?php echo function_exists('kop_ie_attr') && !empty($n['id']) ? kop_ie_attr('rec:news:' . (int) $n['id'], 'this article') : ''; ?>>
        <<?php echo $tag; ?> class="kop-fp-news-thumb kop-fp-news-thumb--<?php echo esc_attr($kind); ?>"<?php echo $has_url ? ' href="' . esc_url($n['url']) . '" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true"' : ' aria-hidden="true"'; ?>>
            <?php if (is_array($img)) : ?>
                <img src="<?php echo esc_url($img['src']); ?>" alt="" loading="lazy" decoding="async"<?php echo $kind === 'photo' ? ' width="640" height="360"' : ' width="160" height="160"'; ?>>
            <?php else : ?>
                <span class="kop-fp-news-initial"><?php echo esc_html($initial); ?></span>
            <?php endif; ?>
        </<?php echo $tag; ?>>
        <div class="kop-fp-news-body">
            <p class="kop-fp-news-meta">
                <?php if ($outlet !== '') : ?><span class="kop-fp-news-outlet"><?php echo esc_html($outlet); ?></span><?php endif; ?>
                <?php if ($n['date_label'] !== '') : ?><span><?php echo esc_html($n['date_label']); ?></span><?php endif; ?>
                <?php if ($n['type'] !== '') : ?><span class="kop-fp-news-type"><?php echo esc_html(ucfirst($n['type'])); ?></span><?php endif; ?>
                <?php if (!empty($n['home'])) : ?><span class="kop-fp-at-home">About <?php echo esc_html($n['home']); ?></span><?php endif; ?>
            </p>
            <h3 class="kop-fp-news-title"<?php echo function_exists('kop_feat_attr') && !empty($n['id']) ? kop_feat_attr((int) $n['id']) : ''; ?>>
                <?php if ($has_url) : ?>
                    <a href="<?php echo esc_url($n['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($n['title']); ?></a><?php if (!empty($n['archive'])) : ?> <a class="kop-archived-link" href="<?php echo esc_url($n['archive']); ?>" target="_blank" rel="noopener noreferrer">archived copy</a><?php endif; ?>
                <?php else : ?>
                    <?php echo esc_html($n['title']); ?>
                <?php endif; ?>
            </h3>
            <?php echo $feat; ?>
            <?php if ($n['summary'] !== '') : ?><p class="kop-fp-news-summary"><?php echo esc_html($n['summary']); ?></p><?php endif; ?>
        </div>
    </li>
    <?php
};

// The lists the dated sections print. A renamed program's page prints each
// once per name (inc/facility-eras.php), so they are written once here.
$kop_fp_memorial_list = static function (array $items) use ($page) {
    ?>
    <ul class="kop-fp-records kop-fp-deaths">
        <?php foreach ($items as $m) :
            $bits = array_filter(array($m['age'] !== '' ? 'age ' . $m['age'] : '', $m['date_label'], $m['cause']), 'strlen');
            ?>
            <li>
                <?php if ($m['kop_url'] !== '' && preg_match('#^https?://#i', $m['kop_url'])) : ?>
                    <a href="<?php echo esc_url($m['kop_url']); ?>"><?php echo esc_html($m['name']); ?></a>
                <?php else : ?>
                    <a href="<?php echo esc_url($page['memorial_url']); ?>"><?php echo esc_html($m['name']); ?></a>
                <?php endif; ?>
                <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                <?php if ($m['source_url'] !== '' && preg_match('#^https?://#i', $m['source_url'])) : ?>
                    <span class="meta"><?php echo kop_citation_link($m['source_url'], $m['source_name'] !== '' ? $m['source_name'] : 'Source', $m['source_name'], true, '', true); ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
};
$kop_fp_violation_cards = static function (array $items) use ($kop_fp_violation_card) {
    $kop_fp_v_first = array_slice($items, 0, 8);
    $kop_fp_v_rest = array_slice($items, 8);
    ?>
    <div class="kop-fp-vcards">
        <?php foreach ($kop_fp_v_first as $v) $kop_fp_violation_card($v); ?>
    </div>
    <?php if ($kop_fp_v_rest) : ?>
        <details class="kop-fp-more">
            <summary><?php echo count($kop_fp_v_rest); ?> more serious <?php echo count($kop_fp_v_rest) === 1 ? 'finding' : 'findings'; ?></summary>
            <div class="kop-fp-vcards">
                <?php foreach ($kop_fp_v_rest as $v) $kop_fp_violation_card($v); ?>
            </div>
        </details>
    <?php endif; ?>
    <?php
};
$kop_fp_lawsuit_list = static function (array $items) use ($page) {
    ?>
    <ul class="kop-fp-records kop-fp-cases">
        <?php foreach ($items as $l) :
            $bits = array_filter(array($l['year'], $l['status'], $l['court'], $l['case_number']), 'strlen');
            ?>
            <li<?php echo function_exists('kop_ie_attr') ? kop_ie_attr('rec:lawsuit:' . (int) $l['id'], 'this lawsuit') : ''; ?>>
                <a href="<?php echo esc_url($page['lawsuits_url']); ?>"><?php echo esc_html($l['case_name']); ?></a>
                <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                <?php if ($l['link_type'] === 'mentioned') : ?><span class="meta">Names this facility</span><?php endif; ?>
                <?php if (!empty($l['home'])) : ?><span class="meta">About <?php echo !empty($l['home_url']) ? '<a href="' . esc_url($l['home_url']) . '">' . esc_html($l['home']) . '</a>' : esc_html($l['home']); ?></span><?php endif; ?>
                <?php if ($l['outcome'] !== '') : ?><p class="kop-fp-record-summary"><strong>Outcome:</strong> <?php echo esc_html($l['outcome']); ?></p><?php endif; ?>
                <?php if ($l['summary'] !== '') : ?><p class="kop-fp-record-summary"><?php echo esc_html($l['summary']); ?></p><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
};
$kop_fp_incident_list = static function (array $items) use ($kop_fp_sources) {
    ?>
    <ol class="kop-fp-timeline">
        <?php foreach ($items as $inc) : ?>
            <li>
                <?php if ($inc['when'] !== '' || $inc['kind'] !== '') : ?>
                    <p class="kop-fp-tl-head">
                        <?php if ($inc['when'] !== '') : ?><span class="kop-fp-tl-when"><?php echo esc_html($inc['when']); ?></span><?php endif; ?>
                        <?php if ($inc['kind'] !== '') : ?><span class="kop-fp-tl-kind"><?php echo esc_html($inc['kind']); ?></span><?php endif; ?>
                    </p>
                <?php endif; ?>
                <?php $kop_fp_inc_src = array_values(array_filter(array_merge(array($inc), $inc['also'] ?? array()), static function ($s) { return $s['source'] !== ''; })); ?>
                <p class="kop-fp-tl-text"><?php echo kop_facility_pages_cited_html($inc['text']); ?><?php if ($kop_fp_inc_src) $kop_fp_sources($kop_fp_inc_src, 'span'); ?></p>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php
};
// Articles tagged Celebrity or Viral (kop_news_is_aside()) only pass through
// the program: they follow the rest, collapsed in a list of their own. So do
// articles that name it only in passing (inc/news-passing.php), in a list before them.
$kop_fp_news_list = static function (array $items) use ($kop_fp_news_card) {
    $kop_fp_n_aside = array_values(array_filter($items, static function ($n) { return !empty($n['aside']); }));
    $items = array_values(array_filter($items, static function ($n) { return empty($n['aside']); }));
    $kop_fp_n_passing = array_values(array_filter($items, static function ($n) { return !empty($n['passing']); }));
    $items = array_values(array_filter($items, static function ($n) { return empty($n['passing']); }));
    if (function_exists('kop_feat_first')) $items = kop_feat_first($items);   // essential reporting first
    $kop_fp_n_first = array_slice($items, 0, 12);
    $kop_fp_n_rest = array_slice($items, 12);
    ?>
    <?php if ($kop_fp_n_first) : ?>
    <ul class="kop-fp-news">
        <?php foreach ($kop_fp_n_first as $n) $kop_fp_news_card($n); ?>
    </ul>
    <?php endif; ?>
    <?php if ($kop_fp_n_rest) : ?>
        <details class="kop-fp-more">
            <summary><?php echo count($kop_fp_n_rest); ?> more <?php echo count($kop_fp_n_rest) === 1 ? 'article' : 'articles'; ?></summary>
            <ul class="kop-fp-news">
                <?php foreach ($kop_fp_n_rest as $n) $kop_fp_news_card($n); ?>
            </ul>
        </details>
    <?php endif; ?>
    <?php if ($kop_fp_n_passing) : ?>
        <details class="kop-fp-more kop-fp-news-aside kop-fp-news-passing">
            <summary><?php echo esc_html(kop_news_passing_label(count($kop_fp_n_passing))); ?></summary>
            <ul class="kop-fp-news">
                <?php foreach ($kop_fp_n_passing as $n) $kop_fp_news_card($n); ?>
            </ul>
        </details>
    <?php endif; ?>
    <?php if ($kop_fp_n_aside) : ?>
        <details class="kop-fp-more kop-fp-news-aside">
            <summary><?php echo count($kop_fp_n_aside); ?> <?php echo count($kop_fp_n_aside) === 1 ? 'article' : 'articles'; ?> about celebrities and viral stories</summary>
            <ul class="kop-fp-news">
                <?php foreach ($kop_fp_n_aside as $n) $kop_fp_news_card($n); ?>
            </ul>
        </details>
    <?php endif; ?>
    <?php
};
// $tag: the heading over each group, one level under the section's own.
$kop_fp_staff_lists = static function (array $staff, $tag = 'h3') use ($kop_fp_sources) {
    $staff_labels = array('administrator' => 'Administration', 'notableStaff' => 'Notable staff', 'pastTTIJobs' => 'Staff who came from other programs');
    ?>
    <?php foreach ($staff_labels as $key => $label) :
        if (empty($staff[$key])) continue;
        ?>
        <<?php echo $tag; ?> class="kop-fp-subhead"><?php echo esc_html($label); ?></<?php echo $tag; ?>>
        <?php if ($key === 'pastTTIJobs') : ?>
            <ul class="kop-fp-people">
                <?php foreach ($staff[$key] as $person) : ?>
                    <li><?php echo esc_html($person['text']); ?><?php if ($person['source'] !== '') $kop_fp_sources(array($person), 'span'); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else :
            // People with nothing else on record (no other job, no relation) fold under a "more" line (Claude note #15).
            $kop_fp_linked = array();
            $kop_fp_alone = array();
            foreach ($staff[$key] as $person) {
                if (!empty($person['career']) || !empty($person['relations'])) $kop_fp_linked[] = $person;
                else $kop_fp_alone[] = $person;
            }
            // Folding everyone, or a short list, hides nothing worth hiding.
            if (!$kop_fp_linked || count($kop_fp_alone) < 4) {
                $kop_fp_linked = $staff[$key];
                $kop_fp_alone = array();
            }
            foreach (array_filter(array('linked' => $kop_fp_linked, 'alone' => $kop_fp_alone)) as $kop_fp_part => $kop_fp_people) :
                if ($kop_fp_part === 'alone') : ?>
            <details class="kop-fp-more kop-fp-staff-more">
                <summary><?php echo count($kop_fp_people); ?> more staff with no other connections on record</summary>
                <?php endif; ?>
            <ul class="kop-fp-staff">
                <?php foreach ($kop_fp_people as $person) : ?>
                    <li class="kop-fp-person<?php echo !empty($person['career']) ? ' kop-fp-person--career' : ''; ?>">
                        <?php if (isset($person['name'])) : ?>
                            <div class="kop-fp-person-head">
                            <p class="kop-fp-person-name"><?php echo esc_html($person['name']); ?></p>
                            <?php if ($person['role'] !== '' || $person['source'] !== '') : ?>
                                <p class="kop-fp-person-role"><?php echo esc_html($person['role']); ?><?php if ($person['source'] !== '') $kop_fp_sources(array($person), 'span'); ?></p>
                            <?php endif; ?>
                            <?php if (!empty($person['relations'])) : ?>
                                <p class="kop-fp-person-relations"><?php foreach ($person['relations'] as $i => $rel) :
                                    echo $i ? '; ' : '';
                                    echo esc_html($rel['kind']) . ': ' . ($rel['url'] !== '' ? '<a href="' . esc_url($rel['url']) . '">' . esc_html($rel['name']) . '</a>' : esc_html($rel['name']));
                                    if ($rel['detail'] !== '') echo ' (' . esc_html($rel['detail']) . ')';
                                    if ($rel['source_url'] !== '') echo ' <a class="kop-fp-source" href="' . esc_url($rel['source_url']) . '">source</a>';
                                endforeach; ?></p>
                            <?php endif; ?>
                            </div>
                            <?php if (!empty($person['career'])) : ?>
                                <div class="kop-fp-career">
                                    <?php foreach (kop_facility_pages_career_groups($person['career']) as $group) : ?>
                                        <p class="kop-fp-career-label"><?php echo esc_html($group['label']); ?></p>
                                        <ul>
                                            <?php foreach ($group['jobs'] as $job) :
                                                $job_meta = trim($job['role'] . ($job['years'] !== '' ? ($job['role'] !== '' ? ', ' : '') . $job['years'] : ''));
                                                ?>
                                                <li>
                                                    <?php if ($job['url'] !== '') : ?>
                                                        <a href="<?php echo esc_url($job['url']); ?>"><?php echo esc_html($job['place']); ?></a>
                                                    <?php else : ?>
                                                        <span class="kop-fp-career-place"><?php echo esc_html($job['place']); ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($job_meta !== '') : ?><span class="kop-fp-career-role"><?php echo esc_html($job_meta); ?></span><?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        <?php else : ?>
                            <p class="kop-fp-person-name"><?php echo esc_html($person['text']); ?></p>
                            <?php if ($person['source'] !== '') $kop_fp_sources(array($person), 'span'); ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
                <?php if ($kop_fp_part === 'alone') : ?>
            </details>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php
};

// The year-by-year timeline (inc/profile-timeline.php), read from the whole lists before the name sections split them.
$kop_fp_timeline = function_exists('kop_ptl_facility') ? kop_ptl_facility($page) : array();

// A renamed program: one section per name holds what is dated to its years,
// and the ordinary sections below keep only what no name took.
$kop_fp_eras = !empty($page['eras']['list']) ? $page['eras'] : null;
$kop_fp_totals = array();
foreach (array('memorials', 'lawsuits', 'incidents', 'news') as $kop_fp_k) $kop_fp_totals[$kop_fp_k] = count($page[$kop_fp_k] ?? array());
// An article that names the program only in passing is listed, folded, but not counted as its coverage.
$kop_fp_totals['news'] = count(array_filter((array) ($page['news'] ?? array()), static function ($n) { return empty($n['passing']); }));
$kop_fp_totals['staff'] = count($page['staff']['administrator'] ?? array()) + count($page['staff']['notableStaff'] ?? array());
if ($kop_fp_eras) {
    foreach (array('memorials', 'lawsuits', 'incidents', 'news', 'staff') as $kop_fp_k) $page[$kop_fp_k] = $kop_fp_eras['rest'][$kop_fp_k];
    $kop_fp_totals = $kop_fp_eras['totals'];
}
$kop_fp_era_kinds = array(
    'memorials'  => array('candle', 'Deaths on record'),
    'violations' => array('alert-triangle', 'Serious violations'),
    'lawsuits'   => array('scale', 'Lawsuits'),
    'incidents'  => array('siren', 'Incidents on record'),
    'news'       => array('newspaper', 'News coverage'),
    'staff'      => array('users', 'Staff'),
);

$kop_fp_sections = array();
// A program made from a company record (inc/program-homes-convert.php) keeps the company's written history.
$kop_fp_ph = !empty($page['program_history']) ? $page['program_history'] : null;
$kop_fp_ph_edit = ($kop_fp_ph && function_exists('kop_ie_attr')) ? kop_ie_attr('phistory:' . (int) $kop_fp_ph['operator_id'], 'its history') : '';
$kop_fp_has_ph = $kop_fp_ph && (!empty($kop_fp_ph['history']) || $kop_fp_ph_edit !== '');
if ($kop_fp_has_ph) $kop_fp_sections['history'] = 'History';
// The research notes as prose with their sources (inc/profile-notes.php), near the top of the page.
$kop_fp_about = !empty($page['about']['paragraphs']) || !empty($page['about']['also']) || !empty($page['field_notes']) ? (array) $page['about'] : null;
if ($kop_fp_about) $kop_fp_sections['about'] = 'About';
if ($kop_fp_timeline) $kop_fp_sections['timeline'] = 'Timeline';
// Homes of a program (inc/program-homes.php): a program lists them, a home lists the others.
$kop_fp_homes = !empty($page['program_homes']['homes']) ? $page['program_homes']['homes'] : (!empty($page['home_of']['others']) ? $page['home_of']['others'] : array());
$kop_fp_is_program = !empty($page['program_homes']['homes']);
// Satellite homes of a main facility (KOP Tools > Program Homes > By hand) read as such.
$kop_fp_satellite = $kop_fp_is_program ? !empty($page['program_homes']['satellite']) : !empty($page['home_of']['satellite']);
// One school on several campuses (Hyde School, Bath ME and Woodstock CT): its homes read as its other campuses.
$kop_fp_campuses = $kop_fp_is_program ? !empty($page['program_homes']['campus']) : !empty($page['home_of']['campus']);
if ($kop_fp_homes) $kop_fp_sections['homes'] = $kop_fp_campuses ? 'Other campuses' : ($kop_fp_is_program ? ($kop_fp_satellite ? 'Satellite homes' : 'Homes') : ($kop_fp_satellite ? 'Other satellite homes' : 'Other homes'));
// Separate programs on one campus (inc/campus-programs.php); a program and its academic program (school) are one too.
$kop_fp_campus = !empty($page['campus']['others']) ? $page['campus'] : null;
$kop_fp_school_of = $kop_fp_campus ? (array) ($kop_fp_campus['school_of'] ?? array()) : array();
$kop_fp_schools = $kop_fp_campus ? (array) ($kop_fp_campus['schools'] ?? array()) : array();
// Only the program and its school: worded as that, not as a shared campus.
$kop_fp_school_only = $kop_fp_campus && count($kop_fp_school_of) + count($kop_fp_schools) === count($kop_fp_campus['others']);
if ($kop_fp_campus) $kop_fp_sections['campus'] = $kop_fp_school_only ? ($kop_fp_school_of ? 'Its program' : 'Academic program') : 'Same campus';
// Rules and practices read from the program's own handbooks (inc/program-practices.php), read at render time.
$kop_fp_rules = function_exists('kop_pp_for_facility') ? kop_pp_for_facility((int) $page['id']) : array();
// What readers who were there told the questions page, in their own words (inc/reader-accounts.php): the rules they remember
// quoted under Rules and practices, everything else under Survivor testimony.
$kop_fp_reader_rules = function_exists('kop_ra_for_facility') ? kop_ra_for_facility((int) $page['id'], KOP_RA_RULES_TOPIC) : array();
$kop_fp_has_practices = !empty($page['practices']) || $kop_fp_rules || $kop_fp_reader_rules;
$kop_fp_remember = function_exists('kop_ra_for_facility') ? kop_ra_for_facility((int) $page['id']) : array();
$kop_fp_has_staff = !empty($page['staff']);
$kop_fp_has_testimony = !empty($page['testimony']) || !empty($page['forum']) || $kop_fp_remember;
$kop_fp_has_videos = !empty($page['videos']);
$kop_fp_has_news = !empty($page['news']);
$kop_fp_has_lawsuits = !empty($page['lawsuits']);
$kop_fp_has_funding = !empty($page['federal_funding']);
// Nonprofit tax returns (IRS Form 990) of the organizations linked to this record (inc/nonprofit-filings.php), read at render time.
$kop_fp_nonprofits = function_exists('kop_npf_for_facility') ? kop_npf_for_facility((int) $page['id']) : array();
// State business filings of the companies linked to this record (inc/business-filings.php), read at render time.
$kop_fp_businesses = function_exists('kop_bizf_for_facility') ? kop_bizf_for_facility((int) $page['id']) : array();
$kop_fp_has_memorials = !empty($page['memorials']);
$kop_fp_has_inspections = !empty($page['inspections']);
$kop_fp_has_research = !empty($page['research']);
$kop_fp_has_unsilenced = !empty($page['unsilenced']['groups']);
$kop_fp_has_survivor_sites = !empty($page['survivor_sites']);
$kop_fp_outside = function_exists('kop_outside_research_for_facility') ? kop_outside_research_for_facility($page['slug'] ?? '') : array();
$kop_fp_has_docs = !empty($page['documents']['html']) || $kop_fp_has_research || $kop_fp_has_unsilenced || $kop_fp_has_survivor_sites;
$kop_fp_has_wiki = !empty($page['wiki']);
$kop_fp_has_siblings = !empty($page['siblings']);
// The materials held are ticked under "At a glance" (Claude note #18); this section is the links.
$kop_fp_has_resources = !empty($page['profile_links']) || !empty($page['resource_links']);
$kop_fp_has_network = !empty($page['network']);   // the embedded map, even when the record already names every company on it

$kop_fp_violations = $kop_fp_has_inspections ? (array) ($page['inspections']['violations'] ?? array()) : array();
// A program page also shows the findings at its homes, each naming the home.
if (!empty($page['program_homes']['violations'])) {
    $kop_fp_violations = array_merge($kop_fp_violations, $page['program_homes']['violations']);
    usort($kop_fp_violations, static function ($a, $b) {
        return ($b['severe'] <=> $a['severe']) ?: ($b['weight'] <=> $a['weight']) ?: strcmp((string) $b['date'], (string) $a['date']);
    });
}
if ($kop_fp_eras) $kop_fp_violations = $kop_fp_eras['rest']['violations'];
else $kop_fp_totals['violations'] = count($kop_fp_violations);
$kop_fp_has_violations = !empty($kop_fp_violations);
// Every dated incident is a timeline event, so beside a timeline the incident lists keep only the lines it can't
// place (owner, 2026-11-19, plan 2.4): no incident shows twice. The tile still counts them all and, with no
// undated line left, jumps to the timeline.
$kop_fp_inc_in_tl = 0;
if ($kop_fp_timeline && function_exists('kop_ptl_untimed_incidents')) {
    $kop_fp_inc_all = count((array) ($page['incidents'] ?? array()));
    $page['incidents'] = kop_ptl_untimed_incidents((array) ($page['incidents'] ?? array()));
    $kop_fp_inc_in_tl = $kop_fp_inc_all - count($page['incidents']);
    if ($kop_fp_eras) {
        foreach ($kop_fp_eras['list'] as $kop_fp_ei => $kop_fp_era_row) {
            $kop_fp_era_inc = (array) ($kop_fp_era_row['incidents'] ?? array());
            $kop_fp_eras['list'][$kop_fp_ei]['incidents'] = kop_ptl_untimed_incidents($kop_fp_era_inc);
            $kop_fp_eras['list'][$kop_fp_ei]['_inc_in_tl'] = count($kop_fp_era_inc) - count($kop_fp_eras['list'][$kop_fp_ei]['incidents']);
            $kop_fp_inc_in_tl += $kop_fp_eras['list'][$kop_fp_ei]['_inc_in_tl'];
        }
    }
}
$kop_fp_has_incidents = !empty($page['incidents']);

// A merged Facility Profile post (kop_facility_pages_merged_profiles()): its
// words, cut at its headings by kop_facility_profile_parts(), fill this page.
// Its written sections come first, its lawsuits, news, documents and survivor
// links join the record's own sections, its facts go in the rail. Nothing is
// reworded; the post stays where the words are edited.
$kop_fp_profile = !empty($page['profile_post']) && function_exists('get_post') ? get_post((int) $page['profile_post']) : null;
$kop_fp_parts = ($kop_fp_profile && function_exists('kop_facility_profile_parts')) ? kop_facility_profile_parts((string) $kop_fp_profile->post_content) : null;
$kop_fp_prose = array();
$kop_fp_psec = array();
foreach ($kop_fp_parts ? $kop_fp_parts['sections'] : array() as $kop_fp_s) {
    if ($kop_fp_s['kind'] !== 'prose' && !isset($kop_fp_psec[$kop_fp_s['kind']])) {
        $kop_fp_psec[$kop_fp_s['kind']] = $kop_fp_s;
    } else {
        $kop_fp_prose[] = $kop_fp_s;
    }
}
if ($kop_fp_parts) {
    $kop_fp_has_lawsuits = $kop_fp_has_lawsuits || isset($kop_fp_psec['lawsuits']);
    $kop_fp_has_news = $kop_fp_has_news || isset($kop_fp_psec['news']);
    $kop_fp_has_docs = $kop_fp_has_docs || isset($kop_fp_psec['documents']);
    $kop_fp_has_testimony = $kop_fp_has_testimony || isset($kop_fp_psec['testimony']);
}
// The post's own Related section takes #related; the operator's other programs move aside.
$kop_fp_id = static function ($anchor) use ($kop_fp_psec) {
    return ($anchor === 'related' && isset($kop_fp_psec['related'])) ? 'operator-programs' : $anchor;
};
// The post's old anchor (#survivors, #doclibrary) on the section it joined, so links to it still land.
$kop_fp_alias = static function ($kind, $anchor) use ($kop_fp_psec) {
    if (!isset($kop_fp_psec[$kind]) || $kop_fp_psec[$kind]['id'] === $anchor) return '';
    return '<span id="' . esc_attr($kop_fp_psec[$kind]['id']) . '" class="kop-fp-anchor"></span>';
};
// A section the post shares with the record keeps the post's heading.
$kop_fp_title = static function ($kind, $default) use ($kop_fp_psec) {
    return isset($kop_fp_psec[$kind]) ? $kop_fp_psec[$kind]['title'] : $default;
};
// A profile section's items in order: link previews as cards, every other block through the_content.
$kop_fp_render_items = static function (array $items) use ($kop_fp_news_card) {
    $cards = array();
    $flush = static function () use (&$cards, $kop_fp_news_card) {
        if (!$cards) return;
        echo '<ul class="kop-fp-news kop-fp-links">';
        foreach ($cards as $c) $kop_fp_news_card($c);
        echo '</ul>';
        $cards = array();
    };
    foreach ($items as $it) {
        if ($it['type'] === 'card') {
            $cards[] = $it['card'];
            continue;
        }
        $flush();
        echo kop_facility_profile_render($it['raw']);
    }
    $flush();
};
$kop_fp_prose_icons = array(
    'intro' => 'book', 'leadership' => 'users', 'philo' => 'lightbulb', 'discipline' => 'eye', 'iso' => 'lock',
    'abuse' => 'alert-triangle', 'therapy' => 'user-x', 'videoplaylist' => 'tv', 'related' => 'link',
);
$kop_fp_profile_section = static function (array $s, $class = '') use ($kop_fp_icon, $kop_fp_render_items, $kop_fp_prose_icons) {
    ?>
    <section class="kop-fp-section kop-fp-prose<?php echo $class !== '' ? ' ' . esc_attr($class) : ''; ?>" id="<?php echo esc_attr($s['id']); ?>">
        <h2><?php echo $kop_fp_icon($kop_fp_prose_icons[$s['id']] ?? 'file-text'); ?><?php echo esc_html($s['title']); ?></h2>
        <?php $kop_fp_render_items($s['items']); ?>
    </section>
    <?php
};

if ($kop_fp_eras) foreach ($kop_fp_eras['list'] as $kop_fp_era) $kop_fp_sections[$kop_fp_era['id']] = 'As ' . $kop_fp_era['name'];
if ($kop_fp_has_memorials) $kop_fp_sections['memorials'] = 'Deaths on record';
if ($kop_fp_has_violations) $kop_fp_sections['violations'] = 'Serious violations';
if ($kop_fp_has_lawsuits) $kop_fp_sections['lawsuits'] = 'Lawsuits';
if ($kop_fp_has_funding) $kop_fp_sections['funding'] = 'Federal funding';
if ($kop_fp_nonprofits) $kop_fp_sections['tax-filings'] = 'Tax filings';
if ($kop_fp_businesses) $kop_fp_sections['business-filings'] = 'Business filings';
if ($kop_fp_has_incidents) $kop_fp_sections['incidents'] = 'Incidents';
if ($kop_fp_has_news) $kop_fp_sections['news'] = 'News coverage';
if ($kop_fp_has_videos && !isset($kop_fp_psec['videos'])) $kop_fp_sections['videos'] = 'Videos';
if ($kop_fp_has_staff) $kop_fp_sections['staff'] = 'Staff';
if ($kop_fp_has_practices) $kop_fp_sections['practices'] = 'Rules and practices';
if ($kop_fp_has_inspections) $kop_fp_sections['inspections'] = 'Licensing';
if ($kop_fp_has_network) $kop_fp_sections['network'] = 'Network';
if ($kop_fp_has_docs) $kop_fp_sections['documents'] = 'Documents';
if ($kop_fp_has_testimony) $kop_fp_sections['testimony'] = 'Survivor testimony';
if ($kop_fp_has_wiki) $kop_fp_sections['wiki'] = 'Wiki entries';
if ($kop_fp_has_siblings) $kop_fp_sections['related'] = 'Same operator';
if ($kop_fp_has_resources) $kop_fp_sections['resources'] = 'Materials and links';

// The jump links with a profile: its written sections (named as its Index
// named them), then the record's, its videos after the news, its Related last.
if ($kop_fp_parts) {
    $kop_fp_nav = array();
    foreach ($kop_fp_prose as $kop_fp_s) $kop_fp_nav[$kop_fp_s['id']] = $kop_fp_parts['nav'][$kop_fp_s['id']] ?? $kop_fp_s['title'];
    foreach ($kop_fp_sections as $kop_fp_k => $kop_fp_v) {
        $kop_fp_kind = array('lawsuits' => 'lawsuits', 'news' => 'news', 'documents' => 'documents', 'testimony' => 'testimony')[$kop_fp_k] ?? '';
        $kop_fp_nav[$kop_fp_id($kop_fp_k)] = $kop_fp_kind !== '' ? $kop_fp_title($kop_fp_kind, $kop_fp_v) : $kop_fp_v;
        if ($kop_fp_k === 'news' && isset($kop_fp_psec['videos'])) $kop_fp_nav[$kop_fp_psec['videos']['id']] = $kop_fp_psec['videos']['title'];
    }
    if (isset($kop_fp_psec['videos'])) $kop_fp_nav += array($kop_fp_psec['videos']['id'] => $kop_fp_psec['videos']['title']);
    if (isset($kop_fp_psec['related'])) $kop_fp_nav[$kop_fp_psec['related']['id']] = $kop_fp_psec['related']['title'];
    $kop_fp_sections = $kop_fp_nav;
}

// Closed folds go out as <template> and are drawn when opened (inc/defer-folds.php).
$kop_defer_started = function_exists('kop_defer_folds_start') ? kop_defer_folds_start() : false;
// Home > Programs by location > its state > this page; the BreadcrumbList is the same list (inc/seo.php).
if (function_exists('kop_page_trail_set') && function_exists('kop_seo_facility_steps')) kop_page_trail_set(kop_seo_facility_steps($page));
get_header();
?>
<article id="facility-<?php echo (int) $page['id']; ?>" class="entry content-bg single-entry kop-facility-profile kop-facility-generated" data-kop-bug-feature="facility-page" data-kop-bug-label="Facility page: <?php echo esc_attr($page['name']); ?>">

    <header class="kop-fp-header">
        <?php echo function_exists('kop_page_trail_html') ? kop_page_trail_html($page['name']) : ''; ?>
        <p class="kop-fp-eyebrow">
            <?php if (!empty($page['related'])) : // A related-category record (inc/related-facilities.php): never a TTI facility. ?>
                <a href="<?php echo esc_url($page['related']['url']); ?>"><?php echo esc_html($page['related']['label']); ?></a>
                <span aria-hidden="true">&middot;</span>
                Not a troubled teen program
            <?php else : ?>
            Facility profile
            <?php endif; ?>
            <?php if (empty($page['related']) && $page['hub_name'] !== '') : ?>
                <span aria-hidden="true">&middot;</span>
                <?php if ($page['hub_url'] !== '') : ?>
                    <a href="<?php echo esc_url($page['hub_url']); ?>"><?php echo esc_html($page['hub_name']); ?></a>
                <?php else : ?>
                    <?php echo esc_html($page['hub_name']); ?>
                <?php endif; ?>
            <?php endif; ?>
        </p>
        <h1 class="entry-title kop-fp-title"<?php echo $kop_fp_edit('names', 'names'); ?>><?php echo esc_html($page['name']); ?></h1>
        <?php
        // A name with its own page links there (a renamed program's other record).
        $kop_fp_name = static function ($n) use ($page) {
            $url = $page['name_urls'][$n] ?? '';
            return $url !== '' ? '<a href="' . esc_url($url) . '">' . esc_html($n) . '</a>' : esc_html($n);
        };
        ?>
        <?php
        // An admin's "Names and eras" pencil (inc/facility-eras-editor.php) on the names lines; with none, a line saying so.
        $kop_fp_eras_edit = function_exists('kop_ie_attr') ? kop_ie_attr('eras:' . (int) $page['id'], 'names and eras') : '';
        $kop_fp_has_names = $page['current_name'] !== '' || $page['formerly'] || !empty($page['later']) || $page['aka'];
        ?>
        <?php if ($kop_fp_eras_edit !== '') : ?><div class="kop-fp-names"<?php echo $kop_fp_eras_edit; ?>><?php endif; ?>
        <?php if ($kop_fp_eras_edit !== '' && !$kop_fp_has_names) : ?>
            <p class="kop-fp-formerly">No other names on file</p>
        <?php endif; ?>
        <?php if ($page['current_name'] !== '') : ?>
            <p class="kop-fp-formerly">Now known as <?php echo $kop_fp_name($page['current_name']); ?></p>
        <?php endif; ?>
        <?php if ($page['formerly']) : ?>
            <p class="kop-fp-formerly">Formerly <?php echo implode(', ', array_map(static function ($n) use ($page, $kop_fp_name) {
                return $kop_fp_name($n) . (isset($page['formerly_years'][$n]) ? ' (' . esc_html($page['formerly_years'][$n]) . ')' : '');
            }, $page['formerly'])); ?><?php $kop_fp_sources($page['fact_sources']['formerly'] ?? array(), 'span'); ?></p>
        <?php endif; ?>
        <?php if (!empty($page['later'])) : ?>
            <p class="kop-fp-formerly">Later called <?php echo implode(', ', array_map($kop_fp_name, $page['later'])); ?></p>
        <?php endif; ?>
        <?php if ($page['aka']) : ?>
            <p class="kop-fp-formerly">Also known as <?php echo esc_html(implode(', ', $page['aka'])); ?></p>
        <?php endif; ?>
        <?php if ($kop_fp_eras_edit !== '') : ?></div><?php endif; ?>
        <?php if (!empty($page['home_of'])) : $kop_fp_ho = $page['home_of']; ?>
            <p class="kop-fp-formerly kop-fp-home-of"><?php echo $kop_fp_campuses ? 'Another campus of ' : ($kop_fp_satellite ? ((int) $kop_fp_ho['count'] === 1 ? 'Satellite home of ' : 'One of ' . (int) $kop_fp_ho['count'] . ' satellite homes of ') : 'One of ' . (int) $kop_fp_ho['count'] . ' homes of '); ?><?php echo $kop_fp_ho['program']['url'] !== '' ? '<a href="' . esc_url($kop_fp_ho['program']['url']) . '">' . esc_html($kop_fp_ho['program']['name']) . '</a>' : esc_html($kop_fp_ho['program']['name']); ?></p>
        <?php elseif ($kop_fp_is_program) : ?>
            <p class="kop-fp-formerly kop-fp-home-of"><?php echo $kop_fp_campuses ? 'Main campus; also at ' . esc_html(implode(', ', array_map(static function ($h) { return $h['place'] !== '' ? $h['place'] : $h['name']; }, $kop_fp_homes))) : ($kop_fp_satellite ? 'Main facility of ' . count($kop_fp_homes) . ' satellite ' . (count($kop_fp_homes) === 1 ? 'home' : 'homes') : 'A program of ' . count($kop_fp_homes) . ' licensed homes'); ?></p>
        <?php endif; ?>
        <?php if ($kop_fp_campus) :
            $kop_fp_cl = array_map(static function ($c) {
                return $c['url'] !== '' ? '<a href="' . esc_url($c['url']) . '">' . esc_html($c['name']) . '</a>' : esc_html($c['name']);
            }, $kop_fp_campus['others']);
            $kop_fp_cl = count($kop_fp_cl) > 1 ? implode(', ', array_slice($kop_fp_cl, 0, -1)) . ' and ' . end($kop_fp_cl) : $kop_fp_cl[0];
            ?>
            <?php if ($kop_fp_school_only) :
                $kop_fp_sl = array_map(static function ($c) {
                    return $c['url'] !== '' ? '<a href="' . esc_url($c['url']) . '">' . esc_html($c['name']) . '</a>' : esc_html($c['name']);
                }, $kop_fp_school_of ?: $kop_fp_schools);
                $kop_fp_sl = count($kop_fp_sl) > 1 ? implode(', ', array_slice($kop_fp_sl, 0, -1)) . ' and ' . end($kop_fp_sl) : $kop_fp_sl[0];
                ?>
            <p class="kop-fp-formerly kop-fp-campus-of"><?php echo $kop_fp_school_of ? 'The academic program of ' : 'Its academic program: '; ?><?php echo $kop_fp_sl; ?></p>
            <?php else : ?>
            <p class="kop-fp-formerly kop-fp-campus-of"><?php echo $kop_fp_campus['name'] !== '' ? 'On the ' . esc_html(preg_replace('/^the\s+/i', '', $kop_fp_campus['name'])) . ' with ' : 'Shares a campus with '; ?><?php echo $kop_fp_cl; ?></p>
            <?php endif; ?>
        <?php endif; ?>
        <div class="kop-fp-badges"<?php echo $kop_fp_edit('status', 'status and years'); ?>>
            <?php if ($page['status'] !== '') : ?>
                <span class="kop-fp-status kop-fp-status--<?php echo esc_attr($page['status_class']); ?>"><?php echo esc_html($page['status']); ?></span>
            <?php endif; ?>
            <?php if ($page['place'] !== '') : ?>
                <span class="kop-fp-place"><?php echo esc_html($page['place']); ?></span>
            <?php endif; ?>
            <?php if ($page['status'] !== 'Closed' && function_exists('kop_ie_can') && kop_ie_can()) : ?>
                <button type="button" class="kop-ie-mini kop-ie-quick" data-kop-quick="fstatus:<?php echo (int) $page['id']; ?>:Closed"
                    data-kop-quick-confirm="<?php echo esc_attr('Mark ' . $page['name'] . ' closed? Its years stay as they are.'); ?>">Mark closed</button>
            <?php endif; ?>
        </div>
    </header>

    <div class="kop-fp-grid">

        <aside class="kop-fp-rail" aria-label="Facility facts">
            <h2>At a glance</h2>
            <dl class="kop-fp-facts">
                <?php if ($page['addresses']) : ?>
                    <div<?php echo $kop_fp_edit('location', 'address'); ?>>
                        <dt><?php echo count($page['addresses']) > 1 ? 'Addresses' : 'Address'; ?></dt>
                        <?php foreach ($page['addresses'] as $addr) : ?>
                            <dd><?php echo esc_html($addr); ?></dd>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($page['former_locations']) : ?>
                    <div<?php echo $kop_fp_edit('location', 'former locations'); ?>>
                        <dt>Former locations</dt>
                        <?php foreach ($page['former_locations'] as $fl) : ?>
                            <dd><?php echo esc_html($fl['line'] . ($fl['years'] !== '' ? ' (' . $fl['years'] . ')' : '')); ?></dd>
                        <?php endforeach; ?>
                        <?php $kop_fp_sources($page['fact_sources']['former_locations'] ?? array()); ?>
                    </div>
                <?php endif; ?>
                <?php foreach ($page['facts'] as $fact) : ?>
                    <div<?php echo isset($kop_fp_fact_groups[$fact['label']]) ? $kop_fp_edit($kop_fp_fact_groups[$fact['label']], strtolower($fact['label'])) : ''; ?>>
                        <dt><?php echo esc_html($fact['label']); ?></dt>
                        <?php if (is_array($fact['value'])) : ?>
                            <?php foreach ($fact['value'] as $v) : ?><dd><?php echo esc_html($v); ?></dd><?php endforeach; ?>
                        <?php elseif (($fact['label'] === 'Operator' || $fact['label'] === 'Former operator') && $page['operator']['url'] !== '') : ?>
                            <dd><a href="<?php echo esc_url($page['operator']['url']); ?>"><?php echo esc_html($fact['value']); ?></a></dd>
                        <?php else : ?>
                            <dd><?php echo esc_html($fact['value']); ?></dd>
                        <?php endif; ?>
                        <?php $kop_fp_sources($page['fact_sources'][$fact['label']] ?? array()); ?>
                    </div>
                <?php endforeach; ?>
                <?php if ($page['resources']) : // Small ticked boxes, each a link to where it is on the page; the pencil ticks them (Claude note #18). ?>
                    <div class="kop-fp-held-fact"<?php echo $kop_fp_edit('resources', 'the materials held'); ?>>
                        <dt>Materials held</dt>
                        <dd><ul class="kop-fp-held" aria-label="Materials the project holds">
                            <?php foreach ($page['resources'] as $r) :
                                $kop_fp_r_text = $r['label'] === 'Note' && $r['detail'] !== '' ? $r['detail'] : $r['label'];
                                $kop_fp_r_to = '';
                                foreach ((array) ($r['anchors'] ?? array()) as $kop_fp_a) {
                                    if (isset($kop_fp_sections[$kop_fp_a])) { $kop_fp_r_to = $kop_fp_id($kop_fp_a); break; }
                                }
                                ?>
                                <li<?php echo $r['detail'] !== '' ? ' title="' . esc_attr($r['detail']) . '"' : ''; ?>><span class="kop-fp-held-box" aria-hidden="true">&#10003;</span><?php
                                    echo $kop_fp_r_to !== '' ? '<a href="#' . esc_attr($kop_fp_r_to) . '">' . esc_html($kop_fp_r_text) . '</a>' : esc_html($kop_fp_r_text);
                                ?></li>
                            <?php endforeach; ?>
                        </ul></dd>
                    </div>
                <?php endif; ?>
                <?php foreach ($kop_fp_parts ? $kop_fp_parts['facts'] : array() as $kop_fp_f) : ?>
                    <div class="kop-fp-profile-fact">
                        <dt><?php echo $kop_fp_f['label'] !== '' ? wp_kses_post($kop_fp_f['label']) : 'History'; ?></dt>
                        <?php foreach ($kop_fp_f['lines'] as $kop_fp_line) : ?><dd><?php echo wp_kses_post($kop_fp_line); ?></dd><?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </dl>

            <h2>Also see</h2>
            <ul class="kop-fp-list">
                <li><a href="<?php echo esc_url($page['index_url']); ?>">Database record</a><span class="meta">Location Index</span></li>
                <?php if ($page['hub_url'] !== '') : ?>
                    <li><a href="<?php echo esc_url($page['hub_url']); ?>"><?php echo esc_html($page['hub_name']); ?> hub</a><span class="meta">Every facility, lawsuit, and bill in <?php echo esc_html($page['hub_name']); ?></span></li>
                <?php endif; ?>
                <?php foreach ($kop_fp_outside as $kop_fp_o) : ?>
                    <li><a href="<?php echo esc_url($kop_fp_o['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($kop_fp_o['name']); ?></a><span class="meta">Research by <?php echo esc_html($kop_fp_o['by']); ?></span></li>
                <?php endforeach; ?>
                <?php if ($kop_fp_has_inspections && $page['inspections']['page_url'] !== '') : ?>
                    <li><a href="<?php echo esc_url($page['inspections']['page_url']); ?>">State inspection reports</a><span class="meta">Searchable archive</span></li>
                <?php endif; ?>
            </ul>

            <h2>Know something we do not?</h2>
            <p class="kop-fp-rail-text">Corrections, documents and first-hand accounts go into the review queue and are checked before they are published.</p>
            <p class="kop-fp-rail-actions">
                <button type="button" class="kop-submit-info-btn" data-kop-submit-type="facility" data-kop-submit-name="<?php echo esc_attr($page['name']); ?>">Submit info</button>
                <a class="kop-fp-rail-link" href="<?php echo esc_url($page['submit_url']); ?>" rel="nofollow">Full submission form</a>
            </p>
        </aside>

        <?php // A page without its own content puts About, the homes or campus, and the testimony first, then the
        // company history. The sections print in that order (not CSS order on a flex column) so the text can wrap
        // under the floated rail. A page with its own content keeps the order below.
        $kop_fp_lead_first = !$kop_fp_parts; ?>
        <div class="kop-fp-body kop-fp-generated-body">

            <p class="kop-fp-summary"<?php echo $kop_fp_edit('all', 'every field of this facility'); ?>><?php echo esc_html($page['summary']); ?></p>
            <?php echo function_exists('kop_outside_research_render') ? kop_outside_research_render($kop_fp_outside) : ''; // Escaped inside. ?>

            <?php
            // The record in numbers, worst first; each tile jumps to its section.
            $kop_fp_tiles = array(
                array('memorials', 'candle', (int) $kop_fp_totals['memorials'], 'death on record', 'deaths on record', 'grave'),
                array('violations', 'alert-triangle', (int) $kop_fp_totals['violations'], 'serious violation confirmed by inspectors', 'serious violations confirmed by inspectors', 'grave'),
                array('lawsuits', 'scale', (int) $kop_fp_totals['lawsuits'], 'lawsuit', 'lawsuits', 'warn'),
                array('incidents', 'siren', (int) $kop_fp_totals['incidents'], 'incident on record', 'incidents on record', 'warn'),
                array('news', 'newspaper', (int) $kop_fp_totals['news'], 'news article', 'news articles', 'info'),
                array('staff', 'users', (int) $kop_fp_totals['staff'], 'staff member named', 'staff members named', 'info'),
            );
            // A tile jumps to its section, or on a renamed program's page to the first name that has the kind.
            $kop_fp_tile_anchor = static function ($kind) use ($kop_fp_eras, $kop_fp_id, $kop_fp_has_incidents, $kop_fp_timeline) {
                foreach ($kop_fp_eras ? $kop_fp_eras['list'] : array() as $era) {
                    if (!empty($era[$kind])) return $era['id'] . '-' . $kind;
                }
                if ($kind === 'incidents' && !$kop_fp_has_incidents && $kop_fp_timeline) return 'timeline';
                return $kop_fp_id($kind);
            };
            $kop_fp_tiles = array_values(array_filter($kop_fp_tiles, static function ($t) { return $t[2] > 0; }));
            if (count($kop_fp_tiles) >= 2) : ?>
            <ul class="kop-fp-stats" aria-label="This record in numbers">
                <?php foreach ($kop_fp_tiles as $t) : ?>
                    <li class="kop-fp-stat kop-fp-stat--<?php echo esc_attr($t[5]); ?>">
                        <a href="#<?php echo esc_attr($kop_fp_tile_anchor($t[0])); ?>">
                            <?php echo $kop_fp_icon($t[1]); ?>
                            <span class="kop-fp-stat-n"><?php echo (int) $t[2]; ?></span>
                            <span class="kop-fp-stat-label"><?php echo esc_html($t[2] === 1 ? $t[3] : $t[4]); ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <?php if (count($kop_fp_sections) > 1) : ?>
            <nav class="kop-fp-jump" aria-label="On this page">
                <?php foreach ($kop_fp_sections as $anchor => $label) : ?>
                    <a href="#<?php echo esc_attr($anchor); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php endif; ?>

            <?php ob_start(); ?>
            <?php if ($kop_fp_has_ph) : $kop_fp_hist = $kop_fp_ph['history']; ?>
            <section class="kop-fp-section kop-op-history" id="<?php echo $kop_fp_id('history'); ?>">
                <h2>History</h2>
                <?php if ($kop_fp_hist) : ?>
                    <div class="kop-op-history-text"<?php echo $kop_fp_ph_edit; ?>>
                        <?php if ($kop_fp_hist['status'] === 'draft') : ?>
                            <p class="kop-op-draft"><strong>Draft.</strong> Only admins see this history. Check it against its sources, then use the pencil to correct it and set it to Published.</p>
                            <?php if (!empty($kop_fp_hist['notes'])) : ?>
                                <details class="kop-op-review-notes" open>
                                    <summary>What to check before publishing</summary>
                                    <p><?php echo esc_html($kop_fp_hist['notes']); ?></p>
                                </details>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php echo kop_operator_history_paragraphs_html($kop_fp_hist['paragraphs'], 'p', (int) $kop_fp_ph['operator_id']); // Escaped inside; "> " paragraphs are pull quotes. ?>
                        <?php if ($kop_fp_hist['sources']) : ?>
                            <h3 class="kop-fp-subhead">Sources</h3>
                            <ol class="kop-op-sources">
                                <?php foreach ($kop_fp_hist['sources'] as $kop_fp_src) : ?>
                                    <li><?php if ($kop_fp_src['url'] !== '') : ?><a href="<?php echo esc_url($kop_fp_src['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($kop_fp_src['label']); ?></a><?php else : ?><?php echo esc_html($kop_fp_src['label']); ?><?php endif; ?></li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>
                    </div>
                <?php else : ?>
                    <p class="kop-op-draft"<?php echo $kop_fp_ph_edit; ?>>No written history yet. Use the pencil to add one; it stays a draft, seen only by admins, until it is set to Published.</p>
                <?php endif; ?>
            </section>
            <?php endif; ?>
            <?php $kop_fp_history_html = ob_get_clean(); if (!$kop_fp_lead_first) echo $kop_fp_history_html; ?>

            <?php ob_start(); ?>
            <?php if ($kop_fp_homes) : ?>
            <section class="kop-fp-section kop-fp-homes-section" id="<?php echo $kop_fp_id('homes'); ?>">
                <?php if ($kop_fp_is_program) : ?>
                    <h2><?php echo $kop_fp_campuses ? 'Other campuses' : ($kop_fp_satellite ? 'Satellite homes' : 'Homes'); ?></h2>
                    <p class="kop-fp-count"><?php
                        $kop_fp_open_homes = count(array_filter($kop_fp_homes, static function ($h) { return strcasecmp($h['status'], 'Open') === 0; }));
                        echo esc_html($kop_fp_campuses ? 'The same school at ' . count($kop_fp_homes) . ' other ' . (count($kop_fp_homes) === 1 ? 'campus' : 'campuses') . '. Each has its own page; their news, lawsuits and serious findings are gathered here too.' : ($kop_fp_satellite ? 'Homes run from this facility, each licensed on its own: ' : 'The state licenses this program home by home: ') . count($kop_fp_homes) . ' on record' . ($kop_fp_open_homes ? ', ' . $kop_fp_open_homes . ' open' : '') . (!empty($page['program_homes']['reports']) ? ', with ' . number_format((int) $page['program_homes']['reports']) . ' inspection reports between them' : '') . '. Each has its own page with its licence and reports; their news, lawsuits and serious findings are gathered here too.');
                    ?></p>
                <?php else : ?>
                    <h2><?php echo $kop_fp_campuses ? 'Other campuses of ' : ($kop_fp_satellite ? 'Other satellite homes of ' : 'Other homes of '); ?><?php echo esc_html($page['home_of']['program']['name']); ?></h2>
                <?php endif; ?>
                <ul class="kop-fp-records kop-fp-homes">
                    <?php foreach ($kop_fp_homes as $h) :
                        $bits = array_filter(array($h['home_name'] !== $h['name'] ? $h['name'] : '', $h['place'], $h['years'], ($h['status'] !== '' && $h['status'] !== 'Unknown') ? $h['status'] : ''), 'strlen');
                        ?>
                        <li<?php echo function_exists('kop_ie_attr') ? kop_ie_attr('facility:' . (int) $h['id'] . ':all', $h['name']) : ''; ?>>
                            <?php if ($h['url'] !== '') : ?><a href="<?php echo esc_url($h['url']); ?>"><?php echo esc_html($h['home_name']); ?></a><?php else : ?><span><?php echo esc_html($h['home_name']); ?></span><?php endif; ?>
                            <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (!$kop_fp_is_program && $page['home_of']['program']['url'] !== '') : ?>
                    <p class="kop-fp-count"><a href="<?php echo esc_url($page['home_of']['program']['url']); ?>"><?php echo $kop_fp_campuses ? 'The main campus, with every campus&rsquo;s news, lawsuits and serious findings' : ($kop_fp_satellite ? 'The main facility' : 'The whole program') . ', with every home&rsquo;s news, lawsuits and serious findings'; ?></a></p>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_campus) : ?>
            <section class="kop-fp-section kop-fp-campus-section" id="<?php echo $kop_fp_id('campus'); ?>">
                <?php if ($kop_fp_school_only) : ?>
                <h2><?php echo $kop_fp_school_of ? 'The program it is the school of' : 'Its academic program'; ?></h2>
                <p class="kop-fp-count"><?php echo $kop_fp_school_of ? 'This is the academic program (the school) of the program below. Each has its own page and its own records.' : 'The program\'s school, its academic program. Each has its own page and its own records.'; ?></p>
                <?php else : ?>
                <h2>Other programs on <?php echo $kop_fp_campus['name'] !== '' ? 'the ' . esc_html(preg_replace('/^the\s+/i', '', $kop_fp_campus['name'])) : 'the same campus'; ?></h2>
                <p class="kop-fp-count">Separate programs run side by side on one site, each with its own page and its own records.</p>
                <?php endif; ?>
                <ul class="kop-fp-records kop-fp-campus">
                    <?php foreach ($kop_fp_campus['others'] as $c) :
                        $bits = array_filter(array(!$kop_fp_school_only && ($c['role'] ?? '') === 'school' ? 'Academic program' : '', $c['place'], $c['years'], ($c['status'] !== '' && $c['status'] !== 'Unknown') ? $c['status'] : ''), 'strlen');
                        ?>
                        <li>
                            <?php if ($c['url'] !== '') : ?><a href="<?php echo esc_url($c['url']); ?>"><?php echo esc_html($c['name']); ?></a><?php else : ?><span><?php echo esc_html($c['name']); ?></span><?php endif; ?>
                            <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>
            <?php $kop_fp_homes_html = ob_get_clean(); if (!$kop_fp_lead_first) echo $kop_fp_homes_html; ?>

            <?php if ($kop_fp_parts) :
                // The post is the global post while its blocks render (embeds, the
                // FileBird library, link previews). setup_postdata() also sets the
                // globals $page and $pages, and this template runs in global scope:
                // keep the view model.
                $kop_fp_page = $page;
                $GLOBALS['post'] = $kop_fp_profile;
                setup_postdata($kop_fp_profile);
                $page = $kop_fp_page;
                if (has_post_thumbnail($kop_fp_profile)) : ?>
                    <figure class="kop-fp-figure">
                        <?php echo get_the_post_thumbnail($kop_fp_profile, 'full'); ?>
                    </figure>
                <?php endif;
                foreach ($kop_fp_parts['lead'] as $kop_fp_b) echo kop_facility_profile_render($kop_fp_b['raw']);
                foreach ($kop_fp_prose as $kop_fp_s) $kop_fp_profile_section($kop_fp_s);
            elseif ($kop_fp_profile) :
                // A post with no h2 to cut at: printed whole.
                $kop_fp_page = $page;
                $GLOBALS['post'] = $kop_fp_profile;
                setup_postdata($kop_fp_profile);
                $page = $kop_fp_page;
                ?>
            <div class="entry-content single-content kop-fp-body kop-fp-profile" id="profile">
                <?php the_content(); ?>
            </div>
            <?php endif; ?>

            <?php if ($kop_fp_about) : ?>
            <section class="kop-fp-section kop-fp-about" id="about"<?php echo $kop_fp_edit('notes', 'research notes'); ?>>
                <h2><?php echo $kop_fp_icon('book'); ?>About <?php echo esc_html($page['name']); ?></h2>
                <?php echo kop_content_links_html(kop_pnotes_html($kop_fp_about), array($page['url'], kop_facility_page_url($page['id'])), $page['name'] . ' ' . $page['state_name']); // Escaped inside; first mentions link to our pages (inc/content-links.php). ?>
                <?php if ($page['field_notes']) : ?>
                    <ul class="kop-fp-notes">
                        <?php foreach ($page['field_notes'] as $fn) : ?>
                            <li><?php if ($fn['label'] !== '') : ?><strong><?php echo esc_html($fn['label']); ?>:</strong> <?php endif; ?><?php echo kop_facility_pages_cited_html($fn['text']); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php ob_start(); ?>
            <?php if ($kop_fp_has_testimony) : ?>
            <section class="kop-fp-section kop-fp-testimony-section" id="<?php echo $kop_fp_id('testimony'); ?>"<?php echo $kop_fp_edit('testimony', 'survivor testimony'); ?>>
                <?php echo $kop_fp_alias('testimony', 'testimony'); ?>
                <h2><?php echo $kop_fp_icon('users'); ?><?php echo esc_html($kop_fp_title('testimony', 'Survivor testimony')); ?></h2>
                <p class="kop-fp-testimony-lead">What people who lived or worked here say happened. Survivors' own words are published with their permission or quoted from where they published them, with only the spelling and punctuation fixed; forum accounts are what was posted publicly and are reported as claims, not findings.<?php if ($kop_fp_remember) : ?> Answers sent on our questions page are quoted as written, with only the spelling and punctuation fixed; what they say about staff they name is their allegation.<?php endif; ?></p>
                <?php if (isset($kop_fp_psec['testimony'])) $kop_fp_render_items($kop_fp_psec['testimony']['items']); ?>
                <?php // One person's quotes share a box (kop_testimony_group_by_speaker()): joins_previous continues the box before it.
                $kop_fp_tlist = array_values((array) ($page['testimony'] ?? array()));
                foreach ($kop_fp_tlist as $kop_fp_ti => $kop_fp_t) :
                    $kop_fp_tjoin = !empty($kop_fp_t['joins_previous']) && $kop_fp_ti > 0;
                    $kop_fp_tnext = !empty($kop_fp_tlist[$kop_fp_ti + 1]['joins_previous']);
                    if (!$kop_fp_tjoin && $kop_fp_tnext) echo '<div class="kop-fp-testimony kop-fp-testimony-group">'; ?>
                    <figure class="<?php echo $kop_fp_tjoin || $kop_fp_tnext ? 'kop-fp-testimony-part' : 'kop-fp-testimony'; ?>">
                        <blockquote><?php foreach (preg_split('/\R\s*\R/', $kop_fp_t['text']) as $kop_fp_para) : ?><p><?php echo nl2br(esc_html(trim($kop_fp_para))); ?></p><?php endforeach; ?></blockquote>
                        <?php if (($kop_fp_t['credit'] ?? '') !== '') : ?>
                        <figcaption><?php echo ($kop_fp_t['url'] ?? '') !== '' && function_exists('kop_citation_link') ? kop_citation_link($kop_fp_t['url'], $kop_fp_t['credit'], '', true, '', true) : esc_html($kop_fp_t['credit']); ?><?php if (($kop_fp_t['note'] ?? '') !== '') : ?><span class="kop-ra-allegation"><?php echo esc_html($kop_fp_t['note']); ?></span><?php endif; ?></figcaption>
                        <?php else : ?>
                        <figcaption><?php echo !empty($kop_fp_t['submitted']) ? 'Submitted by a survivor' : 'Survivor account'; ?><?php if ($kop_fp_t['date_label'] !== '') : ?>, shared <?php echo esc_html($kop_fp_t['date_label']); ?><?php endif; ?></figcaption>
                        <?php endif; ?>
                    </figure>
                    <?php if (($kop_fp_tjoin || $kop_fp_tnext) && !$kop_fp_tnext) echo '</div>'; ?>
                <?php endforeach; ?>
                <?php if ($kop_fp_remember) echo kop_ra_section_html($kop_fp_remember); // Escaped inside. ?>
                <?php if (!empty($page['forum'])) : $kop_fp_forum = $page['forum']; ?>
                    <h3 class="kop-fp-subhead">Reported on survivor forums</h3>
                    <?php if (!empty($kop_fp_forum['leads'])) : ?>
                    <ul class="kop-fp-notes">
                        <?php foreach ($kop_fp_forum['leads'] as $kop_fp_lead) : ?><li><?php echo kop_facility_pages_cited_html($kop_fp_lead); ?></li><?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                    <?php if (!empty($kop_fp_forum['links'])) : ?>
                    <ul class="kop-fp-records kop-fp-forum-links"<?php echo $kop_fp_edit('links', 'forum thread titles'); ?>>
                        <?php foreach ($kop_fp_forum['links'] as $kop_fp_fl) : ?>
                            <li><a href="<?php echo esc_url($kop_fp_fl['url']); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html($kop_fp_fl['label']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
            <?php endif; ?>
            <?php $kop_fp_testimony_html = ob_get_clean(); ?>
            <?php if ($kop_fp_lead_first) echo $kop_fp_homes_html . $kop_fp_testimony_html . $kop_fp_history_html; ?>

            <?php // Facts approved for this page and the draft write-up: administrators only, until the write-up is approved (inc/record-writeups.php).
            if (function_exists('kop_wu_admin_html')) echo kop_wu_admin_html((int) $page['id']); // Escaped inside. ?>

            <?php if ($kop_fp_timeline) : ?>
            <section class="kop-fp-section kop-fp-timeline-section" id="timeline">
                <h2><?php echo $kop_fp_icon('calendar'); ?>Timeline</h2>
                <?php echo kop_ptl_html($kop_fp_timeline, array( // Escaped inside.
                    'id'    => 'tl',
                    'intro' => 'From the records: who ran it and the deals that moved it, its names, and the deaths, incidents, inspection findings, lawsuits and news stories on file. Point at an event, or tap "More about this", for the details.',
                )); ?>
            </section>
            <?php endif; ?>

            <?php foreach ($kop_fp_eras ? $kop_fp_eras['list'] : array() as $kop_fp_era) :
                $kop_fp_era_meta = array_filter(array($kop_fp_era['years'], $kop_fp_era['operators'] ? implode(', ', $kop_fp_era['operators']) : ''), 'strlen');
                $kop_fp_era_notes = (array) ($kop_fp_era['notes'] ?? array());
                $kop_fp_era_parts = count($kop_fp_era_notes);
                ?>
            <section class="kop-fp-section kop-fp-era" id="<?php echo esc_attr($kop_fp_era['id']); ?>"<?php echo function_exists('kop_ie_attr') ? (!empty($kop_fp_era['edit']) ? kop_ie_attr($kop_fp_era['edit'], 'this earlier name') : kop_ie_attr('eras:' . (int) $page['id'], 'names and eras')) : ''; ?>>
                <h2><span class="kop-fp-era-as">As</span> <?php echo esc_html($kop_fp_era['name']); ?></h2>
                <?php if ($kop_fp_era_meta) : ?><p class="kop-fp-era-meta"><?php echo esc_html(implode(' | ', $kop_fp_era_meta)); ?></p><?php endif; ?>
                <?php if (!empty($kop_fp_era['closed']) && function_exists('kop_ie_can') && kop_ie_can()) : ?>
                <p><button type="button" class="kop-ie-mini kop-ie-quick" data-kop-quick="<?php echo esc_attr('erarename:' . substr($kop_fp_era['edit'], 4)); ?>"
                    data-kop-quick-confirm="<?php echo esc_attr($kop_fp_era['name'] . ' was renamed ' . $page['name'] . ', not closed? Its closing becomes the rename, in the same year.'); ?>">Renamed, not closed</button></p>
                <?php endif; ?>
                <?php if ($kop_fp_era['url'] !== '') : ?><p class="kop-fp-count"><a href="<?php echo esc_url($kop_fp_era['url']); ?>">The record kept under this name</a></p><?php endif; ?>
                <?php if ($kop_fp_era_notes) : ?>
                <div class="kop-fp-era-notes"><?php echo kop_content_links_html(kop_pnotes_html(kop_pnotes_build(array_map('strval', $kop_fp_era_notes))), array($page['url'], kop_facility_page_url($page['id'])), $page['name'] . ' ' . $page['state_name']); // Escaped inside. ?></div>
                <?php endif; ?>
                <?php foreach ($kop_fp_era_kinds as $kop_fp_k => $kop_fp_kind) :
                    $kop_fp_items = $kop_fp_era[$kop_fp_k];
                    if (!$kop_fp_items) continue;
                    $kop_fp_era_parts++;
                    // The pencil edits this record's list, so it shows where this record's entries stand.
                    $kop_fp_era_edit = '';
                    if ($kop_fp_k === 'incidents' || $kop_fp_k === 'staff') {
                        $kop_fp_own = $kop_fp_k === 'staff' ? array_merge(...array_values($kop_fp_items)) : $kop_fp_items;
                        foreach ($kop_fp_own as $kop_fp_it) {
                            if ((int) ($kop_fp_it['_fid'] ?? 0) !== (int) $page['id']) continue;
                            $kop_fp_era_edit = $kop_fp_k === 'staff' ? $kop_fp_edit('staff', 'staff') : $kop_fp_edit('practices', 'critical incidents');
                            break;
                        }
                    }
                    ?>
                    <div class="kop-fp-era-part<?php echo $kop_fp_k === 'violations' ? ' kop-fp-violations' : ''; ?>" id="<?php echo esc_attr($kop_fp_era['id'] . '-' . $kop_fp_k); ?>"<?php echo $kop_fp_era_edit; ?>>
                        <h3 class="kop-fp-era-kind"><?php echo $kop_fp_icon($kop_fp_kind[0]); ?><?php echo esc_html($kop_fp_kind[1]); ?></h3>
                        <?php
                        if ($kop_fp_k === 'memorials') $kop_fp_memorial_list($kop_fp_items);
                        elseif ($kop_fp_k === 'violations') $kop_fp_violation_cards($kop_fp_items);
                        elseif ($kop_fp_k === 'lawsuits') $kop_fp_lawsuit_list($kop_fp_items);
                        elseif ($kop_fp_k === 'incidents') $kop_fp_incident_list($kop_fp_items);
                        elseif ($kop_fp_k === 'news') $kop_fp_news_list($kop_fp_items);
                        else $kop_fp_staff_lists($kop_fp_items, 'h4');
                        ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$kop_fp_era_parts && !empty($kop_fp_era['_inc_in_tl'])) : ?><p class="kop-fp-count">Its incidents are in the <a href="#timeline">timeline</a>.</p>
                <?php elseif (!$kop_fp_era_parts) : ?><p class="kop-fp-count">Nothing on record is dated to these years yet.</p><?php endif; ?>
            </section>
            <?php endforeach; ?>

            <?php if ($kop_fp_has_memorials) : ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('memorials'); ?>">
                <h2><?php echo $kop_fp_icon('candle'); ?>Deaths on record</h2>
                <?php $kop_fp_memorial_list($page['memorials']); ?>
                <p class="kop-fp-count"><a href="<?php echo esc_url($page['memorial_url']); ?>">The memorial</a></p>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_has_violations) : ?>
            <section class="kop-fp-section kop-fp-violations" id="<?php echo $kop_fp_id('violations'); ?>">
                <h2><?php echo $kop_fp_icon('alert-triangle'); ?>Serious violations</h2>
                <p class="kop-fp-count">What state inspectors found and confirmed here, in their own words. Each finding was picked out of the inspection reports and checked by our team before it was listed.</p>
                <?php $kop_fp_violation_cards($kop_fp_violations); ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_has_lawsuits) : ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('lawsuits'); ?>">
                <?php echo $kop_fp_alias('lawsuits', 'lawsuits'); ?>
                <h2><?php echo $kop_fp_icon('scale'); ?><?php echo esc_html($kop_fp_title('lawsuits', 'Lawsuits')); ?></h2>
                <?php if (isset($kop_fp_psec['lawsuits'])) $kop_fp_render_items($kop_fp_psec['lawsuits']['items']); ?>
                <?php if (!empty($page['lawsuits'])) : ?>
                <?php $kop_fp_lawsuit_list($page['lawsuits']); ?>
                <?php endif; ?>
                <p class="kop-fp-count"><a href="<?php echo esc_url($page['lawsuits_url']); ?>">Every case in the lawsuit directory</a></p>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_has_funding) : ?>
            <section class="kop-fp-section" id="funding">
                <h2><?php echo $kop_fp_icon('landmark'); ?>Federal funding</h2>
                <p class="kop-fp-count">Federal money this program received, as government records, congressional reports and news coverage show it.</p>
                <?php foreach ($page['federal_funding'] as $kop_fp_group) : ?>
                    <h3 class="kop-fp-subhead"><?php echo esc_html($kop_fp_group['label']); ?></h3>
                    <ul class="kop-fp-notes">
                        <?php foreach ($kop_fp_group['entries'] as $kop_fp_fund) : ?>
                            <li>
                                <?php if ($kop_fp_fund['years'] !== '') : ?><strong><?php echo esc_html($kop_fp_fund['years']); ?>:</strong> <?php endif; ?>
                                <?php echo esc_html($kop_fp_fund['detail']); ?>
                                <?php $kop_fp_sources(array_map(static function ($s) {
                                    return array('url' => $s['url'], 'cite' => $s['label'], 'source' => $s['label']);
                                }, $kop_fp_fund['sources']), 'span'); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_nonprofits) : ?>
            <section class="kop-fp-section" id="tax-filings">
                <h2><?php echo $kop_fp_icon('landmark'); ?>Nonprofit tax filings</h2>
                <p class="kop-fp-count">The yearly returns (IRS Form 990) of the nonprofit<?php echo count($kop_fp_nonprofits) > 1 ? 's' : ''; ?> this program operates under, from the IRS through ProPublica's Nonprofit Explorer.</p>
                <?php echo kop_npf_section_html($kop_fp_nonprofits); // Escaped inside. ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_businesses) : ?>
            <section class="kop-fp-section" id="business-filings">
                <h2><?php echo $kop_fp_icon('landmark'); ?>Business filings</h2>
                <p class="kop-fp-count">The compan<?php echo count($kop_fp_businesses) > 1 ? 'ies' : 'y'; ?> registered with the state behind this program, as the state's business register lists <?php echo count($kop_fp_businesses) > 1 ? 'them' : 'it'; ?>.</p>
                <?php echo kop_bizf_section_html($kop_fp_businesses); // Escaped inside. ?>
            </section>
            <?php endif; ?>

            <?php // Approved podcast statements linked to this program: administrators only (inc/podcast-statements.php).
            if (function_exists('kop_pod_section_html')) echo kop_pod_section_html((string) (int) $page['id']); // Escaped inside. ?>

            <?php if ($kop_fp_has_incidents) : ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('incidents'); ?>"<?php echo $kop_fp_edit('practices', 'critical incidents'); ?>>
                <h2><?php echo $kop_fp_icon('siren'); ?>Incidents on record</h2>
                <?php if ($kop_fp_inc_in_tl) : ?><p class="kop-fp-count"><?php echo $kop_fp_inc_in_tl === 1 ? 'The dated incident is' : 'The ' . (int) $kop_fp_inc_in_tl . ' dated incidents are'; ?> in the <a href="#timeline">timeline</a>. These have no date.</p><?php endif; ?>
                <?php $kop_fp_incident_list($page['incidents']); ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_has_news) :
                $kop_fp_n_all = (array) ($page['news'] ?? array());
                $kop_fp_n_media = array();
                if (isset($kop_fp_psec['news'])) {
                    // The post's own news links lead; a record article it already links is not repeated.
                    $kop_fp_n_key = static function ($u) { return strtolower(rtrim(preg_replace('#^https?://(www\.)?#i', '', (string) $u), '/')); };
                    $kop_fp_n_cards = array();
                    foreach ($kop_fp_psec['news']['items'] as $it) {
                        if ($it['type'] === 'card') $kop_fp_n_cards[] = $it['card'];
                        else $kop_fp_n_media[] = $it;
                    }
                    $kop_fp_n_seen = array();
                    foreach ($kop_fp_n_cards as $c) $kop_fp_n_seen[$kop_fp_n_key($c['url'])] = true;
                    $kop_fp_n_all = array_merge($kop_fp_n_cards, array_values(array_filter($kop_fp_n_all, static function ($n) use ($kop_fp_n_seen, $kop_fp_n_key) {
                        return !isset($kop_fp_n_seen[$kop_fp_n_key($n['url'])]);
                    })));
                }
                ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('news'); ?>">
                <?php echo $kop_fp_alias('news', 'news'); ?>
                <h2><?php echo $kop_fp_icon('newspaper'); ?><?php echo esc_html($kop_fp_title('news', 'News coverage')); ?></h2>
                <?php if ($kop_fp_n_media) $kop_fp_render_items($kop_fp_n_media); ?>
                <?php $kop_fp_news_list($kop_fp_n_all); ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_has_videos && !isset($kop_fp_psec['videos'])) :
                $kop_fp_vids = $page['videos'];
                ?>
            <section class="kop-fp-section kop-fp-videos" id="videos">
                <h2><?php echo $kop_fp_icon('tv'); ?>Videos</h2>
                <div class="kop-vc" data-kop-video-carousel>
                    <div class="kop-vc-viewport" role="group" aria-roledescription="carousel" aria-label="Videos about <?php echo esc_attr($page['name']); ?>" tabindex="0">
                        <?php foreach ($kop_fp_vids as $vi => $v) : ?>
                            <figure class="kop-vc-slide" id="kop-vc-<?php echo (int) $vi; ?>" role="group" aria-roledescription="slide" aria-label="<?php echo (int) $vi + 1; ?> of <?php echo count($kop_fp_vids); ?>">
                                <div class="kop-vc-frame" data-provider="<?php echo esc_attr($v['provider']); ?>" data-id="<?php echo esc_attr($v['id']); ?>" data-title="<?php echo esc_attr($v['title']); ?>">
                                    <button type="button" class="kop-vc-play" aria-label="Play video: <?php echo esc_attr($v['title']); ?>">
                                        <?php if ($v['thumb'] !== '') : ?><img src="<?php echo esc_url($v['thumb']); ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
                                        <span class="kop-vc-icon" aria-hidden="true"><?php echo $kop_fp_icon('tv'); ?></span>
                                    </button>
                                </div>
                                <figcaption>
                                    <span class="kop-vc-title"><?php echo esc_html($v['title']); ?></span>
                                    <a href="<?php echo esc_url($v['url']); ?>" target="_blank" rel="noopener nofollow">Watch on <?php echo $v['provider'] === 'vimeo' ? 'Vimeo' : 'YouTube'; ?></a>
                                </figcaption>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                    <?php if (count($kop_fp_vids) > 1) : ?>
                    <div class="kop-vc-controls">
                        <button type="button" class="kop-vc-btn" data-dir="-1" aria-label="Previous video">&larr; Previous</button>
                        <span class="kop-vc-count" aria-live="polite"><span data-kop-vc-now>1</span> of <?php echo count($kop_fp_vids); ?></span>
                        <button type="button" class="kop-vc-btn" data-dir="1" aria-label="Next video">Next &rarr;</button>
                    </div>
                    <?php endif; ?>
                </div>
            </section>
            <?php endif; ?>

            <?php if (isset($kop_fp_psec['videos'])) $kop_fp_profile_section($kop_fp_psec['videos'], 'kop-fp-videos'); ?>

            <?php if ($kop_fp_has_staff) : ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('staff'); ?>"<?php echo $kop_fp_edit('staff', 'staff'); ?>>
                <h2><?php echo $kop_fp_icon('users'); ?>Staff</h2>
                <?php $kop_fp_staff_lists($page['staff']); ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_has_practices) : ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('practices'); ?>"<?php echo $kop_fp_edit('practices', 'reported practices'); ?>>
                <h2>Rules and practices</h2>
                <?php foreach ($page['practices'] as $group) : ?>
                    <h3 class="kop-fp-subhead"><?php echo esc_html($group['label']); ?></h3>
                    <?php $kop_fp_list($group['items'], 'kop-fp-chips'); ?>
                <?php endforeach; ?>
                <?php if ($kop_fp_rules) : ?>
                    <p class="kop-fp-count"><?php echo esc_html(kop_pp_sources_line($kop_fp_rules)); ?></p>
                    <?php echo kop_pp_section_html($kop_fp_rules); // Escaped inside. ?>
                <?php endif; ?>
                <?php if ($kop_fp_reader_rules) echo kop_ra_rules_html($kop_fp_reader_rules); // Escaped inside. ?>
            </section>
            <?php endif; ?>


            <?php if ($kop_fp_has_inspections) :
                $insp = $page['inspections'];
                $sum = $insp['summary'];
                ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('inspections'); ?>">
                <h2><?php echo $kop_fp_icon('clipboard'); ?>Licensing and inspections</h2>
                <dl class="kop-fp-inline-facts">
                    <?php if ($sum['licensed_names'] && (count($sum['licensed_names']) > 1 || strcasecmp($sum['licensed_names'][0], $page['name']) !== 0)) : ?>
                        <div><dt>Licensed as</dt><dd><?php echo esc_html(implode('; ', $sum['licensed_names'])); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($sum['licensed_program_name'] !== '') : ?>
                        <div><dt>Program</dt><dd><?php echo esc_html($sum['licensed_program_name']); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($sum['program_category'] !== '') : ?>
                        <div><dt>License category</dt><dd><?php echo esc_html($sum['program_category']); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($sum['executive_director'] !== '') : ?>
                        <div><dt>Executive director</dt><dd><?php echo esc_html($sum['executive_director']); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($sum['bed_capacity'] !== '') : ?>
                        <div><dt>Licensed capacity</dt><dd><?php echo esc_html($sum['bed_capacity']); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($sum['license_expiration'] !== '') : ?>
                        <div><dt>License expires</dt><dd><?php echo esc_html($sum['license_expiration']); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($sum['relicense_visit_date'] !== '') : ?>
                        <div><dt>Relicensing visit</dt><dd><?php echo esc_html($sum['relicense_visit_date']); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($sum['licensing_action'] !== '') : ?>
                        <div><dt>Licensing action</dt><dd><?php echo esc_html($sum['licensing_action']); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($sum['phone'] !== '') : ?>
                        <div><dt>Phone on file</dt><dd><?php echo esc_html($sum['phone']); ?></dd></div>
                    <?php endif; ?>
                    <?php if ($sum['addresses']) : ?>
                        <div><dt><?php echo count($sum['addresses']) > 1 ? 'Licensed addresses' : 'Licensed address'; ?></dt><dd><?php echo esc_html(implode('; ', $sum['addresses'])); ?></dd></div>
                    <?php endif; ?>
                </dl>
                <?php if ($insp['total'] > 0) : ?>
                    <p class="kop-fp-count">
                        <?php echo (int) $insp['total']; ?> inspection <?php echo $insp['total'] === 1 ? 'report' : 'reports'; ?> on file<?php echo $kop_fp_has_violations ? '; the serious findings in them are listed above' : ''; ?>.
                        <?php foreach ($insp['page_urls'] as $url => $sname) : ?>
                            <a href="<?php echo esc_url($url); ?>">Search all <?php echo esc_html($sname); ?> reports</a>
                        <?php endforeach; ?>
                    </p>
                    <?php
                    $kop_fp_finding_total = 0;
                    $kop_fp_reports_with = 0;
                    $kop_fp_has_links = false;   // Utah's checklist PDFs: the list opens on them too
                    foreach ($insp['reports'] as $r) {
                        $n = count($r['findings'] ?? array());
                        $kop_fp_finding_total += $n;
                        if ($n) $kop_fp_reports_with++;
                        if (!empty($r['links'])) $kop_fp_has_links = true;
                    }
                    ?>
                    <?php
                    // Every report is listed: the newest with their findings, the older ones of a very long list in a closed fold.
                    $kop_fp_newest = array_slice($insp['reports'], 0, KOP_FACILITY_PAGES_FINDINGS_MAX);
                    $kop_fp_older = array_slice($insp['reports'], KOP_FACILITY_PAGES_FINDINGS_MAX);
                    $kop_fp_report_li = static function (array $r) {
                        ?>
                        <li>
                            <span class="kop-fp-report-date"><?php echo esc_html($r['date_label'] !== '' ? $r['date_label'] : 'Undated'); ?></span>
                            <?php if ($r['summary'] !== '') : ?>
                                <span class="kop-fp-report-summary"><?php echo esc_html($r['summary']); ?><?php if (!empty($r['clean'])) : ?> <span class="kop-fp-report-clean">No findings recorded</span><?php endif; ?></span>
                            <?php endif; ?>
                            <?php if (!empty($r['links'])) : ?>
                                <span class="kop-fp-report-links">
                                    <?php foreach ($r['links'] as $kop_fp_link) : ?>
                                        <a class="kop-fp-report-link" href="<?php echo esc_url($kop_fp_link['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($kop_fp_link['label']); ?></a>
                                    <?php endforeach; ?>
                                </span>
                            <?php elseif ($r['url'] !== '' && preg_match('#^https?://#i', $r['url'])) : ?>
                                <a class="kop-fp-report-link" href="<?php echo esc_url($r['url']); ?>" target="_blank" rel="noopener">Open report</a>
                            <?php endif; ?>
                            <?php if (!empty($r['findings'])) : ?>
                                <details class="kop-fp-findings">
                                    <summary><?php echo count($r['findings']) === 1 ? '1 finding' : count($r['findings']) . ' findings'; ?></summary>
                                    <ul>
                                        <?php foreach ($r['findings'] as $f) : ?>
                                            <li>
                                                <?php if ($f['standard'] !== '' || $f['label'] !== '') : ?>
                                                    <p class="kop-fp-finding-rule">
                                                        <?php if ($f['label'] !== '') : ?><strong><?php echo esc_html($f['label']); ?></strong><?php endif; ?>
                                                        <?php if ($f['standard'] !== '') : ?><span><?php echo esc_html(($f['label'] !== '' ? ': ' : '') . $f['standard']); ?></span><?php endif; ?>
                                                    </p>
                                                <?php endif; ?>
                                                <p class="kop-fp-finding-text"><?php echo nl2br(esc_html($f['text'])); ?></p>
                                                <?php if (!empty($f['facts'])) : ?>
                                                    <p class="kop-fp-finding-facts"><?php echo esc_html(implode(' · ', $f['facts'])); ?></p>
                                                <?php endif; ?>
                                                <?php if (!empty($f['correction'])) : ?>
                                                    <p class="kop-fp-finding-facts"><strong>Correction:</strong> <?php echo esc_html($f['correction']); ?></p>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </details>
                            <?php endif; ?>
                        </li>
                        <?php
                    };
                    ?>
                    <details class="kop-fp-more"<?php echo $kop_fp_finding_total || $kop_fp_has_links ? ' open' : ''; ?>>
                        <summary><?php echo $kop_fp_older ? 'The newest ' . count($kop_fp_newest) . ' reports' : 'Every report'; ?>, by date<?php
                            echo $kop_fp_finding_total
                                ? ': ' . (int) $kop_fp_finding_total . ' ' . ($kop_fp_finding_total === 1 ? 'finding' : 'findings') . ' in ' . (int) $kop_fp_reports_with . ' ' . ($kop_fp_reports_with === 1 ? 'report' : 'reports')
                                : '';
                        ?></summary>
                        <ol class="kop-fp-reports">
                            <?php foreach ($kop_fp_newest as $r) $kop_fp_report_li($r); ?>
                        </ol>
                    </details>
                    <?php if ($kop_fp_older) : ?>
                        <details class="kop-fp-more">
                            <summary>The <?php echo number_format(count($kop_fp_older)); ?> older <?php echo count($kop_fp_older) === 1 ? 'report' : 'reports'; ?>, by date</summary>
                            <?php if (!array_filter(array_column($kop_fp_older, 'findings'))) : ?>
                            <p class="kop-fp-count">What these reports found is not printed here<?php echo $insp['page_url'] !== '' ? ': <a href="' . esc_url($insp['page_url']) . '">search the state\'s inspection reports</a> to read them' : ''; ?>.</p>
                            <?php endif; ?>
                            <ol class="kop-fp-reports">
                                <?php foreach ($kop_fp_older as $r) $kop_fp_report_li($r); ?>
                            </ol>
                        </details>
                    <?php endif; ?>
                <?php elseif ($insp['page_url'] !== '') : ?>
                    <p class="kop-fp-count">A licensing record is on file. <a href="<?php echo esc_url($insp['page_url']); ?>">Search the state's inspection reports</a>.</p>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_has_network) : ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('network'); ?>">
                <h2><?php echo $kop_fp_icon('shuffle'); ?>Connections on the network map</h2>
                <p class="kop-fp-count">The companies, people and programs our research map ties to this program. <a href="<?php echo esc_url($page['network']['map_url']); ?>">Open it on the network map</a>.</p>
                <?php echo function_exists('kop_network_map_embed_html') ? kop_network_map_embed_html((int) $page['id']) : ''; ?>
                <?php foreach ($page['network']['groups'] as $group) : ?>
                    <h3 class="kop-fp-subhead"><?php echo esc_html($group['label']); ?></h3>
                    <ul class="kop-fp-records kop-fp-connections">
                        <?php foreach ($group['items'] as $item) : ?>
                            <li>
                                <?php if ($item['url'] !== '') : ?>
                                    <a href="<?php echo esc_url($item['url']); ?>"><?php echo esc_html($item['name']); ?></a>
                                <?php else : ?>
                                    <span><?php echo esc_html($item['name']); ?></span>
                                <?php endif; ?>
                                <?php if ($item['role'] !== '') : ?><span class="meta"><?php echo esc_html($item['role']); ?></span><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_has_docs) : ?>
            <section class="kop-fp-section kop-fp-documents" id="<?php echo $kop_fp_id('documents'); ?>">
                <?php echo $kop_fp_alias('documents', 'documents'); ?>
                <h2><?php echo esc_html($kop_fp_title('documents', 'Documents')); ?></h2>
                <?php if (isset($kop_fp_psec['documents'])) $kop_fp_render_items($kop_fp_psec['documents']['items']); ?>
                <?php if (!empty($page['documents']['html'])) : ?>
                    <?php echo $page['documents']['html']; // Shortcode output, escaped by the shortcode. ?>
                <?php endif; ?>
                <?php if ($kop_fp_has_research) : ?>
                    <h3 class="kop-fp-subhead">Research that mentions this program</h3>
                    <ul class="kop-fp-records">
                        <?php foreach ($page['research'] as $kop_fp_doc) : ?>
                            <li<?php echo function_exists('kop_ie_attr') && !empty($kop_fp_doc['id']) ? kop_ie_attr('doc:' . (int) $kop_fp_doc['id'], $kop_fp_doc['title']) : ''; ?>>
                                <a href="<?php echo esc_url($kop_fp_doc['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($kop_fp_doc['title']); ?></a>
                                <?php
                                $kop_fp_doc_meta = array_filter(array($kop_fp_doc['byline'], $kop_fp_doc['why'], isset($kop_fp_doc['pages']) && $kop_fp_doc['pages'] !== '' ? 'Named on ' . $kop_fp_doc['pages'] : ''), 'strlen');
                                if ($kop_fp_doc_meta) :
                                ?>
                                    <span class="meta"><?php echo esc_html(implode(' - ', $kop_fp_doc_meta)); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (!empty($page['research'][0]['library'])) : ?>
                        <p class="kop-fp-count"><a href="<?php echo esc_url($page['research'][0]['library']); ?>">The whole research library</a></p>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($kop_fp_has_unsilenced) : ?>
                    <?php echo kop_unsilenced_render($page['unsilenced'], $page['name']); // Escaped inside. ?>
                <?php endif; ?>
                <?php if ($kop_fp_has_survivor_sites) : ?>
                    <?php echo kop_survivor_archives_render($page['survivor_sites'], $page['name']); // Escaped inside. ?>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if (!$kop_fp_lead_first) echo $kop_fp_testimony_html; ?>

            <?php if ($kop_fp_has_wiki) : ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('wiki'); ?>">
                <h2>Wiki entries</h2>
                <ul class="kop-fp-records">
                    <?php foreach ($page['wiki'] as $w) :
                        $bits = array_filter(array($w['organization'], $w['place'], $w['years']), 'strlen');
                        ?>
                        <li>
                            <a href="<?php echo esc_url($page['wiki_url']); ?>"><?php echo esc_html($w['title']); ?></a>
                            <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <?php if ($kop_fp_has_siblings) : ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('related'); ?>">
                <?php if (!empty($page['operator']['past'])) : ?>
                <h2>Other programs of its former operator, <?php echo esc_html($page['operator']['name']); ?></h2>
                <?php else : ?>
                <h2>Other programs run by <?php echo esc_html($page['operator']['name'] !== '' ? $page['operator']['name'] : 'the same operator'); ?></h2>
                <?php endif; ?>
                <ul class="kop-fp-records kop-fp-siblings">
                    <?php foreach ($page['siblings'] as $s) :
                        $bits = array_filter(array($s['place'], ($s['status'] !== '' && $s['status'] !== 'Unknown') ? $s['status'] : ''), 'strlen');
                        ?>
                        <li>
                            <?php if ($s['url'] !== '') : ?>
                                <a href="<?php echo esc_url($s['url']); ?>"><?php echo esc_html($s['name']); ?></a>
                            <?php else : ?>
                                <span><?php echo esc_html($s['name']); ?></span>
                            <?php endif; ?>
                            <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <?php if (isset($kop_fp_psec['related'])) $kop_fp_profile_section($kop_fp_psec['related']); ?>

            <?php // "We have questions about ...": filled from the questions page when the page opens (inc/questions.php).
            if (function_exists('kop_q_box_html')) echo kop_q_box_html('facility', (int) $page['id'], $page['name']); // Escaped inside. ?>

            <?php if ($kop_fp_has_resources) : ?>
            <section class="kop-fp-section" id="<?php echo $kop_fp_id('resources'); ?>">
                <h2>Materials and links</h2>
                <?php if ($page['profile_links']) : ?>
                    <h3 class="kop-fp-subhead"<?php echo $kop_fp_edit('links', 'external links'); ?>>External links</h3>
                    <?php
                    // A program's own site is linked as an archived snapshot
                    // (inc/facility-pages.php); say so once rather than on every row.
                    $kop_fp_has_archived = false;
                    foreach ($page['profile_links'] as $l) {
                        if (!empty($l['live_url'])) { $kop_fp_has_archived = true; break; }
                    }
                    ?>
                    <?php if ($kop_fp_has_archived) : ?>
                        <p class="kop-fp-count">A program's own website is linked as an archived snapshot, so the page reads as it did when it was captured.</p>
                    <?php endif; ?>
                    <ul class="kop-fp-records">
                        <?php foreach ($page['profile_links'] as $l) : ?>
                            <li>
                                <a href="<?php echo esc_url($l['url']); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html($l['label']); ?></a>
                                <?php if (!empty($l['live_url'])) : ?>
                                    <span class="meta"><a href="<?php echo esc_url($l['go_url']); ?>" target="_blank" rel="nofollow noreferrer noopener">live site</a></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php foreach ((array) ($page['resource_links'] ?? array()) as $kop_fp_group) : ?>
                    <h3 class="kop-fp-subhead"><?php echo esc_html($kop_fp_group['label']); ?></h3>
                    <ul class="kop-fp-records"<?php echo $kop_fp_edit('links', 'these links and their titles'); ?>>
                        <?php foreach ($kop_fp_group['links'] as $l) : ?>
                            <li>
                                <a href="<?php echo esc_url($l['url']); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html($l['label']); ?></a>
                                <?php if (!empty($l['live_url'])) : ?>
                                    <span class="meta"><a href="<?php echo esc_url($l['go_url']); ?>" target="_blank" rel="nofollow noreferrer noopener">live site</a></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php foreach ((array) ($kop_fp_group['credits'] ?? array()) as $kop_fp_credit) : ?>
                        <p class="kop-fp-count">
                            <?php echo $kop_fp_credit['count'] < count($kop_fp_group['links']) ? esc_html(sprintf('%d of these from', $kop_fp_credit['count'])) : 'From'; ?>
                            <a href="<?php echo esc_url($kop_fp_credit['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($kop_fp_credit['label']); ?></a>.
                        </p>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </section>
            <?php endif; ?>

        </div>

    </div>

    <?php
    /* Where to report this one. Somebody who has just read a facility's record
     * is the likeliest person in the site to need it, so it sits at the end of
     * the record rather than behind another click. One line and a deep link
     * into that state's block, not the whole directory. Prints nothing for a
     * state the directory has not covered.
     *
     * A closed program gets different words, not no words. The agency that
     * licensed it has nothing left to act on, so saying it can would be false
     * hope; but the staff may still hold licences, and deadlines on abuse of
     * a child run from the survivor's age, not from the closing date, so the
     * link stays. The deadline note on the reporting page says the rest. */
    $kop_fp_report_url = function_exists('kop_reporting_state_url')
        ? kop_reporting_state_url($page['state_name'] ?: $page['state_code'])
        : '';
    $kop_fp_closed = $page['status'] === 'Closed';
    if ($kop_fp_report_url !== '') :
    ?>
        <aside class="kop-fp-reporting<?php echo $kop_fp_closed ? ' kop-fp-reporting--closed' : ''; ?>">
            <h2>Reporting this program</h2>
            <?php if ($kop_fp_closed) : ?>
                <p>
                    This program closed<?php echo $page['end_year'] !== '' ? ' in ' . esc_html($page['end_year']) : ''; ?>,
                    so the state agency that licensed it can no longer act against it. Other channels may still
                    be able to: the boards that license the people who worked here, law enforcement, and the
                    civil courts.
                </p>
                <p>
                    <a href="<?php echo esc_url($kop_fp_report_url); ?>">The <?php echo esc_html($page['state_name']); ?>
                    reporting channels</a> list each one and what it can do. Time limits depend on the state, the
                    kind of harm and the survivor's age, and many states have lengthened or removed them for
                    child sexual abuse, so a program closing long ago does not by itself mean it is too late.
                    Laws change, so the time limits we list were correct when we checked them but may have
                    been updated since; a lawyer can tell you where things stand now.
                </p>
            <?php else : ?>
                <p>
                    If something happened here, <a href="<?php echo esc_url($kop_fp_report_url); ?>">the
                    <?php echo esc_html($page['state_name']); ?> reporting channels</a> list who can act and
                    what each one can actually do - the board that licenses the therapist, the agency that
                    licenses the program, and the bodies with a right to investigate it.
                </p>
            <?php endif; ?>
        </aside>
    <?php endif; ?>

    <footer class="kop-fp-footer">
        <?php if ($page['updated_label'] !== '') : ?>
            <span>Record updated <time datetime="<?php echo esc_attr(date('c', strtotime($page['updated_at']) ?: time())); ?>"><?php echo esc_html($page['updated_label']); ?></time>.</span>
        <?php endif; ?>
        <?php if ($kop_fp_parts && $kop_fp_parts['updated'] !== '') : ?>
            <span>Profile <?php echo esc_html(lcfirst($kop_fp_parts['updated'])); ?>.</span>
        <?php elseif ($kop_fp_profile) : ?>
            <span>Profile updated <time datetime="<?php echo esc_attr(get_the_modified_date('c', $kop_fp_profile)); ?>"><?php echo esc_html(get_the_modified_date('', $kop_fp_profile)); ?></time>.</span>
        <?php endif; ?>
        <span>Generated from the Kids Over Profits facility database.</span>
        <a href="<?php echo esc_url($page['submit_url']); ?>" rel="nofollow">Suggest a correction</a>
        <?php $kop_fp_cx = function_exists('kop_corrections_count') ? kop_corrections_count('facility', (int) $page['id']) : 0;
        if ($kop_fp_cx) : ?>
            <a href="<?php echo esc_url(kop_corrections_record_url('facility', (int) $page['id'])); ?>"><?php echo esc_html(kop_corrections_link_label($kop_fp_cx)); ?></a>
        <?php endif; ?>
        <?php if ($kop_fp_profile) edit_post_link('Edit this profile', '<span class="kop-fp-edit">', '</span>', $kop_fp_profile->ID); ?>
    </footer>
    <?php if ($kop_fp_profile) wp_reset_postdata(); ?>

</article>
<?php
get_footer();
if (function_exists('kop_defer_folds_end')) kop_defer_folds_end($kop_defer_started);

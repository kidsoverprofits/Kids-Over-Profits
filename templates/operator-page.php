<?php
/**
 * Generated operator (parent company) page (/operator/<slug>/).
 *
 * Not a selectable page template: inc/operator-pages.php routes the request
 * here with the view model in $GLOBALS['kop_operator_page'] (built by
 * kop_operator_page_data()). Same layout and classes as the generated
 * facility page (templates/facility-page.php, css/facility-profile.css):
 * header, a facts rail, a reading column of sections.
 */

if (!defined('ABSPATH')) {
    exit;
}

$page = isset($GLOBALS['kop_operator_page']) && is_array($GLOBALS['kop_operator_page']) ? $GLOBALS['kop_operator_page'] : null;
if (!$page) {
    get_header();
    echo '<p>Company not found.</p>';
    get_footer();
    return;
}

$kop_op_sections = array();
$kop_op_history_edit = function_exists('kop_ie_attr') ? kop_ie_attr('operator:' . (int) $page['id'] . ':history', 'its history') : '';
$kop_op_has_history = !empty($page['history']) || !empty($page['timeline']) || $kop_op_history_edit !== '';
$kop_op_people = $page['people'] ?? array('leaders' => array(), 'others' => array());
$kop_op_has_people = !empty($kop_op_people['leaders']) || !empty($kop_op_people['others']);
if ($kop_op_has_history) $kop_op_sections['history'] = 'History';
// The research notes as prose with their sources (inc/profile-notes.php), after the history.
$kop_op_about = !empty($page['about']['paragraphs']) || !empty($page['about']['also']) ? (array) $page['about'] : null;
if ($kop_op_about) $kop_op_sections['about'] = 'About';
if ($page['facilities']) $kop_op_sections['programs'] = 'Programs';
if (!empty($page['related'])) $kop_op_sections['related'] = 'Related programs';
if ($kop_op_has_people) $kop_op_sections['people'] = 'People';
if ($page['parents'] || $page['subsidiaries']) $kop_op_sections['ownership'] = 'Ownership';
if ($page['news']) $kop_op_sections['news'] = 'News coverage';
if ($page['lawsuits']) $kop_op_sections['lawsuits'] = 'Lawsuits';
if ($page['memorials']) $kop_op_sections['memorials'] = 'Deaths on record';
// Nonprofit tax returns (IRS Form 990) of the organizations linked to this company (inc/nonprofit-filings.php), read at render time.
$kop_op_nonprofits = function_exists('kop_npf_for_operator') ? kop_npf_for_operator((int) $page['id']) : array();
if ($kop_op_nonprofits) $kop_op_sections['tax-filings'] = 'Tax filings';
// State business filings of the companies linked to it (inc/business-filings.php), read at render time.
$kop_op_businesses = function_exists('kop_bizf_for_operator') ? kop_bizf_for_operator((int) $page['id']) : array();
if ($kop_op_businesses) $kop_op_sections['business-filings'] = 'Business filings';
$kop_op_has_research = !empty($page['research']);
$kop_op_has_unsilenced = !empty($page['unsilenced']['groups']);
$kop_op_has_survivor_sites = !empty($page['survivor_sites']);
$kop_op_outside = function_exists('kop_outside_research_for_operator') ? kop_outside_research_for_operator($page['name']) : array();
$kop_op_has_program_docs = !empty($page['program_docs']['programs']);
$kop_op_has_docs = !empty($page['documents']['html']) || $kop_op_has_program_docs || $kop_op_has_research || $kop_op_has_unsilenced || $kop_op_has_survivor_sites;
if ($kop_op_has_docs) $kop_op_sections['documents'] = 'Documents';
if (!empty($page['resource_links'])) $kop_op_sections['materials'] = 'Materials and links';
if ($page['websites']) $kop_op_sections['links'] = 'Websites';

$kop_op_company_list = static function (array $items) {
    echo '<ul class="kop-fp-records">';
    foreach ($items as $c) {
        echo '<li>';
        if ($c['url'] !== '') {
            echo '<a href="' . esc_url($c['url']) . '">' . esc_html($c['name']) . '</a>';
        } else {
            echo '<span>' . esc_html($c['name']) . '</span>';
        }
        echo '</li>';
    }
    echo '</ul>';
};

// Closed folds go out as <template> and are drawn when opened (inc/defer-folds.php).
$kop_defer_started = function_exists('kop_defer_folds_start') ? kop_defer_folds_start() : false;
// Home > Parent companies > this page; the BreadcrumbList is the same list (inc/seo.php).
if (function_exists('kop_page_trail_set') && function_exists('kop_seo_operator_steps')) kop_page_trail_set(kop_seo_operator_steps($page));
get_header();
?>
<?php
// An admin's pencil (inc/inline-edit.php); '' for everyone else.
$kop_op_edit = function_exists('kop_ie_attr') ? kop_ie_attr('operator:' . (int) $page['id'] . ':all', 'this company') : '';
?>
<article id="operator-<?php echo (int) $page['id']; ?>" class="entry content-bg single-entry kop-facility-profile kop-facility-generated kop-operator-profile" data-kop-bug-feature="operator-page" data-kop-bug-label="Operator page: <?php echo esc_attr($page['name']); ?>">

    <header class="kop-fp-header">
        <?php echo function_exists('kop_page_trail_html') ? kop_page_trail_html($page['name']) : ''; ?>
        <p class="kop-fp-eyebrow">Parent company profile</p>
        <h1 class="entry-title kop-fp-title"<?php echo $kop_op_edit; ?>><?php echo esc_html($page['name']); ?></h1>
        <?php if ($page['current_name'] !== '') : ?>
            <p class="kop-fp-formerly">Now known as <?php echo esc_html($page['current_name']); ?></p>
        <?php endif; ?>
        <?php if (!empty($page['formerly'])) : ?>
            <p class="kop-fp-formerly">Formerly <?php echo esc_html(implode(', ', $page['formerly'])); ?></p>
        <?php endif; ?>
        <?php if ($page['aka']) : ?>
            <p class="kop-fp-formerly">Also known as <?php echo esc_html(implode(', ', $page['aka'])); ?></p>
        <?php endif; ?>
        <div class="kop-fp-badges">
            <?php if ($page['status'] !== '') : ?>
                <span class="kop-fp-status kop-fp-status--<?php echo esc_attr($page['status_class']); ?>"><?php echo esc_html($page['status']); ?></span>
            <?php endif; ?>
            <?php if ($page['facilities']) : ?>
                <span class="kop-fp-place"><?php echo esc_html(count($page['facilities']) . ' ' . (count($page['facilities']) === 1 ? 'program' : 'programs') . ($page['open_count'] ? ', ' . $page['open_count'] . ' open' : '')); ?></span>
            <?php endif; ?>
        </div>
    </header>

    <div class="kop-fp-grid">

        <aside class="kop-fp-rail" aria-label="Company facts">
            <h2>At a glance</h2>
            <dl class="kop-fp-facts"<?php echo $kop_op_edit; ?>>
                <?php foreach ($page['facts'] as $fact) : ?>
                    <div>
                        <dt><?php echo esc_html($fact['label']); ?></dt>
                        <?php if (is_array($fact['value'])) : ?>
                            <?php foreach ($fact['value'] as $v) : ?><dd><?php echo esc_html($v); ?></dd><?php endforeach; ?>
                        <?php else : ?>
                            <dd><?php echo esc_html($fact['value']); ?></dd>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if ($page['parents']) : ?>
                    <div>
                        <dt><?php echo count($page['parents']) > 1 ? 'Parent companies' : 'Parent company'; ?></dt>
                        <?php foreach ($page['parents'] as $p) : ?>
                            <dd><?php if ($p['url'] !== '') : ?><a href="<?php echo esc_url($p['url']); ?>"><?php echo esc_html($p['name']); ?></a><?php else : ?><?php echo esc_html($p['name']); ?><?php endif; ?></dd>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($page['state_count'] > 0) : ?>
                    <div><dt><?php echo $page['state_count'] === 1 ? 'State' : 'States'; ?></dt><dd><?php echo (int) $page['state_count']; ?></dd></div>
                <?php endif; ?>
                <?php if ($page['country_count'] > 0) : ?>
                    <div><dt><?php echo $page['country_count'] === 1 ? 'Country outside the US' : 'Countries outside the US'; ?></dt><dd><?php echo (int) $page['country_count']; ?></dd></div>
                <?php endif; ?>
            </dl>

            <h2>Also see</h2>
            <ul class="kop-fp-list">
                <?php if ($page['network_url'] !== '') : ?>
                    <li><a href="<?php echo esc_url($page['network_url']); ?>">On the network map</a><span class="meta">Its programs, people and owners</span></li>
                <?php endif; ?>
                <?php foreach ($kop_op_outside as $kop_op_o) : ?>
                    <li><a href="<?php echo esc_url($kop_op_o['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($kop_op_o['name']); ?></a><span class="meta">Research by <?php echo esc_html($kop_op_o['by']); ?></span></li>
                <?php endforeach; ?>
                <?php if (!empty($page['index_url'])) : ?>
                    <li><a href="<?php echo esc_url($page['index_url']); ?>">Every parent company</a><span class="meta">The companies behind the programs</span></li>
                <?php endif; ?>
            </ul>

            <h2>Know something we do not?</h2>
            <p class="kop-fp-rail-text">Corrections, documents and first-hand accounts go into the review queue and are checked before they are published.</p>
            <p class="kop-fp-rail-actions">
                <button type="button" class="kop-submit-info-btn" data-kop-submit-type="facility" data-kop-submit-name="<?php echo esc_attr($page['name']); ?>">Submit info</button>
                <a class="kop-fp-rail-link" href="<?php echo esc_url($page['submit_url']); ?>" rel="nofollow">Full submission form</a>
            </p>
        </aside>

        <div class="kop-fp-body kop-fp-generated-body">

            <p class="kop-fp-summary"><?php echo esc_html($page['summary']); ?></p>
            <?php echo function_exists('kop_outside_research_render') ? kop_outside_research_render($kop_op_outside) : ''; // Escaped inside. ?>

            <?php if (count($kop_op_sections) > 1) : ?>
            <nav class="kop-fp-jump" aria-label="On this page">
                <?php foreach ($kop_op_sections as $anchor => $label) : ?>
                    <a href="#<?php echo esc_attr($anchor); ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
            <?php endif; ?>

            <?php if ($kop_op_has_history) : ?>
            <section class="kop-fp-section kop-op-history" id="history">
                <h2>History</h2>
                <?php if (!empty($page['history'])) : ?>
                    <div class="kop-op-history-text"<?php echo $kop_op_history_edit; ?>>
                        <?php if ($page['history']['status'] === 'draft') : ?>
                            <p class="kop-op-draft"><strong>Draft.</strong> Only admins see this history. Check it against its sources, then use the pencil to correct it and set it to Published.</p>
                            <?php if (!empty($page['history']['notes'])) : ?>
                                <details class="kop-op-review-notes" open>
                                    <summary>What to check before publishing</summary>
                                    <p><?php echo esc_html($page['history']['notes']); ?></p>
                                </details>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php echo kop_content_links_html(kop_operator_history_paragraphs_html($page['history']['paragraphs'], 'o', (int) $page['id']), $page['url'], $page['name']); // Escaped inside; "> " paragraphs are pull quotes; first mentions link to our pages (inc/content-links.php). ?>
                        <?php if ($page['history']['sources']) : ?>
                            <h3 class="kop-fp-subhead">Sources</h3>
                            <ol class="kop-op-sources">
                                <?php foreach ($page['history']['sources'] as $kop_op_src) : ?>
                                    <li><?php if ($kop_op_src['url'] !== '') : ?><a href="<?php echo esc_url($kop_op_src['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($kop_op_src['label']); ?></a><?php else : ?><?php echo esc_html($kop_op_src['label']); ?><?php endif; ?></li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>
                    </div>
                <?php elseif ($kop_op_history_edit !== '') : ?>
                    <p class="kop-op-draft"<?php echo $kop_op_history_edit; ?>>No written history yet. Use the pencil to add one; it stays a draft, seen only by admins, until it is set to Published.</p>
                <?php endif; ?>
                <?php if (!empty($page['timeline']) && function_exists('kop_ptl_html') && isset($page['timeline'][0]['events'][0]['title'])) :
                    // Folded (plan 4.7 #20): the year-by-year list made up most of a long company's History. A link
                    // to one of its years (#tl-2010) opens the fold (js/defer-folds.js, or the browser itself).
                    $kop_op_tl_n = 0;
                    foreach ($page['timeline'] as $kop_op_tl_y) $kop_op_tl_n += count($kop_op_tl_y['events']);
                    $kop_op_tl_first = (int) $page['timeline'][0]['year'];
                    $kop_op_tl_last = (int) $page['timeline'][count($page['timeline']) - 1]['year'];
                    ?>
                    <h3 class="kop-fp-subhead" id="timeline">Year by year</h3>
                    <details class="kop-fp-more kop-op-timeline-fold">
                        <summary><?php echo esc_html('Show the timeline: ' . $kop_op_tl_n . ' ' . ($kop_op_tl_n === 1 ? 'event' : 'events') . ($kop_op_tl_last > $kop_op_tl_first ? ', ' . $kop_op_tl_first . ' to ' . $kop_op_tl_last : ', ' . $kop_op_tl_first)); ?></summary>
                        <?php
                        // inc/profile-timeline.php: escaped inside. A program's events count only in the years the company ran it.
                        echo kop_ptl_html($page['timeline'], array(
                            'id'    => 'tl',
                            'intro' => 'From the records: deals and takeovers, the programs it ran, and the deaths, lawsuits, inspection findings and news stories from the years it ran them. Point at an event, or tap "More about this", for the details.',
                        ));
                        ?>
                    </details>
                <?php endif; ?>
                <?php
                // Admins only: add a dated event to this company's timeline (Review inbox > Company milestones, the form open with the company filled in).
                if (function_exists('kop_ie_can') && kop_ie_can() && function_exists('kop_find_template_page_url')) :
                    $kop_op_ms_url = (string) kop_find_template_page_url('page-admin-submissions.php');
                    $kop_op_ms_url = add_query_arg(array('type' => 'company-milestones', 'tool' => 'add', 'p_company' => rawurlencode($page['name'])), $kop_op_ms_url !== '' ? $kop_op_ms_url : home_url('/admin-submissions/'));
                    ?>
                    <p class="kop-op-draft"><a href="<?php echo esc_url($kop_op_ms_url); ?>">Add a milestone to this timeline</a> (admins only): a buyout, a new owner, an investigation, a settlement, with its source.</p>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_op_about) : ?>
            <section class="kop-fp-section kop-fp-about" id="about"<?php echo $kop_op_edit; ?>>
                <h2>About <?php echo esc_html($page['name']); ?></h2>
                <?php echo kop_content_links_html(kop_pnotes_html($kop_op_about), $page['url'], $page['name']); // Escaped inside. ?>
            </section>
            <?php endif; ?>

            <?php if ($page['facilities']) : ?>
            <section class="kop-fp-section" id="programs">
                <h2>Programs it has run</h2>
                <p class="kop-fp-count"><?php echo esc_html(count($page['facilities']) . ' on record' . ($page['open_count'] ? ', open ones first' : '') . '.'); ?></p>
                <ul class="kop-fp-records kop-fp-siblings kop-op-tiles">
                    <?php foreach (($page['program_tree'] ?? $page['facilities']) as $f) :
                        // A renamed program goes by its name under this company (inc/facility-eras.php), then says what it is called now.
                        $bits = array_filter(array(!empty($f['also_names']) ? 'Also called ' . implode(', ', $f['also_names']) : '', !empty($f['now_name']) ? 'Now known as ' . $f['now_name'] : '', $f['place'], $f['years'], ($f['status'] !== '' && $f['status'] !== 'Unknown') ? $f['status'] : ''), 'strlen');
                        $kop_op_homes = $f['homes'] ?? array();
                        ?>
                        <li<?php echo function_exists('kop_ie_attr') ? kop_ie_attr('facility:' . (int) $f['id'] . ':all', $f['name']) : ''; ?>>
                            <a href="<?php echo esc_url($f['url']); ?>"><?php echo esc_html($f['name']); ?></a>
                            <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                            <?php if ($kop_op_homes) :
                                $kop_op_open_homes = count(array_filter($kop_op_homes, static function ($h) { return strcasecmp($h['status'], 'Open') === 0; }));
                                ?>
                                <details class="kop-op-homes"<?php echo count($kop_op_homes) <= 6 ? ' open' : ''; ?>>
                                    <summary><?php echo esc_html(count($kop_op_homes) . ' licensed ' . (count($kop_op_homes) === 1 ? 'home' : 'homes') . ($kop_op_open_homes ? ', ' . $kop_op_open_homes . ' open' : '')); ?></summary>
                                    <ul>
                                        <?php foreach ($kop_op_homes as $h) :
                                            $hbits = array_filter(array($h['place'], $h['years'], ($h['status'] !== '' && $h['status'] !== 'Unknown') ? $h['status'] : ''), 'strlen');
                                            ?>
                                            <li><a href="<?php echo esc_url($h['url']); ?>"><?php echo esc_html($h['home_name']); ?></a><?php if ($hbits) : ?> <span class="meta"><?php echo esc_html(implode(' | ', $hbits)); ?></span><?php endif; ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </details>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <?php if (!empty($page['related'])) : ?>
            <section class="kop-fp-section" id="related">
                <h2>Related programs</h2>
                <p class="kop-fp-count">Programs it runs or ran that are not troubled teen programs, by the category they are listed under.</p>
                <ul class="kop-fp-records kop-fp-siblings kop-op-tiles">
                    <?php foreach ($page['related'] as $r) :
                        $bits = array_filter(array($r['label'], $r['place'], ($r['status'] !== '' && $r['status'] !== 'Unknown') ? $r['status'] : '', $r['past'] ? 'Ran it in the past' : ''), 'strlen');
                        ?>
                        <li<?php echo function_exists('kop_ie_attr') ? kop_ie_attr('facility:' . (int) $r['id'] . ':all', $r['name']) : ''; ?>>
                            <a href="<?php echo esc_url($r['url']); ?>"><?php echo esc_html($r['name']); ?></a>
                            <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <?php if ($kop_op_has_people) : ?>
            <section class="kop-fp-section" id="people">
                <h2>People</h2>
                <p class="kop-fp-count">The people the network map ties to the company, with their other jobs in the industry.</p>
                <?php if ($kop_op_people['leaders']) : ?>
                    <ul class="kop-fp-staff">
                        <?php foreach ($kop_op_people['leaders'] as $person) : ?>
                            <li class="kop-fp-person<?php echo !empty($person['career']) ? ' kop-fp-person--career' : ''; ?>">
                                <div class="kop-fp-person-head">
                                <p class="kop-fp-person-name"><?php echo esc_html($person['name']); ?></p>
                                <?php if ($person['role'] !== '') : ?><p class="kop-fp-person-role"><?php echo esc_html($person['role']); ?></p><?php endif; ?>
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
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($kop_op_people['others']) : ?>
                    <details class="kop-fp-more"<?php echo count($kop_op_people['others']) <= 40 ? ' open' : ''; ?>>
                        <summary><?php echo esc_html(count($kop_op_people['others']) . (count($kop_op_people['others']) === 1 ? ' other person connected to the company' : ' other people connected to the company')); ?></summary>
                        <ul class="kop-fp-people">
                            <?php foreach ($kop_op_people['others'] as $person) : ?>
                                <li><?php echo esc_html($person['name'] . ($person['role'] !== '' ? ', ' . $person['role'] : '')); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($page['parents'] || $page['subsidiaries']) : ?>
            <section class="kop-fp-section" id="ownership"<?php echo $kop_op_edit; ?>>
                <h2>Ownership</h2>
                <?php if ($page['parents']) : ?>
                    <h3 class="kop-fp-subhead">Owned by</h3>
                    <?php $kop_op_company_list($page['parents']); ?>
                <?php endif; ?>
                <?php if ($page['subsidiaries']) : ?>
                    <h3 class="kop-fp-subhead">Companies it has owned</h3>
                    <?php $kop_op_company_list($page['subsidiaries']); ?>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($page['news']) :
                // Celebrity or Viral tag (kop_news_is_aside()): collapsed, after the rest.
                $kop_op_news_row = static function (array $n) {
                    $bits = array_filter(array($n['outlet'], $n['date_label'], $n['type']), 'strlen');
                    // One meta span, so a wrapped line doesn't start with a second span's indent.
                    $meta = implode(' | ', $bits);
                    if ($n['about'] === 'facility') $meta .= ($meta !== '' ? ' · ' : '') . 'About one of its programs';
                    // Picked as essential reporting (inc/featured-reporting.php): flagged, with the note.
                    $feat = function_exists('kop_feat_flag_html') ? kop_feat_flag_html((int) $n['id']) : '';
                    ?>
                    <li<?php echo $feat !== '' ? ' class="is-featured"' : ''; ?>>
                        <?php echo $feat; ?>
                        <?php if ($n['url'] !== '' && preg_match('#^https?://#i', $n['url'])) : ?>
                            <a<?php echo function_exists('kop_feat_attr') ? kop_feat_attr((int) $n['id']) : ''; ?> href="<?php echo esc_url($n['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($n['title']); ?></a><?php if (!empty($n['archive'])) : ?> <a class="kop-archived-link" href="<?php echo esc_url($n['archive']); ?>" target="_blank" rel="noopener noreferrer">archived copy</a><?php endif; ?>
                        <?php else : ?>
                            <span><?php echo esc_html($n['title']); ?></span>
                        <?php endif; ?>
                        <?php if ($meta !== '') : ?><span class="meta"><?php echo esc_html($meta); ?></span><?php endif; ?>
                        <?php if ($n['summary'] !== '') : ?><p class="kop-fp-record-summary"><?php echo esc_html($n['summary']); ?></p><?php endif; ?>
                    </li>
                    <?php
                };
                $kop_op_news_main = array_values(array_filter($page['news'], static function ($n) { return empty($n['aside']) && empty($n['passing']); }));
                // Articles that name its programs only in passing (inc/news-passing.php): folded, before the celebrity list.
                $kop_op_news_passing = array_values(array_filter($page['news'], static function ($n) { return empty($n['aside']) && !empty($n['passing']); }));
                if (function_exists('kop_feat_first')) $kop_op_news_main = kop_feat_first($kop_op_news_main);   // essential reporting first
                $kop_op_news_aside = array_values(array_filter($page['news'], static function ($n) { return !empty($n['aside']); }));
                ?>
            <section class="kop-fp-section" id="news">
                <h2>News coverage</h2>
                <?php if ($kop_op_news_main) :
                    // The first ten (essential reporting first), the rest folded (plan 4.7 #20).
                    $kop_op_news_later = count($kop_op_news_main) > 12 ? array_slice($kop_op_news_main, 10) : array();
                    if ($kop_op_news_later) $kop_op_news_main = array_slice($kop_op_news_main, 0, 10);
                    ?>
                <ul class="kop-fp-records">
                    <?php foreach ($kop_op_news_main as $n) $kop_op_news_row($n); ?>
                </ul>
                <?php if ($kop_op_news_later) : ?>
                <details class="kop-fp-more">
                    <summary><?php echo esc_html(count($kop_op_news_later) . ' more ' . (count($kop_op_news_later) === 1 ? 'article' : 'articles')); ?></summary>
                    <ul class="kop-fp-records">
                        <?php foreach ($kop_op_news_later as $n) $kop_op_news_row($n); ?>
                    </ul>
                </details>
                <?php endif; ?>
                <?php endif; ?>
                <?php if ($kop_op_news_passing) : ?>
                <details class="kop-fp-more kop-fp-news-aside kop-fp-news-passing">
                    <summary><?php echo esc_html(count($kop_op_news_passing) . ' ' . (count($kop_op_news_passing) === 1 ? 'article that mentions' : 'articles that mention') . ' its programs in passing'); ?></summary>
                    <ul class="kop-fp-records">
                        <?php foreach ($kop_op_news_passing as $n) $kop_op_news_row($n); ?>
                    </ul>
                </details>
                <?php endif; ?>
                <?php if ($kop_op_news_aside) : ?>
                <details class="kop-fp-more kop-fp-news-aside">
                    <summary><?php echo count($kop_op_news_aside); ?> <?php echo count($kop_op_news_aside) === 1 ? 'article' : 'articles'; ?> about celebrities and viral stories</summary>
                    <ul class="kop-fp-records">
                        <?php foreach ($kop_op_news_aside as $n) $kop_op_news_row($n); ?>
                    </ul>
                </details>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if ($page['lawsuits']) : ?>
            <section class="kop-fp-section" id="lawsuits">
                <h2>Lawsuits</h2>
                <ul class="kop-fp-records">
                    <?php foreach ($page['lawsuits'] as $l) :
                        $bits = array_filter(array($l['year'], $l['status'], $l['court'], $l['case_number']), 'strlen');
                        ?>
                        <li>
                            <a href="<?php echo esc_url($page['lawsuits_url']); ?>"><?php echo esc_html($l['case_name']); ?></a>
                            <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                            <?php if ($l['outcome'] !== '') : ?><p class="kop-fp-record-summary"><strong>Outcome:</strong> <?php echo esc_html($l['outcome']); ?></p><?php endif; ?>
                            <?php if ($l['summary'] !== '') : ?><p class="kop-fp-record-summary"><?php echo esc_html($l['summary']); ?></p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="kop-fp-count"><a href="<?php echo esc_url($page['lawsuits_url']); ?>">Every case in the lawsuit directory</a></p>
            </section>
            <?php endif; ?>

            <?php if ($kop_op_nonprofits) : ?>
            <section class="kop-fp-section" id="tax-filings">
                <h2>Nonprofit tax filings</h2>
                <p class="kop-fp-count">The yearly returns (IRS Form 990) of the nonprofit<?php echo count($kop_op_nonprofits) > 1 ? 's' : ''; ?> behind this company, from the IRS through ProPublica's Nonprofit Explorer.</p>
                <?php echo kop_npf_section_html($kop_op_nonprofits); // Escaped inside. ?>
            </section>
            <?php endif; ?>

            <?php if ($kop_op_businesses) : ?>
            <section class="kop-fp-section" id="business-filings">
                <h2>Business filings</h2>
                <p class="kop-fp-count">This company's registrations with the states, as their business registers list them.</p>
                <?php echo kop_bizf_section_html($kop_op_businesses); // Escaped inside. ?>
            </section>
            <?php endif; ?>

            <?php // Approved podcast statements linked to this company: administrators only (inc/podcast-statements.php).
            if (function_exists('kop_pod_section_html')) echo kop_pod_section_html('company:' . (int) $page['id']); // Escaped inside. ?>

            <?php if ($page['memorials']) : ?>
            <section class="kop-fp-section" id="memorials">
                <h2>Deaths on record</h2>
                <p class="kop-fp-count">Young people who died at, or after being in, one of its programs.</p>
                <ul class="kop-fp-records">
                    <?php foreach ($page['memorials'] as $m) :
                        $bits = array_filter(array($m['age'] !== '' ? 'age ' . $m['age'] : '', $m['program'], $m['date_label'], $m['cause']), 'strlen');
                        ?>
                        <li>
                            <?php if ($m['kop_url'] !== '' && preg_match('#^https?://#i', $m['kop_url'])) : ?>
                                <a href="<?php echo esc_url($m['kop_url']); ?>"><?php echo esc_html($m['name']); ?></a>
                            <?php else : ?>
                                <span><?php echo esc_html($m['name']); ?></span>
                            <?php endif; ?>
                            <?php if ($bits) : ?><span class="meta"><?php echo esc_html(implode(' | ', $bits)); ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

            <?php if ($kop_op_has_docs) : ?>
            <section class="kop-fp-section kop-fp-documents" id="documents">
                <h2>Documents</h2>
                <?php if (!empty($page['documents']['html'])) : ?>
                    <?php echo $page['documents']['html']; // FileBird shortcode output. ?>
                <?php endif; ?>
                <?php if ($kop_op_has_program_docs) :
                    $kop_op_pd_total = (int) $page['program_docs']['total'];
                    $kop_op_pd_n = count($page['program_docs']['programs']);
                    ?>
                    <h3 class="kop-fp-subhead">Filed under its programs</h3>
                    <p class="kop-fp-count"><?php echo esc_html(number_format($kop_op_pd_total) . ' ' . ($kop_op_pd_total === 1 ? 'document' : 'documents') . ' across ' . $kop_op_pd_n . ' ' . ($kop_op_pd_n === 1 ? 'program' : 'programs') . ': inspection reports, court records, clippings and more, each on its program page.'); ?></p>
                    <ul class="kop-fp-records kop-op-program-docs">
                        <?php foreach ($page['program_docs']['programs'] as $kop_op_pd) : ?>
                            <li><a href="<?php echo esc_url($kop_op_pd['url']); ?>"><?php echo esc_html($kop_op_pd['name']); ?></a><span class="meta"><?php echo esc_html(number_format($kop_op_pd['count']) . ' ' . ($kop_op_pd['count'] === 1 ? 'document' : 'documents')); ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($kop_op_has_research) : ?>
                    <h3 class="kop-fp-subhead">Research that mentions this company</h3>
                    <ul class="kop-fp-records">
                        <?php foreach ($page['research'] as $kop_op_doc) : ?>
                            <li>
                                <a href="<?php echo esc_url($kop_op_doc['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($kop_op_doc['title']); ?></a>
                                <?php $kop_op_doc_meta = array_filter(array($kop_op_doc['byline'], $kop_op_doc['why']), 'strlen'); ?>
                                <?php if ($kop_op_doc_meta) : ?>
                                    <span class="meta"><?php echo esc_html(implode(' - ', $kop_op_doc_meta)); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="kop-fp-count"><a href="<?php echo esc_url($page['research'][0]['library']); ?>">The whole research library</a></p>
                <?php endif; ?>
                <?php if ($kop_op_has_unsilenced) : ?>
                    <?php echo kop_unsilenced_render($page['unsilenced'], $page['name']); // Escaped inside. ?>
                <?php endif; ?>
                <?php if ($kop_op_has_survivor_sites) : ?>
                    <?php echo kop_survivor_archives_render($page['survivor_sites'], $page['name']); // Escaped inside. ?>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if (!empty($page['resource_links'])) : ?>
            <?php // "We have questions about ...": filled from the questions page when the page opens (inc/questions.php).
            if (function_exists('kop_q_box_html')) echo kop_q_box_html('operator', (int) $page['id'], $page['name']); // Escaped inside. ?>

            <section class="kop-fp-section" id="materials">
                <h2>Materials and links</h2>
                <?php
                $kop_op_link_row = static function (array $l) {
                    ?>
                    <li>
                        <a href="<?php echo esc_url($l['url']); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html($l['label']); ?></a>
                        <?php if (!empty($l['live_url'])) : ?>
                            <span class="meta"><a href="<?php echo esc_url($l['go_url']); ?>" target="_blank" rel="nofollow noreferrer noopener">live site</a></span>
                        <?php endif; ?>
                    </li>
                    <?php
                };
                foreach ($page['resource_links'] as $kop_op_group) :
                    // Two columns where there is room (css/facility-profile.css); a long group shows ten, the rest folded (plan 4.7 #20).
                    $kop_op_links_shown = (array) $kop_op_group['links'];
                    $kop_op_links_later = count($kop_op_links_shown) > 12 ? array_slice($kop_op_links_shown, 10) : array();
                    if ($kop_op_links_later) $kop_op_links_shown = array_slice($kop_op_links_shown, 0, 10);
                    ?>
                    <h3 class="kop-fp-subhead"><?php echo esc_html($kop_op_group['label']); ?></h3>
                    <ul class="kop-fp-records kop-op-links">
                        <?php foreach ($kop_op_links_shown as $l) $kop_op_link_row($l); ?>
                    </ul>
                    <?php if ($kop_op_links_later) : ?>
                    <details class="kop-fp-more">
                        <summary><?php echo esc_html(count($kop_op_links_later) . ' more ' . strtolower($kop_op_group['label'])); ?></summary>
                        <ul class="kop-fp-records kop-op-links">
                            <?php foreach ($kop_op_links_later as $l) $kop_op_link_row($l); ?>
                        </ul>
                    </details>
                    <?php endif; ?>
                    <?php foreach ((array) ($kop_op_group['credits'] ?? array()) as $kop_op_credit) : ?>
                        <p class="kop-fp-count">
                            <?php echo $kop_op_credit['count'] < count($kop_op_group['links']) ? esc_html(sprintf('%d of these from', $kop_op_credit['count'])) : 'From'; ?>
                            <a href="<?php echo esc_url($kop_op_credit['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($kop_op_credit['label']); ?></a>.
                        </p>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </section>
            <?php endif; ?>

            <?php if ($page['websites']) : ?>
            <section class="kop-fp-section" id="links"<?php echo $kop_op_edit; ?>>
                <h2>Websites</h2>
                <p class="kop-fp-count">A company's own website is linked as an archived snapshot, so the page reads as it did when it was captured.</p>
                <ul class="kop-fp-records">
                    <?php foreach ($page['websites'] as $l) : ?>
                        <li>
                            <a href="<?php echo esc_url($l['url']); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html($l['label'] !== '' ? $l['label'] : $l['url']); ?></a>
                            <?php if (!empty($l['live_url'])) : ?>
                                <span class="meta"><a href="<?php echo esc_url($l['go_url']); ?>" target="_blank" rel="nofollow noreferrer noopener">live site</a></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <?php endif; ?>

        </div>

    </div>

    <footer class="kop-fp-footer">
        <?php if ($page['updated_label'] !== '') : ?>
            <span>Record updated <?php echo esc_html($page['updated_label']); ?>.</span>
        <?php endif; ?>
        <span>Generated from the Kids Over Profits facility database.</span>
        <a href="<?php echo esc_url($page['submit_url']); ?>" rel="nofollow">Suggest a correction</a>
        <?php $kop_op_cx = function_exists('kop_corrections_count') ? kop_corrections_count('company', (int) $page['id']) : 0;
        if ($kop_op_cx) : ?>
            <a href="<?php echo esc_url(kop_corrections_record_url('company', (int) $page['id'])); ?>"><?php echo esc_html(kop_corrections_link_label($kop_op_cx)); ?></a>
        <?php endif; ?>
    </footer>

</article>
<?php
get_footer();
if (function_exists('kop_defer_folds_end')) kop_defer_folds_end($kop_defer_started);

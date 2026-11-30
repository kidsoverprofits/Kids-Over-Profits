<?php
/**
 * /corrections/: corrections to facility and company records, newest first
 * (inc/corrections-page.php routes here with $GLOBALS['kop_corrections_page']).
 * Styled with the site map's panel (css/site-map.css) and css/corrections.css.
 */

if (!defined('ABSPATH')) {
    exit;
}

$kop_cx = isset($GLOBALS['kop_corrections_page']) && is_array($GLOBALS['kop_corrections_page'])
    ? $GLOBALS['kop_corrections_page']
    : array('rows' => array(), 'total' => 0, 'page' => 1, 'pages' => 0, 'record' => null, 'admin' => false);
$kop_cx_record = $kop_cx['record'];
$kop_cx_name = '';
if ($kop_cx_record && !empty($kop_cx['rows'])) $kop_cx_name = (string) $kop_cx['rows'][0]['record_name'];
$kop_cx_feed = rest_url('kop/v1/corrections');
$kop_cx_tz = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');

get_header();
?>
<article class="entry content-bg single-entry kop-site-map kop-corrections" data-kop-bug-feature="corrections" data-kop-bug-label="Corrections">
    <div class="entry-content-wrap">

        <nav class="kop-sm-trail" aria-label="Breadcrumb">
            <ol>
                <li><a href="<?php echo esc_url(home_url('/')); ?>">Home</a></li>
                <?php if ($kop_cx_record) : ?>
                    <li><a href="<?php echo esc_url(kop_corrections_url()); ?>">Corrections</a></li>
                    <li aria-current="page"><?php echo esc_html($kop_cx_name !== '' ? $kop_cx_name : 'This record'); ?></li>
                <?php else : ?>
                    <li aria-current="page">Corrections</li>
                <?php endif; ?>
            </ol>
        </nav>

        <header class="entry-header kop-sm-header">
            <h1 class="entry-title"><?php echo $kop_cx_record && $kop_cx_name !== '' ? 'Corrections to ' . esc_html($kop_cx_name) : 'Corrections'; ?></h1>
            <p class="kop-sm-standfirst">Every time a fact on a program or company record is changed or taken off, it is listed here the moment the change is saved: what the record said, what it says now, how the change was made and the source it came with.</p>
            <p class="kop-cx-lede">New facts added to a record are not listed; this page is for facts that were wrong, out of date or filed in the wrong place. A change that was taken back is removed from the list. The same list is available as data: <a href="<?php echo esc_url($kop_cx_feed); ?>">corrections feed (JSON)</a> and in the <a href="<?php echo esc_url(home_url('/' . (defined('KOP_OPEN_DATA_SLUG') ? KOP_OPEN_DATA_SLUG : 'open-data') . '/')); ?>">open data</a>.</p>
        </header>

        <section class="kop-sm-section" aria-labelledby="kop-cx-list-title">
            <h2 id="kop-cx-list-title"><?php
                echo esc_html(number_format_i18n((int) $kop_cx['total']) . ' ' . ((int) $kop_cx['total'] === 1 ? 'correction' : 'corrections'));
            ?></h2>
            <?php if ($kop_cx_record) : ?>
                <p class="kop-cx-back"><a href="<?php echo esc_url(kop_corrections_url()); ?>">All corrections</a></p>
            <?php endif; ?>

            <?php if (empty($kop_cx['rows'])) : ?>
                <p class="kop-cx-empty">No corrections are listed yet.</p>
            <?php else : ?>
                <ol class="kop-cx-list">
                    <?php foreach ($kop_cx['rows'] as $row) :
                        list($kop_verb, $kop_was, $kop_now) = kop_corrections_change_words($row);
                        $kop_when = $row['date'] !== '' ? (new DateTime($row['date']))->setTimezone($kop_cx_tz) : null;
                        $kop_hidden = !empty($row['hidden']);
                        ?>
                        <li class="kop-cx-item<?php echo $kop_hidden ? ' is-hidden' : ''; ?>" id="correction-<?php echo (int) $row['id']; ?>">
                            <p class="kop-cx-head">
                                <?php if ($kop_when) : ?><time datetime="<?php echo esc_attr($row['date']); ?>"><?php echo esc_html($kop_when->format('F j, Y')); ?></time><?php endif; ?>
                                <?php if ($row['record_url'] !== '') : ?>
                                    <a class="kop-cx-record" href="<?php echo esc_url($row['record_url']); ?>"><?php echo esc_html($row['record_name']); ?></a>
                                <?php else : ?>
                                    <span class="kop-cx-record"><?php echo esc_html($row['record_name']); ?></span>
                                <?php endif; ?>
                                <?php if (!$kop_cx_record) : ?>
                                    <a class="kop-cx-all" href="<?php echo esc_url(kop_corrections_record_url($row['record_kind'], $row['record_id'])); ?>">all corrections to this record</a>
                                <?php endif; ?>
                            </p>
                            <p class="kop-cx-what"><strong><?php echo esc_html($row['field']); ?></strong>: <?php echo esc_html(strtolower($kop_verb)); ?></p>
                            <dl class="kop-cx-values">
                                <?php if ($row['change'] === 'merged') : ?>
                                    <dt>Record</dt><dd><?php echo esc_html($kop_was); ?></dd>
                                    <dt>Merged into</dt><dd><?php echo esc_html($kop_now); ?></dd>
                                <?php elseif ($row['change'] === 'moved') : ?>
                                    <dt>Was</dt><dd><?php echo esc_html($kop_was); ?></dd>
                                    <dt>Now</dt><dd><?php echo esc_html($kop_now); ?></dd>
                                <?php elseif ($row['change'] === 'removed') : ?>
                                    <dt>Removed</dt><dd><?php echo esc_html($kop_was); ?></dd>
                                <?php else : ?>
                                    <dt>Was</dt><dd><?php echo esc_html($kop_was); ?></dd>
                                    <dt>Now</dt><dd><?php echo esc_html($kop_now); ?></dd>
                                <?php endif; ?>
                            </dl>
                            <p class="kop-cx-how"><?php echo esc_html($row['how']); ?><?php if ($row['source'] !== '' || $row['source_url'] !== '') : ?>.
                                Source:
                                <?php if ($row['source_url'] !== '') : ?>
                                    <a href="<?php echo esc_url($row['source_url']); ?>" rel="nofollow noopener"><?php echo esc_html($row['source'] !== '' ? $row['source'] : (function_exists('kop_url_label') ? kop_url_label($row['source_url']) : $row['source_url'])); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html($row['source']); ?>
                                <?php endif; ?>
                            <?php endif; ?></p>
                            <?php if (!empty($kop_cx['admin'])) : ?>
                                <p class="kop-cx-admin">
                                    <button type="button" class="kop-cx-hide" data-id="<?php echo (int) $row['id']; ?>" data-hidden="<?php echo $kop_hidden ? '1' : '0'; ?>"><?php echo $kop_hidden ? 'Show to readers' : 'Hide from readers'; ?></button>
                                    <?php if ($kop_hidden) : ?><span class="kop-cx-note">Hidden: readers do not see this row.</span><?php endif; ?>
                                </p>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>

                <?php if ((int) $kop_cx['pages'] > 1) :
                    $kop_args = $kop_cx_record ? array('record' => $kop_cx_record[0] . '-' . $kop_cx_record[1]) : array(); ?>
                    <nav class="kop-cx-pager" aria-label="Older and newer corrections">
                        <?php if ((int) $kop_cx['page'] > 1) : ?>
                            <a href="<?php echo esc_url(kop_corrections_url($kop_args + array('pg' => (int) $kop_cx['page'] - 1))); ?>">Newer</a>
                        <?php endif; ?>
                        <span>Page <?php echo (int) $kop_cx['page']; ?> of <?php echo (int) $kop_cx['pages']; ?></span>
                        <?php if ((int) $kop_cx['page'] < (int) $kop_cx['pages']) : ?>
                            <a href="<?php echo esc_url(kop_corrections_url($kop_args + array('pg' => (int) $kop_cx['page'] + 1))); ?>">Older</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <section class="kop-sm-section kop-cx-report" aria-labelledby="kop-cx-report-title">
            <h2 id="kop-cx-report-title">Found something wrong?</h2>
            <p>The flag button on every page sends an error report straight to us. To send what you know about a program, use <a href="<?php echo esc_url(home_url('/tti-data-submission/')); ?>">Add or correct a program</a>. A person checks every report before a record is changed.</p>
        </section>
    </div>
</article>
<?php
get_footer();

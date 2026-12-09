<?php
/**
 * Template Name: State Reports
 * Description: Template for state inspection reports (CT, AZ, TX, etc.)
 * Template Post Type: page
 */

get_header();
?>

<div class="state-reports-content">
			<?php
			if ( have_posts() ) {
				while ( have_posts() ) {
					the_post();
					?>
					<div class="entry-content">
						<div class="state-reports-wrapper">
							<div class="facility-report-container" data-kop-bug-feature="state-reports/viewer" data-kop-bug-label="Inspection Report Viewer">
								<h1 class="state-reports-title"><?php the_title(); ?></h1>

								<?php
								// Resolve a state hub page from the report slug (e.g. "ut-reports" -> "Utah" -> "/utah/")
								$report_slug = get_post_field('post_name', get_post());
								$state_lookup = preg_replace('/-?reports?$/i', '', $report_slug);
								$state_hub_name = function_exists('kop_state_slug_to_name') ? kop_state_slug_to_name($state_lookup) : null;
								if ($state_hub_name) {
									$hub_slug = kop_state_slug($state_hub_name);
									$hub_page = get_page_by_path($hub_slug);
									if ($hub_page) {
										$hub_url = get_permalink($hub_page);
										?>
										<p class="state-hub-back-link" style="margin: 0.5em 0 1.5em; padding: 0.65em 1em; background: #f0f3fa; border-left: 4px solid #00004d; border-radius: 4px;">
											<a href="<?php echo esc_url($hub_url); ?>" style="color: #00004d; font-weight: 600; text-decoration: none;">
												← View the full <?php echo esc_html($state_hub_name); ?> state page (programs, news, lawsuits, legislation)
											</a>
										</p>
										<?php
									}
								}
								?>

								<?php the_content(); ?>

								<?php if ($report_slug === 'ca-reports') : ?>
									<?php // CCL's report API has answered 503 since October 2026; CDSS is moving reports to its new portal. ?>
									<p class="state-reports-notice">
										California's own facility search has been offline since October 2026, while the state moves its
										inspection reports to a new public portal. Until it returns, the reports on this page are our copies
										of what the state published, and no new California reports are being added.
									</p>
								<?php endif; ?>

								<?php if ($report_slug === 'va-reports') : ?>
									<?php // The DBHDS provider search's Azure gateway has answered 403 to every visitor since early December 2026; the scraper's last good DBHDS read was 2026-11-01. ?>
									<p class="state-reports-notice">
										The Department of Behavioral Health and Developmental Services' provider search has been refusing
										visitors since early December 2026, so the reports from that agency on this page were last updated
										on November 1, 2026. Department of Social Services reports are still being added.
									</p>
								<?php endif; ?>

								<div id="last-updated" class="last-updated"></div>

								<nav id="alphabet-filter" class="alphabet-filter">
									<!-- JavaScript will populate this -->
								</nav>

								<div class="controls" data-kop-bug-feature="state-reports/search" data-kop-bug-label="Report Search &amp; Filters">
									<input type="text" id="searchInput" placeholder="Search all facilities...">
									<select id="sortBy">
										<option value="">Default Order (A-Z)</option>
										<option value="name">Sort by Name</option>
										<option value="violations-only">Facilities with Violations Only</option>
										<option value="violations-desc">Most Violations First</option>
										<option value="recent-inspection">Most Recent Inspection</option>
									</select>
									<label class="new-only-toggle">
										<input type="checkbox" id="newReportsOnly"> New reports only (last 30 days)
									</label>
									<button id="clearSearch" onclick="clearSearch()" style="display: none;">Clear Search</button>
								</div>

								<div id="report-container" class="report-list">
									<?php echo kop_loading_skeleton('the inspection reports', 4); ?>
								</div>
							</div>
						</div>
					</div>
					<?php
				}
			}
			?>
</div>

<?php
get_footer();
?>


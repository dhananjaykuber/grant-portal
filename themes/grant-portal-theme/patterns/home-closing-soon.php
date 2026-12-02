<?php
/**
 * Title: Home: closing soon
 * Slug: grant-portal-theme/home-closing-soon
 * Categories: query, featured
 * Description: The three open programs with the nearest deadlines, and a link to all programs.
 *
 * The Query Loop's "gpOpenPrograms" setting (handled by the Grant Portal
 * plugin) limits it to open programs, soonest deadline first.
 *
 * @package GrantPortalTheme
 */

?>
<!-- wp:group {"align":"full","className":"home-section","style":{"spacing":{"padding":{"top":"96px","bottom":"96px"},"blockGap":"40px"}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull home-section" style="padding-top:96px;padding-bottom:96px">

	<!-- wp:group {"align":"wide","className":"home-section__head","layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"bottom"}} -->
	<div class="wp-block-group alignwide home-section__head">

		<!-- wp:group {"style":{"spacing":{"blockGap":"8px"}},"layout":{"type":"constrained","contentSize":"640px","justifyContent":"left"}} -->
		<div class="wp-block-group">
			<!-- wp:heading {"fontSize":"x-large"} -->
			<h2 class="wp-block-heading has-x-large-font-size"><?php esc_html_e( 'Closing soon', 'grant-portal-theme' ); ?></h2>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"textColor":"muted"} -->
			<p class="has-muted-color has-text-color"><?php esc_html_e( 'Open programs with the nearest deadlines. Start early: you can save your application and finish it later.', 'grant-portal-theme' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->

		<!-- wp:buttons -->
		<div class="wp-block-buttons">
			<!-- wp:button {"className":"is-style-secondary"} -->
			<div class="wp-block-button is-style-secondary"><a class="wp-block-button__link wp-element-button" href="/programs/"><?php esc_html_e( 'View all programs', 'grant-portal-theme' ); ?></a></div>
			<!-- /wp:button -->
		</div>
		<!-- /wp:buttons -->

	</div>
	<!-- /wp:group -->

	<!-- wp:query {"queryId":2,"query":{"perPage":3,"pages":1,"offset":0,"postType":"gp_program","order":"asc","orderBy":"title","inherit":false,"gpOpenPrograms":true},"align":"wide","layout":{"type":"default"}} -->
	<div class="wp-block-query alignwide">

		<!-- wp:post-template {"layout":{"type":"grid","columnCount":3,"minimumColumnWidth":"280px"},"style":{"spacing":{"blockGap":"24px"}}} -->
			<!-- wp:pattern {"slug":"grant-portal-theme/program-card"} /-->
		<!-- /wp:post-template -->

		<!-- wp:query-no-results -->
			<!-- wp:paragraph {"textColor":"muted"} -->
			<p class="has-muted-color has-text-color"><?php esc_html_e( 'No programs are open right now. New programs are added regularly, so please check back soon.', 'grant-portal-theme' ); ?></p>
			<!-- /wp:paragraph -->
		<!-- /wp:query-no-results -->

	</div>
	<!-- /wp:query -->

</div>
<!-- /wp:group -->

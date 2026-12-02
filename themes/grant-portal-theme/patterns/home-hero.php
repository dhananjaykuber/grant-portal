<?php
/**
 * Title: Home: hero
 * Slug: grant-portal-theme/home-hero
 * Categories: banner
 * Description: Headline, short introduction, the two main buttons, and live funding numbers.
 *
 * @package GrantPortalTheme
 */

?>
<!-- wp:group {"align":"full","className":"home-hero","style":{"spacing":{"padding":{"top":"96px","bottom":"80px"},"blockGap":"56px"}},"backgroundColor":"surface","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull home-hero has-surface-background-color has-background" style="padding-top:96px;padding-bottom:80px">

	<!-- wp:group {"align":"wide","style":{"spacing":{"blockGap":"24px"}},"layout":{"type":"constrained","contentSize":"760px","justifyContent":"left"}} -->
	<div class="wp-block-group alignwide">

		<!-- wp:paragraph {"textColor":"primary","fontSize":"x-small","style":{"typography":{"fontWeight":"700","letterSpacing":"0.1em","textTransform":"uppercase"}}} -->
		<p class="has-primary-color has-text-color has-x-small-font-size" style="font-weight:700;letter-spacing:0.1em;text-transform:uppercase"><?php esc_html_e( 'Grants and fellowships', 'grant-portal-theme' ); ?></p>
		<!-- /wp:paragraph -->

		<!-- wp:heading {"level":1,"fontSize":"xx-large","style":{"typography":{"lineHeight":"1.1","letterSpacing":"-0.02em"}}} -->
		<h1 class="wp-block-heading has-xx-large-font-size" style="letter-spacing:-0.02em;line-height:1.1"><?php esc_html_e( 'Funding for people building stronger communities', 'grant-portal-theme' ); ?></h1>
		<!-- /wp:heading -->

		<!-- wp:paragraph {"textColor":"muted","fontSize":"medium"} -->
		<p class="has-muted-color has-text-color has-medium-font-size"><?php esc_html_e( 'Find a grant or fellowship that fits your work, apply online in your own time, and follow your application until a decision is made.', 'grant-portal-theme' ); ?></p>
		<!-- /wp:paragraph -->

		<!-- wp:buttons {"style":{"spacing":{"margin":{"top":"8px"},"blockGap":"12px"}}} -->
		<div class="wp-block-buttons" style="margin-top:8px">
			<!-- wp:button {"className":"is-style-primary"} -->
			<div class="wp-block-button is-style-primary"><a class="wp-block-button__link wp-element-button" href="/programs/"><?php esc_html_e( 'Find funding', 'grant-portal-theme' ); ?></a></div>
			<!-- /wp:button -->

			<!-- wp:button {"className":"is-style-secondary"} -->
			<div class="wp-block-button is-style-secondary"><a class="wp-block-button__link wp-element-button" href="/register/"><?php esc_html_e( 'Create an account', 'grant-portal-theme' ); ?></a></div>
			<!-- /wp:button -->
		</div>
		<!-- /wp:buttons -->

	</div>
	<!-- /wp:group -->

	<!-- wp:grant-portal/program-stats {"align":"wide"} /-->

</div>
<!-- /wp:group -->

<?php
/**
 * Title: Home: call to action
 * Slug: grant-portal-theme/home-cta
 * Categories: call-to-action
 * Description: Closing card inviting visitors to create an account or browse programs. Logged-in users see a "Welcome back" version.
 *
 * The two text versions use the Grant Portal plugin's gp-show-logged-out /
 * gp-show-logged-in classes; the plugin also turns "Create an account"
 * into "My applications" (or "Dashboard" for staff) for logged-in users.
 *
 * @package GrantPortalTheme
 */

?>
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"0","bottom":"96px"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="padding-top:0;padding-bottom:96px">

	<!-- wp:group {"align":"wide","className":"home-cta","style":{"spacing":{"padding":{"top":"56px","bottom":"56px","left":"56px","right":"56px"},"blockGap":"24px"},"border":{"radius":"16px"}},"backgroundColor":"primary","textColor":"base","layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"center"}} -->
	<div class="wp-block-group alignwide home-cta has-base-color has-primary-background-color has-text-color has-background" style="border-radius:16px;padding-top:56px;padding-right:56px;padding-bottom:56px;padding-left:56px">

		<!-- wp:group {"className":"gp-show-logged-out","style":{"spacing":{"blockGap":"8px"}},"layout":{"type":"constrained","contentSize":"620px","justifyContent":"left"}} -->
		<div class="wp-block-group gp-show-logged-out">
			<!-- wp:heading {"textColor":"base","fontSize":"x-large"} -->
			<h2 class="wp-block-heading has-base-color has-text-color has-x-large-font-size"><?php esc_html_e( 'Ready to apply?', 'grant-portal-theme' ); ?></h2>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"style":{"color":{"text":"rgba(255,255,255,0.8)"}}} -->
			<p class="has-text-color" style="color:rgba(255,255,255,0.8)"><?php esc_html_e( 'Create a free account and start your application today. Save it as you go and submit when you are ready.', 'grant-portal-theme' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->

		<!-- wp:group {"className":"gp-show-logged-in","style":{"spacing":{"blockGap":"8px"}},"layout":{"type":"constrained","contentSize":"620px","justifyContent":"left"}} -->
		<div class="wp-block-group gp-show-logged-in">
			<!-- wp:heading {"textColor":"base","fontSize":"x-large"} -->
			<h2 class="wp-block-heading has-base-color has-text-color has-x-large-font-size"><?php esc_html_e( 'Welcome back', 'grant-portal-theme' ); ?></h2>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"style":{"color":{"text":"rgba(255,255,255,0.8)"}}} -->
			<p class="has-text-color" style="color:rgba(255,255,255,0.8)"><?php esc_html_e( 'Pick up where you left off, or find your next program before its deadline.', 'grant-portal-theme' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->

		<!-- wp:buttons {"style":{"spacing":{"blockGap":"12px"}}} -->
		<div class="wp-block-buttons">
			<!-- wp:button {"backgroundColor":"base","textColor":"primary","className":"is-style-primary home-cta__primary"} -->
			<div class="wp-block-button is-style-primary home-cta__primary"><a class="wp-block-button__link has-primary-color has-base-background-color has-text-color has-background wp-element-button" href="/register/"><?php esc_html_e( 'Create an account', 'grant-portal-theme' ); ?></a></div>
			<!-- /wp:button -->

			<!-- wp:button {"backgroundColor":"base","textColor":"primary","className":"is-style-primary home-cta__primary"} -->
			<div class="wp-block-button is-style-primary home-cta__primary"><a class="wp-block-button__link has-primary-color has-base-background-color has-text-color has-background wp-element-button" href="/programs/"><?php esc_html_e( 'Browse programs', 'grant-portal-theme' ); ?></a></div>
			<!-- /wp:button -->
		</div>
		<!-- /wp:buttons -->

	</div>
	<!-- /wp:group -->

</div>
<!-- /wp:group -->

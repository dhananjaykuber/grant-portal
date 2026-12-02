<?php
/**
 * Title: Home: how it works
 * Slug: grant-portal-theme/home-how-it-works
 * Categories: text, about
 * Description: Four numbered steps from finding a program to the decision. The header's "How it works" link jumps here (#how-it-works).
 *
 * @package GrantPortalTheme
 */

/**
 * The steps: title and text.
 *
 * @var array<int, array{0: string, 1: string}> $grant_portal_theme_steps
 */
$grant_portal_theme_steps = array(
	array(
		__( 'Find a program', 'grant-portal-theme' ),
		__( 'Browse open grants and fellowships. Each one says who can apply, how much you can ask for, and when it closes.', 'grant-portal-theme' ),
	),
	array(
		__( 'Create your account', 'grant-portal-theme' ),
		__( 'It is free, and one account works for every program you apply to.', 'grant-portal-theme' ),
	),
	array(
		__( 'Apply online', 'grant-portal-theme' ),
		__( 'Fill in the form step by step and upload your documents securely. Your draft is saved, so you can finish it any time before the deadline.', 'grant-portal-theme' ),
	),
	array(
		__( 'Hear back', 'grant-portal-theme' ),
		__( 'Our reviewers read and score every application. Follow its status on your dashboard; we email you as soon as there is a decision.', 'grant-portal-theme' ),
	),
);
?>
<!-- wp:group {"align":"full","anchor":"how-it-works","className":"home-section home-steps","style":{"spacing":{"padding":{"top":"96px","bottom":"96px"},"blockGap":"48px"}},"backgroundColor":"surface","layout":{"type":"constrained"}} -->
<div id="how-it-works" class="wp-block-group alignfull home-section home-steps has-surface-background-color has-background" style="padding-top:96px;padding-bottom:96px">

	<!-- wp:group {"align":"wide","style":{"spacing":{"blockGap":"8px"}},"layout":{"type":"constrained","contentSize":"640px","justifyContent":"left"}} -->
	<div class="wp-block-group alignwide">
		<!-- wp:heading {"fontSize":"x-large"} -->
		<h2 class="wp-block-heading has-x-large-font-size"><?php esc_html_e( 'How it works', 'grant-portal-theme' ); ?></h2>
		<!-- /wp:heading -->

		<!-- wp:paragraph {"textColor":"muted"} -->
		<p class="has-muted-color has-text-color"><?php esc_html_e( 'From finding a program to hearing our decision, everything happens online.', 'grant-portal-theme' ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->

	<!-- wp:group {"align":"wide","className":"home-steps__list","layout":{"type":"grid","minimumColumnWidth":"220px"},"style":{"spacing":{"blockGap":"32px"}}} -->
	<div class="wp-block-group alignwide home-steps__list">
		<?php foreach ( $grant_portal_theme_steps as $grant_portal_theme_index => $grant_portal_theme_step ) : ?>
		<!-- wp:group {"className":"home-steps__item","style":{"spacing":{"blockGap":"12px"}},"layout":{"type":"flex","orientation":"vertical"}} -->
		<div class="wp-block-group home-steps__item">
			<!-- wp:paragraph {"className":"home-steps__number","fontSize":"small"} -->
			<p class="home-steps__number has-small-font-size"><?php echo esc_html( sprintf( '%02d', $grant_portal_theme_index + 1 ) ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:heading {"level":3,"fontSize":"medium"} -->
			<h3 class="wp-block-heading has-medium-font-size"><?php echo esc_html( $grant_portal_theme_step[0] ); ?></h3>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"textColor":"muted","fontSize":"small"} -->
			<p class="has-muted-color has-text-color has-small-font-size"><?php echo esc_html( $grant_portal_theme_step[1] ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->
		<?php endforeach; ?>
	</div>
	<!-- /wp:group -->

</div>
<!-- /wp:group -->

<?php
/**
 * Title: Home: questions
 * Slug: grant-portal-theme/home-faq
 * Categories: text
 * Description: Common questions, each opening to show its answer.
 *
 * @package GrantPortalTheme
 */

/**
 * Questions and answers.
 *
 * @var array<int, array{0: string, 1: string}> $grant_portal_theme_questions
 */
$grant_portal_theme_questions = array(
	array(
		__( 'Who can apply?', 'grant-portal-theme' ),
		__( 'Each program sets its own rules, shown on its page under "Who can apply". Most are for registered non-profits (trusts, societies and Section 8 companies); fellowships are for individuals.', 'grant-portal-theme' ),
	),
	array(
		__( 'Does it cost anything to apply?', 'grant-portal-theme' ),
		__( 'No. Creating an account and applying are always free.', 'grant-portal-theme' ),
	),
	array(
		__( 'Can I save my application and finish it later?', 'grant-portal-theme' ),
		__( 'Yes. Your draft is saved as you go. Come back any time before the deadline, from your dashboard.', 'grant-portal-theme' ),
	),
	array(
		__( 'What documents will I need?', 'grant-portal-theme' ),
		__( 'Usually your registration certificate, 12A / 80G certificate, a detailed budget and your latest annual report, as PDF or image files. The form tells you exactly what each program needs.', 'grant-portal-theme' ),
	),
	array(
		__( 'Can I apply to more than one program?', 'grant-portal-theme' ),
		__( 'Yes, one application per program. Your dashboard shows all of them in one place.', 'grant-portal-theme' ),
	),
	array(
		__( 'When will I hear back?', 'grant-portal-theme' ),
		__( 'We review applications after the deadline and aim to decide within a few weeks. You will get an email, and the status on your dashboard changes. If we need more information, we will ask you to update your application.', 'grant-portal-theme' ),
	),
);
?>
<!-- wp:group {"align":"full","className":"home-section home-faq","style":{"spacing":{"padding":{"top":"96px","bottom":"96px"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull home-section home-faq" style="padding-top:96px;padding-bottom:96px">

	<!-- wp:columns {"align":"wide","style":{"spacing":{"blockGap":{"left":"64px","top":"32px"}}}} -->
	<div class="wp-block-columns alignwide">

		<!-- wp:column {"width":"36%","style":{"spacing":{"blockGap":"12px"}}} -->
		<div class="wp-block-column" style="flex-basis:36%">
			<!-- wp:heading {"fontSize":"x-large"} -->
			<h2 class="wp-block-heading has-x-large-font-size"><?php esc_html_e( 'Questions, answered', 'grant-portal-theme' ); ?></h2>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"textColor":"muted"} -->
			<p class="has-muted-color has-text-color"><?php esc_html_e( 'Each program page also explains who can apply and what you will need. Still unsure? Start an application: you can save it and come back later.', 'grant-portal-theme' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column {"width":"64%"} -->
		<div class="wp-block-column" style="flex-basis:64%">
			<!-- wp:group {"className":"home-faq__list","style":{"spacing":{"blockGap":"0"}},"layout":{"type":"default"}} -->
			<div class="wp-block-group home-faq__list">
				<?php foreach ( $grant_portal_theme_questions as $grant_portal_theme_question ) : ?>
				<!-- wp:details {"className":"home-faq__item"} -->
				<details class="wp-block-details home-faq__item"><summary><?php echo esc_html( $grant_portal_theme_question[0] ); ?></summary>
					<!-- wp:paragraph {"textColor":"muted"} -->
					<p class="has-muted-color has-text-color"><?php echo esc_html( $grant_portal_theme_question[1] ); ?></p>
					<!-- /wp:paragraph -->
				</details>
				<!-- /wp:details -->
				<?php endforeach; ?>
			</div>
			<!-- /wp:group -->
		</div>
		<!-- /wp:column -->

	</div>
	<!-- /wp:columns -->

</div>
<!-- /wp:group -->

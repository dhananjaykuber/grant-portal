<?php
/**
 * Applicant Dashboard block: front-end output.
 *
 * Lists the logged-in applicant's applications (newest first), each with
 * its program, status, amount, dates and a Continue / Make changes / View
 * button. Read-only, so no JavaScript is needed.
 *
 * Data comes from ApplicationService::list_for_applicant(), which only
 * ever returns the current user's own applications.
 *
 * @package GrantPortal
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Inner content (unused).
 * @var WP_Block             $block      Block instance.
 */

declare( strict_types = 1 );

use GrantPortal\PostTypes\Program;
use GrantPortal\Users\AccountLinks;
use GrantPortal\Users\Roles;

defined( 'ABSPATH' ) || exit;

$grant_portal_programs_url = (string) get_post_type_archive_link( Program::POST_TYPE );

// Normally DashboardPage sends logged-out visitors to log in first.
if ( ! is_user_logged_in() ) {
	printf(
		'<div %1$s><p class="gp-dash__empty">%2$s <a href="%3$s">%4$s</a></p></div>',
		get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		esc_html__( 'Please log in to see your applications.', 'grant-portal' ),
		esc_url( home_url( AccountLinks::LOGIN_PATH ) ),
		esc_html__( 'Log in', 'grant-portal' )
	);
	return;
}

if ( ! current_user_can( Roles::CAP_SUBMIT ) ) {
	printf(
		'<div %1$s><p class="gp-dash__empty">%2$s <a href="%3$s">%4$s</a></p></div>',
		get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		esc_html__( 'This page is for applicants. Staff review applications in the dashboard.', 'grant-portal' ),
		esc_url( admin_url() ),
		esc_html__( 'Go to the dashboard', 'grant-portal' )
	);
	return;
}

$grant_portal_user         = wp_get_current_user();
$grant_portal_applications = \GrantPortal\plugin()->applications()->list_for_applicant( $grant_portal_user->ID );
$grant_portal_first_name   = $grant_portal_user->first_name ? $grant_portal_user->first_name : $grant_portal_user->display_name;
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>

	<header class="gp-dash__header">
		<div>
			<h2 class="gp-dash__title">
				<?php
				/* translators: %s: The applicant's first name. */
				echo esc_html( sprintf( __( 'Hi, %s', 'grant-portal' ), $grant_portal_first_name ) );
				?>
			</h2>
			<p class="gp-dash__intro"><?php esc_html_e( 'Here are your applications and where each one stands.', 'grant-portal' ); ?></p>
		</div>
		<a class="gp-dash__button is-secondary" href="<?php echo esc_url( $grant_portal_programs_url ); ?>"><?php esc_html_e( 'Browse programs', 'grant-portal' ); ?></a>
	</header>

	<?php if ( ! $grant_portal_applications ) : ?>
		<div class="gp-dash__empty">
			<p><strong><?php esc_html_e( 'You have not started any applications yet.', 'grant-portal' ); ?></strong></p>
			<p><?php esc_html_e( 'Find a grant or fellowship that fits your work, then click "Apply now".', 'grant-portal' ); ?></p>
			<a class="gp-dash__button" href="<?php echo esc_url( $grant_portal_programs_url ); ?>"><?php esc_html_e( 'Find funding', 'grant-portal' ); ?></a>
		</div>
	<?php else : ?>
		<ul class="gp-dash__list">
			<?php foreach ( $grant_portal_applications as $grant_portal_app ) : ?>
				<li class="gp-dash__card">
					<div class="gp-dash__top">
						<a class="gp-dash__program" href="<?php echo esc_url( $grant_portal_app['program']['url'] ); ?>"><?php echo esc_html( $grant_portal_app['program']['title'] ); ?></a>
						<span class="gp-dash__status is-<?php echo esc_attr( str_replace( 'gp_', '', $grant_portal_app['status'] ) ); ?>"><?php echo esc_html( $grant_portal_app['status_label'] ); ?></span>
					</div>

					<h3 class="gp-dash__project">
						<?php echo esc_html( '' !== $grant_portal_app['title'] ? $grant_portal_app['title'] : __( 'Untitled application', 'grant-portal' ) ); ?>
					</h3>

					<dl class="gp-dash__facts">
						<?php if ( '' !== $grant_portal_app['requested'] ) : ?>
							<div>
								<dt><?php esc_html_e( 'Requested', 'grant-portal' ); ?></dt>
								<dd><?php echo esc_html( $grant_portal_app['requested'] ); ?></dd>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $grant_portal_app['awarded'] ) : ?>
							<div>
								<dt><?php esc_html_e( 'Awarded', 'grant-portal' ); ?></dt>
								<dd class="gp-dash__awarded"><?php echo esc_html( $grant_portal_app['awarded'] ); ?></dd>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $grant_portal_app['submitted'] ) : ?>
							<div>
								<dt><?php esc_html_e( 'Submitted', 'grant-portal' ); ?></dt>
								<dd><?php echo esc_html( $grant_portal_app['submitted'] ); ?></dd>
							</div>
						<?php else : ?>
							<div>
								<dt><?php esc_html_e( 'Last saved', 'grant-portal' ); ?></dt>
								<dd><?php echo esc_html( $grant_portal_app['updated'] ); ?></dd>
							</div>
						<?php endif; ?>

						<?php if ( null !== $grant_portal_app['deadline'] && '' === $grant_portal_app['submitted'] ) : ?>
							<div>
								<dt><?php esc_html_e( 'Deadline', 'grant-portal' ); ?></dt>
								<dd>
									<span class="gp-dash__deadline is-<?php echo esc_attr( $grant_portal_app['deadline']['state'] ); ?>" title="<?php echo esc_attr( $grant_portal_app['deadline']['date'] ); ?>"><?php echo esc_html( $grant_portal_app['deadline']['label'] ); ?></span>
								</dd>
							</div>
						<?php endif; ?>
					</dl>

					<?php if ( '' !== $grant_portal_app['feedback'] ) : ?>
						<div class="gp-dash__feedback">
							<strong><?php esc_html_e( 'Message from the review team', 'grant-portal' ); ?></strong>
							<p><?php echo nl2br( esc_html( $grant_portal_app['feedback'] ) ); ?></p>
						</div>
					<?php endif; ?>

					<?php if ( $grant_portal_app['missed'] ) : ?>
						<p class="gp-dash__note"><?php esc_html_e( 'The deadline passed before this application was submitted.', 'grant-portal' ); ?></p>
					<?php endif; ?>

					<a class="gp-dash__button<?php echo $grant_portal_app['action']['primary'] ? '' : ' is-secondary'; ?>" href="<?php echo esc_url( $grant_portal_app['action']['url'] ); ?>">
						<?php echo esc_html( $grant_portal_app['action']['label'] ); ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<p class="gp-dash__footer">
		<?php
		/* translators: %s: The applicant's email address. */
		echo esc_html( sprintf( __( 'Logged in as %s.', 'grant-portal' ), $grant_portal_user->user_email ) );
		?>
		<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'grant-portal' ); ?></a>
	</p>
</div>

<?php
/**
 * Login Form block: front-end output.
 *
 * Prints the form only. view.js sends it to the REST API in the background
 * (Rest\LoginEndpoint) and shows errors without reloading the page.
 *
 * Supports ?redirect_to=… on the page URL, e.g. a "Log in to apply" link
 * on a program: after logging in, the user goes back there.
 *
 * @package GrantPortal
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Inner content (unused).
 * @var WP_Block             $block      Block instance.
 */

declare( strict_types = 1 );

use GrantPortal\PostTypes\Program;
use GrantPortal\Rest\LoginEndpoint;
use GrantPortal\Rest\RegistrationEndpoint;

defined( 'ABSPATH' ) || exit;

// Invisible CAPTCHA: loads Google's script on this page only when keys are set.
$grant_portal_recaptcha = \GrantPortal\plugin()->recaptcha();

// Already logged in: no form, just a friendly note.
// Normally Users\GuestOnlyPages redirects before the page loads; this covers other places, e.g. previews.
if ( is_user_logged_in() ) {
	printf(
		'<div %s><p>%s</p></div>',
		get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		sprintf(
			/* translators: %s: Link to the programs page. */
			esc_html__( 'You are already logged in. %s', 'grant-portal' ),
			'<a href="' . esc_url( (string) get_post_type_archive_link( Program::POST_TYPE ) ) . '">' . esc_html__( 'Browse programs', 'grant-portal' ) . '</a>'
		)
	);
	return;
}

// Page to return to after logging in. Only pages on this site are allowed.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only, validated below.
$grant_portal_redirect_to = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '';
$grant_portal_redirect_to = $grant_portal_redirect_to ? wp_validate_redirect( $grant_portal_redirect_to, '' ) : '';

$grant_portal_fields = array(
	'email'    => array(
		'label'        => __( 'Email', 'grant-portal' ),
		'type'         => 'email',
		'autocomplete' => 'username',
	),
	'password' => array(
		'label'        => __( 'Password', 'grant-portal' ),
		'type'         => 'password',
		'autocomplete' => 'current-password',
	),
);
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>

	<noscript>
		<p class="gp-form__notice"><?php esc_html_e( 'Please turn on JavaScript in your browser to log in.', 'grant-portal' ); ?></p>
	</noscript>

	<?php // Message for the whole form, e.g. "Incorrect email or password.", filled in by view.js. ?>
	<p class="gp-form__notice" role="alert" hidden></p>

	<?php $grant_portal_recaptcha->enqueue(); ?>
	<form
		class="gp-form"
		novalidate
		data-rest-path="<?php echo esc_attr( RegistrationEndpoint::NAMESPACE . LoginEndpoint::ROUTE ); ?>"

		<?php echo $grant_portal_recaptcha->form_attribute(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Recaptcha::form_attribute(). ?>
	>
		<?php wp_nonce_field( LoginEndpoint::NONCE_ACTION, '_wpnonce', false ); ?>
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $grant_portal_redirect_to ); ?>">

		<?php
		foreach ( $grant_portal_fields as $grant_portal_name => $grant_portal_field ) :
			$grant_portal_id = 'gp-login-' . $grant_portal_name;
			?>
			<div class="gp-form__field" data-field="<?php echo esc_attr( $grant_portal_name ); ?>">
				<label class="gp-form__label" for="<?php echo esc_attr( $grant_portal_id ); ?>"><?php echo esc_html( $grant_portal_field['label'] ); ?></label>

				<input
					class="gp-form__input"
					id="<?php echo esc_attr( $grant_portal_id ); ?>"
					name="<?php echo esc_attr( $grant_portal_name ); ?>"
					type="<?php echo esc_attr( $grant_portal_field['type'] ); ?>"
					autocomplete="<?php echo esc_attr( $grant_portal_field['autocomplete'] ); ?>"
					required
				>

				<?php // Error slot, filled in by view.js. ?>
				<p class="gp-form__error" id="<?php echo esc_attr( $grant_portal_id ); ?>-error" hidden></p>
			</div>
		<?php endforeach; ?>

		<div class="gp-form__row">
			<label class="gp-form__check">
				<input type="checkbox" name="remember" value="1">
				<?php esc_html_e( 'Remember me', 'grant-portal' ); ?>
			</label>

			<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Forgot password?', 'grant-portal' ); ?></a>
		</div>

		<button class="gp-form__submit wp-element-button" type="submit"><?php esc_html_e( 'Log in', 'grant-portal' ); ?></button>
		<?php echo $grant_portal_recaptcha->form_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Recaptcha::form_markup(). ?>
	</form>
</div>

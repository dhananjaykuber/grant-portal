<?php
/**
 * Reset Password Form block: front-end output.
 *
 * Opened from the link in the reset email: /reset-password/?key=…&login=…
 * - Link still valid: a "New password" field. view.js sends it to
 *   Rest\PasswordEndpoint, which sets it, logs the user in and says where to go.
 * - Link expired or used: says so, with a link to ask for a new one.
 *
 * @package GrantPortal
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types = 1 );

use GrantPortal\Rest\PasswordEndpoint;
use GrantPortal\Rest\RegistrationEndpoint;
use GrantPortal\Users\PasswordReset;
use GrantPortal\Users\Registration;

defined( 'ABSPATH' ) || exit;

// Normally Users\GuestOnlyPages redirects logged-in users before the page loads.
if ( is_user_logged_in() ) {
	printf(
		'<div %s><p>%s</p></div>',
		get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		esc_html__( 'You are already logged in.', 'grant-portal' )
	);
	return;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The key itself is the secret (checked below); login is cleaned by sanitize_user(), key keeps only letters and digits.
$grant_portal_login = isset( $_GET['login'] ) ? sanitize_user( rawurldecode( wp_unslash( (string) $_GET['login'] ) ) ) : '';
$grant_portal_key   = isset( $_GET['key'] ) ? preg_replace( '/[^a-zA-Z0-9]/', '', wp_unslash( (string) $_GET['key'] ) ) : '';
// phpcs:enable

$grant_portal_user = ( new PasswordReset() )->user_for( $grant_portal_login, (string) $grant_portal_key );

// Expired, already used, or no link at all.
if ( is_wp_error( $grant_portal_user ) ) {
	printf(
		'<div %1$s><p class="gp-form__notice">%2$s</p><p><a class="gp-form__submit wp-element-button" href="%3$s">%4$s</a></p></div>',
		get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		esc_html( $grant_portal_user->get_error_message() ),
		esc_url( home_url( PasswordReset::FORGOT_PATH ) ),
		esc_html__( 'Send a new link', 'grant-portal' )
	);
	return;
}
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>

	<noscript>
		<p class="gp-form__notice"><?php esc_html_e( 'Please turn on JavaScript in your browser to choose a new password.', 'grant-portal' ); ?></p>
	</noscript>

	<?php // Message for the whole form, filled in by view.js. ?>
	<p class="gp-form__notice" role="alert" hidden></p>

	<form
		class="gp-form"
		novalidate
		data-rest-path="<?php echo esc_attr( RegistrationEndpoint::NAMESPACE . PasswordEndpoint::RESET_ROUTE ); ?>"
		data-min-password="<?php echo esc_attr( (string) Registration::MIN_PASSWORD_LENGTH ); ?>"
	>
		<?php wp_nonce_field( PasswordEndpoint::NONCE_ACTION, '_wpnonce', false ); ?>
		<input type="hidden" name="login" value="<?php echo esc_attr( $grant_portal_login ); ?>">
		<input type="hidden" name="key" value="<?php echo esc_attr( (string) $grant_portal_key ); ?>">

		<?php // Lets password managers save the new password for the right account. ?>
		<input type="email" name="username" value="<?php echo esc_attr( $grant_portal_user->user_email ); ?>" autocomplete="username" hidden>

		<div class="gp-form__field" data-field="password">
			<label class="gp-form__label" for="gp-reset-password"><?php esc_html_e( 'New password', 'grant-portal' ); ?></label>
			<input class="gp-form__input" id="gp-reset-password" name="password" type="password" autocomplete="new-password" required>
			<p class="gp-form__help" id="gp-reset-password-help">
				<?php
				printf(
					/* translators: %d: Minimum number of characters. */
					esc_html__( 'At least %d characters.', 'grant-portal' ),
					(int) Registration::MIN_PASSWORD_LENGTH
				);
				?>
			</p>
			<p class="gp-form__error" id="gp-reset-password-error" hidden></p>
		</div>

		<button class="gp-form__submit wp-element-button" type="submit"><?php esc_html_e( 'Save new password', 'grant-portal' ); ?></button>
	</form>

</div>

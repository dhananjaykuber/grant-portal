<?php
/**
 * Forgot Password Form block: front-end output.
 *
 * One field (email). view.js sends it to Rest\PasswordEndpoint in the
 * background and then shows the "check your email" message in place of
 * the form. The message is the same whether or not the account exists.
 *
 * @package GrantPortal
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types = 1 );

use GrantPortal\Rest\PasswordEndpoint;
use GrantPortal\Rest\RegistrationEndpoint;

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

$grant_portal_recaptcha = \GrantPortal\plugin()->recaptcha();
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>

	<noscript>
		<p class="gp-form__notice"><?php esc_html_e( 'Please turn on JavaScript in your browser to reset your password.', 'grant-portal' ); ?></p>
	</noscript>

	<?php // Message for the whole form, filled in by view.js. ?>
	<p class="gp-form__notice" role="alert" hidden></p>

	<?php // "Check your email", shown instead of the form once sent. ?>
	<div class="gp-form__success" role="status" tabindex="-1" hidden>
		<p class="gp-form__success-title"><?php esc_html_e( 'Check your email', 'grant-portal' ); ?></p>
		<p class="gp-form__success-text"></p>
	</div>

	<?php $grant_portal_recaptcha->enqueue(); ?>
	<form
		class="gp-form"
		novalidate
		data-rest-path="<?php echo esc_attr( RegistrationEndpoint::NAMESPACE . PasswordEndpoint::FORGOT_ROUTE ); ?>"
		<?php echo $grant_portal_recaptcha->form_attribute(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Recaptcha::form_attribute(). ?>
	>
		<?php wp_nonce_field( PasswordEndpoint::NONCE_ACTION, '_wpnonce', false ); ?>

		<div class="gp-form__field" data-field="email">
			<label class="gp-form__label" for="gp-forgot-email"><?php esc_html_e( 'Email', 'grant-portal' ); ?></label>
			<input class="gp-form__input" id="gp-forgot-email" name="email" type="email" autocomplete="email" required>
			<p class="gp-form__help" id="gp-forgot-email-help"><?php esc_html_e( 'The email address you used to create your account.', 'grant-portal' ); ?></p>
			<p class="gp-form__error" id="gp-forgot-email-error" hidden></p>
		</div>

		<button class="gp-form__submit wp-element-button" type="submit"><?php esc_html_e( 'Send reset link', 'grant-portal' ); ?></button>
		<?php echo $grant_portal_recaptcha->form_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Recaptcha::form_markup(). ?>
	</form>

</div>

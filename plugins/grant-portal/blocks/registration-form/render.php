<?php
/**
 * Registration Form block: front-end output.
 *
 * Prints the form only. view.js sends it to the REST API in the background
 * (Rest\RegistrationEndpoint) and shows errors without reloading the page.
 * Each field has an empty error slot that view.js fills in.
 *
 * @package GrantPortal
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Inner content (unused).
 * @var WP_Block             $block      Block instance.
 */

declare( strict_types = 1 );

use GrantPortal\PostTypes\Program;
use GrantPortal\Rest\RegistrationEndpoint;
use GrantPortal\Users\Registration;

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

$grant_portal_fields = array(
	'first_name'   => array(
		'label'        => __( 'First name', 'grant-portal' ),
		'type'         => 'text',
		'autocomplete' => 'given-name',
		'half'         => true,
	),
	'last_name'    => array(
		'label'        => __( 'Last name', 'grant-portal' ),
		'type'         => 'text',
		'autocomplete' => 'family-name',
		'half'         => true,
	),
	'organisation' => array(
		'label'        => __( 'Organisation', 'grant-portal' ),
		'type'         => 'text',
		'autocomplete' => 'organization',
		'help'         => __( 'The non-profit, foundation or institution you are applying for.', 'grant-portal' ),
	),
	'email'        => array(
		'label'        => __( 'Email', 'grant-portal' ),
		'type'         => 'email',
		'autocomplete' => 'email',
		'help'         => __( 'You will use this to log in.', 'grant-portal' ),
	),
	'password'     => array(
		'label'        => __( 'Password', 'grant-portal' ),
		'type'         => 'password',
		'autocomplete' => 'new-password',
		'help'         => sprintf(
			/* translators: %d: Minimum number of characters. */
			__( 'At least %d characters.', 'grant-portal' ),
			Registration::MIN_PASSWORD_LENGTH
		),
	),
);
?>
<div <?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>

	<noscript>
		<p class="gp-form__notice"><?php esc_html_e( 'Please turn on JavaScript in your browser to create an account.', 'grant-portal' ); ?></p>
	</noscript>

	<?php // Message for the whole form, filled in by view.js. role="alert" makes screen readers read it out. ?>
	<p class="gp-form__notice" role="alert" hidden></p>

	<?php $grant_portal_recaptcha->enqueue(); ?>
	<form
		class="gp-form"
		novalidate
		data-rest-path="<?php echo esc_attr( RegistrationEndpoint::NAMESPACE . RegistrationEndpoint::ROUTE ); ?>"
		data-min-password="<?php echo esc_attr( (string) Registration::MIN_PASSWORD_LENGTH ); ?>"

		<?php echo $grant_portal_recaptcha->form_attribute(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Recaptcha::form_attribute(). ?>
	>
		<?php wp_nonce_field( RegistrationEndpoint::NONCE_ACTION, '_wpnonce', false ); ?>

		<?php
		foreach ( $grant_portal_fields as $grant_portal_name => $grant_portal_field ) :
			$grant_portal_id   = 'gp-register-' . str_replace( '_', '-', $grant_portal_name );
			$grant_portal_help = $grant_portal_field['help'] ?? '';
			?>
			<div class="gp-form__field<?php echo ! empty( $grant_portal_field['half'] ) ? ' gp-form__field--half' : ''; ?>" data-field="<?php echo esc_attr( $grant_portal_name ); ?>">
				<label class="gp-form__label" for="<?php echo esc_attr( $grant_portal_id ); ?>"><?php echo esc_html( $grant_portal_field['label'] ); ?></label>

				<input
					class="gp-form__input"
					id="<?php echo esc_attr( $grant_portal_id ); ?>"
					name="<?php echo esc_attr( $grant_portal_name ); ?>"
					type="<?php echo esc_attr( $grant_portal_field['type'] ); ?>"
					autocomplete="<?php echo esc_attr( $grant_portal_field['autocomplete'] ); ?>"
					required
					<?php if ( $grant_portal_help ) : ?>
						aria-describedby="<?php echo esc_attr( $grant_portal_id ); ?>-help"
					<?php endif; ?>
				>

				<?php if ( $grant_portal_help ) : ?>
					<p class="gp-form__help" id="<?php echo esc_attr( $grant_portal_id ); ?>-help"><?php echo esc_html( $grant_portal_help ); ?></p>
				<?php endif; ?>

				<?php // Error slot, filled in by view.js. ?>
				<p class="gp-form__error" id="<?php echo esc_attr( $grant_portal_id ); ?>-error" hidden></p>
			</div>
		<?php endforeach; ?>

		<?php // Spam trap: hidden from people, often filled in by bots. ?>
		<div class="gp-form__trap" aria-hidden="true">
			<label for="gp-register-website"><?php esc_html_e( 'Leave this empty', 'grant-portal' ); ?></label>
			<input id="gp-register-website" type="text" name="<?php echo esc_attr( RegistrationEndpoint::HONEYPOT_FIELD ); ?>" tabindex="-1" autocomplete="off">
		</div>

		<button class="gp-form__submit wp-element-button" type="submit"><?php esc_html_e( 'Create account', 'grant-portal' ); ?></button>
		<?php echo $grant_portal_recaptcha->form_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Recaptcha::form_markup(). ?>
	</form>
</div>

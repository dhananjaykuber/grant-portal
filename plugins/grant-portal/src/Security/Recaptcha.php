<?php
/**
 * Google reCAPTCHA v2 Invisible.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Security;

use WP_Error;

/**
 * Checks that registrations and logins come from people, not bots, with
 * Google reCAPTCHA v2 Invisible: usually nobody sees anything; a picture
 * puzzle appears only when Google is unsure.
 *
 * Keys go in wp-config.php (never in the database, so they are not in
 * exports or backups):
 *
 *     define( 'GRANT_PORTAL_RECAPTCHA_SITE_KEY', '…' );
 *     define( 'GRANT_PORTAL_RECAPTCHA_SECRET_KEY', '…' );
 *
 * Without both keys the check is off (e.g. on a local site), and the
 * forms work as before.
 *
 * How it fits together:
 * - The form blocks call enqueue() and print the widget container and
 *   Google's notice (render.php).
 * - The browser asks Google for a token before sending the form, and
 *   sends it as "captcha" (blocks/_shared/form.js).
 * - The endpoints call verify() before doing anything else, so posting
 *   straight to the REST API without a valid token does not work.
 */
final class Recaptcha {

	/**
	 * Google's script handle.
	 *
	 * @var string
	 */
	public const SCRIPT = 'grant-portal-recaptcha';

	/**
	 * The request field that carries the token.
	 *
	 * @var string
	 */
	public const FIELD = 'captcha';

	/**
	 * Google's verification address.
	 *
	 * @var string
	 */
	private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

	/**
	 * Public site key ('' when not set).
	 *
	 * @var string
	 */
	private readonly string $site_key;

	/**
	 * Secret key ('' when not set).
	 *
	 * @var string
	 */
	private readonly string $secret_key;

	/**
	 * Constructor. Reads the keys from wp-config.php constants.
	 */
	public function __construct() {
		/**
		 * Filters the reCAPTCHA keys (e.g. to load them from elsewhere).
		 *
		 * @param array{site: string, secret: string} $keys Keys from wp-config.php.
		 */
		$keys = (array) apply_filters(
			'grant_portal_recaptcha_keys',
			array(
				'site'   => defined( 'GRANT_PORTAL_RECAPTCHA_SITE_KEY' ) ? (string) GRANT_PORTAL_RECAPTCHA_SITE_KEY : '',
				'secret' => defined( 'GRANT_PORTAL_RECAPTCHA_SECRET_KEY' ) ? (string) GRANT_PORTAL_RECAPTCHA_SECRET_KEY : '',
			)
		);

		$this->site_key   = trim( (string) ( $keys['site'] ?? '' ) );
		$this->secret_key = trim( (string) ( $keys['secret'] ?? '' ) );
	}

	/**
	 * Registers Google's script (loaded only by the pages that need it).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_script' ) );
	}

	/**
	 * Registers Google's script, in the visitor's language.
	 *
	 * @return void
	 */
	public function register_script(): void {
		wp_register_script(
			self::SCRIPT,
			add_query_arg(
				array(
					'render' => 'explicit',
					'hl'     => substr( determine_locale(), 0, 2 ),
				),
				'https://www.google.com/recaptcha/api.js'
			),
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's own URL; a version would be ignored.
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Whether the check is on (both keys set).
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return '' !== $this->site_key && '' !== $this->secret_key;
	}

	/**
	 * The public site key, for the form.
	 *
	 * @return string
	 */
	public function site_key(): string {
		return $this->site_key;
	}

	/**
	 * Loads Google's script on the current page (when the check is on).
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( $this->is_enabled() ) {
			wp_enqueue_script( self::SCRIPT );
		}
	}

	/**
	 * What a form needs when the check is on: the site key (as a form
	 * attribute), the widget's container, and Google's required notice.
	 * Prints nothing when the check is off.
	 *
	 * @return string Attribute for the <form> tag, e.g. ' data-recaptcha="…"'.
	 */
	public function form_attribute(): string {
		return $this->is_enabled() ? sprintf( ' data-recaptcha="%s"', esc_attr( $this->site_key ) ) : '';
	}

	/**
	 * The widget's (hidden) container and Google's notice, for after the
	 * submit button. Google requires the notice when its badge is hidden.
	 *
	 * @return string HTML.
	 */
	public function form_markup(): string {
		if ( ! $this->is_enabled() ) {
			return '';
		}

		return '<div class="gp-form__captcha" aria-hidden="true"></div>'
			. '<p class="gp-form__captcha-note">'
			. sprintf(
				/* translators: 1: "Privacy Policy" link, 2: "Terms of Service" link. */
				esc_html__( 'This site is protected by reCAPTCHA and the Google %1$s and %2$s apply.', 'grant-portal' ),
				'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'grant-portal' ) . '</a>',
				'<a href="https://policies.google.com/terms" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms of Service', 'grant-portal' ) . '</a>'
			)
			. '</p>';
	}

	/**
	 * Asks Google whether the token is valid. Always true when the check is off.
	 *
	 * If Google cannot be reached, the request is refused (and can be
	 * tried again): letting it through would let bots in during an outage.
	 *
	 * @param string $token Token from the form.
	 * @return true|WP_Error
	 */
	public function verify( string $token ): bool|WP_Error {
		if ( ! $this->is_enabled() ) {
			return true;
		}

		$token = trim( $token );

		if ( '' === $token || strlen( $token ) > 4000 ) {
			return $this->failed();
		}

		$response = wp_remote_post(
			self::VERIFY_URL,
			array(
				'timeout' => 5,
				'body'    => array(
					'secret'   => $this->secret_key,
					'response' => $token,
					'remoteip' => $this->visitor_ip(),
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error(
				'grant_portal_captcha_unavailable',
				__( 'We could not run the security check just now. Please try again in a moment.', 'grant-portal' ),
				array( 'status' => 503 )
			);
		}

		$result = json_decode( wp_remote_retrieve_body( $response ), true );

		return is_array( $result ) && true === ( $result['success'] ?? false ) ? true : $this->failed();
	}

	/**
	 * The "not confirmed" error.
	 *
	 * @return WP_Error
	 */
	private function failed(): WP_Error {
		return new WP_Error(
			'grant_portal_captcha',
			__( 'We could not confirm that you are not a robot. Please try again.', 'grant-portal' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * The visitor's IP address, for Google ('' if unknown).
	 *
	 * @return string
	 */
	private function visitor_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}

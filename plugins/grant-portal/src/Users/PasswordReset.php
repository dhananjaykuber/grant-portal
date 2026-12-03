<?php
/**
 * Forgotten passwords.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

use WP_Error;
use WP_User;

/**
 * "Forgot password?" on the site's own pages, instead of wp-login.php:
 *
 * 1. /forgot-password/: the visitor enters their email. If an account
 *    exists, we email a link; the page always says the same thing, so it
 *    never reveals who has an account.
 * 2. /reset-password/?key=…&login=…: the link from the email. They choose
 *    a new password, are logged in, and go to their dashboard.
 *
 * The secret keys are WordPress's own (get_password_reset_key(),
 * check_password_reset_key(), reset_password()): stored hashed, valid for
 * 24 hours, and used once. This class adds the pages' rules, our own
 * emails, and a limit of a few emails per address per hour.
 */
final class PasswordReset {

	/**
	 * Page where the visitor asks for a link.
	 *
	 * @var string
	 */
	public const FORGOT_PATH = '/forgot-password/';

	/**
	 * Page the emailed link opens.
	 *
	 * @var string
	 */
	public const RESET_PATH = '/reset-password/';

	/**
	 * Reset emails allowed per address per hour (more are silently skipped).
	 *
	 * @var int
	 */
	private const MAX_EMAILS_PER_HOUR = 3;

	/**
	 * Hooks into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		// "Forgot password?" links everywhere point to our page.
		add_filter( 'lostpassword_url', array( $this, 'forgot_url' ) );
	}

	/**
	 * Our "Forgot password?" page.
	 *
	 * @return string
	 */
	public function forgot_url(): string {
		return home_url( self::FORGOT_PATH );
	}

	/**
	 * Sends a reset link if the email belongs to an account. Says nothing
	 * either way (only a badly formed email is an error), so the page
	 * cannot be used to find out who has an account.
	 *
	 * @param string $email Email address entered.
	 * @return WP_Error|null Error for the email field, or null.
	 */
	public function request( string $email ): ?WP_Error {
		$email = sanitize_email( trim( $email ) );

		if ( ! is_email( $email ) ) {
			return new WP_Error( 'email', __( 'Please enter a valid email address.', 'grant-portal' ) );
		}

		$user = get_user_by( 'email', $email );

		if ( ! $user instanceof WP_User || ! $this->may_send( $user ) ) {
			return null;
		}

		$key = get_password_reset_key( $user );

		if ( ! is_wp_error( $key ) ) {
			$this->send_link( $user, $key );
		}

		return null;
	}

	/**
	 * The account a reset link belongs to, if the link is still valid.
	 *
	 * @param string $login User login from the link.
	 * @param string $key   Secret key from the link.
	 * @return WP_User|WP_Error
	 */
	public function user_for( string $login, string $key ): WP_User|WP_Error {
		$user = '' !== $login && '' !== $key ? check_password_reset_key( $key, $login ) : null;

		if ( ! $user instanceof WP_User ) {
			return new WP_Error(
				'link',
				__( 'This link has expired or has already been used. Please ask for a new one.', 'grant-portal' )
			);
		}

		return $user;
	}

	/**
	 * Sets the new password, if the link is valid and the password is long enough.
	 *
	 * @param string $login    User login from the link.
	 * @param string $key      Secret key from the link.
	 * @param string $password New password.
	 * @return WP_User|WP_Error Error code "link" (bad link) or "password" (field error).
	 */
	public function reset( string $login, string $key, string $password ): WP_User|WP_Error {
		$user = $this->user_for( $login, $key );

		if ( is_wp_error( $user ) ) {
			return $user;
		}

		if ( strlen( $password ) < Registration::MIN_PASSWORD_LENGTH ) {
			return new WP_Error(
				'password',
				sprintf(
					/* translators: %d: Minimum number of characters. */
					__( 'Your password must be at least %d characters long.', 'grant-portal' ),
					Registration::MIN_PASSWORD_LENGTH
				)
			);
		}

		// WordPress would email the site admin about every reset; the account
		// owner gets our confirmation instead.
		remove_action( 'after_password_reset', 'wp_password_change_notification' );

		reset_password( $user, $password );
		$this->send_changed( $user );

		return $user;
	}

	/**
	 * Whether another email may go to this account now (counts this one).
	 *
	 * @param WP_User $user Account.
	 * @return bool
	 */
	private function may_send( WP_User $user ): bool {
		$cache = 'gp_reset_emails_' . $user->ID;
		$sent  = (int) get_transient( $cache );

		if ( $sent >= self::MAX_EMAILS_PER_HOUR ) {
			return false;
		}

		set_transient( $cache, $sent + 1, HOUR_IN_SECONDS );

		return true;
	}

	/**
	 * Emails the reset link.
	 *
	 * @param WP_User $user Account.
	 * @param string  $key  Secret key.
	 * @return void
	 */
	private function send_link( WP_User $user, string $key ): void {
		$link  = add_query_arg(
			array(
				'key'   => $key,
				'login' => rawurlencode( $user->user_login ),
			),
			home_url( self::RESET_PATH )
		);
		$hours = (int) round( (int) apply_filters( 'password_reset_expiration', DAY_IN_SECONDS ) / HOUR_IN_SECONDS ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter.

		$this->mail(
			$user,
			__( 'Reset your password', 'grant-portal' ),
			array(
				__( 'Someone asked to reset the password for your account. If it was you, choose a new password here:', 'grant-portal' ),
				'',
				$link,
				'',
				sprintf(
					/* translators: %d: Number of hours the link works. */
					_n( 'The link works once, for %d hour.', 'The link works once, for %d hours.', $hours, 'grant-portal' ),
					$hours
				),
				__( 'If you did not ask for this, you can ignore this email: your password stays the same.', 'grant-portal' ),
			)
		);
	}

	/**
	 * Confirms the change, so the owner knows if it was not them.
	 *
	 * @param WP_User $user Account.
	 * @return void
	 */
	private function send_changed( WP_User $user ): void {
		$this->mail(
			$user,
			__( 'Your password was changed', 'grant-portal' ),
			array(
				__( 'The password for your account was just changed.', 'grant-portal' ),
				'',
				/* translators: %s: Link to the "Forgot password?" page. */
				sprintf( __( 'If this was not you, reset your password straight away: %s', 'grant-portal' ), $this->forgot_url() ),
			)
		);
	}

	/**
	 * Sends a plain-text email with greeting and sign-off.
	 *
	 * @param WP_User  $user    Recipient.
	 * @param string   $subject Subject (site name is added).
	 * @param string[] $lines   Body lines.
	 * @return void
	 */
	private function mail( WP_User $user, string $subject, array $lines ): void {
		$site = html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );

		$body = array_merge(
			/* translators: %s: Person's name. */
			array( sprintf( __( 'Hello %s,', 'grant-portal' ), $user->display_name ), '' ),
			$lines,
			/* translators: %s: Site name. */
			array( '', sprintf( __( '— The %s team', 'grant-portal' ), $site ) )
		);

		wp_mail( $user->user_email, '[' . $site . '] ' . $subject, implode( "\n", $body ) );
	}
}

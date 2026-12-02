<?php
/**
 * Named database locks.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Database;

use WP_Error;

/**
 * Runs code while holding a MySQL named lock, so the same work for the
 * same thing (one application, one program's budget) happens one request
 * at a time, even when two people click at the same moment:
 *
 *     $lock->run( 'application_55', fn() => ... );
 *
 * The second request waits (up to a few seconds) until the first one is
 * finished, then sees what it saved. Locks are released when the code
 * finishes, throws, or the connection ends.
 */
final class Lock {

	/**
	 * Seconds to wait for the lock before giving up.
	 *
	 * @var int
	 */
	private const TIMEOUT = 10;

	/**
	 * Runs the callback while holding the lock.
	 *
	 * @template T
	 * @param string        $name     What to lock, e.g. "application_55".
	 * @param callable(): T $callback The work to do.
	 * @return T|WP_Error The callback's result, or an error if the lock was busy too long.
	 */
	public function run( string $name, callable $callback ): mixed {
		global $wpdb;

		$name = $wpdb->prefix . 'gp_' . $name;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
		$locked = 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::TIMEOUT ) );

		if ( ! $locked ) {
			return new WP_Error( 'grant_portal_busy', __( 'Someone else is saving a change to this right now. Please try again.', 'grant-portal' ), array( 'status' => 409 ) );
		}

		try {
			return $callback();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock, not data.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}
}

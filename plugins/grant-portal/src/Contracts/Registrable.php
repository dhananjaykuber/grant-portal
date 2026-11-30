<?php
/**
 * Registrable interface.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Contracts;

/**
 * A class that hooks itself into WordPress.
 *
 * Post types, taxonomies, REST controllers, admin pages and so on
 * implement this, so Plugin can register them all the same way
 * without knowing what each one does.
 */
interface Registrable {

	/**
	 * Adds this class's actions and filters to WordPress.
	 *
	 * @return void
	 */
	public function register(): void;
}

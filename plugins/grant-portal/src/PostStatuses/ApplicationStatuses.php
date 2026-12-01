<?php
/**
 * Application post statuses.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\PostStatuses;

use GrantPortal\Domain\ApplicationStatus;

/**
 * Registers every ApplicationStatus case as a WordPress post status.
 */
final class ApplicationStatuses {

	/**
	 * Hooks the status registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_statuses' ) );
	}

	/**
	 * Registers one post status per enum case.
	 *
	 * @return void
	 */
	public function register_statuses(): void {
		foreach ( ApplicationStatus::cases() as $status ) {
			register_post_status(
				$status->value,
				array(
					'label'                     => $status->label(),
					'label_count'               => $status->label_count(),

					/*
					 * Not public: applications in these statuses are never shown
					 * on the front end or through the REST API to visitors.
					 * Protected: only users who can edit the post can see it.
					 */
					'public'                    => false,
					'protected'                 => true,
					'exclude_from_search'       => true,

					// Show in the wp-admin Applications list and its status filters.
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
				)
			);
		}
	}
}

<?php
/**
 * Application post type.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\PostTypes;

/**
 * An applicant's proposal for a program.
 *
 * Private: it has no public URL and never appears in search or archives.
 * The post author is the applicant. Staff manage applications in wp-admin,
 * under their own Applications menu.
 */
final class Application {

	/**
	 * Post type key.
	 *
	 * @var string
	 */
	public const POST_TYPE = 'gp_application';

	/**
	 * Hooks the post type registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ) );
	}

	/**
	 * Registers the post type with WordPress.
	 *
	 * @return void
	 */
	public function register_post_type(): void {
		register_post_type( self::POST_TYPE, $this->get_args() );
	}

	/**
	 * Arguments for register_post_type().
	 *
	 * @return array<string, mixed>
	 */
	private function get_args(): array {
		return array(
			'labels'              => $this->get_labels(),
			'description'         => __( 'Applications submitted to programs.', 'grant-portal' ),

			// Private: no front-end URL, not searchable, no archive.
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,

			/*
			 * Visible in wp-admin as its own menu. Not a submenu of Programs:
			 * reviewers cannot access Programs, and WordPress would then block
			 * the Applications page for them too.
			 */
			'show_ui'             => true,
			'show_in_menu'        => true,
			'menu_position'       => 21,
			'menu_icon'           => 'dashicons-portfolio',

			/*
			 * No default /wp/v2/ REST route: it lets anyone read an application
			 * whose status is public. Our own endpoints (with permission checks)
			 * are added in later steps.
			 */
			'show_in_rest'        => false,

			// The proposal itself is stored in meta fields, not the post content.
			'supports'            => array( 'title', 'author' ),

			// Own permissions (edit_gp_applications, ...) instead of blog post ones. See Users\Roles.
			'capability_type'     => array( 'gp_application', 'gp_applications' ),
			'map_meta_cap'        => true,
			'capabilities'        => array(
				// Applications are created from the front-end form only, never in wp-admin.
				'create_posts' => 'do_not_allow',
			),
		);
	}

	/**
	 * Admin labels for the post type.
	 *
	 * @return array<string, string>
	 */
	private function get_labels(): array {
		return array(
			'name'               => _x( 'Applications', 'post type general name', 'grant-portal' ),
			'singular_name'      => _x( 'Application', 'post type singular name', 'grant-portal' ),
			'menu_name'          => _x( 'Applications', 'admin menu', 'grant-portal' ),
			'add_new'            => __( 'Add New', 'grant-portal' ),
			'add_new_item'       => __( 'Add New Application', 'grant-portal' ),
			'edit_item'          => __( 'Edit Application', 'grant-portal' ),
			'new_item'           => __( 'New Application', 'grant-portal' ),
			'view_item'          => __( 'View Application', 'grant-portal' ),
			'view_items'         => __( 'View Applications', 'grant-portal' ),
			'search_items'       => __( 'Search Applications', 'grant-portal' ),
			'not_found'          => __( 'No applications found.', 'grant-portal' ),
			'not_found_in_trash' => __( 'No applications found in Trash.', 'grant-portal' ),
			'all_items'          => __( 'Applications', 'grant-portal' ),
			'item_updated'       => __( 'Application updated.', 'grant-portal' ),
		);
	}
}

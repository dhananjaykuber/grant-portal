<?php
/**
 * Program post type.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\PostTypes;

/**
 * A grant or fellowship that applicants can apply to.
 */
final class Program {

	/**
	 * Post type key.
	 *
	 * @var string
	 */
	public const POST_TYPE = 'gp_program';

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
			'labels'          => $this->get_labels(),
			'description'     => __( 'Grants and fellowships open for applications.', 'grant-portal' ),
			'public'          => true,
			'show_in_rest'    => true,
			'menu_position'   => 20,
			'menu_icon'       => 'dashicons-awards',
			'has_archive'     => 'programs',
			'rewrite'         => array(
				'slug'       => 'programs',
				'with_front' => false,
			),
			'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ),

			// Own permissions (edit_gp_programs, ...) instead of blog post ones. See Users\Roles.
			'capability_type' => array( 'gp_program', 'gp_programs' ),
			'map_meta_cap'    => true,
		);
	}

	/**
	 * Admin labels for the post type.
	 *
	 * @return array<string, string>
	 */
	private function get_labels(): array {
		return array(
			'name'                  => _x( 'Programs', 'post type general name', 'grant-portal' ),
			'singular_name'         => _x( 'Program', 'post type singular name', 'grant-portal' ),
			'menu_name'             => _x( 'Programs', 'admin menu', 'grant-portal' ),
			'add_new'               => __( 'Add New', 'grant-portal' ),
			'add_new_item'          => __( 'Add New Program', 'grant-portal' ),
			'edit_item'             => __( 'Edit Program', 'grant-portal' ),
			'new_item'              => __( 'New Program', 'grant-portal' ),
			'view_item'             => __( 'View Program', 'grant-portal' ),
			'view_items'            => __( 'View Programs', 'grant-portal' ),
			'search_items'          => __( 'Search Programs', 'grant-portal' ),
			'not_found'             => __( 'No programs found.', 'grant-portal' ),
			'not_found_in_trash'    => __( 'No programs found in Trash.', 'grant-portal' ),
			'all_items'             => __( 'All Programs', 'grant-portal' ),
			'archives'              => __( 'Program Archives', 'grant-portal' ),
			'featured_image'        => __( 'Program Image', 'grant-portal' ),
			'set_featured_image'    => __( 'Set program image', 'grant-portal' ),
			'remove_featured_image' => __( 'Remove program image', 'grant-portal' ),
			'use_featured_image'    => __( 'Use as program image', 'grant-portal' ),
			'item_published'        => __( 'Program published.', 'grant-portal' ),
			'item_updated'          => __( 'Program updated.', 'grant-portal' ),
		);
	}
}

<?php
/**
 * Focus Area taxonomy.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Taxonomies;

/**
 * The cause a program funds, e.g. Education, Health, Climate.
 * Visitors filter programs by this.
 */
final class FocusArea extends Taxonomy {

	/**
	 * Taxonomy key.
	 *
	 * @var string
	 */
	public const TAXONOMY = 'gp_focus_area';

	/**
	 * Taxonomy key.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return self::TAXONOMY;
	}

	/**
	 * Admin labels.
	 *
	 * @return array<string, string>
	 */
	protected function get_labels(): array {
		return array(
			'name'          => _x( 'Focus Areas', 'taxonomy general name', 'grant-portal' ),
			'singular_name' => _x( 'Focus Area', 'taxonomy singular name', 'grant-portal' ),
			'search_items'  => __( 'Search Focus Areas', 'grant-portal' ),
			'all_items'     => __( 'All Focus Areas', 'grant-portal' ),
			'parent_item'   => __( 'Parent Focus Area', 'grant-portal' ),
			'edit_item'     => __( 'Edit Focus Area', 'grant-portal' ),
			'view_item'     => __( 'View Focus Area', 'grant-portal' ),
			'update_item'   => __( 'Update Focus Area', 'grant-portal' ),
			'add_new_item'  => __( 'Add New Focus Area', 'grant-portal' ),
			'new_item_name' => __( 'New Focus Area Name', 'grant-portal' ),
			'not_found'     => __( 'No focus areas found.', 'grant-portal' ),
			'menu_name'     => __( 'Focus Areas', 'grant-portal' ),
		);
	}

	/**
	 * Settings specific to this taxonomy.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_args(): array {
		return array(
			'rewrite' => array(
				'slug'       => 'focus-area',
				'with_front' => false,
			),
		);
	}
}

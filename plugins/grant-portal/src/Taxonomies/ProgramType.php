<?php
/**
 * Program Type taxonomy.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Taxonomies;

/**
 * The kind of funding a program offers, e.g. Grant or Fellowship.
 */
final class ProgramType extends Taxonomy {

	/**
	 * Taxonomy key.
	 *
	 * @var string
	 */
	public const TAXONOMY = 'gp_program_type';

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
			'name'          => _x( 'Program Types', 'taxonomy general name', 'grant-portal' ),
			'singular_name' => _x( 'Program Type', 'taxonomy singular name', 'grant-portal' ),
			'search_items'  => __( 'Search Program Types', 'grant-portal' ),
			'all_items'     => __( 'All Program Types', 'grant-portal' ),
			'parent_item'   => __( 'Parent Program Type', 'grant-portal' ),
			'edit_item'     => __( 'Edit Program Type', 'grant-portal' ),
			'view_item'     => __( 'View Program Type', 'grant-portal' ),
			'update_item'   => __( 'Update Program Type', 'grant-portal' ),
			'add_new_item'  => __( 'Add New Program Type', 'grant-portal' ),
			'new_item_name' => __( 'New Program Type Name', 'grant-portal' ),
			'not_found'     => __( 'No program types found.', 'grant-portal' ),
			'menu_name'     => __( 'Program Types', 'grant-portal' ),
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
				'slug'       => 'program-type',
				'with_front' => false,
			),
		);
	}
}

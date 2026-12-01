<?php
/**
 * Base class for taxonomies.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Taxonomies;

use GrantPortal\PostTypes\Program;

/**
 * Shared setup for every Grant Portal taxonomy.
 *
 * Child classes only describe what is different (name, labels, slug).
 * This class handles hooking into WordPress and the common settings.
 */
abstract class Taxonomy {

	/**
	 * Taxonomy key, e.g. "gp_focus_area".
	 *
	 * @return string
	 */
	abstract public function get_name(): string;

	/**
	 * Admin labels for the taxonomy.
	 *
	 * @return array<string, string>
	 */
	abstract protected function get_labels(): array;

	/**
	 * Hooks the taxonomy registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_taxonomy' ) );
	}

	/**
	 * Registers the taxonomy with WordPress.
	 *
	 * @return void
	 */
	public function register_taxonomy(): void {
		register_taxonomy( $this->get_name(), $this->get_post_types(), $this->get_all_args() );
	}

	/**
	 * Post types this taxonomy is attached to. Programs by default.
	 *
	 * @return string[]
	 */
	protected function get_post_types(): array {
		return array( Program::POST_TYPE );
	}

	/**
	 * Extra settings for this taxonomy. Override in a child class
	 * to add or change any default from get_all_args().
	 *
	 * @return array<string, mixed>
	 */
	protected function get_args(): array {
		return array();
	}

	/**
	 * Default settings merged with the child's get_args().
	 *
	 * @return array<string, mixed>
	 */
	private function get_all_args(): array {
		$defaults = array(
			'labels'            => $this->get_labels(),
			'public'            => true,
			'hierarchical'      => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,

			// Program managers manage terms; anyone who edits programs can assign them.
			'capabilities'      => array(
				'manage_terms' => 'edit_others_gp_programs',
				'edit_terms'   => 'edit_others_gp_programs',
				'delete_terms' => 'edit_others_gp_programs',
				'assign_terms' => 'edit_gp_programs',
			),
		);

		return array_merge( $defaults, $this->get_args() );
	}
}

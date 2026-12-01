<?php
/**
 * Program listing query.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Query;

use GrantPortal\Meta\ProgramMeta;
use GrantPortal\PostTypes\Program;
use GrantPortal\Taxonomies\FocusArea;
use GrantPortal\Taxonomies\ProgramType;
use WP_Query;

/**
 * Decides which programs public listings show, and in what order.
 *
 * On /programs/ and the focus area / program type pages:
 * - only open programs (deadline still in the future),
 * - soonest deadline first, so urgent programs are at the top.
 */
final class ProgramQuery {

	/**
	 * Hooks into WordPress's main query.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'pre_get_posts', array( $this, 'show_open_programs' ) );
	}

	/**
	 * Limits public program listings to open programs, soonest deadline first.
	 *
	 * @param WP_Query $query The query WordPress is about to run.
	 * @return void
	 */
	public function show_open_programs( WP_Query $query ): void {
		if ( ! $this->is_program_listing( $query ) ) {
			return;
		}

		$query->set(
			'meta_query',
			array(
				// Named clause, so "orderby" below can sort by it.
				'deadline' => array(
					'key'     => ProgramMeta::DEADLINE,
					// Stored as "Y-m-d H:i:s" in the site's timezone, like current_time().
					'value'   => current_time( 'mysql' ),
					'compare' => '>',
					'type'    => 'DATETIME',
				),
			)
		);

		$query->set(
			'orderby',
			array(
				'deadline' => 'ASC',
				'title'    => 'ASC',
			)
		);
	}

	/**
	 * Whether this is the main query of a public program listing page.
	 *
	 * @param WP_Query $query The query.
	 * @return bool
	 */
	private function is_program_listing( WP_Query $query ): bool {
		if ( is_admin() || ! $query->is_main_query() ) {
			return false;
		}

		return $query->is_post_type_archive( Program::POST_TYPE )
			|| $query->is_tax( array( FocusArea::TAXONOMY, ProgramType::TAXONOMY ) );
	}
}

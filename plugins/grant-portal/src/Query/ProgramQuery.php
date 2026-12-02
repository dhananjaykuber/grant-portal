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
 * On /programs/ and the focus area / program type pages, using the
 * visitor's filters (ProgramFilters, from the address):
 * - only open programs (deadline still in the future), unless
 *   "Include closed programs" is ticked;
 * - search words, focus area and program type narrow it down;
 * - sorted by soonest deadline (default), largest award, or newest.
 *   With closed programs included, open ones come first (soonest
 *   deadline first), then closed ones (most recently closed first).
 */
final class ProgramQuery {

	/**
	 * Query var marking a listing that sorts open programs before closed ones.
	 *
	 * @var string
	 */
	private const OPEN_FIRST = 'gp_open_first';

	/**
	 * Hooks into WordPress's main query.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'pre_get_posts', array( $this, 'filter_listing' ) );
		add_filter( 'posts_orderby', array( $this, 'open_first' ), 10, 2 );
		add_filter( 'query_loop_block_query_vars', array( $this, 'open_programs_loop' ), 10, 2 );
	}

	/**
	 * A Query Loop (not inheriting the page's query) whose query has
	 * "gpOpenPrograms": true shows only open programs, soonest deadline
	 * first, e.g. "Closing soon" on the home page:
	 *
	 *     <!-- wp:query {"query":{"postType":"gp_program","perPage":3,"gpOpenPrograms":true,…}} -->
	 *
	 * @param array<string, mixed> $query_vars WP_Query arguments for the loop.
	 * @param \WP_Block            $block      The Post Template block.
	 * @return array<string, mixed>
	 */
	public function open_programs_loop( array $query_vars, \WP_Block $block ): array {
		if ( empty( $block->context['query']['gpOpenPrograms'] ) ) {
			return $query_vars;
		}

		$query_vars['post_type']  = Program::POST_TYPE;
		$query_vars['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A few programs.
			'deadline' => array(
				'key'     => ProgramMeta::DEADLINE,
				'value'   => current_time( 'mysql' ),
				'compare' => '>',
				'type'    => 'DATETIME',
			),
		);
		$query_vars['orderby']    = array(
			'deadline' => 'ASC',
			'title'    => 'ASC',
		);

		return $query_vars;
	}

	/**
	 * Applies the visitor's filters to the program listing.
	 *
	 * @param WP_Query $query The query being prepared.
	 * @return void
	 */
	public function filter_listing( WP_Query $query ): void {
		if ( ! $this->is_program_listing( $query ) ) {
			return;
		}

		$filters = ProgramFilters::from_request();
		$now     = current_time( 'mysql' );

		// Deadline: in the future, or any (closed included). Named, so it can be sorted by.
		$meta_query = array(
			'deadline' => $filters->include_closed
				? array(
					'key'     => ProgramMeta::DEADLINE,
					'compare' => 'EXISTS',
				)
				: array(
					'key'     => ProgramMeta::DEADLINE,
					// Stored as "Y-m-d H:i:s" in the site's timezone, like current_time().
					'value'   => $now,
					'compare' => '>',
					'type'    => 'DATETIME',
				),
		);

		if ( 'award' === $filters->sort ) {
			// EXISTS / NOT EXISTS pair: programs without a largest award still show.
			$meta_query['award'] = array(
				'relation'  => 'OR',
				'max_award' => array(
					'key'     => ProgramMeta::MAX_AWARD,
					'compare' => 'EXISTS',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => ProgramMeta::MAX_AWARD,
					'compare' => 'NOT EXISTS',
				),
			);
		}

		$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One small listing page.

		if ( '' !== $filters->search ) {
			$query->set( 's', $filters->search );
		}

		$tax_query = array();

		if ( '' !== $filters->focus ) {
			$tax_query[] = array(
				'taxonomy' => FocusArea::TAXONOMY,
				'field'    => 'slug',
				'terms'    => $filters->focus,
			);
		}

		if ( '' !== $filters->type ) {
			$tax_query[] = array(
				'taxonomy' => ProgramType::TAXONOMY,
				'field'    => 'slug',
				'terms'    => $filters->type,
			);
		}

		if ( $tax_query ) {
			$query->set( 'tax_query', array_merge( (array) $query->get( 'tax_query' ), $tax_query ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Visitor's filter.
		}

		switch ( $filters->sort ) {
			case 'award':
				$query->set(
					'orderby',
					array(
						'max_award' => 'DESC',
						'title'     => 'ASC',
					)
				);
				break;

			case 'newest':
				$query->set( 'orderby', array( 'date' => 'DESC' ) );
				break;

			default:
				$query->set(
					'orderby',
					array(
						'deadline' => 'ASC',
						'title'    => 'ASC',
					)
				);

				if ( $filters->include_closed ) {
					$query->set( self::OPEN_FIRST, $now );
				}
		}
	}

	/**
	 * With closed programs included and sorted by deadline: open programs
	 * first (soonest deadline first), then closed ones (most recently
	 * closed first). WP_Query cannot sort like this, so it is done in SQL.
	 *
	 * @param string   $orderby ORDER BY clause.
	 * @param WP_Query $query   The query.
	 * @return string
	 */
	public function open_first( string $orderby, WP_Query $query ): string {
		$now = (string) $query->get( self::OPEN_FIRST );

		if ( '' === $now ) {
			return $orderby;
		}

		$alias = $query->meta_query->get_clauses()['deadline']['alias'] ?? '';

		if ( '' === $alias ) {
			return $orderby;
		}

		global $wpdb;

		$value = "CAST({$alias}.meta_value AS DATETIME)";

		// 0 = open, 1 = closed; then open by soonest deadline; then closed by most recent.
		return $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $value is built from WordPress's own table alias.
			"({$value} <= %s) ASC, CASE WHEN {$value} > %s THEN {$value} END ASC, {$value} DESC, {$wpdb->posts}.post_title ASC",
			$now,
			$now
		);
	}

	/**
	 * Whether this is the main query of a public program listing.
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

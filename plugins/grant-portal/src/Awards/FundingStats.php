<?php
/**
 * Public funding numbers.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Awards;

use GrantPortal\Domain\Money;
use GrantPortal\Meta\ProgramMeta;
use GrantPortal\PostTypes\Program;

/**
 * The headline numbers for the home page:
 *
 * - Open programs: published, deadline still ahead.
 * - Available:     money left in those programs' budgets.
 * - Awarded:       everything awarded so far, and to how many projects.
 *
 * Only totals: nothing about who applied or who was awarded what.
 * Cached for a few minutes, and cleared when an award is made.
 */
final class FundingStats {

	/**
	 * Cache key (a transient).
	 *
	 * @var string
	 */
	private const CACHE_KEY = 'gp_funding_stats';

	/**
	 * Seconds to keep the numbers before working them out again.
	 *
	 * @var int
	 */
	private const CACHE_FOR = 10 * MINUTE_IN_SECONDS;

	/**
	 * Budget and application numbers per program.
	 *
	 * @var ProgramSummaries
	 */
	private readonly ProgramSummaries $summaries;

	/**
	 * The awards ledger.
	 *
	 * @var AwardRepository
	 */
	private readonly AwardRepository $awards;

	/**
	 * Constructor.
	 *
	 * @param ProgramSummaries $summaries Budget numbers per program.
	 * @param AwardRepository  $awards    The awards ledger.
	 */
	public function __construct( ProgramSummaries $summaries, AwardRepository $awards ) {
		$this->summaries = $summaries;
		$this->awards    = $awards;
	}

	/**
	 * Clears the cache when the numbers change (an award, a program saved).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'grant_portal_application_status_changed', array( $this, 'forget' ) );
		add_action( 'save_post_' . Program::POST_TYPE, array( $this, 'forget' ) );
	}

	/**
	 * Clears the cached numbers.
	 *
	 * @return void
	 */
	public function forget(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * The numbers.
	 *
	 * @return array{open: int, available: Money, awarded: Money, awards: int}
	 */
	public function get(): array {
		$cached = get_transient( self::CACHE_KEY );

		if ( ! is_array( $cached ) ) {
			$cached = $this->calculate();
			set_transient( self::CACHE_KEY, $cached, self::CACHE_FOR );
		}

		return array(
			'open'      => (int) $cached['open'],
			'available' => new Money( (int) $cached['available'] ),
			'awarded'   => new Money( (int) $cached['awarded'] ),
			'awards'    => (int) $cached['awards'],
		);
	}

	/**
	 * Works the numbers out (a handful of queries).
	 *
	 * @return array{open: int, available: int, awarded: int, awards: int}
	 */
	private function calculate(): array {
		$open = get_posts(
			array(
				'post_type'      => Program::POST_TYPE,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Open programs only; a few dozen at most.
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Cached.
					array(
						'key'     => ProgramMeta::DEADLINE,
						'value'   => current_time( 'mysql' ),
						'compare' => '>',
						'type'    => 'DATETIME',
					),
				),
			)
		);

		$available = 0;

		foreach ( $this->summaries->for( array_map( 'intval', $open ) ) as $summary ) {
			$available += $summary['budget']->remaining()?->amount() ?? 0;
		}

		$totals = $this->awards->totals();

		return array(
			'open'      => count( $open ),
			'available' => $available,
			'awarded'   => $totals['awarded'],
			'awards'    => $totals['count'],
		);
	}
}

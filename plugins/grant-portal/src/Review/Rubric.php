<?php
/**
 * Scoring rubric.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Review;

/**
 * How reviewers score an application: each criterion from 1 to 5,
 * weighted, for a total out of 100.
 *
 *     $rubric = Rubric::default();
 *     $rubric->total( array( 'impact' => 4, 'feasibility' => 3, … ) ); // 76.0
 *
 * Every program uses the default rubric for now; per-program rubrics
 * can be added later without changing the code that uses this class.
 */
final class Rubric {

	/**
	 * Lowest score for a criterion.
	 *
	 * @var int
	 */
	public const MIN_SCORE = 1;

	/**
	 * Highest score for a criterion.
	 *
	 * @var int
	 */
	public const MAX_SCORE = 5;

	/**
	 * The criteria, in order.
	 *
	 * @var Criterion[]
	 */
	private readonly array $criteria;

	/**
	 * Constructor.
	 *
	 * @param Criterion[] $criteria The criteria, in order. Weights should add up to 100.
	 */
	public function __construct( array $criteria ) {
		$this->criteria = $criteria;
	}

	/**
	 * The standard rubric: Impact 30, Feasibility 25, Budget 20,
	 * Organisation capacity 15, Fit with the program 10.
	 *
	 * @return self
	 */
	public static function default(): self {
		return new self(
			array(
				new Criterion( 'impact', __( 'Impact', 'grant-portal' ), __( 'How much difference the project makes, and for whom.', 'grant-portal' ), 30 ),
				new Criterion( 'feasibility', __( 'Feasibility', 'grant-portal' ), __( 'A realistic plan, timeline and team.', 'grant-portal' ), 25 ),
				new Criterion( 'budget', __( 'Budget', 'grant-portal' ), __( 'Reasonable, clear and good value for money.', 'grant-portal' ), 20 ),
				new Criterion( 'capacity', __( 'Organisation capacity', 'grant-portal' ), __( 'Track record and ability to deliver.', 'grant-portal' ), 15 ),
				new Criterion( 'fit', __( 'Fit with the program', 'grant-portal' ), __( 'Matches what this program aims to fund.', 'grant-portal' ), 10 ),
			)
		);
	}

	/**
	 * The rubric for a program. Every program uses the default for now.
	 *
	 * @param int $program_id Program ID.
	 * @return self
	 */
	public static function for_program( int $program_id ): self {
		/**
		 * Filters the rubric used to score a program's applications.
		 *
		 * @param Rubric $rubric     The rubric. Default: Rubric::default().
		 * @param int    $program_id Program ID.
		 */
		$rubric = apply_filters( 'grant_portal_rubric', self::default(), $program_id );

		return $rubric instanceof self ? $rubric : self::default();
	}

	/**
	 * Keeps only known criteria, as whole numbers.
	 *
	 * @param array<string, mixed> $scores Submitted scores, keyed by criterion.
	 * @return array<string, int>
	 */
	public function clean( array $scores ): array {
		$clean = array();

		foreach ( $this->criteria as $criterion ) {
			$value = $scores[ $criterion->key() ] ?? null;

			if ( is_numeric( $value ) ) {
				$clean[ $criterion->key() ] = (int) $value;
			}
		}

		return $clean;
	}

	/**
	 * Checks that every criterion has a score from MIN_SCORE to MAX_SCORE.
	 *
	 * @param array<string, int> $scores Clean scores.
	 * @return array<string, string> Error messages keyed by criterion; empty when valid.
	 */
	public function validate( array $scores ): array {
		$errors = array();

		foreach ( $this->criteria as $criterion ) {
			$score = $scores[ $criterion->key() ] ?? null;

			if ( null === $score || $score < self::MIN_SCORE || $score > self::MAX_SCORE ) {
				/* translators: 1: Lowest score, 2: Highest score. */
				$errors[ $criterion->key() ] = sprintf( __( 'Please give a score from %1$d to %2$d.', 'grant-portal' ), self::MIN_SCORE, self::MAX_SCORE );
			}
		}

		return $errors;
	}

	/**
	 * Weighted total out of 100, rounded to one decimal.
	 *
	 * @param array<string, int> $scores Valid scores, keyed by criterion.
	 * @return float
	 */
	public function total( array $scores ): float {
		$total = 0.0;

		foreach ( $this->criteria as $criterion ) {
			$total += $criterion->points( (int) ( $scores[ $criterion->key() ] ?? 0 ), self::MAX_SCORE );
		}

		return round( $total, 1 );
	}

	/**
	 * Plain values, for the workspace.
	 *
	 * @return array{min: int, max: int, criteria: array<int, array<string, mixed>>}
	 */
	public function to_array(): array {
		return array(
			'min'      => self::MIN_SCORE,
			'max'      => self::MAX_SCORE,
			'criteria' => array_map( static fn( Criterion $criterion ): array => $criterion->to_array(), $this->criteria ),
		);
	}
}

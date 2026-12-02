<?php
/**
 * A program's budget.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Domain;

/**
 * How much a program can still give, and whether an award fits:
 *
 *     $budget = new ProgramBudget( total: ₹50,00,000, awarded: ₹18,40,000, max_award: ₹7,50,000 );
 *     $budget->remaining();          // ₹31,60,000
 *     $budget->problem_with( ₹8L );  // "more than the largest award (₹7,50,000)"
 *
 * A total or largest award of ₹0 means "not set", so there is no limit.
 * Immutable: build a new one after an award.
 */
final class ProgramBudget {

	/**
	 * Total funding available (zero = no limit).
	 *
	 * @var Money
	 */
	private readonly Money $total;

	/**
	 * Awarded so far.
	 *
	 * @var Money
	 */
	private readonly Money $awarded;

	/**
	 * Largest award for one application (zero = no limit).
	 *
	 * @var Money
	 */
	private readonly Money $max_award;

	/**
	 * Constructor.
	 *
	 * @param Money $total     Total funding available (zero = no limit).
	 * @param Money $awarded   Awarded so far.
	 * @param Money $max_award Largest award for one application (zero = no limit).
	 */
	public function __construct( Money $total, Money $awarded, Money $max_award ) {
		$this->total     = $total;
		$this->awarded   = $awarded;
		$this->max_award = $max_award;
	}

	/**
	 * Whether the program has a total budget set.
	 *
	 * @return bool
	 */
	public function has_limit(): bool {
		return ! $this->total->is_zero();
	}

	/**
	 * Money still available, or null when there is no limit.
	 * Never below zero, even if awards were somehow over budget.
	 *
	 * @return Money|null
	 */
	public function remaining(): ?Money {
		if ( ! $this->has_limit() ) {
			return null;
		}

		return new Money( max( 0, $this->total->amount() - $this->awarded->amount() ) );
	}

	/**
	 * The largest amount that can be awarded now: the smaller of the
	 * largest award and what is left. Null when neither is set.
	 *
	 * @return Money|null
	 */
	public function largest_possible(): ?Money {
		$limits = array();

		if ( ! $this->max_award->is_zero() ) {
			$limits[] = $this->max_award->amount();
		}

		if ( $this->has_limit() ) {
			$limits[] = $this->remaining()->amount();
		}

		return $limits ? new Money( min( $limits ) ) : null;
	}

	/**
	 * Why an amount cannot be awarded, or null if it can.
	 *
	 * @param Money $amount Amount to award.
	 * @return string|null
	 */
	public function problem_with( Money $amount ): ?string {
		if ( $amount->is_zero() ) {
			return __( 'Please enter an amount to award.', 'grant-portal' );
		}

		if ( ! $this->max_award->is_zero() && $amount->is_greater_than( $this->max_award ) ) {
			return sprintf(
				/* translators: %s: Largest award, e.g. ₹7,50,000. */
				__( 'This is more than the program\'s largest award (%s).', 'grant-portal' ),
				$this->max_award->format()
			);
		}

		$remaining = $this->remaining();

		if ( null !== $remaining && $amount->is_greater_than( $remaining ) ) {
			return sprintf(
				/* translators: %s: Money left in the program's budget. */
				__( 'The program only has %s left in its budget.', 'grant-portal' ),
				$remaining->format()
			);
		}

		return null;
	}

	/**
	 * For the REST API: each amount as a number and formatted (null = no limit).
	 *
	 * @return array<string, array{amount: int, formatted: string}|null>
	 */
	public function to_array(): array {
		$money = static fn( ?Money $value ): ?array => null === $value ? null : array(
			'amount'    => $value->amount(),
			'formatted' => $value->format(),
		);

		return array(
			'total'            => $this->has_limit() ? $money( $this->total ) : null,
			'awarded'          => $money( $this->awarded ),
			'remaining'        => $money( $this->remaining() ),
			'max_award'        => $this->max_award->is_zero() ? null : $money( $this->max_award ),
			'largest_possible' => $money( $this->largest_possible() ),
		);
	}
}

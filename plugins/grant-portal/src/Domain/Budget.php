<?php
/**
 * Budget value object.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Domain;

/**
 * An application's budget: a list of BudgetLine, and their total.
 *
 *     $budget = Budget::from_array( $lines );
 *     $budget->total()->format(); // "₹6,50,000"
 *
 * The total is always calculated here, never taken from the browser.
 */
final class Budget {

	/**
	 * Most lines a budget can have.
	 *
	 * @var int
	 */
	public const MAX_LINES = 20;

	/**
	 * The lines, without blank ones.
	 *
	 * @var BudgetLine[]
	 */
	private readonly array $lines;

	/**
	 * Constructor.
	 *
	 * @param BudgetLine[] $lines Budget lines.
	 */
	public function __construct( array $lines ) {
		$this->lines = array_values(
			array_filter( $lines, static fn( BudgetLine $line ): bool => ! $line->is_blank() )
		);
	}

	/**
	 * Creates a budget from submitted or stored lines, cleaning each one.
	 *
	 * @param mixed $lines List of arrays with category, description, amount.
	 * @return self
	 */
	public static function from_array( mixed $lines ): self {
		if ( ! is_array( $lines ) ) {
			return new self( array() );
		}

		return new self(
			array_map(
				static fn( mixed $line ): BudgetLine => BudgetLine::from_array( is_array( $line ) ? $line : array() ),
				array_values( $lines )
			)
		);
	}

	/**
	 * The lines.
	 *
	 * @return BudgetLine[]
	 */
	public function lines(): array {
		return $this->lines;
	}

	/**
	 * Number of lines.
	 *
	 * @return int
	 */
	public function count(): int {
		return count( $this->lines );
	}

	/**
	 * Sum of all line amounts.
	 *
	 * @return Money
	 */
	public function total(): Money {
		return array_reduce(
			$this->lines,
			static fn( Money $sum, BudgetLine $line ): Money => $sum->plus( $line->amount() ),
			new Money( 0 )
		);
	}

	/**
	 * Whether every line is fully filled in.
	 *
	 * @return bool
	 */
	public function is_complete(): bool {
		foreach ( $this->lines as $line ) {
			if ( ! $line->is_complete() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Plain values, for saving and for the API.
	 *
	 * @return array<int, array{category: string, description: string, amount: int}>
	 */
	public function to_array(): array {
		return array_map( static fn( BudgetLine $line ): array => $line->to_array(), $this->lines );
	}
}

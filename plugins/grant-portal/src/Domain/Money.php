<?php
/**
 * Money value object.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Domain;

use InvalidArgumentException;

/**
 * An amount in Indian rupees, in whole rupees.
 *
 *     ( new Money( 500000 ) )->format(); // "₹5,00,000"
 *
 * Immutable: the amount can never change after creation.
 */
final class Money {

	/**
	 * Currency symbol.
	 *
	 * @var string
	 */
	private const SYMBOL = '₹';

	/**
	 * Amount in whole rupees.
	 *
	 * @var int
	 */
	private readonly int $amount;

	/**
	 * Constructor.
	 *
	 * @param int $amount Amount in whole rupees.
	 *
	 * @throws InvalidArgumentException When the amount is negative.
	 */
	public function __construct( int $amount ) {
		if ( $amount < 0 ) {
			throw new InvalidArgumentException( 'Money cannot be negative.' );
		}

		$this->amount = $amount;
	}

	/**
	 * Amount in whole rupees.
	 *
	 * @return int
	 */
	public function amount(): int {
		return $this->amount;
	}

	/**
	 * Whether the amount is zero (e.g. not set yet).
	 *
	 * @return bool
	 */
	public function is_zero(): bool {
		return 0 === $this->amount;
	}

	/**
	 * A new Money with both amounts added. The original is unchanged.
	 *
	 * @param Money $other Amount to add.
	 * @return self
	 */
	public function plus( Money $other ): self {
		return new self( $this->amount + $other->amount() );
	}

	/**
	 * Whether this amount is more than another.
	 *
	 * @param Money $other Amount to compare with.
	 * @return bool
	 */
	public function is_greater_than( Money $other ): bool {
		return $this->amount > $other->amount();
	}

	/**
	 * Formats with the Indian numbering system: the last three digits,
	 * then groups of two. 500000 => "₹5,00,000", 12500000 => "₹1,25,00,000".
	 *
	 * @return string
	 */
	public function format(): string {
		$digits = (string) $this->amount;

		if ( strlen( $digits ) <= 3 ) {
			return self::SYMBOL . $digits;
		}

		$last_three = substr( $digits, -3 );
		$rest       = substr( $digits, 0, -3 );

		// Comma before every group of two digits, counting from the right.
		$rest = (string) preg_replace( '/\B(?=(\d{2})+(?!\d))/', ',', $rest );

		return self::SYMBOL . $rest . ',' . $last_three;
	}
}

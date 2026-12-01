<?php
/**
 * Budget line value object.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Domain;

/**
 * One line of an application's budget, e.g. "Staff · Two part-time teachers · ₹2,40,000".
 *
 * Immutable: created once from cleaned input, then only read.
 */
final class BudgetLine {

	/**
	 * Allowed categories.
	 *
	 * @var string[]
	 */
	public const CATEGORIES = array( 'staff', 'equipment', 'materials', 'travel', 'training', 'other' );

	/**
	 * Category, one of CATEGORIES (or '' if not chosen yet).
	 *
	 * @var string
	 */
	private readonly string $category;

	/**
	 * What the money is for.
	 *
	 * @var string
	 */
	private readonly string $description;

	/**
	 * Amount requested for this line.
	 *
	 * @var Money
	 */
	private readonly Money $amount;

	/**
	 * Constructor.
	 *
	 * @param string $category    Category.
	 * @param string $description What the money is for.
	 * @param Money  $amount      Amount requested.
	 */
	public function __construct( string $category, string $description, Money $amount ) {
		$this->category    = $category;
		$this->description = $description;
		$this->amount      = $amount;
	}

	/**
	 * Creates a line from submitted or stored values, cleaning each one.
	 *
	 * @param array<string, mixed> $line Values: category, description, amount.
	 * @return self
	 */
	public static function from_array( array $line ): self {
		$category = sanitize_key( (string) ( $line['category'] ?? '' ) );

		return new self(
			in_array( $category, self::CATEGORIES, true ) ? $category : '',
			sanitize_text_field( (string) ( $line['description'] ?? '' ) ),
			new Money( absint( $line['amount'] ?? 0 ) )
		);
	}

	/**
	 * Category.
	 *
	 * @return string
	 */
	public function category(): string {
		return $this->category;
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description(): string {
		return $this->description;
	}

	/**
	 * Amount.
	 *
	 * @return Money
	 */
	public function amount(): Money {
		return $this->amount;
	}

	/**
	 * Whether nothing has been filled in (such lines are dropped).
	 *
	 * @return bool
	 */
	public function is_blank(): bool {
		return '' === $this->category && '' === $this->description && $this->amount->is_zero();
	}

	/**
	 * Whether every part is filled in.
	 *
	 * @return bool
	 */
	public function is_complete(): bool {
		return '' !== $this->category && '' !== $this->description && ! $this->amount->is_zero();
	}

	/**
	 * Plain values, for saving and for the API.
	 *
	 * @return array{category: string, description: string, amount: int}
	 */
	public function to_array(): array {
		return array(
			'category'    => $this->category,
			'description' => $this->description,
			'amount'      => $this->amount->amount(),
		);
	}
}

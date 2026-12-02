<?php
/**
 * Rubric criterion value object.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Review;

/**
 * One thing reviewers score, e.g. "Impact", worth a share of the total.
 *
 * Immutable: created once, then only read.
 */
final class Criterion {

	/**
	 * Key used to store scores, e.g. "impact".
	 *
	 * @var string
	 */
	private readonly string $key;

	/**
	 * Name shown to reviewers.
	 *
	 * @var string
	 */
	private readonly string $label;

	/**
	 * What reviewers should look for.
	 *
	 * @var string
	 */
	private readonly string $description;

	/**
	 * Share of the total, in points out of 100.
	 *
	 * @var int
	 */
	private readonly int $weight;

	/**
	 * Constructor.
	 *
	 * @param string $key         Key used to store scores.
	 * @param string $label       Name shown to reviewers.
	 * @param string $description What reviewers should look for.
	 * @param int    $weight      Share of the total, out of 100.
	 */
	public function __construct( string $key, string $label, string $description, int $weight ) {
		$this->key         = $key;
		$this->label       = $label;
		$this->description = $description;
		$this->weight      = $weight;
	}

	/**
	 * Key.
	 *
	 * @return string
	 */
	public function key(): string {
		return $this->key;
	}

	/**
	 * Weight, out of 100.
	 *
	 * @return int
	 */
	public function weight(): int {
		return $this->weight;
	}

	/**
	 * Points this criterion adds to the total for a score:
	 * a 4 out of 5 on a 30-point criterion gives 24.
	 *
	 * @param int $score     Score given.
	 * @param int $max_score Highest possible score.
	 * @return float
	 */
	public function points( int $score, int $max_score ): float {
		return $score / $max_score * $this->weight;
	}

	/**
	 * Plain values, for the workspace.
	 *
	 * @return array{key: string, label: string, description: string, weight: int}
	 */
	public function to_array(): array {
		return array(
			'key'         => $this->key,
			'label'       => $this->label,
			'description' => $this->description,
			'weight'      => $this->weight,
		);
	}
}

<?php
/**
 * Filters for the public program listing.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Query;

use GrantPortal\Taxonomies\FocusArea;
use GrantPortal\Taxonomies\ProgramType;

/**
 * What the visitor asked for on /programs/, read from the address:
 *
 *     /programs/?q=reading&focus=education&type=grant&sort=award&closed=1
 *
 * - Q:      search words (title, summary, description).
 * - Focus:  a Focus area slug; ignored if no such term.
 * - Type:   a Program type slug; ignored if no such term.
 * - Sort:   "deadline" (default, soonest first), "award" (largest), "newest".
 * - Closed: "1" to include programs whose deadline has passed.
 *
 * Used by both the filter form (blocks/program-filters) and the query
 * (ProgramQuery), so they always agree. Immutable.
 */
final class ProgramFilters {

	/**
	 * Sort options, default first.
	 *
	 * @var string[]
	 */
	public const SORTS = array( 'deadline', 'award', 'newest' );

	/**
	 * Search words ('' for none).
	 *
	 * @var string
	 */
	public readonly string $search;

	/**
	 * Focus area slug ('' for all).
	 *
	 * @var string
	 */
	public readonly string $focus;

	/**
	 * Program type slug ('' for all).
	 *
	 * @var string
	 */
	public readonly string $type;

	/**
	 * One of SORTS.
	 *
	 * @var string
	 */
	public readonly string $sort;

	/**
	 * Whether closed programs are included.
	 *
	 * @var bool
	 */
	public readonly bool $include_closed;

	/**
	 * Constructor.
	 *
	 * @param string $search         Search words.
	 * @param string $focus          Focus area slug.
	 * @param string $type           Program type slug.
	 * @param string $sort           One of SORTS.
	 * @param bool   $include_closed Whether closed programs are included.
	 */
	public function __construct( string $search = '', string $focus = '', string $type = '', string $sort = 'deadline', bool $include_closed = false ) {
		$this->search         = $search;
		$this->focus          = $focus;
		$this->type           = $type;
		$this->sort           = in_array( $sort, self::SORTS, true ) ? $sort : self::SORTS[0];
		$this->include_closed = $include_closed;
	}

	/**
	 * The filters in the current address, cleaned. Unknown terms and
	 * sort options are ignored rather than showing no results.
	 *
	 * @return self
	 */
	public static function from_request(): self {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public, read-only filters.
		$read = static fn( string $key ): string => isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		// phpcs:enable

		$focus = sanitize_title( $read( 'focus' ) );
		$type  = sanitize_title( $read( 'type' ) );

		return new self(
			mb_substr( $read( 'q' ), 0, 100 ),
			'' !== $focus && term_exists( $focus, FocusArea::TAXONOMY ) ? $focus : '',
			'' !== $type && term_exists( $type, ProgramType::TAXONOMY ) ? $type : '',
			$read( 'sort' ),
			'1' === $read( 'closed' )
		);
	}

	/**
	 * Whether anything differs from the default listing.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return '' !== $this->search || '' !== $this->focus || '' !== $this->type || self::SORTS[0] !== $this->sort || $this->include_closed;
	}
}

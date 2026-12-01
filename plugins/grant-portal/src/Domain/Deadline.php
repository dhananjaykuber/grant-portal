<?php
/**
 * Deadline value object.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Domain;

use DateTimeImmutable;

/**
 * A program's application deadline, and how close it is.
 *
 *     $deadline = Deadline::from_meta( '2026-12-31 17:00:00' );
 *     $deadline->label();  // "Closes in 12 days"
 *     $deadline->state();  // DeadlineState::Open
 *
 * Immutable: both dates are fixed when the object is created.
 */
final class Deadline {

	/**
	 * Within this many days, the deadline counts as "closing soon".
	 *
	 * @var int
	 */
	private const CLOSING_SOON_DAYS = 7;

	/**
	 * Format used to store deadlines (see Meta\ProgramMeta::DEADLINE).
	 *
	 * @var string
	 */
	private const STORAGE_FORMAT = 'Y-m-d H:i:s';

	/**
	 * When applications close.
	 *
	 * @var DateTimeImmutable
	 */
	private readonly DateTimeImmutable $closes_at;

	/**
	 * The current time, passed in so tests can fix it.
	 *
	 * @var DateTimeImmutable
	 */
	private readonly DateTimeImmutable $now;

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable      $closes_at When applications close.
	 * @param DateTimeImmutable|null $now       Current time. Defaults to now, in the site's timezone.
	 */
	public function __construct( DateTimeImmutable $closes_at, ?DateTimeImmutable $now = null ) {
		$this->closes_at = $closes_at;
		$this->now       = $now ?? new DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Creates a deadline from the stored meta value, or null if empty or invalid.
	 *
	 * @param string $value Stored value, e.g. "2026-12-31 17:00:00".
	 * @return self|null
	 */
	public static function from_meta( string $value ): ?self {
		if ( '' === $value ) {
			return null;
		}

		$closes_at = DateTimeImmutable::createFromFormat( self::STORAGE_FORMAT, $value, wp_timezone() );

		return false === $closes_at ? null : new self( $closes_at );
	}

	/**
	 * When applications close.
	 *
	 * @return DateTimeImmutable
	 */
	public function closes_at(): DateTimeImmutable {
		return $this->closes_at;
	}

	/**
	 * Whether the deadline has passed.
	 *
	 * @return bool
	 */
	public function is_closed(): bool {
		return $this->now >= $this->closes_at;
	}

	/**
	 * Calendar days until the deadline: 0 = closes today. 0 once closed.
	 *
	 * @return int
	 */
	public function days_left(): int {
		if ( $this->is_closed() ) {
			return 0;
		}

		$today     = $this->now->setTime( 0, 0 );
		$close_day = $this->closes_at->setTime( 0, 0 );

		return (int) $today->diff( $close_day )->days;
	}

	/**
	 * Open, closing soon, or closed.
	 *
	 * @return DeadlineState
	 */
	public function state(): DeadlineState {
		if ( $this->is_closed() ) {
			return DeadlineState::Closed;
		}

		return $this->days_left() <= self::CLOSING_SOON_DAYS
			? DeadlineState::ClosingSoon
			: DeadlineState::Open;
	}

	/**
	 * Short text for cards: "Closes in 12 days", "Closes today", "Closed".
	 *
	 * @return string
	 */
	public function label(): string {
		if ( $this->is_closed() ) {
			return __( 'Closed', 'grant-portal' );
		}

		$days = $this->days_left();

		if ( 0 === $days ) {
			return __( 'Closes today', 'grant-portal' );
		}

		if ( 1 === $days ) {
			return __( 'Closes tomorrow', 'grant-portal' );
		}

		/* translators: %d: Number of days until the deadline. */
		return sprintf( _n( 'Closes in %d day', 'Closes in %d days', $days, 'grant-portal' ), $days );
	}

	/**
	 * Full date and time in the site's formats, e.g. "31 December 2026, 5:00 pm".
	 *
	 * @return string
	 */
	public function format_date(): string {
		$format = get_option( 'date_format' ) . ', ' . get_option( 'time_format' );

		return (string) wp_date( $format, $this->closes_at->getTimestamp() );
	}
}

<?php
/**
 * Application validator.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Applications;

use DateTimeImmutable;
use GrantPortal\Documents\StoredDocument;
use GrantPortal\Domain\Budget;
use GrantPortal\Domain\Money;

/**
 * Cleans and checks application values, using the rules in FormSchema.
 *
 * Two modes:
 * - DRAFT:  only checks what is filled in (lengths, formats), so a
 *           half-finished step can still be saved.
 * - SUBMIT: also checks that every required field is filled in, the
 *           budget is complete and within the program's maximum award,
 *           and the start date is not in the past.
 */
final class ApplicationValidator {

	/**
	 * Light checks, for saving a draft.
	 *
	 * @var string
	 */
	public const DRAFT = 'draft';

	/**
	 * Full checks, for submitting.
	 *
	 * @var string
	 */
	public const SUBMIT = 'submit';

	/**
	 * Phone numbers: digits, spaces, +, -, brackets; 7 to 20 characters.
	 *
	 * @var string
	 */
	private const PHONE_PATTERN = '/^[0-9+()\-\s]{7,20}$/';

	/**
	 * Form fields and rules.
	 *
	 * @var FormSchema
	 */
	private readonly FormSchema $schema;

	/**
	 * Constructor.
	 *
	 * @param FormSchema $schema Form fields and rules.
	 */
	public function __construct( FormSchema $schema ) {
		$this->schema = $schema;
	}

	/**
	 * Cleans submitted values. Unknown fields are dropped, and so are
	 * documents: they can only be changed through the upload endpoint.
	 *
	 * @param array<string, mixed> $input Submitted values, keyed by field name.
	 * @return array<string, mixed> Clean values, keyed by field name.
	 */
	public function clean( array $input ): array {
		$fields = $this->schema->fields();
		$clean  = array();

		foreach ( $input as $name => $value ) {
			if ( isset( $fields[ $name ] ) && 'file' !== $fields[ $name ]['type'] ) {
				$clean[ $name ] = $this->clean_value( (string) $fields[ $name ]['type'], $value );
			}
		}

		return $clean;
	}

	/**
	 * Checks clean values.
	 *
	 * @param array<string, mixed> $values    Clean values. In SUBMIT mode, pass every field.
	 * @param string               $mode      self::DRAFT or self::SUBMIT.
	 * @param Money                $max_award Program's maximum award (zero = no limit).
	 * @return array<string, string> Error messages keyed by field name; empty when valid.
	 */
	public function validate( array $values, string $mode, Money $max_award ): array {
		$errors = array();
		$strict = self::SUBMIT === $mode;

		foreach ( $this->schema->fields() as $name => $field ) {
			if ( ! array_key_exists( $name, $values ) ) {
				continue;
			}

			$error = $this->check_field( $field, $values[ $name ], $strict, $max_award );

			if ( '' !== $error ) {
				$errors[ $name ] = $error;
			}
		}

		return $errors;
	}

	/**
	 * Cleans one value according to its field type.
	 *
	 * @param string $type  Field type.
	 * @param mixed  $value Submitted value.
	 * @return mixed
	 */
	private function clean_value( string $type, mixed $value ): mixed {
		$text = is_scalar( $value ) ? trim( (string) $value ) : '';

		return match ( $type ) {
			'textarea' => sanitize_textarea_field( $text ),
			'url'      => esc_url_raw( $text ),
			'number'   => is_numeric( $text ) ? (int) $text : 0,
			'checkbox' => (bool) filter_var( $value, FILTER_VALIDATE_BOOLEAN ),
			'budget'   => Budget::from_array( $value )->to_array(),
			'date'     => $this->clean_date( $text ),
			default    => sanitize_text_field( $text ),
		};
	}

	/**
	 * Keeps a date only if it is a real "Y-m-d" date.
	 *
	 * @param string $value Submitted date.
	 * @return string
	 */
	private function clean_date( string $value ): string {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );

		return ( false !== $date && $date->format( 'Y-m-d' ) === $value ) ? $value : '';
	}

	/**
	 * Checks one field and returns its error message, or ''.
	 *
	 * @param array<string, mixed> $field     Field settings from FormSchema.
	 * @param mixed                $value     Clean value.
	 * @param bool                 $strict    Whether this is a submit check.
	 * @param Money                $max_award Program's maximum award.
	 * @return string
	 */
	private function check_field( array $field, mixed $value, bool $strict, Money $max_award ): string {
		$type = (string) $field['type'];

		if ( $this->is_empty( $type, $value ) ) {
			return ( $strict && ! empty( $field['required'] ) ) ? $this->required_message( $type ) : '';
		}

		if ( isset( $field['max_length'] ) && is_string( $value ) && mb_strlen( $value ) > (int) $field['max_length'] ) {
			/* translators: %d: Maximum number of characters. */
			return sprintf( __( 'Please keep this under %d characters.', 'grant-portal' ), (int) $field['max_length'] );
		}

		return match ( $type ) {
			'select' => ( isset( $field['options'][ $value ] ) ? '' : __( 'Please choose one of the options.', 'grant-portal' ) ),
			'url'    => ( false !== filter_var( $value, FILTER_VALIDATE_URL ) ? '' : __( 'Please enter a valid web address, starting with https://', 'grant-portal' ) ),
			'tel'    => ( preg_match( self::PHONE_PATTERN, (string) $value ) ? '' : __( 'Please enter a valid phone number.', 'grant-portal' ) ),
			'number' => $this->check_number( $field, (int) $value ),
			'date'   => $this->check_date( (string) $value, $strict ),
			'budget' => $this->check_budget( Budget::from_array( $value ), $field, $strict, $max_award ),
			default  => '',
		};
	}

	/**
	 * Whether a value counts as not filled in.
	 *
	 * @param string $type  Field type.
	 * @param mixed  $value Clean value.
	 * @return bool
	 */
	private function is_empty( string $type, mixed $value ): bool {
		return match ( $type ) {
			'number'   => 0 === $value,
			'checkbox' => true !== $value,
			'budget'   => ! is_array( $value ) || array() === $value,
			'file'     => ! StoredDocument::from_array( $value ) instanceof StoredDocument,
			default    => '' === $value,
		};
	}

	/**
	 * Message for a required field that is empty.
	 *
	 * @param string $type Field type.
	 * @return string
	 */
	private function required_message( string $type ): string {
		return match ( $type ) {
			'select'   => __( 'Please choose one of the options.', 'grant-portal' ),
			'checkbox' => __( 'Please tick this box to confirm.', 'grant-portal' ),
			'budget'   => __( 'Please add at least one budget line.', 'grant-portal' ),
			'file'     => __( 'Please upload this document.', 'grant-portal' ),
			default    => __( 'This field is required.', 'grant-portal' ),
		};
	}

	/**
	 * Checks a number is within its allowed range.
	 *
	 * @param array<string, mixed> $field Field settings.
	 * @param int                  $value Number.
	 * @return string
	 */
	private function check_number( array $field, int $value ): string {
		$min = (int) ( $field['min'] ?? PHP_INT_MIN );
		$max = (int) ( $field['max'] ?? PHP_INT_MAX );

		if ( $value < $min || $value > $max ) {
			/* translators: 1: Lowest allowed number, 2: Highest allowed number. */
			return sprintf( __( 'Please enter a number from %1$d to %2$d.', 'grant-portal' ), $min, $max );
		}

		return '';
	}

	/**
	 * When submitting, the start date cannot be in the past.
	 *
	 * @param string $value  Date, "Y-m-d".
	 * @param bool   $strict Whether this is a submit check.
	 * @return string
	 */
	private function check_date( string $value, bool $strict ): string {
		if ( $strict && $value < wp_date( 'Y-m-d' ) ) {
			return __( 'The start date cannot be in the past.', 'grant-portal' );
		}

		return '';
	}

	/**
	 * Checks the budget lines and total.
	 *
	 * @param Budget               $budget    The budget.
	 * @param array<string, mixed> $field     Field settings.
	 * @param bool                 $strict    Whether this is a submit check.
	 * @param Money                $max_award Program's maximum award (zero = no limit).
	 * @return string
	 */
	private function check_budget( Budget $budget, array $field, bool $strict, Money $max_award ): string {
		$max_lines = (int) ( $field['max_lines'] ?? Budget::MAX_LINES );

		if ( $budget->count() > $max_lines ) {
			/* translators: %d: Maximum number of budget lines. */
			return sprintf( __( 'A budget can have at most %d lines.', 'grant-portal' ), $max_lines );
		}

		if ( ! $strict ) {
			return '';
		}

		if ( ! $budget->is_complete() ) {
			return __( 'Please fill in the category, description and amount for every budget line.', 'grant-portal' );
		}

		if ( ! $max_award->is_zero() && $budget->total()->is_greater_than( $max_award ) ) {
			return sprintf(
				/* translators: 1: Budget total, 2: Program's maximum award. */
				__( 'Your total of %1$s is more than this program\'s maximum award of %2$s.', 'grant-portal' ),
				$budget->total()->format(),
				$max_award->format()
			);
		}

		return '';
	}
}

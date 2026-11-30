<?php
/**
 * Program meta fields.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Meta;

use DateTimeImmutable;
use GrantPortal\PostTypes\Program;

/**
 * Registers the extra fields stored on each program.
 *
 * Keys start with "_" so WordPress treats them as protected:
 * they are hidden from the classic Custom Fields box and can only
 * be edited by users allowed to edit the program (see can_edit()).
 */
final class ProgramMeta {

	/**
	 * Application deadline, stored as "Y-m-d H:i:s" in the site's timezone.
	 *
	 * @var string
	 */
	public const DEADLINE = '_gp_deadline';

	/**
	 * Total funding available for the program, in whole currency units.
	 *
	 * @var string
	 */
	public const BUDGET_TOTAL = '_gp_budget_total';

	/**
	 * Largest amount a single applicant can be awarded.
	 *
	 * @var string
	 */
	public const MAX_AWARD = '_gp_max_award';

	/**
	 * Who can apply, shown to visitors before they start an application.
	 *
	 * @var string
	 */
	public const ELIGIBILITY = '_gp_eligibility';

	/**
	 * Hooks the meta registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Registers every program field.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		foreach ( $this->get_fields() as $key => $args ) {
			register_post_meta(
				Program::POST_TYPE,
				$key,
				array_merge(
					array(
						'single'        => true,
						'show_in_rest'  => true,
						'auth_callback' => array( $this, 'can_edit' ),
					),
					$args
				)
			);
		}
	}

	/**
	 * Only users who can edit the program can change its fields.
	 *
	 * @param bool   $allowed  Whether the user can edit the field (ignored).
	 * @param string $meta_key Meta key being edited.
	 * @param int    $post_id  Program ID.
	 * @return bool
	 */
	public function can_edit( $allowed, $meta_key, $post_id ): bool {
		return current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Cleans a deadline value into "Y-m-d H:i:s", or "" if invalid.
	 *
	 * Accepts "2026-12-31 17:00:00", "2026-12-31T17:00" and similar.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_deadline( $value ): string {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return '';
		}

		$value = str_replace( 'T', ' ', trim( $value ) );

		foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i' ) as $format ) {
			$date = DateTimeImmutable::createFromFormat( $format, $value, wp_timezone() );

			if ( false !== $date ) {
				return $date->format( 'Y-m-d H:i:s' );
			}
		}

		return '';
	}

	/**
	 * Settings for each field, keyed by meta key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function get_fields(): array {
		return array(
			self::DEADLINE     => array(
				'type'              => 'string',
				'description'       => __( 'Application deadline.', 'grant-portal' ),
				'default'           => '',
				'sanitize_callback' => array( $this, 'sanitize_deadline' ),
			),
			self::BUDGET_TOTAL => array(
				'type'              => 'integer',
				'description'       => __( 'Total funding available.', 'grant-portal' ),
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
			self::MAX_AWARD    => array(
				'type'              => 'integer',
				'description'       => __( 'Maximum award per applicant.', 'grant-portal' ),
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
			self::ELIGIBILITY  => array(
				'type'              => 'string',
				'description'       => __( 'Eligibility rules.', 'grant-portal' ),
				'default'           => '',
				'sanitize_callback' => 'sanitize_textarea_field',
			),
		);
	}
}

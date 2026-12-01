<?php
/**
 * "Program details" block bindings source.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Bindings;

use GrantPortal\Applications\ApplyPage;
use GrantPortal\Domain\Deadline;
use GrantPortal\Domain\Money;
use GrantPortal\Meta\ProgramMeta;
use GrantPortal\PostTypes\Program;
use WP_Block;

/**
 * Lets core blocks (e.g. Paragraph) show a program's details, already formatted.
 *
 *     <!-- wp:paragraph {"metadata":{"bindings":{"content":{
 *         "source":"grant-portal/program","args":{"key":"max_award"}
 *     }}}} -->
 *
 * Keys: max_award ("Up to ₹5,00,000"), budget_total ("₹50,00,000"),
 * deadline ("31 December 2026, 5:00 pm"), eligibility (plain text),
 * apply_url (the application form, or the programs list once closed) and
 * apply_label ("Apply now" or "Applications closed"), for an Apply button:
 *
 *     <!-- wp:button {"metadata":{"bindings":{
 *         "url":{"source":"grant-portal/program","args":{"key":"apply_url"}},
 *         "text":{"source":"grant-portal/program","args":{"key":"apply_label"}}
 *     }}} -->
 *
 * Needed because the core "post meta" source shows raw values and
 * refuses protected keys (ours start with "_").
 */
final class ProgramDataSource {

	/**
	 * Source name used in block markup.
	 *
	 * @var string
	 */
	public const NAME = 'grant-portal/program';

	/**
	 * Hooks the source registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_source' ) );
	}

	/**
	 * Registers the source.
	 *
	 * @return void
	 */
	public function register_source(): void {
		register_block_bindings_source(
			self::NAME,
			array(
				'label'              => __( 'Program details', 'grant-portal' ),
				'get_value_callback' => array( $this, 'get_value' ),
				// Inside a Query Loop, tells us which program the block is showing.
				'uses_context'       => array( 'postId', 'postType' ),
			)
		);
	}

	/**
	 * Returns the formatted value for a key, or null to keep the block's own text.
	 *
	 * WordPress passes the value through wp_kses_post(), so plain text is returned.
	 *
	 * @param array<string, mixed> $source_args    Binding args, e.g. array( 'key' => 'max_award' ).
	 * @param WP_Block             $block_instance The block being rendered.
	 * @return string|null
	 */
	public function get_value( array $source_args, WP_Block $block_instance ): ?string {
		$post_id = (int) ( $block_instance->context['postId'] ?? get_the_ID() );

		if ( Program::POST_TYPE !== get_post_type( $post_id ) ) {
			return null;
		}

		return match ( $source_args['key'] ?? '' ) {
			'max_award'    => $this->get_max_award( $post_id ),
			'budget_total' => $this->get_budget_total( $post_id ),
			'deadline'     => $this->get_deadline( $post_id ),
			'eligibility'  => (string) get_post_meta( $post_id, ProgramMeta::ELIGIBILITY, true ),
			'apply_url'    => $this->is_open( $post_id ) ? ApplyPage::url_for( $post_id ) : (string) get_post_type_archive_link( Program::POST_TYPE ),
			'apply_label'  => $this->is_open( $post_id ) ? __( 'Apply now', 'grant-portal' ) : __( 'Applications closed', 'grant-portal' ),
			default        => null,
		};
	}

	/**
	 * "Up to ₹5,00,000", or "" if not set.
	 *
	 * @param int $post_id Program ID.
	 * @return string
	 */
	private function get_max_award( int $post_id ): string {
		$money = new Money( absint( get_post_meta( $post_id, ProgramMeta::MAX_AWARD, true ) ) );

		if ( $money->is_zero() ) {
			return '';
		}

		/* translators: %s: Amount, e.g. "₹5,00,000". */
		return sprintf( __( 'Up to %s', 'grant-portal' ), $money->format() );
	}

	/**
	 * "₹50,00,000", or "" if not set.
	 *
	 * @param int $post_id Program ID.
	 * @return string
	 */
	private function get_budget_total( int $post_id ): string {
		$money = new Money( absint( get_post_meta( $post_id, ProgramMeta::BUDGET_TOTAL, true ) ) );

		return $money->is_zero() ? '' : $money->format();
	}

	/**
	 * "31 December 2026, 5:00 pm", or "" if not set.
	 *
	 * @param int $post_id Program ID.
	 * @return string
	 */
	private function get_deadline( int $post_id ): string {
		$deadline = Deadline::from_meta( (string) get_post_meta( $post_id, ProgramMeta::DEADLINE, true ) );

		return null === $deadline ? '' : $deadline->format_date();
	}

	/**
	 * Whether the program is still taking applications.
	 *
	 * @param int $post_id Program ID.
	 * @return bool
	 */
	private function is_open( int $post_id ): bool {
		$deadline = Deadline::from_meta( (string) get_post_meta( $post_id, ProgramMeta::DEADLINE, true ) );

		return null !== $deadline && ! $deadline->is_closed();
	}
}

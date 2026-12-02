<?php
/**
 * Budget summary on the program REST response.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Rest;

use GrantPortal\Admin\ReviewPage;
use GrantPortal\Awards\ProgramSummaries;
use GrantPortal\PostTypes\Program;

/**
 * Adds a read-only "gp_summary" field to programs in the REST API, for
 * the block editor's Program details panel:
 *
 *     GET /wp/v2/gp_program/38?context=edit
 *     → { …, gp_summary: { budget: {…}, awards: 4, applications: 12, waiting: 3, queue_url: "…" } }
 *
 * Only people who can edit the program get it (null for everyone else),
 * so budgets are never exposed on the public API.
 */
final class ProgramSummaryField {

	/**
	 * Budget and application numbers.
	 *
	 * @var ProgramSummaries
	 */
	private readonly ProgramSummaries $summaries;

	/**
	 * Constructor.
	 *
	 * @param ProgramSummaries $summaries Budget and application numbers.
	 */
	public function __construct( ProgramSummaries $summaries ) {
		$this->summaries = $summaries;
	}

	/**
	 * Hooks into the REST API.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_field' ) );
	}

	/**
	 * Registers the field.
	 *
	 * @return void
	 */
	public function register_field(): void {
		register_rest_field(
			Program::POST_TYPE,
			'gp_summary',
			array(
				'get_callback' => array( $this, 'get' ),
				'schema'       => array(
					'description' => __( 'Budget used and applications received (editors only).', 'grant-portal' ),
					'type'        => array( 'object', 'null' ),
					'context'     => array( 'edit' ),
					'readonly'    => true,
				),
			)
		);
	}

	/**
	 * The summary, or null if the user cannot edit this program.
	 *
	 * @param array<string, mixed> $post Program as prepared for the response.
	 * @return array<string, mixed>|null
	 */
	public function get( array $post ): ?array {
		$id = (int) ( $post['id'] ?? 0 );

		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			return null;
		}

		return $this->summaries->to_array( $id ) + array(
			'queue_url' => ReviewPage::url( array( 'program' => $id ) ),
		);
	}
}

<?php
/**
 * Applications as spreadsheet rows.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Review;

use Generator;
use GrantPortal\Admin\ReviewPage;
use GrantPortal\Applications\ApplicationRepository;
use GrantPortal\Applications\FormSchema;
use GrantPortal\Awards\AwardRepository;
use GrantPortal\Domain\ApplicationStatus;
use GrantPortal\Meta\ApplicationMeta;

/**
 * Turns the review queue's applications into rows for a CSV file, with
 * the same filters and sorting as the queue (search, programs, statuses,
 * orderby, order).
 *
 * Rows come out in batches of 500 (a generator), so a file with 30,000
 * applications never needs them all in memory at once. Amounts are plain
 * numbers (690000, not "₹6,90,000") so spreadsheets can add them up.
 */
final class ApplicationExport {

	/**
	 * Applications loaded per batch.
	 *
	 * @var int
	 */
	private const BATCH = 500;

	/**
	 * Reads application data.
	 *
	 * @var ApplicationRepository
	 */
	private readonly ApplicationRepository $applications;

	/**
	 * The awards ledger.
	 *
	 * @var AwardRepository
	 */
	private readonly AwardRepository $awards;

	/**
	 * Form fields (for choice labels, e.g. "trust" → "Trust").
	 *
	 * @var FormSchema
	 */
	private readonly FormSchema $schema;

	/**
	 * Constructor.
	 *
	 * @param ApplicationRepository $applications Reads application data.
	 * @param AwardRepository       $awards       The awards ledger.
	 * @param FormSchema            $schema       Form fields.
	 */
	public function __construct( ApplicationRepository $applications, AwardRepository $awards, FormSchema $schema ) {
		$this->applications = $applications;
		$this->awards       = $awards;
		$this->schema       = $schema;
	}

	/**
	 * Column headings, in order.
	 *
	 * @return string[]
	 */
	public function headings(): array {
		return array(
			__( 'ID', 'grant-portal' ),
			__( 'Submitted', 'grant-portal' ),
			__( 'Program', 'grant-portal' ),
			__( 'Project', 'grant-portal' ),
			__( 'Organisation', 'grant-portal' ),
			__( 'Legal type', 'grant-portal' ),
			__( 'City and state', 'grant-portal' ),
			__( 'Applicant', 'grant-portal' ),
			__( 'Email', 'grant-portal' ),
			__( 'Phone', 'grant-portal' ),
			__( 'Status', 'grant-portal' ),
			__( 'Requested (INR)', 'grant-portal' ),
			__( 'Awarded (INR)', 'grant-portal' ),
			__( 'Awarded on', 'grant-portal' ),
			__( 'Average score', 'grant-portal' ),
			__( 'Reviews', 'grant-portal' ),
			__( 'Review started by', 'grant-portal' ),
			__( 'Review link', 'grant-portal' ),
		);
	}

	/**
	 * Every matching application, one row at a time.
	 *
	 * @param array{search: string, programs: int[], statuses: string[], orderby: string, order: string} $filters Queue filters.
	 * @return Generator<int, array<int, string|int|float>>
	 */
	public function rows( array $filters ): Generator {
		$page = 1;

		do {
			$found = $this->applications->search_reviewable(
				$filters + array(
					'page'     => $page,
					'per_page' => self::BATCH,
				)
			);

			$awards = $this->awards->for_applications( $found['ids'] );
			cache_users( array_map( fn( int $id ): int => $this->applications->applicant_id( $id ), $found['ids'] ) );

			foreach ( $found['ids'] as $id ) {
				yield $this->row( $id, $awards[ $id ] ?? null );
			}

			// Keep memory flat on big exports: forget this batch's cached posts and meta.
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}

			++$page;
		} while ( $page <= $found['pages'] );
	}

	/**
	 * One application as a row.
	 *
	 * @param int                                         $id    Application ID.
	 * @param array{amount: int, created_at: string}|null $award Its award, if any.
	 * @return array<int, string|int|float>
	 */
	private function row( int $id, ?array $award ): array {
		$status    = $this->applications->status( $id ) ?? ApplicationStatus::Submitted;
		$applicant = get_userdata( $this->applications->applicant_id( $id ) );
		$average   = $this->applications->review_average( $id );
		$started   = $this->applications->review_started( $id );
		$starter   = null === $started ? false : get_userdata( $started['user_id'] );

		return array(
			$id,
			$this->applications->submitted_at( $id ),
			html_entity_decode( get_the_title( $this->applications->program_id( $id ) ), ENT_QUOTES, 'UTF-8' ),
			$this->applications->project_title( $id ),
			$this->answer( $id, 'org_name' ),
			$this->choice_label( 'org_type', $this->answer( $id, 'org_type' ) ),
			$this->answer( $id, 'org_location' ),
			$applicant ? $applicant->display_name : '',
			$applicant ? $applicant->user_email : '',
			$this->answer( $id, 'org_phone' ),
			$status->label(),
			$this->applications->requested_amount( $id ),
			null === $award ? '' : $award['amount'],
			null === $award ? '' : $award['created_at'],
			null === $average['average'] ? '' : $average['average'],
			$average['count'],
			$starter ? $starter->display_name : '',
			ReviewPage::url( array( 'application' => $id ) ),
		);
	}

	/**
	 * A form answer as text.
	 *
	 * @param int    $id    Application ID.
	 * @param string $field Form field name.
	 * @return string
	 */
	private function answer( int $id, string $field ): string {
		return (string) get_post_meta( $id, ApplicationMeta::key( $field ), true );
	}

	/**
	 * The label for a choice ("trust" → "Trust"), or the value itself.
	 *
	 * @param string $field Form field name.
	 * @param string $value Stored value.
	 * @return string
	 */
	private function choice_label( string $field, string $value ): string {
		$options = $this->schema->fields()[ $field ]['options'] ?? array();

		return (string) ( $options[ $value ] ?? $value );
	}
}

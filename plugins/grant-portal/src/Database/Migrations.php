<?php
/**
 * Data migrations.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Database;

use GrantPortal\Applications\ApplicationRepository;
use GrantPortal\Applications\FormSchema;
use GrantPortal\Domain\ApplicationStatus;
use GrantPortal\Meta\ApplicationMeta;
use GrantPortal\PostTypes\Application;
use GrantPortal\Review\NoteRepository;
use GrantPortal\Review\ScoreRepository;

/**
 * Brings existing data up to date when the plugin is upgraded.
 * Runs on activation and through the Upgrader; every step is safe
 * to run more than once.
 */
final class Migrations {

	/**
	 * Runs every migration.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->fill_review_averages();
		$this->fill_search_excerpts();
		$this->fill_review_started();
	}

	/**
	 * Saves who started the review on applications reviewed before this
	 * was recorded (added in 0.4.1). Taken from the history: the
	 * newest "changed the status to Under review" entry by a staff member.
	 *
	 * @return void
	 */
	private function fill_review_started(): void {
		$applications = new ApplicationRepository( new FormSchema() );
		$notes        = new NoteRepository();
		$marker       = '"' . ApplicationStatus::UnderReview->label() . '"';

		$ids = get_posts(
			array(
				'post_type'      => Application::POST_TYPE,
				// Every status a review has passed through: under review, or decided since.
				'post_status'    => array(
					ApplicationStatus::UnderReview->value,
					ApplicationStatus::NeedsRevision->value,
					ApplicationStatus::Awarded->value,
					ApplicationStatus::Declined->value,
				),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		foreach ( $ids as $id ) {
			if ( null !== $applications->review_started( (int) $id ) ) {
				continue;
			}

			// Newest first.
			foreach ( $notes->for_application( (int) $id ) as $note ) {
				if ( $note['is_system'] && $note['author_id'] && str_contains( $note['body'], $marker ) ) {
					$applications->save_review_started( (int) $id, $note['author_id'], $note['created_at'] );
					break;
				}
			}
		}
	}

	/**
	 * Saves each application's average score and review count as meta,
	 * so the review queue can sort by score (added in 0.3.1).
	 *
	 * @return void
	 */
	private function fill_review_averages(): void {
		foreach ( ( new ScoreRepository() )->averages() as $application_id => $average ) {
			update_post_meta( $application_id, ApplicationMeta::AVERAGE_SCORE, $average['average'] );
			update_post_meta( $application_id, ApplicationMeta::REVIEW_COUNT, $average['count'] );
		}
	}

	/**
	 * Copies each application's organisation name into its excerpt, so the
	 * review queue's search finds applications by organisation (added in 0.3.1).
	 *
	 * @return void
	 */
	private function fill_search_excerpts(): void {
		$ids = get_posts(
			array(
				'post_type'      => Application::POST_TYPE,
				'post_status'    => ApplicationRepository::reviewable_statuses(),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		foreach ( $ids as $id ) {
			$organisation = (string) get_post_meta( (int) $id, ApplicationMeta::key( 'org_name' ), true );

			if ( '' !== $organisation && get_post_field( 'post_excerpt', (int) $id ) !== $organisation ) {
				wp_update_post(
					array(
						'ID'           => (int) $id,
						'post_excerpt' => $organisation,
					)
				);
			}
		}
	}
}

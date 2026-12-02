<?php
/**
 * Application repository.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Applications;

use GrantPortal\Documents\StoredDocument;
use GrantPortal\Domain\ApplicationStatus;
use GrantPortal\Meta\ApplicationMeta;
use GrantPortal\PostTypes\Application;
use WP_Error;

/**
 * Reads and saves applications. The only class that talks to the
 * database (posts and post meta) about applications.
 *
 * It does not check rules or permissions: ApplicationService does that.
 */
final class ApplicationRepository {

	/**
	 * Form fields.
	 *
	 * @var FormSchema
	 */
	private readonly FormSchema $schema;

	/**
	 * Constructor.
	 *
	 * @param FormSchema $schema Form fields.
	 */
	public function __construct( FormSchema $schema ) {
		$this->schema = $schema;
	}

	/**
	 * All of an applicant's applications, most recently changed first.
	 *
	 * @param int $user_id Applicant ID.
	 * @return int[] Application IDs.
	 */
	public function for_applicant( int $user_id ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Application::POST_TYPE,
					'post_status'    => array_map( static fn( ApplicationStatus $status ): string => $status->value, ApplicationStatus::cases() ),
					'author'         => $user_id,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'fields'         => 'ids',
					'posts_per_page' => 100,
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * Statuses staff can review: everything except Draft.
	 *
	 * @return string[]
	 */
	public static function reviewable_statuses(): array {
		$statuses = array_filter(
			ApplicationStatus::cases(),
			static fn( ApplicationStatus $status ): bool => ApplicationStatus::Draft !== $status
		);

		return array_values( array_map( static fn( ApplicationStatus $status ): string => $status->value, $statuses ) );
	}

	/**
	 * How many applications each program has, by status (drafts left out),
	 * in one query (for the Programs list).
	 *
	 * @param int[] $program_ids Program IDs.
	 * @return array<int, array<string, int>> Status => count, keyed by program ID.
	 */
	public function counts_by_program( array $program_ids ): array {
		global $wpdb;

		$program_ids = array_values( array_filter( array_map( 'intval', $program_ids ) ) );

		if ( ! $program_ids ) {
			return array();
		}

		$statuses = self::reviewable_statuses();
		$ids_in   = implode( ',', array_fill( 0, count( $program_ids ), '%d' ) );
		$st_in    = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		// One placeholder per value, passed with "..."; $ids_in / $st_in are only "%d,…" / "%s,…".
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A grouped count WP_Query cannot do; one query per screen.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT CAST(pm.meta_value AS UNSIGNED) AS program_id, p.post_status, COUNT(*) AS total
				FROM %i p
				INNER JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = %s
				WHERE p.post_type = %s AND p.post_status IN ($st_in) AND CAST(pm.meta_value AS UNSIGNED) IN ($ids_in)
				GROUP BY program_id, p.post_status",
				$wpdb->posts,
				$wpdb->postmeta,
				ApplicationMeta::PROGRAM_ID,
				Application::POST_TYPE,
				...$statuses,
				...$program_ids
			),
			ARRAY_A
		);
		// phpcs:enable

		$counts = array();

		foreach ( $rows as $row ) {
			$counts[ (int) $row['program_id'] ][ (string) $row['post_status'] ] = (int) $row['total'];
		}

		return $counts;
	}

	/**
	 * One page of reviewable applications. Searching, filtering, sorting and
	 * counting all happen in the database, so this stays fast with any number
	 * of applications. Meta for the returned page is loaded in one go.
	 *
	 * @param array{page: int, per_page: int, search: string, programs: int[], statuses: string[], orderby: string, order: string} $query What to find.
	 * @return array{ids: int[], total: int, pages: int}
	 */
	public function search_reviewable( array $query ): array {
		$statuses = array_values( array_intersect( $query['statuses'], self::reviewable_statuses() ) );
		$args     = array(
			'post_type'      => Application::POST_TYPE,
			'post_status'    => $statuses ? $statuses : self::reviewable_statuses(),
			'posts_per_page' => $query['per_page'],
			'paged'          => $query['page'],
			'order'          => 'asc' === $query['order'] ? 'ASC' : 'DESC',
		);

		if ( '' !== $query['search'] ) {
			$args['s'] = $query['search'];
		}

		$meta_query = array();

		if ( $query['programs'] ) {
			$meta_query['program'] = array(
				'key'     => ApplicationMeta::PROGRAM_ID,
				'value'   => $query['programs'],
				'compare' => 'IN',
				'type'    => 'NUMERIC',
			);
		}

		// Sorting by a meta value: an EXISTS / NOT EXISTS pair keeps
		// applications that do not have the value yet (e.g. not scored).
		$sort_keys = array(
			'submitted' => array( ApplicationMeta::SUBMITTED_AT, 'DATETIME' ),
			'requested' => array( ApplicationMeta::REQUESTED_AMOUNT, 'NUMERIC' ),
			'score'     => array( ApplicationMeta::AVERAGE_SCORE, 'DECIMAL(5,2)' ),
		);

		if ( isset( $sort_keys[ $query['orderby'] ] ) ) {
			[ $key, $type ]       = $sort_keys[ $query['orderby'] ];
			$meta_query['sorted'] = array(
				'relation'   => 'OR',
				'sort_value' => array(
					'key'     => $key,
					'compare' => 'EXISTS',
					'type'    => $type,
				),
				array(
					'key'     => $key,
					'compare' => 'NOT EXISTS',
				),
			);
			$args['orderby']      = array(
				'sort_value' => $args['order'],
				'ID'         => $args['order'],
			);
		} else {
			$args['orderby'] = 'title' === $query['orderby'] ? 'title' : 'modified';
		}

		if ( $meta_query ) {
			$args['meta_query'] = array( 'relation' => 'AND' ) + $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Indexed meta keys, one page at a time.
		}

		$found = new \WP_Query( $args );

		// A page past the end returns no rows, and WordPress then reports 0 found.
		// Count again from page 1 so the screen can move to the real last page.
		if ( ! $found->posts && $args['paged'] > 1 ) {
			$found = new \WP_Query(
				array_merge(
					$args,
					array(
						'paged'  => 1,
						'fields' => 'ids',
					)
				)
			);

			return array(
				'ids'   => array(),
				'total' => (int) $found->found_posts,
				'pages' => (int) $found->max_num_pages,
			);
		}

		return array(
			'ids'   => array_map( static fn( \WP_Post $post ): int => $post->ID, $found->posts ),
			'total' => (int) $found->found_posts,
			'pages' => (int) $found->max_num_pages,
		);
	}

	/**
	 * How many applications are in each reviewable status (one cheap query).
	 *
	 * @return array<string, int> Keyed by status value.
	 */
	public function count_by_status(): array {
		$counts = (array) wp_count_posts( Application::POST_TYPE );
		$result = array();

		foreach ( self::reviewable_statuses() as $status ) {
			$result[ $status ] = (int) ( $counts[ $status ] ?? 0 );
		}

		return $result;
	}

	/**
	 * Saves the average review score and number of reviews.
	 *
	 * @param int   $id      Application ID.
	 * @param float $average Average total out of 100.
	 * @param int   $count   Number of reviews.
	 * @return void
	 */
	public function save_review_average( int $id, float $average, int $count ): void {
		update_post_meta( $id, ApplicationMeta::AVERAGE_SCORE, $average );
		update_post_meta( $id, ApplicationMeta::REVIEW_COUNT, $count );
	}

	/**
	 * The saved average score and number of reviews (null average if none).
	 *
	 * @param int $id Application ID.
	 * @return array{average: float|null, count: int}
	 */
	public function review_average( int $id ): array {
		$count = absint( get_post_meta( $id, ApplicationMeta::REVIEW_COUNT, true ) );

		return array(
			'average' => $count ? (float) get_post_meta( $id, ApplicationMeta::AVERAGE_SCORE, true ) : null,
			'count'   => $count,
		);
	}

	/**
	 * Records who started the review, and when.
	 *
	 * @param int    $id      Application ID.
	 * @param int    $user_id Staff member.
	 * @param string $when    "Y-m-d H:i:s" (site time); now if empty.
	 * @return void
	 */
	public function save_review_started( int $id, int $user_id, string $when = '' ): void {
		update_post_meta( $id, ApplicationMeta::REVIEW_STARTED_BY, $user_id );
		update_post_meta( $id, ApplicationMeta::REVIEW_STARTED_AT, '' !== $when ? $when : current_time( 'mysql' ) );
	}

	/**
	 * Who started the review, and when (null if nobody has).
	 *
	 * @param int $id Application ID.
	 * @return array{user_id: int, at: string}|null
	 */
	public function review_started( int $id ): ?array {
		$user_id = absint( get_post_meta( $id, ApplicationMeta::REVIEW_STARTED_BY, true ) );

		return $user_id ? array(
			'user_id' => $user_id,
			'at'      => (string) get_post_meta( $id, ApplicationMeta::REVIEW_STARTED_AT, true ),
		) : null;
	}

	/**
	 * Records who last changed the status.
	 *
	 * @param int $id      Application ID.
	 * @param int $user_id Staff member.
	 * @return void
	 */
	public function save_status_changed_by( int $id, int $user_id ): void {
		update_post_meta( $id, ApplicationMeta::STATUS_CHANGED_BY, $user_id );
	}

	/**
	 * Who last changed the status (0 if unknown, or the applicant submitted).
	 *
	 * @param int $id Application ID.
	 * @return int User ID.
	 */
	public function status_changed_by( int $id ): int {
		return absint( get_post_meta( $id, ApplicationMeta::STATUS_CHANGED_BY, true ) );
	}

	/**
	 * Saves the amount awarded (a copy of the awards ledger row, for lists).
	 *
	 * @param int $id     Application ID.
	 * @param int $amount Whole rupees.
	 * @return void
	 */
	public function save_awarded_amount( int $id, int $amount ): void {
		update_post_meta( $id, ApplicationMeta::AWARDED_AMOUNT, $amount );
	}

	/**
	 * The amount awarded (0 if not awarded).
	 *
	 * @param int $id Application ID.
	 * @return int Whole rupees.
	 */
	public function awarded_amount( int $id ): int {
		return absint( get_post_meta( $id, ApplicationMeta::AWARDED_AMOUNT, true ) );
	}

	/**
	 * Staff's message to the applicant ('' if none).
	 *
	 * @param int $id Application ID.
	 * @return string
	 */
	public function feedback( int $id ): string {
		return (string) get_post_meta( $id, ApplicationMeta::FEEDBACK, true );
	}

	/**
	 * Saves staff's message to the applicant.
	 *
	 * @param int    $id      Application ID.
	 * @param string $message Message ('' removes it).
	 * @return void
	 */
	public function save_feedback( int $id, string $message ): void {
		if ( '' === $message ) {
			delete_post_meta( $id, ApplicationMeta::FEEDBACK );
			return;
		}

		update_post_meta( $id, ApplicationMeta::FEEDBACK, $message );
	}

	/**
	 * The project title the applicant typed ('' until set).
	 *
	 * @param int $id Application ID.
	 * @return string
	 */
	public function project_title( int $id ): string {
		return (string) get_post_meta( $id, ApplicationMeta::key( 'title' ), true );
	}

	/**
	 * When it was submitted, "Y-m-d H:i:s" in the site's timezone ('' if not yet).
	 *
	 * @param int $id Application ID.
	 * @return string
	 */
	public function submitted_at( int $id ): string {
		return (string) get_post_meta( $id, ApplicationMeta::SUBMITTED_AT, true );
	}

	/**
	 * The applicant's application for a program, if they have one.
	 *
	 * @param int $user_id    Applicant ID.
	 * @param int $program_id Program ID.
	 * @return int|null Application ID.
	 */
	public function find_for_applicant( int $user_id, int $program_id ): ?int {
		$ids = get_posts(
			array(
				'post_type'      => Application::POST_TYPE,
				'post_status'    => array_map( static fn( ApplicationStatus $status ): string => $status->value, ApplicationStatus::cases() ),
				'author'         => $user_id,
				'meta_key'       => ApplicationMeta::PROGRAM_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One applicant's posts only: small.
				'meta_value'     => $program_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One applicant's posts only: small.
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);

		return $ids ? (int) $ids[0] : null;
	}

	/**
	 * Creates a new draft application.
	 *
	 * @param int                  $user_id    Applicant ID.
	 * @param int                  $program_id Program ID.
	 * @param array<string, mixed> $values     Starting values, keyed by field name.
	 * @return int|WP_Error Application ID.
	 */
	public function create_draft( int $user_id, int $program_id, array $values = array() ): int|WP_Error {
		$id = wp_insert_post(
			array(
				'post_type'   => Application::POST_TYPE,
				'post_status' => ApplicationStatus::Draft->value,
				'post_author' => $user_id,
				'post_title'  => $this->title_for( '', $program_id ),
				'meta_input'  => array( ApplicationMeta::PROGRAM_ID => $program_id ),
			),
			true
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$this->save_values( $id, $values );

		return $id;
	}

	/**
	 * Whether the ID is an application.
	 *
	 * @param int $id Post ID.
	 * @return bool
	 */
	public function exists( int $id ): bool {
		return Application::POST_TYPE === get_post_type( $id );
	}

	/**
	 * The applicant (post author).
	 *
	 * @param int $id Application ID.
	 * @return int
	 */
	public function applicant_id( int $id ): int {
		return (int) get_post_field( 'post_author', $id );
	}

	/**
	 * The program it is for.
	 *
	 * @param int $id Application ID.
	 * @return int
	 */
	public function program_id( int $id ): int {
		return absint( get_post_meta( $id, ApplicationMeta::PROGRAM_ID, true ) );
	}

	/**
	 * Current status, or null if it is not one of ours.
	 *
	 * @param int $id Application ID.
	 * @return ApplicationStatus|null
	 */
	public function status( int $id ): ?ApplicationStatus {
		return ApplicationStatus::tryFrom( (string) get_post_status( $id ) );
	}

	/**
	 * Every form field's stored value, keyed by field name.
	 *
	 * @param int $id Application ID.
	 * @return array<string, mixed>
	 */
	public function get_values( int $id ): array {
		$values = array();

		foreach ( $this->schema->fields() as $name => $field ) {
			$value = get_post_meta( $id, ApplicationMeta::key( $name ), true );

			$values[ $name ] = match ( $field['type'] ) {
				'number'   => (int) $value,
				'checkbox' => (bool) $value,
				'budget'   => is_array( $value ) ? $value : array(),
				'file'     => is_array( $value ) ? $value : array(),
				default    => (string) $value,
			};
		}

		return $values;
	}

	/**
	 * Saves clean values. Only the given fields change.
	 *
	 * @param int                  $id     Application ID.
	 * @param array<string, mixed> $values Clean values, keyed by field name.
	 * @return void
	 */
	public function save_values( int $id, array $values ): void {
		foreach ( $values as $name => $value ) {
			update_post_meta( $id, ApplicationMeta::key( (string) $name ), $value );
		}

		$post = array( 'ID' => $id );

		// The post title follows the project title, for the admin list and search.
		if ( array_key_exists( 'title', $values ) ) {
			$post['post_title'] = $this->title_for( (string) $values['title'], $this->program_id( $id ) );
		}

		// The (otherwise unused) excerpt holds the organisation name, so
		// WordPress's own search finds applications by organisation too.
		if ( array_key_exists( 'org_name', $values ) ) {
			$post['post_excerpt'] = (string) $values['org_name'];
		}

		if ( count( $post ) > 1 ) {
			wp_update_post( $post );
		}
	}

	/**
	 * Names of the document fields, e.g. "tax_certificate".
	 *
	 * @return string[]
	 */
	public function document_fields(): array {
		return array_keys( array_filter( $this->schema->fields(), static fn( array $field ): bool => 'file' === $field['type'] ) );
	}

	/**
	 * The document uploaded for a field, if any.
	 *
	 * @param int    $id    Application ID.
	 * @param string $field Document field name.
	 * @return StoredDocument|null
	 */
	public function get_document( int $id, string $field ): ?StoredDocument {
		return StoredDocument::from_array( get_post_meta( $id, ApplicationMeta::key( $field ), true ) );
	}

	/**
	 * Saves a document's details for a field.
	 *
	 * @param int            $id       Application ID.
	 * @param string         $field    Document field name.
	 * @param StoredDocument $document The document.
	 * @return void
	 */
	public function save_document( int $id, string $field, StoredDocument $document ): void {
		update_post_meta( $id, ApplicationMeta::key( $field ), $document->to_array() );
	}

	/**
	 * Removes a document's details from a field.
	 *
	 * @param int    $id    Application ID.
	 * @param string $field Document field name.
	 * @return void
	 */
	public function delete_document( int $id, string $field ): void {
		delete_post_meta( $id, ApplicationMeta::key( $field ) );
	}

	/**
	 * Saves the budget total.
	 *
	 * @param int $id     Application ID.
	 * @param int $amount Total in whole rupees.
	 * @return void
	 */
	public function save_requested_amount( int $id, int $amount ): void {
		update_post_meta( $id, ApplicationMeta::REQUESTED_AMOUNT, $amount );
	}

	/**
	 * The budget total.
	 *
	 * @param int $id Application ID.
	 * @return int
	 */
	public function requested_amount( int $id ): int {
		return absint( get_post_meta( $id, ApplicationMeta::REQUESTED_AMOUNT, true ) );
	}

	/**
	 * Changes the status.
	 *
	 * @param int               $id     Application ID.
	 * @param ApplicationStatus $status New status.
	 * @return void
	 */
	public function set_status( int $id, ApplicationStatus $status ): void {
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => $status->value,
			)
		);
	}

	/**
	 * Records when the application was submitted (site timezone).
	 *
	 * @param int $id Application ID.
	 * @return void
	 */
	public function mark_submitted_now( int $id ): void {
		update_post_meta( $id, ApplicationMeta::SUBMITTED_AT, current_time( 'mysql' ) );
	}

	/**
	 * Admin list title: the project title, or a placeholder until it is set.
	 *
	 * @param string $project_title Project title.
	 * @param int    $program_id    Program ID.
	 * @return string
	 */
	private function title_for( string $project_title, int $program_id ): string {
		if ( '' !== $project_title ) {
			return $project_title;
		}

		/* translators: %s: Program name. */
		return sprintf( __( 'Application for %s', 'grant-portal' ), get_the_title( $program_id ) );
	}
}

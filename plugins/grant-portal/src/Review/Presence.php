<?php
/**
 * Who is looking at which application right now.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Review;

use GrantPortal\Applications\ApplicationRepository;
use GrantPortal\Domain\ApplicationStatus;
use GrantPortal\Rest\RegistrationEndpoint;
use GrantPortal\Users\Roles;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Live updates for the reviewer workspace, through the WordPress
 * Heartbeat API (the same one behind "X is currently editing this post").
 *
 * Every 15 seconds, each open workspace sends:
 *
 *     gp_review: { viewing: 55, queue: [55, 56, …] }
 *
 * and gets back:
 *
 *     gp_review: {
 *         viewing: { id: 55, viewers: ["Asha"], status: "gp_under_review",
 *                    status_label: "Under review", changed_by: "Asha", changed_by_me: false },
 *         queue:   { "55": ["Asha"], … }
 *     }
 *
 * Who is viewing an application is kept in a short-lived transient:
 * user ID => last seen. Leaving (Back, closing the tab) calls
 *
 *     DELETE /grant-portal/v1/review/applications/{id}/presence
 *
 * straight away; anyone not seen for a minute counts as gone anyway.
 * This only informs; it never blocks anyone (decisions are protected
 * by the lock in ReviewService).
 */
final class Presence {

	/**
	 * Seconds after the last heartbeat before someone counts as gone.
	 *
	 * @var int
	 */
	private const ACTIVE_FOR = 60;

	/**
	 * Most applications a queue may ask about in one heartbeat.
	 *
	 * @var int
	 */
	private const MAX_QUEUE = 100;

	/**
	 * Reads application data.
	 *
	 * @var ApplicationRepository
	 */
	private readonly ApplicationRepository $applications;

	/**
	 * Constructor.
	 *
	 * @param ApplicationRepository $applications Reads application data.
	 */
	public function __construct( ApplicationRepository $applications ) {
		$this->applications = $applications;
	}

	/**
	 * Hooks into the Heartbeat API.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'heartbeat_received', array( $this, 'receive' ), 10, 2 );
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	/**
	 * DELETE …/review/applications/{id}/presence: "I left this application".
	 *
	 * @return void
	 */
	public function register_route(): void {
		register_rest_route(
			RegistrationEndpoint::NAMESPACE,
			'/review/applications/(?P<id>\\d+)/presence',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'leave' ),
				'permission_callback' => static fn(): bool => current_user_can( Roles::CAP_REVIEW ),
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
				),
			)
		);
	}

	/**
	 * Forgets the current user on an application.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public function leave( WP_REST_Request $request ): WP_REST_Response {
		$this->forget( (int) $request['id'], get_current_user_id() );

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Answers the workspace's heartbeat.
	 *
	 * @param array<string, mixed> $response Heartbeat response so far.
	 * @param array<string, mixed> $data     Data sent by the browser.
	 * @return array<string, mixed>
	 */
	public function receive( array $response, array $data ): array {
		if ( empty( $data['gp_review'] ) || ! is_array( $data['gp_review'] ) || ! current_user_can( Roles::CAP_REVIEW ) ) {
			return $response;
		}

		$sent    = $data['gp_review'];
		$user_id = get_current_user_id();
		$viewing = absint( $sent['viewing'] ?? 0 );
		$queue   = array_slice( array_filter( array_map( 'absint', (array) ( $sent['queue'] ?? array() ) ) ), 0, self::MAX_QUEUE );
		$reply   = array();

		if ( $viewing && $this->is_reviewable( $viewing ) ) {
			$this->remember( $viewing, $user_id );

			$status     = $this->applications->status( $viewing ) ?? ApplicationStatus::Submitted;
			$changed_by = $this->applications->status_changed_by( $viewing );

			$reply['viewing'] = array(
				'id'            => $viewing,
				'viewers'       => $this->names( $viewing, $user_id ),
				'status'        => $status->value,
				'status_label'  => $status->label(),
				'changed_by'    => $changed_by ? $this->name( $changed_by ) : '',
				'changed_by_me' => $changed_by === $user_id,
			);
		}

		if ( $queue ) {
			$reply['queue'] = array();

			foreach ( $queue as $id ) {
				$names = $this->names( $id, $user_id );

				if ( $names ) {
					$reply['queue'][ (string) $id ] = $names;
				}
			}
		}

		$response['gp_review'] = $reply;

		return $response;
	}

	/**
	 * Marks the user as viewing the application now.
	 *
	 * @param int $application_id Application ID.
	 * @param int $user_id        User ID.
	 * @return void
	 */
	private function remember( int $application_id, int $user_id ): void {
		$seen             = $this->active( $application_id );
		$seen[ $user_id ] = time();

		set_transient( $this->key( $application_id ), $seen, 2 * self::ACTIVE_FOR );
	}

	/**
	 * Marks the user as no longer viewing the application.
	 *
	 * @param int $application_id Application ID.
	 * @param int $user_id        User ID.
	 * @return void
	 */
	private function forget( int $application_id, int $user_id ): void {
		$seen = $this->active( $application_id );

		if ( isset( $seen[ $user_id ] ) ) {
			unset( $seen[ $user_id ] );
			set_transient( $this->key( $application_id ), $seen, 2 * self::ACTIVE_FOR );
		}
	}

	/**
	 * Users seen on the application within the last minute.
	 *
	 * @param int $application_id Application ID.
	 * @return array<int, int> Last-seen time keyed by user ID.
	 */
	private function active( int $application_id ): array {
		$seen  = get_transient( $this->key( $application_id ) );
		$since = time() - self::ACTIVE_FOR;

		return array_filter(
			is_array( $seen ) ? $seen : array(),
			static fn( $time ): bool => (int) $time >= $since
		);
	}

	/**
	 * Names of the other people viewing the application.
	 *
	 * @param int $application_id Application ID.
	 * @param int $except         The current user, left out.
	 * @return string[]
	 */
	private function names( int $application_id, int $except ): array {
		$names = array();

		foreach ( array_keys( $this->active( $application_id ) ) as $user_id ) {
			if ( (int) $user_id !== $except ) {
				$name = $this->name( (int) $user_id );

				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
		}

		return $names;
	}

	/**
	 * A user's display name ('' if the user no longer exists).
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private function name( int $user_id ): string {
		$user = get_userdata( $user_id );

		return $user ? $user->display_name : '';
	}

	/**
	 * Whether the ID is an application staff may see (not a draft).
	 *
	 * @param int $application_id Application ID.
	 * @return bool
	 */
	private function is_reviewable( int $application_id ): bool {
		$status = $this->applications->exists( $application_id ) ? $this->applications->status( $application_id ) : null;

		return null !== $status && ApplicationStatus::Draft !== $status;
	}

	/**
	 * Transient name for an application's viewers.
	 *
	 * @param int $application_id Application ID.
	 * @return string
	 */
	private function key( int $application_id ): string {
		return 'gp_viewers_' . $application_id;
	}
}

<?php
/**
 * Application meta fields.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Meta;

use GrantPortal\PostTypes\Application;

/**
 * Registers the extra fields stored on each application.
 *
 * More fields (proposal answers, budget lines) are added in later steps.
 */
final class ApplicationMeta {

	/**
	 * ID of the program this application is for.
	 *
	 * @var string
	 */
	public const PROGRAM_ID = '_gp_program_id';

	/**
	 * Hooks the meta registration into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Registers every application field.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		register_post_meta(
			Application::POST_TYPE,
			self::PROGRAM_ID,
			array(
				'type'              => 'integer',
				'description'       => __( 'Program this application is for.', 'grant-portal' ),
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'auth_callback'     => array( $this, 'can_edit' ),
			)
		);
	}

	/**
	 * Only users who can edit the application can change its fields.
	 *
	 * @param bool   $allowed  Whether the user can edit the field (ignored).
	 * @param string $meta_key Meta key being edited.
	 * @param int    $post_id  Application ID.
	 * @return bool
	 */
	public function can_edit( $allowed, $meta_key, $post_id ): bool {
		return current_user_can( 'edit_post', (int) $post_id );
	}
}

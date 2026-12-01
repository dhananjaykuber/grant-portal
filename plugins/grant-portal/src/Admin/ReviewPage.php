<?php
/**
 * Applications → Review admin page.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Admin;

use GrantPortal\PostTypes\Application;
use GrantPortal\Users\Roles;

/**
 * The reviewer workspace, under the Applications menu.
 *
 * For now this is a placeholder; the real workspace (reading proposals,
 * scoring, notes) is built in a later step.
 *
 * It also fixes a WordPress limitation: when a menu has only one item,
 * WordPress blocks it for users who cannot edit blog posts (reviewers,
 * program managers). This page gives the Applications menu a second item.
 */
final class ReviewPage {

	/**
	 * Page slug, used in the URL: admin.php?page=gp-review.
	 *
	 * @var string
	 */
	public const SLUG = 'gp-review';

	/**
	 * Hooks the page into the admin menu.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
	}

	/**
	 * Adds the page under Applications.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . Application::POST_TYPE,
			__( 'Review Applications', 'grant-portal' ),
			__( 'Review', 'grant-portal' ),
			Roles::CAP_REVIEW,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Outputs the page.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Review Applications', 'grant-portal' ); ?></h1>
			<p><?php esc_html_e( 'The review workspace is coming soon. Here you will read proposals, score them against the rubric and leave internal notes.', 'grant-portal' ); ?></p>
		</div>
		<?php
	}
}

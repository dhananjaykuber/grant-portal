<?php
/**
 * Applications → Review admin page.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Admin;

use GrantPortal\Core\Assets;
use GrantPortal\PostTypes\Application;
use GrantPortal\Rest\RegistrationEndpoint;
use GrantPortal\Rest\ReviewEndpoint;
use GrantPortal\Users\Roles;

/**
 * The reviewer workspace, under the Applications menu.
 *
 * The page itself is an empty container; the React app built from
 * assets/js/review-workspace.js fills it in and talks to Rest\ReviewEndpoint.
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
	 * Built script and stylesheet name: build/js|css/review-workspace.*.
	 *
	 * @var string
	 */
	private const ASSET = 'review-workspace';

	/**
	 * Loads built scripts and styles.
	 *
	 * @var Assets
	 */
	private readonly Assets $assets;

	/**
	 * The page's hook name, set when the page is added. Used to load
	 * the workspace's files on this page only.
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param Assets $assets Loads built scripts and styles.
	 */
	public function __construct( Assets $assets ) {
		$this->assets = $assets;
	}

	/**
	 * The workspace's address, with optional queue settings
	 * (the same keys the workspace keeps in the address: program, status, …).
	 *
	 *     ReviewPage::url( array( 'program' => 38 ) )
	 *     → …/wp-admin/edit.php?post_type=gp_application&page=gp-review&program=38
	 *
	 * @param array<string, int|string> $args Queue settings.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => Application::POST_TYPE,
					'page'      => self::SLUG,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Hooks the page into the admin menu.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the page under Applications.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$this->hook_suffix = (string) add_submenu_page(
			'edit.php?post_type=' . Application::POST_TYPE,
			__( 'Review Applications', 'grant-portal' ),
			__( 'Review', 'grant-portal' ),
			Roles::CAP_REVIEW,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Loads the workspace app and WordPress's component styles, on this page only.
	 *
	 * @param string $hook_suffix Current admin page's hook name.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'wp-components' );
		$this->assets->enqueue_style( self::ASSET, array( 'wp-components' ) );
		$this->assets->enqueue_script( self::ASSET );

		// Live updates (who else is viewing, status changes): Review\Presence.
		wp_enqueue_script( 'heartbeat' );
	}

	/**
	 * Outputs the container the React app fills in.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<div class="wrap">
			<div
				id="gp-review-workspace"
				data-rest-path="<?php echo esc_attr( RegistrationEndpoint::NAMESPACE . ReviewEndpoint::ROUTE ); ?>"
				data-can-decide="<?php echo current_user_can( Roles::CAP_AWARD ) ? '1' : '0'; ?>"
				data-export-url="<?php echo current_user_can( Roles::CAP_AWARD ) ? esc_url( ExportDownload::url() ) : ''; ?>"
			>
				<p><?php esc_html_e( 'Loading the review workspace…', 'grant-portal' ); ?></p>
			</div>
		</div>
		<?php
	}
}

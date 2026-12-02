<?php
/**
 * Private document storage.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Documents;

use WP_Error;

/**
 * Keeps uploaded documents where no web address can reach them.
 *
 * - Folder: outside the public web folder when possible
 *   (…/app/grant-portal-private, next to …/app/public), otherwise
 *   inside uploads/ with "deny" rules. Override with the
 *   GRANT_PORTAL_PRIVATE_DIR constant in wp-config.php.
 * - File names: 32 random characters, so they cannot be guessed.
 * - Files are only ever sent through DocumentsEndpoint, after a
 *   permission check.
 */
final class DocumentStorage {

	/**
	 * Stored names: 32 hex characters and an allowed extension.
	 *
	 * @var string
	 */
	private const NAME_PATTERN = '/^[a-f0-9]{32}\.(pdf|jpg|jpeg|png)$/';

	/**
	 * Folder, with trailing slash.
	 *
	 * @var string
	 */
	private readonly string $dir;

	/**
	 * Constructor.
	 *
	 * @param string|null $dir Folder to use. Default: default_dir().
	 */
	public function __construct( ?string $dir = null ) {
		$this->dir = trailingslashit( $dir ?? self::default_dir() );
	}

	/**
	 * The private folder: outside the web root when it is writable.
	 *
	 * @return string
	 */
	public static function default_dir(): string {
		if ( defined( 'GRANT_PORTAL_PRIVATE_DIR' ) ) {
			return (string) constant( 'GRANT_PORTAL_PRIVATE_DIR' );
		}

		// realpath() first: ABSPATH can end in "/./" (e.g. under WP-CLI), and
		// dirname() of that would point inside the web root instead of above it.
		$web_root         = realpath( ABSPATH );
		$outside_web_root = false === $web_root ? '' : dirname( $web_root );

		if ( '' !== $outside_web_root && wp_is_writable( $outside_web_root ) ) {
			return $outside_web_root . '/grant-portal-private';
		}

		return wp_upload_dir()['basedir'] . '/grant-portal-private';
	}

	/**
	 * Moves an uploaded file into the private folder under a random name.
	 *
	 * @param string $tmp_path  PHP's temporary upload path ($_FILES[…]['tmp_name']).
	 * @param string $extension Allowed extension, e.g. "pdf".
	 * @return string|WP_Error Stored file name.
	 */
	public function store( string $tmp_path, string $extension ): string|WP_Error {
		if ( ! is_uploaded_file( $tmp_path ) ) {
			return new WP_Error( 'grant_portal_not_uploaded', __( 'The file could not be uploaded. Please try again.', 'grant-portal' ) );
		}

		if ( ! $this->prepare_folder() ) {
			return new WP_Error( 'grant_portal_storage', __( 'Documents cannot be saved right now. Please contact us.', 'grant-portal' ) );
		}

		$name = bin2hex( random_bytes( 16 ) ) . '.' . $extension;

		if ( ! move_uploaded_file( $tmp_path, $this->dir . $name ) ) {
			return new WP_Error( 'grant_portal_storage', __( 'The file could not be saved. Please try again.', 'grant-portal' ) );
		}

		return $name;
	}

	/**
	 * Full path of a stored file, or null if the name is not a valid stored name
	 * (protects against paths like "../../wp-config.php").
	 *
	 * @param string $name Stored file name.
	 * @return string|null
	 */
	public function path( string $name ): ?string {
		if ( ! preg_match( self::NAME_PATTERN, $name ) ) {
			return null;
		}

		$path = $this->dir . $name;

		return is_readable( $path ) ? $path : null;
	}

	/**
	 * Deletes a stored file.
	 *
	 * @param string $name Stored file name.
	 * @return void
	 */
	public function delete( string $name ): void {
		$path = $this->path( $name );

		if ( null !== $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Creates the folder, with "deny" files in case it is inside the web root.
	 *
	 * @return bool Whether the folder is ready.
	 */
	private function prepare_folder(): bool {
		if ( ! wp_mkdir_p( $this->dir ) ) {
			return false;
		}

		$guards = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "Require all denied\nDeny from all\n",
			'web.config' => '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>',
		);

		foreach ( $guards as $file => $contents ) {
			if ( ! file_exists( $this->dir . $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small guard file in our own folder.
				file_put_contents( $this->dir . $file, $contents );
			}
		}

		return wp_is_writable( $this->dir );
	}
}

<?php
/**
 * CSV download of applications.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Admin;

use GrantPortal\Applications\ApplicationRepository;
use GrantPortal\Review\ApplicationExport;
use GrantPortal\Review\ReviewService;
use GrantPortal\Users\Roles;

/**
 * Sends the review queue's applications as a CSV file:
 *
 *     URL: wp-admin/admin-post.php?action=gp_export_applications&_wpnonce=…
 *         &search=water&program=38&status=gp_awarded,gp_under_review&orderby=score&order=desc
 *
 * It takes the same filters as the queue's address. A normal link, so the
 * browser downloads the file. Only program managers and admins: the file
 * holds applicants' emails and phone numbers.
 *
 * Safety for spreadsheets: a cell starting with = + - @ (or a tab or
 * carriage return) gets a leading apostrophe, so Excel or Sheets show it
 * as text instead of running it as a formula ("CSV injection"). Plain
 * numbers such as phone numbers ("+91 98765 43210") are left alone.
 */
final class ExportDownload {

	/**
	 * The admin-post action, and the nonce action.
	 *
	 * @var string
	 */
	public const ACTION = 'gp_export_applications';

	/**
	 * Builds the rows.
	 *
	 * @var ApplicationExport
	 */
	private readonly ApplicationExport $export;

	/**
	 * Constructor.
	 *
	 * @param ApplicationExport $export Builds the rows.
	 */
	public function __construct( ApplicationExport $export ) {
		$this->export = $export;
	}

	/**
	 * Hooks into admin-post.php.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'download' ) );
	}

	/**
	 * The download address (without filters; the workspace adds them).
	 *
	 * @return string
	 */
	public static function url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
	}

	/**
	 * Checks access, then streams the file.
	 *
	 * @return void
	 */
	public function download(): void {
		if ( ! current_user_can( Roles::CAP_AWARD ) ) {
			wp_die( esc_html__( 'You are not allowed to export applications.', 'grant-portal' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$filters = $this->filters();

		// Big exports can take a while; don't let PHP stop half-way.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Long download.
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $this->filename( $filters ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming to the browser.

		// Byte order mark: tells Excel the file is UTF-8 (₹, names in any script).
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming.
		fputcsv( $out, $this->export->headings(), ',', '"', '' );

		foreach ( $this->export->rows( $filters ) as $row ) {
			fputcsv( $out, array_map( array( $this, 'safe_cell' ), $row ), ',', '"', '' );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming.
		exit;
	}

	/**
	 * Makes a cell safe to open in a spreadsheet (see class docs).
	 * Numbers are left as they are.
	 *
	 * @param string|int|float $value Cell value.
	 * @return string|int|float
	 */
	public function safe_cell( string|int|float $value ): string|int|float {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		if ( ! in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return $value;
		}

		// Phone numbers and other plain numbers ("+91 98765 43210", "-500") cannot
		// call functions (that needs letters), so they stay as they are.
		if ( 1 === preg_match( '/^[+\-]?[0-9 ().\-]+$/', $value ) ) {
			return $value;
		}

		return "'" . $value;
	}

	/**
	 * The queue filters from the address, cleaned. Same names as the
	 * workspace's address: search, program, status (comma-separated), orderby, order.
	 *
	 * @return array{search: string, programs: int[], statuses: string[], orderby: string, order: string}
	 */
	private function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Checked in download().
		$read = static fn( string $key ): string => isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : '';
		// phpcs:enable

		$list    = static fn( string $value ): array => array_filter( array_map( 'trim', explode( ',', $value ) ) );
		$orderby = $read( 'orderby' );

		return array(
			'search'   => $read( 'search' ),
			'programs' => array_values( array_filter( array_map( 'absint', $list( $read( 'program' ) ) ) ) ),
			'statuses' => array_values( array_intersect( $list( $read( 'status' ) ), ApplicationRepository::reviewable_statuses() ) ),
			'orderby'  => in_array( $orderby, ReviewService::SORTABLE, true ) ? $orderby : 'submitted',
			'order'    => 'asc' === $read( 'order' ) ? 'asc' : 'desc',
		);
	}

	/**
	 * "applications-rural-education-innovation-grant-2027-2026-12-02.csv",
	 * or "applications-2026-12-02.csv" for several or all programs.
	 *
	 * @param array{programs: int[]} $filters Queue filters.
	 * @return string
	 */
	private function filename( array $filters ): string {
		$name = 'applications';

		if ( 1 === count( $filters['programs'] ) ) {
			$slug = (string) get_post_field( 'post_name', $filters['programs'][0] );
			$name = '' !== $slug ? $name . '-' . $slug : $name;
		}

		return sanitize_file_name( $name . '-' . wp_date( 'Y-m-d' ) . '.csv' );
	}
}

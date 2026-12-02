<?php
/**
 * Document links.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Documents;

use GrantPortal\Rest\ApplicationsEndpoint;
use GrantPortal\Rest\RegistrationEndpoint;

/**
 * Builds the link that opens a document:
 * /wp-json/grant-portal/v1/applications/{id}/documents/{field}?_wpnonce=…
 *
 * The link goes through DocumentsEndpoint, which checks who is asking
 * before sending the file. The nonce lets a normal link (an <a> tag)
 * prove the logged-in user, as the REST API requires.
 */
final class DocumentUrls {

	/**
	 * Link to open a document.
	 *
	 * @param int    $application_id Application ID.
	 * @param string $field          Document field name.
	 * @return string
	 */
	public static function download( int $application_id, string $field ): string {
		$route = sprintf( '%s%s/%d/documents/%s', RegistrationEndpoint::NAMESPACE, ApplicationsEndpoint::ROUTE, $application_id, $field );

		return add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( $route ) );
	}
}

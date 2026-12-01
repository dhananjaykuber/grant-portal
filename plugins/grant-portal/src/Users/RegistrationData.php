<?php
/**
 * Registration form data.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Users;

/**
 * What someone typed into the registration form, cleaned.
 *
 * Immutable value object: created once from the request, then only read.
 * The password is kept exactly as typed (never sanitised), so special
 * characters in passwords keep working.
 */
final class RegistrationData {

	/**
	 * First name.
	 *
	 * @var string
	 */
	private readonly string $first_name;

	/**
	 * Last name.
	 *
	 * @var string
	 */
	private readonly string $last_name;

	/**
	 * Organisation name.
	 *
	 * @var string
	 */
	private readonly string $organisation;

	/**
	 * Email address.
	 *
	 * @var string
	 */
	private readonly string $email;

	/**
	 * Password, exactly as typed.
	 *
	 * @var string
	 */
	private readonly string $password;

	/**
	 * Constructor.
	 *
	 * @param string $first_name   First name.
	 * @param string $last_name    Last name.
	 * @param string $organisation Organisation name.
	 * @param string $email        Email address.
	 * @param string $password     Password, exactly as typed.
	 */
	public function __construct( string $first_name, string $last_name, string $organisation, string $email, string $password ) {
		$this->first_name   = $first_name;
		$this->last_name    = $last_name;
		$this->organisation = $organisation;
		$this->email        = $email;
		$this->password     = $password;
	}

	/**
	 * Creates the object from submitted fields, cleaning each one.
	 *
	 * Expects unslashed values, as the REST API provides them
	 * ($request->get_params()). Do not pass $_POST directly.
	 *
	 * @param array<string, mixed> $request Submitted fields.
	 * @return self
	 */
	public static function from_request( array $request ): self {
		return new self(
			sanitize_text_field( (string) ( $request['first_name'] ?? '' ) ),
			sanitize_text_field( (string) ( $request['last_name'] ?? '' ) ),
			sanitize_text_field( (string) ( $request['organisation'] ?? '' ) ),
			sanitize_email( (string) ( $request['email'] ?? '' ) ),
			(string) ( $request['password'] ?? '' )
		);
	}

	/**
	 * First name.
	 *
	 * @return string
	 */
	public function first_name(): string {
		return $this->first_name;
	}

	/**
	 * Last name.
	 *
	 * @return string
	 */
	public function last_name(): string {
		return $this->last_name;
	}

	/**
	 * Organisation name.
	 *
	 * @return string
	 */
	public function organisation(): string {
		return $this->organisation;
	}

	/**
	 * Email address.
	 *
	 * @return string
	 */
	public function email(): string {
		return $this->email;
	}

	/**
	 * Password, exactly as typed.
	 *
	 * @return string
	 */
	public function password(): string {
		return $this->password;
	}

	/**
	 * Values to put back into the form after an error. Never the password.
	 *
	 * @return array<string, string>
	 */
	public function to_form_values(): array {
		return array(
			'first_name'   => $this->first_name,
			'last_name'    => $this->last_name,
			'organisation' => $this->organisation,
			'email'        => $this->email,
		);
	}
}

<?php
/**
 * Stored document value object.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Documents;

/**
 * An uploaded document, as saved in the application's meta:
 * the private stored file name, plus what the applicant sees.
 *
 * The stored file name never leaves the server: to_public() only
 * gives the original name, type, size, date and a download link.
 */
final class StoredDocument {

	/**
	 * Random file name on disk, e.g. "9f2c…e1.pdf".
	 *
	 * @var string
	 */
	private readonly string $file;

	/**
	 * Original file name, e.g. "registration.pdf".
	 *
	 * @var string
	 */
	private readonly string $name;

	/**
	 * MIME type, e.g. "application/pdf".
	 *
	 * @var string
	 */
	private readonly string $type;

	/**
	 * Size in bytes.
	 *
	 * @var int
	 */
	private readonly int $size;

	/**
	 * When it was uploaded, "Y-m-d H:i:s" in the site's timezone.
	 *
	 * @var string
	 */
	private readonly string $uploaded_at;

	/**
	 * Constructor.
	 *
	 * @param string $file        Random file name on disk.
	 * @param string $name        Original file name.
	 * @param string $type        MIME type.
	 * @param int    $size        Size in bytes.
	 * @param string $uploaded_at Upload time.
	 */
	public function __construct( string $file, string $name, string $type, int $size, string $uploaded_at ) {
		$this->file        = $file;
		$this->name        = $name;
		$this->type        = $type;
		$this->size        = $size;
		$this->uploaded_at = $uploaded_at;
	}

	/**
	 * Recreates a document from saved meta, or null if there is none.
	 *
	 * @param mixed $data Saved meta value.
	 * @return self|null
	 */
	public static function from_array( mixed $data ): ?self {
		if ( ! is_array( $data ) || empty( $data['file'] ) ) {
			return null;
		}

		return new self(
			(string) $data['file'],
			(string) ( $data['name'] ?? '' ),
			(string) ( $data['type'] ?? '' ),
			(int) ( $data['size'] ?? 0 ),
			(string) ( $data['uploaded_at'] ?? '' )
		);
	}

	/**
	 * Random file name on disk.
	 *
	 * @return string
	 */
	public function file(): string {
		return $this->file;
	}

	/**
	 * Original file name.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * MIME type.
	 *
	 * @return string
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * Everything to save in meta.
	 *
	 * @return array{file: string, name: string, type: string, size: int, uploaded_at: string}
	 */
	public function to_array(): array {
		return array(
			'file'        => $this->file,
			'name'        => $this->name,
			'type'        => $this->type,
			'size'        => $this->size,
			'uploaded_at' => $this->uploaded_at,
		);
	}

	/**
	 * What the browser may see: no stored file name, plus a download link.
	 *
	 * @param string $download_url Link that checks permission before sending the file.
	 * @return array{name: string, type: string, size: int, uploaded_at: string, url: string}
	 */
	public function to_public( string $download_url ): array {
		return array(
			'name'        => $this->name,
			'type'        => $this->type,
			'size'        => $this->size,
			'uploaded_at' => $this->uploaded_at,
			'url'         => $download_url,
		);
	}
}

<?php
/**
 * Media management.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

use MadaCommerce\Core\Business_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Lists, uploads and deletes the images of the catalogue.
 *
 * @since 0.1.0
 */
final class Media_Service {

	/**
	 * Accepted image types.
	 */
	public const ALLOWED_TYPES = array( 'image/jpeg', 'image/png', 'image/webp' );

	/**
	 * Default size limit of an upload, in bytes, before the server limit applies.
	 */
	public const MAX_SIZE = 10 * MB_IN_BYTES;

	/**
	 * Media store.
	 *
	 * @var Media_Store
	 */
	private Media_Store $store;

	/**
	 * Constructor.
	 *
	 * @param Media_Store $store Media store.
	 */
	public function __construct( Media_Store $store ) {
		$this->store = $store;
	}

	/**
	 * Lists the visible media.
	 *
	 * @param int        $page     Page number.
	 * @param int        $per_page Page size.
	 * @param int[]|null $only_ids  Only these media, when given.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function list_media( int $page, int $per_page, ?array $only_ids = null ): array {
		return $this->store->query_media( $page, $per_page, $only_ids );
	}

	/**
	 * Returns a visible media.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the media does not exist or is not visible.
	 */
	public function get_media( int $id ): array {
		$media = $this->store->get_media( $id );
		if ( null === $media ) {
			throw Business_Error::not_found( 'media' );
		}

		return $media;
	}

	/**
	 * Largest accepted upload, in bytes: the MadaCommerce limit, lowered to the server limit when it is smaller.
	 *
	 * @return int
	 */
	public function max_size(): int {
		/**
		 * Filters the largest image MadaCommerce accepts, in bytes. The server limit still applies.
		 *
		 * @since 0.1.0
		 *
		 * @param int $max_size Size in bytes. Default 10 MB.
		 */
		$limit  = (int) apply_filters( 'madacommerce_media_max_size', self::MAX_SIZE );
		$server = $this->store->server_upload_limit();

		return $server > 0 ? min( $limit, $server ) : $limit;
	}

	/**
	 * Uploads an image.
	 *
	 * @param mixed                $file  Uploaded file, as PHP describes it in `$_FILES`.
	 * @param array<string, mixed> $input Other request fields (`alt_text`).
	 * @return array<string, mixed> Created media.
	 * @throws Business_Error When the file or the fields are refused.
	 */
	public function upload( $file, array $input ): array {
		$errors = array();

		$alt_text = '';
		if ( array_key_exists( 'alt_text', $input ) ) {
			if ( null !== $input['alt_text'] && ! is_string( $input['alt_text'] ) ) {
				$errors['alt_text'][] = __( 'This field must be text.', 'mada-commerce' );
			} else {
				$alt_text = sanitize_text_field( (string) $input['alt_text'] );
			}
		}

		$error = is_array( $file ) && isset( $file['error'] ) && is_int( $file['error'] ) ? $file['error'] : null;

		if ( null === $error || UPLOAD_ERR_NO_FILE === $error || ! is_string( $file['tmp_name'] ?? null ) || ! is_string( $file['name'] ?? null ) ) {
			$errors['file'][] = __( 'Send one image in the "file" field.', 'mada-commerce' );
		} elseif ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			throw $this->too_large();
		} elseif ( UPLOAD_ERR_OK !== $error ) {
			$errors['file'][] = __( 'The upload failed. Try again.', 'mada-commerce' );
		}

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		$size = is_int( $file['size'] ?? null ) ? $file['size'] : (int) @filesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing file is handled as an empty one.
		if ( $size > $this->max_size() ) {
			throw $this->too_large();
		}

		$type = $this->store->detect_image_type( $file['tmp_name'], $file['name'] );
		if ( null === $type || ! in_array( $type, self::ALLOWED_TYPES, true ) ) {
			throw Business_Error::media_refused(
				'media_type_not_allowed',
				__( 'Only JPEG, PNG and WebP images are accepted.', 'mada-commerce' )
			);
		}

		return $this->get_media( $this->store->create_media( $file, $alt_text ) );
	}

	/**
	 * Deletes a media that is not used anywhere on the site.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 * @throws Business_Error When the media does not exist, is not visible or is still used.
	 */
	public function delete_media( int $id ): void {
		$this->get_media( $id );

		if ( $this->store->is_used( $id ) ) {
			throw Business_Error::conflict(
				'media_in_use',
				__( 'This image is still used on the site. Remove it from the products, categories and pages that use it first.', 'mada-commerce' )
			);
		}

		$this->store->delete_media( $id );
	}

	/**
	 * Error for a file over the size limit.
	 *
	 * @return Business_Error
	 */
	private function too_large(): Business_Error {
		return Business_Error::media_refused(
			'media_too_large',
			sprintf(
				/* translators: %s: size limit, for example "10 MB". */
				__( 'The image is too large. The limit is %s.', 'mada-commerce' ),
				size_format( $this->max_size() )
			)
		);
	}
}

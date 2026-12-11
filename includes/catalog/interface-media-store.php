<?php
/**
 * Media storage contract.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

use MadaCommerce\Core\Business_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the images of the catalogue.
 *
 * Only two kinds of media are visible to MadaCommerce: images uploaded through MadaCommerce, and images already used
 * by the catalogue (products, variations, categories). Other media of the site are never exposed.
 *
 * A media record is an array with `id`, `url`, `thumbnail_url`, `width`, `height`, `alt_text`, `mime_type` and
 * `date_created` (ISO 8601, UTC).
 *
 * @since 0.1.0
 */
interface Media_Store {

	/**
	 * Returns a visible media.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string, mixed>|null Record, or null when the media does not exist or is not visible.
	 */
	public function get_media( int $id ): ?array;

	/**
	 * Returns one page of visible media, newest first.
	 *
	 * @param int        $page     Page number.
	 * @param int        $per_page Page size.
	 * @param int[]|null $only_ids  Only these media, when given. Media that are not visible are left out.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query_media( int $page, int $per_page, ?array $only_ids = null ): array;

	/**
	 * Returns whether an attachment is a visible image, which products and categories may use.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public function is_available_image( int $id ): bool;

	/**
	 * Largest upload the server accepts, in bytes.
	 *
	 * @return int
	 */
	public function server_upload_limit(): int;

	/**
	 * Detects the image type from the file content, not from the name sent by the client.
	 *
	 * @param string $path     Temporary file path.
	 * @param string $filename Original file name.
	 * @return string|null MIME type, or null when the file is not a recognised image.
	 */
	public function detect_image_type( string $path, string $filename ): ?string;

	/**
	 * Stores an uploaded image in the media library and marks it as uploaded through MadaCommerce.
	 *
	 * @param array<string, mixed> $file     Checked upload (`name`, `type`, `tmp_name`, `error`, `size`).
	 * @param string               $alt_text Alternative text.
	 * @return int Attachment ID.
	 * @throws Business_Error When WordPress cannot store the file.
	 */
	public function create_media( array $file, string $alt_text ): int;

	/**
	 * Returns whether an attachment is referenced anywhere on the site.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public function is_used( int $id ): bool;

	/**
	 * Deletes an attachment and its files permanently.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	public function delete_media( int $id ): void;
}

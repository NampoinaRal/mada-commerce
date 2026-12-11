<?php
/**
 * Catalogue media storage.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Catalog\Media_Store;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Visibility and usage must be exact at the time of the request.

/**
 * Stores catalogue images in the WordPress media library.
 *
 * Knows where WooCommerce keeps product images (`_thumbnail_id`, `_product_image_gallery`) and category images
 * (`thumbnail_id` term meta).
 *
 * @since 0.1.0
 */
final class WooCommerce_Media_Store implements Media_Store {

	/**
	 * Attachment meta marking an upload through MadaCommerce.
	 */
	public const ORIGIN_META  = '_madacommerce_media_origin';
	public const ORIGIN_VALUE = 'madacommerce';

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Attachment ID.
	 * @return array<string, mixed>|null
	 */
	public function get_media( int $id ): ?array {
		return $this->is_available_image( $id ) ? $this->record( $id ) : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int        $page     Page number.
	 * @param int        $per_page Page size.
	 * @param int[]|null $only_ids  Only these media, when given.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query_media( int $page, int $per_page, ?array $only_ids = null ): array {
		$ids = array_values( array_unique( array_merge( $this->catalog_image_ids(), $this->uploaded_ids() ) ) );
		if ( null !== $only_ids ) {
			$ids = array_values( array_intersect( $ids, $only_ids ) );
		}

		if ( array() === $ids ) {
			return array(
				'items' => array(),
				'total' => 0,
			);
		}

		$query = new WP_Query(
			array(
				'post_type'           => 'attachment',
				'post_status'         => 'inherit',
				'post_mime_type'      => 'image',
				'post__in'            => $ids,
				'orderby'             => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'posts_per_page'      => $per_page,
				'paged'               => $page,
				'fields'              => 'ids',
				'ignore_sticky_posts' => true,
			)
		);

		$page_ids = array_map( 'intval', $query->posts );
		// One query for the posts and one for the metadata of the page, instead of two per image.
		_prime_post_caches( $page_ids, false, true );

		return array(
			'items' => array_map( array( $this, 'record' ), $page_ids ),
			'total' => (int) $query->found_posts,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public function is_available_image( int $id ): bool {
		if ( 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) {
			return false;
		}

		return self::ORIGIN_VALUE === get_post_meta( $id, self::ORIGIN_META, true ) || $this->is_catalog_image( $id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return int
	 */
	public function server_upload_limit(): int {
		return (int) wp_max_upload_size();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $path     Temporary file path.
	 * @param string $filename Original file name.
	 * @return string|null
	 */
	public function detect_image_type( string $path, string $filename ): ?string {
		if ( ! is_file( $path ) ) {
			return null;
		}

		$type = wp_get_image_mime( $path );

		return is_string( $type ) && '' !== $type ? $type : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $file     Checked upload.
	 * @param string               $alt_text Alternative text.
	 * @return int
	 * @throws Business_Error When WordPress cannot store the file.
	 */
	public function create_media( array $file, string $alt_text ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$overrides = array( 'test_form' => false );

		// Same as the WordPress media endpoint: the test suite cannot produce real HTTP uploads.
		if ( defined( 'DIR_TESTDATA' ) && DIR_TESTDATA ) {
			$overrides['action'] = 'wp_handle_mock_upload';
		}

		$upload = wp_handle_upload( $file, $overrides );

		if ( isset( $upload['error'] ) || ! isset( $upload['file'], $upload['url'], $upload['type'] ) ) {
			throw Business_Error::validation( array( 'file' => array( (string) ( $upload['error'] ?? __( 'The upload failed. Try again.', 'mada-commerce' ) ) ) ) );
		}

		$id = wp_insert_attachment(
			array(
				'post_mime_type' => $upload['type'],
				'post_title'     => sanitize_text_field( (string) pathinfo( $upload['file'], PATHINFO_FILENAME ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
				'guid'           => $upload['url'],
			),
			$upload['file'],
			0,
			true
		);

		if ( is_wp_error( $id ) ) {
			wp_delete_file( $upload['file'] );
			throw Business_Error::validation( array( 'file' => array( $id->get_error_message() ) ) );
		}

		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		update_post_meta( $id, self::ORIGIN_META, self::ORIGIN_VALUE );

		if ( '' !== $alt_text ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt_text );
		}

		return (int) $id;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Checks featured images of any content, product galleries, images of terms, the site icon and logo, and
	 * references in content (image blocks, `wp-image-{id}` classes and file URLs). When in doubt, the media counts
	 * as used.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public function is_used( int $id ): bool {
		global $wpdb;

		if ( in_array( $id, array( (int) get_option( 'site_icon' ), (int) get_option( 'site_logo' ), (int) get_theme_mod( 'custom_logo' ) ), true ) ) {
			return true;
		}

		$featured = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value = %s AND p.post_type <> 'revision' LIMIT 1",
				(string) $id
			)
		);

		$gallery = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery' AND FIND_IN_SET(%s, meta_value) LIMIT 1",
				(string) $id
			)
		);

		$term = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->termmeta} WHERE meta_key = 'thumbnail_id' AND meta_value = %s LIMIT 1",
				(string) $id
			)
		);

		return null !== $featured || null !== $gallery || null !== $term || $this->is_in_content( $id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	public function delete_media( int $id ): void {
		wp_delete_attachment( $id, true );
	}

	/**
	 * Converts an attachment to a media record.
	 *
	 * @param int $id Attachment ID.
	 * @return array<string, mixed>
	 */
	public function record( int $id ): array {
		$post     = get_post( $id );
		$metadata = wp_get_attachment_metadata( $id );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$url      = wp_get_attachment_url( $id );
		$thumb    = wp_get_attachment_image_url( $id, 'thumbnail' );

		return array(
			'id'            => $id,
			'url'           => is_string( $url ) ? $url : null,
			'thumbnail_url' => is_string( $thumb ) ? $thumb : ( is_string( $url ) ? $url : null ),
			'width'         => isset( $metadata['width'] ) ? (int) $metadata['width'] : null,
			'height'        => isset( $metadata['height'] ) ? (int) $metadata['height'] : null,
			'alt_text'      => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'mime_type'     => (string) get_post_mime_type( $id ),
			'date_created'  => $post instanceof WP_Post && '0000-00-00 00:00:00' !== $post->post_date_gmt
				? gmdate( 'Y-m-d\TH:i:s\Z', (int) strtotime( $post->post_date_gmt . ' UTC' ) )
				: null,
		);
	}

	/**
	 * Returns whether the catalogue uses an image: product or variation image, product gallery, category image.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	private function is_catalog_image( int $id ): bool {
		global $wpdb;

		$product = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE p.post_type IN ('product', 'product_variation') AND p.post_status <> 'auto-draft'
				AND ( ( pm.meta_key = '_thumbnail_id' AND pm.meta_value = %s )
					OR ( pm.meta_key = '_product_image_gallery' AND FIND_IN_SET(%s, pm.meta_value) ) )
				LIMIT 1",
				(string) $id,
				(string) $id
			)
		);

		if ( null !== $product ) {
			return true;
		}

		return null !== $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
				WHERE tt.taxonomy = 'product_cat' AND tm.meta_key = 'thumbnail_id' AND tm.meta_value = %s LIMIT 1",
				(string) $id
			)
		);
	}

	/**
	 * IDs of the images the catalogue uses.
	 *
	 * @return int[]
	 */
	private function catalog_image_ids(): array {
		global $wpdb;

		$featured = $wpdb->get_col(
			"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.post_type IN ('product', 'product_variation') AND p.post_status <> 'auto-draft' AND pm.meta_key = '_thumbnail_id'"
		);

		$galleries = $wpdb->get_col(
			"SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.post_type = 'product' AND p.post_status <> 'auto-draft' AND pm.meta_key = '_product_image_gallery' AND pm.meta_value <> ''"
		);

		$categories = $wpdb->get_col(
			"SELECT DISTINCT tm.meta_value FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
			WHERE tt.taxonomy = 'product_cat' AND tm.meta_key = 'thumbnail_id'"
		);

		$ids = array_merge( $featured, $categories );
		foreach ( $galleries as $gallery ) {
			$ids = array_merge( $ids, explode( ',', (string) $gallery ) );
		}

		return array_values( array_filter( array_unique( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * IDs of the attachments uploaded through MadaCommerce.
	 *
	 * @return int[]
	 */
	private function uploaded_ids(): array {
		global $wpdb;

		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
					self::ORIGIN_META,
					self::ORIGIN_VALUE
				)
			)
		);
	}

	/**
	 * Returns whether content of the site refers to the attachment.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	private function is_in_content( int $id ): bool {
		global $wpdb;

		$patterns = array( '%wp-image-' . $id . '%', '%"id":' . $id . '%', '%"mediaId":' . $id . '%', '%ids="%' . $id . '%' );

		$file = get_post_meta( $id, '_wp_attached_file', true );
		if ( is_string( $file ) && '' !== $file ) {
			// Matches the original file and its resized versions (`photo-300x200.jpg`).
			$patterns[] = '%' . $wpdb->esc_like( (string) preg_replace( '/\.[^.\/]+$/', '', $file ) ) . '%';
		}

		$where = implode( ' OR ', array_fill( 0, count( $patterns ), 'post_content LIKE %s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where only holds placeholders.
		$candidates = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_content FROM {$wpdb->posts} WHERE ID <> %d AND post_type NOT IN ('revision', 'attachment') AND ( {$where} )",
				array_merge( array( $id ), $patterns )
			)
		);
		// phpcs:enable

		$exact = '/wp-image-' . $id . '\b|"(?:id|mediaId)":' . $id . '\b|ids="[^"]*\b' . $id . '\b'
			. ( is_string( $file ) && '' !== $file ? '|' . preg_quote( (string) preg_replace( '/\.[^.\/]+$/', '', $file ), '/' ) : '' )
			. '/';

		foreach ( $candidates as $content ) {
			if ( 1 === preg_match( $exact, (string) $content ) ) {
				return true;
			}
		}

		return false;
	}
}

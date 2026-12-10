<?php
/**
 * WooCommerce product category storage.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Catalog\Category_Store;
use WP_Error;
use WP_Term;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Stores categories as terms of the WooCommerce `product_cat` taxonomy. The image is the `thumbnail_id` term meta
 * WooCommerce uses.
 *
 * @since 0.2.0
 */
final class WooCommerce_Category_Store implements Category_Store {

	private const TAXONOMY   = 'product_cat';
	private const IMAGE_META = 'thumbnail_id';

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Category ID.
	 * @return array<string, mixed>|null
	 */
	public function get_category( int $id ): ?array {
		$term = get_term( $id, self::TAXONOMY );

		return $term instanceof WP_Term ? $this->record( $term ) : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array{parent?: int, search?: string} $filters  Filters.
	 * @param int                                  $page     Page number.
	 * @param int                                  $per_page Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query_categories( array $filters, int $page, int $per_page ): array {
		$args = array(
			'taxonomy'   => self::TAXONOMY,
			'hide_empty' => false,
		);

		if ( isset( $filters['parent'] ) ) {
			$args['parent'] = $filters['parent'];
		}
		if ( isset( $filters['search'] ) ) {
			$args['search'] = $filters['search'];
		}

		$terms = get_terms(
			$args + array(
				'orderby' => 'name',
				'order'   => 'ASC',
				'number'  => $per_page,
				'offset'  => ( $page - 1 ) * $per_page,
			)
		);
		$total = wp_count_terms( $args );

		$terms  = is_array( $terms ) ? $terms : array();
		$counts = $this->product_counts( array_map( fn( WP_Term $term ) => (int) $term->term_taxonomy_id, $terms ) );

		return array(
			'items' => array_map( fn( WP_Term $term ) => $this->record( $term, $counts[ (int) $term->term_taxonomy_id ] ?? 0 ), $terms ),
			'total' => is_numeric( $total ) ? (int) $total : 0,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Validated fields.
	 * @return int
	 * @throws Business_Error When WordPress refuses the category.
	 */
	public function create_category( array $data ): int {
		$result = wp_insert_term(
			$data['name'],
			self::TAXONOMY,
			array(
				'description' => $data['description'] ?? '',
				'parent'      => (int) ( $data['parent'] ?? 0 ),
			)
		);

		$id = (int) self::checked( $result )['term_id'];
		$this->save_image( $id, $data );

		return $id;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $id      Category ID.
	 * @param array<string, mixed> $changes Validated fields.
	 * @return void
	 * @throws Business_Error When WordPress refuses the change.
	 */
	public function update_category( int $id, array $changes ): void {
		$args = array();

		if ( isset( $changes['name'] ) ) {
			$args['name'] = $changes['name'];
		}
		if ( isset( $changes['description'] ) ) {
			$args['description'] = $changes['description'];
		}
		if ( array_key_exists( 'parent', $changes ) ) {
			$args['parent'] = (int) $changes['parent'];
		}

		if ( array() !== $args ) {
			self::checked( wp_update_term( $id, self::TAXONOMY, $args ) );
		}

		$this->save_image( $id, $changes );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Category ID.
	 * @return void
	 */
	public function delete_category( int $id ): void {
		wp_delete_term( $id, self::TAXONOMY );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Category ID.
	 * @return int[]
	 */
	public function lineage( int $id ): array {
		return array_merge( array( $id ), array_map( 'intval', get_ancestors( $id, self::TAXONOMY, 'taxonomy' ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Category ID.
	 * @return bool
	 */
	public function has_children( int $id ): bool {
		$children = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'parent'     => $id,
				'hide_empty' => false,
				'number'     => 1,
				'fields'     => 'ids',
			)
		);

		return is_array( $children ) && array() !== $children;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Category ID.
	 * @return bool
	 */
	public function is_default( int $id ): bool {
		return (int) get_option( 'default_product_cat', 0 ) === $id;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $name       Name.
	 * @param int    $parent_id  Parent ID.
	 * @param int    $exclude_id Category to ignore.
	 * @return bool
	 */
	public function name_taken( string $name, int $parent_id, int $exclude_id ): bool {
		$ids = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'name'       => $name,
				'parent'     => $parent_id,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		return is_array( $ids ) && array() !== array_diff( array_map( 'intval', $ids ), array( $exclude_id ) );
	}

	/**
	 * Converts a term to a category record.
	 *
	 * @param WP_Term  $term          Term.
	 * @param int|null $product_count Number of products, when already counted with other categories.
	 * @return array<string, mixed>
	 */
	public function record( WP_Term $term, ?int $product_count = null ): array {
		$image_id = (int) get_term_meta( $term->term_id, self::IMAGE_META, true );

		return array(
			'id'            => (int) $term->term_id,
			'name'          => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			'slug'          => $term->slug,
			'description'   => $term->description,
			'parent'        => $term->parent > 0 ? (int) $term->parent : null,
			'image_id'      => $image_id > 0 ? $image_id : null,
			'product_count' => $product_count ?? ( $this->product_counts( array( (int) $term->term_taxonomy_id ) )[ (int) $term->term_taxonomy_id ] ?? 0 ),
		);
	}

	/**
	 * Counts the products of categories in any status except the trash, in one query. WordPress's own count only covers
	 * published products.
	 *
	 * @param int[] $term_taxonomy_ids Term taxonomy IDs.
	 * @return array<int, int> Term taxonomy ID => number of products. Categories without products are left out.
	 */
	private function product_counts( array $term_taxonomy_ids ): array {
		global $wpdb;

		if ( array() === $term_taxonomy_ids ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $term_taxonomy_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The counts must be exact at the time of the request; the placeholders are built above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tr.term_taxonomy_id, COUNT(DISTINCT p.ID) AS products FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tr.term_taxonomy_id IN ($placeholders) AND p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')
				GROUP BY tr.term_taxonomy_id",
				$term_taxonomy_ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row->term_taxonomy_id ] = (int) $row->products;
		}

		return $counts;
	}

	/**
	 * Saves the image of a category when the changes include one.
	 *
	 * @param int                  $id      Category ID.
	 * @param array<string, mixed> $changes Validated fields.
	 * @return void
	 */
	private function save_image( int $id, array $changes ): void {
		if ( ! array_key_exists( 'image_id', $changes ) ) {
			return;
		}

		if ( null === $changes['image_id'] ) {
			delete_term_meta( $id, self::IMAGE_META );
		} else {
			update_term_meta( $id, self::IMAGE_META, (int) $changes['image_id'] );
		}
	}

	/**
	 * Returns the result of a term function, or throws its error as a validation error on the name.
	 *
	 * @param array<string, mixed>|WP_Error $result Result.
	 * @return array<string, mixed>
	 * @throws Business_Error When WordPress returned an error.
	 */
	private static function checked( $result ): array {
		if ( $result instanceof WP_Error ) {
			throw Business_Error::validation( array( 'name' => array( $result->get_error_message() ) ) );
		}

		return $result;
	}
}

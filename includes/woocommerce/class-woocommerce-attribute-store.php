<?php
/**
 * WooCommerce global attribute storage.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Catalog\Attribute_Store;
use MadaCommerce\Core\Business_Error;
use WP_Error;
use WP_Term;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Stores global attributes with the WooCommerce attribute functions, and their terms in the `pa_*` taxonomies.
 *
 * @since 0.1.0
 */
final class WooCommerce_Attribute_Store implements Attribute_Store {

	/**
	 * WooCommerce errors about the slug.
	 */
	private const SLUG_ERRORS = array(
		'invalid_product_attribute_slug_too_long',
		'invalid_product_attribute_slug_reserved_name',
		'invalid_product_attribute_slug_already_exists',
	);

	/*
	|--------------------------------------------------------------------------
	| Attributes
	|--------------------------------------------------------------------------
	*/

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Attribute ID.
	 * @return array<string, mixed>|null
	 */
	public function get_attribute( int $id ): ?array {
		$attribute = wc_get_attribute( $id );

		if ( null === $attribute ) {
			return null;
		}

		return array(
			'id'           => (int) $attribute->id,
			'name'         => (string) $attribute->name,
			'slug'         => (string) preg_replace( '/^pa_/', '', (string) $attribute->slug ),
			'type'         => (string) $attribute->type,
			'order_by'     => (string) $attribute->order_by,
			'has_archives' => (bool) $attribute->has_archives,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list_attributes(): array {
		$attributes = array();
		foreach ( wc_get_attribute_taxonomies() as $taxonomy ) {
			$attribute = $this->get_attribute( (int) $taxonomy->attribute_id );
			if ( null !== $attribute ) {
				$attributes[] = $attribute;
			}
		}

		usort(
			$attributes,
			static function ( array $a, array $b ): int {
				$by_name = strnatcasecmp( $a['name'], $b['name'] );

				return 0 !== $by_name ? $by_name : $a['id'] <=> $b['id'];
			}
		);

		return $attributes;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string[]
	 */
	public function types(): array {
		return array_map( 'strval', array_keys( wc_get_attribute_types() ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Validated fields.
	 * @return int
	 * @throws Business_Error When the slug is refused.
	 */
	public function create_attribute( array $data ): int {
		$id = self::checked( wc_create_attribute( $data ) );

		$this->register_taxonomy( $id );

		return $id;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $id      Attribute ID.
	 * @param array<string, mixed> $changes Validated fields.
	 * @return void
	 * @throws Business_Error When the slug is refused.
	 */
	public function update_attribute( int $id, array $changes ): void {
		global $wpdb;

		$old_taxonomy = wc_attribute_taxonomy_name_by_id( $id );

		self::checked( wc_update_attribute( $id, $changes ) );

		$new_taxonomy = wc_attribute_taxonomy_name_by_id( $id );
		if ( $new_taxonomy === $old_taxonomy ) {
			return;
		}

		// WooCommerce moves the terms to the new taxonomy in the database without clearing the term cache, which
		// would keep them under the old taxonomy (for good with a persistent object cache).
		$term_ids = array_map(
			'intval',
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the state WooCommerce just wrote.
			$wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $new_taxonomy ) )
		);
		if ( array() !== $term_ids ) {
			clean_term_cache( $term_ids, '', false );
		}
		clean_taxonomy_cache( $old_taxonomy );

		unregister_taxonomy( $old_taxonomy );
		$this->register_taxonomy( $id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Attribute ID.
	 * @return void
	 */
	public function delete_attribute( int $id ): void {
		wc_delete_attribute( $id );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Attribute ID.
	 * @return bool
	 */
	public function attribute_in_use( int $id ): bool {
		global $wpdb;

		$taxonomy = wc_attribute_taxonomy_name_by_id( $id );
		if ( '' === $taxonomy ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Usage must be exact at the time of the request.
		$product = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s AND p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')
				LIMIT 1",
				$taxonomy
			)
		);

		$variation = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} v ON v.ID = pm.post_id
				INNER JOIN {$wpdb->posts} p ON p.ID = v.post_parent
				WHERE pm.meta_key = %s AND v.post_type = 'product_variation'
				AND v.post_status <> 'trash' AND p.post_status NOT IN ('trash', 'auto-draft')
				LIMIT 1",
				'attribute_' . $taxonomy
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return null !== $product || null !== $variation;
	}

	/*
	|--------------------------------------------------------------------------
	| Terms
	|--------------------------------------------------------------------------
	*/

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attribute_id Attribute ID.
	 * @param int $term_id      Term ID.
	 * @return array<string, mixed>|null
	 */
	public function get_term( int $attribute_id, int $term_id ): ?array {
		$taxonomy = wc_attribute_taxonomy_name_by_id( $attribute_id );
		$term     = '' === $taxonomy ? null : get_term( $term_id, $taxonomy );

		return $term instanceof WP_Term ? self::term_record( $term ) : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                    $attribute_id Attribute ID.
	 * @param array{search?: string} $filters      Filters.
	 * @param int                    $page         Page number.
	 * @param int                    $per_page     Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query_terms( int $attribute_id, array $filters, int $page, int $per_page ): array {
		$args = array(
			'taxonomy'   => wc_attribute_taxonomy_name_by_id( $attribute_id ),
			'hide_empty' => false,
		);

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

		return array(
			'items' => is_array( $terms ) ? array_map( array( self::class, 'term_record' ), $terms ) : array(),
			'total' => is_numeric( $total ) ? (int) $total : 0,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $attribute_id Attribute ID.
	 * @param array<string, mixed> $data         Validated fields.
	 * @return int
	 * @throws Business_Error When WordPress refuses the term.
	 */
	public function create_term( int $attribute_id, array $data ): int {
		$result = wp_insert_term(
			$data['name'],
			wc_attribute_taxonomy_name_by_id( $attribute_id ),
			array( 'description' => $data['description'] ?? '' )
		);

		return (int) self::checked_term( $result )['term_id'];
	}

	/**
	 * {@inheritDoc}
	 *
	 * The slug is not sent: WordPress keeps the current one.
	 *
	 * @param int                  $attribute_id Attribute ID.
	 * @param int                  $term_id      Term ID.
	 * @param array<string, mixed> $changes      Validated fields.
	 * @return void
	 * @throws Business_Error When WordPress refuses the change.
	 */
	public function update_term( int $attribute_id, int $term_id, array $changes ): void {
		self::checked_term(
			wp_update_term(
				$term_id,
				wc_attribute_taxonomy_name_by_id( $attribute_id ),
				array_intersect_key( $changes, array_flip( array( 'name', 'description' ) ) )
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attribute_id Attribute ID.
	 * @param int $term_id      Term ID.
	 * @return void
	 */
	public function delete_term( int $attribute_id, int $term_id ): void {
		wp_delete_term( $term_id, wc_attribute_taxonomy_name_by_id( $attribute_id ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attribute_id Attribute ID.
	 * @param int $term_id      Term ID.
	 * @return bool
	 */
	public function term_in_use( int $attribute_id, int $term_id ): bool {
		global $wpdb;

		$taxonomy = wc_attribute_taxonomy_name_by_id( $attribute_id );
		$term     = get_term( $term_id, $taxonomy );
		if ( ! $term instanceof WP_Term ) {
			return false;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Usage must be exact at the time of the request.
		$product = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tr.term_taxonomy_id = %d AND p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')
				LIMIT 1",
				$term->term_taxonomy_id
			)
		);

		$variation = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} v ON v.ID = pm.post_id
				INNER JOIN {$wpdb->posts} p ON p.ID = v.post_parent
				WHERE pm.meta_key = %s AND pm.meta_value = %s AND v.post_type = 'product_variation'
				AND v.post_status <> 'trash' AND p.post_status NOT IN ('trash', 'auto-draft')
				LIMIT 1",
				'attribute_' . $taxonomy,
				$term->slug
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return null !== $product || null !== $variation;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $attribute_id Attribute ID.
	 * @param string $name         Name.
	 * @param int    $exclude_id   Term to ignore.
	 * @return bool
	 */
	public function term_name_taken( int $attribute_id, string $name, int $exclude_id ): bool {
		$ids = get_terms(
			array(
				'taxonomy'   => wc_attribute_taxonomy_name_by_id( $attribute_id ),
				'name'       => $name,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		return is_array( $ids ) && array() !== array_diff( array_map( 'intval', $ids ), array( $exclude_id ) );
	}

	/*
	|--------------------------------------------------------------------------
	| Helpers
	|--------------------------------------------------------------------------
	*/

	/**
	 * Converts a term to a term record.
	 *
	 * @param WP_Term $term Term.
	 * @return array<string, mixed>
	 */
	public static function term_record( WP_Term $term ): array {
		return array(
			'id'          => (int) $term->term_id,
			'name'        => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			'slug'        => $term->slug,
			'description' => $term->description,
		);
	}

	/**
	 * Registers the taxonomy of an attribute for the rest of the request. WooCommerce registers attribute
	 * taxonomies once per request, before this one could be created or renamed.
	 *
	 * @param int $id Attribute ID.
	 * @return void
	 */
	private function register_taxonomy( int $id ): void {
		$taxonomy = wc_attribute_taxonomy_name_by_id( $id );

		if ( '' !== $taxonomy && ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy(
				$taxonomy,
				array( 'product' ),
				array(
					'hierarchical' => false,
					'public'       => false,
					'rewrite'      => false,
				)
			);
		}
	}

	/**
	 * Returns the attribute ID of a WooCommerce result, or throws its error as a validation error.
	 *
	 * @param int|WP_Error $result Result.
	 * @return int
	 * @throws Business_Error When WooCommerce returned an error.
	 */
	private static function checked( $result ): int {
		if ( $result instanceof WP_Error ) {
			$field = in_array( $result->get_error_code(), self::SLUG_ERRORS, true ) ? 'slug' : 'name';
			throw Business_Error::validation( array( $field => array( $result->get_error_message() ) ) );
		}

		return (int) $result;
	}

	/**
	 * Returns the result of a term function, or throws its error as a validation error on the name.
	 *
	 * @param array<string, mixed>|WP_Error $result Result.
	 * @return array<string, mixed>
	 * @throws Business_Error When WordPress returned an error.
	 */
	private static function checked_term( $result ): array {
		if ( $result instanceof WP_Error ) {
			throw Business_Error::validation( array( 'name' => array( $result->get_error_message() ) ) );
		}

		return $result;
	}
}

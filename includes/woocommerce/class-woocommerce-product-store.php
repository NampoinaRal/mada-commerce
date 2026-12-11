<?php
/**
 * WooCommerce product storage.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Catalog\Media_Store;
use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\Catalog\Product_Compatibility;
use MadaCommerce\Catalog\Product_Store;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Stores products and variations with the official WooCommerce classes.
 *
 * Converts WooCommerce objects to the records of the Product_Store contract and back. It never checks business
 * rules (Product_Service does) and never queries WooCommerce tables directly.
 *
 * @since 0.2.0
 */
final class WooCommerce_Product_Store implements Product_Store {

	/**
	 * Meta of a new variable product published once it has a valid variation.
	 */
	public const PUBLISH_WHEN_READY_META = '_madacommerce_publish_when_ready';

	/**
	 * Custom query variable carrying the price mode filter.
	 */
	private const PRICE_TYPE_QUERY_VAR = 'madacommerce_price_type';

	/**
	 * Orderings the API allows, mapped to WooCommerce ones.
	 */
	private const ORDERBY = array(
		'name'     => 'title',
		'date'     => 'date',
		'modified' => 'modified',
		'id'       => 'ID',
	);

	/**
	 * Product mapper.
	 *
	 * @var Product_Mapper
	 */
	private Product_Mapper $mapper;

	/**
	 * Media store, which decides which images products may use.
	 *
	 * @var Media_Store
	 */
	private Media_Store $media;

	/**
	 * Constructor.
	 *
	 * @param Product_Mapper $mapper Product mapper.
	 * @param Media_Store    $media  Media store.
	 */
	public function __construct( Product_Mapper $mapper, Media_Store $media ) {
		$this->mapper = $mapper;
		$this->media  = $media;
	}

	/*
	|--------------------------------------------------------------------------
	| Products
	|--------------------------------------------------------------------------
	*/

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Product ID.
	 * @return array<string, mixed>|null
	 */
	public function get_product( int $id ): ?array {
		$product = $this->load_product( $id );

		return null === $product ? null : $this->product_record( $product );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $filters  Filters.
	 * @param int                  $page     Page number.
	 * @param int                  $per_page Items per page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query_products( array $filters, int $page, int $per_page ): array {
		$empty = array(
			'items' => array(),
			'total' => 0,
		);

		$args = array(
			'type'     => isset( $filters['type'] ) ? array( $filters['type'] ) : Product_Compatibility::SUPPORTED_TYPES,
			'status'   => isset( $filters['status'] ) ? array( $filters['status'] ) : array( 'draft', 'publish' ),
			'limit'    => $per_page,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => self::ORDERBY[ $filters['orderby'] ?? 'date' ] ?? 'date',
			'order'    => 'asc' === ( $filters['order'] ?? 'desc' ) ? 'ASC' : 'DESC',
			'return'   => 'ids',
		);

		if ( isset( $filters['category'] ) ) {
			$category = get_term( (int) $filters['category'], 'product_cat' );
			if ( ! $category instanceof \WP_Term ) {
				return $empty;
			}
			$args['category'] = array( $category->slug );
		}

		if ( isset( $filters['price_type'] ) ) {
			// Only simple products carry a price mode: variable products have one per variation.
			if ( isset( $filters['type'] ) && 'simple' !== $filters['type'] ) {
				return $empty;
			}
			$args['type']                       = array( 'simple' );
			$args[ self::PRICE_TYPE_QUERY_VAR ] = $filters['price_type'];
		}

		if ( isset( $filters['search'] ) && '' !== $filters['search'] ) {
			// Searches name, descriptions and SKU; a variation SKU matches its parent product.
			$ids = \WC_Data_Store::load( 'product' )->search_products( $filters['search'], '', true, true );
			$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
			if ( array() === $ids ) {
				return $empty;
			}
			$args['include'] = $ids;
		}

		add_filter( 'woocommerce_product_data_store_cpt_get_products_query', array( $this, 'add_price_type_query' ), 10, 2 );
		$result = wc_get_products( $args );
		remove_filter( 'woocommerce_product_data_store_cpt_get_products_query', array( $this, 'add_price_type_query' ), 10 );

		return array(
			'items' => array_map( array( $this, 'product_record' ), $this->load_products( array_map( 'intval', $result->products ) ) ),
			'total' => (int) $result->total,
		);
	}

	/**
	 * Loads products and their variations with a fixed number of queries, whatever their number.
	 *
	 * WordPress and WooCommerce would otherwise read the metadata, the terms and the variation lists of each product
	 * one by one. Everything is read here at once and kept in the object cache, where they find it.
	 *
	 * @param int[] $ids Product IDs, in the order to return.
	 * @return \WC_Product[]
	 */
	public function load_products( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}

		self::prime( $ids );
		// WooCommerce reads these transients of each product as it loads it: variation lists and prices.
		$transients = array();
		foreach ( $ids as $id ) {
			foreach ( array( 'wc_var_prices_', 'wc_product_children_', 'wc_child_has_weight_', 'wc_child_has_dimensions_', 'wc_related_' ) as $prefix ) {
				$transients[] = '_transient_' . $prefix . $id;
				$transients[] = '_transient_timeout_' . $prefix . $id;
			}
		}
		wp_prime_option_caches( $transients );

		$products   = array();
		$variations = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$products[] = $product;
			if ( $product instanceof \WC_Product_Variable ) {
				array_push( $variations, ...array_map( 'intval', $product->get_children() ) );
			}
		}

		if ( array() !== $variations ) {
			self::prime( $variations );
		}

		return $products;
	}

	/**
	 * Reads posts, terms and metadata of products or variations into the caches of WordPress and WooCommerce. What is
	 * already in the caches is not read again.
	 *
	 * @param int[] $ids Post IDs.
	 * @return void
	 */
	public static function prime( array $ids ): void {
		global $wpdb;

		_prime_post_caches( $ids, true, true );

		// WooCommerce keeps its own copy of the metadata, with the meta IDs that WordPress's cache leaves out.
		$ids = array_values(
			array_filter(
				$ids,
				fn( int $id ) => false === wp_cache_get( \WC_Data::generate_meta_cache_key( $id, 'products' ), 'products' )
			)
		);
		if ( array() === $ids ) {
			return;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fills the cache WooCommerce reads, with the query it would run for each product; the placeholders are built above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ($placeholders) ORDER BY meta_id",
				$ids
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$meta = array_fill_keys( $ids, array() );
		foreach ( (array) $rows as $row ) {
			$meta[ (int) $row->post_id ][] = (object) array(
				'meta_id'    => $row->meta_id,
				'meta_key'   => $row->meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Not a query.
				'meta_value' => $row->meta_value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Not a query.
			);
		}
		\WC_Data::prime_raw_meta_data_cache( $meta, 'products' );
	}

	/**
	 * Turns the price mode filter into a meta query.
	 *
	 * Products created in WooCommerce have no stored mode: it is deduced from the regular price, as everywhere else.
	 *
	 * @param array<string, mixed> $query      WP_Query arguments.
	 * @param array<string, mixed> $query_vars WooCommerce query variables.
	 * @return array<string, mixed>
	 */
	public function add_price_type_query( $query, $query_vars ) {
		$price_type = $query_vars[ self::PRICE_TYPE_QUERY_VAR ] ?? null;
		unset( $query[ self::PRICE_TYPE_QUERY_VAR ] );

		if ( ! Price_Type::is_valid( $price_type ) ) {
			return $query;
		}

		$no_stored_mode = array(
			'key'     => Price_Type::META_KEY,
			'compare' => 'NOT EXISTS',
		);

		$deduced = Price_Type::FIXED === $price_type
			? array(
				'key'     => '_regular_price',
				'value'   => '',
				'compare' => '!=',
			)
			: array(
				'relation' => 'OR',
				array(
					'key'     => '_regular_price',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => '_regular_price',
					'value' => '',
				),
			);

		$query['meta_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filter on a product field the merchant chose.
			'relation' => 'OR',
			array(
				'key'   => Price_Type::META_KEY,
				'value' => $price_type,
			),
			array(
				'relation' => 'AND',
				$no_stored_mode,
				$deduced,
			),
		);

		return $query;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $type Product type.
	 * @param array<string, mixed> $data Validated fields.
	 * @return int
	 * @throws Business_Error When WooCommerce refuses a value.
	 */
	public function create_product( string $type, array $data ): int {
		$product = 'variable' === $type ? new \WC_Product_Variable() : new \WC_Product_Simple();

		return $this->save( $product, $data );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $id      Product ID.
	 * @param array<string, mixed> $changes Validated fields.
	 * @return void
	 * @throws Business_Error When WooCommerce refuses a value.
	 */
	public function update_product( int $id, array $changes ): void {
		$product = $this->load_product( $id );

		if ( null !== $product ) {
			$this->save( $product, $changes );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Product ID.
	 * @return bool
	 */
	public function publishes_when_ready( int $id ): bool {
		$product = $this->load_product( $id );

		return null !== $product && '1' === $product->get_meta( self::PUBLISH_WHEN_READY_META, true, 'edit' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Product ID.
	 * @return void
	 */
	public function trash_product( int $id ): void {
		$product = $this->load_product( $id );

		if ( null !== $product ) {
			$product->delete( false );
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Variations
	|--------------------------------------------------------------------------
	*/

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Variation ID.
	 * @return array<string, mixed>|null
	 */
	public function get_variation( int $id ): ?array {
		$variation = wc_get_product( $id );

		return $variation instanceof \WC_Product_Variation ? $this->variation_record( $variation ) : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int[] $ids Variation IDs, in the order to return.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_variations( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}

		self::prime( $ids );

		return array_values( array_filter( array_map( array( $this, 'get_variation' ), $ids ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $parent_id Variable product ID.
	 * @param array<string, mixed> $data      Validated fields.
	 * @return int
	 * @throws Business_Error When WooCommerce refuses a value.
	 */
	public function create_variation( int $parent_id, array $data ): int {
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent_id );
		$variation->set_status( 'publish' );

		$id = $this->save( $variation, $data );
		\WC_Product_Variable::sync( $parent_id );

		return $id;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int                  $id      Variation ID.
	 * @param array<string, mixed> $changes Validated fields.
	 * @return void
	 * @throws Business_Error When WooCommerce refuses a value.
	 */
	public function update_variation( int $id, array $changes ): void {
		$variation = wc_get_product( $id );

		if ( $variation instanceof \WC_Product_Variation ) {
			$this->save( $variation, $changes );
			\WC_Product_Variable::sync( $variation->get_parent_id() );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $id Variation ID.
	 * @return void
	 */
	public function delete_variation( int $id ): void {
		$variation = wc_get_product( $id );

		if ( $variation instanceof \WC_Product_Variation ) {
			$parent_id = $variation->get_parent_id();
			$variation->delete( true );
			\WC_Product_Variable::sync( $parent_id );
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Lookups
	|--------------------------------------------------------------------------
	*/

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attribute_id Global attribute ID.
	 * @return string|null
	 */
	public function global_attribute_name( int $attribute_id ): ?string {
		$attribute = wc_get_attribute( $attribute_id );

		return null === $attribute ? null : (string) $attribute->name;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attribute_id Global attribute ID.
	 * @param int $term_id      Term ID.
	 * @return bool
	 */
	public function is_attribute_term( int $attribute_id, int $term_id ): bool {
		$taxonomy = wc_attribute_taxonomy_name_by_id( $attribute_id );

		return '' !== $taxonomy && get_term( $term_id, $taxonomy ) instanceof \WP_Term;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $category_id Category ID.
	 * @return bool
	 */
	public function category_exists( int $category_id ): bool {
		return get_term( $category_id, 'product_cat' ) instanceof \WP_Term;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public function is_image( int $attachment_id ): bool {
		return $this->media->is_available_image( $attachment_id );
	}

	/*
	|--------------------------------------------------------------------------
	| Conversion
	|--------------------------------------------------------------------------
	*/

	/**
	 * Loads a product, excluding variations, trashed products and auto-drafts.
	 *
	 * @param int $id Product ID.
	 * @return \WC_Product|null
	 */
	private function load_product( int $id ): ?\WC_Product {
		$product = wc_get_product( $id );

		if ( ! $product instanceof \WC_Product || $product instanceof \WC_Product_Variation ) {
			return null;
		}

		return in_array( $product->get_status( 'edit' ), array( 'trash', 'auto-draft' ), true ) ? null : $product;
	}

	/**
	 * Product record.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, mixed>
	 */
	public function product_record( \WC_Product $product ): array {
		$variable = $product instanceof \WC_Product_Variable;
		$price    = (string) $product->get_regular_price( 'edit' );
		$image_id = (int) $product->get_image_id( 'edit' );

		return array(
			'id'                => $product->get_id(),
			'type'              => $product->get_type(),
			'status'            => $product->get_status( 'edit' ),
			'name'              => $product->get_name( 'edit' ),
			'slug'              => $product->get_slug( 'edit' ),
			'permalink'         => (string) get_permalink( $product->get_id() ),
			'description'       => $product->get_description( 'edit' ),
			'short_description' => $product->get_short_description( 'edit' ),
			'sku'               => $product->get_sku( 'edit' ),
			'price_type'        => $variable ? null : $this->mapper->price_type( $product ),
			'regular_price'     => $variable || '' === $price ? null : $price,
			'image_id'          => $image_id > 0 ? $image_id : null,
			'gallery_ids'       => array_map( 'intval', $product->get_gallery_image_ids( 'edit' ) ),
			'category_ids'      => array_map( 'intval', $product->get_category_ids( 'edit' ) ),
			'attributes'        => $this->product_attributes( $product ),
			'variation_ids'     => $variable ? array_map( 'intval', $product->get_children() ) : array(),
			'date_created'      => self::date( $product->get_date_created( 'edit' ) ),
			'date_modified'     => self::date( $product->get_date_modified( 'edit' ) ),
		);
	}

	/**
	 * Attributes of a product.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<int, array<string, mixed>>
	 */
	private function product_attributes( \WC_Product $product ): array {
		$attributes = array();

		foreach ( $product->get_attributes( 'edit' ) as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}

			$common = array(
				'visible'   => (bool) $attribute->get_visible(),
				'variation' => (bool) $attribute->get_variation(),
			);

			$attributes[] = $attribute->is_taxonomy()
				? array(
					'attribute_id' => (int) $attribute->get_id(),
					'name'         => $this->global_attribute_name( (int) $attribute->get_id() ) ?? $attribute->get_name(),
					'term_ids'     => array_map( 'intval', $attribute->get_options() ),
				) + $common
				: array(
					'name'    => $attribute->get_name(),
					'options' => array_values( array_map( 'strval', $attribute->get_options() ) ),
				) + $common;
		}//end foreach

		return $attributes;
	}

	/**
	 * Variation record.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @return array<string, mixed>
	 */
	private function variation_record( \WC_Product_Variation $variation ): array {
		$price    = (string) $variation->get_regular_price( 'edit' );
		$image_id = (int) $variation->get_image_id( 'edit' );

		return array(
			'id'            => $variation->get_id(),
			'parent_id'     => $variation->get_parent_id(),
			'enabled'       => 'publish' === $variation->get_status( 'edit' ),
			'attributes'    => $this->variation_attributes( $variation ),
			'sku'           => $variation->get_sku( 'edit' ),
			'price_type'    => $this->mapper->price_type( $variation ),
			'regular_price' => '' === $price ? null : $price,
			'image_id'      => $image_id > 0 ? $image_id : null,
			'date_created'  => self::date( $variation->get_date_created( 'edit' ) ),
			'date_modified' => self::date( $variation->get_date_modified( 'edit' ) ),
		);
	}

	/**
	 * Attributes of a variation, in API form.
	 *
	 * A term slug that no longer exists is reported with `term_id` 0, so that the variation stays invalid instead of
	 * being read as "any value".
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @return array<int, array<string, mixed>>
	 */
	private function variation_attributes( \WC_Product_Variation $variation ): array {
		$parent            = wc_get_product( $variation->get_parent_id() );
		$parent_attributes = $parent instanceof \WC_Product ? $parent->get_attributes( 'edit' ) : array();
		$attributes        = array();

		foreach ( $variation->get_attributes( 'edit' ) as $key => $value ) {
			$value            = (string) $value;
			$parent_attribute = $parent_attributes[ $key ] ?? null;

			// The parent attribute says reliably whether the attribute is global; WooCommerce's taxonomy list is cached.
			$is_global = $parent_attribute instanceof \WC_Product_Attribute ? $parent_attribute->is_taxonomy() : str_starts_with( $key, 'pa_' );

			if ( $is_global ) {
				$term         = '' === $value ? null : get_term_by( 'slug', $value, $key );
				$attributes[] = array(
					'attribute_id' => $parent_attribute instanceof \WC_Product_Attribute ? (int) $parent_attribute->get_id() : (int) wc_attribute_taxonomy_id_by_name( $key ),
					'term_id'      => '' === $value ? null : ( $term instanceof \WP_Term ? (int) $term->term_id : 0 ),
				);
				continue;
			}

			$name   = $parent_attribute instanceof \WC_Product_Attribute ? $parent_attribute->get_name() : $key;
			$option = '' === $value ? null : $value;

			if ( null !== $option && $parent_attribute instanceof \WC_Product_Attribute ) {
				foreach ( $parent_attribute->get_options() as $candidate ) {
					if ( sanitize_title( $candidate ) === sanitize_title( $value ) ) {
						$option = (string) $candidate;
						break;
					}
				}
			}

			$attributes[] = array(
				'name'   => $name,
				'option' => $option,
			);
		}//end foreach

		return $attributes;
	}

	/**
	 * Applies validated fields to a product or a variation, then saves it.
	 *
	 * @param \WC_Product          $product Product or variation.
	 * @param array<string, mixed> $changes Validated fields.
	 * @return int Saved ID.
	 * @throws Business_Error When WooCommerce refuses a value.
	 * @throws \Exception When WooCommerce fails for another reason.
	 */
	private function save( \WC_Product $product, array $changes ): int {
		$is_new = 0 === $product->get_id();

		try {
			$this->apply( $product, $changes );

			return (int) $product->save();
		} catch ( \WC_Data_Exception $exception ) {
			$field = 'product_invalid_sku' === $exception->getErrorCode() ? 'sku' : 'product';

			throw Business_Error::validation( array( $field => array( $exception->getMessage() ) ) );
		} catch ( \Exception $exception ) {
			if ( $is_new && $this->lost_sku_lock( $product, $exception ) ) {
				throw Business_Error::validation(
					array( 'sku' => array( __( 'Invalid or duplicated SKU.', 'mada-commerce' ) ) )
				);
			}

			throw $exception;
		}
	}

	/**
	 * Whether WooCommerce refused to create a product because another request took its SKU meanwhile.
	 *
	 * On a REST request, WooCommerce locks the SKU of a new product after inserting it. When two
	 * requests create a product with the same SKU at the same time, the one that does not get the lock
	 * deletes its product and throws a plain `Exception`, which is not a `WC_Data_Exception`. The
	 * product has no ID any more: it was not created.
	 *
	 * @param \WC_Product $product   Product being created.
	 * @param \Exception  $exception Exception thrown by WooCommerce.
	 * @return bool Whether the exception is the lost SKU lock.
	 */
	private function lost_sku_lock( \WC_Product $product, \Exception $exception ): bool {
		return \Exception::class === get_class( $exception )
			&& 0 === $product->get_id()
			&& '' !== $product->get_sku( 'edit' );
	}

	/**
	 * Applies validated fields.
	 *
	 * @param \WC_Product          $product Product or variation.
	 * @param array<string, mixed> $changes Validated fields.
	 * @return void
	 * @throws \WC_Data_Exception When WooCommerce refuses a value.
	 */
	private function apply( \WC_Product $product, array $changes ): void {
		$setters = array(
			'name'              => 'set_name',
			'description'       => 'set_description',
			'short_description' => 'set_short_description',
			'status'            => 'set_status',
			'sku'               => 'set_sku',
			'gallery_ids'       => 'set_gallery_image_ids',
			'category_ids'      => 'set_category_ids',
		);

		foreach ( $setters as $field => $setter ) {
			if ( array_key_exists( $field, $changes ) ) {
				$product->$setter( $changes[ $field ] );
			}
		}

		if ( array_key_exists( 'image_id', $changes ) ) {
			$product->set_image_id( $changes['image_id'] ?? '' );
		}

		if ( array_key_exists( 'attributes', $changes ) ) {
			if ( $product instanceof \WC_Product_Variation ) {
				$product->set_attributes( $this->wc_variation_attributes( $changes['attributes'] ) );
			} else {
				$product->set_attributes( $this->wc_product_attributes( $changes['attributes'] ) );
			}
		}

		if ( array_key_exists( 'publish_when_ready', $changes ) ) {
			if ( $changes['publish_when_ready'] ) {
				$product->update_meta_data( self::PUBLISH_WHEN_READY_META, '1' );
			} else {
				$product->delete_meta_data( self::PUBLISH_WHEN_READY_META );
			}
		}

		// The mode is written on every explicit save, including for products whose mode was only deduced so far.
		if ( array_key_exists( 'price_type', $changes ) ) {
			$product->update_meta_data( Price_Type::META_KEY, $changes['price_type'] );
		}

		if ( array_key_exists( 'regular_price', $changes ) ) {
			$product->set_regular_price( $changes['regular_price'] ?? '' );
		}
	}

	/**
	 * Converts product attributes to WooCommerce objects.
	 *
	 * @param array<int, array<string, mixed>> $attributes Validated attributes.
	 * @return \WC_Product_Attribute[]
	 */
	private function wc_product_attributes( array $attributes ): array {
		$objects = array();

		foreach ( array_values( $attributes ) as $position => $attribute ) {
			$object = new \WC_Product_Attribute();

			if ( isset( $attribute['attribute_id'] ) ) {
				$object->set_id( $attribute['attribute_id'] );
				$object->set_name( wc_attribute_taxonomy_name_by_id( $attribute['attribute_id'] ) );
				$object->set_options( $attribute['term_ids'] );
			} else {
				$object->set_id( 0 );
				$object->set_name( $attribute['name'] );
				$object->set_options( $attribute['options'] );
			}

			$object->set_position( $position );
			$object->set_visible( $attribute['visible'] );
			$object->set_variation( $attribute['variation'] );
			$objects[] = $object;
		}

		return $objects;
	}

	/**
	 * Converts variation attributes to the WooCommerce key => value form ('' meaning any value).
	 *
	 * @param array<int, array<string, mixed>> $attributes Validated variation attributes.
	 * @return array<string, string>
	 */
	private function wc_variation_attributes( array $attributes ): array {
		$values = array();

		foreach ( $attributes as $attribute ) {
			if ( array_key_exists( 'attribute_id', $attribute ) ) {
				$taxonomy = wc_attribute_taxonomy_name_by_id( $attribute['attribute_id'] );
				$term     = null === $attribute['term_id'] ? null : get_term( $attribute['term_id'], $taxonomy );

				$values[ $taxonomy ] = $term instanceof \WP_Term ? $term->slug : '';
				continue;
			}

			$values[ sanitize_title( $attribute['name'] ) ] = (string) ( $attribute['option'] ?? '' );
		}

		return $values;
	}

	/**
	 * Formats a date as ISO 8601 in UTC.
	 *
	 * @param \WC_DateTime|null $date Date.
	 * @return string|null
	 */
	private static function date( ?\WC_DateTime $date ): ?string {
		return null === $date ? null : gmdate( 'Y-m-d\TH:i:s\Z', $date->getTimestamp() );
	}
}

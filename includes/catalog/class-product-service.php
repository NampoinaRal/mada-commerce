<?php
/**
 * Product management.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

use MadaCommerce\Core\Business_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Creates, reads, updates and deletes products and variations under the MadaCommerce catalogue rules.
 *
 * Every write is validated here before it reaches the store: supported types, MGA prices, price modes, attributes,
 * categories, images and publication. Products changed outside MadaCommerce are checked first and never corrected
 * silently. The service knows nothing about HTTP or WooCommerce.
 *
 * @since 0.2.0
 */
final class Product_Service {

	public const STATUS_DRAFT   = 'draft';
	public const STATUS_PUBLISH = 'publish';

	/**
	 * Product store.
	 *
	 * @var Product_Store
	 */
	private Product_Store $store;

	/**
	 * Catalogue engine, used for compatibility checks.
	 *
	 * @var Catalog_Engine
	 */
	private Catalog_Engine $engine;

	/**
	 * Constructor.
	 *
	 * @param Product_Store  $store  Product store.
	 * @param Catalog_Engine $engine Catalogue engine.
	 */
	public function __construct( Product_Store $store, Catalog_Engine $engine ) {
		$this->store  = $store;
		$this->engine = $engine;
	}

	/*
	|--------------------------------------------------------------------------
	| Products
	|--------------------------------------------------------------------------
	*/

	/**
	 * Lists products.
	 *
	 * @param array<string, mixed> $filters  Validated filters (see Product_Store::query_products()).
	 * @param int                  $page     Page number.
	 * @param int                  $per_page Items per page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function list_products( array $filters, int $page, int $per_page ): array {
		$result          = $this->store->query_products( $filters, $page, $per_page );
		$result['items'] = array_map( array( $this, 'with_compatibility' ), $result['items'] );

		return $result;
	}

	/**
	 * Returns a product with its compatibility report.
	 *
	 * Products changed outside MadaCommerce are returned with `compatibility.is_compatible` false and the reasons, so
	 * that the merchant can see and delete them. They cannot be modified through MadaCommerce.
	 *
	 * @param int $id Product ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the product does not exist.
	 */
	public function get_product( int $id ): array {
		return $this->with_compatibility( $this->find_product( $id ) );
	}

	/**
	 * Creates a product.
	 *
	 * Without `status`, a simple product is published, and a variable product stays a draft until it has a valid
	 * variation, then is published.
	 *
	 * @param array<string, mixed> $input Request fields.
	 * @return array<string, mixed> Created product.
	 * @throws Business_Error When a rule is broken.
	 */
	public function create_product( array $input ): array {
		$errors = array();
		$type   = $input['type'] ?? null;

		if ( ! in_array( $type, Product_Compatibility::SUPPORTED_TYPES, true ) ) {
			$errors['type'][] = __( 'The type must be "simple" or "variable".', 'mada-commerce' );
			$type             = null;
		}

		if ( ! array_key_exists( 'name', $input ) ) {
			$errors['name'][] = __( 'The name is required.', 'mada-commerce' );
		}

		$data = null === $type ? array() : $this->validate_product_fields( $input, $type, $errors );

		if ( 'simple' === $type ) {
			$data += (array) $this->resolve_price( $input, null, $errors );
		} elseif ( 'variable' === $type ) {
			$this->reject_parent_price( $input, $errors );
		}

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		if ( ! array_key_exists( 'status', $data ) ) {
			// Saving puts a product on the site. A new variable product has no variation yet: it stays a draft and
			// is published once it has a valid variation (see publish_when_ready()).
			$data['status']             = 'variable' === $type ? self::STATUS_DRAFT : self::STATUS_PUBLISH;
			$data['publish_when_ready'] = 'variable' === $type;
		} elseif ( 'variable' === $type && self::STATUS_PUBLISH === $data['status'] ) {
			// Asked explicitly, publication needs a valid variation, which a new product cannot have.
			throw Business_Error::variation_required();
		}

		return $this->get_product( $this->store->create_product( $type, $data ) );
	}

	/**
	 * Updates the fields present in the request.
	 *
	 * @param int                  $id    Product ID.
	 * @param array<string, mixed> $input Request fields.
	 * @return array<string, mixed> Updated product.
	 * @throws Business_Error When a rule is broken.
	 */
	public function update_product( int $id, array $input ): array {
		$current = $this->find_product( $id );
		$report  = $this->compatible_report( $id );

		if ( array_key_exists( 'type', $input ) && $input['type'] !== $current['type'] ) {
			throw new Business_Error(
				'product_type_immutable',
				__( 'The type of a product cannot be changed. Create a new product instead.', 'mada-commerce' ),
				422
			);
		}

		$errors  = array();
		$changes = $this->validate_product_fields( $input, $current['type'], $errors );

		if ( 'simple' === $current['type'] ) {
			$changes += (array) $this->resolve_price( $input, $current, $errors );
		} else {
			$this->reject_parent_price( $input, $errors );
		}

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		$final = array_merge( $current, $changes );

		if ( 'variable' === $final['type'] && self::STATUS_PUBLISH === $final['status']
			&& ( array_key_exists( 'status', $changes ) || array_key_exists( 'attributes', $changes ) )
			&& ! $this->has_valid_variation( $final, $this->variation_records( $current ), $report )
		) {
			throw Business_Error::variation_required();
		}

		// A status chosen by a member replaces the automatic publication of a new variable product.
		if ( array_key_exists( 'status', $changes ) ) {
			$changes['publish_when_ready'] = false;
		}

		if ( array() !== $changes ) {
			$this->store->update_product( $id, $changes );
		}

		// New attributes can make an existing variation valid.
		if ( 'variable' === $final['type'] && array_key_exists( 'attributes', $changes ) ) {
			$this->publish_when_ready( $id );
		}

		return $this->get_product( $id );
	}

	/**
	 * Moves a product to the trash. Its images are kept.
	 *
	 * @param int $id Product ID.
	 * @return void
	 * @throws Business_Error When the product does not exist.
	 */
	public function delete_product( int $id ): void {
		$this->find_product( $id );
		$this->store->trash_product( $id );
	}

	/*
	|--------------------------------------------------------------------------
	| Variations
	|--------------------------------------------------------------------------
	*/

	/**
	 * Lists the variations of a product. A simple product has none.
	 *
	 * @param int $product_id Product ID.
	 * @return array<int, array<string, mixed>>
	 * @throws Business_Error When the product does not exist.
	 */
	public function list_variations( int $product_id ): array {
		$product = $this->find_product( $product_id );
		$report  = $this->engine->check_product( $product_id );

		return array_map(
			fn( array $variation ): array => $this->with_validity( $variation, $report ),
			$this->variation_records( $product )
		);
	}

	/**
	 * Returns a variation of a product.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the product or the variation does not exist.
	 */
	public function get_variation( int $product_id, int $variation_id ): array {
		$this->find_product( $product_id );

		return $this->with_validity( $this->find_variation( $product_id, $variation_id ), $this->engine->check_product( $product_id ) );
	}

	/**
	 * Creates an enabled variation.
	 *
	 * Attributes left out of the request mean "any value".
	 *
	 * @param int                  $product_id Variable product ID.
	 * @param array<string, mixed> $input      Request fields.
	 * @return array<string, mixed> Created variation.
	 * @throws Business_Error When a rule is broken.
	 */
	public function create_variation( int $product_id, array $input ): array {
		$product = $this->find_product( $product_id );
		$this->assert_variable( $product );
		$this->compatible_report( $product_id );

		$errors = array();
		$data   = $this->validate_variation_fields( $input + array( 'attributes' => array() ), $product, $errors );
		$data  += (array) $this->resolve_price( $input, null, $errors );

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		$variation_id = $this->store->create_variation( $product_id, $data );
		$this->publish_when_ready( $product_id );

		return $this->get_variation( $product_id, $variation_id );
	}

	/**
	 * Updates the fields of a variation present in the request.
	 *
	 * @param int                  $product_id   Product ID.
	 * @param int                  $variation_id Variation ID.
	 * @param array<string, mixed> $input        Request fields.
	 * @return array<string, mixed> Updated variation.
	 * @throws Business_Error When a rule is broken.
	 */
	public function update_variation( int $product_id, int $variation_id, array $input ): array {
		$product   = $this->find_product( $product_id );
		$variation = $this->find_variation( $product_id, $variation_id );
		$report    = $this->compatible_report( $product_id );
		$reasons   = $report->variation_reasons()[ $variation_id ] ?? array();

		// A sale price cannot be removed through MadaCommerce: the variation must be fixed in WooCommerce.
		if ( in_array( Compatibility_Report::SALE_PRICE_NOT_SUPPORTED, $reasons, true ) ) {
			throw Business_Error::incompatible( $reasons );
		}

		$errors   = array();
		$changes  = $this->validate_variation_fields( $input, $product, $errors );
		$changes += (array) $this->resolve_price( $input, $variation, $errors );

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		if ( array() !== $changes ) {
			$this->store->update_variation( $variation_id, $changes );
			$this->publish_when_ready( $product_id );
		}

		return $this->get_variation( $product_id, $variation_id );
	}

	/**
	 * Deletes a variation.
	 *
	 * The last valid variation of a published product is protected: the product must be unpublished first.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID.
	 * @return void
	 * @throws Business_Error When the variation does not exist or is protected.
	 */
	public function delete_variation( int $product_id, int $variation_id ): void {
		$product = $this->find_product( $product_id );
		$this->find_variation( $product_id, $variation_id );

		if ( self::STATUS_PUBLISH === $product['status'] ) {
			$valid = array_filter(
				$this->list_variations( $product_id ),
				static fn( array $variation ): bool => $variation['enabled'] && $variation['is_valid']
			);

			if ( array( $variation_id ) === array_column( $valid, 'id' ) ) {
				throw new Business_Error(
					'last_variation_protected',
					__( 'This is the last valid variation of a published product. Unpublish the product first.', 'mada-commerce' ),
					409
				);
			}
		}

		$this->store->delete_variation( $variation_id );
	}

	/**
	 * Publishes a new variable product once it has a valid variation.
	 *
	 * Only products created without a status wait for this, and only while no member chose their status: a draft
	 * kept on purpose stays a draft.
	 *
	 * @param int $product_id Variable product ID.
	 * @return void
	 */
	private function publish_when_ready( int $product_id ): void {
		if ( ! $this->store->publishes_when_ready( $product_id ) ) {
			return;
		}

		$product = $this->find_product( $product_id );

		// Published or moved elsewhere in the meantime, for example in WooCommerce: nothing left to do.
		if ( self::STATUS_DRAFT !== $product['status'] ) {
			$this->store->update_product( $product_id, array( 'publish_when_ready' => false ) );
			return;
		}

		$report = $this->engine->check_product( $product_id );

		if ( null !== $report && $report->is_compatible()
			&& $this->has_valid_variation( $product, $this->variation_records( $product ), $report )
		) {
			$this->store->update_product(
				$product_id,
				array(
					'status'             => self::STATUS_PUBLISH,
					'publish_when_ready' => false,
				)
			);
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Lookups
	|--------------------------------------------------------------------------
	*/

	/**
	 * Finds a product or fails.
	 *
	 * @param int $id Product ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the product does not exist.
	 */
	private function find_product( int $id ): array {
		$product = $id > 0 ? $this->store->get_product( $id ) : null;

		if ( null === $product ) {
			throw Business_Error::not_found( 'product' );
		}

		return $product;
	}

	/**
	 * Finds a variation of a product or fails.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the variation does not exist or belongs to another product.
	 */
	private function find_variation( int $product_id, int $variation_id ): array {
		$variation = $variation_id > 0 ? $this->store->get_variation( $variation_id ) : null;

		if ( null === $variation || $product_id !== $variation['parent_id'] ) {
			throw Business_Error::not_found( 'variation' );
		}

		return $variation;
	}

	/**
	 * Variation records of a product.
	 *
	 * @param array<string, mixed> $product Product record.
	 * @return array<int, array<string, mixed>>
	 */
	private function variation_records( array $product ): array {
		return $this->store->get_variations( $product['variation_ids'] );
	}

	/**
	 * Checks that a product can be modified through MadaCommerce.
	 *
	 * @param int $id Product ID.
	 * @return Compatibility_Report
	 * @throws Business_Error When the product breaks a product-level rule.
	 */
	private function compatible_report( int $id ): Compatibility_Report {
		$report = $this->engine->check_product( $id );

		if ( null === $report ) {
			throw Business_Error::not_found( 'product' );
		}

		if ( ! $report->is_compatible() ) {
			throw Business_Error::incompatible( $report->reasons() );
		}

		return $report;
	}

	/**
	 * Fails unless the product is variable.
	 *
	 * @param array<string, mixed> $product Product record.
	 * @return void
	 * @throws Business_Error When the product is not variable.
	 */
	private function assert_variable( array $product ): void {
		if ( 'variable' !== $product['type'] ) {
			throw Business_Error::validation( array( 'product' => array( __( 'Variations can only be added to variable products.', 'mada-commerce' ) ) ) );
		}
	}

	/**
	 * Adds the compatibility report to a product record.
	 *
	 * @param array<string, mixed> $product Product record.
	 * @return array<string, mixed>
	 */
	private function with_compatibility( array $product ): array {
		$report = $this->engine->check_product( $product['id'] );

		$product['compatibility'] = array(
			'is_compatible'         => null === $report || $report->is_compatible(),
			'reasons'               => null === $report ? array() : $report->reasons(),
			'invalid_variation_ids' => null === $report ? array() : $report->invalid_variation_ids(),
		);

		return $product;
	}

	/**
	 * Adds its validity to a variation record.
	 *
	 * @param array<string, mixed>      $variation Variation record.
	 * @param Compatibility_Report|null $report    Report of the parent product.
	 * @return array<string, mixed>
	 */
	private function with_validity( array $variation, ?Compatibility_Report $report ): array {
		$reasons = null === $report ? array() : ( $report->variation_reasons()[ $variation['id'] ] ?? array() );

		$variation['is_valid'] = array() === $reasons;
		$variation['reasons']  = $reasons;

		return $variation;
	}

	/*
	|--------------------------------------------------------------------------
	| Validation
	|--------------------------------------------------------------------------
	*/

	/**
	 * Validates the fields shared by both product types. Only fields present in the request are returned.
	 *
	 * @param array<string, mixed>    $input  Request fields.
	 * @param string                  $type   Product type.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return array<string, mixed> Sanitized fields.
	 */
	private function validate_product_fields( array $input, string $type, array &$errors ): array {
		$data = array();

		if ( array_key_exists( 'name', $input ) ) {
			$name = is_string( $input['name'] ) ? sanitize_text_field( $input['name'] ) : '';
			if ( '' === $name ) {
				$errors['name'][] = __( 'The name is required.', 'mada-commerce' );
			}
			$data['name'] = $name;
		}

		foreach ( array( 'description', 'short_description' ) as $field ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			if ( null !== $input[ $field ] && ! is_string( $input[ $field ] ) ) {
				$errors[ $field ][] = __( 'This field must be text.', 'mada-commerce' );
				continue;
			}
			$data[ $field ] = wp_kses_post( (string) $input[ $field ] );
		}

		if ( array_key_exists( 'status', $input ) ) {
			if ( in_array( $input['status'], array( self::STATUS_DRAFT, self::STATUS_PUBLISH ), true ) ) {
				$data['status'] = $input['status'];
			} else {
				$errors['status'][] = __( 'The status must be "draft" or "publish".', 'mada-commerce' );
			}
		}

		$data += $this->validate_sku_and_image( $input, $errors );

		if ( array_key_exists( 'gallery_ids', $input ) ) {
			$data['gallery_ids'] = $this->validate_ids( $input['gallery_ids'], 'gallery_ids', array( $this->store, 'is_image' ), __( 'This image does not exist.', 'mada-commerce' ), $errors );
		}

		if ( array_key_exists( 'category_ids', $input ) ) {
			$data['category_ids'] = $this->validate_ids( $input['category_ids'], 'category_ids', array( $this->store, 'category_exists' ), __( 'This category does not exist.', 'mada-commerce' ), $errors );
		}

		if ( array_key_exists( 'attributes', $input ) ) {
			$data['attributes'] = $this->validate_attributes( $input['attributes'], $type, $errors );
		}

		return $data;
	}

	/**
	 * Validates `sku` and `image_id`, shared by products and variations.
	 *
	 * @param array<string, mixed>    $input  Request fields.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return array<string, mixed>
	 */
	private function validate_sku_and_image( array $input, array &$errors ): array {
		$data = array();

		if ( array_key_exists( 'sku', $input ) ) {
			if ( null !== $input['sku'] && ! is_string( $input['sku'] ) ) {
				$errors['sku'][] = __( 'This field must be text.', 'mada-commerce' );
			} else {
				$data['sku'] = sanitize_text_field( (string) $input['sku'] );
			}
		}

		if ( array_key_exists( 'image_id', $input ) ) {
			$image_id = null === $input['image_id'] ? null : Input::id( $input['image_id'] );

			if ( null !== $input['image_id'] && ( null === $image_id || ! $this->store->is_image( $image_id ) ) ) {
				$errors['image_id'][] = __( 'This image does not exist.', 'mada-commerce' );
			} else {
				$data['image_id'] = $image_id;
			}
		}

		return $data;
	}

	/**
	 * Validates a list of IDs.
	 *
	 * @param mixed                   $value   Submitted value.
	 * @param string                  $field   Field name.
	 * @param callable                $exists  Returns whether an ID is acceptable.
	 * @param string                  $message Error for an unacceptable ID.
	 * @param array<string, string[]> $errors  Errors, completed by reference.
	 * @return int[] Unique IDs, in the submitted order.
	 */
	private function validate_ids( $value, string $field, callable $exists, string $message, array &$errors ): array {
		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			$errors[ $field ][] = __( 'This field must be a list of IDs.', 'mada-commerce' );
			return array();
		}

		$ids = array();
		foreach ( $value as $index => $raw ) {
			$id = Input::id( $raw );

			if ( null === $id || ! $exists( $id ) ) {
				$errors[ $field . '.' . $index ][] = $message;
				continue;
			}

			$ids[] = $id;
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Validates the attributes of a product. The submitted list replaces the current one.
	 *
	 * @param mixed                   $value  Submitted attributes.
	 * @param string                  $type   Product type.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return array<int, array<string, mixed>>
	 */
	private function validate_attributes( $value, string $type, array &$errors ): array {
		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			$errors['attributes'][] = __( 'The attributes must be a list.', 'mada-commerce' );
			return array();
		}

		$attributes = array();
		$keys       = array();

		foreach ( $value as $index => $item ) {
			$field = 'attributes.' . $index;

			if ( ! is_array( $item ) ) {
				$errors[ $field ][] = __( 'Each attribute must be an object.', 'mada-commerce' );
				continue;
			}

			$visible   = $item['visible'] ?? true;
			$variation = $item['variation'] ?? false;

			if ( ! is_bool( $visible ) ) {
				$errors[ $field . '.visible' ][] = __( 'This field must be true or false.', 'mada-commerce' );
			}
			if ( ! is_bool( $variation ) ) {
				$errors[ $field . '.variation' ][] = __( 'This field must be true or false.', 'mada-commerce' );
			} elseif ( $variation && 'variable' !== $type ) {
				$errors[ $field . '.variation' ][] = __( 'Only variable products use attributes for variations.', 'mada-commerce' );
			}

			$attribute = array_key_exists( 'attribute_id', $item )
				? $this->validate_global_attribute( $item, $field, $errors )
				: $this->validate_custom_attribute( $item, $field, $errors );

			if ( null === $attribute ) {
				continue;
			}

			$key = self::attribute_key( $attribute );
			if ( isset( $keys[ $key ] ) ) {
				$errors[ $field ][] = __( 'This attribute is already in the list.', 'mada-commerce' );
				continue;
			}
			$keys[ $key ] = true;

			$attribute['visible']   = true === $visible;
			$attribute['variation'] = true === $variation;
			$attributes[]           = $attribute;
		}//end foreach

		return $attributes;
	}

	/**
	 * Validates a global attribute of a product.
	 *
	 * @param array<string, mixed>    $item   Submitted attribute.
	 * @param string                  $field  Field path.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return array<string, mixed>|null
	 */
	private function validate_global_attribute( array $item, string $field, array &$errors ): ?array {
		$attribute_id = Input::id( $item['attribute_id'] );
		$name         = null === $attribute_id ? null : $this->store->global_attribute_name( $attribute_id );

		if ( null === $name ) {
			$errors[ $field . '.attribute_id' ][] = __( 'This attribute does not exist.', 'mada-commerce' );
			return null;
		}

		$raw_terms = $item['term_ids'] ?? null;
		$term_ids  = $this->validate_ids(
			$raw_terms,
			$field . '.term_ids',
			fn( int $term_id ): bool => $this->store->is_attribute_term( $attribute_id, $term_id ),
			__( 'This value does not belong to the attribute.', 'mada-commerce' ),
			$errors
		);

		if ( array() === $raw_terms ) {
			$errors[ $field . '.term_ids' ][] = __( 'Choose at least one value.', 'mada-commerce' );
		}

		return array(
			'attribute_id' => $attribute_id,
			'name'         => $name,
			'term_ids'     => $term_ids,
		);
	}

	/**
	 * Validates a custom attribute of a product.
	 *
	 * @param array<string, mixed>    $item   Submitted attribute.
	 * @param string                  $field  Field path.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return array<string, mixed>|null
	 */
	private function validate_custom_attribute( array $item, string $field, array &$errors ): ?array {
		$name = isset( $item['name'] ) && is_string( $item['name'] ) ? sanitize_text_field( $item['name'] ) : '';

		if ( '' === $name ) {
			$errors[ $field . '.name' ][] = __( 'Give the attribute a name, or the ID of a global attribute.', 'mada-commerce' );
			return null;
		}

		$raw = $item['options'] ?? null;
		if ( ! is_array( $raw ) || ! array_is_list( $raw ) || array() === $raw ) {
			$errors[ $field . '.options' ][] = __( 'Give at least one value.', 'mada-commerce' );
			return null;
		}

		$options = array();
		foreach ( $raw as $index => $option ) {
			$option = is_string( $option ) ? sanitize_text_field( $option ) : '';
			$slug   = sanitize_title( $option );

			if ( '' === $slug ) {
				$errors[ $field . '.options.' . $index ][] = __( 'Each value must be non-empty text.', 'mada-commerce' );
				continue;
			}

			$options[ $slug ] = $options[ $slug ] ?? $option;
		}

		return array(
			'name'    => $name,
			'options' => array_values( $options ),
		);
	}

	/**
	 * Validates the fields of a variation present in the request.
	 *
	 * @param array<string, mixed>    $input   Request fields.
	 * @param array<string, mixed>    $product Parent product record.
	 * @param array<string, string[]> $errors  Errors, completed by reference.
	 * @return array<string, mixed>
	 */
	private function validate_variation_fields( array $input, array $product, array &$errors ): array {
		$data = $this->validate_sku_and_image( $input, $errors );

		if ( array_key_exists( 'attributes', $input ) ) {
			$data['attributes'] = $this->validate_variation_attributes( $input['attributes'], $product, $errors );
		}

		return $data;
	}

	/**
	 * Validates the attributes of a variation against those of its product.
	 *
	 * @param mixed                   $value   Submitted attributes.
	 * @param array<string, mixed>    $product Parent product record.
	 * @param array<string, string[]> $errors  Errors, completed by reference.
	 * @return array<int, array<string, mixed>> One entry per variation attribute of the product, null meaning "any".
	 */
	private function validate_variation_attributes( $value, array $product, array &$errors ): array {
		$parent = array();
		foreach ( $product['attributes'] as $attribute ) {
			if ( $attribute['variation'] ) {
				$parent[ self::attribute_key( $attribute ) ] = $attribute;
			}
		}

		if ( array() === $parent ) {
			$errors['attributes'][] = __( 'The product has no attribute used for variations.', 'mada-commerce' );
			return array();
		}

		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			$errors['attributes'][] = __( 'The attributes must be a list.', 'mada-commerce' );
			return array();
		}

		$chosen = array();
		foreach ( $value as $index => $item ) {
			$field     = 'attributes.' . $index;
			$key       = is_array( $item ) ? self::attribute_key( $item ) : null;
			$attribute = null === $key ? null : ( $parent[ $key ] ?? null );

			if ( null === $attribute ) {
				$errors[ $field ][] = __( 'The product does not use this attribute for variations.', 'mada-commerce' );
				continue;
			}
			if ( isset( $chosen[ $key ] ) ) {
				$errors[ $field ][] = __( 'This attribute is already in the list.', 'mada-commerce' );
				continue;
			}

			$chosen[ $key ] = $this->variation_value( $item, $attribute, $field, $errors );
		}

		$attributes = array();
		foreach ( $parent as $key => $attribute ) {
			$value_of_key = $chosen[ $key ] ?? null;

			$attributes[] = isset( $attribute['attribute_id'] )
				? array(
					'attribute_id' => $attribute['attribute_id'],
					'term_id'      => $value_of_key,
				)
				: array(
					'name'   => $attribute['name'],
					'option' => $value_of_key,
				);
		}

		return $attributes;
	}

	/**
	 * Validates the value a variation gives to one attribute.
	 *
	 * @param array<string, mixed>    $item      Submitted variation attribute.
	 * @param array<string, mixed>    $attribute Product attribute.
	 * @param string                  $field     Field path.
	 * @param array<string, string[]> $errors    Errors, completed by reference.
	 * @return int|string|null Term ID, option of the product, or null for "any".
	 */
	private function variation_value( array $item, array $attribute, string $field, array &$errors ) {
		if ( isset( $attribute['attribute_id'] ) ) {
			if ( null === ( $item['term_id'] ?? null ) ) {
				return null;
			}

			$term_id = Input::id( $item['term_id'] );
			if ( null === $term_id || ! in_array( $term_id, $attribute['term_ids'], true ) ) {
				$errors[ $field . '.term_id' ][] = __( 'The product does not offer this value.', 'mada-commerce' );
				return null;
			}

			return $term_id;
		}

		if ( null === ( $item['option'] ?? null ) ) {
			return null;
		}

		$slug = is_string( $item['option'] ) ? sanitize_title( $item['option'] ) : '';
		foreach ( $attribute['options'] as $option ) {
			if ( '' !== $slug && sanitize_title( $option ) === $slug ) {
				return $option;
			}
		}

		$errors[ $field . '.option' ][] = __( 'The product does not offer this value.', 'mada-commerce' );
		return null;
	}

	/**
	 * Resolves the price mode and regular price of a simple product or a variation.
	 *
	 * On update, a missing `price_type` keeps the current mode; switching to `on_request` removes the price. On
	 * creation, a missing `price_type` is deduced from the price.
	 *
	 * @param array<string, mixed>      $input   Request fields.
	 * @param array<string, mixed>|null $current Current record, or null on creation.
	 * @param array<string, string[]>   $errors  Errors, completed by reference.
	 * @return array{price_type: string, regular_price: string|null}|null Null when the price is unchanged or invalid.
	 */
	private function resolve_price( array $input, ?array $current, array &$errors ): ?array {
		$has_type  = array_key_exists( 'price_type', $input );
		$has_price = array_key_exists( 'regular_price', $input );

		if ( null !== $current && ! $has_type && ! $has_price ) {
			return null;
		}

		$type = $has_type ? $input['price_type'] : ( $current['price_type'] ?? null );
		if ( $has_type && ! Price_Type::is_valid( $type ) ) {
			$errors['price_type'][] = __( 'The price type must be "fixed" or "on_request".', 'mada-commerce' );
			return null;
		}

		$price = $has_price ? self::normalize_price( $input['regular_price'] ) : null;
		if ( false === $price ) {
			$errors['regular_price'][] = __( 'The price must be a whole number of ariary, written as text.', 'mada-commerce' );
			return null;
		}

		if ( null === $type ) {
			$type = null === $price ? Price_Type::ON_REQUEST : Price_Type::FIXED;
		}

		if ( Price_Type::ON_REQUEST === $type ) {
			if ( null !== $price ) {
				$errors['regular_price'][] = __( 'A product on request has no price: send null.', 'mada-commerce' );
				return null;
			}

			return array(
				'price_type'    => $type,
				'regular_price' => null,
			);
		}

		if ( ! $has_price ) {
			$price = $current['regular_price'] ?? null;
		}

		if ( null === $price ) {
			$errors['regular_price'][] = __( 'A fixed price is required.', 'mada-commerce' );
			return null;
		}

		if ( ! Mga_Price::is_valid( $price ) ) {
			$errors['regular_price'][] = __( 'The price must be a whole number of ariary greater than zero.', 'mada-commerce' );
			return null;
		}

		return array(
			'price_type'    => $type,
			'regular_price' => $price,
		);
	}

	/**
	 * Rejects price fields on a variable product: each variation carries its own price.
	 *
	 * @param array<string, mixed>    $input  Request fields.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return void
	 */
	private function reject_parent_price( array $input, array &$errors ): void {
		foreach ( array( 'price_type', 'regular_price' ) as $field ) {
			if ( null !== ( $input[ $field ] ?? null ) ) {
				$errors[ $field ][] = __( 'A variable product has no price of its own: set the price on each variation.', 'mada-commerce' );
			}
		}
	}

	/**
	 * Whether a variable product in the given state keeps at least one valid enabled variation.
	 *
	 * @param array<string, mixed>             $product    Product record in its future state.
	 * @param array<int, array<string, mixed>> $variations Variation records.
	 * @param Compatibility_Report             $report     Current report, for problems the API cannot see (sale prices).
	 * @return bool
	 */
	private function has_valid_variation( array $product, array $variations, Compatibility_Report $report ): bool {
		$allowed = array();
		foreach ( $product['attributes'] as $attribute ) {
			if ( $attribute['variation'] ) {
				$allowed[ self::attribute_key( $attribute ) ] = isset( $attribute['attribute_id'] )
					? array_map( 'strval', $attribute['term_ids'] )
					: array_map( 'sanitize_title', $attribute['options'] );
			}
		}

		$snapshot = array();
		foreach ( $variations as $variation ) {
			$values = array();
			foreach ( $variation['attributes'] as $attribute ) {
				$values[ self::attribute_key( $attribute ) ] = self::attribute_value( $attribute );
			}

			$known_reasons = $report->variation_reasons()[ $variation['id'] ] ?? array();

			$snapshot[ $variation['id'] ] = array(
				'status'        => $variation['enabled'] ? self::STATUS_PUBLISH : 'private',
				'price_type'    => $variation['price_type'],
				'regular_price' => (string) $variation['regular_price'],
				'sale_price'    => in_array( Compatibility_Report::SALE_PRICE_NOT_SUPPORTED, $known_reasons, true ) ? 'unsupported' : '',
				'attributes'    => $values,
			);
		}

		$result = Product_Compatibility::check(
			array(
				'type'                 => 'variable',
				'status'               => self::STATUS_PUBLISH,
				'price_type'           => null,
				'regular_price'        => '',
				'sale_price'           => '',
				'variation_attributes' => $allowed,
				'variations'           => $snapshot,
			)
		);

		return ! in_array( Compatibility_Report::NO_VALID_VARIATION, $result->reasons(), true );
	}

	/**
	 * Key identifying an attribute: `g{id}` for a global attribute, `c{slug}` for a custom one.
	 *
	 * @param array<string, mixed> $attribute Product or variation attribute.
	 * @return string|null Null when the attribute has neither an ID nor a name.
	 */
	private static function attribute_key( array $attribute ): ?string {
		if ( isset( $attribute['attribute_id'] ) ) {
			$id = Input::id( $attribute['attribute_id'] );
			return null === $id ? null : 'g' . $id;
		}

		$name = isset( $attribute['name'] ) && is_string( $attribute['name'] ) ? sanitize_title( $attribute['name'] ) : '';

		return '' === $name ? null : 'c' . $name;
	}

	/**
	 * Value of a variation attribute, in the form the compatibility rules compare ('' for any).
	 *
	 * @param array<string, mixed> $attribute Variation attribute.
	 * @return string
	 */
	private static function attribute_value( array $attribute ): string {
		if ( array_key_exists( 'term_id', $attribute ) ) {
			return null === $attribute['term_id'] ? '' : (string) $attribute['term_id'];
		}

		return null === ( $attribute['option'] ?? null ) ? '' : sanitize_title( (string) $attribute['option'] );
	}

	/**
	 * Normalizes a submitted price.
	 *
	 * @param mixed $price Submitted price.
	 * @return string|null|false The price as text, null for no price, false for an unusable value.
	 */
	private static function normalize_price( $price ) {
		if ( null === $price ) {
			return null;
		}

		if ( is_int( $price ) ) {
			return (string) $price;
		}

		if ( ! is_string( $price ) ) {
			return false;
		}

		$price = trim( $price );

		return '' === $price ? null : $price;
	}
}

<?php
/**
 * Global attribute management.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

use MadaCommerce\Core\Business_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Creates, reads, updates and deletes global attributes and their terms.
 *
 * Custom attributes stay inside products and are managed through the product endpoints.
 *
 * @since 0.1.0
 */
final class Attribute_Service {

	/**
	 * Term orderings WooCommerce supports.
	 */
	public const ORDER_BY = array( 'menu_order', 'name', 'name_num', 'id' );

	/**
	 * Attribute store.
	 *
	 * @var Attribute_Store
	 */
	private Attribute_Store $store;

	/**
	 * Constructor.
	 *
	 * @param Attribute_Store $store Attribute store.
	 */
	public function __construct( Attribute_Store $store ) {
		$this->store = $store;
	}

	/*
	|--------------------------------------------------------------------------
	| Attributes
	|--------------------------------------------------------------------------
	*/

	/**
	 * Lists attributes.
	 *
	 * @param int $page     Page number.
	 * @param int $per_page Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function list_attributes( int $page, int $per_page ): array {
		$all = $this->store->list_attributes();

		return array(
			'items' => array_slice( $all, ( $page - 1 ) * $per_page, $per_page ),
			'total' => count( $all ),
		);
	}

	/**
	 * Returns an attribute.
	 *
	 * @param int $id Attribute ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the attribute does not exist.
	 */
	public function get_attribute( int $id ): array {
		$attribute = $this->store->get_attribute( $id );
		if ( null === $attribute ) {
			throw Business_Error::not_found( 'attribute' );
		}

		return $attribute;
	}

	/**
	 * Creates an attribute.
	 *
	 * @param array<string, mixed> $input Request fields.
	 * @return array<string, mixed> Created attribute.
	 * @throws Business_Error When the data is invalid.
	 */
	public function create_attribute( array $input ): array {
		$errors = array();

		if ( ! array_key_exists( 'name', $input ) ) {
			$errors['name'][] = __( 'The name is required.', 'mada-commerce' );
		}

		$data = $this->validate_attribute( $input, $errors );

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		$id = $this->store->create_attribute(
			$data + array(
				'slug'         => '',
				'type'         => 'select',
				'order_by'     => 'menu_order',
				'has_archives' => false,
			)
		);

		return $this->get_attribute( $id );
	}

	/**
	 * Updates an attribute. Fields absent from the request keep their value.
	 *
	 * @param int                  $id    Attribute ID.
	 * @param array<string, mixed> $input Request fields.
	 * @return array<string, mixed> Updated attribute.
	 * @throws Business_Error When the attribute does not exist or the data is invalid.
	 */
	public function update_attribute( int $id, array $input ): array {
		$this->get_attribute( $id );

		$errors  = array();
		$changes = $this->validate_attribute( $input, $errors );

		if ( array_key_exists( 'slug', $changes ) && '' === $changes['slug'] ) {
			$errors['slug'][] = __( 'The slug cannot be empty.', 'mada-commerce' );
		}

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		if ( array() !== $changes ) {
			$this->store->update_attribute( $id, $changes );
		}

		return $this->get_attribute( $id );
	}

	/**
	 * Deletes an unused attribute and its terms.
	 *
	 * @param int $id Attribute ID.
	 * @return void
	 * @throws Business_Error When the attribute does not exist or is used.
	 */
	public function delete_attribute( int $id ): void {
		$this->get_attribute( $id );

		if ( $this->store->attribute_in_use( $id ) ) {
			throw Business_Error::conflict(
				'attribute_in_use',
				__( 'Products or variations still use this attribute. Remove it from them before deleting it.', 'mada-commerce' )
			);
		}

		$this->store->delete_attribute( $id );
	}

	/*
	|--------------------------------------------------------------------------
	| Terms
	|--------------------------------------------------------------------------
	*/

	/**
	 * Lists the terms of an attribute.
	 *
	 * @param int                    $attribute_id Attribute ID.
	 * @param array{search?: string} $filters      Validated filters.
	 * @param int                    $page         Page number.
	 * @param int                    $per_page     Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 * @throws Business_Error When the attribute does not exist.
	 */
	public function list_terms( int $attribute_id, array $filters, int $page, int $per_page ): array {
		$this->get_attribute( $attribute_id );

		return $this->store->query_terms( $attribute_id, $filters, $page, $per_page );
	}

	/**
	 * Returns a term.
	 *
	 * @param int $attribute_id Attribute ID.
	 * @param int $term_id      Term ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the attribute or the term does not exist.
	 */
	public function get_term( int $attribute_id, int $term_id ): array {
		$this->get_attribute( $attribute_id );

		$term = $this->store->get_term( $attribute_id, $term_id );
		if ( null === $term ) {
			throw Business_Error::not_found( 'term' );
		}

		return $term;
	}

	/**
	 * Creates a term.
	 *
	 * @param int                  $attribute_id Attribute ID.
	 * @param array<string, mixed> $input        Request fields.
	 * @return array<string, mixed> Created term.
	 * @throws Business_Error When the attribute does not exist or the data is invalid.
	 */
	public function create_term( int $attribute_id, array $input ): array {
		$this->get_attribute( $attribute_id );

		$errors = array();
		if ( ! array_key_exists( 'name', $input ) ) {
			$errors['name'][] = __( 'The name is required.', 'mada-commerce' );
		}

		$data = $this->validate_term( $attribute_id, $input, 0, $errors );

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		return $this->get_term( $attribute_id, $this->store->create_term( $attribute_id, $data ) );
	}

	/**
	 * Updates a term. Fields absent from the request keep their value.
	 *
	 * @param int                  $attribute_id Attribute ID.
	 * @param int                  $term_id      Term ID.
	 * @param array<string, mixed> $input        Request fields.
	 * @return array<string, mixed> Updated term.
	 * @throws Business_Error When the term does not exist or the data is invalid.
	 */
	public function update_term( int $attribute_id, int $term_id, array $input ): array {
		$this->get_term( $attribute_id, $term_id );

		$errors  = array();
		$changes = $this->validate_term( $attribute_id, $input, $term_id, $errors );

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		if ( array() !== $changes ) {
			$this->store->update_term( $attribute_id, $term_id, $changes );
		}

		return $this->get_term( $attribute_id, $term_id );
	}

	/**
	 * Deletes an unused term.
	 *
	 * @param int $attribute_id Attribute ID.
	 * @param int $term_id      Term ID.
	 * @return void
	 * @throws Business_Error When the term does not exist or is used.
	 */
	public function delete_term( int $attribute_id, int $term_id ): void {
		$this->get_term( $attribute_id, $term_id );

		if ( $this->store->term_in_use( $attribute_id, $term_id ) ) {
			throw Business_Error::conflict(
				'term_in_use',
				__( 'Products or variations still use this value. Remove it from them before deleting it.', 'mada-commerce' )
			);
		}

		$this->store->delete_term( $attribute_id, $term_id );
	}

	/*
	|--------------------------------------------------------------------------
	| Validation
	|--------------------------------------------------------------------------
	*/

	/**
	 * Validates the attribute fields present in the request.
	 *
	 * @param array<string, mixed>    $input  Request fields.
	 * @param array<string, string[]> $errors Errors, completed by reference.
	 * @return array<string, mixed>
	 */
	private function validate_attribute( array $input, array &$errors ): array {
		$data = array();

		$name = Input::name( $input, 'name', $errors );
		if ( null !== $name ) {
			$data['name'] = $name;
		}

		if ( array_key_exists( 'slug', $input ) ) {
			if ( null !== $input['slug'] && ! is_string( $input['slug'] ) ) {
				$errors['slug'][] = __( 'This field must be text.', 'mada-commerce' );
			} else {
				$data['slug'] = sanitize_title( (string) $input['slug'] );
			}
		}

		if ( array_key_exists( 'type', $input ) ) {
			$types = $this->store->types();
			if ( in_array( $input['type'], $types, true ) ) {
				$data['type'] = $input['type'];
			} else {
				/* translators: %s: allowed values, separated by commas. */
				$errors['type'][] = sprintf( __( 'Allowed values: %s.', 'mada-commerce' ), implode( ', ', $types ) );
			}
		}

		if ( array_key_exists( 'order_by', $input ) ) {
			if ( in_array( $input['order_by'], self::ORDER_BY, true ) ) {
				$data['order_by'] = $input['order_by'];
			} else {
				/* translators: %s: allowed values, separated by commas. */
				$errors['order_by'][] = sprintf( __( 'Allowed values: %s.', 'mada-commerce' ), implode( ', ', self::ORDER_BY ) );
			}
		}

		if ( array_key_exists( 'has_archives', $input ) ) {
			if ( is_bool( $input['has_archives'] ) ) {
				$data['has_archives'] = $input['has_archives'];
			} else {
				$errors['has_archives'][] = __( 'This field must be true or false.', 'mada-commerce' );
			}
		}

		return $data;
	}

	/**
	 * Validates the term fields present in the request.
	 *
	 * @param int                     $attribute_id Attribute ID.
	 * @param array<string, mixed>    $input        Request fields.
	 * @param int                     $term_id      Term being updated, 0 on creation.
	 * @param array<string, string[]> $errors       Errors, completed by reference.
	 * @return array<string, mixed>
	 */
	private function validate_term( int $attribute_id, array $input, int $term_id, array &$errors ): array {
		$data = array();

		$name = Input::name( $input, 'name', $errors );
		if ( null !== $name ) {
			if ( $this->store->term_name_taken( $attribute_id, $name, $term_id ) ) {
				$errors['name'][] = __( 'This attribute already has a value with this name.', 'mada-commerce' );
			}
			$data['name'] = $name;
		}

		$description = Input::description( $input, 'description', $errors );
		if ( null !== $description ) {
			$data['description'] = $description;
		}

		return $data;
	}
}

<?php
/**
 * Category management.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

use MadaCommerce\Core\Business_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Creates, reads, updates and deletes product categories.
 *
 * @since 0.2.0
 */
final class Category_Service {

	/**
	 * Category store.
	 *
	 * @var Category_Store
	 */
	private Category_Store $store;

	/**
	 * Media store, used to check category images.
	 *
	 * @var Media_Store
	 */
	private Media_Store $media;

	/**
	 * Constructor.
	 *
	 * @param Category_Store $store Category store.
	 * @param Media_Store    $media Media store.
	 */
	public function __construct( Category_Store $store, Media_Store $media ) {
		$this->store = $store;
		$this->media = $media;
	}

	/**
	 * Lists categories.
	 *
	 * @param array{parent?: int, search?: string} $filters  Validated filters.
	 * @param int                                  $page     Page number.
	 * @param int                                  $per_page Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function list_categories( array $filters, int $page, int $per_page ): array {
		return $this->store->query_categories( $filters, $page, $per_page );
	}

	/**
	 * Returns a category.
	 *
	 * @param int $id Category ID.
	 * @return array<string, mixed>
	 * @throws Business_Error When the category does not exist.
	 */
	public function get_category( int $id ): array {
		$category = $this->store->get_category( $id );
		if ( null === $category ) {
			throw Business_Error::not_found( 'category' );
		}

		return $category;
	}

	/**
	 * Creates a category.
	 *
	 * @param array<string, mixed> $input Request fields.
	 * @return array<string, mixed> Created category.
	 * @throws Business_Error When the data is invalid.
	 */
	public function create_category( array $input ): array {
		$errors = array();

		if ( ! array_key_exists( 'name', $input ) ) {
			$errors['name'][] = __( 'The name is required.', 'mada-commerce' );
		}

		$data = $this->validate( $input, null, $errors );

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		return $this->get_category( $this->store->create_category( $data + array( 'parent' => null ) ) );
	}

	/**
	 * Updates a category. Fields absent from the request keep their value.
	 *
	 * @param int                  $id    Category ID.
	 * @param array<string, mixed> $input Request fields.
	 * @return array<string, mixed> Updated category.
	 * @throws Business_Error When the category does not exist or the data is invalid.
	 */
	public function update_category( int $id, array $input ): array {
		$current = $this->get_category( $id );
		$errors  = array();
		$changes = $this->validate( $input, $current, $errors );

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		if ( array() !== $changes ) {
			$this->store->update_category( $id, $changes );
		}

		return $this->get_category( $id );
	}

	/**
	 * Deletes an empty category.
	 *
	 * @param int $id Category ID.
	 * @return void
	 * @throws Business_Error When the category does not exist, still holds products or sub-categories, or is the default category.
	 */
	public function delete_category( int $id ): void {
		$category = $this->get_category( $id );

		if ( $this->store->is_default( $id ) ) {
			throw Business_Error::conflict(
				'default_category_protected',
				__( 'This is the default category of the shop: products without category are placed in it. It cannot be deleted.', 'mada-commerce' )
			);
		}

		if ( $category['product_count'] > 0 || $this->store->has_children( $id ) ) {
			throw Business_Error::conflict(
				'category_not_empty',
				__( 'Move its products and sub-categories to another category before deleting it.', 'mada-commerce' )
			);
		}

		$this->store->delete_category( $id );
	}

	/**
	 * Validates the fields present in the request.
	 *
	 * @param array<string, mixed>      $input   Request fields.
	 * @param array<string, mixed>|null $current Current category, null on creation.
	 * @param array<string, string[]>   $errors  Errors, completed by reference.
	 * @return array<string, mixed> Validated fields.
	 */
	private function validate( array $input, ?array $current, array &$errors ): array {
		$data = array();

		$name = Input::name( $input, 'name', $errors );
		if ( null !== $name ) {
			$data['name'] = $name;
		}

		$description = Input::description( $input, 'description', $errors );
		if ( null !== $description ) {
			$data['description'] = $description;
		}

		if ( array_key_exists( 'parent', $input ) ) {
			$parent = null === $input['parent'] || 0 === $input['parent'] ? null : Input::id( $input['parent'] );

			if ( null !== $input['parent'] && 0 !== $input['parent'] && ( null === $parent || null === $this->store->get_category( $parent ) ) ) {
				$errors['parent'][] = __( 'This category does not exist.', 'mada-commerce' );
			} elseif ( null !== $parent && null !== $current && in_array( $current['id'], $this->store->lineage( $parent ), true ) ) {
				$errors['parent'][] = __( 'A category cannot be placed under itself or one of its sub-categories.', 'mada-commerce' );
			} else {
				$data['parent'] = $parent;
			}
		}

		if ( array_key_exists( 'image_id', $input ) ) {
			$image_id = null === $input['image_id'] ? null : Input::id( $input['image_id'] );

			if ( null !== $input['image_id'] && ( null === $image_id || ! $this->media->is_available_image( $image_id ) ) ) {
				$errors['image_id'][] = __( 'This image does not exist.', 'mada-commerce' );
			} else {
				$data['image_id'] = $image_id;
			}
		}

		$final_name   = $data['name'] ?? $current['name'] ?? null;
		$final_parent = array_key_exists( 'parent', $data ) ? $data['parent'] : ( $current['parent'] ?? null );
		$renamed      = isset( $data['name'] ) || array_key_exists( 'parent', $data );

		if ( null !== $final_name && $renamed && ! isset( $errors['name'] ) && ! isset( $errors['parent'] )
			&& $this->store->name_taken( $final_name, (int) $final_parent, (int) ( $current['id'] ?? 0 ) )
		) {
			$errors['name'][] = __( 'Another category with this name already exists at this level.', 'mada-commerce' );
		}

		return $data;
	}
}

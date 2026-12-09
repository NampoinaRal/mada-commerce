<?php
/**
 * Category storage contract.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes product categories.
 *
 * A category record is an array with `id`, `name`, `slug`, `description`, `parent` (ID or null), `image_id` (ID or
 * null) and `product_count` (products of any status except the trash).
 *
 * @since 0.2.0
 */
interface Category_Store {

	/**
	 * Returns a category.
	 *
	 * @param int $id Category ID.
	 * @return array<string, mixed>|null Record, or null when the category does not exist.
	 */
	public function get_category( int $id ): ?array;

	/**
	 * Returns one page of categories, ordered by name.
	 *
	 * @param array{parent?: int, search?: string} $filters  Filters. `parent` 0 selects the top-level categories.
	 * @param int                                  $page     Page number.
	 * @param int                                  $per_page Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query_categories( array $filters, int $page, int $per_page ): array;

	/**
	 * Creates a category.
	 *
	 * @param array<string, mixed> $data Validated `name`, `description`, `parent` and `image_id`.
	 * @return int Category ID.
	 */
	public function create_category( array $data ): int;

	/**
	 * Updates a category with the validated fields present in `$changes`.
	 *
	 * @param int                  $id      Category ID.
	 * @param array<string, mixed> $changes Validated fields.
	 * @return void
	 */
	public function update_category( int $id, array $changes ): void;

	/**
	 * Deletes a category permanently.
	 *
	 * @param int $id Category ID.
	 * @return void
	 */
	public function delete_category( int $id ): void;

	/**
	 * Returns the IDs of a category and of all its ancestors.
	 *
	 * @param int $id Category ID.
	 * @return int[]
	 */
	public function lineage( int $id ): array;

	/**
	 * Returns whether a category has sub-categories.
	 *
	 * @param int $id Category ID.
	 * @return bool
	 */
	public function has_children( int $id ): bool;

	/**
	 * Returns whether a category is the default category of WooCommerce, which cannot be deleted.
	 *
	 * @param int $id Category ID.
	 * @return bool
	 */
	public function is_default( int $id ): bool;

	/**
	 * Returns whether another category with this name already exists under the same parent.
	 *
	 * @param string $name       Name.
	 * @param int    $parent_id  Parent ID, 0 for the top level.
	 * @param int    $exclude_id Category to ignore, 0 for none.
	 * @return bool
	 */
	public function name_taken( string $name, int $parent_id, int $exclude_id ): bool;
}

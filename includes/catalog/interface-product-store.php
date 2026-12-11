<?php
/**
 * Product storage contract.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

use MadaCommerce\Core\Business_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes products and variations in the catalogue engine.
 *
 * The store only converts data: every business rule is checked by Product_Service before a write. Records use the
 * API vocabulary, never the engine's internal structures.
 *
 * Product record: `id`, `type`, `status`, `name`, `slug`, `permalink`, `description`, `short_description`, `sku`,
 * `price_type` (null for variable products), `regular_price` (string or null), `image_id` (int or null),
 * `gallery_ids`, `category_ids`, `attributes`, `variation_ids`, `date_created`, `date_modified`.
 *
 * Product attribute: `attribute_id` (global attribute) or `name` (custom attribute); `term_ids` (global) or
 * `options` (custom); `visible`; `variation`. Global attributes also carry `name` when read.
 *
 * Variation record: `id`, `parent_id`, `enabled`, `attributes`, `sku`, `price_type`, `regular_price`, `image_id`,
 * `date_created`, `date_modified`. A variation attribute is `{attribute_id, term_id}` or `{name, option}`; a null
 * `term_id` or `option` means "any value".
 *
 * @since 0.1.0
 */
interface Product_Store {

	/**
	 * Finds a product. Variations, trashed products and auto-drafts are not products.
	 *
	 * @param int $id Product ID.
	 * @return array<string, mixed>|null
	 */
	public function get_product( int $id ): ?array;

	/**
	 * Lists products of the supported types.
	 *
	 * @param array<string, mixed> $filters  `search`, `status`, `type`, `category`, `price_type`, `orderby`, `order`.
	 * @param int                  $page     Page number, from 1.
	 * @param int                  $per_page Items per page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query_products( array $filters, int $page, int $per_page ): array;

	/**
	 * Creates a product.
	 *
	 * @param string               $type Product type.
	 * @param array<string, mixed> $data Validated fields.
	 * @return int Product ID.
	 * @throws Business_Error When the engine refuses a value (for example a duplicate SKU).
	 */
	public function create_product( string $type, array $data ): int;

	/**
	 * Updates the given fields of a product.
	 *
	 * @param int                  $id      Product ID.
	 * @param array<string, mixed> $changes Validated fields to change.
	 * @return void
	 * @throws Business_Error When the engine refuses a value.
	 */
	public function update_product( int $id, array $changes ): void;

	/**
	 * Whether a new variable product waits for a valid variation to be published.
	 *
	 * Set with the `publish_when_ready` field of create_product() and update_product().
	 *
	 * @since 0.1.0
	 *
	 * @param int $id Product ID.
	 * @return bool
	 */
	public function publishes_when_ready( int $id ): bool;

	/**
	 * Moves a product to the trash.
	 *
	 * @param int $id Product ID.
	 * @return void
	 */
	public function trash_product( int $id ): void;

	/**
	 * Finds a variation.
	 *
	 * @param int $id Variation ID.
	 * @return array<string, mixed>|null
	 */
	public function get_variation( int $id ): ?array;

	/**
	 * Finds variations, read together. Missing ones are left out.
	 *
	 * @param int[] $ids Variation IDs, in the order to return.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_variations( array $ids ): array;

	/**
	 * Creates an enabled variation.
	 *
	 * @param int                  $parent_id Variable product ID.
	 * @param array<string, mixed> $data      Validated fields.
	 * @return int Variation ID.
	 * @throws Business_Error When the engine refuses a value.
	 */
	public function create_variation( int $parent_id, array $data ): int;

	/**
	 * Updates the given fields of a variation.
	 *
	 * @param int                  $id      Variation ID.
	 * @param array<string, mixed> $changes Validated fields to change.
	 * @return void
	 * @throws Business_Error When the engine refuses a value.
	 */
	public function update_variation( int $id, array $changes ): void;

	/**
	 * Deletes a variation permanently, as the engine has no trash for variations.
	 *
	 * @param int $id Variation ID.
	 * @return void
	 */
	public function delete_variation( int $id ): void;

	/**
	 * Name of a global attribute.
	 *
	 * @param int $attribute_id Global attribute ID.
	 * @return string|null Null when no global attribute has this ID.
	 */
	public function global_attribute_name( int $attribute_id ): ?string;

	/**
	 * Whether a term belongs to a global attribute.
	 *
	 * @param int $attribute_id Global attribute ID.
	 * @param int $term_id      Term ID.
	 * @return bool
	 */
	public function is_attribute_term( int $attribute_id, int $term_id ): bool;

	/**
	 * Whether a product category exists.
	 *
	 * @param int $category_id Category ID.
	 * @return bool
	 */
	public function category_exists( int $category_id ): bool;

	/**
	 * Whether an attachment is an image products may use: uploaded through MadaCommerce or already in the catalogue.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public function is_image( int $attachment_id ): bool;
}

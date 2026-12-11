<?php
/**
 * Global attribute storage contract.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Catalog;

use MadaCommerce\Core\Business_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes global product attributes and their terms.
 *
 * An attribute record is an array with `id`, `name`, `slug`, `type`, `order_by` and `has_archives`.
 * A term record is an array with `id`, `name`, `slug` and `description`.
 *
 * @since 0.1.0
 */
interface Attribute_Store {

	/**
	 * Returns an attribute.
	 *
	 * @param int $id Attribute ID.
	 * @return array<string, mixed>|null Record, or null when the attribute does not exist.
	 */
	public function get_attribute( int $id ): ?array;

	/**
	 * Returns every attribute, ordered by name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function list_attributes(): array;

	/**
	 * Attribute types the shop supports.
	 *
	 * @return string[]
	 */
	public function types(): array;

	/**
	 * Creates an attribute.
	 *
	 * @param array<string, mixed> $data Validated `name`, `slug` (empty to derive it from the name), `type`, `order_by`
	 *                                   and `has_archives`.
	 * @return int Attribute ID.
	 * @throws Business_Error When the slug is refused.
	 */
	public function create_attribute( array $data ): int;

	/**
	 * Updates an attribute. Products and variations follow a slug change.
	 *
	 * @param int                  $id      Attribute ID.
	 * @param array<string, mixed> $changes Validated fields.
	 * @return void
	 * @throws Business_Error When the slug is refused.
	 */
	public function update_attribute( int $id, array $changes ): void;

	/**
	 * Deletes an attribute and its terms.
	 *
	 * @param int $id Attribute ID.
	 * @return void
	 */
	public function delete_attribute( int $id ): void;

	/**
	 * Returns whether a product or a variation outside the trash uses the attribute.
	 *
	 * @param int $id Attribute ID.
	 * @return bool
	 */
	public function attribute_in_use( int $id ): bool;

	/**
	 * Returns a term of an attribute.
	 *
	 * @param int $attribute_id Attribute ID.
	 * @param int $term_id      Term ID.
	 * @return array<string, mixed>|null Record, or null when the term does not belong to the attribute.
	 */
	public function get_term( int $attribute_id, int $term_id ): ?array;

	/**
	 * Returns one page of the terms of an attribute, ordered by name.
	 *
	 * @param int                    $attribute_id Attribute ID.
	 * @param array{search?: string} $filters      Filters.
	 * @param int                    $page         Page number.
	 * @param int                    $per_page     Page size.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query_terms( int $attribute_id, array $filters, int $page, int $per_page ): array;

	/**
	 * Creates a term.
	 *
	 * @param int                  $attribute_id Attribute ID.
	 * @param array<string, mixed> $data         Validated `name` and `description`.
	 * @return int Term ID.
	 */
	public function create_term( int $attribute_id, array $data ): int;

	/**
	 * Updates a term. Its slug never changes, because variations refer to it.
	 *
	 * @param int                  $attribute_id Attribute ID.
	 * @param int                  $term_id      Term ID.
	 * @param array<string, mixed> $changes      Validated fields.
	 * @return void
	 */
	public function update_term( int $attribute_id, int $term_id, array $changes ): void;

	/**
	 * Deletes a term.
	 *
	 * @param int $attribute_id Attribute ID.
	 * @param int $term_id      Term ID.
	 * @return void
	 */
	public function delete_term( int $attribute_id, int $term_id ): void;

	/**
	 * Returns whether a product or a variation outside the trash uses the term.
	 *
	 * @param int $attribute_id Attribute ID.
	 * @param int $term_id      Term ID.
	 * @return bool
	 */
	public function term_in_use( int $attribute_id, int $term_id ): bool;

	/**
	 * Returns whether another term of the attribute has this name.
	 *
	 * @param int    $attribute_id Attribute ID.
	 * @param string $name         Name.
	 * @param int    $exclude_id   Term to ignore, 0 for none.
	 * @return bool
	 */
	public function term_name_taken( int $attribute_id, string $name, int $exclude_id ): bool;
}

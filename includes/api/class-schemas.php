<?php
/**
 * REST resource schemas.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

defined( 'ABSPATH' ) || exit;

/**
 * JSON schemas of the API resources, published through the REST index (`OPTIONS` requests).
 *
 * They document the contract; validation is done by the services, which return the error format of the contract.
 *
 * @since 0.2.0
 */
final class Schemas {

	/**
	 * Product schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function product(): array {
		return self::schema(
			'madacommerce-product',
			array(
				'id'                => self::read_only( 'integer', 'Product ID.' ),
				'type'              => array(
					'type'        => 'string',
					'enum'        => array( 'simple', 'variable' ),
					'description' => 'Product type. Required on creation, cannot change afterwards.',
				),
				'status'            => array(
					'type'        => 'string',
					'enum'        => array( 'draft', 'publish' ),
					'description' => 'Publication status. New products are drafts. A variable product needs a valid variation to be published.',
				),
				'name'              => array(
					'type'        => 'string',
					'description' => 'Name. Required on creation.',
				),
				'slug'              => self::read_only( 'string', 'URL slug.' ),
				'permalink'         => self::read_only( 'string', 'Public URL.' ),
				'description'       => array( 'type' => 'string' ),
				'short_description' => array( 'type' => 'string' ),
				'sku'               => array(
					'type'        => 'string',
					'description' => 'Unique reference, optional.',
				),
				'price_type'        => array(
					'type'        => array( 'string', 'null' ),
					'enum'        => array( 'fixed', 'on_request', null ),
					'description' => 'Price mode of a simple product. Null for variable products: each variation has its own.',
				),
				'regular_price'     => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'Whole number of ariary (MGA) as text, for example "12500". Null when on request and for variable products.',
				),
				'image_id'          => array( 'type' => array( 'integer', 'null' ) ),
				'gallery_ids'       => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'category_ids'      => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'attributes'        => array(
					'type'        => 'array',
					'description' => 'Global attribute: {attribute_id, term_ids, visible, variation}. Custom attribute: {name, options, visible, variation}. The list replaces the current one.',
					'items'       => array( 'type' => 'object' ),
				),
				'variation_ids'     => self::read_only( 'array', 'Variations of a variable product.' ),
				'date_created'      => self::read_only( 'string', 'ISO 8601, UTC.' ),
				'date_modified'     => self::read_only( 'string', 'ISO 8601, UTC.' ),
				'compatibility'     => self::read_only( 'object', 'Whether the product follows the catalogue rules: {is_compatible, reasons, invalid_variation_ids}.' ),
			)
		);
	}

	/**
	 * Variation schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function variation(): array {
		return self::schema(
			'madacommerce-variation',
			array(
				'id'            => self::read_only( 'integer', 'Variation ID.' ),
				'parent_id'     => self::read_only( 'integer', 'Variable product ID.' ),
				'enabled'       => self::read_only( 'boolean', 'Whether the variation is enabled.' ),
				'attributes'    => array(
					'type'        => 'array',
					'description' => 'Global attribute: {attribute_id, term_id}. Custom attribute: {name, option}. Null term_id or option means any value; attributes left out mean any value.',
					'items'       => array( 'type' => 'object' ),
				),
				'sku'           => array( 'type' => 'string' ),
				'price_type'    => array(
					'type' => 'string',
					'enum' => array( 'fixed', 'on_request' ),
				),
				'regular_price' => array(
					'type'        => array( 'string', 'null' ),
					'description' => 'Whole number of ariary (MGA) as text. Null when on request.',
				),
				'image_id'      => array( 'type' => array( 'integer', 'null' ) ),
				'date_created'  => self::read_only( 'string', 'ISO 8601, UTC.' ),
				'date_modified' => self::read_only( 'string', 'ISO 8601, UTC.' ),
				'is_valid'      => self::read_only( 'boolean', 'Whether the variation follows the catalogue rules.' ),
				'reasons'       => self::read_only( 'array', 'Rules the variation breaks.' ),
			)
		);
	}

	/**
	 * System status schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function system_status(): array {
		return self::schema(
			'madacommerce-system-status',
			array(
				'catalog_available' => self::read_only( 'boolean', 'Whether catalogue operations can run.' ),
				'checks'            => self::read_only( 'array', 'Each check: {code, passed, label}.' ),
			)
		);
	}

	/**
	 * Wraps properties in a schema.
	 *
	 * @param string               $title      Schema title.
	 * @param array<string, mixed> $properties Properties.
	 * @return array<string, mixed>
	 */
	private static function schema( string $title, array $properties ): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => $title,
			'type'       => 'object',
			'properties' => $properties,
		);
	}

	/**
	 * A read-only property.
	 *
	 * @param string $type        JSON type.
	 * @param string $description Description.
	 * @return array<string, mixed>
	 */
	private static function read_only( string $type, string $description ): array {
		return array(
			'type'        => $type,
			'description' => $description,
			'readonly'    => true,
		);
	}
}

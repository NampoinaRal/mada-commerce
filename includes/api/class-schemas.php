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
 * @since 0.1.0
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
	 * Category schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function category(): array {
		return self::schema(
			'madacommerce-category',
			array(
				'id'            => self::read_only( 'integer', 'Category ID.' ),
				'name'          => array(
					'type'        => 'string',
					'description' => 'Name, unique among the categories of the same parent. Required on creation.',
				),
				'slug'          => self::read_only( 'string', 'URL slug, derived from the name on creation.' ),
				'description'   => array( 'type' => 'string' ),
				'parent'        => array(
					'type'        => array( 'integer', 'null' ),
					'description' => 'Parent category ID, null for the top level.',
				),
				'image_id'      => array(
					'type'        => array( 'integer', 'null' ),
					'description' => 'Image uploaded through MadaCommerce or already used by the catalogue.',
				),
				'product_count' => self::read_only( 'integer', 'Products of any status except the trash. A category with products or sub-categories cannot be deleted.' ),
			)
		);
	}

	/**
	 * Global attribute schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function attribute(): array {
		return self::schema(
			'madacommerce-attribute',
			array(
				'id'           => self::read_only( 'integer', 'Attribute ID.' ),
				'name'         => array(
					'type'        => 'string',
					'description' => 'Name. Required on creation.',
				),
				'slug'         => array(
					'type'        => 'string',
					'description' => 'Identifier without the "pa_" prefix, derived from the name when absent. Products and variations follow a change.',
				),
				'type'         => array(
					'type'        => 'string',
					'description' => 'Attribute type supported by the shop. Default "select".',
				),
				'order_by'     => array(
					'type'        => 'string',
					'enum'        => array( 'menu_order', 'name', 'name_num', 'id' ),
					'description' => 'Order of the values on the shop. Default "menu_order".',
				),
				'has_archives' => array(
					'type'        => 'boolean',
					'description' => 'Whether the shop has a page per value. Default false.',
				),
			)
		);
	}

	/**
	 * Attribute term schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function attribute_term(): array {
		return self::schema(
			'madacommerce-attribute-term',
			array(
				'id'          => self::read_only( 'integer', 'Term ID.' ),
				'name'        => array(
					'type'        => 'string',
					'description' => 'Value, unique within the attribute. Required on creation.',
				),
				'slug'        => self::read_only( 'string', 'Derived from the name on creation, never changed: variations refer to it.' ),
				'description' => array( 'type' => 'string' ),
			)
		);
	}

	/**
	 * Media schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function media(): array {
		return self::schema(
			'madacommerce-media',
			array(
				'id'            => self::read_only( 'integer', 'Attachment ID, used as image_id and in gallery_ids.' ),
				'url'           => self::read_only( 'string', 'Full-size image URL. Presentation only, not an identifier.' ),
				'thumbnail_url' => self::read_only( 'string', 'Thumbnail URL.' ),
				'width'         => self::read_only( 'integer', 'Width in pixels.' ),
				'height'        => self::read_only( 'integer', 'Height in pixels.' ),
				'alt_text'      => array(
					'type'        => 'string',
					'description' => 'Alternative text, set on upload only.',
				),
				'mime_type'     => self::read_only( 'string', 'image/jpeg, image/png or image/webp.' ),
				'date_created'  => self::read_only( 'string', 'ISO 8601, UTC.' ),
			)
		);
	}

	/**
	 * Member schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function member(): array {
		return self::schema( 'madacommerce-member', self::member_properties() );
	}

	/**
	 * Personal profile schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function profile(): array {
		$properties = self::member_properties();

		foreach ( array( 'display_name', 'first_name', 'last_name' ) as $field ) {
			unset( $properties[ $field ]['readonly'] );
		}

		$properties['email']         = array(
			'type'        => 'string',
			'description' => 'A new address replaces the current one only after confirmation through a link sent to it.',
		);
		$properties['pending_email'] = self::read_only( 'string', 'Address waiting for confirmation, or null.' );
		$properties['description']   = array( 'type' => 'string' );
		$properties['locale']        = array(
			'type'        => 'string',
			'description' => 'Language of the account, among the languages installed on the site. Empty for the site language.',
		);
		$properties['capabilities']  = self::read_only( 'array', 'MadaCommerce capabilities, for display only: the server checks permissions on every request.' );

		return self::schema( 'madacommerce-profile', $properties );
	}

	/**
	 * Invitation schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function invitation(): array {
		return self::schema(
			'madacommerce-invitation',
			array(
				'id'           => self::read_only( 'integer', 'Invitation ID.' ),
				'email'        => array(
					'type'        => 'string',
					'description' => 'Invited address. Required on creation. The invitation always grants the Collaborator role.',
				),
				'status'       => self::read_only( 'string', 'pending, accepted, expired or cancelled.' ),
				'date_created' => self::read_only( 'string', 'ISO 8601, UTC.' ),
				'date_expires' => self::read_only( 'string', 'ISO 8601, UTC. Seven days after creation or the last resend.' ),
				'invited_by'   => self::read_only( 'integer', 'User who invited.' ),
				'accepted_by'  => self::read_only( 'integer', 'User who accepted, or null.' ),
				'email_sent'   => self::read_only( 'boolean', 'On creation and resend only: whether WordPress handed the email over for delivery.' ),
			)
		);
	}

	/**
	 * Shop settings schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		return self::schema(
			'madacommerce-settings',
			array(
				'shop_name'        => array( 'type' => 'string' ),
				'contact_channels' => array(
					'type'        => 'object',
					'description' => 'whatsapp: {enabled, phone} with the number in international format, digits only. messenger: {enabled, url} on m.me, messenger.com or facebook.com. A channel needs its contact to be enabled. Partial updates are allowed at every level.',
				),
			)
		);
	}

	/**
	 * Properties shared by members and the personal profile.
	 *
	 * @return array<string, mixed>
	 */
	private static function member_properties(): array {
		return array(
			'id'           => self::read_only( 'integer', 'WordPress user ID.' ),
			'email'        => self::read_only( 'string', 'Email address.' ),
			'display_name' => self::read_only( 'string', 'Public name.' ),
			'first_name'   => self::read_only( 'string', 'First name.' ),
			'last_name'    => self::read_only( 'string', 'Last name.' ),
			'role'         => array(
				'type' => 'string',
				'enum' => array( 'owner', 'collaborator' ),
			),
			'status'       => array(
				'type' => 'string',
				'enum' => array( 'active', 'inactive' ),
			),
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

<?php
/**
 * Compatibility column of the WooCommerce product list.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Admin;

use MadaCommerce\Catalog\Catalog_Engine;
use MadaCommerce\Catalog\Compatibility_Report;

defined( 'ABSPATH' ) || exit;

/**
 * Reports, in the WooCommerce product list, the products MadaCommerce cannot use.
 *
 * Products edited directly in WooCommerce may break the catalogue rules. They are reported here and never corrected
 * silently. Only people who can open the WooCommerce product list (WordPress administrators) see this column.
 *
 * @since 0.1.0
 */
final class Product_Compatibility_Column {

	public const COLUMN = 'madacommerce_compatibility';

	/**
	 * Catalogue engine.
	 *
	 * @var Catalog_Engine
	 */
	private Catalog_Engine $engine;

	/**
	 * Constructor.
	 *
	 * @param Catalog_Engine $engine Catalogue engine.
	 */
	public function __construct( Catalog_Engine $engine ) {
		$this->engine = $engine;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'manage_edit-product_columns', array( $this, 'add_column' ) );
		add_action( 'manage_product_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
	}

	/**
	 * Adds the column.
	 *
	 * @param array<string, string>|mixed $columns Columns.
	 * @return array<string, string>|mixed
	 */
	public function add_column( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}

		$columns[ self::COLUMN ] = __( 'MadaCommerce', 'mada-commerce' );

		return $columns;
	}

	/**
	 * Prints the column content.
	 *
	 * @param string|mixed $column  Column key.
	 * @param int|mixed    $post_id Product ID.
	 * @return void
	 */
	public function render_column( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		echo wp_kses_post( $this->column_html( (int) $post_id ) );
	}

	/**
	 * Column content.
	 *
	 * @param int $product_id Product ID.
	 * @return string HTML.
	 */
	public function column_html( int $product_id ): string {
		$report = $this->engine->check_product( $product_id );

		if ( null === $report ) {
			return '&#8212;';
		}

		$lines = array_map( array( self::class, 'label' ), $report->reasons() );

		$invalid = count( $report->invalid_variation_ids() );
		if ( $invalid > 0 ) {
			/* translators: %d: number of variations. */
			$lines[] = sprintf( _n( '%d variation breaks the catalogue rules', '%d variations break the catalogue rules', $invalid, 'mada-commerce' ), $invalid );
		}

		if ( array() === $lines ) {
			return '<span class="madacommerce-compatible">' . esc_html__( 'Compatible', 'mada-commerce' ) . '</span>';
		}

		$title = $report->is_compatible() ? __( 'Compatible, with warnings', 'mada-commerce' ) : __( 'Incompatible', 'mada-commerce' );
		$items = '';
		foreach ( $lines as $line ) {
			$items .= '<li>' . esc_html( $line ) . '</li>';
		}

		return '<strong>' . esc_html( $title ) . '</strong><ul>' . $items . '</ul>';
	}

	/**
	 * Translated label of a compatibility reason.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function label( string $reason ): string {
		switch ( $reason ) {
			case Compatibility_Report::UNSUPPORTED_TYPE:
				return __( 'Only simple and variable products are supported', 'mada-commerce' );
			case Compatibility_Report::INVALID_PRICE:
				return __( 'The fixed price must be a whole number of ariary greater than zero', 'mada-commerce' );
			case Compatibility_Report::PRICE_ON_REQUEST_HAS_PRICE:
				return __( 'A product on request must not have a price', 'mada-commerce' );
			case Compatibility_Report::SALE_PRICE_NOT_SUPPORTED:
				return __( 'Sale prices are not supported', 'mada-commerce' );
			case Compatibility_Report::PARENT_PRICE_NOT_SUPPORTED:
				return __( 'A variable product must not have its own price', 'mada-commerce' );
			case Compatibility_Report::INVALID_VARIATION_ATTRIBUTES:
				return __( 'The variation attributes do not match the product', 'mada-commerce' );
			case Compatibility_Report::NO_VALID_VARIATION:
				return __( 'A published variable product needs at least one valid variation', 'mada-commerce' );
			default:
				return $reason;
		}
	}
}

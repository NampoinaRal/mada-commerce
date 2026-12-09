<?php
/**
 * Public price data.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\WooCommerce;

use MadaCommerce\Catalog\Mga_Price;
use MadaCommerce\Catalog\Price_Type;

defined( 'ABSPATH' ) || exit;

/**
 * Aligns the price data WooCommerce gives to themes, blocks, the Store API and the structured data with what
 * MadaCommerce shows.
 *
 * - The price read for display is the displayed amount: the regular price of a valid fixed price, empty otherwise.
 *   Sale prices are not part of MadaCommerce: no product is ever on sale.
 * - Variation price lists leave out variations on request, as the displayed range does.
 * - WooCommerce formats amounts like MadaCommerce: "35 000 Ar".
 * - Store API products tell their price mode (`extensions.madacommerce.price_type`), because the Store API shows an
 *   empty price as "0".
 *
 * Only the `view` context is changed: stored values, read in the `edit` context by MadaCommerce and by WooCommerce
 * screens, stay as they are.
 *
 * @since 0.2.0
 */
final class Public_Price_Data {

	/**
	 * Namespace of the Store API extension data.
	 */
	public const STORE_API_NAMESPACE = 'madacommerce';

	/**
	 * Product mapper.
	 *
	 * @var Product_Mapper
	 */
	private Product_Mapper $mapper;

	/**
	 * Constructor.
	 *
	 * @param Product_Mapper $mapper Product mapper.
	 */
	public function __construct( Product_Mapper $mapper ) {
		$this->mapper = $mapper;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_get_regular_price', 'woocommerce_product_variation_get_price', 'woocommerce_product_variation_get_regular_price' ) as $hook ) {
			add_filter( $hook, array( $this, 'price' ), PHP_INT_MAX, 2 );
		}
		add_filter( 'woocommerce_product_get_sale_price', '__return_empty_string', PHP_INT_MAX );
		add_filter( 'woocommerce_product_variation_get_sale_price', '__return_empty_string', PHP_INT_MAX );
		add_filter( 'woocommerce_product_is_on_sale', '__return_false', PHP_INT_MAX );

		foreach ( array( 'woocommerce_variation_prices_price', 'woocommerce_variation_prices_regular_price', 'woocommerce_variation_prices_sale_price' ) as $hook ) {
			add_filter( $hook, array( $this, 'variation_list_price' ), PHP_INT_MAX, 2 );
		}

		add_filter( 'pre_option_woocommerce_currency_pos', array( $this, 'currency_position' ) );
		add_filter( 'wc_get_price_thousand_separator', array( $this, 'thousand_separator' ), PHP_INT_MAX );

		add_action( 'woocommerce_init', array( $this, 'register_store_api_data' ) );
	}

	/**
	 * Price of a product read for display.
	 *
	 * @param string|mixed     $price   Price.
	 * @param \WC_Product|null $product Product.
	 * @return string|mixed
	 */
	public function price( $price, $product = null ) {
		if ( $product instanceof \WC_Product_Variable ) {
			$amounts = $this->mapper->displayable_variation_amounts( $product );

			return array() === $amounts ? '' : (string) min( $amounts );
		}

		if ( $product instanceof \WC_Product_Simple || $product instanceof \WC_Product_Variation ) {
			$amount = $this->mapper->displayable_amount( $product );

			return null === $amount ? '' : (string) $amount;
		}

		return $price;
	}

	/**
	 * Price of a variation in the price lists of its product. An empty price leaves the variation out.
	 *
	 * @param string|mixed     $price     Price.
	 * @param \WC_Product|null $variation Variation.
	 * @return string|mixed
	 */
	public function variation_list_price( $price, $variation = null ) {
		if ( ! $variation instanceof \WC_Product_Variation ) {
			return $price;
		}

		$amount = $this->mapper->displayable_amount( $variation );

		return null === $amount ? '' : (string) $amount;
	}

	/**
	 * Currency after the amount, with a space.
	 *
	 * @return string
	 */
	public function currency_position(): string {
		return 'right_space';
	}

	/**
	 * Thousand separator of the ariary format.
	 *
	 * @return string
	 */
	public function thousand_separator(): string {
		return Mga_Price::SPACE;
	}

	/**
	 * Adds the price mode to the Store API products.
	 *
	 * @return void
	 */
	public function register_store_api_data(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'product',
				'namespace'       => self::STORE_API_NAMESPACE,
				'data_callback'   => array( $this, 'store_api_data' ),
				'schema_callback' => array( $this, 'store_api_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Store API data of a product.
	 *
	 * @param \WC_Product|mixed $product Product or variation.
	 * @return array{price_type: string|null}
	 */
	public function store_api_data( $product ): array {
		if ( $product instanceof \WC_Product_Simple || $product instanceof \WC_Product_Variation ) {
			return array(
				'price_type' => null === $this->mapper->displayable_amount( $product ) ? Price_Type::ON_REQUEST : Price_Type::FIXED,
			);
		}

		return array( 'price_type' => null );
	}

	/**
	 * Store API schema of the product data.
	 *
	 * @return array<string, mixed>
	 */
	public function store_api_schema(): array {
		return array(
			'price_type' => array(
				'description' => __( 'Displayed price mode: fixed or on_request. Null for a variable product, whose variations each have their own mode. A product on request has no price, even though the prices fields show 0.', 'mada-commerce' ),
				'type'        => array( 'string', 'null' ),
				'enum'        => array( Price_Type::FIXED, Price_Type::ON_REQUEST, null ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}
}

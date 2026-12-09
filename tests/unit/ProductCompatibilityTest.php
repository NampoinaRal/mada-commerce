<?php
/**
 * Product compatibility rules unit tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Unit;

use MadaCommerce\Catalog\Compatibility_Report;
use MadaCommerce\Catalog\Price_Type;
use MadaCommerce\Catalog\Product_Compatibility;
use PHPUnit\Framework\TestCase;

final class ProductCompatibilityTest extends TestCase {

	private function simple( array $overrides = array() ): array {
		return array_merge(
			array(
				'type'                 => 'simple',
				'status'               => 'publish',
				'price_type'           => Price_Type::FIXED,
				'regular_price'        => '15000',
				'sale_price'           => '',
				'variation_attributes' => array(),
				'variations'           => array(),
			),
			$overrides
		);
	}

	private function variation( array $overrides = array() ): array {
		return array_merge(
			array(
				'status'        => 'publish',
				'price_type'    => Price_Type::FIXED,
				'regular_price' => '30000',
				'sale_price'    => '',
				'attributes'    => array(
					'pa_size' => 's',
					'color'   => 'blue',
				),
			),
			$overrides
		);
	}

	private function variable( array $variations, array $overrides = array() ): array {
		return array_merge(
			array(
				'type'                 => 'variable',
				'status'               => 'publish',
				'price_type'           => null,
				'regular_price'        => '',
				'sale_price'           => '',
				'variation_attributes' => array(
					'pa_size' => array( 's', 'm', 'xl' ),
					'color'   => array( 'blue', 'red' ),
				),
				'variations'           => $variations,
			),
			$overrides
		);
	}

	public function testValidFixedPriceProductIsCompatible(): void {
		$report = Product_Compatibility::check( $this->simple() );

		$this->assertTrue( $report->is_compatible() );
		$this->assertSame( array(), $report->reasons() );
	}

	public function testProductOnRequestWithoutPriceIsCompatible(): void {
		$report = Product_Compatibility::check(
			$this->simple(
				array(
					'price_type'    => Price_Type::ON_REQUEST,
					'regular_price' => '',
				)
			)
		);

		$this->assertTrue( $report->is_compatible() );
	}

	/**
	 * @dataProvider unsupported_types
	 */
	public function testUnsupportedTypesAreIncompatible( string $type ): void {
		$report = Product_Compatibility::check( $this->simple( array( 'type' => $type ) ) );

		$this->assertSame( array( Compatibility_Report::UNSUPPORTED_TYPE ), $report->reasons() );
	}

	public static function unsupported_types(): array {
		return array(
			'grouped'  => array( 'grouped' ),
			'external' => array( 'external' ),
			'custom'   => array( 'subscription' ),
		);
	}

	/**
	 * @dataProvider invalid_fixed_prices
	 */
	public function testFixedPriceMustBeAPositiveWholeAriaryAmount( string $price ): void {
		$report = Product_Compatibility::check( $this->simple( array( 'regular_price' => $price ) ) );

		$this->assertSame( array( Compatibility_Report::INVALID_PRICE ), $report->reasons() );
	}

	public static function invalid_fixed_prices(): array {
		return array(
			'empty'    => array( '' ),
			'zero'     => array( '0' ),
			'decimals' => array( '15000.5' ),
		);
	}

	public function testProductOnRequestMustNotHaveAPrice(): void {
		$report = Product_Compatibility::check( $this->simple( array( 'price_type' => Price_Type::ON_REQUEST ) ) );

		$this->assertSame( array( Compatibility_Report::PRICE_ON_REQUEST_HAS_PRICE ), $report->reasons() );
	}

	public function testSalePriceIsNotSupported(): void {
		$report = Product_Compatibility::check( $this->simple( array( 'sale_price' => '12000' ) ) );

		$this->assertSame( array( Compatibility_Report::SALE_PRICE_NOT_SUPPORTED ), $report->reasons() );
	}

	public function testProductWithoutStoredModeIsDeducedWithoutReason(): void {
		$this->assertTrue( Product_Compatibility::check( $this->simple( array( 'price_type' => null ) ) )->is_compatible() );

		$on_request = $this->simple(
			array(
				'price_type'    => null,
				'regular_price' => '',
			)
		);
		$this->assertTrue( Product_Compatibility::check( $on_request )->is_compatible() );
	}

	public function testProductWithoutStoredModeAndInvalidPriceIsIncompatible(): void {
		$report = Product_Compatibility::check(
			$this->simple(
				array(
					'price_type'    => null,
					'regular_price' => '0',
				)
			)
		);

		$this->assertSame( array( Compatibility_Report::INVALID_PRICE ), $report->reasons() );
	}

	public function testVariableProductWithMixedPriceModesIsCompatible(): void {
		$report = Product_Compatibility::check(
			$this->variable(
				array(
					11 => $this->variation(),
					12 => $this->variation(
						array(
							'price_type'    => Price_Type::ON_REQUEST,
							'regular_price' => '',
							'attributes'    => array(
								'pa_size' => 'xl',
								'color'   => 'red',
							),
						)
					),
				)
			)
		);

		$this->assertTrue( $report->is_compatible() );
		$this->assertSame( array(), $report->invalid_variation_ids() );
	}

	public function testVariableParentMustNotHaveAPrice(): void {
		$report = Product_Compatibility::check( $this->variable( array( 11 => $this->variation() ), array( 'regular_price' => '20000' ) ) );

		$this->assertSame( array( Compatibility_Report::PARENT_PRICE_NOT_SUPPORTED ), $report->reasons() );
	}

	public function testAnyValueAttributeIsAccepted(): void {
		$variation = $this->variation(
			array(
				'attributes' => array(
					'pa_size' => '',
					'color'   => 'blue',
				),
			)
		);

		$this->assertTrue( Product_Compatibility::check( $this->variable( array( 11 => $variation ) ) )->is_compatible() );
	}

	/**
	 * @dataProvider incoherent_attributes
	 */
	public function testVariationAttributesMustMatchTheParent( array $attributes ): void {
		$report = Product_Compatibility::check(
			$this->variable(
				array(
					11 => $this->variation(),
					12 => $this->variation( array( 'attributes' => $attributes ) ),
				)
			)
		);

		$this->assertTrue( $report->is_compatible(), 'One invalid variation does not make the product incompatible.' );
		$this->assertSame( array( 12 ), $report->invalid_variation_ids() );
		$this->assertSame( array( Compatibility_Report::INVALID_VARIATION_ATTRIBUTES ), $report->variation_reasons()[12] );
	}

	public static function incoherent_attributes(): array {
		return array(
			'unknown value'     => array(
				array(
					'pa_size' => 'xxl',
					'color'   => 'blue',
				),
			),
			'missing attribute' => array( array( 'pa_size' => 's' ) ),
			'extra attribute'   => array(
				array(
					'pa_size'     => 's',
					'color'       => 'blue',
					'pa_material' => 'cotton',
				),
			),
		);
	}

	public function testPublishedVariableProductNeedsAValidEnabledVariation(): void {
		$invalid  = $this->variation( array( 'regular_price' => '0' ) );
		$disabled = $this->variation( array( 'status' => 'private' ) );

		$report = Product_Compatibility::check(
			$this->variable(
				array(
					11 => $invalid,
					12 => $disabled,
				)
			)
		);

		$this->assertSame( array( Compatibility_Report::NO_VALID_VARIATION ), $report->reasons() );
		$this->assertSame( array( Compatibility_Report::INVALID_PRICE ), $report->variation_reasons()[11] );
	}

	public function testDraftVariableProductMayHaveNoValidVariation(): void {
		$report = Product_Compatibility::check( $this->variable( array(), array( 'status' => 'draft' ) ) );

		$this->assertTrue( $report->is_compatible() );
	}

	public function testVariableProductWithoutVariationAttributesHasNoValidVariation(): void {
		$product = $this->variable( array( 11 => $this->variation( array( 'attributes' => array() ) ) ) );

		$product['variation_attributes'] = array();

		$report = Product_Compatibility::check( $product );

		$this->assertSame( array( Compatibility_Report::NO_VALID_VARIATION ), $report->reasons() );
	}

	public function testReasonsAreNotDuplicated(): void {
		$report = new Compatibility_Report( array( Compatibility_Report::INVALID_PRICE, Compatibility_Report::INVALID_PRICE ) );

		$this->assertSame( array( Compatibility_Report::INVALID_PRICE ), $report->reasons() );
	}
}

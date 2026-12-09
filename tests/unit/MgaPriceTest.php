<?php
/**
 * MGA price unit tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Unit;

use MadaCommerce\Catalog\Mga_Price;
use MadaCommerce\Catalog\Price_Type;
use PHPUnit\Framework\TestCase;

final class MgaPriceTest extends TestCase {

	/**
	 * @dataProvider valid_amounts
	 */
	public function testValidAmounts( $amount ): void {
		$this->assertTrue( Mga_Price::is_valid( $amount ) );
	}

	public static function valid_amounts(): array {
		return array(
			'one ariary'     => array( '1' ),
			'common price'   => array( '35000' ),
			'integer'        => array( 15000 ),
			'fifteen digits' => array( '999999999999999' ),
		);
	}

	/**
	 * @dataProvider invalid_amounts
	 */
	public function testInvalidAmounts( $amount ): void {
		$this->assertFalse( Mga_Price::is_valid( $amount ) );
		$this->assertNull( Mga_Price::to_int( $amount ) );
	}

	public static function invalid_amounts(): array {
		return array(
			'empty'           => array( '' ),
			'zero'            => array( '0' ),
			'zero integer'    => array( 0 ),
			'negative'        => array( '-500' ),
			'negative int'    => array( -500 ),
			'decimals'        => array( '15000.50' ),
			'trailing zeros'  => array( '15000.00' ),
			'leading zero'    => array( '015000' ),
			'spaces'          => array( '15 000' ),
			'sixteen digits'  => array( '1000000000000000' ),
			'float'           => array( 15000.0 ),
			'null'            => array( null ),
			'trailing return' => array( "15000\n" ),
		);
	}

	public function testToIntReturnsTheAmount(): void {
		$this->assertSame( 35000, Mga_Price::to_int( '35000' ) );
	}

	public function testFormatUsesSpacesAndAriarySymbolWithoutDecimals(): void {
		$this->assertSame( "35\u{00A0}000\u{00A0}Ar", Mga_Price::format( 35000 ) );
		$this->assertSame( "1\u{00A0}250\u{00A0}000\u{00A0}Ar", Mga_Price::format( 1250000 ) );
		$this->assertSame( "500\u{00A0}Ar", Mga_Price::format( 500 ) );
	}

	public function testStoredPriceTypeWins(): void {
		$this->assertSame( Price_Type::ON_REQUEST, Price_Type::resolve( Price_Type::ON_REQUEST, '15000' ) );
		$this->assertSame( Price_Type::FIXED, Price_Type::resolve( Price_Type::FIXED, '' ) );
	}

	public function testMissingPriceTypeIsDeducedFromThePrice(): void {
		$this->assertSame( Price_Type::FIXED, Price_Type::resolve( null, '15000' ) );
		$this->assertSame( Price_Type::ON_REQUEST, Price_Type::resolve( null, '' ) );
	}

	public function testUnknownPriceTypeIsTreatedAsMissing(): void {
		$this->assertSame( Price_Type::FIXED, Price_Type::resolve( 'negotiable', '15000' ) );
		$this->assertSame( Price_Type::ON_REQUEST, Price_Type::resolve( 'negotiable', '' ) );
	}
}

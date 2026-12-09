<?php
/**
 * ETag unit tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Unit;

use MadaCommerce\Api\Etag;
use PHPUnit\Framework\TestCase;

final class EtagTest extends TestCase {

	public function testEtagIsQuotedAndStable(): void {
		$etag = Etag::of(
			array(
				'id'   => 1,
				'name' => 'Shirt',
			)
		);

		$this->assertMatchesRegularExpression( '/^"[a-f0-9]{32}"$/', $etag );
		$this->assertSame(
			$etag,
			Etag::of(
				array(
					'id'   => 1,
					'name' => 'Shirt',
				)
			)
		);
	}

	public function testAnyChangeProducesANewEtag(): void {
		$this->assertNotSame( Etag::of( array( 'name' => 'Shirt' ) ), Etag::of( array( 'name' => 'Shirts' ) ) );
	}

	public function testMatchingRules(): void {
		$etag = Etag::of( array( 'id' => 1 ) );

		$this->assertTrue( Etag::matches( $etag, $etag ) );
		$this->assertTrue( Etag::matches( '"other", ' . $etag, $etag ), 'A list of ETags is accepted.' );
		$this->assertTrue( Etag::matches( '*', $etag ) );
		$this->assertFalse( Etag::matches( '"other"', $etag ) );
		$this->assertFalse( Etag::matches( 'W/' . $etag, $etag ), 'If-Match uses strong comparison.' );
		$this->assertFalse( Etag::matches( trim( $etag, '"' ), $etag ), 'An unquoted value does not match.' );
	}
}

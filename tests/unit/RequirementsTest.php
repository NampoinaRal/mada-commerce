<?php
/**
 * Requirements unit tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Unit;

use MadaCommerce\Core\Requirements;
use PHPUnit\Framework\TestCase;

final class RequirementsTest extends TestCase {

	private const MINIMUMS = array(
		'php' => '8.5',
		'wp'  => '7.1',
		'wc'  => '11.2',
	);

	private function environment( array $overrides = array() ): array {
		return array_merge(
			array(
				'php_version'  => '8.5.13',
				'wp_version'   => '7.2',
				'is_multisite' => false,
				'wc_version'   => '11.3.0',
			),
			$overrides
		);
	}

	public function testSupportedEnvironmentHasNoUnmetRequirement(): void {
		$this->assertSame( array(), Requirements::unmet( $this->environment(), self::MINIMUMS ) );
	}

	public function testMinimumVersionsAreAccepted(): void {
		$environment = $this->environment(
			array(
				'php_version' => '8.5.0',
				'wp_version'  => '7.1',
				'wc_version'  => '11.2.0',
			)
		);

		$this->assertSame( array(), Requirements::unmet( $environment, self::MINIMUMS ) );
	}

	public function testOldPhpIsRejected(): void {
		$unmet = Requirements::unmet( $this->environment( array( 'php_version' => '8.4.20' ) ), self::MINIMUMS );

		$this->assertSame( array( Requirements::PHP_TOO_OLD ), $unmet );
	}

	public function testOldWordPressIsRejected(): void {
		$unmet = Requirements::unmet( $this->environment( array( 'wp_version' => '7.0.3' ) ), self::MINIMUMS );

		$this->assertSame( array( Requirements::WORDPRESS_TOO_OLD ), $unmet );
	}

	public function testMultisiteIsRejected(): void {
		$unmet = Requirements::unmet( $this->environment( array( 'is_multisite' => true ) ), self::MINIMUMS );

		$this->assertSame( array( Requirements::MULTISITE ), $unmet );
	}

	public function testMissingWooCommerceIsRejected(): void {
		$unmet = Requirements::unmet( $this->environment( array( 'wc_version' => null ) ), self::MINIMUMS );

		$this->assertSame( array( Requirements::WOOCOMMERCE_MISSING ), $unmet );
	}

	public function testOldWooCommerceIsRejected(): void {
		$unmet = Requirements::unmet( $this->environment( array( 'wc_version' => '11.1.4' ) ), self::MINIMUMS );

		$this->assertSame( array( Requirements::WOOCOMMERCE_TOO_OLD ), $unmet );
	}

	public function testEveryUnmetRequirementIsReported(): void {
		$environment = array(
			'php_version'  => '8.4.0',
			'wp_version'   => '7.0',
			'is_multisite' => true,
			'wc_version'   => null,
		);

		$this->assertSame(
			array(
				Requirements::PHP_TOO_OLD,
				Requirements::WORDPRESS_TOO_OLD,
				Requirements::MULTISITE,
				Requirements::WOOCOMMERCE_MISSING,
			),
			Requirements::unmet( $environment, self::MINIMUMS )
		);
	}
}

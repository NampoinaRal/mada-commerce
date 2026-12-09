<?php
/**
 * Settings API integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Core\Options;
use MadaCommerce\Permissions\Roles;
use WP_UnitTestCase;

final class SettingsApiTest extends WP_UnitTestCase {

	use ApiRequests;

	public function set_up(): void {
		parent::set_up();
		update_option( Options::SETTINGS, array_replace( Options::default_settings(), array( 'shop_name' => 'Ma boutique' ) ) );
		$this->act_as_member( Roles::OWNER );
	}

	private function patch( array $body ): \WP_REST_Response {
		return $this->api_with_etag( 'PATCH', '/settings', $body );
	}

	public function test_settings_are_read(): void {
		$response = $this->api( 'GET', '/settings' );

		$this->assertSame(
			array(
				'shop_name'        => 'Ma boutique',
				'contact_channels' => array(
					'whatsapp'  => array(
						'enabled' => false,
						'phone'   => '',
					),
					'messenger' => array(
						'enabled' => false,
						'url'     => '',
					),
				),
			),
			$this->data( $response )
		);
		$this->assertArrayHasKey( 'ETag', $response->get_headers() );
	}

	public function test_partial_updates_at_every_level(): void {
		$this->assertApiError( 428, 'precondition_required', $this->api( 'PATCH', '/settings', array( 'shop_name' => 'X' ) ) );

		$this->patch( array( 'contact_channels' => array( 'whatsapp' => array( 'phone' => '+261 34 00 000 00' ) ) ) );
		$settings = $this->data( $this->patch( array( 'contact_channels' => array( 'whatsapp' => array( 'enabled' => true ) ) ) ) );

		$this->assertSame( 'Ma boutique', $settings['shop_name'] );
		$this->assertSame(
			array(
				'enabled' => true,
				'phone'   => '261340000000',
			),
			$settings['contact_channels']['whatsapp'],
			'Separators and the + are removed.'
		);
		$this->assertFalse( $settings['contact_channels']['messenger']['enabled'] );
		$this->assertSame( $settings, $this->data( $this->api( 'GET', '/settings' ) ) );
	}

	/**
	 * @dataProvider phones
	 */
	public function test_whatsapp_number_validation( string $phone, ?string $expected ): void {
		$response = $this->patch( array( 'contact_channels' => array( 'whatsapp' => array( 'phone' => $phone ) ) ) );

		if ( null === $expected ) {
			$this->assertApiError( 422, 'validation_error', $response );
			$this->assertArrayHasKey( 'contact_channels.whatsapp.phone', $response->get_data()['data']['errors'] );
		} else {
			$this->assertSame( $expected, $this->data( $response )['contact_channels']['whatsapp']['phone'] );
		}
	}

	public static function phones(): array {
		return array(
			'digits'           => array( '261340000000', '261340000000' ),
			'international 00' => array( '00261 34 00 000 00', '261340000000' ),
			'local number'     => array( '034 00 000 00', null ),
			'letters'          => array( '26134abc0000', null ),
			'too short'        => array( '2613400', null ),
			'too long'         => array( '2613400000000000', null ),
			'cleared'          => array( '', '' ),
		);
	}

	/**
	 * @dataProvider messenger_urls
	 */
	public function test_messenger_link_validation( string $url, ?string $expected ): void {
		$response = $this->patch( array( 'contact_channels' => array( 'messenger' => array( 'url' => $url ) ) ) );

		if ( null === $expected ) {
			$this->assertApiError( 422, 'validation_error', $response );
			$this->assertArrayHasKey( 'contact_channels.messenger.url', $response->get_data()['data']['errors'] );
		} else {
			$this->assertSame( $expected, $this->data( $response )['contact_channels']['messenger']['url'] );
		}
	}

	public static function messenger_urls(): array {
		return array(
			'm.me'               => array( 'https://m.me/ma-boutique', 'https://m.me/ma-boutique' ),
			'http upgraded'      => array( 'http://m.me/ma-boutique', 'https://m.me/ma-boutique' ),
			'messenger.com'      => array( 'https://www.messenger.com/t/123', 'https://www.messenger.com/t/123' ),
			'facebook page'      => array( 'https://facebook.com/ma.boutique', 'https://facebook.com/ma.boutique' ),
			'other domain'       => array( 'https://m.me.evil.example/x', null ),
			'look-alike domain'  => array( 'https://notfacebook.com/x', null ),
			'no path'            => array( 'https://m.me/', null ),
			'javascript'         => array( 'javascript:alert(1)', null ),
			'credentials in url' => array( 'https://user@m.me/x', null ),
		);
	}

	public function test_a_channel_needs_its_contact_to_be_enabled(): void {
		$response = $this->patch(
			array(
				'shop_name'        => '',
				'contact_channels' => array(
					'whatsapp'  => array( 'enabled' => true ),
					'messenger' => array( 'enabled' => 'yes' ),
				),
			)
		);

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertEqualsCanonicalizing(
			array( 'shop_name', 'contact_channels.whatsapp.phone', 'contact_channels.messenger.enabled' ),
			array_keys( $response->get_data()['data']['errors'] )
		);
		$this->assertSame( 'Ma boutique', Options::settings()['shop_name'], 'Nothing is saved when a value is refused.' );
	}

	public function test_clearing_the_contact_of_an_enabled_channel_is_refused(): void {
		$this->patch(
			array(
				'contact_channels' => array(
					'messenger' => array(
						'enabled' => true,
						'url'     => 'https://m.me/ma-boutique',
					),
				),
			)
		);

		$this->assertApiError( 422, 'validation_error', $this->patch( array( 'contact_channels' => array( 'messenger' => array( 'url' => '' ) ) ) ) );
	}
}

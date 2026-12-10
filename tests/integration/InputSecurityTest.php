<?php
/**
 * Hostile input and sensitive data in the API.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Markup and scripts sent in text fields, SQL in filters, values of the wrong type, and what responses reveal.
 */
final class InputSecurityTest extends WP_UnitTestCase {

	use ApiRequests;

	private const SCRIPT = '<script>alert(1)</script><img src=x onerror=alert(2)>';

	private int $owner;

	public function set_up(): void {
		parent::set_up();
		reset_phpmailer_instance();
		$this->owner = $this->act_as_member( Roles::OWNER );
	}

	/**
	 * Fails when a text keeps markup that could run in a browser.
	 *
	 * @param string $text Stored or returned text.
	 */
	private function assertHarmless( string $text ): void {
		$this->assertDoesNotMatchRegularExpression( '/<\s*(script|iframe|svg|object|embed)|\son\w+\s*=|javascript:/i', $text, $text );
	}

	public function test_scripts_are_removed_from_catalogue_texts(): void {
		$product = $this->data_or_fail(
			$this->api(
				'POST',
				'/products',
				array(
					'type'              => 'simple',
					'name'              => self::SCRIPT . 'Lamba',
					'regular_price'     => '15000',
					'sku'               => self::SCRIPT . 'LMB',
					'short_description' => '<p onclick="steal()">Soft</p>' . self::SCRIPT . '<a href="javascript:alert(3)">more</a>',
					'description'       => '<strong>Cotton</strong>' . self::SCRIPT,
				)
			)
		);
		$this->assertSame( 'Lamba', $product['name'] );
		foreach ( array( 'sku', 'short_description', 'description' ) as $field ) {
			$this->assertHarmless( $product[ $field ] );
		}
		$this->assertStringContainsString( '<strong>Cotton</strong>', $product['description'], 'Ordinary formatting is kept.' );

		$category = $this->data(
			$this->api(
				'POST',
				'/categories',
				array(
					'name'        => self::SCRIPT . 'Akanjo',
					'description' => self::SCRIPT . 'Clothes',
				)
			)
		);
		$this->assertSame( 'Akanjo', $category['name'] );
		$this->assertHarmless( $category['description'] );

		$attribute = $this->data( $this->api( 'POST', '/attributes', array( 'name' => self::SCRIPT . 'Size' ) ) );
		$this->assertSame( 'Size', $attribute['name'] );
		$term = $this->data( $this->api( 'POST', "/attributes/{$attribute['id']}/terms", array( 'name' => self::SCRIPT . 'XL' ) ) );
		$this->assertSame( 'XL', $term['name'] );
	}

	public function test_scripts_are_removed_from_shop_and_member_texts(): void {
		$settings = $this->data( $this->api_with_etag( 'PATCH', '/settings', array( 'shop_name' => self::SCRIPT . 'Tsena' ) ) );
		$this->assertSame( 'Tsena', $settings['shop_name'] );

		$profile = $this->data(
			$this->api_with_etag(
				'PATCH',
				'/users/me',
				array(
					'display_name' => self::SCRIPT . 'Hery',
					'description'  => self::SCRIPT . 'Seller',
				)
			)
		);
		$this->assertSame( 'Hery', $profile['display_name'] );
		$this->assertHarmless( $profile['description'] );

		// WordPress drops the characters an address cannot hold: what is left is a plain address.
		$invitation = $this->api( 'POST', '/invitations', array( 'email' => '"><script>alert(1)</script>@tsena.mg' ) );
		if ( $invitation->get_status() < 300 ) {
			$this->assertHarmless( $this->data( $invitation )['email'] );
			$this->assertDoesNotMatchRegularExpression( '/[<>"]/', $this->data( $invitation )['email'] );
		} else {
			$this->assertApiError( 422, 'validation_error', $invitation );
		}
	}

	private function data_or_fail( \WP_REST_Response $response ): array {
		$this->assertLessThan( 300, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $this->data( $response );
	}

	public function test_sql_in_filters_matches_nothing(): void {
		global $wpdb;
		$this->api(
			'POST',
			'/products',
			array(
				'type'          => 'simple',
				'name'          => 'Lamba',
				'regular_price' => '15000',
			)
		);

		foreach ( array( "' OR 1=1 -- ", '%\' OR \'1\'=\'1', '") UNION SELECT user_pass FROM wp_users -- ' ) as $sql ) {
			foreach ( array( '/products', '/users' ) as $route ) {
				$response = $this->api( 'GET', $route, array( 'search' => $sql ) );
				$this->assertSame( 200, $response->get_status(), "$route $sql" );
				$this->assertSame( 0, $response->get_data()['meta']['total'], "$route $sql" );
				$this->assertSame( '', $wpdb->last_error, "$route $sql" );
			}
		}

		foreach (
			array(
				array( '/products', array( 'category' => '1 OR 1=1' ) ),
				array( '/products', array( 'status' => "publish' OR '1'='1" ) ),
				array( '/products', array( 'orderby' => 'name; DROP TABLE wp_posts' ) ),
				array( '/users', array( 'role' => "owner' OR '1'='1" ) ),
				array( '/invitations', array( 'status' => "pending' OR 1=1" ) ),
				array( '/media', array( 'include' => '1) OR (1=1' ) ),
				array( '/products', array( 'per_page' => '1 OR 1=1' ) ),
			) as list( $route, $query )
		) {
			$this->assertApiError( 400, 'invalid_request', $this->api( 'GET', $route, $query ) );
		}
		$this->assertSame( '', $wpdb->last_error );
	}

	/**
	 * Bodies whose values have the wrong type.
	 *
	 * @return array<string, array{string, string, array<string, mixed>}>
	 */
	public static function wrong_types(): array {
		return array(
			'product name as a list'         => array(
				'POST',
				'/products',
				array(
					'type' => 'simple',
					'name' => array( 'Lamba' ),
				),
			),
			'description as an object'       => array(
				'POST',
				'/products',
				array(
					'type'        => 'simple',
					'name'        => 'Lamba',
					'description' => array( 'a' => 'b' ),
				),
			),
			'short description as a list'    => array(
				'POST',
				'/products',
				array(
					'type'              => 'simple',
					'name'              => 'Lamba',
					'short_description' => array( 'x' ),
				),
			),
			'reference as a list'            => array(
				'POST',
				'/products',
				array(
					'type' => 'simple',
					'name' => 'Lamba',
					'sku'  => array( 'x' ),
				),
			),
			'price as a list'                => array(
				'POST',
				'/products',
				array(
					'type'          => 'simple',
					'name'          => 'Lamba',
					'regular_price' => array( '15000' ),
				),
			),
			'negative price'                 => array(
				'POST',
				'/products',
				array(
					'type'          => 'simple',
					'name'          => 'Lamba',
					'regular_price' => '-5',
				),
			),
			'price with decimals'            => array(
				'POST',
				'/products',
				array(
					'type'          => 'simple',
					'name'          => 'Lamba',
					'regular_price' => '15000.5',
				),
			),
			'price in scientific notation'   => array(
				'POST',
				'/products',
				array(
					'type'          => 'simple',
					'name'          => 'Lamba',
					'regular_price' => '1e5',
				),
			),
			'categories as text'             => array(
				'POST',
				'/products',
				array(
					'type'         => 'simple',
					'name'         => 'Lamba',
					'category_ids' => '1,2',
				),
			),
			'image as text'                  => array(
				'POST',
				'/products',
				array(
					'type'     => 'simple',
					'name'     => 'Lamba',
					'image_id' => 'abc',
				),
			),
			'gallery as an object'           => array(
				'POST',
				'/products',
				array(
					'type'        => 'simple',
					'name'        => 'Lamba',
					'gallery_ids' => array( 'a' => 1 ),
				),
			),
			'attributes as text'             => array(
				'POST',
				'/products',
				array(
					'type'       => 'simple',
					'name'       => 'Lamba',
					'attributes' => 'Size',
				),
			),
			'category description as a list' => array(
				'POST',
				'/categories',
				array(
					'name'        => 'Akanjo',
					'description' => array( 'x' ),
				),
			),
			'category parent as text'        => array(
				'POST',
				'/categories',
				array(
					'name'   => 'Akanjo',
					'parent' => 'root',
				),
			),
			'attribute name as a number'     => array( 'POST', '/attributes', array( 'name' => 12 ) ),
			'invitation address as a list'   => array( 'POST', '/invitations', array( 'email' => array( 'soa@tsena.mg' ) ) ),
			'shop name as a list'            => array( 'PATCH', '/settings', array( 'shop_name' => array( 'Tsena' ) ) ),
			'contact channels as text'       => array( 'PATCH', '/settings', array( 'contact_channels' => 'whatsapp' ) ),
			'phone as a number'              => array(
				'PATCH',
				'/settings',
				array( 'contact_channels' => array( 'whatsapp' => array( 'phone' => 261340000000 ) ) ),
			),
			'profile name as a list'         => array( 'PATCH', '/users/me', array( 'display_name' => array( 'Hery' ) ) ),
			'profile description as a list'  => array( 'PATCH', '/users/me', array( 'description' => array( 'x' ) ) ),
			'profile language as a list'     => array( 'PATCH', '/users/me', array( 'locale' => array( 'fr_FR' ) ) ),
			'profile email as a list'        => array( 'PATCH', '/users/me', array( 'email' => array( 'a@b.mg' ) ) ),
		);
	}

	/**
	 * A value of the wrong type is refused as invalid, without a PHP error and without being stored.
	 *
	 * @dataProvider wrong_types
	 *
	 * @param string               $method HTTP method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $body   Body.
	 */
	public function test_values_of_the_wrong_type_are_refused( string $method, string $route, array $body ): void {
		$before   = wp_count_posts( 'product' )->draft + wp_count_posts( 'product' )->publish;
		$response = 'PATCH' === $method ? $this->api_with_etag( $method, $route, $body ) : $this->api( $method, $route, $body );

		$this->assertContains( $response->get_status(), array( 400, 422 ), wp_json_encode( $response->get_data() ) );
		$this->assertSame( $before, wp_count_posts( 'product' )->draft + wp_count_posts( 'product' )->publish );
	}

	public function test_bodies_that_are_not_objects_are_refused(): void {
		foreach ( array( '[1,2]', '"Lamba"', '{"name": ', 'null' ) as $raw ) {
			$request = new WP_REST_Request( 'POST', '/madacommerce/v1/products' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( $raw );
			$response = rest_ensure_response( rest_get_server()->dispatch( $request ) );

			$this->assertContains( $response->get_status(), array( 400, 422 ), $raw . ' ' . wp_json_encode( $response->get_data() ) );
		}
	}

	public function test_responses_reveal_no_secret(): void {
		$alice = self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'alice@tsena.mg',
				'user_pass'  => 'Alice-Secret-2026',
			)
		);
		Plugin::instance()->members()->save( $alice, Roles::COLLABORATOR, Roles::STATUS_ACTIVE );
		$this->api( 'POST', '/invitations', array( 'email' => 'soa@tsena.mg' ) );

		$login = $this->api(
			'POST',
			'/auth/login',
			array(
				'email'       => 'alice@tsena.mg',
				'password'    => 'Alice-Secret-2026',
				'device_type' => 'android',
				'device_name' => 'Pixel 7',
			)
		);
		$this->assertSame( 200, $login->get_status(), wp_json_encode( $login->get_data() ) );

		$responses = array(
			'login'       => $login,
			'members'     => $this->api( 'GET', '/users' ),
			'member'      => $this->api( 'GET', "/users/$alice" ),
			'profile'     => $this->api( 'GET', '/users/me' ),
			'invitations' => $this->api( 'GET', '/invitations' ),
			'sessions'    => $this->api( 'GET', '/auth/sessions' ),
			'settings'    => $this->api( 'GET', '/settings' ),
			'status'      => $this->api( 'GET', '/system/status' ),
		);

		$user = get_userdata( $alice );
		foreach ( $responses as $name => $response ) {
			$json = (string) wp_json_encode( $response->get_data() );
			$this->assertStringNotContainsString( 'Alice-Secret-2026', $json, $name );
			$this->assertStringNotContainsString( $user->user_pass, $json, $name );
			$this->assertDoesNotMatchRegularExpression( '/"(pass|password|user_pass|[a-z_]*hash|[a-z_]*secret|[a-z_]*activation_key)"\s*:/i', $json, $name );
			if ( 'login' !== $name ) {
				$this->assertDoesNotMatchRegularExpression( '/"[a-z_]*token[a-z_]*"\s*:/i', $json, $name );
			}
		}

		// Only the login gives tokens, those of the new session.
		$this->assertEqualsCanonicalizing(
			array( 'access_token', 'token_type', 'expires_in', 'refresh_token', 'refresh_expires_in', 'user' ),
			array_keys( $this->data( $login ) )
		);
	}
}

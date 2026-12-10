<?php
/**
 * Database queries per request.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\Catalog\Mga_Price;
use MadaCommerce\Permissions\Roles;
use MadaCommerce\Plugin;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * A page of 23 items costs the same number of queries as a page of 3: nothing is read item by item.
 *
 * Each measured request starts with an empty object cache, as on a site without a persistent cache.
 */
final class QueryCountTest extends WP_UnitTestCase {

	use ApiRequests;
	use ProductFactory;

	/**
	 * SQL of the queries run by a piece of code.
	 *
	 * @param callable $run Code to measure.
	 * @return string[]
	 */
	private function queries( callable $run ): array {
		$queries = array();
		$collect = function ( $sql ) use ( &$queries ) {
			$queries[] = $sql;
			return $sql;
		};

		wp_cache_flush();
		add_filter( 'query', $collect );
		try {
			$run();
		} finally {
			remove_filter( 'query', $collect );
		}

		return $queries;
	}

	/**
	 * Number of queries of a GET request, measured on its second run: the first one may fill WooCommerce's transients,
	 * once per product, as the first visit after a change does.
	 *
	 * @param string $route Route.
	 */
	private function cost( string $route ): int {
		$request = fn() => $this->assertSame( 200, $this->api( 'GET', $route, array( 'per_page' => 100 ) )->get_status() );
		$this->queries( $request );

		return count( $this->queries( $request ) );
	}

	/**
	 * Adds items of every kind the lists show.
	 *
	 * @param int $count Number of each.
	 */
	private function add_items( int $count ): void {
		static $round = 0;
		++$round;
		$category = wp_insert_term( "Lamba $round", 'product_cat' )['term_id'];

		for ( $i = 0; $i < $count; $i++ ) {
			$props = array(
				'category_ids' => array( $category ),
				'image_id'     => $this->create_shop_image(),
			);
			if ( 0 === $i % 2 ) {
				$this->create_simple( '15000', 'fixed', $props + array( 'gallery_image_ids' => array( $this->create_shop_image() ) ) );
			} else {
				$this->create_variable(
					array(
						'S'  => array( '1000', 'fixed' ),
						'M'  => array( '2000', 'fixed' ),
						'XL' => array( '', 'on_request' ),
					),
					$props
				);
			}

			wp_insert_term( "Lamba $round-$i", 'product_cat', array( 'parent' => $category ) );
			Plugin::instance()->members()->save( self::factory()->user->create(), Roles::COLLABORATOR, Roles::STATUS_ACTIVE );
			$this->assertSame( 201, $this->api( 'POST', '/invitations', array( 'email' => "soa$round-$i@tsena.mg" ) )->get_status() );
		}
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function lists(): array {
		return array(
			'products'    => array( '/products' ),
			'categories'  => array( '/categories' ),
			'media'       => array( '/media' ),
			'members'     => array( '/users' ),
			'invitations' => array( '/invitations' ),
		);
	}

	/**
	 * @dataProvider lists
	 *
	 * @param string $route List route.
	 */
	public function test_lists_read_their_items_together( string $route ): void {
		$this->act_as_member( Roles::OWNER );
		reset_phpmailer_instance();

		$this->add_items( 3 );
		$small = $this->cost( $route );
		$this->add_items( 20 );
		$large = $this->cost( $route );

		$this->assertSame( $small, $large, "$route: $small queries for a few items, $large for many." );
	}

	public function test_variations_are_read_together(): void {
		$this->act_as_member( Roles::OWNER );
		list( $few ) = $this->create_variable(
			array(
				'S' => array( '1000', 'fixed' ),
				'M' => array( '2000', 'fixed' ),
			)
		);
		$many        = $this->create_variable( array( 'S' => array( '1000', 'fixed' ) ) )[0];
		foreach ( range( 1, 20 ) as $size ) {
			$this->create_variation( $many->get_id(), array( 'size' => 'S' ), (string) ( 1000 * $size ), 'fixed' );
		}

		$this->assertSame(
			$this->cost( '/products/' . $few->get_id() . '/variations' ),
			$this->cost( '/products/' . $many->get_id() . '/variations' )
		);
	}

	public function test_shop_pages_do_not_read_each_variation(): void {
		$render = function () {
			$query = new \WP_Query(
				array(
					'post_type'      => 'product',
					'posts_per_page' => 100,
				)
			);
			foreach ( $query->posts as $post ) {
				$product = wc_get_product( $post );
				$product->get_price_html();
				apply_filters( 'woocommerce_loop_add_to_cart_link', '<a class="add_to_cart_button">+</a>', $product, array() );
			}
		};
		$cost   = function () use ( $render ): int {
			// Each product's queries made by WooCommerce, MadaCommerce excluded, are the same with or without it.
			$this->queries( $render );

			return count( $this->queries( $render ) );
		};

		$owner = $this->act_as_member( Roles::OWNER );
		$this->add_items( 4 );
		wp_set_current_user( 0 );
		$small = $cost();
		wp_set_current_user( $owner );
		$this->add_items( 4 );
		wp_set_current_user( 0 );
		$large = $cost();

		// Four more products, two of them variable with three variations: WooCommerce reads each product once
		// (its metadata, and the price list of variable products), never each variation.
		$this->assertLessThanOrEqual( $small + 4 * 2, $large, "$small queries for 4 products, $large for 8." );
	}

	public function test_a_price_range_follows_its_variations(): void {
		$this->act_as_member( Roles::OWNER );
		list( $product, $variations ) = $this->create_variable(
			array(
				'S' => array( '1000', 'fixed' ),
				'M' => array( '2000', 'fixed' ),
			)
		);
		$range                        = fn() => wp_strip_all_tags( wc_get_product( $product->get_id() )->get_price_html() );
		$this->assertSame( Mga_Price::format( 1000 ) . ' – ' . Mga_Price::format( 2000 ), html_entity_decode( $range() ) );

		$response = $this->api_with_etag(
			'PATCH',
			'/products/' . $product->get_id() . '/variations/' . $variations['M'],
			array( 'price_type' => 'on_request' )
		);
		$this->assertSame( 200, $response->get_status() );

		$this->assertSame( Mga_Price::format( 1000 ), html_entity_decode( $range() ), 'The cached price list is renewed.' );
	}

	public function test_an_authenticated_request_reads_its_session_once(): void {
		$owner = $this->act_as_member( Roles::OWNER );
		wp_update_user(
			array(
				'ID'        => $owner,
				'user_pass' => 'Count-Queries-2026',
			)
		);
		$login = new WP_REST_Request( 'POST', '/madacommerce/v1/auth/login' );
		$login->set_header( 'Content-Type', 'application/json' );
		$login->set_body(
			wp_json_encode(
				array(
					'email'    => get_userdata( $owner )->user_email,
					'password' => 'Count-Queries-2026',
				)
			)
		);
		$token = rest_get_server()->dispatch( $login )->get_data()['data']['access_token'];

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
		$_SERVER['REQUEST_URI']        = '/wp-json/madacommerce/v1/users/me';
		$queries                       = $this->queries(
			function () {
				Plugin::instance()->bearer()->reset();
				wp_set_current_user( (int) apply_filters( 'determine_current_user', false ) );
			}
		);
		unset( $_SERVER['HTTP_AUTHORIZATION'] );
		$_SERVER['REQUEST_URI'] = '/';
		Plugin::instance()->bearer()->reset();

		$this->assertSame( $owner, get_current_user_id() );
		$this->assertCount( 1, preg_grep( '/_madacommerce_session_/', $queries ), implode( "\n", $queries ) );
	}
}

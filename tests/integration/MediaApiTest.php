<?php
/**
 * Media API integration tests.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Tests\Integration;

use MadaCommerce\WooCommerce\WooCommerce_Media_Store;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class MediaApiTest extends WP_UnitTestCase {

	use ApiRequests;
	use ProductFactory;

	public function set_up(): void {
		parent::set_up();
		$this->act_as_member();
	}

	public function tear_down(): void {
		remove_all_filters( 'madacommerce_media_max_size' );
		parent::tear_down();
	}

	/**
	 * Sends a multipart upload of a copy of a test image.
	 */
	private function upload( string $image, array $fields = array(), ?string $name = null, int $error = UPLOAD_ERR_OK ): WP_REST_Response {
		$tmp = wp_tempnam( $image );
		if ( is_file( DIR_TESTDATA . '/images/' . $image ) ) {
			copy( DIR_TESTDATA . '/images/' . $image, $tmp );
		} else {
			file_put_contents( $tmp, 'Not an image.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$request = new WP_REST_Request( 'POST', '/madacommerce/v1/media' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => $name ?? $image,
					'type'     => 'application/octet-stream',
					'tmp_name' => $tmp,
					'error'    => $error,
					'size'     => filesize( $tmp ),
				),
			)
		);
		$request->set_body_params( $fields );

		return rest_ensure_response( rest_get_server()->dispatch( $request ) );
	}

	private function uploaded( string $image ): array {
		$response = $this->upload( $image );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		return $this->data( $response );
	}

	public function test_member_uploads_an_image(): void {
		$this->assertFalse( current_user_can( 'upload_files' ), 'Members have no WordPress upload capability.' );

		$response = $this->upload( 'canola.jpg', array( 'alt_text' => 'Champ de colza' ) );

		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$media = $this->data( $response );
		$this->assertSame( 'image/jpeg', $media['mime_type'] );
		$this->assertSame( 'Champ de colza', $media['alt_text'] );
		$this->assertSame( 640, $media['width'] );
		$this->assertSame( 480, $media['height'] );
		$this->assertStringEndsWith( '.jpg', $media['url'] );
		$this->assertNotSame( $media['url'], $media['thumbnail_url'] );
		$this->assertStringEndsWith( '/madacommerce/v1/media/' . $media['id'], $response->get_headers()['Location'] );
		$this->assertSame( 'madacommerce', get_post_meta( $media['id'], WooCommerce_Media_Store::ORIGIN_META, true ) );
	}

	/**
	 * @dataProvider accepted_images
	 */
	public function test_png_and_webp_are_accepted( string $image, string $type ): void {
		$this->assertSame( $type, $this->uploaded( $image )['mime_type'] );
	}

	public static function accepted_images(): array {
		return array(
			'png'  => array( 'one-blue-pixel-100x100.png', 'image/png' ),
			'webp' => array( 'test-image.webp', 'image/webp' ),
		);
	}

	/**
	 * @dataProvider refused_files
	 */
	public function test_other_types_are_refused( string $file, ?string $name ): void {
		$this->assertApiError( 422, 'media_type_not_allowed', $this->upload( $file, array(), $name ) );
	}

	public static function refused_files(): array {
		return array(
			'gif'                    => array( 'test-image.gif', null ),
			'avif'                   => array( 'avif-lossy.avif', null ),
			'gif named as a jpeg'    => array( 'test-image.gif', 'photo.jpg' ),
			'not an image, jpg name' => array( 'not-an-image.txt', 'photo.jpg' ),
		);
	}

	public function test_size_limit(): void {
		add_filter( 'madacommerce_media_max_size', static fn() => 1000 );

		$response = $this->upload( 'canola.jpg' );
		$this->assertApiError( 422, 'media_too_large', $response );
		$this->assertStringContainsString( '1,000 B', $response->get_data()['message'] );

		remove_all_filters( 'madacommerce_media_max_size' );
		$this->assertApiError( 422, 'media_too_large', $this->upload( 'canola.jpg', array(), null, UPLOAD_ERR_INI_SIZE ) );
	}

	public function test_missing_file_is_a_validation_error(): void {
		$request  = new WP_REST_Request( 'POST', '/madacommerce/v1/media' );
		$response = rest_ensure_response( rest_get_server()->dispatch( $request ) );

		$this->assertApiError( 422, 'validation_error', $response );
		$this->assertArrayHasKey( 'file', $response->get_data()['data']['errors'] );
	}

	public function test_only_catalogue_and_madacommerce_images_are_visible(): void {
		$site_image    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$product_image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$product       = $this->create_simple( '15000' );
		$product->set_image_id( $product_image );
		$product->save();
		$uploaded = $this->uploaded( 'test-image.webp' );

		$ids = array_column( $this->data( $this->api( 'GET', '/media' ) ), 'id' );

		$this->assertEqualsCanonicalizing( array( $product_image, $uploaded['id'] ), $ids );
		$this->assertApiError( 404, 'media_not_found', $this->api( 'GET', '/media/' . $site_image ) );
		$this->assertSame( $product_image, $this->data( $this->api( 'GET', '/media/' . $product_image ) )['id'] );
	}

	public function test_list_can_be_limited_to_given_ids(): void {
		$site_image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$first      = $this->create_shop_image();
		$second     = $this->create_shop_image();
		$this->create_shop_image();

		$response = $this->api( 'GET', '/media', array( 'include' => "{$first}, {$second},{$site_image},{$first}" ) );

		$this->assertEqualsCanonicalizing( array( $first, $second ), array_column( $this->data( $response ), 'id' ), 'Media outside MadaCommerce stay hidden.' );
		$this->assertSame( 2, $response->get_data()['meta']['total'] );
	}

	public function test_invalid_include_is_refused(): void {
		$this->assertApiError( 400, 'invalid_request', $this->api( 'GET', '/media', array( 'include' => '3,abc' ) ) );
		$this->assertApiError( 400, 'invalid_request', $this->api( 'GET', '/media', array( 'include' => '0' ) ) );
		$this->assertApiError( 400, 'invalid_request', $this->api( 'GET', '/media', array( 'include' => implode( ',', range( 1, 101 ) ) ) ) );
	}

	public function test_used_media_cannot_be_deleted(): void {
		$in_product = $this->uploaded( 'canola.jpg' )['id'];
		$product    = $this->create_simple( '15000' );
		$product->set_gallery_image_ids( array( $in_product ) );
		$product->save();

		$in_page = $this->uploaded( 'canola.jpg' )['id'];
		self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => '<!-- wp:image {"id":' . $in_page . '} --><figure class="wp-block-image"><img class="wp-image-' . $in_page . '"/></figure><!-- /wp:image -->',
			)
		);

		$as_featured = $this->uploaded( 'canola.jpg' )['id'];
		set_post_thumbnail( self::factory()->post->create(), $as_featured );

		$by_url = $this->uploaded( 'test-image.webp' );
		self::factory()->post->create( array( 'post_content' => '<img src="' . esc_url( $by_url['url'] ) . '">' ) );

		foreach ( array( $in_product, $in_page, $as_featured, $by_url['id'] ) as $id ) {
			$this->assertApiError( 409, 'media_in_use', $this->api( 'DELETE', '/media/' . $id ) );
		}
	}

	public function test_unused_media_is_deleted_permanently(): void {
		$media = $this->uploaded( 'canola.jpg' );
		$file  = get_attached_file( $media['id'] );

		$response = $this->api( 'DELETE', '/media/' . $media['id'] );

		$this->assertSame( 204, $response->get_status() );
		$this->assertNull( get_post( $media['id'] ) );
		$this->assertFileDoesNotExist( $file );
	}

	public function test_site_media_outside_madacommerce_cannot_be_deleted(): void {
		$site_image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		$this->assertApiError( 404, 'media_not_found', $this->api( 'DELETE', '/media/' . $site_image ) );
		$this->assertSame( 'attachment', get_post_type( $site_image ) );
	}

	public function test_non_members_cannot_upload(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertApiError( 403, 'forbidden', $this->upload( 'canola.jpg' ) );
	}

	/**
	 * Sends a file made of the given bytes, under a given name.
	 *
	 * @param string $bytes Content of the file.
	 * @param string $name  Name the client gives.
	 * @return WP_REST_Response
	 */
	private function upload_bytes( string $bytes, string $name ): WP_REST_Response {
		$tmp = wp_tempnam( 'upload' );
		file_put_contents( $tmp, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$request = new WP_REST_Request( 'POST', '/madacommerce/v1/media' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => $name,
					'type'     => 'image/jpeg',
					'tmp_name' => $tmp,
					'error'    => UPLOAD_ERR_OK,
					'size'     => strlen( $bytes ),
				),
			)
		);

		return rest_ensure_response( rest_get_server()->dispatch( $request ) );
	}

	/**
	 * Files that hide a script or a page: whatever is accepted is stored as the image it is, inside the uploads, under a
	 * name the server will not run.
	 *
	 * @return array<string, array{string, string, bool}>
	 */
	public static function disguised_files(): array {
		$jpeg = (string) file_get_contents( DIR_TESTDATA . '/images/canola.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$png  = (string) file_get_contents( DIR_TESTDATA . '/images/test-image.png' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$svg  = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script></svg>';
		$html = '<html><script>alert(1)</script></html>';

		return array(
			'jpeg named as php'                => array( $jpeg, 'shell.php', false ),
			'jpeg named as phtml'              => array( $jpeg, 'shell.phtml', false ),
			'jpeg with a php extension inside' => array( $jpeg, 'shell.php.jpg', true ),
			'jpeg followed by php code'        => array( $jpeg . '<?php echo "x"; ?>', 'photo.jpg', true ),
			'png named as jpeg'                => array( $png, 'photo.jpg', true ),
			'svg with scripts'                 => array( $svg, 'logo.svg', false ),
			'svg named as jpeg'                => array( $svg, 'logo.jpg', false ),
			'html named as jpeg'               => array( $html, 'page.jpg', false ),
			'jpeg named htaccess'              => array( $jpeg, '.htaccess', false ),
			'jpeg with a path in its name'     => array( $jpeg, '../../../evil.jpg', true ),
		);
	}

	/**
	 * @dataProvider disguised_files
	 *
	 * @param string $bytes    Content.
	 * @param string $name     Name the client gives.
	 * @param bool   $accepted Whether the image may be kept.
	 */
	public function test_disguised_files_are_refused_or_made_harmless( string $bytes, string $name, bool $accepted ): void {
		$response = $this->upload_bytes( $bytes, $name );

		if ( ! $accepted ) {
			$this->assertSame( 422, $response->get_status(), wp_json_encode( $response->get_data() ) );
			$this->assertSame( 0, $this->madacommerce_media_count() );
			return;
		}

		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$media = $this->data( $response );
		$file  = (string) get_attached_file( $media['id'] );
		$type  = wp_get_image_mime( $file );

		$this->assertStringStartsWith( wp_normalize_path( wp_get_upload_dir()['basedir'] ) . '/', wp_normalize_path( $file ) );
		$this->assertDoesNotMatchRegularExpression( '/\.(php\d?|phtml|phar)(\.|$)/i', basename( $file ), 'No name the server runs.' );
		$this->assertSame( $type, $media['mime_type'] );
		$this->assertSame(
			array(
				'image/jpeg' => 'jpg',
				'image/png'  => 'png',
			)[ $type ],
			strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) === 'jpeg' ? 'jpg' : strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ),
			'The extension tells the real type: browsers do not take it for something else.'
		);
	}

	/**
	 * Images MadaCommerce stored.
	 */
	private function madacommerce_media_count(): int {
		return count(
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'inherit',
					'fields'      => 'ids',
					'numberposts' => -1,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A handful of test images.
					'meta_key'    => WooCommerce_Media_Store::ORIGIN_META,
				)
			)
		);
	}
}

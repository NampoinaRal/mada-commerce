<?php
/**
 * Media REST controller.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

use MadaCommerce\Auth\Rate_Limiter;
use MadaCommerce\Catalog\Media_Service;
use MadaCommerce\Core\Business_Error;
use MadaCommerce\System\System_Status;
use MadaCommerce\Users\Member_Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * `/media` and `/media/{id}`.
 *
 * Media have no ETag precondition: they cannot be modified, and a used media cannot be deleted.
 *
 * @since 0.1.0
 */
final class Media_Controller extends Controller {

	/**
	 * Media service.
	 *
	 * @var Media_Service
	 */
	private Media_Service $media;

	/**
	 * Rate limiter of uploads.
	 *
	 * @var Rate_Limiter
	 */
	private Rate_Limiter $limiter;

	/**
	 * Constructor.
	 *
	 * @param Media_Service     $media         Media service.
	 * @param Rate_Limiter      $limiter       Rate limiter.
	 * @param Member_Repository $members       Member repository.
	 * @param System_Status     $system_status Configuration diagnostic.
	 */
	public function __construct( Media_Service $media, Rate_Limiter $limiter, Member_Repository $members, System_Status $system_status ) {
		parent::__construct( $members, $system_status );
		$this->media   = $media;
		$this->limiter = $limiter;
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/media',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => array( $this, 'can_manage_media' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'can_manage_media' ),
				),
				'schema' => array( Schemas::class, 'media' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/media/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'can_manage_media' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'can_manage_media' ),
				),
				'schema' => array( Schemas::class, 'media' ),
			)
		);
	}

	/**
	 * GET /media: images uploaded through MadaCommerce or used by the catalogue, newest first. `include` (IDs
	 * separated by commas, at most 100) returns only these media, for example the images of a page of products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_items( WP_REST_Request $request ) {
		$errors                  = array();
		list( $page, $per_page ) = self::pagination( $request, $errors );
		$only_ids                = self::include_ids( $request, $errors );

		if ( array() !== $errors ) {
			return self::invalid_request( $errors );
		}

		$result = $this->media->list_media( $page, $per_page, $only_ids );

		return self::collection( $result['items'], $result['total'], $page, $per_page );
	}

	/**
	 * Reads the `include` parameter.
	 *
	 * @param WP_REST_Request         $request Request.
	 * @param array<string, string[]> $errors  Errors, completed by reference.
	 * @return int[]|null IDs, or null when the parameter is absent.
	 */
	private static function include_ids( WP_REST_Request $request, array &$errors ): ?array {
		$value = $request->get_param( 'include' );
		if ( null === $value || '' === $value ) {
			return null;
		}

		$parts = is_array( $value ) ? $value : explode( ',', (string) $value );
		$ids   = array();
		foreach ( $parts as $part ) {
			$id = filter_var( is_string( $part ) ? trim( $part ) : $part, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			if ( false === $id ) {
				$errors['include'][] = __( 'Give media IDs separated by commas.', 'mada-commerce' );
				return null;
			}
			$ids[] = $id;
		}

		$ids = array_values( array_unique( $ids ) );
		if ( count( $ids ) > 100 ) {
			$errors['include'][] = __( 'Give at most 100 media IDs.', 'mada-commerce' );
			return null;
		}

		return $ids;
	}

	/**
	 * POST /media: `multipart/form-data` with the image in `file` and an optional `alt_text`. Uploads are limited per
	 * member.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$files = $request->get_file_params();

		return self::handle(
			function () use ( $request, $files ) {
				$user = (string) get_current_user_id();
				$wait = $this->limiter->retry_after( Rate_Limiter::MEDIA_USER, $user );
				if ( $wait > 0 ) {
					throw Business_Error::rate_limited( $wait );
				}
				$this->limiter->hit( Rate_Limiter::MEDIA_USER, $user );

				$media = $this->media->upload( $files['file'] ?? null, $request->get_body_params() );

				return self::created( $media, '/media/' . $media['id'] );
			}
		);
	}

	/**
	 * GET /media/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		return self::handle( fn() => self::resource( $this->media->get_media( (int) $request['id'] ) ) );
	}

	/**
	 * DELETE /media/{id}: deletes a media that nothing on the site uses.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		return self::handle(
			function () use ( $request ) {
				$this->media->delete_media( (int) $request['id'] );

				return self::no_content();
			}
		);
	}
}

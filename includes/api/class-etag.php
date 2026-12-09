<?php
/**
 * Entity tags.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and compares ETags, which protect resources against concurrent changes.
 *
 * The ETag is derived from the full representation returned by the API, so that any relevant change produces a new
 * one. Clients send it back in `If-Match` on PATCH and DELETE.
 *
 * @since 0.2.0
 */
final class Etag {

	/**
	 * ETag of a representation.
	 *
	 * @param array<string, mixed> $representation Resource as returned by the API.
	 * @return string Quoted strong ETag.
	 */
	public static function of( array $representation ): string {
		return '"' . md5( (string) json_encode( $representation ) ) . '"'; // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Pure function, also used outside WordPress in unit tests.
	}

	/**
	 * Whether an `If-Match` header matches the current ETag.
	 *
	 * Accepts a list of ETags and `*`. Weak ETags never match: `If-Match` requires strong comparison.
	 *
	 * @param string $if_match Header value.
	 * @param string $etag     Current ETag.
	 * @return bool
	 */
	public static function matches( string $if_match, string $etag ): bool {
		foreach ( explode( ',', $if_match ) as $candidate ) {
			$candidate = trim( $candidate );

			if ( '*' === $candidate || $candidate === $etag ) {
				return true;
			}
		}

		return false;
	}
}

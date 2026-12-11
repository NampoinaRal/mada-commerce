<?php
/**
 * Shop settings.
 *
 * @package MadaCommerce
 */

namespace MadaCommerce\Settings;

use MadaCommerce\Core\Business_Error;
use MadaCommerce\Core\Options;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Business_Error messages are returned as JSON by the REST API, never printed as HTML.

/**
 * Reads and updates the shop settings: name and contact channels.
 *
 * @since 0.1.0
 */
final class Settings_Service {

	/**
	 * Hosts accepted for a Messenger link, with their subdomains (except `m.me`, used as is).
	 */
	private const MESSENGER_DOMAINS = array( 'messenger.com', 'facebook.com' );

	/**
	 * Returns the settings.
	 *
	 * @return array{shop_name: string, contact_channels: array{whatsapp: array{enabled: bool, phone: string}, messenger: array{enabled: bool, url: string}}}
	 */
	public function get_settings(): array {
		$settings = Options::settings();

		return array(
			'shop_name'        => (string) $settings['shop_name'],
			'contact_channels' => array(
				'whatsapp'  => array(
					'enabled' => (bool) $settings['contact_channels']['whatsapp']['enabled'],
					'phone'   => (string) $settings['contact_channels']['whatsapp']['phone'],
				),
				'messenger' => array(
					'enabled' => (bool) $settings['contact_channels']['messenger']['enabled'],
					'url'     => (string) $settings['contact_channels']['messenger']['url'],
				),
			),
		);
	}

	/**
	 * Updates the settings. Fields absent from the request, at any level, keep their value.
	 *
	 * @param array<string, mixed> $input Request fields.
	 * @return array<string, mixed> Updated settings.
	 * @throws Business_Error When a value is invalid, or a channel is enabled without its contact.
	 */
	public function update_settings( array $input ): array {
		$settings = $this->get_settings();
		$errors   = array();

		if ( array_key_exists( 'shop_name', $input ) ) {
			$name = is_string( $input['shop_name'] ) ? sanitize_text_field( $input['shop_name'] ) : '';
			if ( '' === $name ) {
				$errors['shop_name'][] = __( 'The shop name is required.', 'mada-commerce' );
			} else {
				$settings['shop_name'] = $name;
			}
		}

		$channels = $input['contact_channels'] ?? array();
		if ( ! is_array( $channels ) || ( array() !== $channels && array_is_list( $channels ) ) ) {
			$errors['contact_channels'][] = __( 'This field must be an object.', 'mada-commerce' );
			$channels                     = array();
		}

		$checks = array(
			'whatsapp'  => array( 'phone', array( $this, 'normalize_phone' ) ),
			'messenger' => array( 'url', array( $this, 'normalize_messenger_url' ) ),
		);

		foreach ( $checks as $channel => list( $field, $normalize ) ) {
			$prefix = 'contact_channels.' . $channel;
			$values = $channels[ $channel ] ?? array();

			if ( ! is_array( $values ) || ( array() !== $values && array_is_list( $values ) ) ) {
				$errors[ $prefix ][] = __( 'This field must be an object.', 'mada-commerce' );
				continue;
			}

			if ( array_key_exists( 'enabled', $values ) ) {
				if ( is_bool( $values['enabled'] ) ) {
					$settings['contact_channels'][ $channel ]['enabled'] = $values['enabled'];
				} else {
					$errors[ $prefix . '.enabled' ][] = __( 'This field must be true or false.', 'mada-commerce' );
				}
			}

			if ( array_key_exists( $field, $values ) ) {
				$value = null === $values[ $field ] ? '' : $values[ $field ];
				$clean = is_string( $value ) ? $normalize( $value ) : null;

				if ( null === $clean ) {
					$errors[ $prefix . '.' . $field ][] = 'phone' === $field
						? __( 'Enter the number in international format, digits only, for example 261340000000.', 'mada-commerce' )
						: __( 'Enter a Messenger link starting with https://m.me/, https://www.messenger.com/ or https://www.facebook.com/.', 'mada-commerce' );
				} else {
					$settings['contact_channels'][ $channel ][ $field ] = $clean;
				}
			}

			$current = $settings['contact_channels'][ $channel ];
			if ( $current['enabled'] && '' === $current[ $field ] && ! isset( $errors[ $prefix . '.' . $field ] ) ) {
				$errors[ $prefix . '.' . $field ][] = __( 'Fill in this contact before enabling the channel.', 'mada-commerce' );
			}
		}//end foreach

		if ( array() !== $errors ) {
			throw Business_Error::validation( $errors );
		}

		update_option( Options::SETTINGS, $settings );

		return $this->get_settings();
	}

	/**
	 * Normalizes a WhatsApp number to international digits only.
	 *
	 * Spaces, dots, dashes, brackets and a leading `+` or `00` are removed. A local number (starting with 0) is
	 * refused: the country code cannot be guessed.
	 *
	 * @param string $phone Submitted number.
	 * @return string|null Digits, empty when cleared, or null when invalid.
	 */
	public function normalize_phone( string $phone ): ?string {
		$digits = (string) preg_replace( '/[\s.\-()]/', '', trim( $phone ) );

		if ( '' === $digits ) {
			return '';
		}

		$digits = (string) preg_replace( '/^(\+|00)/', '', $digits );

		return 1 === preg_match( '/^[1-9][0-9]{7,14}\z/', $digits ) ? $digits : null;
	}

	/**
	 * Normalizes a Messenger link.
	 *
	 * @param string $url Submitted link.
	 * @return string|null HTTPS link, empty when cleared, or null when invalid.
	 */
	public function normalize_messenger_url( string $url ): ?string {
		$url = trim( $url );

		if ( '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		$path  = (string) ( $parts['path'] ?? '' );

		if ( ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) || '' === trim( $path, '/' ) || isset( $parts['user'] ) || isset( $parts['port'] ) ) {
			return null;
		}

		$allowed = 'm.me' === $host;
		foreach ( self::MESSENGER_DOMAINS as $domain ) {
			$allowed = $allowed || $host === $domain || str_ends_with( $host, '.' . $domain );
		}

		if ( ! $allowed ) {
			return null;
		}

		$clean = 'https://' . $host . $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );

		return esc_url_raw( $clean, array( 'https' ) );
	}
}

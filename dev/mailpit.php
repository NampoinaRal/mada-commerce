<?php
/**
 * Plugin Name: MadaCommerce development mail
 * Description: Sends the emails of the wp-env sites to Mailpit (bin/mailpit.sh). Development only: not part of the plugin.
 *
 * Mapped as a must-use plugin by .wp-env.json.
 *
 * @package MadaCommerce
 */

defined( 'ABSPATH' ) || exit;

/*
 * WordPress sends from wordpress@<site host>. On localhost this address is invalid, and wp_mail() fails before it
 * tries to send anything.
 */
add_filter(
	'wp_mail_from',
	static function ( $from ) {
		return is_email( $from ) ? $from : 'wordpress@madacommerce.test';
	}
);

/*
 * Delivery to the Mailpit container, when it runs on the wp-env network under the name "mailpit". Without it, emails
 * fail as before: the site shows that they could not be sent.
 */
add_action(
	'phpmailer_init',
	static function ( $phpmailer ) {
		if ( gethostbyname( 'mailpit' ) === 'mailpit' ) {
			return;
		}

		$phpmailer->isSMTP();
		$phpmailer->Host        = 'mailpit'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$phpmailer->Port        = 1025; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$phpmailer->SMTPAuth    = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$phpmailer->SMTPAutoTLS = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
	}
);

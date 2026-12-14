<?php
/**
 * Plugin Name: Local mail
 * Description: Sends the local Docker site's email to Mailpit, where it can be read at http://localhost:8642.
 *
 * Mounted only by docker-compose.yml, and active only when WP_ENVIRONMENT_TYPE is "local".
 *
 * @package AlderFinch\LocalStack
 */

declare( strict_types=1 );

namespace AlderFinch\LocalStack;

use PHPMailer\PHPMailer\PHPMailer;

defined( 'ABSPATH' ) || exit;

if ( 'local' !== wp_get_environment_type() ) {
	return;
}

add_action(
	'phpmailer_init',
	static function ( PHPMailer $mailer ): void {
		$host = getenv( 'SMTP_HOST' );
		$port = getenv( 'SMTP_PORT' );

		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's property names.
		$mailer->isSMTP();
		$mailer->Host        = is_string( $host ) && '' !== $host ? $host : 'mailpit';
		$mailer->Port        = is_string( $port ) && '' !== $port ? (int) $port : 1025;
		$mailer->SMTPAuth    = false;
		$mailer->SMTPAutoTLS = false;
		// phpcs:enable
	}
);

// WordPress sends from wordpress@<site host>, and "localhost" has no dot, so PHPMailer would refuse that address.
add_filter(
	'wp_mail_from',
	static fn( string $from ): string => str_ends_with( $from, '@localhost' ) ? 'wordpress@alderfinch.example' : $from
);

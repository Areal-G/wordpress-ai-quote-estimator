<?php
/**
 * Rules for the webhook address.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Leads carry names, emails and phone numbers, so they only travel over https. Plain http is allowed only to a
 * host on the same machine or private network (localhost, a Docker service name, a private IP), where n8n
 * often runs next to WordPress.
 */
final class Webhook_Url {

	/**
	 * Host name endings that never resolve on the public internet.
	 */
	private const LOCAL_SUFFIXES = array( '.localhost', '.test', '.local', '.internal', '.lan', '.home.arpa' );

	/**
	 * Whether the address can be used as the webhook URL.
	 *
	 * @param string $url Address to check.
	 */
	public static function is_allowed( string $url ): bool {
		if ( '' === $url || strlen( $url ) > 2000 || false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || isset( $parts['user'] ) ) {
			return false;
		}

		$scheme = strtolower( $parts['scheme'] );

		if ( 'https' === $scheme ) {
			return true;
		}

		return 'http' === $scheme && self::is_local_host( strtolower( $parts['host'] ) );
	}

	/**
	 * Whether a host name or IP address is on this machine or a private network.
	 *
	 * @param string $host Lower-case host from the URL.
	 */
	public static function is_local_host( string $host ): bool {
		$host = trim( $host, '[]' );

		if ( 'localhost' === $host ) {
			return true;
		}

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$is_public = false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );

			return ! $is_public;
		}

		// A name with no dot is a Docker Compose service or a machine on the local network.
		if ( ! str_contains( $host, '.' ) ) {
			return 1 === preg_match( '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $host );
		}

		foreach ( self::LOCAL_SUFFIXES as $suffix ) {
			if ( str_ends_with( $host, $suffix ) ) {
				return true;
			}
		}

		return false;
	}
}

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
 * Leads carry names, emails and phone numbers, and the webhook URL is typed by an admin, so the address is checked
 * twice: when it is saved (is_allowed) and again before each send, after DNS (resolves_safely).
 *
 * - Only https, to a public host.
 * - Private and loopback hosts, and plain http to them, only when local webhooks are allowed: the
 *   AF_ESTIMATES_ALLOW_LOCAL_WEBHOOK constant (set by the Docker stack, where n8n runs next to WordPress) or the
 *   af_estimates_allow_local_webhooks filter.
 * - Cloud metadata addresses (169.254.0.0/16, fe80::/10, fd00:ec2::254) never, so a webhook cannot read the
 *   server's cloud credentials.
 */
final class Webhook_Url {

	public const ALLOW_LOCAL_CONST = 'AF_ESTIMATES_ALLOW_LOCAL_WEBHOOK';

	/**
	 * Host name endings that never resolve on the public internet.
	 */
	private const LOCAL_SUFFIXES = array( '.localhost', '.test', '.local', '.internal', '.lan', '.home.arpa' );

	/**
	 * Link-local and cloud metadata ranges, blocked in every mode.
	 */
	private const METADATA_RANGES = array( '169.254.0.0/16', 'fe80::/10', 'fd00:ec2::254' );

	/**
	 * Metadata host names, blocked in every mode.
	 */
	private const METADATA_HOSTS = array( 'metadata', 'metadata.google.internal' );

	/**
	 * Whether webhooks may go to this machine or a private network.
	 */
	public static function local_allowed(): bool {
		$allowed = defined( self::ALLOW_LOCAL_CONST ) && true === constant( self::ALLOW_LOCAL_CONST );

		/**
		 * Filters whether the webhook may go to a private or loopback host, and over plain http to one.
		 *
		 * @param bool $allowed True when AF_ESTIMATES_ALLOW_LOCAL_WEBHOOK is true.
		 */
		return (bool) apply_filters( 'af_estimates_allow_local_webhooks', $allowed );
	}

	/**
	 * Whether the address can be saved as the webhook URL.
	 *
	 * @param string $url Address to check.
	 */
	public static function is_allowed( string $url ): bool {
		$parts = self::parts( $url );

		if ( null === $parts ) {
			return false;
		}

		list( $scheme, $host ) = $parts;

		if ( self::is_metadata_host( $host ) ) {
			return false;
		}

		$local = self::is_local_host( $host );

		if ( $local && ! self::local_allowed() ) {
			return false;
		}

		return 'https' === $scheme || ( 'http' === $scheme && $local );
	}

	/**
	 * Whether the address is still allowed and its host, once resolved, is not somewhere it must not go. A host that
	 * does not resolve passes: the request then fails on its own.
	 *
	 * @param string $url Saved webhook URL.
	 */
	public static function resolves_safely( string $url ): bool {
		if ( ! self::is_allowed( $url ) ) {
			return false;
		}

		$host = (string) ( self::parts( $url )[1] ?? '' );
		$ips  = false !== filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : self::resolve( $host );

		foreach ( $ips as $ip ) {
			if ( Visitor_Address::in_ranges( $ip, self::METADATA_RANGES ) ) {
				return false;
			}

			if ( ! self::local_allowed() && self::is_private_ip( $ip ) ) {
				return false;
			}
		}

		return true;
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
			return self::is_private_ip( $host );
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

	/**
	 * The scheme and host of a well-formed http(s) address without credentials, or null.
	 *
	 * @param string $url Address.
	 * @return array{0: string, 1: string}|null
	 */
	private static function parts( string $url ): ?array {
		if ( '' === $url || strlen( $url ) > 2000 || false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return null;
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || isset( $parts['user'] ) ) {
			return null;
		}

		return array( strtolower( $parts['scheme'] ), trim( strtolower( $parts['host'] ), '[]' ) );
	}

	/**
	 * Whether a host is a cloud metadata name or address.
	 *
	 * @param string $host Lower-case host.
	 */
	private static function is_metadata_host( string $host ): bool {
		if ( in_array( $host, self::METADATA_HOSTS, true ) ) {
			return true;
		}

		return false !== filter_var( $host, FILTER_VALIDATE_IP ) && Visitor_Address::in_ranges( $host, self::METADATA_RANGES );
	}

	/**
	 * Whether an IP address is private, loopback or reserved.
	 *
	 * @param string $ip IP address.
	 */
	private static function is_private_ip( string $ip ): bool {
		return false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * The IPv4 addresses a host name resolves to; empty when it does not resolve.
	 *
	 * @param string $host Host name.
	 * @return list<string>
	 */
	private static function resolve( string $host ): array {
		/**
		 * Filters the addresses a webhook host resolves to, before DNS is asked. Return a list to skip the lookup.
		 *
		 * @param list<string>|null $ips  Null to look the host up.
		 * @param string            $host Host name.
		 */
		$ips = apply_filters( 'af_estimates_webhook_host_ips', null, $host );

		if ( is_array( $ips ) ) {
			return array_values( array_filter( $ips, 'is_string' ) );
		}

		$found = gethostbynamel( $host );

		return is_array( $found ) ? $found : array();
	}
}

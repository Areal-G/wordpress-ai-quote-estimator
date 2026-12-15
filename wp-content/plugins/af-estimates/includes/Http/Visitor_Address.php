<?php
/**
 * Who a request comes from, for the per-visitor limit.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Http;

defined( 'ABSPATH' ) || exit;

/**
 * The visitor's address as the limit sees it.
 *
 * - REMOTE_ADDR is used unless it is a trusted proxy. Forwarded-for headers are set by the client, so trusting them
 *   from anyone would let every request choose its own bucket.
 * - Behind a CDN or load balancer, list the proxy ranges in the AF_ESTIMATES_TRUSTED_PROXIES constant (an array or a
 *   comma-separated string of CIDR ranges) or the af_estimates_trusted_proxies filter. X-Forwarded-For is then read
 *   from the right, skipping trusted hops, so the first untrusted address is the visitor.
 * - IPv6 addresses count per /64, the block one home or server connection usually gets, so a visitor cannot step
 *   through their own block for fresh limits.
 */
final class Visitor_Address {

	public const TRUSTED_PROXIES_CONST = 'AF_ESTIMATES_TRUSTED_PROXIES';

	/**
	 * The limit key for a request: an IPv4 address, an IPv6 /64 such as "2001:db8:1:2::/64", or "unknown".
	 *
	 * @param array<string, mixed> $server $_SERVER or a copy of it.
	 */
	public static function key( array $server ): string {
		$remote = self::clean_ip( $server['REMOTE_ADDR'] ?? null );

		if ( null === $remote ) {
			return 'unknown';
		}

		$address = $remote;
		$proxies = self::trusted_proxies();

		if ( array() !== $proxies && self::in_ranges( $remote, $proxies ) ) {
			$address = self::forwarded_client( $server['HTTP_X_FORWARDED_FOR'] ?? null, $proxies ) ?? $remote;
		}

		return self::bucket( $address );
	}

	/**
	 * The address as a limit bucket: IPv4 as it is, IPv6 cut to its /64 prefix.
	 *
	 * @param string $ip A valid IP address.
	 */
	public static function bucket( string $ip ): string {
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return $ip;
		}

		$packed = (string) inet_pton( $ip );
		$prefix = (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) );

		return $prefix . '/64';
	}

	/**
	 * Whether an address falls in one of the CIDR ranges ("203.0.113.0/24", "2001:db8::/32" or a single address).
	 *
	 * @param string       $ip     A valid IP address.
	 * @param list<string> $ranges CIDR ranges.
	 */
	public static function in_ranges( string $ip, array $ranges ): bool {
		$packed = inet_pton( $ip );

		if ( false === $packed ) {
			return false;
		}

		foreach ( $ranges as $range ) {
			list( $network, $bits ) = array_pad( explode( '/', trim( $range ), 2 ), 2, null );
			$network_packed         = inet_pton( (string) $network );

			if ( false === $network_packed || strlen( $network_packed ) !== strlen( $packed ) ) {
				continue;
			}

			$bits = null === $bits ? strlen( $packed ) * 8 : (int) $bits;

			if ( self::same_prefix( $packed, $network_packed, $bits ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The trusted proxy ranges from the constant and the filter.
	 *
	 * @return list<string>
	 */
	public static function trusted_proxies(): array {
		$configured = defined( self::TRUSTED_PROXIES_CONST ) ? constant( self::TRUSTED_PROXIES_CONST ) : array();

		if ( is_string( $configured ) ) {
			$configured = explode( ',', $configured );
		}

		/**
		 * Filters the proxy addresses whose X-Forwarded-For header names the visitor.
		 *
		 * @param array<mixed> $ranges CIDR ranges, such as "173.245.48.0/20".
		 */
		$ranges = apply_filters( 'af_estimates_trusted_proxies', is_array( $configured ) ? $configured : array() );

		return array_values( array_filter( array_map( 'trim', array_filter( (array) $ranges, 'is_string' ) ) ) );
	}

	/**
	 * The right-most address in X-Forwarded-For that is not a trusted proxy.
	 *
	 * @param mixed        $header  Header value.
	 * @param list<string> $proxies Trusted ranges.
	 */
	private static function forwarded_client( mixed $header, array $proxies ): ?string {
		if ( ! is_string( $header ) || '' === $header ) {
			return null;
		}

		foreach ( array_reverse( explode( ',', $header ) ) as $hop ) {
			$ip = self::clean_ip( $hop );

			if ( null === $ip ) {
				return null;
			}

			if ( ! self::in_ranges( $ip, $proxies ) ) {
				return $ip;
			}
		}

		return null;
	}

	/**
	 * A trimmed, valid IP address, or null.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function clean_ip( mixed $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$ip = trim( $value );

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : null;
	}

	/**
	 * Whether two packed addresses share their first bits.
	 *
	 * @param string $a    Packed address.
	 * @param string $b    Packed address of the same length.
	 * @param int    $bits Prefix length.
	 */
	private static function same_prefix( string $a, string $b, int $bits ): bool {
		$bits  = max( 0, min( strlen( $a ) * 8, $bits ) );
		$bytes = intdiv( $bits, 8 );

		if ( substr( $a, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
			return false;
		}

		$rest = $bits % 8;

		if ( 0 === $rest ) {
			return true;
		}

		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;

		return ( ord( $a[ $bytes ] ) & $mask ) === ( ord( $b[ $bytes ] ) & $mask );
	}
}

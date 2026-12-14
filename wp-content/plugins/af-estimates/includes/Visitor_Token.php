<?php
/**
 * The token a visitor uses to come back to an estimate.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * A random token given to the visitor once. Only its keyed hash is stored, so a database copy cannot be used to
 * answer questions or resend emails for someone else's estimate.
 */
final class Visitor_Token {

	/**
	 * A new token: 32 hex characters.
	 */
	public static function generate(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * The keyed hash stored for a token.
	 *
	 * @param string $token Token given to the visitor.
	 */
	public static function hash( string $token ): string {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * Whether a token matches the stored hash, compared in constant time.
	 *
	 * @param string $token       Token from the request.
	 * @param string $stored_hash Hash from the lead.
	 */
	public static function matches( string $token, string $stored_hash ): bool {
		return '' !== $token && '' !== $stored_hash && hash_equals( $stored_hash, self::hash( $token ) );
	}

	/**
	 * The keyed hash of a visitor's address, used for the per-visitor limit. The address itself is not stored.
	 *
	 * @param string $visitor_key The visitor's IP address, or any string that identifies the caller.
	 */
	public static function visitor_hash( string $visitor_key ): string {
		return hash_hmac( 'sha256', $visitor_key, wp_salt( 'nonce' ) );
	}
}

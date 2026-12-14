<?php
/**
 * Encryption for the stored API key.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts secrets with libsodium's secretbox and a key derived from the site's salts, so a database dump alone
 * does not reveal the API key.
 */
final class Secret_Box {

	/**
	 * Separates this key from anything else derived from the same salts.
	 */
	private const CONTEXT = 'af-estimates|api-key|v1';

	/**
	 * Secret the encryption key is derived from.
	 *
	 * @var string
	 */
	private string $key_material;

	/**
	 * Creates a box for the given key material.
	 *
	 * @param string $key_material Secret the encryption key is derived from.
	 */
	public function __construct( string $key_material ) {
		$this->key_material = $key_material;
	}

	/**
	 * A box keyed by the site's AUTH and SECURE_AUTH salts from wp-config.php.
	 */
	public static function from_site_salts(): self {
		return new self( wp_salt( 'auth' ) . wp_salt( 'secure_auth' ) );
	}

	/**
	 * Encrypts a value. The result is base64 text: a random nonce followed by the ciphertext.
	 *
	 * @param string $plaintext Value to encrypt.
	 */
	public function encrypt( string $plaintext ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return base64_encode( $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $this->key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext stored as option text.
	}

	/**
	 * Decrypts a value from encrypt(). Returns null when it was not made with this key, for example after the
	 * site's salts changed.
	 *
	 * @param string $encoded Value from encrypt().
	 */
	public function decrypt( string $encoded ): ?string {
		$raw = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reverses encrypt().

		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$plaintext = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$this->key()
		);

		return false === $plaintext ? null : $plaintext;
	}

	/**
	 * The 32-byte secretbox key.
	 */
	private function key(): string {
		return sodium_crypto_generichash( self::CONTEXT . $this->key_material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}

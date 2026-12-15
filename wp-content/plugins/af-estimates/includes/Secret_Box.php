<?php
/**
 * Encryption for the stored API key and webhook secret.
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
	 * Marks values encrypted with the keyed derivation. Values without it come from version 1 and stay readable.
	 */
	public const PREFIX = 'v2:';

	/**
	 * Separates this key from anything else derived from the same salts.
	 */
	private const CONTEXT = 'af-estimates|secrets|v2';

	/**
	 * The version 1 context, kept to read values saved before the prefix existed.
	 */
	private const LEGACY_CONTEXT = 'af-estimates|api-key|v1';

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
	 * A box keyed by the site's AUTH and SECURE_AUTH salts.
	 */
	public static function from_site_salts(): self {
		return new self( wp_salt( 'auth' ) . wp_salt( 'secure_auth' ) );
	}

	/**
	 * Whether the keys and salts the encryption key comes from are set in wp-config.php. Without them WordPress keeps
	 * generated ones in the options table, next to the encrypted values, so a database dump would hold both.
	 *
	 * @param (\Closure(string): ?string)|null $lookup Reads a constant, null when it isn't defined. Defaults to constant().
	 */
	public static function salts_in_config( ?\Closure $lookup = null ): bool {
		$lookup ??= static fn( string $name ): ?string => defined( $name ) ? (string) constant( $name ) : null;

		foreach ( array( 'AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_KEY', 'SECURE_AUTH_SALT' ) as $name ) {
			$value = $lookup( $name );

			// wp_salt() replaces the sample text from wp-config-sample.php with a generated salt kept in the database.
			if ( null === $value || '' === $value || 'put your unique phrase here' === $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Encrypts a value. The result is "v2:" and base64 text: a random nonce followed by the ciphertext.
	 *
	 * @param string $plaintext Value to encrypt.
	 */
	public function encrypt( string $plaintext ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $this->key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext stored as option text.
	}

	/**
	 * Decrypts a value from encrypt(). Returns null when it was not made with this key, for example after the
	 * site's salts changed.
	 *
	 * @param string $encoded Value from encrypt().
	 */
	public function decrypt( string $encoded ): ?string {
		$current = str_starts_with( $encoded, self::PREFIX );
		$raw     = base64_decode( $current ? substr( $encoded, strlen( self::PREFIX ) ) : $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reverses encrypt().

		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}

		$plaintext = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$current ? $this->key() : $this->legacy_key()
		);

		return false === $plaintext ? null : $plaintext;
	}

	/**
	 * The 32-byte secretbox key: the context hashed with the key material as the BLAKE2b key.
	 */
	private function key(): string {
		$material = sodium_crypto_generichash( $this->key_material, '', SODIUM_CRYPTO_GENERICHASH_KEYBYTES_MAX );

		return sodium_crypto_generichash( self::CONTEXT, $material, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * The version 1 key, an unkeyed hash of the context and the material.
	 */
	private function legacy_key(): string {
		return sodium_crypto_generichash( self::LEGACY_CONTEXT . $this->key_material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}

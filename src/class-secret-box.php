<?php
/**
 * Keeps the secret from Hum encrypted with the site's own salts.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Seals and opens the secret. The key comes from the site's salts, so when
 * they're set in wp-config.php (as they normally are) a copy of the database
 * alone can't read it. If the salts change, open() gives null and the plugin
 * asks the owner to connect again.
 */
class Secret_Box {

	const PREFIX = 'v1:';

	/**
	 * The encryption key: 32 bytes made from the site's salts.
	 *
	 * @return string
	 */
	private static function key(): string {
		return hash_hmac( 'sha256', 'hum-for-woocommerce secret', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true );
	}

	/**
	 * A fingerprint of the encryption key, saved with the connection, so a
	 * change of salts can be noticed without reading the secret. It can't be
	 * turned back into the key.
	 *
	 * @return string
	 */
	public static function key_check(): string {
		return hash_hmac( 'sha256', 'hum-for-woocommerce key check', self::key() );
	}

	/**
	 * Encrypts a secret for saving.
	 *
	 * @param string $plain The secret as Hum issued it.
	 * @return string
	 */
	public static function seal( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		return self::PREFIX . sodium_bin2hex( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
	}

	/**
	 * Decrypts a saved secret.
	 *
	 * @param mixed $sealed What seal() gave.
	 * @return string|null The secret, or null when it can't be read (the salts changed, or it was altered).
	 */
	public static function open( $sealed ) {
		if ( ! is_string( $sealed ) || 0 !== strpos( $sealed, self::PREFIX ) ) {
			return null;
		}

		$hex = substr( $sealed, strlen( self::PREFIX ) );
		if ( ! ctype_xdigit( $hex ) || 0 !== strlen( $hex ) % 2 ) {
			return null;
		}

		$raw = sodium_hex2bin( $hex );
		if ( strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}

		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::key()
		);

		return false === $plain ? null : $plain;
	}
}

<?php
/**
 * Encrypts secrets (API keys) before they are stored in the database.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Symmetric encryption with a key derived from the site's salts.
 * Define AICHUB_ENCRYPTION_KEY in wp-config.php to use your own key.
 */
class AICHUB_Crypto {

	const PREFIX = 'aichub1:';

	/**
	 * Derive the encryption and MAC keys.
	 *
	 * @return array
	 */
	private static function keys() {
		$secret = defined( 'AICHUB_ENCRYPTION_KEY' ) && AICHUB_ENCRYPTION_KEY ? AICHUB_ENCRYPTION_KEY : wp_salt( 'secure_auth' );
		return array(
			hash( 'sha256', 'enc|' . $secret, true ),
			hash( 'sha256', 'mac|' . $secret, true ),
		);
	}

	/**
	 * Whether real encryption is available.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'random_bytes' );
	}

	/**
	 * Encrypt a string.
	 *
	 * @param string $plain Plain text.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		if ( '' === $plain ) {
			return '';
		}
		if ( ! self::available() ) {
			return 'plain:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}
		list( $enc_key, $mac_key ) = self::keys();
		$iv                        = random_bytes( 16 );
		$cipher                    = openssl_encrypt( $plain, 'aes-256-cbc', $enc_key, OPENSSL_RAW_DATA, $iv );
		$mac                       = hash_hmac( 'sha256', $iv . $cipher, $mac_key, true );
		return self::PREFIX . base64_encode( $iv . $mac . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a string made by encrypt().
	 *
	 * @param string $stored Stored value.
	 * @return string Empty string when it cannot be decrypted.
	 */
	public static function decrypt( $stored ) {
		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}
		if ( 0 === strpos( $stored, 'plain:' ) ) {
			return (string) base64_decode( substr( $stored, 6 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		}
		if ( 0 !== strpos( $stored, self::PREFIX ) || ! self::available() ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw || strlen( $raw ) < 49 ) {
			return '';
		}
		list( $enc_key, $mac_key ) = self::keys();
		$iv                        = substr( $raw, 0, 16 );
		$mac                       = substr( $raw, 16, 32 );
		$cipher                    = substr( $raw, 48 );
		if ( ! hash_equals( $mac, hash_hmac( 'sha256', $iv . $cipher, $mac_key, true ) ) ) {
			return '';
		}
		$plain = openssl_decrypt( $cipher, 'aes-256-cbc', $enc_key, OPENSSL_RAW_DATA, $iv );
		return false === $plain ? '' : $plain;
	}

	/**
	 * Show only the end of a secret.
	 *
	 * @param string $secret Secret.
	 * @return string
	 */
	public static function mask( $secret ) {
		$len = strlen( $secret );
		if ( $len < 8 ) {
			return str_repeat( '•', $len );
		}
		return str_repeat( '•', 8 ) . substr( $secret, -4 );
	}
}

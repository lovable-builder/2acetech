<?php
/**
 * Sealed storage for secrets that live in a WordPress option (API keys, service-account JSON).
 *
 * Same scheme as the Seller Hub vault (libsodium secretbox, key from ACE_HUB_SECRET in wp-config.php, or
 * derived from the site's secret salts when that constant is missing), so one wp-config secret protects
 * every 2ACE plugin. A sealed value starts with "ace1:", which lets plain values saved by older versions
 * be told apart and moved on first load.
 *
 * This file is identical in 2ace-photo-editor and 2ace-product-cleaner (playground/test-secret-box.php
 * checks that); whichever plugin loads first defines the class. If libsodium is missing, values are kept
 * as they are (nothing breaks, nothing is encrypted). If the salts change, sealed values cannot be read
 * and the setting behaves as empty: enter it again.
 *
 * @package 2ace
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'ACE_Secret_Box' ) ) {

	class ACE_Secret_Box {

		const PREFIX = 'ace1:';

		public static function available(): bool {
			return function_exists( 'sodium_crypto_secretbox' ) && function_exists( 'random_bytes' );
		}

		private static function key(): string {
			if ( defined( 'ACE_HUB_SECRET' ) && preg_match( '/^[0-9a-f]{64}$/i', ACE_HUB_SECRET ) ) {
				$material = hex2bin( ACE_HUB_SECRET );
			} else {
				$material = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : '' ) . wp_salt( 'auth' );
			}
			return sodium_crypto_generichash( 'ace-secrets-v1|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
		}

		/** Is this stored value already sealed? */
		public static function is_sealed( $value ): bool {
			return is_string( $value ) && 0 === strpos( $value, self::PREFIX );
		}

		/** Seal a plain value for storage. Empty and already-sealed values, or no libsodium: returned unchanged. */
		public static function seal( $plain ): string {
			$plain = (string) $plain;
			if ( '' === $plain || self::is_sealed( $plain ) || ! self::available() ) {
				return $plain;
			}
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) );
		}

		/** The plain value of a stored one: plain values pass through, sealed ones are opened ('' if they cannot be). */
		public static function open( $stored ): string {
			if ( ! is_string( $stored ) || '' === $stored ) {
				return '';
			}
			if ( ! self::is_sealed( $stored ) ) {
				return $stored;
			}
			if ( ! self::available() ) {
				return '';
			}
			$raw = base64_decode( substr( $stored, strlen( self::PREFIX ) ), true );
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}
			$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
			return false === $plain ? '' : $plain;
		}
	}
}

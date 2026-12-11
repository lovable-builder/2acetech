<?php
defined( 'ABSPATH' ) || exit;

/**
 * Stores the bridge key encrypted (libsodium secretbox). The encryption key comes from wp-config.php:
 * define( 'ACE_HUB_SECRET', '<64 hex characters>' ); if it is missing, a key derived from the site's secret salts is used.
 * The key is never printed, logged or sent anywhere except to the Bridge API in an Authorization header.
 */
class Ace_Hub_Vault {
	const OPT = 'ace_hub_connection';

	private static function box_key(): string {
		if ( defined( 'ACE_HUB_SECRET' ) && preg_match( '/^[0-9a-f]{64}$/i', ACE_HUB_SECRET ) ) {
			return hex2bin( ACE_HUB_SECRET );
		}
		$salt = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : '' ) . wp_salt( 'auth' );
		return sodium_crypto_generichash( 'ace-hub-v1|' . $salt, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	public static function seal( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::box_key() ) );
	}

	public static function open( string $sealed ): string {
		$raw = base64_decode( $sealed, true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::box_key() );
		return false === $plain ? '' : $plain;
	}

	public static function get(): array {
		$c = get_option( self::OPT, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function save( string $api_key, array $meta ): void {
		update_option( self::OPT, array_merge( $meta, array( 'key' => self::seal( $api_key ), 'paired_at' => time() ) ), false );
	}

	public static function key(): string {
		$c = self::get();
		return empty( $c['key'] ) ? '' : self::open( (string) $c['key'] );
	}

	public static function forget(): void {
		delete_option( self::OPT );
	}
}

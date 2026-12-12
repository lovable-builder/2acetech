<?php
defined( 'ABSPATH' ) || exit;

/**
 * The sellers connected to this shop. Each seller is one 2ACE customer with its own pairing and its own key.
 * Keys are stored encrypted (libsodium secretbox). The encryption key comes from wp-config.php:
 * define( 'ACE_HUB_SECRET', '<64 hex characters>' ); if it is missing, a key derived from the site's secret salts is used.
 * A key is never printed, logged or sent anywhere except to the Bridge API in an Authorization header.
 *
 * Every product and order part that belongs to a seller carries the seller's local id (meta _ace_hub_conn).
 */
class Ace_Hub_Vault {
	const OPT    = 'ace_hub_sellers';
	const LEGACY = 'ace_hub_connection'; // version 0.6 and older: one seller only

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

	/**
	 * One-time move from version 0.6 (one seller) to the list. The old seller keeps working: its products and open orders
	 * are marked as belonging to it, so nothing has to be paired again.
	 */
	public static function migrate(): void {
		$old = get_option( self::LEGACY, null );
		if ( ! is_array( $old ) || empty( $old['key'] ) ) {
			return;
		}
		$all = self::all();
		$id  = 's1';
		$all[ $id ] = array_merge( $old, array( 'id' => $id ) );
		update_option( self::OPT, $all, false );
		delete_option( self::LEGACY );
		foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => '_ace_hub_sku', 'numberposts' => -1, 'fields' => 'ids' ) ) as $pid ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			if ( ! get_post_meta( $pid, '_ace_hub_conn', true ) ) {
				update_post_meta( $pid, '_ace_hub_conn', $id );
			}
		}
		update_option( 'ace_hub_legacy_seller', $id, false ); // orders made before 0.7 belong to this seller
	}

	/** @return array<string, array> local id => connection (key sealed) */
	public static function all(): array {
		$c = get_option( self::OPT, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function get( string $id ): array {
		$all = self::all();
		return isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array();
	}

	/** The plain key of one seller ('' when unknown). */
	public static function key( string $id ): string {
		$c = self::get( $id );
		return empty( $c['key'] ) ? '' : self::open( (string) $c['key'] );
	}

	/** Local id => plain key, for every seller that has a key. */
	public static function keys(): array {
		$out = array();
		foreach ( self::all() as $id => $c ) {
			$k = empty( $c['key'] ) ? '' : self::open( (string) $c['key'] );
			if ( '' !== $k ) {
				$out[ (string) $id ] = $k;
			}
		}
		return $out;
	}

	public static function any(): bool {
		return (bool) self::all();
	}

	/** A seller id that 2ACE has never seen from this shop (2ACE refuses the same seller id twice on a channel). */
	public static function new_seller_id(): string {
		return 'wp' . get_current_blog_id() . '-' . strtolower( wp_generate_password( 12, false, false ) );
	}

	/** Adds a seller after pairing. Returns its local id. */
	public static function add( string $api_key, array $meta ): string {
		$all = self::all();
		$n   = 1;
		while ( isset( $all[ 's' . $n ] ) ) {
			++$n;
		}
		$id         = 's' . $n;
		$all[ $id ] = array_merge( $meta, array( 'id' => $id, 'key' => self::seal( $api_key ), 'paired_at' => time() ) );
		update_option( self::OPT, $all, false );
		return $id;
	}

	/** Which seller a product belongs to ('' when it is not a 2ACE product). */
	public static function seller_of_product( $post_id ): string {
		return $post_id ? (string) get_post_meta( $post_id, '_ace_hub_conn', true ) : '';
	}

	/** Forgets one seller. Its products stay in the shop, out of stock, so nothing is sold that 2ACE cannot ship. */
	public static function forget( string $id ): void {
		$all = self::all();
		unset( $all[ $id ] );
		update_option( self::OPT, $all, false );
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		foreach ( get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => '_ace_hub_conn', 'meta_value' => $id, 'numberposts' => -1, 'fields' => 'ids' ) ) as $pid ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			$p = wc_get_product( $pid );
			if ( $p ) {
				Ace_Hub_Events::$busy = true;
				$p->set_manage_stock( true );
				$p->set_backorders( 'no' );
				$p->set_stock_quantity( 0 );
				$p->save();
				Ace_Hub_Events::$busy = false;
			}
		}
	}
}

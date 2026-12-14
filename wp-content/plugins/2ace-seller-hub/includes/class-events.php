<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tells 2ACE what happens in WordPress to a product that came from a 2ACE listing: moved to the trash, deleted for good,
 * unpublished, or brought back. 2ACE then tells the seller. Only products with the meta _ace_hub_listing are watched.
 * A message that cannot be sent (2ACE unreachable) waits in a small queue and is retried; it never blocks the admin's action.
 */
class Ace_Hub_Events {
	const QUEUE = 'ace_hub_outbox';
	const RETRY = 'ace_hub_retry';

	/** Set while our own publisher saves a product, so its own changes are not reported. */
	public static $busy = false;

	public static function hooks(): void {
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete' ), 10, 1 );
		add_action( self::RETRY, array( __CLASS__, 'flush' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'on_update' ), 20, 1 );
	}

	private static function listing_of( $post_id ): string {
		return 'product' === get_post_type( $post_id ) ? (string) get_post_meta( $post_id, '_ace_hub_listing', true ) : '';
	}

	/** Pure rule: which event (if any) a status change is. */
	public static function event_for( string $new, string $old ): string {
		if ( $new === $old ) {
			return '';
		}
		if ( 'trash' === $new ) {
			return 'trashed';
		}
		if ( 'publish' === $old && in_array( $new, array( 'draft', 'pending', 'private' ), true ) ) {
			return 'unpublished';
		}
		if ( 'publish' === $new && in_array( $old, array( 'trash', 'draft', 'pending', 'private' ), true ) ) {
			return 'republished';
		}
		return '';
	}

	public static function on_status( $new, $old, $post ): void {
		if ( self::$busy || ! $post || 'product' !== $post->post_type ) {
			return;
		}
		$id = self::listing_of( $post->ID );
		$ev = self::event_for( (string) $new, (string) $old );
		if ( '' !== $id && '' !== $ev ) {
			self::send( $id, $ev, get_the_title( $post ), Ace_Hub_Vault::seller_of_product( $post->ID ) );
		}
	}

	/** Persisted listing data only: WooCommerce view filters and warehouse stock are deliberately excluded. */
	public static function fingerprint( $p ): array {
		global $wpdb;
		$post_id = is_object( $p ) && method_exists( $p, 'get_id' ) ? (int) $p->get_id() : (int) $p;
		$post    = get_post( $post_id );
		if ( ! $post || 'product' !== $post->post_type ) {
			return array();
		}
		$terms = static function ( string $taxonomy ) use ( $wpdb, $post_id ): array {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT tt.term_id
					FROM {$wpdb->term_relationships} AS tr
					INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					WHERE tr.object_id = %d AND tt.taxonomy = %s
					ORDER BY tt.term_id ASC",
					$post_id,
					$taxonomy
				)
			);
			return array_map( 'intval', (array) $ids );
		};
		$gallery = preg_split( '/\s*,\s*/', trim( (string) get_post_meta( $post_id, '_product_image_gallery', true ) ), -1, PREG_SPLIT_NO_EMPTY );
		return array(
			'title'            => md5( (string) $post->post_title ),
			'price'            => md5( (string) get_post_meta( $post_id, '_regular_price', true ) . '|' . (string) get_post_meta( $post_id, '_sale_price', true ) ),
			'description'      => md5( (string) $post->post_content ),
			'short_description'=> md5( (string) $post->post_excerpt ),
			'images'           => md5( (string) get_post_meta( $post_id, '_thumbnail_id', true ) . '|' . implode( ',', (array) $gallery ) ),
			'categories'       => md5( implode( ',', $terms( 'product_cat' ) ) ),
			'tags'             => md5( implode( ',', $terms( 'product_tag' ) ) ),
		);
	}

	/** Names of the fields that differ between two fingerprints. */
	public static function changed( array $old, array $new ): array {
		$labels = array(
			'title'             => 'tytuł',
			'price'             => 'cena',
			'description'       => 'opis',
			'short_description' => 'krótki opis',
			'images'            => 'zdjęcia',
			'categories'        => 'kategoria',
			'tags'              => 'tagi',
		);
		return array_map(
			static function ( $key ) use ( $labels ) {
				return $labels[ $key ] ?? $key;
			},
			array_keys( array_diff_assoc( $new, $old ) )
		);
	}

	/** Read both the current ASCII keys and the old Polish keys (including slash-stripped JSON metadata). */
	private static function normalize_fingerprint( array $fingerprint ): array {
		$aliases = array(
			'title'              => 'title',
			'tytuł'              => 'title',
			'tytuu0142'          => 'title',
			'price'              => 'price',
			'cena'               => 'price',
			'description'        => 'description',
			'opis'               => 'description',
			'short_description'  => 'short_description',
			'krótki opis'        => 'short_description',
			'kru00f3tki opis'    => 'short_description',
			'images'             => 'images',
			'zdjęcia'            => 'images',
			'zdju0119cia'        => 'images',
			'categories'         => 'categories',
			'kategoria'          => 'categories',
			'tags'               => 'tags',
			'tagi'               => 'tags',
		);
		$normalized = array();
		foreach ( $fingerprint as $key => $value ) {
			$normalized[ $aliases[ (string) $key ] ?? (string) $key ] = $value;
		}
		return $normalized;
	}

	public static function remember( int $post_id ): void {
		if ( wc_get_product( $post_id ) ) {
			update_post_meta( $post_id, '_ace_hub_fp', wp_json_encode( self::fingerprint( $post_id ) ) );
		}
	}

	/** Someone edited a published 2ACE product in WordPress: tell 2ACE which fields changed (2ACE flags it for review). */
	public static function on_update( $post_id ): void {
		if ( self::$busy ) {
			return;
		}
		$id = self::listing_of( $post_id );
		$p  = '' !== $id ? wc_get_product( $post_id ) : null;
		if ( ! $p || 'publish' !== $p->get_status() ) {
			return;
		}
		$old = json_decode( (string) get_post_meta( $post_id, '_ace_hub_fp', true ), true );
		$new = self::fingerprint( $post_id );
		if ( ! is_array( $old ) ) {
			update_post_meta( $post_id, '_ace_hub_fp', wp_json_encode( $new ) ); // no baseline yet: nothing to compare
			return;
		}
		$old  = self::normalize_fingerprint( $old );
		$diff = self::changed( $old, $new );
		update_post_meta( $post_id, '_ace_hub_fp', wp_json_encode( $new ) );
		if ( $diff ) {
			self::send( $id, 'edited', 'zmieniono: ' . implode( ', ', $diff ), Ace_Hub_Vault::seller_of_product( $post_id ) );
		}
	}

	public static function on_delete( $post_id ): void {
		$id = self::listing_of( $post_id );
		if ( '' !== $id && ! self::$busy ) {
			self::send( $id, 'deleted', get_the_title( $post_id ), Ace_Hub_Vault::seller_of_product( $post_id ) );
		}
	}

	/** Send now (short timeout) with the key of the seller the product belongs to; on failure keep it and try again in a few minutes. */
	public static function send( string $listing, string $event, string $note = '', string $seller = '' ): void {
		$q   = get_option( self::QUEUE, array() );
		$q   = is_array( $q ) ? $q : array();
		$q[] = array( 'listing' => $listing, 'event' => $event, 'note' => mb_substr( $note, 0, 200 ), 'at' => time(), 'conn' => $seller );
		update_option( self::QUEUE, array_slice( $q, -100 ), false );
		self::flush();
	}

	public static function flush(): void {
		$q = get_option( self::QUEUE, array() );
		if ( ! is_array( $q ) || ! $q ) {
			return;
		}
		$left = array();
		foreach ( $q as $m ) {
			$key = Ace_Hub_Vault::key( (string) ( $m['conn'] ?? '' ) );
			if ( '' === $key ) {
				continue; // the seller was disconnected: nobody to tell
			}
			$res = Ace_Hub_Client::shop_event( $key, (string) $m['listing'], (string) $m['event'], (string) $m['note'] );
			// delivered, or refused for good (unknown listing / invalid): drop it; network trouble or 5xx: keep it
			$keep = is_wp_error( $res ) || $res[0] >= 500 || 429 === $res[0];
			if ( $keep && time() - (int) $m['at'] < 3 * DAY_IN_SECONDS ) {
				$left[] = $m;
			}
		}
		update_option( self::QUEUE, $left, false );
		if ( $left && ! wp_next_scheduled( self::RETRY ) ) {
			wp_schedule_single_event( time() + 300, self::RETRY );
		}
	}

	public static function waiting(): int {
		$q = get_option( self::QUEUE, array() );
		return is_array( $q ) ? count( $q ) : 0;
	}
}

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
			self::send( $id, $ev, get_the_title( $post ) );
		}
	}

	public static function on_delete( $post_id ): void {
		$id = self::listing_of( $post_id );
		if ( '' !== $id && ! self::$busy ) {
			self::send( $id, 'deleted', get_the_title( $post_id ) );
		}
	}

	/** Send now (short timeout); on failure keep it in the queue and try again in a few minutes. */
	public static function send( string $listing, string $event, string $note = '' ): void {
		$q   = get_option( self::QUEUE, array() );
		$q   = is_array( $q ) ? $q : array();
		$q[] = array( 'listing' => $listing, 'event' => $event, 'note' => mb_substr( $note, 0, 200 ), 'at' => time() );
		update_option( self::QUEUE, array_slice( $q, -100 ), false );
		self::flush();
	}

	public static function flush(): void {
		$key = Ace_Hub_Vault::key();
		$q   = get_option( self::QUEUE, array() );
		if ( '' === $key || ! is_array( $q ) || ! $q ) {
			return;
		}
		$left = array();
		foreach ( $q as $m ) {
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

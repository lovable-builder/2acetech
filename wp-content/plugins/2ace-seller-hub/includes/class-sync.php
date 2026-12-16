<?php
defined( 'ABSPATH' ) || exit;

/** Everything that runs every 5 minutes (WP-Cron): messages to 2ACE, orders, stock, and optional automatic publishing. */
class Ace_Hub_Sync {
	const CRON = 'ace_hub_cron';
	const LAST = 'ace_hub_last_sync';

	public static function schedules( $s ) {
		$s['ace_hub_5min'] = array( 'interval' => 300, 'display' => 'Co 5 minut (2ACE)' );
		return $s;
	}

	/** Makes sure the job exists while the shop is connected. */
	public static function ensure_cron(): void {
		Ace_Hub_Vault::migrate();
		if ( Ace_Hub_Vault::any() && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 60, 'ace_hub_5min', self::CRON );
		}
	}

	public static function tick(): void {
		Ace_Hub_Vault::migrate();
		if ( ! Ace_Hub_Vault::any() ) {
			return;
		}
		foreach ( array( array( 'Ace_Hub_Ain', 'refresh' ), array( 'Ace_Hub_Events', 'flush' ), array( 'Ace_Hub_Orders', 'retry_pending' ), array( 'Ace_Hub_Orders', 'backfill_refunds' ), array( 'Ace_Hub_Orders', 'backfill_prices' ), array( 'Ace_Hub_Orders', 'sync_status' ), array( __CLASS__, 'stock' ) ) as $job ) {
			try {
				call_user_func( $job );
			} catch ( Throwable $e ) {
				unset( $e ); // one failing job must not stop the others
			}
		}
		if ( get_option( Ace_Hub_Publisher::AUTO ) ) {
			try {
				Ace_Hub_Publisher::run();
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}
		update_option( self::LAST, time(), false );
	}

	/** Sets the shop stock of every 2ACE product to what its seller's 2ACE stock can sell now. @return int number of products changed */
	public static function stock(): int {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}
		$changed = 0;
		foreach ( Ace_Hub_Vault::keys() as $seller => $key ) {
			$changed += self::stock_of( (string) $seller, $key );
		}
		return $changed;
	}

	private static function stock_of( string $seller, string $key ): int {
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'meta_key' => '_ace_hub_conn', 'meta_value' => $seller, 'numberposts' => 500, 'fields' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		$map = array();
		foreach ( $ids as $id ) {
			$map[ (string) get_post_meta( $id, '_ace_hub_sku', true ) ] = (int) $id;
		}
		unset( $map[''] );
		$changed = 0;
		foreach ( array_chunk( array_keys( $map ), 50 ) as $skus ) {
			$res = Ace_Hub_Client::stock_many( $key, $skus );
			if ( is_wp_error( $res ) || 200 !== $res[0] ) {
				continue;
			}
			foreach ( (array) ( $res[1]['items'] ?? array() ) as $it ) {
				$p = isset( $map[ $it['sku'] ?? '' ] ) ? wc_get_product( $map[ $it['sku'] ] ) : null;
				if ( ! $p ) {
					continue;
				}
				$n = max( 0, (int) ( $it['sellable'] ?? 0 ) );
				if ( ! $p->get_manage_stock() || (int) $p->get_stock_quantity() !== $n ) {
					$p->set_manage_stock( true );
					$p->set_backorders( 'no' ); // never sell what the warehouse does not have
					$p->set_stock_quantity( $n );
					Ace_Hub_Events::$busy = true;
					$p->save();
					Ace_Hub_Events::$busy = false;
					++$changed;
				}
			}
		}
		return $changed;
	}
}

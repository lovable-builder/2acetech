<?php
defined( 'ABSPATH' ) || exit;

/**
 * The AIN (2ACE Item Number, contract v1.5): 2ACE's own code for a product ("2A-" and 6 digits), printed on every unit, unique across
 * all sellers, never changing. The 2ACE warehouse moves stock only by this code. In the shop it is kept in product meta _ace_ain,
 * products are found by it, and it travels on every order, refund and return line. It is NEVER written into the WooCommerce SKU:
 * the SKU stays the seller's own code.
 */
class Ace_Hub_Ain {
	const META    = '_ace_ain';
	const REFRESH = 'ace_hub_ain_refresh';

	public static function valid( string $s ): bool {
		return (bool) preg_match( '/^2A-[0-9]{6}$/', $s );
	}

	public static function of_product( $post_id ): string {
		return $post_id ? (string) get_post_meta( $post_id, self::META, true ) : '';
	}

	/** The shop product of this seller with this AIN (0 when none). */
	public static function product_id( string $seller, string $ain ): int {
		if ( '' === $seller || ! self::valid( $ain ) ) {
			return 0;
		}
		$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids', 'meta_query' => array( array( 'key' => self::META, 'value' => $ain ), array( 'key' => '_ace_hub_conn', 'value' => $seller ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		return $ids ? (int) $ids[0] : 0;
	}

	/** What a line sent to 2ACE says about its product: the AIN when the shop knows it, otherwise the SKU (older products). */
	public static function line( string $sku, string $ain ): array {
		return self::valid( $ain ) ? array( 'ain' => $ain ) : array( 'sku' => $sku );
	}

	/** Sets the WooCommerce SKU to the seller's SKU. An AIN never goes there: one already there is removed. */
	public static function set_sku( WC_Product $p, string $seller_sku ): void {
		$target = self::valid( strtoupper( $seller_sku ) ) ? '' : $seller_sku;
		if ( '' === $target && ! self::valid( strtoupper( (string) $p->get_sku() ) ) ) {
			return; // no usable seller SKU: keep what the shop has, unless it is an AIN
		}
		if ( (string) $p->get_sku() === $target ) {
			return;
		}
		try {
			$p->set_sku( $target );
		} catch ( Exception $e ) {
			unset( $e ); // the SKU is taken by another shop product: keep the old one, the AIN still links the product
		}
	}

	/** Links a shop product to its 2ACE product. */
	public static function remember( int $post_id, string $ain, string $sku ): void {
		if ( self::valid( $ain ) ) {
			update_post_meta( $post_id, self::META, $ain );
		}
		if ( '' !== $sku ) {
			update_post_meta( $post_id, '_ace_hub_sku', $sku );
		}
	}

	public static function hooks(): void {
		// The AIN on the product edit screen (Inventory tab), read-only.
		add_action( 'woocommerce_product_options_sku', array( __CLASS__, 'product_field' ) );
		// On each order line in wp-admin. Kept with the order item (hidden meta), so it stays even if the product changes later.
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'stamp_item' ), 10, 4 );
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'item_display' ), 10, 3 );
	}

	public static function product_field(): void {
		global $post;
		$ain = self::of_product( $post ? $post->ID : 0 );
		if ( '' === $ain ) {
			return;
		}
		echo '<p class="form-field"><label>AIN (2ACE)</label><code>' . esc_html( $ain ) . '</code> <span class="description">Kod 2ACE z etykiety na każdej sztuce. Nie zmienia się i nie jest SKU.</span></p>';
	}

	public static function stamp_item( $item, $cart_key = '', $values = array(), $order = null ): void {
		unset( $cart_key, $values, $order );
		if ( $item instanceof WC_Order_Item_Product ) {
			$ain = self::of_product( $item->get_product_id() );
			if ( '' !== $ain ) {
				$item->add_meta_data( self::META, $ain, true );
			}
		}
	}

	/** The AIN of an order line: the one stamped on it, else the product's. */
	public static function of_item( $item ): string {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return '';
		}
		$ain = (string) $item->get_meta( self::META );
		return '' !== $ain ? $ain : self::of_product( $item->get_product_id() );
	}

	public static function item_display( $item_id, $item, $product = null ): void {
		unset( $item_id, $product );
		$ain = self::of_item( $item );
		if ( '' !== $ain ) {
			echo '<div class="ace-ain" style="margin-top:4px;color:#555">AIN: <code>' . esc_html( $ain ) . '</code></div>';
		}
	}

	/**
	 * Hourly (and right after an update): links every 2ACE product in the shop to its AIN, follows a SKU the seller changed in 2ACE,
	 * and takes any AIN out of the WooCommerce SKU. Runs again in 5 minutes if 2ACE could not be asked.
	 */
	public static function refresh( bool $force = false ): int {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}
		$stamp = get_option( self::REFRESH );
		if ( ! $force && is_array( $stamp ) && ACE_HUB_VERSION === ( $stamp['v'] ?? '' ) && time() - (int) ( $stamp['t'] ?? 0 ) < HOUR_IN_SECONDS ) {
			return 0;
		}
		$changed = 0;
		$ok      = true;
		foreach ( Ace_Hub_Vault::keys() as $seller => $key ) {
			$res = Ace_Hub_Client::products( $key );
			if ( is_wp_error( $res ) || 200 !== $res[0] ) {
				$ok = false;
				continue;
			}
			$by_ain = array();
			$by_sku = array();
			foreach ( (array) ( $res[1]['items'] ?? array() ) as $it ) {
				$ain = strtoupper( (string) ( $it['ain'] ?? $it['internal_code'] ?? '' ) );
				if ( self::valid( $ain ) ) {
					$by_ain[ $ain ]                       = (string) ( $it['sku'] ?? '' );
					$by_sku[ (string) ( $it['sku'] ?? '' ) ] = $ain;
				}
			}
			$ids = get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => '_ace_hub_conn', 'meta_value' => (string) $seller, 'numberposts' => -1, 'fields' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			foreach ( $ids as $pid ) {
				$ain = self::of_product( $pid );
				$sku = (string) get_post_meta( $pid, '_ace_hub_sku', true );
				if ( '' === $ain && isset( $by_sku[ $sku ] ) ) {
					$ain = $by_sku[ $sku ];
				}
				if ( '' === $ain && isset( $by_ain[ strtoupper( $sku ) ] ) ) {
					$ain = strtoupper( $sku ); // made before 0.9.0, when the 2ACE SKU could be the AIN
				}
				if ( '' === $ain || ! isset( $by_ain[ $ain ] ) ) {
					continue; // not (or no longer) a product of this seller in 2ACE: leave it alone
				}
				$p = wc_get_product( $pid );
				if ( ! $p ) {
					continue;
				}
				$before = array( self::of_product( $pid ), $sku, (string) $p->get_sku() );
				self::remember( (int) $pid, $ain, $by_ain[ $ain ] );
				self::set_sku( $p, $by_ain[ $ain ] );
				if ( $before[2] !== (string) $p->get_sku() ) {
					Ace_Hub_Events::$busy = true;
					try {
						$p->save();
					} finally {
						Ace_Hub_Events::$busy = false;
					}
				}
				if ( array( $ain, $by_ain[ $ain ], (string) $p->get_sku() ) !== $before ) {
					++$changed;
				}
			}
		}
		if ( $ok ) {
			update_option( self::REFRESH, array( 'v' => ACE_HUB_VERSION, 't' => time() ), false );
		}
		return $changed;
	}
}

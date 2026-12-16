<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shop orders <-> 2ACE warehouse, for every connected seller.
 * Only the lines of products that came from a 2ACE listing (meta _ace_hub_sku) go to 2ACE, named by their AIN (meta _ace_ain) when known, each to the seller it belongs to
 * (meta _ace_hub_conn). An order with products of two sellers becomes two warehouse orders, one per seller, each followed
 * on its own. An order without 2ACE products is never touched. Money never moves through 2ACE: besides the delivery address,
 * phone and what to pick, each line carries what the buyer paid for it and each shop refund is reported, so the seller's
 * statement in 2ACE shows sales and refunds (reporting only, decision D22). Never auto-refunds: a cancelled or refused order
 * is reported to the shop admin, who decides.
 *
 * The order keeps one "part" per seller in the meta _ace_parts:
 *   seller id => { ref, status, open, hold, pending, error, tracking, carrier }
 */
class Ace_Hub_Orders {
	const PROBLEMS = 'ace_hub_problems';
	const MAX_AGE  = DAY_IN_SECONDS;
	const BACKFILL = 'ace_hub_refunds_backfilled';
	const PRICES   = 'ace_hub_prices_backfilled';

	public static function hooks(): void {
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'push' ), 20, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'cancel' ), 20, 1 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'cancel' ), 20, 1 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'refunded' ), 20, 2 );
	}

	/** Money as the API wants it: a string with two decimals and a dot. */
	private static function amount( float $v ): string {
		return number_format( round( abs( $v ), 2 ), 2, '.', '' );
	}

	/** The price fields of a line: net and VAT as the shop calculated them (discounts included). Empty when the shop is not in PLN. */
	private static function price( WC_Order $o, float $net, float $tax ): array {
		if ( 'PLN' !== $o->get_currency() ) {
			return array();
		}
		$net = round( abs( $net ), 2 );
		$tax = round( abs( $tax ), 2 );
		return array(
			'line_net'    => self::amount( $net ),
			'line_gross'  => self::amount( $net + $tax ),
			'tax_percent' => $net > 0 ? (string) (int) round( $tax / $net * 100 ) : '0', // Polish rates are whole numbers: 23, 8, 5, 0
			'currency'    => 'PLN',
		);
	}

	/** [ seller => [ sku => [ net, tax ] ] ]: what the buyer paid for each 2ACE line. */
	private static function money( WC_Order $order ): array {
		$m = array();
		foreach ( $order->get_items() as $item ) {
			list( $seller, $sku ) = self::owner_of( $item );
			if ( '' === $sku || '' === $seller ) {
				continue;
			}
			$m[ $seller ][ $sku ][0] = ( $m[ $seller ][ $sku ][0] ?? 0 ) + (float) $item->get_total();
			$m[ $seller ][ $sku ][1] = ( $m[ $seller ][ $sku ][1] ?? 0 ) + (float) $item->get_total_tax();
		}
		return $m;
	}

	/** [ seller, sku ] of an order line; [ '', '' ] when the product is not a 2ACE product. */
	private static function owner_of( $item ): array {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return array( '', '' );
		}
		$pid    = $item->get_product_id();
		$sku    = $pid ? (string) get_post_meta( $pid, '_ace_hub_sku', true ) : '';
		$seller = '' !== $sku ? Ace_Hub_Vault::seller_of_product( $pid ) : '';
		if ( '' !== $seller ) {
			self::$ains[ $seller ][ $sku ] = Ace_Hub_Ain::of_item( $item );
		}
		return array( $seller, $sku );
	}

	/** [ seller => [ sku => AIN ] ] of the lines read by owner_of(). */
	private static $ains = array();

	/** How a line names its product for 2ACE (contract v1.5): by AIN when known, else by SKU. */
	private static function product_ref( string $seller, string $sku ): array {
		return Ace_Hub_Ain::line( $sku, (string) ( self::$ains[ $seller ][ $sku ] ?? '' ) );
	}

	/** @return array [ seller => [ sku => qty ] ], all_ours (bool) */
	public static function split( WC_Order $order ): array {
		$by  = array();
		$all = true;
		foreach ( $order->get_items() as $item ) {
			list( $seller, $sku ) = self::owner_of( $item );
			if ( '' === $sku || '' === $seller ) {
				$all = false;
				continue;
			}
			$by[ $seller ][ $sku ] = ( $by[ $seller ][ $sku ] ?? 0 ) + (int) $item->get_quantity();
		}
		return array( $by, $all );
	}

	/** The per-seller parts of an order. An order sent by version 0.6 (one seller) is read as a part of that seller. */
	public static function parts( WC_Order $o ): array {
		$p = $o->get_meta( '_ace_parts' );
		if ( is_array( $p ) ) {
			return $p;
		}
		$ref = (string) $o->get_meta( '_ace_order_ref' );
		if ( '' === $ref ) {
			return array();
		}
		$legacy = (string) get_option( 'ace_hub_legacy_seller', 's1' );
		return array(
			$legacy => array(
				'ref'      => $ref,
				'status'   => (string) $o->get_meta( '_ace_order_status' ),
				'open'     => '0' !== (string) $o->get_meta( '_ace_open' ),
				'hold'     => (bool) $o->get_meta( '_ace_hold' ),
				'tracking' => (string) $o->get_meta( '_ace_tracking' ),
				'carrier'  => (string) $o->get_meta( '_ace_carrier' ),
			),
		);
	}

	private static function save_parts( WC_Order $o, array $parts ): void {
		$o->update_meta_data( '_ace_parts', $parts );
		$open = false;
		foreach ( $parts as $p ) {
			$open = $open || ! empty( $p['open'] ) || ! empty( $p['pending'] );
		}
		$o->update_meta_data( '_ace_open', $open ? '1' : '0' ); // one flag to find orders that still need following
		$refs = array_filter( array_map( function ( $p ) { return (string) ( $p['ref'] ?? '' ); }, $parts ) );
		$o->update_meta_data( '_ace_order_ref', implode( ', ', $refs ) );
		$pending = array_filter( $parts, function ( $p ) { return ! empty( $p['pending'] ); } );
		if ( $pending ) {
			$o->update_meta_data( '_ace_order_pending', '1' );
		} else {
			$o->delete_meta_data( '_ace_order_pending' );
		}
		$tr = array_filter( array_map( function ( $p ) { return (string) ( $p['tracking'] ?? '' ); }, $parts ) );
		if ( $tr ) {
			$o->update_meta_data( '_ace_tracking', implode( ', ', $tr ) );
		}
	}

	private static function name( string $seller ): string {
		$n = (string) ( Ace_Hub_Vault::get( $seller )['org_name'] ?? '' );
		return '' !== $n ? $n : $seller;
	}

	/** The reference this shop gives the warehouse. Each seller is a separate 2ACE customer, so the same number is fine for both. */
	private static function ext( WC_Order $o ): string {
		return 'WC-' . $o->get_order_number();
	}

	private static function ship( WC_Order $o ): array {
		$g = function ( string $f ) use ( $o ) {
			$s = (string) $o->{'get_shipping_' . $f}();
			return '' !== trim( $s ) ? $s : (string) $o->{'get_billing_' . $f}();
		};
		return array(
			'name'    => trim( $g( 'first_name' ) . ' ' . $g( 'last_name' ) ),
			'company' => $g( 'company' ),
			'line1'   => $g( 'address_1' ),
			'line2'   => $g( 'address_2' ),
			'postal'  => $g( 'postcode' ),
			'city'    => $g( 'city' ),
			'country' => $g( 'country' ),
			'phone'   => self::shipping_phone( $o ),
		);
	}

	/** Use the delivery phone when present, matching the address sent to 2ACE. */
	public static function shipping_phone( WC_Order $o ): string {
		$phone = method_exists( $o, 'get_shipping_phone' ) ? (string) $o->get_shipping_phone() : '';
		return '' !== trim( $phone ) ? $phone : (string) $o->get_billing_phone();
	}

	/** Called when an order is paid. Sends each seller's part that is not sent yet. Safe to call again (2ACE ignores a number it already has). */
	public static function push( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->has_status( 'processing' ) ) {
			return;
		}
		list( $by, $all ) = self::split( $order );
		if ( ! $by ) {
			return; // nothing of ours in this order
		}
		$parts = self::parts( $order );
		$ext   = self::ext( $order );
		$money = self::money( $order );
		$touch = false;
		foreach ( $by as $seller => $lines ) {
			$part = $parts[ $seller ] ?? array();
			if ( ! empty( $part['ref'] ) || ! empty( $part['error'] ) ) {
				continue; // already in the warehouse, or refused (the admin retries by hand)
			}
			$key = Ace_Hub_Vault::key( (string) $seller );
			if ( '' === $key ) {
				$part['error'] = 'Sprzedawca nie jest już połączony z 2ACE.';
				self::problem( 'order', $ext, self::name( (string) $seller ) . ': sprzedawca nie jest już połączony z 2ACE. Wyślij tę część zamówienia inaczej albo zwróć pieniądze.', (int) $order->get_id() );
				$parts[ $seller ] = $part;
				$touch            = true;
				continue;
			}
			$out = array();
			foreach ( $lines as $sku => $qty ) {
				$paid  = $money[ $seller ][ $sku ] ?? array( 0, 0 );
				$out[] = self::product_ref( (string) $seller, (string) $sku ) + array( 'qty' => $qty ) + self::price( $order, (float) $paid[0], (float) $paid[1] );
			}
			$who = self::name( (string) $seller );
			$res = Ace_Hub_Client::order_create( $key, $ext, self::ship( $order ), $out );
			$touch = true;
			if ( is_wp_error( $res ) || $res[0] >= 500 || 429 === $res[0] ) {
				// 2ACE unreachable: keep this part waiting and try again every 5 minutes for 24 hours.
				if ( empty( $part['pending'] ) ) {
					$part['pending'] = time();
					$order->add_order_note( '2ACE (' . $who . '): nie udało się jeszcze przekazać zamówienia do magazynu. Ponowimy automatycznie.' );
				} elseif ( time() - (int) $part['pending'] > self::MAX_AGE ) {
					unset( $part['pending'] );
					$part['error'] = '2ACE nie odpowiada od 24 godzin.';
					self::problem( 'order', $ext, $who . ': zamówienie opłacone, ale 2ACE nie odpowiada od 24 godzin. Skontaktuj się z 2ACE.', (int) $order->get_id() );
				}
				$parts[ $seller ] = $part;
				continue;
			}
			unset( $part['pending'] );
			if ( 200 !== $res[0] && 201 !== $res[0] ) {
				$part['error'] = Ace_Hub_Client::message( $res );
				$order->add_order_note( '2ACE (' . $who . ') odrzuciło zamówienie: ' . $part['error'] );
				self::problem( 'order', $ext, $who . ': ' . $part['error'], (int) $order->get_id() );
				$parts[ $seller ] = $part;
				continue;
			}
			$d              = $res[1];
			$part['ref']    = (string) ( $d['ref'] ?? '' );
			$part['status'] = (string) ( $d['status'] ?? 'new' );
			$part['open']   = true;
			$order->add_order_note( sprintf( 'Przekazano do magazynu 2ACE: %s (%s).', $who, $part['ref'] ) );
			if ( 'held' === $part['status'] ) {
				$part['hold'] = true;
				$order->add_order_note( '2ACE (' . $who . '): brakuje towaru na stanie, zamówienie czeka. Nie obiecuj klientowi terminu.' );
				self::problem( 'hold', $ext, $who . ': w magazynie zabrakło towaru dla tego zamówienia (rzadka sytuacja). Anuluj i zwróć pieniądze albo poczekaj na dostawę.', (int) $order->get_id() );
			}
			$parts[ $seller ] = $part;
		}
		if ( $touch ) {
			$order->update_meta_data( '_ace_all_ours', $all ? '1' : '0' );
			self::save_parts( $order, $parts );
			$order->save();
		}
	}

	/** The admin asks to try a refused part again. */
	public static function retry( int $order_id ): bool {
		$o = wc_get_order( $order_id );
		if ( ! $o || ! $o->has_status( 'processing' ) ) {
			return false;
		}
		$parts = self::parts( $o );
		foreach ( $parts as $s => $p ) {
			unset( $parts[ $s ]['error'] );
		}
		self::save_parts( $o, $parts );
		$o->delete_meta_data( '_ace_order_error' );
		$o->save();
		self::push( $order_id );
		$o = wc_get_order( $order_id );
		foreach ( self::parts( $o ) as $p ) {
			if ( empty( $p['ref'] ) ) {
				return false;
			}
		}
		return true;
	}

	/** Orders with a part that could not be sent because 2ACE was unreachable. */
	public static function retry_pending(): void {
		$orders = wc_get_orders( array( 'limit' => 50, 'meta_key' => '_ace_order_pending', 'meta_compare' => 'EXISTS', 'return' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		foreach ( (array) $orders as $id ) {
			self::push( $id );
		}
		$orders = wc_get_orders( array( 'limit' => 50, 'meta_key' => '_ace_refunds_pending', 'meta_compare' => 'EXISTS', 'return' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		foreach ( (array) $orders as $id ) {
			$o    = wc_get_order( $id );
			$wait = $o ? $o->get_meta( '_ace_refunds_pending' ) : array();
			foreach ( is_array( $wait ) ? array_keys( $wait ) : array() as $refund_id ) {
				self::refunded( (int) $id, (int) $refund_id );
			}
		}
	}

	/**
	 * Once: report refunds made before this shop could send them (before 0.8.0), for orders of the last 120 days that went to
	 * 2ACE. Safe to repeat: 2ACE knows each refund by its number and skips one it already has. The mark is set first, so a slow
	 * or failing run never repeats; a refund 2ACE could not take waits in _ace_refunds_pending like any other.
	 */
	public static function backfill_refunds(): void {
		if ( get_option( self::BACKFILL ) ) {
			return;
		}
		update_option( self::BACKFILL, time(), false );
		$ids = wc_get_orders( array( 'limit' => 300, 'meta_key' => '_ace_parts', 'meta_compare' => 'EXISTS', 'date_created' => '>' . ( time() - 120 * DAY_IN_SECONDS ), 'return' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		foreach ( (array) $ids as $id ) {
			$refunds = (array) wc_get_orders( array( 'type' => 'shop_order_refund', 'parent' => (int) $id, 'limit' => -1, 'return' => 'ids' ) );
			sort( $refunds ); // oldest first, as they happened
			foreach ( $refunds as $refund_id ) {
				self::refunded( (int) $id, (int) $refund_id );
			}
		}
	}

	/**
	 * Once: send the sale prices of orders that went to 2ACE before this shop shared prices (before 0.8.0), last 120 days, so the
	 * seller's statement shows what they sold for. 2ACE fills only lines without a price and never changes one, so a repeat is
	 * harmless; the run is marked done only when 2ACE answered every call, otherwise it tries again in 5 minutes.
	 */
	public static function backfill_prices(): void {
		if ( get_option( self::PRICES ) ) {
			return;
		}
		$done = true;
		$ids  = wc_get_orders( array( 'limit' => 300, 'meta_key' => '_ace_parts', 'meta_compare' => 'EXISTS', 'date_created' => '>' . ( time() - 120 * DAY_IN_SECONDS ), 'return' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		foreach ( (array) $ids as $id ) {
			$o = wc_get_order( $id );
			if ( ! $o || 'PLN' !== $o->get_currency() ) {
				continue;
			}
			$parts     = self::parts( $o );
			list( $by ) = self::split( $o );
			$m         = self::money( $o );
			foreach ( $by as $seller => $skus ) {
				$key = empty( $parts[ $seller ]['ref'] ) ? '' : Ace_Hub_Vault::key( (string) $seller );
				if ( '' === $key ) {
					continue; // never reached the warehouse, or the seller is no longer connected
				}
				$lines = array();
				foreach ( $skus as $sku => $qty ) {
					$lines[] = self::product_ref( (string) $seller, (string) $sku ) + array( 'qty' => (int) $qty ) + self::price( $o, (float) ( $m[ $seller ][ $sku ][0] ?? 0 ), (float) ( $m[ $seller ][ $sku ][1] ?? 0 ) );
				}
				$res = Ace_Hub_Client::order_prices( $key, self::ext( $o ), array( 'currency' => 'PLN', 'lines' => $lines ) );
				if ( is_wp_error( $res ) || $res[0] >= 500 || 429 === $res[0] ) {
					$done = false; // 2ACE unreachable: the whole run is tried again in 5 minutes
				}
			}
		}
		if ( $done ) {
			update_option( self::PRICES, time(), false );
		}
	}

	private static function is_last_refund( WC_Order $order, WC_Order_Refund $refund ): bool {
		// Read from the database: the order's cached refund list can miss the refund that is happening right now.
		$ids = wc_get_orders( array( 'type' => 'shop_order_refund', 'parent' => $order->get_id(), 'limit' => -1, 'return' => 'ids' ) );
		return max( array_merge( array( (int) $refund->get_id() ), array_map( 'intval', (array) $ids ) ) ) === (int) $refund->get_id();
	}

	/** [ item id => [ qty, net, tax ] ] refunded for each line by the order's refunds, leaving one refund out. */
	private static function refunded_before( WC_Order $order, int $except ): array {
		$r = array();
		foreach ( $order->get_refunds() as $refund ) {
			if ( (int) $refund->get_id() === $except ) {
				continue;
			}
			foreach ( $refund->get_items() as $ri ) {
				$id       = (int) $ri->get_meta( '_refunded_item_id' );
				$r[ $id ] = array(
					( $r[ $id ][0] ?? 0 ) + abs( (int) $ri->get_quantity() ),
					( $r[ $id ][1] ?? 0 ) + abs( (float) $ri->get_total() ),
					( $r[ $id ][2] ?? 0 ) + abs( (float) $ri->get_total_tax() ),
				);
			}
		}
		return $r;
	}

	/**
	 * The shop refunded money: report it to 2ACE, seller by seller, for that seller's lines only. Reporting only: 2ACE does not
	 * move money. A refund with products chosen sends those lines. A refund without products counts only when it refunds the
	 * whole order (then every 2ACE line not refunded yet goes); otherwise the admin gets a note, because there is no way to
	 * know which products it was for. Safe to repeat: 2ACE knows each refund by its number (RF-{refund id}).
	 */
	public static function refunded( $order_id, $refund_id ): void {
		$order  = wc_get_order( $order_id );
		$refund = $refund_id ? wc_get_order( $refund_id ) : null;
		if ( ! $order || ! $refund instanceof WC_Order_Refund || 'PLN' !== $order->get_currency() ) {
			return;
		}
		$parts = self::parts( $order );
		if ( ! $parts ) {
			return; // never sent to 2ACE: nothing to report
		}
		$lines = array(); // seller => [ sku => [ qty, net, tax ] ]
		$add   = function ( $item, int $qty, float $net, float $tax ) use ( &$lines ) {
			list( $seller, $sku ) = self::owner_of( $item );
			if ( '' === $sku || '' === $seller || ( $net <= 0 && $tax <= 0 && $qty <= 0 ) ) {
				return;
			}
			$c                        = $lines[ $seller ][ $sku ] ?? array( 0, 0, 0 );
			$lines[ $seller ][ $sku ] = array( $c[0] + $qty, $c[1] + $net, $c[2] + $tax );
		};
		$items = $refund->get_items();
		if ( $items ) {
			foreach ( $items as $ri ) {
				$orig = $order->get_item( (int) $ri->get_meta( '_refunded_item_id' ) );
				if ( $orig ) {
					$add( $orig, abs( (int) $ri->get_quantity() ), abs( (float) $ri->get_total() ), abs( (float) $ri->get_total_tax() ) );
				}
			}
		} elseif ( $order->get_remaining_refund_amount() <= 0 && self::is_last_refund( $order, $refund ) ) { // only the newest refund can be the one that refunded the whole order (matters when refunds are reported late)
			$before = self::refunded_before( $order, (int) $refund->get_id() );
			foreach ( $order->get_items() as $id => $item ) {
				$b = $before[ (int) $id ] ?? array( 0, 0, 0 );
				$add( $item, max( 0, (int) $item->get_quantity() - $b[0] ), max( 0, (float) $item->get_total() - $b[1] ), max( 0, (float) $item->get_total_tax() - $b[2] ) );
			}
		} else {
			foreach ( $parts as $p ) {
				if ( ! empty( $p['ref'] ) ) {
					$order->add_order_note( '2ACE: zwrot ' . wc_price( abs( (float) $refund->get_amount() ) ) . ' bez wskazania produktów nie trafi do zestawienia sprzedawcy w 2ACE. Aby był liczony, przy zwrocie wpisz ilości lub kwoty przy produktach.' );
					return;
				}
			}
			return;
		}
		$ext     = 'RF-' . $refund->get_id();
		$pending = $order->get_meta( '_ace_refunds_pending' );
		$pending = is_array( $pending ) ? $pending : array(); // refund id => [ seller => first try ]
		$left    = array();
		foreach ( $lines as $seller => $skus ) {
			if ( empty( $parts[ $seller ]['ref'] ) ) {
				continue; // this seller's part never reached the warehouse
			}
			$key = Ace_Hub_Vault::key( (string) $seller );
			$who = self::name( (string) $seller );
			if ( '' === $key ) {
				$order->add_order_note( '2ACE (' . $who . '): sprzedawca nie jest już połączony, zwrot nie trafi do jego zestawienia.' );
				continue;
			}
			$body = array( 'external_ref' => $ext, 'order_external_ref' => self::ext( $order ), 'refunded_at' => $refund->get_date_created() ? $refund->get_date_created()->format( DATE_ATOM ) : null, 'currency' => 'PLN', 'lines' => array() );
			foreach ( $skus as $sku => $v ) {
				$body['lines'][] = self::product_ref( (string) $seller, (string) $sku ) + array( 'qty' => (int) $v[0] ) + self::price( $order, (float) $v[1], (float) $v[2] );
			}
			$res = Ace_Hub_Client::refund_create( $key, $body );
			if ( is_wp_error( $res ) || $res[0] >= 500 || 429 === $res[0] || 404 === $res[0] ) { // 404: a 2ACE server not updated yet, or the order not there yet
				$first = (int) ( $pending[ $refund_id ][ $seller ] ?? 0 );
				if ( $first && time() - $first > self::MAX_AGE ) {
					self::problem( 'refund', self::ext( $order ), $who . ': 2ACE nie przyjmuje zwrotu ' . $ext . ' od 24 godzin. Zwrot nie trafi do zestawienia sprzedawcy; daj znać 2ACE.', (int) $order->get_id() );
					continue;
				}
				$left[ $seller ] = $first ? $first : time(); // try again every 5 minutes for 24 hours
				continue;
			}
			if ( 200 === $res[0] || 201 === $res[0] ) {
				if ( empty( $res[1]['duplicate'] ) ) {
					$order->add_order_note( sprintf( '2ACE (%s): zwrot %s zapisany w zestawieniu sprzedawcy.', $who, $ext ) );
				}
				continue;
			}
			$msg = Ace_Hub_Client::message( $res );
			$order->add_order_note( '2ACE (' . $who . ') nie przyjęło zwrotu ' . $ext . ': ' . $msg );
			self::problem( 'refund', self::ext( $order ), $who . ': zwrot ' . $ext . ' nie trafił do 2ACE: ' . $msg, (int) $order->get_id() );
		}
		if ( $left ) {
			$pending[ $refund_id ] = $left;
		} else {
			unset( $pending[ $refund_id ] );
		}
		if ( $pending ) {
			$order->update_meta_data( '_ace_refunds_pending', $pending );
		} else {
			$order->delete_meta_data( '_ace_refunds_pending' );
		}
		$order->save();
	}

	/** The shop order was cancelled or refunded: tell 2ACE, seller by seller, if the goods have not been picked yet. */
	public static function cancel( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$parts = self::parts( $order );
		$ext   = self::ext( $order );
		$touch = false;
		foreach ( $parts as $seller => $p ) {
			unset( $parts[ $seller ]['pending'] ); // a part not sent yet is simply not sent
			if ( empty( $p['ref'] ) || empty( $p['open'] ) ) {
				$touch = $touch || ! empty( $p['pending'] );
				continue;
			}
			$touch = true;
			$who   = self::name( (string) $seller );
			$key   = Ace_Hub_Vault::key( (string) $seller );
			$res   = '' === $key ? new WP_Error( 'gone', 'gone' ) : Ace_Hub_Client::order_cancel( $key, $ext );
			if ( ! is_wp_error( $res ) && 200 === $res[0] ) {
				$parts[ $seller ]['open']   = false;
				$parts[ $seller ]['status'] = 'cancelled';
				$order->add_order_note( '2ACE (' . $who . '): zamówienie anulowane w magazynie, towar wrócił na stan.' );
				continue;
			}
			$msg = is_wp_error( $res ) ? 'Nie udało się połączyć z 2ACE. Anuluj zamówienie także w magazynie przez 2ACE.' : Ace_Hub_Client::message( $res );
			if ( ! is_wp_error( $res ) && 'order_not_cancellable' === ( $res[1]['error']['code'] ?? '' ) ) {
				$msg = 'Magazyn już przygotowuje albo wysłał to zamówienie. Skontaktuj się z 2ACE, jeśli towar ma wrócić.';
			}
			$order->add_order_note( '2ACE (' . $who . '): ' . $msg );
			self::problem( 'cancel', $ext, $who . ': ' . $msg, (int) $order->get_id() );
		}
		if ( $touch ) {
			self::save_parts( $order, $parts );
			$order->save();
		}
	}

	/** Pulls status and tracking for open orders (every 5 minutes), one call per seller. */
	public static function sync_status(): void {
		$orders = wc_get_orders( array( 'limit' => 200, 'meta_key' => '_ace_open', 'meta_value' => '1' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		if ( ! $orders ) {
			return;
		}
		$want = array(); // seller => [ ext => order ]
		foreach ( $orders as $o ) {
			foreach ( self::parts( $o ) as $seller => $p ) {
				if ( ! empty( $p['ref'] ) && ! empty( $p['open'] ) ) {
					$want[ $seller ][ self::ext( $o ) ] = $o;
				}
			}
		}
		foreach ( $want as $seller => $map ) {
			$key = Ace_Hub_Vault::key( (string) $seller );
			if ( '' === $key ) {
				continue;
			}
			$res = Ace_Hub_Client::orders( $key, array_keys( $map ) );
			if ( is_wp_error( $res ) || 200 !== $res[0] ) {
				continue;
			}
			foreach ( (array) ( $res[1]['items'] ?? array() ) as $it ) {
				$o = $map[ $it['external_ref'] ?? '' ] ?? null;
				if ( $o ) {
					self::apply( wc_get_order( $o->get_id() ), (string) $seller, (array) $it );
				}
			}
		}
	}

	private static function apply( WC_Order $o, string $seller, array $it ): void {
		$parts = self::parts( $o );
		$p     = $parts[ $seller ] ?? array();
		$st    = (string) ( $it['status'] ?? '' );
		if ( '' === $st || $st === (string) ( $p['status'] ?? '' ) ) {
			return;
		}
		$p['status'] = $st;
		$ext         = self::ext( $o );
		$who         = self::name( $seller );
		if ( 'held' === $st && empty( $p['hold'] ) ) {
			$p['hold'] = true;
			self::problem( 'hold', $ext, $who . ': w magazynie zabrakło towaru dla tego zamówienia. Anuluj i zwróć pieniądze albo poczekaj na dostawę.', (int) $o->get_id() );
		} elseif ( in_array( $st, array( 'new', 'allocated' ), true ) && ! empty( $p['hold'] ) ) {
			$p['hold'] = false;
			$o->add_order_note( '2ACE (' . $who . '): towar jest już dostępny, zamówienie wróciło do realizacji.' );
		}
		if ( in_array( $st, array( 'picking', 'packed' ), true ) ) {
			$o->add_order_note( 'Magazyn 2ACE przygotowuje zamówienie do wysyłki (' . $who . ').' );
		}
		if ( 'cancelled' === $st ) {
			$p['open'] = false;
			$o->add_order_note( '2ACE (' . $who . ') anulowało zamówienie w magazynie. Zwrot pieniędzy to decyzja sklepu: nic nie zwrócono automatycznie.' );
			self::problem( 'cancel', $ext, $who . ': 2ACE anulowało to zamówienie w magazynie. Sprawdź i zdecyduj o zwrocie.', (int) $o->get_id() );
		}
		if ( 'shipped' === $st ) {
			$sh            = (array) ( $it['shipment'] ?? array() );
			$tr            = implode( ', ', array_map( 'sanitize_text_field', (array) ( $sh['tracking_numbers'] ?? array() ) ) );
			$p['open']     = false;
			$p['tracking'] = $tr;
			$p['carrier']  = sanitize_text_field( (string) ( $sh['carrier'] ?? '' ) );
			$o->add_order_note( sprintf( 'Wysłane z magazynu 2ACE (%s). Przewoźnik: %s. Numer przesyłki: %s.', $who, (string) ( $sh['carrier'] ?? '-' ), '' !== $tr ? $tr : '-' ) );
		}
		$parts[ $seller ] = $p;
		self::save_parts( $o, $parts );
		$o->save();
		// The whole order is done when every product in it is a 2ACE product and every seller's part has shipped.
		if ( 'shipped' === $st && '1' === (string) $o->get_meta( '_ace_all_ours' ) && $o->has_status( 'processing' ) ) {
			foreach ( $parts as $x ) {
				if ( 'shipped' !== ( $x['status'] ?? '' ) ) {
					return;
				}
			}
			$o->update_status( 'completed', 'Zamówienie wysłane z magazynu 2ACE.' ); // customer gets the shop's normal "completed" e-mail
		}
	}

	/** A list of things the shop admin must look at (shown on the 2ACE Fulfilment page) plus an e-mail. */
	public static function problem( string $kind, string $ref, string $msg, int $order_id = 0 ): void {
		$p   = get_option( self::PROBLEMS, array() );
		$p   = is_array( $p ) ? $p : array();
		$p[] = array( 'at' => time(), 'kind' => $kind, 'ref' => $ref, 'msg' => $msg, 'order' => $order_id );
		update_option( self::PROBLEMS, array_slice( $p, -50 ), false );
		wp_mail( get_option( 'admin_email' ), '[2ACE] Zamówienie ' . $ref . ': wymaga uwagi', $msg . "\n\n" . admin_url( 'admin.php?page=ace-hub' ) );
	}

	public static function problems(): array {
		$p = get_option( self::PROBLEMS, array() );
		return is_array( $p ) ? array_reverse( $p ) : array();
	}
}

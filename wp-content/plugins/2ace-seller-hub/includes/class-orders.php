<?php
defined( 'ABSPATH' ) || exit;

/**
 * Shop orders <-> 2ACE warehouse. Only the lines of products that came from a 2ACE listing (meta _ace_hub_sku) go to 2ACE;
 * an order without such a line is never touched. Money never travels: only the delivery address, phone and what to pick.
 * Never auto-refunds: a cancelled or refused order is reported to the shop admin, who decides.
 */
class Ace_Hub_Orders {
	const PROBLEMS = 'ace_hub_problems';
	const MAX_AGE  = DAY_IN_SECONDS;

	public static function hooks(): void {
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'push' ), 20, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'cancel' ), 20, 1 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'cancel' ), 20, 1 );
	}

	/** The 2ACE SKU of an order line ('' when the product is not a 2ACE product). */
	private static function sku_of( $item ): string {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return '';
		}
		$pid = $item->get_product_id();
		return $pid ? (string) get_post_meta( $pid, '_ace_hub_sku', true ) : '';
	}

	/** @return array [ lines (sku => qty), all_ours (bool) ] */
	private static function lines( WC_Order $order ): array {
		$lines = array();
		$all   = true;
		foreach ( $order->get_items() as $item ) {
			$sku = self::sku_of( $item );
			if ( '' === $sku ) {
				$all = false;
				continue;
			}
			$lines[ $sku ] = ( $lines[ $sku ] ?? 0 ) + (int) $item->get_quantity();
		}
		return array( $lines, $all );
	}

	private static function ship( WC_Order $o ): array {
		$g = function ( string $f ) use ( $o ) {
			$s = (string) $o->{'get_shipping_' . $f}();
			return '' !== trim( $s ) ? $s : (string) $o->{'get_billing_' . $f}();
		};
		$phone = method_exists( $o, 'get_shipping_phone' ) ? (string) $o->get_shipping_phone() : '';
		return array(
			'name'    => trim( $g( 'first_name' ) . ' ' . $g( 'last_name' ) ),
			'company' => $g( 'company' ),
			'line1'   => $g( 'address_1' ),
			'line2'   => $g( 'address_2' ),
			'postal'  => $g( 'postcode' ),
			'city'    => $g( 'city' ),
			'country' => $g( 'country' ),
			'phone'   => '' !== trim( $phone ) ? $phone : (string) $o->get_billing_phone(),
		);
	}

	/** Called when an order is paid. Safe to call again (2ACE ignores a number it already has). */
	public static function push( $order_id ): void {
		$order = wc_get_order( $order_id );
		$key   = Ace_Hub_Vault::key();
		if ( ! $order || '' === $key || $order->get_meta( '_ace_order_ref' ) ) {
			return;
		}
		list( $lines, $all ) = self::lines( $order );
		if ( ! $lines ) {
			return; // nothing of ours in this order
		}
		$ext = 'WC-' . $order->get_order_number();
		$out = array();
		foreach ( $lines as $sku => $qty ) {
			$out[] = array( 'sku' => (string) $sku, 'qty' => $qty );
		}
		$res = Ace_Hub_Client::order_create( $key, $ext, self::ship( $order ), $out );
		if ( is_wp_error( $res ) || $res[0] >= 500 || 429 === $res[0] ) {
			// 2ACE unreachable: keep the order waiting and try again every 5 minutes for 24 hours.
			if ( ! $order->get_meta( '_ace_order_pending' ) ) {
				$order->update_meta_data( '_ace_order_pending', (string) time() );
				$order->add_order_note( '2ACE: nie udało się jeszcze przekazać zamówienia do magazynu. Ponowimy automatycznie.' );
				$order->save();
			} elseif ( time() - (int) $order->get_meta( '_ace_order_pending' ) > self::MAX_AGE ) {
				$order->delete_meta_data( '_ace_order_pending' );
				$order->save();
				self::problem( 'order', $ext, 'Zamówienie opłacone, ale 2ACE nie odpowiada od 24 godzin. Skontaktuj się z 2ACE.', (int) $order->get_id() );
			}
			return;
		}
		if ( 200 !== $res[0] && 201 !== $res[0] ) {
			$order->delete_meta_data( '_ace_order_pending' );
			$order->update_meta_data( '_ace_order_error', Ace_Hub_Client::message( $res ) );
			$order->add_order_note( '2ACE odrzuciło zamówienie: ' . Ace_Hub_Client::message( $res ) );
			$order->save();
			self::problem( 'order', $ext, Ace_Hub_Client::message( $res ), (int) $order->get_id() );
			return;
		}
		$d = $res[1];
		$order->delete_meta_data( '_ace_order_pending' );
		$order->delete_meta_data( '_ace_order_error' );
		$order->update_meta_data( '_ace_order_ref', (string) ( $d['ref'] ?? '' ) );
		$order->update_meta_data( '_ace_order_status', (string) ( $d['status'] ?? 'new' ) );
		$order->update_meta_data( '_ace_all_ours', $all ? '1' : '0' );
		$order->update_meta_data( '_ace_open', '1' );
		$order->add_order_note( sprintf( 'Przekazano do magazynu 2ACE (%s).', (string) ( $d['ref'] ?? '' ) ) );
		if ( 'held' === ( $d['status'] ?? '' ) ) {
			$order->update_meta_data( '_ace_hold', '1' );
			$order->add_order_note( '2ACE: brakuje towaru na stanie, zamówienie czeka. Nie obiecuj klientowi terminu.' );
			self::problem( 'hold', $ext, 'W magazynie zabrakło towaru dla tego zamówienia (rzadka sytuacja). Anuluj i zwróć pieniądze albo poczekaj na dostawę.', (int) $order->get_id() );
		}
		$order->save();
	}

	/** Orders that could not be sent because 2ACE was unreachable. */
	public static function retry_pending(): void {
		$orders = wc_get_orders( array( 'limit' => 50, 'meta_key' => '_ace_order_pending', 'meta_compare' => 'EXISTS', 'return' => 'ids' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		foreach ( (array) $orders as $id ) {
			self::push( $id );
		}
	}

	/** The shop order was cancelled or refunded: tell 2ACE if the goods have not been picked yet. */
	public static function cancel( $order_id ): void {
		$order = wc_get_order( $order_id );
		$key   = Ace_Hub_Vault::key();
		if ( ! $order || '' === $key || ! $order->get_meta( '_ace_order_ref' ) || '0' === (string) $order->get_meta( '_ace_open' ) ) {
			return;
		}
		$ext = 'WC-' . $order->get_order_number();
		$res = Ace_Hub_Client::order_cancel( $key, $ext );
		if ( ! is_wp_error( $res ) && 200 === $res[0] ) {
			$order->update_meta_data( '_ace_open', '0' );
			$order->update_meta_data( '_ace_order_status', 'cancelled' );
			$order->add_order_note( '2ACE: zamówienie anulowane w magazynie, towar wrócił na stan.' );
			$order->save();
			return;
		}
		$msg = is_wp_error( $res ) ? 'Nie udało się połączyć z 2ACE. Anuluj zamówienie także w magazynie przez 2ACE.' : Ace_Hub_Client::message( $res );
		if ( ! is_wp_error( $res ) && 'order_not_cancellable' === ( $res[1]['error']['code'] ?? '' ) ) {
			$msg = 'Magazyn już przygotowuje albo wysłał to zamówienie. Skontaktuj się z 2ACE, jeśli towar ma wrócić.';
		}
		$order->add_order_note( '2ACE: ' . $msg );
		$order->save();
		self::problem( 'cancel', $ext, $msg, (int) $order->get_id() );
	}

	/** Pulls status and tracking for open orders (every 5 minutes). */
	public static function sync_status(): void {
		$key = Ace_Hub_Vault::key();
		if ( '' === $key ) {
			return;
		}
		$orders = wc_get_orders( array( 'limit' => 100, 'meta_key' => '_ace_open', 'meta_value' => '1' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		if ( ! $orders ) {
			return;
		}
		$map = array();
		foreach ( $orders as $o ) {
			$map[ 'WC-' . $o->get_order_number() ] = $o;
		}
		$res = Ace_Hub_Client::orders( $key, array_keys( $map ) );
		if ( is_wp_error( $res ) || 200 !== $res[0] ) {
			return;
		}
		foreach ( (array) ( $res[1]['items'] ?? array() ) as $it ) {
			$o = $map[ $it['external_ref'] ?? '' ] ?? null;
			if ( $o ) {
				self::apply( $o, (array) $it );
			}
		}
	}

	private static function apply( WC_Order $o, array $it ): void {
		$st  = (string) ( $it['status'] ?? '' );
		$old = (string) $o->get_meta( '_ace_order_status' );
		if ( $st === $old ) {
			return;
		}
		$o->update_meta_data( '_ace_order_status', $st );
		$ext = 'WC-' . $o->get_order_number();
		if ( 'held' === $st && ! $o->get_meta( '_ace_hold' ) ) {
			$o->update_meta_data( '_ace_hold', '1' );
			self::problem( 'hold', $ext, 'W magazynie zabrakło towaru dla tego zamówienia. Anuluj i zwróć pieniądze albo poczekaj na dostawę.', (int) $o->get_id() );
		} elseif ( in_array( $st, array( 'new', 'allocated' ), true ) && $o->get_meta( '_ace_hold' ) ) {
			$o->delete_meta_data( '_ace_hold' );
			$o->add_order_note( '2ACE: towar jest już dostępny, zamówienie wróciło do realizacji.' );
		}
		if ( in_array( $st, array( 'picking', 'packed' ), true ) ) {
			$o->add_order_note( 'Magazyn 2ACE przygotowuje zamówienie do wysyłki.' );
		}
		if ( 'cancelled' === $st ) {
			$o->update_meta_data( '_ace_open', '0' );
			$o->update_meta_data( '_ace_cancelled', '1' );
			$o->add_order_note( '2ACE anulowało zamówienie w magazynie. Zwrot pieniędzy to decyzja sklepu: nic nie zwrócono automatycznie.' );
			self::problem( 'cancel', $ext, '2ACE anulowało to zamówienie w magazynie. Sprawdź i zdecyduj o zwrocie.', (int) $o->get_id() );
		}
		if ( 'shipped' === $st ) {
			$sh = (array) ( $it['shipment'] ?? array() );
			$tr = implode( ', ', array_map( 'sanitize_text_field', (array) ( $sh['tracking_numbers'] ?? array() ) ) );
			$o->update_meta_data( '_ace_open', '0' );
			$o->update_meta_data( '_ace_tracking', $tr );
			$o->update_meta_data( '_ace_carrier', sanitize_text_field( (string) ( $sh['carrier'] ?? '' ) ) );
			$o->add_order_note( sprintf( 'Wysłane z magazynu 2ACE. Przewoźnik: %s. Numer przesyłki: %s.', (string) ( $sh['carrier'] ?? '-' ), '' !== $tr ? $tr : '-' ) );
			$o->save();
			if ( '1' === (string) $o->get_meta( '_ace_all_ours' ) && $o->has_status( 'processing' ) ) {
				$o->update_status( 'completed', 'Zamówienie wysłane z magazynu 2ACE.' ); // customer gets the shop's normal "completed" e-mail
			}
			return;
		}
		$o->save();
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

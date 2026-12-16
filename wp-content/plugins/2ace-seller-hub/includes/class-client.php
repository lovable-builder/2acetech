<?php
defined( 'ABSPATH' ) || exit;

/** Calls the 2ACE Bridge API. Returns [ http_status, decoded_body ] or a WP_Error when the network fails. */
class Ace_Hub_Client {
	private static function request( string $method, string $path, ?array $body = null, string $key = '', string $idempotency_key = '' ) {
		$headers = array( 'Content-Type' => 'application/json', 'X-Bridge-Client' => '2ace-seller-hub/' . ACE_HUB_VERSION );
		if ( '' !== $key ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		}
		if ( '' !== $idempotency_key ) {
			$headers['Idempotency-Key'] = $idempotency_key;
		}
		$args = array( 'method' => $method, 'timeout' => 15, 'headers' => $headers, 'redirection' => 0 );
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( ACE_HUB_API . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		return array( (int) wp_remote_retrieve_response_code( $res ), is_array( $data ) ? $data : array() );
	}

	public static function pair( string $code, string $seller_id, string $label ) {
		return self::request( 'POST', '/pair', array( 'code' => $code, 'external_seller_id' => $seller_id, 'seller_label' => $label ) );
	}

	public static function connection( string $key ) {
		return self::request( 'GET', '/connection', null, $key );
	}

	/** All products of the seller (pages of 200 followed; at most 5000). Same shape as one page: [ status, [ 'items' => ... ] ]. */
	public static function products( string $key ) {
		$items  = array();
		$cursor = '';
		for ( $i = 0; $i < 25; $i++ ) {
			$res = self::request( 'GET', '/products?limit=200' . ( '' !== $cursor ? '&cursor=' . rawurlencode( $cursor ) : '' ), null, $key );
			if ( is_wp_error( $res ) || 200 !== $res[0] ) {
				return $res;
			}
			$items  = array_merge( $items, (array) ( $res[1]['items'] ?? array() ) );
			$cursor = (string) ( $res[1]['next_cursor'] ?? '' );
			if ( '' === $cursor ) {
				break;
			}
		}
		return array( 200, array( 'items' => $items, 'next_cursor' => null ) );
	}

	public static function product( string $key, string $sku ) {
		return self::request( 'GET', '/products/' . rawurlencode( $sku ), null, $key );
	}

	public static function stock( string $key, string $sku = '' ) {
		return self::request( 'GET', '' === $sku ? '/stock?limit=200' : '/stock?skus=' . rawurlencode( $sku ), null, $key );
	}

	public static function listings( string $key ) {
		return self::request( 'GET', '/listings', null, $key );
	}

	public static function listing_published( string $key, string $listing_id, string $external_id ) {
		return self::request( 'POST', '/listings/' . rawurlencode( $listing_id ) . '/published', array( 'external_id' => $external_id ), $key );
	}

	public static function shop_event( string $key, string $listing_id, string $event, string $note = '' ) {
		return self::request( 'POST', '/listings/' . rawurlencode( $listing_id ) . '/shop-event', array( 'event' => $event, 'note' => $note ), $key );
	}

	public static function stock_many( string $key, array $skus ) {
		return self::request( 'GET', '/stock?limit=200&skus=' . rawurlencode( implode( ',', $skus ) ), null, $key );
	}

	public static function order_create( string $key, string $external_ref, array $ship, array $lines ) {
		return self::request( 'POST', '/orders', array( 'external_ref' => $external_ref, 'ship' => $ship, 'lines' => $lines ), $key );
	}

	/** A shop refund for one seller's lines (reporting only: 2ACE moves no money). Idempotency-Key is refund:{external_ref}. */
	public static function refund_create( string $key, array $body ) {
		return self::request( 'POST', '/refunds', $body, $key, 'refund:' . (string) $body['external_ref'] );
	}

	/** Prices of an order sent before the shop shared them (contract v1.4). 2ACE fills only lines without a price. */
	public static function order_prices( string $key, string $external_ref, array $body ) {
		return self::request( 'POST', '/orders/' . rawurlencode( $external_ref ) . '/prices', $body, $key );
	}

	public static function return_create( string $key, array $body, string $idempotency_key ) {
		return self::request( 'POST', '/returns', $body, $key, $idempotency_key );
	}

	public static function order_cancel( string $key, string $external_ref ) {
		return self::request( 'POST', '/orders/' . rawurlencode( $external_ref ) . '/cancel', array(), $key );
	}

	public static function orders( string $key, array $external_refs ) {
		return self::request( 'GET', '/orders?external_refs=' . rawurlencode( implode( ',', $external_refs ) ), null, $key );
	}

	/** Polish message for an error code of the API. */
	public static function message( $res ): string {
		if ( is_wp_error( $res ) ) {
			return 'Nie można połączyć się z 2ACE. Spróbuj ponownie za chwilę.';
		}
		$code = isset( $res[1]['error']['code'] ) ? (string) $res[1]['error']['code'] : '';
		$map  = array(
			'invalid_code'      => 'Kod jest nieprawidłowy, wygasł albo został już użyty. Poproś 2ACE o nowy kod.',
			'validation_failed' => 'Brakuje danych. Spróbuj ponownie.',
			'unauthorized'      => 'Klucz został unieważniony. Poproś 2ACE o nowy kod i połącz sklep ponownie.',
			'org_not_active'    => 'Konto klienta w 2ACE nie jest jeszcze aktywne.',
			'scope_denied'      => 'Ten klucz nie ma dostępu do tych danych.',
			'not_found'         => 'Nie znaleziono produktu w 2ACE.',
			'rate_limited'      => 'Zbyt wiele prób. Odczekaj minutę.',
		);
		if ( isset( $map[ $code ] ) ) {
			return $map[ $code ];
		}
		// An order 2ACE cannot take: say exactly why (2ACE's own message, in English), so the shop can fix the order.
		$why  = array(
			'ship_invalid'            => 'Adres dostawy nie nadaje się na etykietę',
			'sku_unknown'             => 'Produkt nie istnieje w 2ACE',
			'ain_unknown'             => 'Ten AIN nie należy do żadnego produktu tego sprzedawcy w 2ACE',
			'ain_mismatch'            => 'AIN i SKU wskazują różne produkty w 2ACE',
			'product_inactive'        => 'Produkt jest wyłączony w 2ACE',
			'product_not_ready'       => 'Produkt nie ma jeszcze wymiarów lub wagi w 2ACE',
			'unsupported_delivery'    => 'Ten sposób dostawy nie jest obsługiwany (tylko kurier)',
			'fulfil_mode_unsupported' => 'Konto klienta w 2ACE nie obsługuje zamówień ze sklepu',
			'order_not_cancellable'   => 'Magazyn już przygotowuje albo wysłał to zamówienie',
			'refund_exceeds_order'    => 'Zwrot jest większy niż to, co zamówiono u tego sprzedawcy',
			'idempotency_key_reuse'   => 'Ten zwrot został już wysłany z innymi pozycjami',
		);
		$detail = isset( $res[1]['error']['message'] ) ? sanitize_text_field( (string) $res[1]['error']['message'] ) : '';
		if ( isset( $why[ $code ] ) ) {
			return $why[ $code ] . ( '' !== $detail ? ': ' . $detail : '.' );
		}
		return 'Coś poszło nie tak po stronie 2ACE' . ( '' !== $detail ? ': ' . $detail : '. Spróbuj ponownie później.' );
	}
}

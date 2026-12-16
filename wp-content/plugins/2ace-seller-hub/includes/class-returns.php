<?php
defined( 'ABSPATH' ) || exit;

/**
 * Explicit shop-admin acceptance of consumer withdrawal declarations.
 * The declaration itself is never sent automatically; accepted selections are
 * snapshotted before requests so each seller can be retried independently.
 */
class Ace_Hub_Returns {
	const STATE = '_ace_hub_return_state';

	/**
	 * Accept a declaration once, or retry only seller requests not yet confirmed.
	 *
	 * @return array{complete:bool,message:string,state?:array}
	 */
	public static function accept( int $post_id, array $selected = array() ): array {
		$post = get_post( $post_id );
		if ( ! $post || 'ace_withdrawal' !== $post->post_type ) {
			return self::failure( 'Nie znaleziono deklaracji odstąpienia.' );
		}
		$existing = get_post_meta( $post_id, self::STATE, true );
		if ( is_array( $existing ) ) {
			return self::retry( $post_id );
		}

		$matched = self::resolve_order( $post );
		if ( is_wp_error( $matched ) ) {
			return self::failure( $matched->get_error_message() );
		}
		$order = $matched['order'];
		$valid = self::validate_selection( $post_id, $order, $selected );
		if ( is_wp_error( $valid ) ) {
			return self::failure( $valid->get_error_message() );
		}
		$buyer = self::buyer( $order, $matched['email'] );
		foreach ( array( 'name', 'phone', 'line1', 'postal', 'city', 'country', 'email' ) as $required ) {
			if ( '' === trim( (string) ( $buyer[ $required ] ?? '' ) ) ) {
				return self::failure( 'W zamówieniu brakuje wymaganych danych kupującego lub adresu. Uzupełnij dane przed przyjęciem zwrotu.' );
			}
		}

		$external_ref = 'WD-' . $post_id;
		$state        = array(
			'version'             => 1,
			'external_ref'        => $external_ref,
			'order_id'            => (int) $order->get_id(),
			'order_number'        => $matched['number'],
			'order_external_ref'  => 'WC-' . $order->get_order_number(),
			'accepted_at'         => time(),
			'selected_items'      => $valid['selected_items'],
			'sellers'             => array(),
		);
		foreach ( $valid['sellers'] as $seller => $selection ) {
			$state['sellers'][ $seller ] = array(
				'status'  => 'pending',
				'lines'   => $selection['lines'],
				'payload' => array(
					'external_ref'       => $external_ref,
					'order_external_ref' => $state['order_external_ref'],
					'reason'             => 'Odstąpienie od umowy zgłoszone przez klienta.',
					'buyer'              => $buyer,
					// contract v1.5: each line names its product by AIN when the shop knows it (the stored lines keep the SKU too)
					'lines'               => array_map( static function ( $l ) {
						return Ace_Hub_Ain::line( (string) $l['sku'], (string) ( $l['ain'] ?? '' ) ) + array( 'qty' => (int) $l['qty'] );
					}, $selection['lines'] ),
				),
				'error'   => '',
			);
		}

		// add_post_meta(..., true) prevents concurrent admin submissions replacing a saved selection.
		if ( ! add_post_meta( $post_id, self::STATE, $state, true ) ) {
			$existing = get_post_meta( $post_id, self::STATE, true );
			if ( is_array( $existing ) ) {
				return self::retry( $post_id );
			}
			return self::failure( 'Nie udało się zapisać wyboru pozycji. Odśwież stronę i spróbuj ponownie.' );
		}
		return self::retry( $post_id );
	}

	/** Retry only unfinished seller connections, using the exact payload already persisted. */
	public static function retry( int $post_id ): array {
		$post  = get_post( $post_id );
		$state = get_post_meta( $post_id, self::STATE, true );
		if ( ! $post || 'ace_withdrawal' !== $post->post_type || ! is_array( $state ) || empty( $state['sellers'] ) ) {
			return self::failure( 'Nie znaleziono przyjętego zgłoszenia zwrotu.' );
		}

		$matched = self::resolve_order( $post );
		if ( is_wp_error( $matched ) || (int) $matched['order']->get_id() !== (int) ( $state['order_id'] ?? 0 ) ) {
			return self::failure( 'Nie można potwierdzić zamówienia przypisanego do zgłoszenia. Nie wysłano żądania do 2ACE.' );
		}
		$order = $matched['order'];
		if ( 'WC-' . $order->get_order_number() !== (string) ( $state['order_external_ref'] ?? '' ) ) {
			return self::failure( 'Numer zamówienia zmienił się od czasu przyjęcia zgłoszenia. Nie wysłano żądania do 2ACE.' );
		}

		foreach ( $state['sellers'] as $seller => $part ) {
			if ( 'succeeded' === ( $part['status'] ?? '' ) ) {
				continue;
			}
			$key = Ace_Hub_Vault::key( (string) $seller );
			if ( '' === $key ) {
				$state['sellers'][ $seller ]['error'] = 'Połączenie sprzedawcy z 2ACE jest niedostępne. Połącz sprzedawcę ponownie.';
				update_post_meta( $post_id, self::STATE, $state );
				continue;
			}
			$payload = (array) ( $part['payload'] ?? array() );
			$res     = Ace_Hub_Client::return_create( $key, $payload, 'return:' . (string) $state['external_ref'] );
			$code    = is_wp_error( $res ) ? '' : (string) ( $res[1]['error']['code'] ?? '' );
			if ( ! is_wp_error( $res ) && in_array( (int) $res[0], array( 400, 422 ), true ) && in_array( $code, array( 'ship_invalid', 'validation_failed' ), true ) ) {
				$fresh_payload          = $payload;
				$fresh_payload['buyer'] = self::buyer( $order, $matched['email'] );
				if ( $fresh_payload['buyer'] !== (array) ( $payload['buyer'] ?? array() ) ) {
					$retried = Ace_Hub_Client::return_create( $key, $fresh_payload, 'return:' . (string) $state['external_ref'] );
					if ( self::is_return_accepted( $retried ) ) {
						$payload = $fresh_payload;
						$state['sellers'][ $seller ]['payload'] = $fresh_payload;
					}
					$res = $retried;
				}
			}
			if ( self::is_return_accepted( $res ) ) {
				$state['sellers'][ $seller ]['status'] = 'succeeded';
				$state['sellers'][ $seller ]['ref']    = sanitize_text_field( (string) $res[1]['ref'] );
				$state['sellers'][ $seller ]['error']  = '';
			} else {
				$state['sellers'][ $seller ]['status'] = 'pending';
				$state['sellers'][ $seller ]['error']  = self::safe_api_error( $res );
			}
			// Persist each seller's outcome immediately; a crash cannot lose completed requests.
			update_post_meta( $post_id, self::STATE, $state );
		}

		$complete = true;
		foreach ( $state['sellers'] as $part ) {
			if ( 'succeeded' !== ( $part['status'] ?? '' ) ) {
				$complete = false;
				break;
			}
		}
		$state['status'] = $complete ? 'complete' : 'pending';
		update_post_meta( $post_id, self::STATE, $state );
		return array(
			'complete' => $complete,
			'message'  => $complete
				? 'Wybrane pozycje przekazano do 2ACE. Powstał szkic zwrotu do obsługi przez magazyn.'
				: 'Zwrot nadal wymaga obsługi. Nie wszystkie pozycje udało się przekazać do 2ACE; użyj „Spróbuj ponownie”.',
			'state'    => $state,
		);
	}

	/** Data used by the shop-admin panel; never includes buyer contact details. */
	public static function dashboard(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'ace_withdrawal',
				'post_status'    => array( 'publish', 'private' ),
				'numberposts'    => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		$rows = array();
		foreach ( $posts as $post ) {
			$state   = get_post_meta( $post->ID, self::STATE, true );
			$matched = self::resolve_order( $post );
			if ( is_array( $state ) ) {
				$state['sellers'] = (array) ( $state['sellers'] ?? array() );
				foreach ( $state['sellers'] as &$part ) {
					unset( $part['payload'] ); // the admin display needs SKU/outcome only, never the saved buyer details
				}
				unset( $part );
			}
			$row     = array(
				'id'     => (int) $post->ID,
				'date'   => get_post_time( 'Y-m-d H:i', false, $post ),
				'state'  => is_array( $state ) ? $state : array(),
				'error'  => is_wp_error( $matched ) ? $matched->get_error_message() : '',
				'number' => is_wp_error( $matched ) ? '' : (string) $matched['number'],
				'items'  => array(),
			);
			if ( ! is_wp_error( $matched ) && ! $state ) {
				$row['items'] = self::available_lines( (int) $post->ID, $matched['order'] );
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/** Match by exact declaration order number and billing email; never infer from a partial/order ID guess. */
	private static function resolve_order( WP_Post $post ) {
		$stored_number = trim( (string) get_post_meta( $post->ID, '_ace_wd_order_number', true ) );
		$body_number   = self::declaration_field(
			$post,
			array(
				'Order number',
				'Numer zamówienia',
				'Numer zamowienia',
				'Nr zamówienia',
				__( 'Order number', '2acetech' ),
			)
		);
		if ( '' !== $stored_number && '' !== $body_number && trim( preg_replace( '/^\s*#/', '', $stored_number ) ) !== trim( preg_replace( '/^\s*#/', '', $body_number ) ) ) {
			return new WP_Error( 'withdrawal_number_mismatch', 'Numer zamówienia w deklaracji nie zgadza się z zapisanymi danymi. Sprawdź zgłoszenie ręcznie.' );
		}
		$number        = '' !== $stored_number ? $stored_number : $body_number;
		$number        = trim( preg_replace( '/^\s*#/', '', $number ) );

		$stored_email = sanitize_email( (string) get_post_meta( $post->ID, '_ace_wd_email', true ) );
		$body_email   = sanitize_email(
			self::declaration_field(
				$post,
				array(
					'Email',
					'E-mail',
					'Adres e-mail',
					'Adres e-mail do potwierdzenia',
					'Email for the confirmation',
					__( 'Email', '2acetech' ),
					__( 'Email for the confirmation', '2acetech' ),
				)
			)
		);
		if ( '' !== $stored_email && '' !== $body_email && 0 !== strcasecmp( $stored_email, $body_email ) ) {
			return new WP_Error( 'withdrawal_email_mismatch', 'Adres e-mail w deklaracji nie zgadza się z zapisanymi danymi. Sprawdź zgłoszenie ręcznie.' );
		}
		$email = '' !== $stored_email ? $stored_email : $body_email;
		if ( '' === $number || ! is_email( $email ) ) {
			return new WP_Error( 'withdrawal_incomplete', 'Nie można jednoznacznie odczytać numeru zamówienia i adresu e-mail z deklaracji.' );
		}

		$stored_id = absint( get_post_meta( $post->ID, '_ace_wd_order_id', true ) );
		// The stored ID is only a hint: the exact declared number/email pair must identify one order.
		$orders = wc_get_orders( array( 'limit' => 1001, 'billing_email' => $email, 'return' => 'objects' ) );
		if ( count( $orders ) > 1000 ) {
			return new WP_Error( 'withdrawal_match_limit', 'Znaleziono zbyt wiele zamówień o tym adresie e-mail. Sprawdź deklarację ręcznie.' );
		}
		$matches = array();
		foreach ( $orders as $order ) {
			if ( self::order_matches( $order, $number, $email ) ) {
				$matches[] = $order;
			}
		}
		if ( 1 !== count( $matches ) ) {
			return new WP_Error(
				'withdrawal_not_matched',
				0 === count( $matches )
					? 'Nie znaleziono jednoznacznego zamówienia o tym numerze i adresie e-mail. Sprawdź deklarację ręcznie.'
					: 'Numer i adres e-mail wskazują więcej niż jedno zamówienie. Sprawdź deklarację ręcznie.'
			);
		}
		if ( $stored_id && self::order_matches( wc_get_order( $stored_id ), $number, $email ) && (int) $matches[0]->get_id() !== $stored_id ) {
			return new WP_Error( 'withdrawal_order_ambiguous', 'Zamówienie wskazane w deklaracji nie zgadza się z jednoznacznym dopasowaniem numeru i adresu e-mail.' );
		}
		return array( 'order' => $matches[0], 'number' => $number, 'email' => $email );
	}

	private static function order_matches( $order, string $number, string $email ): bool {
		return $order instanceof WC_Order
			&& trim( (string) $order->get_order_number() ) === $number
			&& 0 === strcasecmp( trim( (string) $order->get_billing_email() ), $email );
	}

	private static function declaration_field( WP_Post $post, array $labels ): string {
		$content = (string) $post->post_content;
		$content = preg_replace( '/<\s*br\s*\/?\s*>|<\/\s*(?:p|div|li|tr)\s*>/i', "\n", $content );
		$content = wp_strip_all_tags( (string) $content );
		$content = html_entity_decode( $content, ENT_QUOTES, 'UTF-8' );
		$content = str_replace( array( "\r\n", "\r" ), "\n", $content );
		foreach ( array_unique( array_filter( array_map( 'strval', $labels ) ) ) as $label ) {
			$pattern = '/^\s*' . preg_quote( $label, '/' ) . '\s*:\s*(.*?)\s*$/miu';
			if ( preg_match( $pattern, $content, $match ) ) {
				return trim( (string) $match[1] );
			}
		}
		return '';
	}

	private static function is_return_accepted( $res ): bool {
		if ( is_wp_error( $res ) || ! in_array( (int) $res[0], array( 200, 201 ), true ) ) {
			return false;
		}
		$status = (string) ( $res[1]['status'] ?? '' );
		return ! empty( $res[1]['ref'] ) && in_array( $status, array( 'announced', 'label_issued', 'received', 'graded' ), true );
	}

	/** Validate exact Woo order item IDs, integer quantities, seller ownership and shipped state. */
	private static function validate_selection( int $post_id, WC_Order $order, array $selected ) {
		$selected_items  = array();
		$by_seller       = array();
		$selected_totals = array();
		$ains            = array(); // seller => [ sku => AIN ]
		$parts           = Ace_Hub_Orders::parts( $order );
		foreach ( $selected as $item_id => $raw_qty ) {
			$item_id = absint( $item_id );
			if ( ! $item_id ) {
				return new WP_Error( 'return_invalid_line', 'Wybór zawiera nieprawidłową pozycję zamówienia.' );
			}
			$qty_text = is_scalar( $raw_qty ) ? trim( (string) $raw_qty ) : '';
			if ( '' === $qty_text || '0' === $qty_text ) {
				continue;
			}
			if ( ! preg_match( '/^[1-9][0-9]*$/', $qty_text ) ) {
				return new WP_Error( 'return_invalid_qty', 'Ilość przy każdej pozycji musi być dodatnią liczbą całkowitą.' );
			}
			$qty  = (int) $qty_text;
			$item = $order->get_item( $item_id );
			if ( ! $item instanceof WC_Order_Item_Product ) {
				return new WP_Error( 'return_wrong_order_line', 'Wybrana pozycja nie należy do tego zamówienia.' );
			}
			$product_id = (int) $item->get_product_id();
			$sku        = (string) get_post_meta( $product_id, '_ace_hub_sku', true );
			$seller     = (string) get_post_meta( $product_id, '_ace_hub_conn', true );
			if ( '' === $sku || '' === $seller || '' === Ace_Hub_Vault::key( $seller ) ) {
				return new WP_Error( 'return_not_linked', 'Wybrana pozycja nie jest powiązana z aktywnym sprzedawcą 2ACE.' );
			}
			if ( 'shipped' !== (string) ( $parts[ $seller ]['status'] ?? '' ) ) {
				return new WP_Error( 'return_not_shipped', 'Wybrany sprzedawca nie ma potwierdzonej wysyłki tego zamówienia w 2ACE.' );
			}
			$ordered = (float) $item->get_quantity();
			if ( floor( $ordered ) !== $ordered || $qty > (int) $ordered ) {
				return new WP_Error( 'return_qty_exceeds_line', 'Wybrana ilość przekracza ilość tej pozycji w zamówieniu.' );
			}
			$selected_items[ $item_id ]    = array( 'seller' => $seller, 'sku' => $sku, 'ain' => Ace_Hub_Ain::of_item( $item ), 'qty' => $qty );
			$ains[ $seller ][ $sku ]       = Ace_Hub_Ain::of_item( $item );
			$by_seller[ $seller ][ $sku ] = ( $by_seller[ $seller ][ $sku ] ?? 0 ) + $qty;
			$selected_totals[ $seller ][ $sku ]  = ( $selected_totals[ $seller ][ $sku ] ?? 0 ) + $qty;
		}
		if ( ! $selected_items ) {
			return new WP_Error( 'return_no_lines', 'Wybierz co najmniej jedną pozycję powiązaną z 2ACE.' );
		}

		$ordered_totals = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$product_id = (int) $item->get_product_id();
			$sku        = (string) get_post_meta( $product_id, '_ace_hub_sku', true );
			$seller     = (string) get_post_meta( $product_id, '_ace_hub_conn', true );
			if ( '' !== $sku && '' !== $seller ) {
				$ordered_totals[ $seller ][ $sku ] = ( $ordered_totals[ $seller ][ $sku ] ?? 0 ) + (int) $item->get_quantity();
			}
		}
		$reserved = self::reserved_quantities( $order->get_id(), $post_id );
		foreach ( $selected_totals as $seller => $skus ) {
			foreach ( $skus as $sku => $qty ) {
				$remaining = (int) ( $ordered_totals[ $seller ][ $sku ] ?? 0 ) - (int) ( $reserved[ $seller ][ $sku ] ?? 0 );
				if ( $qty > $remaining ) {
					return new WP_Error( 'return_already_selected', 'Wybrana ilość przekracza ilość pozostałą po wcześniejszych zgłoszeniach zwrotu.' );
				}
			}
		}
		$payload_lines = array();
		foreach ( $by_seller as $seller => $skus ) {
			if ( count( $skus ) > 50 ) {
				return new WP_Error( 'return_too_many_lines', 'Dla jednego sprzedawcy można wybrać najwyżej 50 różnych SKU.' );
			}
			$payload_lines[ $seller ] = array();
			foreach ( $skus as $sku => $qty ) {
				$payload_lines[ $seller ][] = array( 'sku' => (string) $sku ) + ( '' !== ( $ains[ $seller ][ $sku ] ?? '' ) ? array( 'ain' => $ains[ $seller ][ $sku ] ) : array() ) + array( 'qty' => (int) $qty );
			}
		}
		return array( 'selected_items' => $selected_items, 'sellers' => array_map( static function ( $lines ) {
			return array( 'lines' => $lines );
		}, $payload_lines ) );
	}

	private static function reserved_quantities( int $order_id, int $except_post_id ): array {
		$totals = array();
		$ids    = get_posts(
			array(
				'post_type'      => 'ace_withdrawal',
				'post_status'    => array( 'publish', 'private' ),
				'numberposts'    => 1000,
				'fields'         => 'ids',
				'meta_key'       => self::STATE, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_compare'   => 'EXISTS', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		foreach ( $ids as $id ) {
			if ( (int) $id === $except_post_id ) {
				continue;
			}
			$state = get_post_meta( $id, self::STATE, true );
			if ( ! is_array( $state ) || (int) ( $state['order_id'] ?? 0 ) !== $order_id ) {
				continue;
			}
			foreach ( (array) ( $state['sellers'] ?? array() ) as $seller => $part ) {
				foreach ( (array) ( $part['lines'] ?? array() ) as $line ) {
					$sku = (string) ( $line['sku'] ?? '' );
					if ( '' !== $sku ) {
						$totals[ $seller ][ $sku ] = ( $totals[ $seller ][ $sku ] ?? 0 ) + (int) ( $line['qty'] ?? 0 );
					}
				}
			}
		}
		return $totals;
	}

	private static function buyer( WC_Order $order, string $email ): array {
		$value = static function ( string $field ) use ( $order ): string {
			$shipping = (string) $order->{'get_shipping_' . $field}();
			$billing  = (string) $order->{'get_billing_' . $field}();
			return sanitize_text_field( '' !== trim( $shipping ) ? $shipping : $billing );
		};
		$buyer = array(
			'name'    => trim( $value( 'first_name' ) . ' ' . $value( 'last_name' ) ),
			'phone'   => sanitize_text_field( Ace_Hub_Orders::shipping_phone( $order ) ),
			'line1'   => $value( 'address_1' ),
			'postal'  => $value( 'postcode' ),
			'city'    => $value( 'city' ),
			'country' => strtoupper( $value( 'country' ) ),
			'email'   => sanitize_email( $email ),
		);
		$line2 = $value( 'address_2' );
		if ( '' !== $line2 ) {
			$buyer['line2'] = $line2;
		}
		return $buyer;
	}

	private static function available_lines( int $post_id, WC_Order $order ): array {
		$parts = Ace_Hub_Orders::parts( $order );
		$items = array();
		$totals = self::reserved_quantities( $order->get_id(), $post_id );
		$ordered = array();
		foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
			$product_id = (int) $item->get_product_id();
			$sku        = (string) get_post_meta( $product_id, '_ace_hub_sku', true );
			$seller     = (string) get_post_meta( $product_id, '_ace_hub_conn', true );
			if ( '' === $sku || '' === $seller || '' === Ace_Hub_Vault::key( $seller ) || 'shipped' !== (string) ( $parts[ $seller ]['status'] ?? '' ) ) {
				continue;
			}
			$ordered[ $seller ][ $sku ] = ( $ordered[ $seller ][ $sku ] ?? 0 ) + (int) $item->get_quantity();
			$items[] = array(
				'id'       => (int) $item_id,
				'name'     => (string) $item->get_name(),
				'sku'      => $sku,
				'ain'      => Ace_Hub_Ain::of_item( $item ),
				'seller'   => $seller,
				'quantity' => (int) $item->get_quantity(),
			);
		}
		$remaining = array();
		foreach ( $ordered as $seller => $skus ) {
			foreach ( $skus as $sku => $qty ) {
				$remaining[ $seller ][ $sku ] = max( 0, (int) $qty - (int) ( $totals[ $seller ][ $sku ] ?? 0 ) );
			}
		}
		foreach ( $items as &$item ) {
			$available = (int) ( $remaining[ $item['seller'] ][ $item['sku'] ] ?? 0 );
			$item['available'] = min( (int) $item['quantity'], $available );
			$remaining[ $item['seller'] ][ $item['sku'] ] = max( 0, $available - (int) $item['available'] );
		}
		unset( $item );
		return $items;
	}

	private static function safe_api_error( $res ): string {
		if ( is_wp_error( $res ) ) {
			return 'Nie można połączyć się z 2ACE. Wybrane pozycje zapisano; spróbuj ponownie.';
		}
		$code = (string) ( $res[1]['error']['code'] ?? '' );
		$map  = array(
			'unauthorized'           => 'Połączenie z 2ACE wymaga ponownego sparowania.',
			'org_not_active'         => 'Konto sprzedawcy w 2ACE nie jest aktywne.',
			'order_not_shipped'      => '2ACE nie potwierdziło wysyłki zamówienia.',
			'return_exceeds_order'   => 'Ilość przekracza ilość dostępną do zwrotu w 2ACE.',
			'idempotency_key_reuse'   => '2ACE odrzuciło ponowienie z powodu niezgodności zapisanych danych. Skontaktuj się z administratorem.',
			'idempotency_in_progress' => '2ACE nadal przetwarza poprzednie żądanie. Spróbuj ponownie za chwilę.',
			'not_found'              => '2ACE nie znalazło zamówienia lub produktu dla wybranych pozycji.',
		);
		return $map[ $code ] ?? Ace_Hub_Client::message( $res );
	}

	private static function failure( string $message ): array {
		return array( 'complete' => false, 'message' => $message );
	}
}

<?php
defined( 'ABSPATH' ) || exit;

/** WooCommerce > 2ACE Fulfilment: the sellers connected to this shop (add one with a pairing code, look at one, disconnect one). Administrators only. */
class Ace_Hub_Admin {
	const CAP = 'manage_woocommerce';

	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_ace_hub_pair', array( $this, 'pair' ) );
		add_action( 'admin_post_ace_hub_disconnect', array( $this, 'disconnect' ) );
		add_action( 'admin_post_ace_hub_listing', array( $this, 'listing' ) );
		add_action( 'admin_post_ace_hub_publish', array( $this, 'publish' ) );
		add_action( 'admin_post_ace_hub_auto', array( $this, 'auto' ) );
		add_action( 'admin_post_ace_hub_sync', array( $this, 'sync' ) );
		add_action( 'admin_post_ace_hub_retry', array( $this, 'retry' ) );
		add_action( 'admin_post_ace_hub_clear', array( $this, 'clear' ) );
		add_action( 'admin_post_ace_hub_return_accept', array( $this, 'return_accept' ) );
	}

	public function menu(): void {
		add_submenu_page( 'woocommerce', '2ACE Fulfilment', '2ACE Fulfilment', self::CAP, 'ace-hub', array( $this, 'page' ) );
	}

	private function back( string $kind, string $msg, string $seller = '' ): void {
		set_transient( 'ace_hub_notice_' . get_current_user_id(), array( $kind, $msg ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=ace-hub' . ( '' !== $seller ? '&seller=' . rawurlencode( $seller ) : '' ) ) );
		exit;
	}

	/** The seller id posted by a form, only if it is a connected seller. */
	private function posted_seller(): string {
		$s = isset( $_POST['seller'] ) ? sanitize_key( wp_unslash( $_POST['seller'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by the caller
		return Ace_Hub_Vault::get( $s ) ? $s : '';
	}

	public function pair(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( 'ace_hub_pair' );
		$code = isset( $_POST['code'] ) ? strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_POST['code'] ) ) ) : '';
		if ( 12 !== strlen( $code ) ) {
			$this->back( 'error', 'Kod ma 12 znaków (np. ABCD-EFGH-JKMN).' );
		}
		$sid = Ace_Hub_Vault::new_seller_id(); // every seller gets its own id: 2ACE refuses the same id twice
		$res = Ace_Hub_Client::pair( $code, $sid, wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		if ( is_wp_error( $res ) || 200 !== $res[0] || empty( $res[1]['api_key'] ) ) {
			$this->back( 'error', Ace_Hub_Client::message( $res ) );
		}
		$cid = (string) ( $res[1]['connection_id'] ?? '' );
		foreach ( Ace_Hub_Vault::all() as $c ) {
			if ( '' !== $cid && $cid === (string) ( $c['connection_id'] ?? '' ) ) {
				$this->back( 'error', 'Ten sprzedawca jest już połączony.' );
			}
		}
		$id = Ace_Hub_Vault::add(
			(string) $res[1]['api_key'],
			array(
				'connection_id' => $cid,
				'seller_id'     => $sid,
				'org_name'      => (string) ( $res[1]['org']['name'] ?? '' ),
				'fulfil_mode'   => (string) ( $res[1]['fulfil_mode'] ?? '' ),
				'key_prefix'    => substr( (string) $res[1]['api_key'], 0, 20 ),
			)
		);
		Ace_Hub_Sync::ensure_cron();
		$this->back( 'success', sprintf( 'Dodano sprzedawcę: %s.', (string) ( $res[1]['org']['name'] ?? '' ) ), $id );
	}

	/** Creates a DRAFT WooCommerce product linked to the 2ACE product by SKU. Price, photos and description are added by the seller. */
	public function listing(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( 'ace_hub_listing' );
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->back( 'error', 'WooCommerce nie jest aktywny.' );
		}
		$seller = $this->posted_seller();
		$sku    = isset( $_POST['sku'] ) ? preg_replace( '/[^0-9A-Za-z._-]/', '', wp_unslash( $_POST['sku'] ) ) : '';
		if ( '' === $seller || '' === $sku ) {
			$this->back( 'error', 'Brak sprzedawcy albo SKU.' );
		}
		$key = Ace_Hub_Vault::key( $seller );
		$res = Ace_Hub_Client::product( $key, $sku );
		if ( is_wp_error( $res ) || 200 !== $res[0] || empty( $res[1]['sku'] ) ) {
			$this->back( 'error', Ace_Hub_Client::message( $res ), $seller );
		}
		$it  = $res[1];
		$ain = strtoupper( (string) ( $it['ain'] ?? $it['internal_code'] ?? '' ) );
		if ( Ace_Hub_Ain::product_id( $seller, $ain ) || ( ! Ace_Hub_Ain::valid( $sku ) && wc_get_product_id_by_sku( $sku ) ) ) {
			$this->back( 'error', 'Ten produkt (albo produkt o tym SKU) już jest w sklepie.', $seller );
		}
		$st = Ace_Hub_Client::stock( $key, $sku );
		$sellable = ( ! is_wp_error( $st ) && 200 === $st[0] && isset( $st[1]['items'][0]['sellable'] ) ) ? max( 0, (int) $st[1]['items'][0]['sellable'] ) : 0;

		$p = new WC_Product_Simple();
		$p->set_name( sanitize_text_field( $it['name'] ) );
		Ace_Hub_Ain::set_sku( $p, $sku ); // the seller's SKU only, never the AIN
		$p->set_status( 'draft' );
		$p->set_manage_stock( true );
		$p->set_stock_quantity( $sellable );
		if ( ! empty( $it['weight_g'] ) ) {
			$p->set_weight( (string) ( (float) $it['weight_g'] / 1000 ) );
		}
		if ( ! empty( $it['length_cm'] ) && ! empty( $it['width_cm'] ) && ! empty( $it['height_cm'] ) ) {
			$p->set_length( (string) $it['length_cm'] );
			$p->set_width( (string) $it['width_cm'] );
			$p->set_height( (string) $it['height_cm'] );
		}
		if ( ! empty( $it['gtin'] ) && method_exists( $p, 'set_global_unique_id' ) ) {
			$p->set_global_unique_id( sanitize_text_field( $it['gtin'] ) );
		}
		$id = $p->save();
		if ( ! $id ) {
			$this->back( 'error', 'Nie udało się utworzyć oferty.' );
		}
		Ace_Hub_Ain::remember( (int) $id, $ain, $sku );
		update_post_meta( $id, '_ace_hub_conn', $seller );
		wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
		exit;
	}

	public function publish(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( 'ace_hub_publish' );
		list( $done, $errors ) = Ace_Hub_Publisher::run();
		if ( $errors ) {
			$this->back( 'error', sprintf( 'Opublikowano: %d. Problemy: %s', $done, implode( ' | ', array_slice( $errors, 0, 3 ) ) ) );
		}
		$this->back( 'success', $done ? sprintf( 'Opublikowano ofert: %d.', $done ) : 'Brak ofert gotowych do publikacji.' );
	}

	public function auto(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( 'ace_hub_auto' );
		update_option( Ace_Hub_Publisher::AUTO, empty( $_POST['auto'] ) ? 0 : 1, false );
		$this->back( 'success', get_option( Ace_Hub_Publisher::AUTO ) ? 'Automatyczna publikacja włączona (co 5 minut).' : 'Automatyczna publikacja wyłączona.' );
	}

	public function sync(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( 'ace_hub_sync' );
		Ace_Hub_Sync::tick();
		$this->back( 'success', 'Synchronizacja zakończona (stany magazynowe, zamówienia, wiadomości do 2ACE).' );
	}

	public function retry(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( 'ace_hub_retry' );
		$id = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			$this->back( 'error', 'Nie znaleziono zamówienia.' );
		}
		if ( ! $order->has_status( 'processing' ) ) {
			$status = wc_get_order_status_name( 'wc-' . $order->get_status() );
			$status = '' !== (string) $status ? $status : $order->get_status();
			$this->back( 'error', sprintf( 'Nie ponowiono: zamówienie ma status „%s”. Do 2ACE można przekazać wyłącznie opłacone zamówienie ze statusem „w trakcie realizacji”. Przydatne szczegóły zachowano.', $status ) );
		}
		$ok = Ace_Hub_Orders::retry( $id );
		$this->back( $ok ? 'success' : 'error', $ok ? 'Zamówienie przekazano do 2ACE.' : 'Nadal nie udało się przekazać całego zamówienia. Szczegóły są w notatkach zamówienia.' );
	}

	/** Explicitly accept a withdrawal and submit only its selected 2ACE-linked lines. */
	public function return_accept(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( 'ace_hub_return_accept' );
		$id    = isset( $_POST['withdrawal'] ) ? absint( $_POST['withdrawal'] ) : 0;
		$lines = isset( $_POST['lines'] ) && is_array( $_POST['lines'] ) ? wp_unslash( $_POST['lines'] ) : array();
		$result = Ace_Hub_Returns::accept( $id, $lines );
		$this->back( ! empty( $result['complete'] ) ? 'success' : 'error', (string) $result['message'] );
	}

	public function clear(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( 'ace_hub_clear' );
		delete_option( Ace_Hub_Orders::PROBLEMS );
		$this->back( 'success', 'Lista problemów wyczyszczona.' );
	}

	public function disconnect(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		check_admin_referer( 'ace_hub_disconnect' );
		$seller = $this->posted_seller();
		if ( '' === $seller ) {
			$this->back( 'error', 'Nie znaleziono sprzedawcy.' );
		}
		$name = (string) ( Ace_Hub_Vault::get( $seller )['org_name'] ?? $seller );
		Ace_Hub_Vault::forget( $seller );
		$this->back( 'success', sprintf( 'Rozłączono sprzedawcę %s. Jego produkty zostały w sklepie bez stanu (nie da się ich kupić). Poproś 2ACE o unieważnienie połączenia.', $name ) );
	}

	public function page(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		Ace_Hub_Vault::migrate();
		$notice = get_transient( 'ace_hub_notice_' . get_current_user_id() );
		delete_transient( 'ace_hub_notice_' . get_current_user_id() );
		$seller = isset( $_GET['seller'] ) ? sanitize_key( wp_unslash( $_GET['seller'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view
		echo '<div class="wrap"><h1>2ACE Fulfilment</h1>';
		if ( is_array( $notice ) ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}
		if ( '' !== $seller && Ace_Hub_Vault::get( $seller ) ) {
			$this->seller_page( $seller );
		} else {
			$this->sellers_page();
		}
		echo '</div>';
	}

	/** The list of sellers, the form to add one, and what concerns all of them (problems, sync, publishing). */
	private function sellers_page(): void {
		$all = Ace_Hub_Vault::all();
		echo '<h2>Sprzedawcy</h2>';
		if ( ! $all ) {
			echo '<p>Żaden sprzedawca nie jest jeszcze połączony. Każdy sprzedawca to osobny klient 2ACE z własnym kodem.</p>';
		} else {
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Sprzedawca (klient 2ACE)</th><th>Status</th><th>Produkty w sklepie</th><th>Połączono</th><th></th></tr></thead><tbody>';
			foreach ( $all as $id => $c ) {
				$live = Ace_Hub_Client::connection( Ace_Hub_Vault::key( (string) $id ) );
				$ok   = ! is_wp_error( $live ) && 200 === $live[0];
				$n    = count( get_posts( array( 'post_type' => 'product', 'post_status' => 'any', 'meta_key' => '_ace_hub_conn', 'meta_value' => (string) $id, 'numberposts' => -1, 'fields' => 'ids' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				printf(
					'<tr><td><strong>%s</strong></td><td>%s</td><td>%d</td><td>%s</td><td><a class="button" href="%s">Otwórz</a></td></tr>',
					esc_html( (string) ( $c['org_name'] ?? $id ) ),
					$ok ? '<span style="color:#1a7f37;font-weight:600">Połączono</span>' : '<span style="color:#d93025;font-weight:600">' . esc_html( Ace_Hub_Client::message( $live ) ) . '</span>',
					(int) $n,
					esc_html( wp_date( 'Y-m-d H:i', (int) ( $c['paired_at'] ?? 0 ) ) ),
					esc_url( admin_url( 'admin.php?page=ace-hub&seller=' . rawurlencode( (string) $id ) ) )
				);
			}
			echo '</tbody></table>';
		}
		echo '<h2 style="margin-top:24px">Dodaj sprzedawcę</h2>';
		echo '<p>Kod parowania otrzymasz od 2ACE (Admin → Shop link) dla konkretnego klienta. Jest ważny 72 godziny i działa jeden raz.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="ace_hub_pair">';
		wp_nonce_field( 'ace_hub_pair' );
		echo '<p><input type="text" name="code" class="regular-text code" placeholder="ABCD-EFGH-JKMN" autocomplete="off" required maxlength="20"> ';
		submit_button( 'Połącz sprzedawcę', 'primary', 'submit', false );
		echo '</p></form>';
		if ( ! $all ) {
			$this->returns_box();
			return;
		}
		if ( Ace_Hub_Events::waiting() ) {
			printf( '<p style="color:#d93025">Wiadomości do 2ACE czekające na wysłanie: %d (zostaną ponowione automatycznie).</p>', (int) Ace_Hub_Events::waiting() );
		}
		$this->problems_box();
		$this->sync_box();
		$this->publish_box();
		$this->returns_box();
	}

	/** Declaration intake stays separate from acceptance: only this shop-admin form creates 2ACE returns. */
	private function returns_box(): void {
		$rows = Ace_Hub_Returns::dashboard();
		echo '<h2 style="margin-top:28px">Deklaracje odstąpienia — obsługa zwrotów 2ACE</h2>';
		echo '<p>Deklaracja klienta nie jest automatycznie przekazywana do magazynu. Sprawdź dopasowanie zamówienia, wybierz konkretne pozycje i ilości, a następnie zaakceptuj zgłoszenie do obsługi zwrotu.</p>';
		if ( ! $rows ) {
			echo '<p>Brak deklaracji odstąpienia.</p>';
			return;
		}
		foreach ( $rows as $row ) {
			echo '<div class="postbox" style="max-width:1000px;padding:12px 16px;margin:12px 0">';
			printf( '<h3 style="margin:0 0 8px">Zgłoszenie #%d · %s</h3>', (int) $row['id'], esc_html( (string) $row['date'] ) );
			if ( ! empty( $row['state'] ) ) {
				$state = $row['state'];
				printf( '<p>Zamówienie: <strong>%s</strong> · Identyfikator zwrotu: <code>%s</code></p>', esc_html( (string) ( $state['order_external_ref'] ?? '' ) ), esc_html( (string) ( $state['external_ref'] ?? '' ) ) );
				echo '<table class="widefat striped" style="max-width:720px"><thead><tr><th>Sprzedawca</th><th>Wybrane SKU i ilości</th><th>Wynik</th></tr></thead><tbody>';
				foreach ( (array) ( $state['sellers'] ?? array() ) as $seller => $part ) {
					$lines = array();
					foreach ( (array) ( $part['lines'] ?? array() ) as $line ) {
						$lines[] = esc_html( (string) ( $line['sku'] ?? '' ) ) . ( ! empty( $line['ain'] ) ? ' (AIN ' . esc_html( (string) $line['ain'] ) . ')' : '' ) . ' × ' . (int) ( $line['qty'] ?? 0 );
					}
					$name = (string) ( Ace_Hub_Vault::get( (string) $seller )['org_name'] ?? $seller );
					printf(
						'<tr><td>%s</td><td>%s</td><td>%s</td></tr>',
						esc_html( $name ),
						implode( ', ', $lines ),
						'succeeded' === ( $part['status'] ?? '' ) ? esc_html( 'Szkic utworzony: ' . (string) ( $part['ref'] ?? '' ) ) : esc_html( (string) ( $part['error'] ?? 'Oczekuje na ponowienie.' ) )
					);
				}
				echo '</tbody></table>';
				if ( 'complete' !== ( $state['status'] ?? '' ) ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:10px"><input type="hidden" name="action" value="ace_hub_return_accept"><input type="hidden" name="withdrawal" value="' . (int) $row['id'] . '">';
					wp_nonce_field( 'ace_hub_return_accept' );
					echo '<button class="button" type="submit">Spróbuj ponownie — tylko niedokończone połączenia</button></form>';
				} else {
					echo '<p><strong>Wszystkie wybrane pozycje przekazano do 2ACE.</strong></p>';
				}
			} elseif ( '' !== (string) $row['error'] ) {
				printf( '<p class="notice notice-error inline"><strong>Oczekuje — nie wysłano:</strong> %s</p>', esc_html( (string) $row['error'] ) );
			} else {
				printf( '<p>Dopasowane zamówienie: <strong>%s</strong>. Zaznacz wyłącznie pozycje wysłane przez 2ACE.</p>', esc_html( (string) $row['number'] ) );
				if ( empty( $row['items'] ) ) {
					echo '<p>Brak dostępnych pozycji powiązanych z 2ACE, których wysyłka została potwierdzona.</p>';
				} else {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ace_hub_return_accept"><input type="hidden" name="withdrawal" value="' . (int) $row['id'] . '">';
					wp_nonce_field( 'ace_hub_return_accept' );
					echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>Pozycja</th><th>SKU</th><th>AIN</th><th>W zamówieniu</th><th>Do wybrania</th><th>Zwrot sztuk</th></tr></thead><tbody>';
					foreach ( $row['items'] as $item ) {
						$max = min( (int) $item['quantity'], (int) $item['available'] );
						printf(
							'<tr><td>%s</td><td><code>%s</code></td><td><code>%s</code></td><td>%d</td><td>%d</td><td><input type="number" name="lines[%d]" min="0" max="%d" step="1" value="0" %s></td></tr>',
							esc_html( (string) $item['name'] ),
							esc_html( (string) $item['sku'] ),
							esc_html( (string) ( $item['ain'] ?? '' ) ),
							(int) $item['quantity'],
							$max,
							(int) $item['id'],
							$max,
							$max ? '' : 'disabled'
						);
					}
					echo '</tbody></table><p><button class="button button-primary" type="submit">Zaakceptuj i przekaż wybrane pozycje do 2ACE</button></p></form>';
				}
			}
			echo '</div>';
		}
	}

	/** One seller: connection details, its products and stock in 2ACE, and disconnecting it. */
	private function seller_page( string $seller ): void {
		$conn = Ace_Hub_Vault::get( $seller );
		$key  = Ace_Hub_Vault::key( $seller );
		$live = Ace_Hub_Client::connection( $key );
		$ok   = ! is_wp_error( $live ) && 200 === $live[0];
		printf( '<p><a href="%s">← Wszyscy sprzedawcy</a></p>', esc_url( admin_url( 'admin.php?page=ace-hub' ) ) );
		printf( '<h2>%s</h2>', esc_html( (string) ( $conn['org_name'] ?? $seller ) ) );
		echo '<table class="widefat striped" style="max-width:640px"><tbody>';
		printf( '<tr><th>Status</th><td>%s</td></tr>', $ok ? '<span style="color:#1a7f37;font-weight:600">Połączono</span>' : '<span style="color:#d93025;font-weight:600">' . esc_html( Ace_Hub_Client::message( $live ) ) . '</span>' );
		if ( $ok ) {
			printf( '<tr><th>Konto klienta</th><td>%s</td></tr>', esc_html( (string) ( $live[1]['org_status'] ?? '' ) ) );
			printf( '<tr><th>Tryb realizacji</th><td>%s</td></tr>', esc_html( (string) ( $live[1]['fulfil_mode'] ?? '' ) ) );
		}
		printf( '<tr><th>Klucz</th><td><code>%s…</code></td></tr>', esc_html( (string) ( $conn['key_prefix'] ?? '' ) ) );
		printf( '<tr><th>Połączono</th><td>%s</td></tr>', esc_html( wp_date( 'Y-m-d H:i', (int) ( $conn['paired_at'] ?? 0 ) ) ) );
		echo '</tbody></table>';
		if ( $ok ) {
			$this->stock_table( $seller );
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:24px">';
		echo '<input type="hidden" name="action" value="ace_hub_disconnect"><input type="hidden" name="seller" value="' . esc_attr( $seller ) . '">';
		wp_nonce_field( 'ace_hub_disconnect' );
		submit_button( 'Rozłącz tego sprzedawcę', 'secondary', 'submit', false, array( 'onclick' => "return confirm('Rozłączyć tego sprzedawcę? Jego produkty zostaną w sklepie bez stanu.')" ) );
		echo '</form>';
	}

	/** Read-only list: the customer's products in the 2ACE warehouse and what can be sold now. */
	private function stock_table( string $seller ): void {
		$key = Ace_Hub_Vault::key( $seller );
		$p   = Ace_Hub_Client::products( $key );
		$s   = Ace_Hub_Client::stock( $key );
		echo '<h2 style="margin-top:24px">Produkty i stan w magazynie 2ACE</h2>';
		if ( is_wp_error( $p ) || 200 !== $p[0] || is_wp_error( $s ) || 200 !== $s[0] ) {
			echo '<p>' . esc_html( Ace_Hub_Client::message( is_wp_error( $p ) || 200 !== $p[0] ? $p : $s ) ) . '</p>';
			return;
		}
		$by = array();
		foreach ( (array) ( $s[1]['items'] ?? array() ) as $row ) {
			$by[ $row['sku'] ] = $row;
		}
		$items = (array) ( $p[1]['items'] ?? array() );
		if ( ! $items ) {
			echo '<p>Brak produktów. Dodaj produkty w panelu klienta na 2ace.pl.</p>';
			return;
		}
		echo '<p class="description">Tylko do odczytu. Produkty dodajesz w panelu klienta na 2ace.pl. Do sprzedaży: stan w regałach minus rezerwacje.</p>';
		echo '<table class="widefat striped"><thead><tr><th>Produkt</th><th>SKU</th><th>AIN</th><th>GTIN</th><th>Do sprzedaży</th><th>W drodze</th><th>Wymaga uzupełnienia</th><th>Oferta w sklepie</th></tr></thead><tbody>';
		foreach ( $items as $it ) {
			$st = $by[ $it['sku'] ] ?? array();
			printf(
				'<tr><td>%s</td><td><code>%s</code></td><td><code>%s</code></td><td>%s</td><td><strong>%d</strong></td><td>%d</td><td>%s</td><td>%s</td></tr>',
				esc_html( $it['name'] ),
				esc_html( $it['sku'] ),
				esc_html( (string) ( $it['ain'] ?? $it['internal_code'] ?? '' ) ),
				esc_html( (string) ( $it['gtin'] ?? '' ) ),
				(int) ( $st['sellable'] ?? 0 ),
				(int) ( $st['incoming'] ?? 0 ),
				empty( $it['ready'] ) ? esc_html( 'wymiary/waga: ' . implode( ', ', (array) $it['missing'] ) ) : '-',
				$this->listing_cell( $seller, (string) $it['sku'], strtoupper( (string) ( $it['ain'] ?? $it['internal_code'] ?? '' ) ) )
			);
		}
		echo '</tbody></table>';
	}

	/** Link to the existing listing, or a button that creates a draft one. */
	private function listing_cell( string $seller, string $sku, string $ain = '' ): string {
		$id = Ace_Hub_Ain::product_id( $seller, $ain );
		if ( ! $id && ! Ace_Hub_Ain::valid( $sku ) ) {
			$id = function_exists( 'wc_get_product_id_by_sku' ) ? wc_get_product_id_by_sku( $sku ) : 0;
		}
		if ( $id ) {
			$owner = Ace_Hub_Vault::seller_of_product( $id );
			if ( '' !== $owner && $owner !== $seller ) {
				return '<span style="color:#d93025">SKU zajęty przez innego sprzedawcę</span>';
			}
			return '<a href="' . esc_url( get_edit_post_link( $id, 'raw' ) ) . '">Jest w sklepie – edytuj</a>';
		}
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0"><input type="hidden" name="action" value="ace_hub_listing"><input type="hidden" name="seller" value="' . esc_attr( $seller ) . '"><input type="hidden" name="sku" value="' . esc_attr( $sku ) . '">'
			. wp_nonce_field( 'ace_hub_listing', '_wpnonce', true, false ) . '<button type="submit" class="button button-primary">Utwórz ofertę</button></form>';
	}

	/** Approved listings waiting to go live, a button to publish them now, and the optional automatic mode. */
	private function publish_box(): void {
		$items = array();
		foreach ( Ace_Hub_Vault::keys() as $seller => $key ) {
			$res = Ace_Hub_Client::listings( $key );
			foreach ( ( ! is_wp_error( $res ) && 200 === $res[0] ) ? (array) ( $res[1]['items'] ?? array() ) : array() as $it ) {
				$it['seller'] = (string) ( Ace_Hub_Vault::get( (string) $seller )['org_name'] ?? $seller );
				$items[]      = $it;
			}
		}
		echo '<h2 style="margin-top:24px">Oferty zatwierdzone przez 2ACE (wszyscy sprzedawcy)</h2>';
		if ( ! $items ) {
			echo '<p>Brak ofert gotowych do publikacji. Oferta pojawi się tu, gdy 2ACE ją zatwierdzi i towar zostanie przyjęty do magazynu.</p>';
		} else {
			echo '<ul style="list-style:disc;margin-left:20px">';
			foreach ( $items as $it ) {
				printf( '<li><strong>%s</strong> (%s) – %s</li>', esc_html( (string) $it['title'] ), esc_html( (string) $it['sku'] ), esc_html( (string) $it['seller'] ) );
			}
			echo '</ul>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ace_hub_publish">' . wp_nonce_field( 'ace_hub_publish', '_wpnonce', true, false );
			echo '<button type="submit" class="button button-primary">Opublikuj teraz</button></form>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:10px"><input type="hidden" name="action" value="ace_hub_auto">' . wp_nonce_field( 'ace_hub_auto', '_wpnonce', true, false );
		printf( '<label><input type="checkbox" name="auto" value="1" %s> Publikuj automatycznie co 5 minut</label> ', checked( (bool) get_option( Ace_Hub_Publisher::AUTO ), true, false ) );
		echo '<button type="submit" class="button">Zapisz</button></form>';
	}

	/** Orders and messages that need the shop admin's attention. */
	private function problems_box(): void {
		$list = Ace_Hub_Orders::problems();
		if ( ! $list ) {
			return;
		}
		echo '<h2 style="margin-top:24px;color:#d93025">Wymaga uwagi</h2><table class="widefat striped" style="max-width:900px"><tbody>';
		foreach ( array_slice( $list, 0, 15 ) as $p ) {
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $p['at'] ) ) . '</td><td><strong>' . esc_html( (string) $p['ref'] ) . '</strong></td><td>' . esc_html( (string) $p['msg'] ) . '</td><td>';
			if ( 'order' === $p['kind'] && ! empty( $p['order'] ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ace_hub_retry"><input type="hidden" name="order" value="' . (int) $p['order'] . '">' . wp_nonce_field( 'ace_hub_retry', '_wpnonce', true, false ) . '<button class="button" type="submit">Spróbuj ponownie</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px"><input type="hidden" name="action" value="ace_hub_clear">' . wp_nonce_field( 'ace_hub_clear', '_wpnonce', true, false ) . '<button class="button" type="submit">Wyczyść listę</button></form>';
	}

	/** When the last synchronisation ran, and a button to run it now. */
	private function sync_box(): void {
		$last = (int) get_option( Ace_Hub_Sync::LAST, 0 );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:16px"><input type="hidden" name="action" value="ace_hub_sync">' . wp_nonce_field( 'ace_hub_sync', '_wpnonce', true, false );
		printf( 'Stany magazynowe i zamówienia synchronizują się automatycznie co 5 minut. Ostatnio: %s. ', $last ? esc_html( wp_date( 'Y-m-d H:i', $last ) ) : 'jeszcze nie' );
		echo '<button class="button" type="submit">Synchronizuj teraz</button></form>';
	}
}

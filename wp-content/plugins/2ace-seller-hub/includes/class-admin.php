<?php
defined( 'ABSPATH' ) || exit;

/** WooCommerce > 2ACE Fulfilment: enter the pairing code, see the connection, disconnect. Administrators only. */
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
	}

	public function menu(): void {
		add_submenu_page( 'woocommerce', '2ACE Fulfilment', '2ACE Fulfilment', self::CAP, 'ace-hub', array( $this, 'page' ) );
	}

	private function back( string $kind, string $msg ): void {
		set_transient( 'ace_hub_notice_' . get_current_user_id(), array( $kind, $msg ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=ace-hub' ) );
		exit;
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
		$res = Ace_Hub_Client::pair( $code, (string) get_current_user_id(), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		if ( is_wp_error( $res ) || 200 !== $res[0] || empty( $res[1]['api_key'] ) ) {
			$this->back( 'error', Ace_Hub_Client::message( $res ) );
		}
		Ace_Hub_Vault::save(
			(string) $res[1]['api_key'],
			array(
				'connection_id' => (string) ( $res[1]['connection_id'] ?? '' ),
				'org_name'      => (string) ( $res[1]['org']['name'] ?? '' ),
				'fulfil_mode'   => (string) ( $res[1]['fulfil_mode'] ?? '' ),
				'key_prefix'    => substr( (string) $res[1]['api_key'], 0, 20 ),
			)
		);
		$this->back( 'success', 'Sklep został połączony z 2ACE.' );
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
		$sku = isset( $_POST['sku'] ) ? preg_replace( '/[^0-9A-Za-z._-]/', '', wp_unslash( $_POST['sku'] ) ) : '';
		if ( '' === $sku ) {
			$this->back( 'error', 'Brak SKU.' );
		}
		if ( wc_get_product_id_by_sku( $sku ) ) {
			$this->back( 'error', 'Produkt o tym SKU już istnieje w sklepie.' );
		}
		$res = Ace_Hub_Client::product( Ace_Hub_Vault::key(), $sku );
		if ( is_wp_error( $res ) || 200 !== $res[0] || empty( $res[1]['sku'] ) ) {
			$this->back( 'error', Ace_Hub_Client::message( $res ) );
		}
		$it = $res[1];
		$st = Ace_Hub_Client::stock( Ace_Hub_Vault::key(), $sku );
		$sellable = ( ! is_wp_error( $st ) && 200 === $st[0] && isset( $st[1]['items'][0]['sellable'] ) ) ? max( 0, (int) $st[1]['items'][0]['sellable'] ) : 0;

		$p = new WC_Product_Simple();
		$p->set_name( sanitize_text_field( $it['name'] ) );
		$p->set_sku( $sku );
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
		update_post_meta( $id, '_ace_hub_sku', $sku );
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
		$o  = $id ? wc_get_order( $id ) : null;
		if ( $o ) {
			$o->delete_meta_data( '_ace_order_error' );
			$o->save();
			Ace_Hub_Orders::push( $id );
			$o = wc_get_order( $id );
			$this->back( $o && $o->get_meta( '_ace_order_ref' ) ? 'success' : 'error', $o && $o->get_meta( '_ace_order_ref' ) ? 'Zamówienie przekazano do 2ACE.' : 'Nadal nie udało się przekazać zamówienia: ' . (string) ( $o ? $o->get_meta( '_ace_order_error' ) : '' ) );
		}
		$this->back( 'error', 'Nie znaleziono zamówienia.' );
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
		Ace_Hub_Vault::forget();
		$this->back( 'success', 'Rozłączono. Aby połączyć ponownie, poproś 2ACE o nowy kod.' );
	}

	public function page(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Brak uprawnień.' );
		}
		$conn   = Ace_Hub_Vault::get();
		$notice = get_transient( 'ace_hub_notice_' . get_current_user_id() );
		delete_transient( 'ace_hub_notice_' . get_current_user_id() );
		echo '<div class="wrap"><h1>2ACE Fulfilment</h1>';
		if ( is_array( $notice ) ) {
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}
		if ( empty( $conn['key'] ) ) {
			echo '<p>Połącz sklep z magazynem 2ACE. Kod otrzymasz od 2ACE; jest ważny 72 godziny i działa jeden raz.</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="ace_hub_pair">';
			wp_nonce_field( 'ace_hub_pair' );
			echo '<p><input type="text" name="code" class="regular-text code" placeholder="ABCD-EFGH-JKMN" autocomplete="off" required maxlength="20"> ';
			submit_button( 'Połącz', 'primary', 'submit', false );
			echo '</p></form></div>';
			return;
		}
		$live = Ace_Hub_Client::connection( Ace_Hub_Vault::key() );
		$ok   = ! is_wp_error( $live ) && 200 === $live[0];
		echo '<table class="widefat striped" style="max-width:640px"><tbody>';
		printf( '<tr><th>Klient 2ACE</th><td>%s</td></tr>', esc_html( $conn['org_name'] ?? '' ) );
		printf( '<tr><th>Status</th><td>%s</td></tr>', $ok ? '<span style="color:#1a7f37;font-weight:600">Połączono</span>' : '<span style="color:#d93025;font-weight:600">' . esc_html( Ace_Hub_Client::message( $live ) ) . '</span>' );
		if ( $ok ) {
			printf( '<tr><th>Konto klienta</th><td>%s</td></tr>', esc_html( (string) ( $live[1]['org_status'] ?? '' ) ) );
			printf( '<tr><th>Tryb realizacji</th><td>%s</td></tr>', esc_html( (string) ( $live[1]['fulfil_mode'] ?? '' ) ) );
		}
		printf( '<tr><th>Klucz</th><td><code>%s…</code></td></tr>', esc_html( $conn['key_prefix'] ?? '' ) );
		printf( '<tr><th>Połączono</th><td>%s</td></tr>', esc_html( wp_date( 'Y-m-d H:i', (int) ( $conn['paired_at'] ?? 0 ) ) ) );
		echo '</tbody></table>';
		if ( Ace_Hub_Events::waiting() ) {
			printf( '<p style="color:#d93025">Wiadomości do 2ACE czekające na wysłanie: %d (zostaną ponowione automatycznie).</p>', (int) Ace_Hub_Events::waiting() );
		}
		$this->problems_box();
		if ( $ok ) {
			$this->sync_box();
			$this->publish_box();
			$this->stock_table();
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:24px">';
		echo '<input type="hidden" name="action" value="ace_hub_disconnect">';
		wp_nonce_field( 'ace_hub_disconnect' );
		submit_button( 'Rozłącz', 'secondary', 'submit', false );
		echo '</form></div>';
	}

	/** Read-only list: the customer's products in the 2ACE warehouse and what can be sold now. */
	private function stock_table(): void {
		$key = Ace_Hub_Vault::key();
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
		echo '<table class="widefat striped"><thead><tr><th>Produkt</th><th>SKU</th><th>GTIN</th><th>Do sprzedaży</th><th>W drodze</th><th>Wymaga uzupełnienia</th><th>Oferta w sklepie</th></tr></thead><tbody>';
		foreach ( $items as $it ) {
			$st = $by[ $it['sku'] ] ?? array();
			printf(
				'<tr><td>%s</td><td><code>%s</code></td><td>%s</td><td><strong>%d</strong></td><td>%d</td><td>%s</td><td>%s</td></tr>',
				esc_html( $it['name'] ),
				esc_html( $it['sku'] ),
				esc_html( (string) ( $it['gtin'] ?? '' ) ),
				(int) ( $st['sellable'] ?? 0 ),
				(int) ( $st['incoming'] ?? 0 ),
				empty( $it['ready'] ) ? esc_html( 'wymiary/waga: ' . implode( ', ', (array) $it['missing'] ) ) : '-',
				$this->listing_cell( (string) $it['sku'] )
			);
		}
		echo '</tbody></table>';
	}

	/** Link to the existing listing, or a button that creates a draft one. */
	private function listing_cell( string $sku ): string {
		$id = function_exists( 'wc_get_product_id_by_sku' ) ? wc_get_product_id_by_sku( $sku ) : 0;
		if ( $id ) {
			return '<a href="' . esc_url( get_edit_post_link( $id, 'raw' ) ) . '">Jest w sklepie – edytuj</a>';
		}
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:0"><input type="hidden" name="action" value="ace_hub_listing"><input type="hidden" name="sku" value="' . esc_attr( $sku ) . '">'
			. wp_nonce_field( 'ace_hub_listing', '_wpnonce', true, false ) . '<button type="submit" class="button button-primary">Utwórz ofertę</button></form>';
	}

	/** Approved listings waiting to go live, a button to publish them now, and the optional automatic mode. */
	private function publish_box(): void {
		$res   = Ace_Hub_Client::listings( Ace_Hub_Vault::key() );
		$items = ( ! is_wp_error( $res ) && 200 === $res[0] ) ? (array) ( $res[1]['items'] ?? array() ) : array();
		echo '<h2 style="margin-top:24px">Oferty zatwierdzone przez 2ACE</h2>';
		if ( ! $items ) {
			echo '<p>Brak ofert gotowych do publikacji. Oferta pojawi się tu, gdy 2ACE ją zatwierdzi i towar zostanie przyjęty do magazynu.</p>';
		} else {
			echo '<ul style="list-style:disc;margin-left:20px">';
			foreach ( $items as $it ) {
				printf( '<li><strong>%s</strong> (%s)</li>', esc_html( (string) $it['title'] ), esc_html( (string) $it['sku'] ) );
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

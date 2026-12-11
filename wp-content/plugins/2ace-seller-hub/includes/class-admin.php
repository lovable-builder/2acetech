<?php
defined( 'ABSPATH' ) || exit;

/** WooCommerce > 2ACE Fulfilment: enter the pairing code, see the connection, disconnect. Administrators only. */
class Ace_Hub_Admin {
	const CAP = 'manage_woocommerce';

	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_ace_hub_pair', array( $this, 'pair' ) );
		add_action( 'admin_post_ace_hub_disconnect', array( $this, 'disconnect' ) );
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
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:16px">';
		echo '<input type="hidden" name="action" value="ace_hub_disconnect">';
		wp_nonce_field( 'ace_hub_disconnect' );
		submit_button( 'Rozłącz', 'secondary', 'submit', false );
		echo '</form></div>';
	}
}

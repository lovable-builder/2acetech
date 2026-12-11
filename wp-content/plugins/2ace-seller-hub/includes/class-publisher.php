<?php
defined( 'ABSPATH' ) || exit;

/**
 * Turns listings that 2ACE approved (and whose stock is checked in) into published WooCommerce products, then confirms to 2ACE.
 * An existing product with the same SKU (for example a draft made with "Utwórz ofertę") is updated, never duplicated.
 */
class Ace_Hub_Publisher {
	const CRON = 'ace_hub_cron';
	const AUTO = 'ace_hub_auto';

	/** Price rounded up to .99 like the rest of the shop (59.99 stays, 60.00 becomes 60.99). */
	public static function price( float $p ): string {
		return number_format( ceil( $p - 0.99 ) + 0.99, 2, '.', '' );
	}

	/** @return array [ published (int), errors (string[]) ] */
	public static function run(): array {
		$done   = 0;
		$errors = array();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			return array( 0, array( 'WooCommerce nie jest aktywny.' ) );
		}
		$key = Ace_Hub_Vault::key();
		if ( '' === $key ) {
			return array( 0, array( 'Sklep nie jest połączony z 2ACE.' ) );
		}
		$res = Ace_Hub_Client::listings( $key );
		if ( is_wp_error( $res ) || 200 !== $res[0] ) {
			return array( 0, array( Ace_Hub_Client::message( $res ) ) );
		}
		foreach ( (array) ( $res[1]['items'] ?? array() ) as $it ) {
			$r = self::publish_one( $key, (array) $it );
			if ( is_string( $r ) ) {
				$errors[] = ( $it['sku'] ?? '?' ) . ': ' . $r;
			} else {
				++$done;
			}
		}
		return array( $done, $errors );
	}

	/** @return int|string Product id, or an error text. */
	private static function publish_one( string $key, array $it ) {
		$sku = (string) ( $it['sku'] ?? '' );
		if ( '' === $sku || empty( $it['id'] ) || empty( $it['title'] ) ) {
			return 'niepełne dane oferty';
		}
		$existing = wc_get_product_id_by_sku( $sku );
		$product  = $existing ? wc_get_product( $existing ) : new WC_Product_Simple();
		if ( ! $product || ! $product->is_type( 'simple' ) ) {
			return 'produkt o tym SKU nie jest prostym produktem';
		}
		$product->set_name( sanitize_text_field( $it['title'] ) );
		$product->set_sku( $sku );
		$product->set_description( self::description( $it ) );
		$product->set_short_description( self::bullets( $it ) );
		$product->set_regular_price( self::price( (float) $it['price_pln'] ) );
		$product->set_sale_price( '' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( self::sellable( $key, $sku ) );
		$product->set_status( 'publish' );
		if ( ! empty( $it['weight_g'] ) ) {
			$product->set_weight( (string) ( (float) $it['weight_g'] / 1000 ) );
		}
		if ( ! empty( $it['length_cm'] ) && ! empty( $it['width_cm'] ) && ! empty( $it['height_cm'] ) ) {
			$product->set_length( (string) $it['length_cm'] );
			$product->set_width( (string) $it['width_cm'] );
			$product->set_height( (string) $it['height_cm'] );
		}
		if ( ! empty( $it['gtin'] ) && method_exists( $product, 'set_global_unique_id' ) ) {
			try {
				$product->set_global_unique_id( sanitize_text_field( $it['gtin'] ) );
			} catch ( Exception $e ) {
				unset( $e ); // a duplicate GTIN must not stop the listing
			}
		}
		$cat = self::category( (array) ( $it['category'] ?? array() ) );
		if ( $cat ) {
			$product->set_category_ids( array( $cat ) );
		}
		$tags = array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $it['tags'] ?? array() ) ) ) );
		Ace_Hub_Events::$busy = true;
		try {
			$id = $product->save();
		} catch ( Exception $e ) {
			Ace_Hub_Events::$busy = false;
			return 'nie udało się zapisać: ' . $e->getMessage();
		}
		Ace_Hub_Events::$busy = false;
		if ( ! $id ) {
			return 'nie udało się zapisać produktu';
		}
		if ( $tags ) {
			wp_set_object_terms( $id, $tags, 'product_tag' );
		}
		if ( ! empty( $it['brand'] ) && taxonomy_exists( 'product_brand' ) ) {
			wp_set_object_terms( $id, sanitize_text_field( $it['brand'] ), 'product_brand' );
		}
		self::photos( $id, $sku, (array) ( $it['photo_urls'] ?? array() ) );
		update_post_meta( $id, '_ace_hub_sku', $sku );
		update_post_meta( $id, '_ace_hub_listing', sanitize_text_field( $it['id'] ) );
		$ok = Ace_Hub_Client::listing_published( $key, (string) $it['id'], (string) $id );
		if ( is_wp_error( $ok ) || 200 !== $ok[0] ) {
			return 'opublikowano w sklepie, ale 2ACE nie potwierdziło (zostanie ponowione)';
		}
		return (int) $id;
	}

	private static function description( array $it ): string {
		$h = '<p>' . esc_html( (string) ( $it['intro'] ?? '' ) ) . '</p>';
		if ( ! empty( $it['features'] ) ) {
			$h .= '<h3>Najważniejsze cechy</h3><ul>';
			foreach ( (array) $it['features'] as $f ) {
				$h .= '<li>' . esc_html( (string) $f ) . '</li>';
			}
			$h .= '</ul>';
		}
		if ( ! empty( $it['spec_rows'] ) ) {
			$h .= '<h3>Specyfikacja</h3><table><tbody>';
			foreach ( (array) $it['spec_rows'] as $r ) {
				$h .= '<tr><th>' . esc_html( (string) ( $r[0] ?? '' ) ) . '</th><td>' . esc_html( (string) ( $r[1] ?? '' ) ) . '</td></tr>';
			}
			$h .= '</tbody></table>';
		}
		return $h;
	}

	private static function bullets( array $it ): string {
		$h = '<ul>';
		foreach ( (array) ( $it['bullets'] ?? array() ) as $b ) {
			$h .= '<li>' . esc_html( (string) $b ) . '</li>';
		}
		return $h . '</ul>';
	}

	private static function sellable( string $key, string $sku ): int {
		$st = Ace_Hub_Client::stock( $key, $sku );
		return ( ! is_wp_error( $st ) && 200 === $st[0] && isset( $st[1]['items'][0]['sellable'] ) ) ? max( 0, (int) $st[1]['items'][0]['sellable'] ) : 0;
	}

	/** Finds or creates the category path (up to 3 levels); returns the id of the deepest term. */
	private static function category( array $path ): int {
		$parent = 0;
		foreach ( array_slice( array_values( array_filter( array_map( 'trim', $path ) ) ), 0, 3 ) as $name ) {
			$found = term_exists( $name, 'product_cat', $parent );
			if ( ! $found ) {
				$found = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) );
			}
			if ( is_wp_error( $found ) ) {
				return $parent;
			}
			$parent = (int) ( is_array( $found ) ? $found['term_id'] : $found );
		}
		return $parent;
	}

	/** Downloads the photos (links valid one hour): the first is the main photo, the rest the gallery. At most 5. */
	private static function photos( int $post_id, string $sku, array $urls ): void {
		if ( ! $urls ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$ids = array();
		foreach ( array_slice( $urls, 0, 5 ) as $i => $url ) {
			$tmp = download_url( (string) $url, 60 );
			if ( is_wp_error( $tmp ) ) {
				continue;
			}
			$aid = media_handle_sideload( array( 'name' => sanitize_file_name( $sku . '-' . ( $i + 1 ) . '.jpg' ), 'tmp_name' => $tmp ), $post_id );
			if ( is_wp_error( $aid ) ) {
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				continue;
			}
			$ids[] = (int) $aid;
		}
		if ( $ids ) {
			set_post_thumbnail( $post_id, array_shift( $ids ) );
			update_post_meta( $post_id, '_product_image_gallery', implode( ',', $ids ) );
		}
	}

	/* ---- automatic publishing (optional, off by default) ---- */

	public static function schedules( $s ) {
		$s['ace_hub_5min'] = array( 'interval' => 300, 'display' => 'Co 5 minut (2ACE)' );
		return $s;
	}

	public static function cron(): void {
		if ( get_option( self::AUTO ) ) {
			self::run();
		}
	}

	public static function sync_cron(): void {
		$on = (bool) get_option( self::AUTO );
		$ts = wp_next_scheduled( self::CRON );
		if ( $on && ! $ts ) {
			wp_schedule_event( time() + 60, 'ace_hub_5min', self::CRON );
		} elseif ( ! $on && $ts ) {
			wp_unschedule_event( $ts, self::CRON );
		}
	}
}

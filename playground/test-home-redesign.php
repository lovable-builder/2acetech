<?php
// Test: electroprime-style home (top grid, product cards, "Polecane produkty" with tabs, photo tiles, editable texts).
// Writes /playground/_home-redesign-result.json
$out = array();
try {
	$img = function ( $name ) {
		$im = imagecreatetruecolor( 300, 300 ); imagefill( $im, 0, 0, imagecolorallocate( $im, 200, 30, 30 ) );
		$up = wp_upload_dir(); $f = $up['path'] . "/$name.png"; imagepng( $im, $f );
		$id = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit' ), $f );
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $f ) );
		return $id;
	};
	$toys = wp_insert_term( 'Zabawki i gry', 'product_cat' )['term_id'];
	$mk = function ( $name, $price, $cat ) use ( $img ) {
		$p = new WC_Product_Simple(); $p->set_name( $name ); $p->set_status( 'publish' ); $p->set_regular_price( $price );
		$p->set_category_ids( array( $cat ) ); $p->set_image_id( $img( sanitize_title( $name ) ) ); return $p->save();
	};
	$ids = array();
	foreach ( array( 'Klocki', 'Puzzle', 'Lalka', 'Auto', 'Piłka', 'Gra' ) as $i => $n ) { $ids[] = $mk( $n, 50 + $i * 10, $toys ); }

	// Default order: tabbed section on, plain featured rail off.
	$order = ace_home_order();
	$out['1: showcase in default order, featured rail not'] = in_array( 'showcase', $order, true ) && ! in_array( 'featured', $order, true );

	// Showcase: no real savings and no sales -> only "Dla Ciebie" and "Nowości".
	// Calm default (design audit 2026-12-24): one full-width grid, 8 products, no side column, no tabs.
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['2a: calm default: full-width grid, no side column, no tabs, link to the shop'] = false !== strpos( $h, 'showcase--full' ) && false === strpos( $h, 'tallcard' ) && false === strpos( $h, 'role="tablist"' ) && false !== strpos( $h, 'Zobacz wszystkie' );
	$out['2a: calm default: at most 8 products'] = substr_count( $h, 'class="pcard ' ) <= 8 && substr_count( $h, 'class="pcard ' ) >= 5;
	// The old layout is still available behind the two switches.
	set_theme_mod( 'ace_show_side', true ); set_theme_mod( 'ace_show_tabs', true );
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['2: showcase renders with grid and newest'] = false !== strpos( $h, 'showcase__grid' ) && false !== strpos( $h, 'Najnowsze produkty' ) && false !== strpos( $h, 'tallcard' );
	$out['2: tabs Dla Ciebie + Nowości'] = false !== strpos( $h, '>Dla Ciebie<' ) && false !== strpos( $h, '>Nowości<' );
	$out['2: no Promocje tab without a real saving'] = false === strpos( $h, '>Promocje<' );
	$out['2: no Bestsellery tab without sales'] = false === strpos( $h, '>Bestsellery<' );
	$out['2: first tab filled up (mix) to several products'] = substr_count( explode( 'role="tabpanel"', $h )[1] ?? '', 'class="pcard ' ) >= 5;

	// A sold product makes "Bestsellery" appear.
	update_post_meta( $ids[0], 'total_sales', 3 ); wc_delete_product_transients( $ids[0] );
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['3: Bestsellery tab once something has sold'] = false !== strpos( $h, '>Bestsellery<' );

	// Editable texts; an empty field goes back to the default.
	set_theme_mod( 'ace_txt_show', 'Hity sezonu' ); set_theme_mod( 'ace_txt_tab_mix', 'Wybrane' ); set_theme_mod( 'ace_txt_newest', '' );
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['4: custom heading and tab name used'] = false !== strpos( $h, 'Hity sezonu' ) && false !== strpos( $h, '>Wybrane<' );
	$out['4: empty field falls back to default'] = false !== strpos( $h, 'Najnowsze produkty' );
	set_theme_mod( 'ace_txt_cats', 'Działy' );
	ob_start(); get_template_part( 'template-parts/top-bento' ); $top = ob_get_clean();
	$out['4: top grid heading editable'] = false !== strpos( $top, 'Działy' ) && false !== strpos( $top, 'Polecamy w tym tygodniu' );

	// Customizer fields exist.
	require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
	$wpc = new WP_Customize_Manager(); do_action( 'customize_register', $wpc );
	$need = array_merge( array_keys( ace_bento_text_defaults() ), array( 'ace_top_layout', 'ace_spot_product', 'ace_show_product', 'ace_show_title' ) );
	$miss = array_filter( $need, function ( $k ) use ( $wpc ) { return ! $wpc->get_control( $k ); } );
	$out['5: all Customizer fields registered'] = ! $miss;
	if ( $miss ) { $out['5: missing'] = implode( ',', $miss ); }

	// Photo tiles: three, the toys one with a real product photo.
	$p = ace_promos();
	$out['6: three photo tiles by default'] = 3 === count( $p );
	$out['6: toys tile uses a product photo'] = ! empty( $p[0]['photo'] );
	ob_start(); ace_render_home_section( 'promos' ); $t = ob_get_clean();
	$out['6: tiles markup'] = false !== strpos( $t, 'promos--n3' ) && false !== strpos( $t, 'promo--photo' );

	// Card: no deal pill without a real saving.
	ob_start(); ace_product_card( wc_get_product( $ids[1] ) ); $c = ob_get_clean();
	$out['7: plain card: big price, no pill'] = false !== strpos( $c, 'bigprice' ) && false === strpos( $c, 'dealpill' );
} catch ( Throwable $e ) { $out['ERROR'] = $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine(); }
file_put_contents( '/playground/_home-redesign-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );

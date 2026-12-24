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

	// Showcase, bento default (design audit 2026-12-24, section 7): tall card + grid + band, no repeats.
	foreach ( array( 'Kabel', 'Lampka', 'Kubek', 'Mysz', 'Taśma', 'Ładowarka' ) as $i => $n ) { $ids[] = $mk( $n, 30 + $i * 5, $toys ); }
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['2b: bento: tall card, cards and band'] = false !== strpos( $h, 'bento-show' ) && false !== strpos( $h, 'tallcard--calm' ) && false !== strpos( $h, 'bento-band' ) && false !== strpos( $h, 'Zobacz wszystkie' );
	preg_match_all( '~<a class="(?:tallcard[^"]*|bento-band__item)" href="([^"]+)"~', $h, $m1 );
	preg_match_all( '~<article class="pcard[^"]*">.*?<a class="pcard__media" href="([^"]+)"~s', $h, $m2 );
	$links = array_merge( $m1[1], $m2[1] );
	$out['2b: bento: no product twice'] = count( $links ) >= 9 && count( $links ) === count( array_unique( $links ) );
	$out['2b: bento: no empty stars'] = false === strpos( $h, '(0)' );
	$out['2b: band default texts are Polish'] = false !== strpos( $h, 'Zobacz kolekcję' ) && false !== strpos( $h, 'Zabawki i gry' );
	set_theme_mod( 'ace_band_on', false );
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['2b: band can be switched off'] = false !== strpos( $h, 'bento-show--noband' ) && false === strpos( $h, 'bento-band__item' );
	set_theme_mod( 'ace_band_on', true );
	// Too few products: the plain grid.
	foreach ( array_slice( $ids, 4 ) as $id ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) ); }
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['2c: under 5 grid products: plain grid, no bento'] = false === strpos( $h, 'bento-show' ) && false !== strpos( $h, 'showcase--full' );
	foreach ( array_slice( $ids, 4 ) as $id ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) ); }

	// Plain grid layout.
	set_theme_mod( 'ace_showcase_layout', 'grid' );
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['2a: grid: full-width grid, no tall card, no tabs, link to the shop'] = false !== strpos( $h, 'showcase--full' ) && false === strpos( $h, 'tallcard' ) && false === strpos( $h, 'role="tablist"' ) && false !== strpos( $h, 'Zobacz wszystkie' );
	$out['2a: grid: at most 8 products'] = substr_count( $h, 'class="pcard ' ) <= 8 && substr_count( $h, 'class="pcard ' ) >= 5;
	// Tabs stay available behind the switch.
	set_theme_mod( 'ace_show_tabs', true );
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['2: tabs Dla Ciebie + Nowości'] = false !== strpos( $h, '>Dla Ciebie<' ) && false !== strpos( $h, '>Nowości<' );
	$out['2: no Promocje tab without a real saving'] = false === strpos( $h, '>Promocje<' );
	$out['2: no Bestsellery tab without sales'] = false === strpos( $h, '>Bestsellery<' );
	$out['2: first tab filled up (mix) to several products'] = substr_count( explode( 'role="tabpanel"', $h )[1] ?? '', 'class="pcard ' ) >= 5;

	// A sold product makes "Bestsellery" appear.
	update_post_meta( $ids[0], 'total_sales', 3 ); wc_delete_product_transients( $ids[0] );
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['3: Bestsellery tab once something has sold'] = false !== strpos( $h, '>Bestsellery<' );

	// Editable texts; an empty field goes back to the default.
	set_theme_mod( 'ace_txt_show', 'Hity sezonu' ); set_theme_mod( 'ace_txt_tab_mix', 'Wybrane' );
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['4: custom heading and tab name used'] = false !== strpos( $h, 'Hity sezonu' ) && false !== strpos( $h, '>Wybrane<' );
	set_theme_mod( 'ace_txt_show', '' );
	ob_start(); ace_render_home_section( 'showcase' ); $h = ob_get_clean();
	$out['4: empty field falls back to default'] = false !== strpos( $h, '>' . ace_bento_text_defaults()['ace_txt_show'] . '<' );
	set_theme_mod( 'ace_txt_cats', 'Działy' );
	ob_start(); get_template_part( 'template-parts/top-bento' ); $top = ob_get_clean();
	$out['4: top grid heading editable'] = false !== strpos( $top, 'Działy' ) && false !== strpos( $top, 'Polecamy w tym tygodniu' );

	// Customizer fields exist.
	require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
	$wpc = new WP_Customize_Manager(); do_action( 'customize_register', $wpc );
	$need = array_merge( array_keys( ace_bento_text_defaults() ), array( 'ace_top_layout', 'ace_spot_product', 'ace_show_product', 'ace_show_title', 'ace_showcase_layout', 'ace_show_image', 'ace_band_on', 'ace_band_image', 'ace_band_title', 'ace_band_cat', 'ace_band_p1', 'ace_band_p3' ) );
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

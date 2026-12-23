<?php
// Test: redesign phase 1. Shop FAQ + FAQPage data, category FAQs on products, Omnibus lowest price,
// index hygiene (no author sitemap, no tag sitemap, tag pages noindex), service hours in the header.
// Writes /playground/_phase1-result.json
$out = array();
try {
	ace_catalog_install();
	// 1. Shop FAQ.
	$html = do_shortcode( '[ace_faq]' );
	$out['1: five sections'] = 5 === substr_count( $html, '<h2 id=' );
	preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $m );
	$j = json_decode( $m[1] ?? '', true );
	$out['1: FAQPage data'] = 'FAQPage' === ( $j['@type'] ?? '' ) && count( $j['mainEntity'] ) >= 15;
	$out['1: answers are plain text in the data'] = false === strpos( $m[1], '<a ' ) && false === strpos( $m[1], '&amp;' );
	$out['1: links to the legal pages'] = false !== strpos( $html, '/zwroty-i-odstapienie/' ) && false !== strpos( $html, '/reklamacje/' );

	// 2. Product FAQs.
	$light = get_term_by( 'name', 'Oświetlenie', 'product_cat' );
	$p = new WC_Product_Simple(); $p->set_name( 'Lampa' ); $p->set_status( 'publish' ); $p->set_regular_price( '100' ); $p->set_category_ids( array( $light->term_id ) ); $pid = $p->save();
	$items = ace_faq_items( wc_get_product( $pid ) );
	$out['2: lighting product gets lighting questions'] = false !== strpos( $items[0][0], 'elektryk' );
	$out['2: plus shop questions'] = count( $items ) === 5;
	$own = new WC_Product_Simple(); $own->set_name( 'Własne' ); $own->set_status( 'publish' ); $own->set_regular_price( '10' ); $own->update_meta_data( '_ace_faq', "Czy pasuje <b>tu</b>?\nTak & dobrze." ); $oid = $own->save();
	$oi = ace_faq_items( wc_get_product( $oid ) );
	$out['2: own questions win, answer escaped'] = 1 === count( $oi ) && 'Tak &amp; dobrze.' === $oi[0][1];
	ob_start(); $GLOBALS['product'] = wc_get_product( $pid ); ace_faq_tab(); $tab = ob_get_clean();
	$out['2: tab renders links'] = false !== strpos( $tab, '<a href=' ) && false !== strpos( $tab, '<details>' );
	$out['2: product schema'] = false !== strpos( ace_faq_schema( $items ), '"FAQPage"' );

	// 3. Omnibus.
	$out['3: first save logged'] = 1 === count( (array) get_post_meta( $pid, '_ace_price_log', true ) );
	$prod = wc_get_product( $pid );
	$out['3: no label when not on sale'] = false === strpos( $prod->get_price_html(), 'omnibus' );
	update_post_meta( $pid, '_ace_price_log', array( array( time() - 40 * DAY_IN_SECONDS, 90.0 ), array( time() - 20 * DAY_IN_SECONDS, 100.0 ) ) );
	$prod = wc_get_product( $pid ); $prod->set_sale_price( '80' ); $prod->save();
	$prod = wc_get_product( $pid );
	$out['3: sale price logged'] = 80.0 === (float) end( get_post_meta( $pid, '_ace_price_log', true ) )[1];
	$out['3: lowest in 30 days before = 90 (in force until 20 days ago)'] = 90.0 === ace_omnibus_lowest( $prod );
	$out['3: label on the price'] = false !== strpos( $prod->get_price_html(), 'class="omnibus"' ) && false !== strpos( $prod->get_price_html(), '90' );
	update_post_meta( $pid, '_ace_price_log', array( array( time() - 60 * DAY_IN_SECONDS, 70.0 ), array( time() - 10 * DAY_IN_SECONDS, 100.0 ), array( time(), 80.0 ) ) );
	$out['3: price 70 in force 60-10 days ago counts'] = 70.0 === ace_omnibus_lowest( wc_get_product( $pid ) );
	delete_post_meta( $pid, '_ace_price_log' );
	$out['3: no history -> regular price'] = 100.0 === ace_omnibus_lowest( wc_get_product( $pid ) );
	// Variable product: the label follows the cheapest variation.
	$vp = new WC_Product_Variable(); $vp->set_name( 'Wariant' ); $vp->set_status( 'publish' );
	$att = new WC_Product_Attribute(); $att->set_name( 'Kolor' ); $att->set_options( array( 'A', 'B' ) ); $att->set_visible( true ); $att->set_variation( true );
	$vp->set_attributes( array( $att ) ); $vid = $vp->save();
	foreach ( array( 'A' => array( '50', '40' ), 'B' => array( '60', '' ) ) as $opt => $pr ) {
		$v = new WC_Product_Variation(); $v->set_parent_id( $vid ); $v->set_attributes( array( 'kolor' => $opt ) ); $v->set_regular_price( $pr[0] ); if ( $pr[1] ) { $v->set_sale_price( $pr[1] ); } $v->save();
	}
	WC_Product_Variable::sync( $vid );
	$out['3: variable product label'] = false !== strpos( wc_get_product( $vid )->get_price_html(), 'class="omnibus"' );
	delete_option( 'ace_omnibus_seeded' ); wp_set_current_user( 1 ); ace_omnibus_seed();
	$out['3: seed logs products without a log'] = ! empty( get_post_meta( $pid, '_ace_price_log', true ) );

	// 4. Index hygiene.
	$providers = array_keys( wp_get_sitemap_providers() );
	$out['4: no users sitemap'] = ! in_array( 'users', $providers, true );
	$out['4: products still in sitemap'] = in_array( 'posts', $providers, true );
	$tax = apply_filters( 'wp_sitemaps_taxonomies', array( 'product_cat' => 1, 'product_tag' => 1, 'product_brand' => 1 ) );
	$out['4: tags out, categories and brands in'] = ! isset( $tax['product_tag'] ) && isset( $tax['product_cat'] ) && isset( $tax['product_brand'] );

	// 5. Hours in the header.
	set_theme_mod( 'ace_hours', 'pn–pt 9:00–17:00' );
	ob_start(); get_header(); $h = ob_get_clean();
	$out['5: hours shown next to the phone'] = false !== strpos( $h, 'topbar__hours' ) && false !== strpos( $h, '9:00' );
} catch ( Throwable $e ) { $out['ERROR'] = $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine(); }
file_put_contents( '/playground/_phase1-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );

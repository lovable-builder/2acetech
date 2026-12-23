<?php
// Test: promotions. Honest saving badges (counted from the 30-day lowest price), daily deal (real sale end
// within 48 h only), [ace_promotions] page with public coupons and on-sale products.
// Writes /playground/_promotions-result.json
$out = array();
try {
	$mk = function ( $name, $reg, $sale = '', $log = null ) {
		$p = new WC_Product_Simple(); $p->set_name( $name ); $p->set_status( 'publish' ); $p->set_regular_price( $reg );
		$id = $p->save();
		if ( null !== $log ) { update_post_meta( $id, '_ace_price_log', $log ); }
		if ( '' !== $sale ) { $p = wc_get_product( $id ); $p->set_sale_price( $sale ); $p->save(); }
		return $id;
	};
	// 1. Saving.
	$a = $mk( 'Wentylator', '200', '150', array( array( time() - 60 * DAY_IN_SECONDS, 200.0 ) ) );
	$s = ace_saving( wc_get_product( $a ) );
	$out['1: saving 50 from 30-day lowest 200'] = $s && 50.0 === $s[0] && 25 === $s[2];
	$out['1: badge text'] = false !== strpos( ace_saving_badge( wc_get_product( $a ) ), '50' );
	// Fake discount: 150 for weeks, raised to 200 five days ago, then "reduced" back to 150. No saving may be announced.
	$f = $mk( 'Lampka', '200', '150', array( array( time() - 60 * DAY_IN_SECONDS, 150.0 ), array( time() - 5 * DAY_IN_SECONDS, 200.0 ) ) );
	$out['1: no saving when price is not below the 30-day lowest'] = null === ace_saving( wc_get_product( $f ) );
	ob_start(); ace_product_card( wc_get_product( $f ) ); $card = ob_get_clean();
	$out['1: no sale badge on a fake discount'] = false === strpos( $card, 'badge--sale' ) && false === strpos( $card, 'dealpill' );
	ob_start(); ace_product_card( wc_get_product( $a ) ); $card = ob_get_clean();
	$out['1: real discount card shows the amount'] = false !== strpos( $card, 'class="dealpill"' ) && false !== strpos( $card, '50' );
	$n = $mk( 'Zwykły', '99' );
	$out['1: no saving when not on sale'] = null === ace_saving( wc_get_product( $n ) );
	ob_start(); $GLOBALS['product'] = wc_get_product( $a ); ace_single_saving(); $line = ob_get_clean();
	$out['1: product page line'] = false !== strpos( $line, 'class="saving"' ) && false !== strpos( $line, '25' );

	// 2. Daily deal.
	$out['2: none ticked -> nothing'] = null === ace_daily_product();
	$d = wc_get_product( $a ); $d->update_meta_data( '_ace_daily', 'yes' ); $d->save();
	$out['2: ticked but no end date -> nothing'] = null === ace_daily_product();
	$d = wc_get_product( $a ); $d->set_date_on_sale_to( time() + 5 * DAY_IN_SECONDS ); $d->save();
	$out['2: end in 5 days -> not a daily deal'] = null === ace_daily_product();
	$d = wc_get_product( $a ); $d->set_date_on_sale_to( time() + 10 * HOUR_IN_SECONDS ); $d->save();
	$daily = ace_daily_product();
	$out['2: end in 10 h -> daily deal'] = $daily && $a === $daily->get_id();
	ob_start(); get_template_part( 'template-parts/daily' ); $dh = ob_get_clean();
	$out['2: block renders with countdown to the real end'] = false !== strpos( $dh, 'class="daily"' ) && false !== strpos( $dh, gmdate( 'Y-m-d', ace_daily_end( $daily ) ) );
	ob_start(); ace_render_home_section( 'deal' ); $home = ob_get_clean();
	$out['2: shown on the homepage before the deal'] = false !== strpos( $home, 'class="daily"' );

	// 3. Promotions page.
	$c = new WC_Coupon(); $c->set_code( 'zima10' ); $c->set_discount_type( 'percent' ); $c->set_amount( 10 ); $c->set_minimum_amount( 100 ); $c->set_description( 'Zimowa promocja' ); $c->set_date_expires( time() + 7 * DAY_IN_SECONDS ); $cid = $c->save();
	update_post_meta( $cid, '_ace_public', 'yes' );
	$h = new WC_Coupon(); $h->set_code( 'tajny' ); $h->set_amount( 5 ); $h->save(); // Not public.
	$x = new WC_Coupon(); $x->set_code( 'stary' ); $x->set_amount( 5 ); $x->set_date_expires( time() - DAY_IN_SECONDS ); $xid = $x->save(); update_post_meta( $xid, '_ace_public', 'yes' );
	$e = new WC_Coupon(); $e->set_code( 'osobisty' ); $e->set_amount( 5 ); $e->set_email_restrictions( array( 'a@b.pl' ) ); $eid = $e->save(); update_post_meta( $eid, '_ace_public', 'yes' );
	$codes = array_map( function ( $c ) { return $c->get_code(); }, ace_public_coupons() );
	$out['3: only the public, valid, non-personal code'] = array( 'zima10' ) === $codes;
	$html = do_shortcode( '[ace_promotions]' );
	$out['3: code with value, terms and copy button'] = false !== strpos( $html, 'ZIMA10' ) && false !== strpos( $html, '10%' ) && false !== strpos( $html, 'data-copy' ) && false !== strpos( $html, '100' );
	$out['3: real discount listed, fake one not'] = false !== strpos( $html, 'Wentylator' ) && false === strpos( $html, 'Lampka' ) && false === strpos( $html, 'Zwykły' );
	// Variable product with an on-sale variation is listed via its parent.
	$vp = new WC_Product_Variable(); $vp->set_name( 'Projektor' ); $vp->set_status( 'publish' );
	$att = new WC_Product_Attribute(); $att->set_name( 'Kolor' ); $att->set_options( array( 'A', 'B' ) ); $att->set_visible( true ); $att->set_variation( true );
	$vp->set_attributes( array( $att ) ); $vid = $vp->save();
	foreach ( array( 'A' => array( '80', '60' ), 'B' => array( '90', '' ) ) as $opt => $pr ) {
		$v = new WC_Product_Variation(); $v->set_parent_id( $vid ); $v->set_attributes( array( 'kolor' => $opt ) ); $v->set_regular_price( $pr[0] ); $v->save();
		update_post_meta( $v->get_id(), '_ace_price_log', array( array( time() - 60 * DAY_IN_SECONDS, (float) $pr[0] ) ) );
		if ( $pr[1] ) { $v = wc_get_product( $v->get_id() ); $v->set_sale_price( $pr[1] ); $v->save(); }
	}
	WC_Product_Variable::sync( $vid ); delete_transient( 'wc_products_onsale' );
	$vs = ace_saving( wc_get_product( $vid ) );
	$out['3: variable saving 20, shown as up to'] = $vs && 20.0 === $vs[0] && true === $vs[1];
	$out['3: variable product on the page'] = false !== strpos( do_shortcode( '[ace_promotions]' ), 'Projektor' );
	// Empty state.
	foreach ( wc_get_product_ids_on_sale() as $id ) { $p = wc_get_product( $id ); $p->set_sale_price( '' ); $p->save(); }
	delete_transient( 'wc_products_onsale' );
	$out['3: empty state'] = false !== strpos( do_shortcode( '[ace_promotions]' ), 'promo-page__empty' );

	// 4. Polish.
	load_textdomain( 'ace-pl-test', get_template_directory() . '/languages/pl_PL.mo' );
	$out['4: Polish labels'] = 'Okazja dnia' === __( 'Daily deal', 'ace-pl-test' ) && 'Oszczędzasz %1$s (%2$s%%)' === __( 'You save %1$s (%2$s%%)', 'ace-pl-test' );
} catch ( Throwable $e ) { $out['ERROR'] = $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine(); }
file_put_contents( '/playground/_promotions-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );

<?php
// Test: the fixed category catalogue. Every main category has a drawing, the install button creates the
// catalogue once, the category row shows only drawings, the AI cleaner and the Seller Hub keep products
// inside the catalogue, and the row is a carousel. Writes /playground/_catalog-result.json
$out = array();
try {
	$count = function () { return count( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) ); };

	// 1. Every catalogue entry has a known drawing that renders.
	$names = ace_art_names();
	foreach ( ace_category_catalog() as $c ) {
		$svg = ace_art( $c['art'] );
		$out['1: drawing for ' . $c['name']] = in_array( $c['art'], $names, true ) && false !== strpos( $svg, '<svg' );
	}
	$out['1: 15 main categories'] = 15 === count( ace_category_catalog() );

	// 2. Install creates the catalogue; a second run creates nothing. A category the shop already has is reused.
	$own = wp_insert_term( 'oswietlenie', 'product_cat' ); // Same name as the catalogue's, different spelling.
	$r1 = ace_catalog_install();
	$after1 = $count();
	$r2 = ace_catalog_install();
	$out['2: first run created some'] = $r1['created'] > 50;
	$out['2: existing one reused'] = $r1['existing'] >= 1;
	$out['2: second run creates nothing'] = 0 === $r2['created'] && $count() === $after1;
	$tops = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'parent' => 0, 'orderby' => 'meta_value_num', 'meta_key' => 'order' ) );
	$out['2: Elektronika is first'] = 'Elektronika' === $tops[0]->name;

	// 3. Icons mode: every category in the row has a drawing and no photo, even one outside the catalogue.
	require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( 'x.png' ); copy( '/playground/brand-samples/nexo-square-white.png', $tmp );
	$att = media_handle_sideload( array( 'name' => 'x.png', 'tmp_name' => $tmp ), 0 );
	$odd = wp_insert_term( 'Rzeczy dziwne', 'product_cat' );
	foreach ( array( 'Elektronika', 'Ogród', 'Zwierzęta', 'Rzeczy dziwne', 'Oswietlenie' ) as $i => $n ) {
		$t = get_term_by( 'name', $n, 'product_cat' );
		$p = new WC_Product_Simple(); $p->set_name( 'Produkt ' . $i ); $p->set_status( 'publish' ); $p->set_regular_price( '10.99' ); $id = $p->save();
		wp_set_object_terms( $id, array( (int) $t->term_id ), 'product_cat' );
		if ( ! is_wp_error( $att ) ) { set_post_thumbnail( $id, $att ); }
	}
	set_theme_mod( 'ace_cat_style', 'icons' );
	global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient%ace_cat_img_%'" );
	$row = ace_category_list( 24 );
	$out['3: row has the 5 categories with products'] = count( $row );
	foreach ( $row as $c ) {
		$out['3: ' . $c['label'] . ' drawing, no photo'] = '' !== (string) $c['art'] && ! $c['thumb'];
	}
	$byname = array_column( $row, 'art', 'label' );
	$out['3: Rzeczy dziwne gets the parcel'] = 'box' === ( $byname['Rzeczy dziwne'] ?? '' );
	$sub = get_term_by( 'name', 'Taśmy i listwy LED', 'product_cat' );
	$out['3: a subcategory takes its main category drawing'] = 'lamp' === ace_category_art( $sub );

	// 4. The AI cleaner: a main category outside the catalogue becomes "Inne produkty"; catalogue spelling is kept.
	$before = $count();
	$ids = ACE_PC_Cleaner::resolve_category( array( 'Gadżety kosmiczne', 'Rakiety' ) );
	$out['4: unknown main category -> Inne produkty'] = get_term( $ids[0], 'product_cat' )->name;
	$ids = ACE_PC_Cleaner::resolve_category( array( 'oswietlenie', 'tasmy i listwy led' ) );
	$leaf = get_term( $ids[0], 'product_cat' );
	$out['4: catalogue spelling'] = $leaf->name . ' < ' . get_term( $leaf->parent, 'product_cat' )->name;
	$out['4: nothing new created'] = $count() === $before;
	$out['4: prompt lists the catalogue'] = in_array( 'Oświetlenie > Taśmy i listwy LED', ACE_PC_Cleaner::catalog_lines(), true );

	// 5. The Seller Hub publisher does the same.
	$m = new ReflectionMethod( 'ACE_Hub_Publisher', 'category' );
	$m->setAccessible( true );
	$out['5: hub unknown main -> Inne produkty'] = get_term( $m->invoke( null, array( 'Kosmos', 'Rakiety' ) ), 'product_cat' )->name;
	$id = $m->invoke( null, array( 'SPORT I TURYSTYKA', 'camping', 'Namioty' ) );
	$t = get_term( $id, 'product_cat' );
	$out['5: hub catalogue path'] = $t->name . ' < ' . get_term( $t->parent, 'product_cat' )->name . ' < ' . get_term( get_term( $t->parent, 'product_cat' )->parent, 'product_cat' )->name;
	$out['5: hub created nothing new'] = $count() === $before;

	// 6. The row is a carousel with buttons and autoplay.
	ob_start(); get_template_part( 'template-parts/categories' ); $html = ob_get_clean();
	$out['6: autoplay rail'] = false !== strpos( $html, 'data-rail-auto' );
	$out['6: prev/next buttons'] = false !== strpos( $html, 'data-rail-prev' ) && false !== strpos( $html, 'data-rail-next' );
	$out['6: no product photo in the row'] = false === strpos( $html, '<img' );
} catch ( Throwable $e ) { $out['ERROR'] = $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine(); }
file_put_contents( '/playground/_catalog-result.json', wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );

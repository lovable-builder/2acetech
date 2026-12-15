<?php
/**
 * Category navigation: a three-level tree for the header menu. Parents count the products of their children, so
 * a parent whose products all sit in subcategories still shows up.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/**
 * Visible product categories as a tree: top level with their visible children.
 *
 * @param int $limit Max top-level categories.
 * @return array[] Each: term, url, label, count, children[ term, url, label, count, children[ same ] ].
 */
function ace_category_tree( $limit = 12 ) {
	if ( ! ace_has_store() || ace_is_demo() ) {
		return array();
	}
	$base = array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => true,
		'pad_counts' => true,
		'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
		'orderby'    => 'menu_order',
	);
	$tops = get_terms( array_merge( $base, array( 'parent' => 0, 'number' => $limit ) ) );
	if ( is_wp_error( $tops ) ) {
		return array();
	}
	$out = array();
	foreach ( $tops as $t ) {
		$kids     = get_terms( array_merge( $base, array( 'parent' => $t->term_id ) ) );
		$children = array();
		if ( ! is_wp_error( $kids ) ) {
			foreach ( $kids as $k ) {
				// Third level (Sport i turystyka > Camping > Materace i maty).
				$grand = get_terms( array_merge( $base, array( 'parent' => $k->term_id ) ) );
				$g     = array();
				if ( ! is_wp_error( $grand ) ) {
					foreach ( $grand as $gk ) {
						$g[] = array( 'term' => $gk, 'url' => get_term_link( $gk ), 'label' => $gk->name, 'count' => (int) $gk->count );
					}
				}
				$children[] = array( 'term' => $k, 'url' => get_term_link( $k ), 'label' => $k->name, 'count' => (int) $k->count, 'children' => $g );
			}
		}
		$out[] = array( 'term' => $t, 'url' => get_term_link( $t ), 'label' => $t->name, 'count' => (int) $t->count, 'children' => $children );
	}
	return $out;
}

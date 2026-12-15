<?php
/**
 * Category navigation: a three-level tree for the header menu. Parents count the products of their children, so
 * a parent whose products all sit in subcategories still shows up.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/**
 * Arguments for get_terms() that list the shop's visible categories: only those with products (children
 * counted in), never WooCommerce's default "Uncategorized". One place for every list of categories.
 *
 * @param array $extra More or overriding arguments (parent, number, orderby ...).
 * @return array
 */
function ace_shop_category_args( $extra = array() ) {
	return array_merge(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'pad_counts' => true,
			'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
		),
		$extra
	);
}

/**
 * Top-level shop categories that have products, the biggest range first (ties keep the shop's own order).
 *
 * @return WP_Term[] Empty when there are none.
 */
function ace_top_categories_by_size() {
	$cats = get_terms( ace_shop_category_args( array( 'parent' => 0 ) ) );
	if ( is_wp_error( $cats ) || ! $cats ) {
		return array();
	}
	usort(
		$cats,
		static function ( $a, $b ) {
			return $b->count <=> $a->count;
		}
	);
	return $cats;
}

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
	$base = ace_shop_category_args( array( 'orderby' => 'menu_order' ) );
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

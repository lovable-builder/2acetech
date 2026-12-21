<?php
/**
 * The shop's fixed category catalogue: the main categories, their subcategories and the picture of each main category.
 *
 * One source of truth for:
 * - the homepage category row (every main category has its own drawing, so the row always looks the same),
 * - the AI that sorts products (Product Cleaner here, and the 2ACE listing writer, which keeps a copy of this list):
 *   a main category must come from this list, a subcategory should; nothing outside it becomes a new main category,
 * - "Create the category catalogue" under Products > Categories, which adds the missing categories (it never deletes).
 *
 * Every category already used in the shop (December 2026) is in here, so nothing existing moves.
 * Changing a name here does not rename an existing category: rename it under Products > Categories as well.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/**
 * The catalogue. children: name => grandchildren names (third level, may be empty).
 *
 * @return array[] Each: name, art (see ace_art_names()), children.
 */
function ace_category_catalog() {
	return array(
		array( 'name' => 'Elektronika', 'art' => 'headphones', 'children' => array(
			'Słuchawki i głośniki' => array(), 'Akcesoria do telefonów' => array(), 'Smartwatche i opaski' => array(),
			'Kamery i aparaty' => array(), 'Ładowarki i kable' => array(), 'Gadżety elektroniczne' => array(),
		) ),
		array( 'name' => 'Komputery i gaming', 'art' => 'laptop', 'children' => array(
			'Akcesoria komputerowe' => array(), 'Gaming' => array(), 'Tablety i czytniki' => array(),
		) ),
		array( 'name' => 'Dom i kuchnia', 'art' => 'pot', 'children' => array(
			'Akcesoria kuchenne' => array(), 'Przechowywanie i organizacja' => array(), 'Dekoracje wnętrz' => array(),
			'Tekstylia domowe' => array(), 'Sprzątanie' => array(), 'Łazienka' => array(), 'Wentylatory sufitowe' => array(),
			'Ogrzewanie i chłodzenie' => array(),
		) ),
		array( 'name' => 'Oświetlenie', 'art' => 'lamp', 'children' => array(
			'Lampy sufitowe' => array(), 'Lampy stołowe i podłogowe' => array(), 'Lampki nocne i projektory' => array(),
			'Taśmy i listwy LED' => array(), 'Reflektory sceniczne' => array(), 'Oświetlenie zewnętrzne' => array(), 'Żarówki' => array(),
		) ),
		array( 'name' => 'Ogród', 'art' => 'plant', 'children' => array(
			'Narzędzia ogrodowe' => array(), 'Meble ogrodowe' => array(), 'Nawadnianie' => array(), 'Dekoracje ogrodowe' => array(),
		) ),
		array( 'name' => 'Sport i turystyka', 'art' => 'tent', 'children' => array(
			'Camping' => array( 'Namioty', 'Krzesła i stoły', 'Materace i maty', 'Pompki', 'Śpiwory' ),
			'Fitness i siłownia' => array(), 'Rowery i akcesoria' => array(), 'Rowery elektryczne' => array(), 'Hulajnogi' => array(),
			'Sporty wodne' => array(), 'Wędkarstwo' => array(),
		) ),
		array( 'name' => 'Zabawki i gry', 'art' => 'blocks', 'children' => array(
			'Klocki' => array(), 'Gry planszowe i karciane' => array(), 'Zabawki edukacyjne' => array(),
			'Zabawki zdalnie sterowane' => array(), 'Pluszaki' => array(), 'Puzzle' => array(),
		) ),
		array( 'name' => 'Dziecko', 'art' => 'baby', 'children' => array(
			'Akcesoria dla niemowląt' => array(), 'Karmienie' => array(), 'Bezpieczeństwo dziecka' => array(), 'Pokój dziecięcy' => array(),
		) ),
		array( 'name' => 'Uroda i zdrowie', 'art' => 'beauty', 'children' => array(
			'Pielęgnacja twarzy' => array(), 'Pielęgnacja włosów' => array(), 'Masażery' => array(), 'Manicure i pedicure' => array(),
			'Higiena jamy ustnej' => array(), 'Zdrowie' => array(),
		) ),
		array( 'name' => 'Moda i akcesoria', 'art' => 'bag', 'children' => array(
			'Torby i plecaki' => array(), 'Portfele' => array(), 'Biżuteria' => array(), 'Zegarki' => array(), 'Okulary' => array(), 'Parasole' => array(),
		) ),
		array( 'name' => 'Zwierzęta', 'art' => 'paw', 'children' => array(
			'Psy' => array(), 'Koty' => array(), 'Akwarystyka' => array(), 'Ptaki i gryzonie' => array(),
		) ),
		array( 'name' => 'Motoryzacja', 'art' => 'car', 'children' => array(
			'Akcesoria samochodowe' => array(), 'Elektronika samochodowa' => array(), 'Pielęgnacja auta' => array(), 'Akcesoria motocyklowe' => array(),
		) ),
		array( 'name' => 'Narzędzia i majsterkowanie', 'art' => 'tools', 'children' => array(
			'Elektronarzędzia' => array(), 'Narzędzia ręczne' => array(), 'Pomiary i wykrywacze' => array(), 'Instalacje elektryczne' => array(),
		) ),
		array( 'name' => 'Biuro i szkoła', 'art' => 'notebook', 'children' => array(
			'Artykuły biurowe' => array(), 'Przybory szkolne' => array(), 'Organizacja biurka' => array(),
		) ),
		array( 'name' => 'Inne produkty', 'art' => 'box', 'children' => array() ),
	);
}

/** Case- and accent-insensitive key for comparing category names ("Oświetlenie" = "oswietlenie"). */
function ace_catalog_key( $name ) {
	return sanitize_title( remove_accents( trim( (string) $name ) ) );
}

/**
 * The catalogue entry of a main category, by its name or slug. Null when it is not in the catalogue.
 *
 * @param string $name_or_slug Name or slug.
 * @return array|null
 */
function ace_catalog_top( $name_or_slug ) {
	$k = ace_catalog_key( $name_or_slug );
	foreach ( ace_category_catalog() as $c ) {
		if ( ace_catalog_key( $c['name'] ) === $k ) {
			return $c;
		}
	}
	return null;
}

/**
 * The catalogue's own spelling of a subcategory of a main category, or '' when the catalogue does not list it.
 *
 * @param array  $top  A catalogue entry.
 * @param string $name A subcategory name.
 * @return string
 */
function ace_catalog_child( $top, $name ) {
	$k = ace_catalog_key( $name );
	foreach ( array_keys( $top['children'] ) as $child ) {
		if ( ace_catalog_key( $child ) === $k ) {
			return $child;
		}
	}
	return '';
}

/**
 * The drawing for a shop category: its main category's drawing from the catalogue, else a guess from the name,
 * else the parcel. Never empty, so the category row always shows drawings, never a mix with photos.
 *
 * @param WP_Term $term A product category (any level).
 * @return string An ace_art() name.
 */
function ace_category_art( $term ) {
	$top = $term;
	while ( $top && $top->parent ) {
		$up = get_term( $top->parent, 'product_cat' );
		if ( ! $up || is_wp_error( $up ) ) {
			break;
		}
		$top = $up;
	}
	$entry = ace_catalog_top( $top->name ) ?: ace_catalog_top( $top->slug );
	if ( $entry ) {
		return $entry['art'];
	}
	return ace_guess_art( $top->slug . ' ' . $top->name ) ?: 'box';
}

/**
 * The catalogue as text lines for an AI prompt: "Main", "Main > Sub", "Main > Sub > Sub3".
 *
 * @return string[]
 */
function ace_catalog_lines() {
	$out = array();
	foreach ( ace_category_catalog() as $c ) {
		$out[] = $c['name'];
		foreach ( $c['children'] as $child => $grand ) {
			$out[] = $c['name'] . ' > ' . $child;
			foreach ( $grand as $g ) {
				$out[] = $c['name'] . ' > ' . $child . ' > ' . $g;
			}
		}
	}
	return $out;
}

/**
 * Creates the catalogue categories that are missing and puts the main categories in catalogue order.
 * Never deletes or renames anything. Categories without products stay hidden in the shop.
 *
 * @return array{created: int, existing: int}
 */
function ace_catalog_install() {
	$created = 0;
	$existing = 0;
	$find = static function ( $name, $parent ) {
		$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'parent' => $parent ) );
		if ( is_wp_error( $terms ) ) {
			return 0;
		}
		foreach ( $terms as $t ) {
			if ( ace_catalog_key( $t->name ) === ace_catalog_key( $name ) ) {
				return (int) $t->term_id;
			}
		}
		return 0;
	};
	$make = static function ( $name, $parent ) use ( $find, &$created, &$existing ) {
		$id = $find( $name, $parent );
		if ( $id ) {
			++$existing;
			return $id;
		}
		$r = wp_insert_term( $name, 'product_cat', array( 'parent' => $parent ) );
		if ( is_wp_error( $r ) ) {
			return 0;
		}
		++$created;
		return (int) $r['term_id'];
	};
	foreach ( ace_category_catalog() as $i => $c ) {
		$top = $make( $c['name'], 0 );
		if ( ! $top ) {
			continue;
		}
		update_term_meta( $top, 'order', $i + 1 ); // WooCommerce's own category order (menu_order).
		$j = 0;
		foreach ( $c['children'] as $child => $grand ) {
			$sub = $make( $child, $top );
			if ( ! $sub ) {
				continue;
			}
			update_term_meta( $sub, 'order', ++$j );
			foreach ( $grand as $k => $g ) {
				$leaf = $make( $g, $sub );
				if ( $leaf ) {
					update_term_meta( $leaf, 'order', $k + 1 );
				}
			}
		}
	}
	return array( 'created' => $created, 'existing' => $existing );
}

/* Products > Categories: a box that creates the catalogue (shop managers only). */
add_action(
	'product_cat_pre_add_form',
	static function () {
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}
		$done = isset( $_GET['ace_catalog'] ) ? sanitize_text_field( wp_unslash( $_GET['ace_catalog'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="form-wrap" style="background:#fff;border:1px solid #c3c4c7;padding:12px 14px;margin:0 0 16px">';
		echo '<h2 style="margin-top:0">' . esc_html__( 'Category catalogue', '2acetech' ) . '</h2>';
		echo '<p>' . esc_html__( 'The shop uses a fixed list of main categories, each with its own picture on the homepage. The AI that sorts products picks from this list. This adds the categories that are missing; it never deletes or renames anything. Empty categories stay hidden in the shop.', '2acetech' ) . '</p>';
		if ( $done ) {
			/* translators: 1: created, 2: already there. */
			echo '<p><b>' . esc_html( sprintf( __( 'Done: %1$s created, %2$s were already there.', '2acetech' ), ...array_map( 'intval', explode( '-', $done . '-0' ) ) ) ) . '</b></p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ace_catalog_install' );
		echo '<input type="hidden" name="action" value="ace_catalog_install">';
		submit_button( __( 'Create the category catalogue', '2acetech' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}
);
add_action(
	'admin_post_ace_catalog_install',
	static function () {
		if ( ! current_user_can( 'manage_product_terms' ) ) {
			wp_die( esc_html__( 'Not allowed.', '2acetech' ), 403 );
		}
		check_admin_referer( 'ace_catalog_install' );
		$r = ace_catalog_install();
		wp_safe_redirect( admin_url( 'edit-tags.php?taxonomy=product_cat&post_type=product&ace_catalog=' . (int) $r['created'] . '-' . (int) $r['existing'] ) );
		exit;
	}
);

<?php
/**
 * Publishes the buying guides in this folder as posts in the category "Poradniki".
 * Run on the server: wp eval-file publish.php <folder> [draft|publish]
 * Each file's name is the post's slug; the first comment lines give the title and excerpt.
 * Running it again updates the posts with the same slug instead of adding new ones.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

$dir    = isset( $args[0] ) ? rtrim( $args[0], '/' ) : __DIR__;
$status = isset( $args[1] ) && 'draft' === $args[1] ? 'draft' : 'publish';

$cat = get_term_by( 'slug', 'poradniki', 'category' );
if ( ! $cat ) {
	$made = wp_insert_term( 'Poradniki', 'category', array( 'slug' => 'poradniki', 'description' => 'Poradniki zakupowe: jak wybrać sprzęt do domu, na kemping i na imprezę.' ) );
	$cat  = get_term( $made['term_id'], 'category' );
}

foreach ( glob( $dir . '/*.html' ) as $file ) {
	$raw  = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$slug = basename( $file, '.html' );
	preg_match( '/<!-- title: (.*?) -->/', $raw, $t );
	preg_match( '/<!-- excerpt: (.*?) -->/', $raw, $e );
	$body = trim( preg_replace( '/<!-- (title|excerpt): .*? -->\s*/', '', $raw ) );
	$old  = get_page_by_path( $slug, OBJECT, 'post' );
	$post = array(
		'post_type'     => 'post',
		'post_name'     => $slug,
		'post_title'    => $t[1] ?? $slug,
		'post_excerpt'  => $e[1] ?? '',
		'post_content'  => $body,
		'post_status'   => $status,
		'post_category' => array( $cat->term_id ),
		'comment_status' => 'closed', // No comment spam; questions go to the contact page.
	);
	if ( $old ) {
		$post['ID'] = $old->ID;
	}
	$id = wp_insert_post( wp_slash( $post ), true );
	echo ( is_wp_error( $id ) ? 'ERROR ' . $id->get_error_message() : ( $old ? 'updated ' : 'created ' ) . $id ) . ' ' . $slug . "\n";
}

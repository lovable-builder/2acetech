<?php
$out = array();
wp_set_current_user( 1 );
require_once ABSPATH . 'wp-admin/includes/admin.php';
set_current_screen( 'customize' );
$GLOBALS['hook_suffix'] = 'customize.php';
require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
$GLOBALS['wp_customize'] = new WP_Customize_Manager( array( 'changeset_uuid' => wp_generate_uuid4() ) );
$wp = $GLOBALS['wp_customize'];
try {
	do_action( 'customize_register', $wp );
	$out['register'] = 'ok';
	$out['sections'] = count( $wp->sections() );
	$n = 0;
	foreach ( $wp->controls() as $c ) {
		ob_start();
		$c->maybe_render();
		ob_end_clean();
		$n++;
	}
	$out['controls_rendered'] = $n;
	do_action( 'customize_controls_enqueue_scripts' );
	$out['enqueued_ace_customizer'] = wp_script_is( 'ace-customizer', 'enqueued' );
	do_action( 'customize_controls_print_scripts' ); do_action( 'customize_controls_print_footer_scripts' );
	$out['enqueue'] = 'ok';
	
} catch ( Throwable $e ) {
	$out['error'] = get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
}
// Front page and a product page in preview mode
add_filter( 'is_customize_preview', '__return_true' );
foreach ( array( home_url( '/' ) ) as $u ) {
	try {
		ob_start();
		do_action( 'wp_head' ); do_action( 'wp_footer' );
		ob_end_clean();
		$out['head_footer_in_preview'] = 'ok';
	} catch ( Throwable $e ) {
		$out['error2'] = get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
	}
}
file_put_contents( '/playground/_customizer-result.json', json_encode( $out, JSON_PRETTY_PRINT ) );

<?php
$out = array();
$ok = function ( $k, $v ) use ( &$out ) { $out[ $k ] = $v; };

// A fresh install changes nothing until the owner switches it on.
delete_option( 'aceseas_settings' );
$ok( 'fresh_install_is_off', 'off' === aceseas_settings()['mode'] && null === aceseas_active( '2026-12-10' ) );

// Date maths.
$ok( 'easter_2026', aceseas_easter( 2026 ) === '2026-04-05' );
$ok( 'easter_2025', aceseas_easter( 2025 ) === '2025-04-20' );
$ok( 'easter_2027', aceseas_easter( 2027 ) === '2027-03-28' );
$ok( 'bf_2026', aceseas_black_friday( 2026 ) === '2026-11-27' );
$ok( 'bf_2025', aceseas_black_friday( 2025 ) === '2025-11-28' );

// Which occasion is on, by date (Automatic).
update_option( 'aceseas_settings', array( 'mode' => 'auto', 'manual' => '', 'packs' => array() ) );
$cases = array(
	'2026-11-25' => 'blackfriday', '2026-11-27' => 'blackfriday', '2026-11-29' => 'blackfriday',
	'2026-11-30' => 'cybermonday', '2026-12-01' => 'christmas', '2026-12-24' => 'christmas',
	'2026-12-27' => 'newyear', '2027-01-03' => 'newyear', '2027-01-07' => '',
	'2026-07-15' => '', '2026-11-09' => 'independence', '2026-10-28' => 'halloween',
	'2026-04-01' => 'easter', '2026-04-06' => 'easter', '2026-04-07' => '',
	'2026-02-10' => 'valentine', '2026-05-02' => 'constitution', '2026-05-22' => 'mothers', '2026-06-20' => 'fathers',
);
$bad = array();
foreach ( $cases as $d => $want ) {
	$a = aceseas_active( $d );
	$got = $a ? $a['id'] : '';
	if ( $got !== $want ) { $bad[] = "$d want '$want' got '$got'"; }
}
$ok( 'date_cases_all_ok', empty( $bad ) );
if ( $bad ) { $out['date_cases_bad'] = $bad; }

// Modes and per-pack switches.
update_option( 'aceseas_settings', array( 'mode' => 'off', 'manual' => '', 'packs' => array() ) );
$ok( 'off_is_null', null === aceseas_active( '2026-12-10' ) );
update_option( 'aceseas_settings', array( 'mode' => 'manual', 'manual' => 'halloween', 'packs' => array() ) );
$a = aceseas_active( '2026-12-10' );
$ok( 'manual_ignores_dates', $a && 'halloween' === $a['id'] );
update_option( 'aceseas_settings', array( 'mode' => 'auto', 'manual' => '', 'packs' => array( 'christmas' => array( 'enabled' => 0 ) ) ) );
$ok( 'disabled_pack_skipped', null === aceseas_active( '2026-12-10' ) );
update_option( 'aceseas_settings', array( 'mode' => 'auto', 'manual' => '', 'packs' => array( 'christmas' => array( 'custom_start' => '2026-12-08', 'custom_end' => '2026-12-12' ) ) ) );
$ok( 'custom_dates_win', ( aceseas_active( '2026-12-10' )['id'] ?? '' ) === 'christmas' && null === aceseas_active( '2026-12-14' ) );
update_option( 'aceseas_settings', array( 'mode' => 'auto', 'manual' => '', 'packs' => array( 'blackfriday' => array( 'text' => 'Moj tekst', 'accent' => '#112233', 'countdown' => 0 ) ) ) );
$p = aceseas_pack( 'blackfriday' );
$ok( 'overrides_apply', 'Moj tekst' === $p['text'] && '#112233' === $p['accent'] && 0 === $p['countdown'] && '#c48f00' === $p['accent_dark'] );
update_option( 'aceseas_settings', array( 'mode' => 'auto', 'manual' => '', 'packs' => array( 'blackfriday' => array( 'text' => '' ) ) ) );
$ok( 'empty_text_kept', '' === aceseas_pack( 'blackfriday' )['text'] );

// Front end output for a manual Christmas.
update_option( 'aceseas_settings', array( 'mode' => 'manual', 'manual' => 'christmas', 'packs' => array() ) );
$ok( 'tint_ok', '#fdeced' === ACEASEAS_Front::tint( '#d71920', 0.92 ) || preg_match( '/^#f[0-9a-f]{5}$/', ACEASEAS_Front::tint( '#d71920', 0.92 ) ) === 1 );
ob_start(); ACEASEAS_Front::css_vars(); $css = ob_get_clean();
$ok( 'css_vars', false !== strpos( $css, '--accent:#d71920' ) && false !== strpos( $css, '--accent-dark:#a50f15' ) );
ob_start(); ACEASEAS_Front::bar(); $bar = ob_get_clean();
$ok( 'bar_has_text', false !== strpos( $bar, 'Prezenty na' ) && false !== strpos( $bar, 'aceseas-bar' ) );
$ok( 'christmas_no_countdown_by_default', false === strpos( $bar, 'aceseas-bar__count' ) );
$ok( 'body_class', in_array( 'season-christmas', ACEASEAS_Front::body_class( array() ), true ) );

// Countdown strip for Black Friday (manual, today inside the range via custom dates).
$today = aceseas_today();
update_option( 'aceseas_settings', array( 'mode' => 'auto', 'manual' => '', 'packs' => array( 'blackfriday' => array( 'custom_start' => aceseas_shift( $today, -1 ), 'custom_end' => aceseas_shift( $today, 2 ) ) ) ) );
$bf = aceseas_active();
$r0 = new ReflectionProperty( 'ACEASEAS_Front', 'current' ); $r0->setAccessible( true ); $r0->setValue( null, false );
ob_start(); ACEASEAS_Front::bar(); $bfbar = ob_get_clean();
$ok( 'bf_countdown_element', false !== strpos( $bfbar, 'aceseas-bar__count' ) && 1 === preg_match( '/data-end="(\d{13})"/', $bfbar ) );
$ok( 'bf_active_with_custom_dates', $bf && 'blackfriday' === $bf['id'] );

// XSS: text and link are escaped.
update_option( 'aceseas_settings', array( 'mode' => 'manual', 'manual' => 'christmas', 'packs' => array( 'christmas' => array( 'text' => '<script>alert(1)</script>', 'link' => 'javascript:alert(1)' ) ) ) );
$r = new ReflectionProperty( 'ACEASEAS_Front', 'current' ); $r->setAccessible( true ); $r->setValue( null, false );
ob_start(); ACEASEAS_Front::bar(); $bar2 = ob_get_clean();
$ok( 'text_escaped', false === strpos( $bar2, '<script>' ) );

// Footer mascot filter.
$r->setValue( null, false );
update_option( 'aceseas_settings', array( 'mode' => 'manual', 'manual' => 'christmas', 'packs' => array() ) );
$ok( 'mascot_is_builtin_costume', false !== strpos( ACEASEAS_Front::mascot( 'DEFAULT' ), 'christmas-mascot.webp' ) );

// Built-in art, decorations and mascot choice.
$r->setValue( null, false );
update_option( 'aceseas_settings', array( 'mode' => 'manual', 'manual' => 'christmas', 'packs' => array() ) );
$pk = aceseas_pack( 'christmas' );
$ok( 'art_has_mascot', ! empty( $pk['art']['mascot'] ) );
$ok( 'art_has_3_decor', 3 === count( $pk['art']['decor'] ) );
$ok( 'decor_on_by_default', true === $pk['decor_on'] && 'preset' === $pk['mascot_mode'] );
$ok( 'mascot_preset_url', ACEASEAS_Front::mascot( 'DEFAULT' ) === $pk['art']['mascot'] );
$sides = array_unique( wp_list_pluck( $pk['art']['decor'], 'side' ) );
$ok( 'decor_sides_valid', ! array_diff( $sides, array( 'left', 'right', 'both' ) ) );
$ok( 'decor_widths_sane', max( wp_list_pluck( $pk['art']['decor'], 'w' ) ) <= 300 );
update_option( 'aceseas_settings', array( 'mode' => 'manual', 'manual' => 'christmas', 'packs' => array( 'christmas' => array( 'mascot_mode' => 'default', 'decor_on' => 0 ) ) ) );
$r->setValue( null, false );
$pk2 = aceseas_pack( 'christmas' );
$ok( 'default_panda_choice', 'DEFAULT' === ACEASEAS_Front::mascot( 'DEFAULT' ) && false === $pk2['decor_on'] );
update_option( 'aceseas_settings', array( 'mode' => 'manual', 'manual' => 'christmas', 'packs' => array( 'christmas' => array( 'mascot_mode' => 'custom' ) ) ) );
$ok( 'custom_without_picture_falls_back', 'preset' === aceseas_pack( 'christmas' )['mascot_mode'] );
// Every occasion has a mascot and at least two decorations, and every referenced file exists.
$missing = array();
foreach ( aceseas_art() as $id => $a ) {
	if ( ! file_exists( ACEASEAS_DIR . 'assets/art/' . $a['mascot'] ) ) { $missing[] = $a['mascot']; }
	foreach ( $a['decor'] as $d ) { if ( ! file_exists( ACEASEAS_DIR . 'assets/art/' . $d['file'] ) ) { $missing[] = $d['file']; } }
}
$ok( 'all_art_files_exist', empty( $missing ) );
if ( $missing ) { $out['missing_art'] = array_values( array_unique( $missing ) ); }
$ok( 'every_pack_has_art', count( aceseas_art() ) === count( aceseas_presets() ) );

// Admin screen renders for an administrator.
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );
ob_start();
try { ACEASEAS_Admin::page(); $html = ob_get_clean(); $ok( 'admin_page_renders', false !== strpos( $html, 'Black Friday' ) && false !== strpos( $html, 'aceseas_save' ) && false !== strpos( $html, 'name="mode"' ) ); }
catch ( Throwable $e ) { ob_end_clean(); $ok( 'admin_page_renders', false ); $out['admin_error'] = $e->getMessage(); }

// Theme hook exists in the footer template.
$ok( 'theme_footer_has_filter', false !== strpos( file_get_contents( get_theme_file_path( 'footer.php' ) ), 'ace_footer_mascot_url' ) );

delete_option( 'aceseas_settings' );
file_put_contents( '/playground/_seasons-result.json', json_encode( $out, JSON_PRETTY_PRINT ) );

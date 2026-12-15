<?php
/**
 * Per-visitor rate limit for the public form handlers (contact, withdrawal, newsletter).
 *
 * One counter per bucket and per visitor IP, kept in a transient for one hour. The key
 * format ("ace_<bucket>_" + md5 of the IP) is the one the handlers used before they shared
 * this helper, so running counters carry over.
 *
 * Behind a reverse proxy REMOTE_ADDR is the proxy, so all visitors share one counter; that
 * only makes the limit stricter, never looser.
 *
 * @package 2acetech
 */

defined( 'ABSPATH' ) || exit;

/**
 * Transient key for the current visitor in a bucket.
 *
 * @param string $bucket Short name, e.g. "contact".
 * @return string
 */
function ace_rate_key( $bucket ) {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'x';
	return 'ace_' . $bucket . '_' . md5( $ip );
}

/**
 * Has this visitor already used up the allowance in the bucket?
 *
 * @param string $bucket Short name.
 * @param int    $max    Allowed submissions per hour.
 * @return bool
 */
function ace_rate_exceeded( $bucket, $max ) {
	return (int) get_transient( ace_rate_key( $bucket ) ) >= $max;
}

/**
 * Count one submission for this visitor in the bucket.
 *
 * @param string $bucket Short name.
 */
function ace_rate_hit( $bucket ) {
	$key = ace_rate_key( $bucket );
	set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
}

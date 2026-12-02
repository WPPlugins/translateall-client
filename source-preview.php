<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_canvas_requested() {
	$nonce = ledtranslate_query_text( 'ledtranslate_canvas' );
	if ( strlen( $nonce ) !== 10 || ! ledtranslate_source_has_one_parameter() ||
		ledtranslate_request_method() !== 'GET' || ! current_user_can( 'manage_options' ) ||
		! wp_verify_nonce( $nonce, 'ledtranslate_canvas' ) ) {
		return false;
	}
	$page = ledtranslate_page_path( ledtranslate_request_uri() );
	if ( ! $page || ledtranslate_path_has_unsafe_segments( $page ) ||
		preg_match( '~(?:^|/)(?:order-pay|order-received)(?:/|$)~i', $page ) ) {
		return false;
	}
	foreach ( ledtranslate_commerce_private_paths() as $private ) {
		if ( str_starts_with( $page, $private . '/' ) ) {
			return false;
		}
	}
	return true;
}

function ledtranslate_source_has_one_parameter() {
	// Both preview modes validate their own nonce or signature before returning source HTML.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return count( $_GET ) === 1;
}

function ledtranslate_source_token( $page, $window ) {
	return hash_hmac( 'sha256', 'ledtranslate-source|' . $window . '|' . $page, wp_salt( 'nonce' ) );
}

function ledtranslate_raw_source( $page ) {
	if ( ledtranslate_canvas_requested() ) {
		return true;
	}
	$token = isset( $_SERVER['HTTP_X_TRANSLATEALL_SOURCE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_TRANSLATEALL_SOURCE'] ) ) : '';
	if ( ledtranslate_query_text( 'ledtranslate_source' ) !== '1' || ! ledtranslate_source_has_one_parameter() || strlen( $token ) !== 64 ||
		ledtranslate_request_method() !== 'GET' ) {
		return false;
	}
	$window = intdiv( time(), 300 );
	return hash_equals( ledtranslate_source_token( $page, $window ), $token ) ||
		hash_equals( ledtranslate_source_token( $page, $window - 1 ), $token );
}

add_action( 'init', static function () {
	if ( is_admin() || ! ( $page = ledtranslate_page_path( ledtranslate_request_uri() ) ) || ! ledtranslate_raw_source( $page ) ) {
		return;
	}
	nocache_headers();
	// This hook is provided by LiteSpeed Cache.
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	do_action( 'litespeed_control_set_nocache', 'TranslateAll source preview' );
	if ( ledtranslate_canvas_requested() && ! headers_sent() ) {
		header( "Content-Security-Policy: sandbox allow-same-origin; script-src 'none'; object-src 'none'; frame-src 'none'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'", false );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow', false );
	}
}, 1 );

function ledtranslate_checkout_canvas() {
	return function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url() && ledtranslate_canvas_requested();
}

add_filter( 'woocommerce_checkout_redirect_empty_cart', static fn( $redirect ) => ledtranslate_checkout_canvas() ? false : $redirect );
add_filter( 'woocommerce_checkout_get_value', static fn( $value ) => ledtranslate_checkout_canvas() ? '' : $value );
add_filter( 'woocommerce_cart_needs_payment', static fn( $needs_payment ) => ledtranslate_checkout_canvas() || $needs_payment );
add_action( 'wp_enqueue_scripts', static function () {
	if ( ledtranslate_checkout_canvas() ) {
		wp_dequeue_script( 'wc-checkout' );
	}
}, 99 );

add_action( 'template_redirect', static function () {
	if ( ! ledtranslate_canvas_requested() || ! ledtranslate_current_language() ) {
		return;
	}
	$request_uri = ledtranslate_request_uri();
	$url = ledtranslate_language_url( $request_uri, 'nl' );
	if ( $url !== $request_uri && wp_safe_redirect( $url ) ) {
		exit;
	}
}, 0 );

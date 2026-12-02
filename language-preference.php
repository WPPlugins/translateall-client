<?php
defined( 'ABSPATH' ) || exit;

const LEDTRANSLATE_PREFERENCE_COOKIE = 'ledshop_taalvoorkeur';

function ledtranslate_preference_settings() {
	$saved = (array) get_option( 'ledtranslate_browser_preference', array() ) + array(
		'suggest' => true,
		'remember' => true,
		'days' => 180,
	);
	return array(
		'suggest' => (bool) $saved['suggest'],
		'remember' => (bool) $saved['remember'],
		'days' => max( 7, min( 365, (int) $saved['days'] ) ),
	);
}

function ledtranslate_preference_request( $request, $allow_campaign_parameters = false ) {
	if ( ! is_string( $request ) || strlen( $request ) > 2000 || ! str_starts_with( $request, '/' ) ||
		str_starts_with( $request, '//' ) || str_contains( $request, '\\' ) || preg_match( '/[\x00-\x20]/', $request ) ) {
		return false;
	}
	$parsed = wp_parse_url( $request );
	if ( ! is_array( $parsed ) || empty( $parsed['path'] ) ) { return false; }
	if ( ! empty( $parsed['query'] ) ) {
		if ( ! $allow_campaign_parameters ) { return false; }
		foreach ( explode( '&', $parsed['query'] ) as $part ) {
			list( $key, $value ) = array_pad( explode( '=', $part, 2 ), 2, '' );
			$key = urldecode( $key );
			if ( $key === 'ledtaal' && ledtranslate_language_slug( urldecode( $value ) ) ) { continue; }
			if ( ! preg_match( '/^(?:utm_[a-z_]+|gclid|dclid|fbclid|msclkid|gbraid|wbraid)$/D', $key ) ) { return false; }
		}
	}
	return $parsed;
}

function ledtranslate_preference_commerce_url( $request, $method, $locale ) {
	if ( $method !== 'GET' || ! ledtranslate_target( $locale ) || ! function_exists( 'wc_get_page_id' ) ) { return ''; }
	$parsed = ledtranslate_preference_request( $request );
	if ( ! $parsed || ledtranslate_path_language( $parsed['path'] ) ) { return ''; }
	$path = untrailingslashit( $parsed['path'] ) ?: '/';
	$pages = ledtranslate_query_commerce_locale() ? array( 'cart', 'checkout', 'myaccount' ) : array( 'cart', 'checkout' );
	foreach ( $pages as $kind ) {
		$page_id = wc_get_page_id( $kind );
		$url = $page_id > 0 ? get_permalink( $page_id ) : '';
		$base = $url ? wp_parse_url( $url, PHP_URL_PATH ) : '';
		if ( $base && untrailingslashit( $base ) === $path ) {
			return ledtranslate_language_url( $url, $locale );
		}
	}
	return '';
}

add_action( 'template_redirect', static function () {
	$query_enabled = ledtranslate_query_commerce_locale();
	if ( ( ! ledtranslate_uses_language_paths() && ! $query_enabled ) || ! ledtranslate_preference_settings()['remember'] ||
		is_preview() || is_customize_preview() || wp_doing_ajax() || ! function_exists( 'is_cart' ) ||
		( ! is_cart() && ! is_checkout() && ! ( $query_enabled && is_account_page() ) ) ) {
		return;
	}
	$pref = isset( $_COOKIE[ LEDTRANSLATE_PREFERENCE_COOKIE ] ) && is_string( $_COOKIE[ LEDTRANSLATE_PREFERENCE_COOKIE ] )
		? sanitize_text_field( wp_unslash( $_COOKIE[ LEDTRANSLATE_PREFERENCE_COOKIE ] ) ) : '';
	$destination = ledtranslate_preference_commerce_url(
		ledtranslate_request_uri(),
		ledtranslate_request_method(),
		$pref
	);
	if ( $destination ) {
		nocache_headers();
		if ( wp_safe_redirect( $destination, 302, 'TranslateAll' ) ) { exit; }
	}
}, 2 );

add_action( 'wp_enqueue_scripts', static function () {
	$prefs = ledtranslate_preference_settings();
	$paths_enabled = ledtranslate_uses_language_paths();
	if ( ( ! $prefs['suggest'] && ! $prefs['remember'] ) ||
		is_feed() || is_preview() || is_customize_preview() || is_404() || '' !== ledtranslate_query_text( 'ledtranslate_canvas' ) ||
		( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) ||
		ledtranslate_request_method() !== 'GET' ) {
		return;
	}
	$request = ledtranslate_preference_request( ledtranslate_request_uri(), true );
	$page = $request ? ledtranslate_page_path( $request['path'] ) : '';
	$current = ledtranslate_current_language() ?: 'nl';
	$catalog = ledtranslate_public_language_config( $page, $current );
	$ready_only = (bool) apply_filters( 'ledtranslate_language_readiness_enabled', false );
	$base_languages = ledtranslate_base_languages();
	$links = array();
	$origins = array();
	if ( $page && ! is_search() && ( $prefs['suggest'] || $current === 'nl' ) ) {
		$page_url = home_url( user_trailingslashit( $page ) );
		if ( ! empty( $request['query'] ) ) { $page_url .= '?' . $request['query']; }
		$page_url = remove_query_arg( 'ledtaal', $page_url );
		foreach ( $catalog as $code => $language ) {
			if ( $code !== 'nl' && ! ( $paths_enabled && isset( $base_languages[ $code ] ) ) &&
				( ! $ready_only || isset( $base_languages[ $code ] ) ) && ! ledtranslate_front_dictionary( $code, $page )['page'] ) { continue; }
			$links[ $code ] = ledtranslate_language_url( $page_url, $code === 'nl' ? '' : $code );
			if ( $origin = apply_filters( 'ledtranslate_language_origin', '', $code ) ) {
				$origins[ $code ] = $origin;
			}
		}
	}
	$settings = $prefs + array(
		'current' => $current,
		'homepage' => (bool) ( is_front_page() && $page ),
		'path' => $request['path'] ?? '',
		'home' => home_url( '/' ),
		'cookie' => LEDTRANSLATE_PREFERENCE_COOKIE,
		'cookiePath' => wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/',
		'languages' => array_map( static fn( $language ) => array_intersect_key( $language, array( 'name' => true, 'tag' => true ) ), $catalog ),
		'links' => (object) $links,
		'origins' => (object) $origins,
	);
	wp_enqueue_script( 'ledtranslate-language-preference', plugins_url( 'assets/language-preference.js', __FILE__ ), array(), LEDTRANSLATE_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	// Keep request-specific settings out of shared JavaScript bundles.
	add_action( 'wp_footer', static function () use ( $settings ) {
		printf( '<template id="lt-language-preference" data-settings="%s"></template>', esc_attr( wp_json_encode( $settings ) ) );
	}, 5 );
	if ( $prefs['suggest'] && count( $links ) > 1 ) {
		wp_enqueue_style( 'ledtranslate-language-preference', plugins_url( 'assets/language-preference.css', __FILE__ ), array(), LEDTRANSLATE_VERSION );
	}
} );

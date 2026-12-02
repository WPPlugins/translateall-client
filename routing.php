<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_request_method() {
	return isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
}

function ledtranslate_relative_request_target( $value ) {
	if ( ! is_string( $value ) || ! str_starts_with( $value, '/' ) || str_starts_with( $value, '//' ) ||
		str_contains( $value, '\\' ) || preg_match( '/[\x00-\x20\x7f]/', $value ) ) {
		return '';
	}
	return $value;
}

function ledtranslate_request_uri() {
	// The request-target validator preserves URL encoding and rejects controls, backslashes and absolute URLs.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	return ledtranslate_relative_request_target( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' );
}

function ledtranslate_query_text( $key ) {
	// These query values only select a view or supply input to a separate verifier.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
}

function ledtranslate_uses_language_paths() {
	return get_option( 'ledtranslate_path_languages', false ) && ! class_exists( 'TRP_Translate_Press' );
}

function ledtranslate_language_routes() {
	if ( ! ledtranslate_uses_language_paths() ) {
		return array();
	}
	return (array) get_option( 'ledtranslate_verified_routes', array() );
}

function ledtranslate_request_language() {
	return apply_filters( 'ledtranslate_request_language', '' );
}

function ledtranslate_incoming_language_path() {
	static $incoming;
	if ( isset( $incoming ) ) {
		return $incoming;
	}
	// The active-language filters can be registered later in plugins_loaded.
	// Remember a resolved route only, as an early miss is not final.
	$empty = array( 'locale' => '', 'path' => '' );
	$path = wp_parse_url( ledtranslate_request_uri(), PHP_URL_PATH );
	if ( is_string( $path ) && ( $alias = ledtranslate_request_language() ) ) {
		return $incoming = array( 'locale' => $alias, 'path' => '/' . $alias . untrailingslashit( apply_filters( 'ledtranslate_request_relative_path', $path ) ) );
	}
	if ( ledtranslate_uses_language_paths() && ( $code = ledtranslate_path_language( $path ) ) ) {
		return $incoming = array( 'locale' => $code, 'path' => untrailingslashit( $path ) );
	}
	return $empty;
}

function ledtranslate_base_route( $path ) {
	static $reverse;
	if ( ! isset( $reverse ) ) {
		$reverse = array();
		foreach ( ledtranslate_language_routes() as $base => $translations ) {
			foreach ( $translations as $translation ) {
				$reverse[ $translation ] = $base;
			}
		}
	}
	$path = untrailingslashit( $path ) ?: '/';
	$parent = $path;
	while ( str_contains( $parent, '/' ) ) {
		if ( isset( $reverse[ $parent ] ) ) {
			return ( rtrim( $reverse[ $parent ], '/' ) . substr( $path, strlen( $parent ) ) ) ?: '/';
		}
		$parent = substr( $parent, 0, strrpos( $parent, '/' ) );
	}
	$locale = ledtranslate_path_language( $path );
	return $locale ? ( substr( $path, strlen( $locale ) + 1 ) ?: '/' ) : $path;
}

function ledtranslate_localized_route( $base, $locale ) {
	$routes = ledtranslate_language_routes();
	$parent = $base;
	while ( $parent !== '' ) {
		if ( isset( $routes[ $parent ][ $locale ] ) ) {
			return rtrim( $routes[ $parent ][ $locale ], '/' ) . substr( $base, strlen( $parent ) );
		}
		$parent = substr( $parent, 0, strrpos( $parent, '/' ) );
	}
	return '/' . $locale . ( '/' === $base ? '' : $base );
}

function ledtranslate_language_url( $url, $locale ) {
	$locale = $locale === 'nl' ? '' : $locale;
	$custom_url = apply_filters( 'ledtranslate_custom_language_url', null, $url, $locale );
	if ( is_string( $custom_url ) ) {
		return $custom_url;
	}
	if ( ! ledtranslate_uses_language_paths() ) {
		return $locale ? add_query_arg( 'ledtaal', $locale, $url ) : remove_query_arg( 'ledtaal', $url );
	}
	$parsed = wp_parse_url( $url );
	$path = $parsed['path'] ?? wp_parse_url( ledtranslate_request_uri(), PHP_URL_PATH ) ?: '/';
	if ( ! str_starts_with( $path, '/' ) ) {
		return $locale ? add_query_arg( 'ledtaal', $locale, $url ) : remove_query_arg( 'ledtaal', $url );
	}
	$base = ledtranslate_base_route( $path );
	$localized = $locale ? ledtranslate_localized_route( $base, $locale ) : $base;
	$query = isset( $parsed['query'] ) ? '?' . $parsed['query'] : '';
	$fragment = isset( $parsed['fragment'] ) ? '#' . $parsed['fragment'] : '';
	$url = ( isset( $parsed['host'] ) ? home_url() : '' ) . ( user_trailingslashit( $localized ) ?: '/' ) . $query . $fragment;
	return remove_query_arg( 'ledtaal', $url );
}

add_filter( 'do_parse_request', static function ( $parse ) {
	if ( ! $parse || is_admin() || ! ledtranslate_incoming_language_path()['locale'] ) {
		return $parse;
	}
	$request_uri = ledtranslate_request_uri();
	if ( '' === $request_uri ) {
		return $parse;
	}
	$parsed = wp_parse_url( $request_uri );
	$base = ledtranslate_base_route( ledtranslate_incoming_language_path()['path'] );
	$prefix = apply_filters( 'ledtranslate_request_path_prefix', '' );
	$_SERVER['REQUEST_URI'] = wp_slash( $prefix . user_trailingslashit( $base ) . ( isset( $parsed['query'] ) ? '?' . $parsed['query'] : '' ) );
	add_action( 'parse_request', static function () use ( $request_uri ) {
		$_SERVER['REQUEST_URI'] = wp_slash( $request_uri );
	}, 0 );
	return $parse;
} );

add_filter( 'redirect_canonical', static function ( $redirect ) {
	$locale = ledtranslate_incoming_language_path()['locale'];
	return $redirect && $locale ? ledtranslate_language_url( $redirect, $locale ) : $redirect;
} );

function ledtranslate_query_commerce_locale() {
	return ! ledtranslate_uses_language_paths() && (bool) apply_filters( 'ledtranslate_query_commerce_locale', false );
}

add_filter( 'determine_locale', static function ( $locale ) {
	$language = ( ledtranslate_uses_language_paths() || ledtranslate_request_language() || ledtranslate_query_commerce_locale() ) && ! is_admin() ? ledtranslate_current_language() : '';
	return ledtranslate_wordpress_locale( $language ) ?: $locale;
} );

function ledtranslate_wordpress_locale( $language ) {
	$config = get_option( 'ledtranslate_legacy_dictionary', array() );
	return $config['locales'][ $language ] ?? ( ledtranslate_language_config()[ $language ]['locale'] ?? '' );
}

add_filter( 'get_canonical_url', static function ( $url ) {
	$locale = ledtranslate_incoming_language_path()['locale'];
	return is_string( $url ) && $locale ? ledtranslate_language_url( $url, $locale ) : $url;
} );

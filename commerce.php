<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_preview_nonce() {
	$nonce = ledtranslate_query_text( 'ledtranslate_proef' );
	if ( $nonce === '' || ! function_exists( 'wp_verify_nonce' ) ||
		! current_user_can( 'manage_options' ) ) {
		return '';
	}
	return wp_verify_nonce( $nonce, 'ledtranslate_checkout_proef' ) ? $nonce : '';
}

add_filter( 'trp_allow_tp_to_run', static function ( $allow ) {
	return ledtranslate_preview_nonce() ? false : $allow;
}, 1 );

add_action( 'init', static function () {
	if ( ! is_admin() && ledtranslate_preview_nonce() ) {
		$locale = ledtranslate_wordpress_locale( ledtranslate_current_language() );
		if ( $locale ) {
			switch_to_locale( $locale );
		}
	}
}, 1 );

function ledtranslate_commerce_language() {
	return is_admin() || wp_doing_cron() ? '' : ledtranslate_current_language();
}

function ledtranslate_commerce_url( $url ) {
	$locale = ledtranslate_commerce_language();
	if ( ! $locale ) {
		return $url;
	}
	$translated = ledtranslate_rewrite_link( $url, $locale );
	$preview = ledtranslate_preview_nonce();
	return $preview && $translated !== $url ? add_query_arg( 'ledtranslate_proef', $preview, $translated ) : $translated;
}

add_filter( 'woocommerce_get_cart_url', 'ledtranslate_commerce_url', 30 );
add_filter( 'woocommerce_get_checkout_url', 'ledtranslate_commerce_url', 30 );
add_filter( 'woocommerce_get_endpoint_url', 'ledtranslate_commerce_url', 30 );

add_filter( 'woocommerce_add_to_cart_form_action', static function ( $url ) {
	return ledtranslate_commerce_url( $url );
}, 30 );

function ledtranslate_store_cart_route( $route ) {
	return is_string( $route ) && preg_match( '~^/wc/store(?:/v[0-9]+)?/(?:cart(?:/|$)|checkout(?:/|$)|batch/?$)~D', $route );
}

function ledtranslate_store_request_language() {
	$route = ledtranslate_query_text( 'rest_route' );
	if ( '' === $route ) {
		$base = trailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) . rest_get_url_prefix();
		$path = wp_parse_url( ledtranslate_request_uri(), PHP_URL_PATH );
		if ( is_string( $path ) && str_starts_with( $path, $base . '/' ) ) {
			$route = substr( $path, strlen( $base ) );
		}
	}
	if ( ! ledtranslate_store_cart_route( $route ) ) {
		return '';
	}
	if ( $language = ledtranslate_commerce_language() ) {
		return $language;
	}
	// The Interactivity API mini-cart uses fetch directly. Its same-origin referrer carries the page language.
	$referrer = wp_parse_url( wp_get_raw_referer() ?: '' );
	$home = wp_parse_url( home_url( '/' ) );
	if ( ! isset( $referrer['scheme'], $referrer['host'] ) || $referrer['scheme'] !== $home['scheme'] ||
		0 !== strcasecmp( $referrer['host'], $home['host'] ) || ( $referrer['port'] ?? null ) !== ( $home['port'] ?? null ) ) {
		return '';
	}
	parse_str( $referrer['query'] ?? '', $query );
	if ( $language = ledtranslate_target( $query['ledtaal'] ?? '' ) ) {
		return $language;
	}
	$referrer_path = $referrer['path'] ?? '/';
	$home_path = trailingslashit( $home['path'] ?? '' );
	$relative = str_starts_with( $referrer_path, $home_path ) ? ledtranslate_page_path( '/' . substr( $referrer_path, strlen( $home_path ) ) ) : '';
	return ledtranslate_uses_language_paths() && $relative ? ledtranslate_path_language( $relative ) : '';
}

add_filter( 'determine_locale', static function ( $locale ) {
	return ledtranslate_wordpress_locale( ledtranslate_store_request_language() ) ?: $locale;
}, 20 );

add_action( 'wp_enqueue_scripts', static function () {
	if ( ! class_exists( 'WooCommerce' ) || ! ( $locale = ledtranslate_commerce_language() ) ) {
		return;
	}
	wp_register_script( 'ledtranslate-store-cart', plugins_url( 'assets/store-cart.js', __FILE__ ), array( 'wp-api-fetch' ), LEDTRANSLATE_VERSION );
	wp_add_inline_script( 'ledtranslate-store-cart', 'window.ledtranslateStoreCart = ' . wp_json_encode( array(
		'language' => $locale,
		'restRoot' => rest_url(),
	) ) . ';', 'before' );
	wp_enqueue_script( 'ledtranslate-store-cart' );
}, 40 );

add_filter( 'woocommerce_ajax_get_endpoint', static function ( $url ) {
	$locale = ledtranslate_commerce_language();
	if ( ! $locale ) {
		return $url;
	}
	// Leave WooCommerce's %%endpoint%% token intact for its client-side substitution.
	$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . 'ledtaal=' . $locale;
	$preview = ledtranslate_preview_nonce();
	return $preview ? $url . '&ledtranslate_proef=' . rawurlencode( $preview ) : $url;
}, 30 );

add_filter( 'woocommerce_gateway_title', static function ( $title, $id ) {
	$locale = ledtranslate_commerce_language();
	if ( ! $locale ) {
		return $title;
	}
	// The shop's configured Mollie titles can bypass both gettext and the text dictionary.
	$titles = array(
		'mollie_wc_gateway_creditcard'   => array( 'nl' => 'Kaart', 'en' => 'Card', 'fr' => 'Carte', 'de' => 'Karte' ),
		'mollie_wc_gateway_banktransfer' => array( 'nl' => 'Overschrijving', 'en' => 'Bank transfer', 'fr' => 'Virement bancaire', 'de' => 'Überweisung' ),
		'mollie_wc_gateway_kbc'          => array( 'nl' => 'KBC/CBC-Betaalknop', 'en' => 'KBC/CBC Payment Button', 'fr' => 'Bouton de paiement KBC / CBC', 'de' => 'KBC/CBC Zahlungsbutton' ),
		'mollie_wc_gateway_riverty'      => array( 'nl' => 'Achteraf betalen met Riverty', 'en' => 'Buy now, pay later with Riverty', 'fr' => 'Riverty', 'de' => 'Rechnung mit Riverty' ),
	);
	$labels = $titles[ $id ] ?? array();
	return ( $labels['nl'] ?? null ) === $title ? ( $labels[ $locale ] ?? $title ) : $title;
}, 30, 2 );

function ledtranslate_commerce_fragments( $fragments ) {
	$locale = ledtranslate_commerce_language() ?: 'nl';
	$dictionary = ledtranslate_dictionary( $locale, ledtranslate_commerce_page_path() );
	$dictionary = $dictionary['page'] + $dictionary['site'];
	if ( $locale === 'nl' && ! $dictionary ) {
		return $fragments;
	}
	foreach ( $fragments as $selector => $html ) {
		if ( is_string( $html ) && str_starts_with( ltrim( $html ), '<' ) ) {
			$fragments[ $selector ] = ledtranslate_render_fragment( $html, $locale, $dictionary );
		}
	}
	return $fragments;
}

add_filter( 'woocommerce_update_order_review_fragments', 'ledtranslate_commerce_fragments', 30 );
add_filter( 'woocommerce_add_to_cart_fragments', 'ledtranslate_commerce_fragments', 30 );

add_filter( 'woocommerce_cart_fragment_name', static function ( $key ) {
	$locale = ledtranslate_commerce_language();
	return $locale ? $key . '_ledtranslate_' . $locale : $key;
} );

function ledtranslate_store_cart_item( $item, $locale, $cart_dictionary ) {
	if ( ! is_array( $item ) || ! isset( $item['id'], $item['key'], $item['name'], $item['quantity'] ) ) {
		return $item;
	}
	$id = (int) $item['id'];
	$page = ledtranslate_page_path( wp_parse_url( (string) get_permalink( wp_get_post_parent_id( $id ) ?: $id ), PHP_URL_PATH ) );
	$dictionary = ( $page ? ledtranslate_front_dictionary( $locale, $page )['page'] : array() ) + $cart_dictionary;
	foreach ( array( 'name', 'short_description', 'description' ) as $field ) {
		if ( ! empty( $item[ $field ] ) && is_string( $item[ $field ] ) ) {
			$item[ $field ] = ledtranslate_render_fragment( $item[ $field ], $locale, $dictionary );
		}
	}
	if ( isset( $item['permalink'] ) ) {
		$item['permalink'] = ledtranslate_rewrite_link( $item['permalink'], $locale );
	}
	return $item;
}

add_filter( 'rest_request_after_callbacks', static function ( $response, $handler, $request ) {
	if ( ! preg_match( '~^/wc/store(?:/v[0-9]+)?/cart(?:/|$)~', $request->get_route() ) || is_wp_error( $response ) ||
		! ( $locale = ledtranslate_target( $request->get_query_params()['ledtaal'] ?? '' ) ?: ledtranslate_store_request_language() ?: ledtranslate_commerce_language() ) ) {
		return $response;
	}
	$response = rest_ensure_response( $response );
	$data = $response->get_data();
	if ( $response->get_status() >= 400 || ! is_array( $data ) ) {
		return $response;
	}
	$maps = ledtranslate_front_dictionary( $locale, ledtranslate_commerce_page_path() );
	$dictionary = $maps['page'] + $maps['site'];
	if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
		foreach ( $data['items'] as $key => $item ) {
			$data['items'][ $key ] = ledtranslate_store_cart_item( $item, $locale, $dictionary );
		}
	} elseif ( wp_is_numeric_array( $data ) ) {
		foreach ( $data as $key => $item ) {
			$data[ $key ] = ledtranslate_store_cart_item( $item, $locale, $dictionary );
		}
	} else {
		$data = ledtranslate_store_cart_item( $data, $locale, $dictionary );
	}
	$response->set_data( $data );
	return $response;
}, 20, 3 );

add_filter( 'woocommerce_cart_item_name', static function ( $name, $cart_item ) {
	$locale = ledtranslate_commerce_language();
	$product = $cart_item['data'] ?? null;
	if ( ! $locale || ! $product instanceof WC_Product || ! ( is_cart() || is_checkout() || wp_doing_ajax() || '' !== ledtranslate_query_text( 'wc-ajax' ) ) || ! is_string( $name ) ) {
		return $name;
	}
	$id = $product->get_parent_id() ?: $product->get_id();
	$page = ledtranslate_page_path( wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) );
	if ( ! $page ) { return $name; }
	static $maps = array();
	$maps[ $locale ][ $page ] ??= ledtranslate_dictionary( $locale, $page )['page'];
	$scanner = new WP_HTML_Tag_Processor( $name );
	while ( $scanner->next_token() ) {
		if ( $scanner->get_token_type() !== '#text' ) { continue; }
		$original = $scanner->get_modifiable_text();
		$source = ledtranslate_plain( $original );
		$key = ledtranslate_key( 'text', $source );
		if ( isset( $maps[ $locale ][ $page ][ $key ] ) && preg_match( '/^([\s\p{Z}]*).*?([\s\p{Z}]*)$/su', $original, $edges ) ) {
			$known = ledtranslate_legacy_dictionary( $locale, array( $source => array( 'text' => true ) ) );
			if ( ! isset( $known[ $key ] ) ) {
				$scanner->set_modifiable_text( $edges[1] . $maps[ $locale ][ $page ][ $key ] . $edges[2] );
			}
		}
	}
	return $scanner->get_updated_html();
}, 35, 2 );

function ledtranslate_render_fragment( $html, $locale, $dictionary = null ) {
	$start = '<!doctype html><html><head><title></title></head><body>';
	$end = '</body></html>';
	if ( $dictionary === null ) {
		$maps = ledtranslate_dictionary( $locale, ledtranslate_commerce_page_path() );
		$dictionary = $maps['page'] + $maps['site'];
	}
	$rendered = ledtranslate_render( $start . $html . $end, $locale, $dictionary );
	$first = strpos( $rendered, '<body>' );
	return $first === false || ! str_ends_with( $rendered, $end )
		? $html
		: substr( $rendered, $first + strlen( '<body>' ), -strlen( $end ) );
}

function ledtranslate_commerce_page_path() {
	$action = ledtranslate_query_text( 'wc-ajax' );
	$page = in_array( $action, array( 'update_order_review', 'checkout' ), true ) ? 'checkout' : 'cart';
	return ledtranslate_page_path( (string) wp_parse_url( wc_get_page_permalink( $page ), PHP_URL_PATH ) ) ?: '/';
}

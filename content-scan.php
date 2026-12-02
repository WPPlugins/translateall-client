<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_commerce_private_paths() {
	$paths = array();
	if ( function_exists( 'wc_get_page_id' ) ) {
		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $kind ) {
			$id = wc_get_page_id( $kind );
			$path = $id > 0 ? ledtranslate_page_path( wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) ) : '';
			if ( $path && $path !== '/' ) {
				$paths[] = $path;
			}
		}
	}
	return $paths;
}

function ledtranslate_public_post( $post ) {
	return $post instanceof WP_Post && $post->post_status === 'publish' && $post->post_password === '' &&
		in_array( $post->post_type, array( 'page', 'post', 'product' ), true );
}

function ledtranslate_queue_path( $value ) {
	$path = ledtranslate_page_path( $value );
	if ( ! $path || preg_match( '~\.[a-z0-9]{2,6}$~i', $path ) || ledtranslate_is_commerce_private_path( $path ) ) {
		return '';
	}
	return $path;
}

function ledtranslate_is_commerce_private_path( $path ) {
	foreach ( ledtranslate_commerce_private_paths() as $private ) {
		if ( $path === $private || str_starts_with( $path, $private . '/' ) ) {
			return true;
		}
	}
	return false;
}

function ledtranslate_scan_segments( $html, $include_head = false ) {
	list( $document ) = ledtranslate_document_parts( $html );
	$doc = WP_HTML_Processor::create_full_parser( $document );
	if ( ! $doc ) {
		return array();
	}
	$excluded = ledtranslate_excluded_tags();
	$blocked = null;
	$switcher_depth = 0;
	$segments = array();
	$page_only_kinds = ledtranslate_page_only_kinds();
	while ( $doc->next_token() ) {
		$path = $doc->get_breadcrumbs();
		if ( ledtranslate_is_switcher_token( $doc, $path, $switcher_depth ) || $doc->get_namespace() !== 'html' || array_intersect( $excluded, $path ) ) {
			continue;
		}
		$type = $doc->get_token_type();
		$open_tag = $type === '#tag' && ! $doc->is_tag_closer();
		$tag = $doc->get_tag();
		$depth = count( $path );
		$values = array();
		if ( $include_head && in_array( 'HEAD', $path, true ) ) {
			$values = apply_filters( 'ledtranslate_scan_head_fields', array(), $doc );
		} elseif ( in_array( 'BODY', $path, true ) ) {
			if ( $blocked !== null && ( $depth < $blocked || ( $open_tag && $depth === $blocked ) ) ) {
				$blocked = null;
			}
			if ( $tag === 'BODY' && $open_tag && preg_match( '/(?:^|\s)(?:woocommerce-(?:checkout|cart|account)|post-password-required|error404|search)(?:\s|$)/', (string) $doc->get_attribute( 'class' ) ) ) {
				return array();
			}
			if ( $open_tag && (
				( $tag === 'FORM' && ! $doc->has_class( 'cart' ) ) ||
				$doc->get_attribute( 'data-no-translation' ) !== null || $doc->get_attribute( 'translate' ) === 'no' ||
				preg_match( '/(?:^|\s)(?:woocommerce-(?:checkout|cart|account|mini-cart|reviews|notices-wrapper)|comment-list|comments-area|reviews_tab|ls-zero-cart-drawer|ls-cart-drawer|ls-drawer)(?:\s|$)/i', (string) $doc->get_attribute( 'class' ) ) ||
				in_array( $doc->get_attribute( 'id' ), array( 'wpadminbar', 'reviews', 'comments', 'review_form', 'ls-cart' ), true )
			) ) {
				$blocked ??= $depth;
			}
			if ( $blocked !== null ) {
				continue;
			}
			if ( $type === '#text' ) {
				$values['text'] = $doc->get_modifiable_text();
			} elseif ( $open_tag ) {
				foreach ( ledtranslate_attributes() as $attribute ) {
					$values[ $attribute ] = $doc->get_attribute( $attribute );
				}
			}
		}
		foreach ( $values as $kind => $value ) {
			$source = ledtranslate_plain( $value );
			if ( $source && preg_match( '/\p{L}/u', $source ) && ! in_array( $source, ledtranslate_languages(), true ) &&
				! is_email( $source ) && ! filter_var( $source, FILTER_VALIDATE_URL ) ) {
				$shared = ! in_array( $kind, $page_only_kinds, true ) && (bool) array_intersect( array( 'HEADER', 'FOOTER', 'NAV' ), $path );
				$key = ledtranslate_key( $kind, $source );
				if ( ! isset( $segments[ $key ] ) || $shared ) {
					$segments[ $key ] = array( 'kind' => $kind, 'source' => $source, 'shared' => $shared );
				}
			}
		}
	}
	return $doc->get_last_error() ? array() : $segments;
}

function ledtranslate_settings_input( $name ) {
	// Callers verify their form nonce and validate each field according to its format, including opaque keys.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? trim( wp_unslash( $_POST[ $name ] ) ) : '';
}

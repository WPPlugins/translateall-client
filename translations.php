<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_target( $code ) {
	return is_string( $code ) && $code !== '' && $code !== 'nl' && isset( ledtranslate_language_config()[ $code ] ) ? $code : '';
}

function ledtranslate_editor_language( $code ) {
	return $code === 'nl' ? 'nl' : ledtranslate_target( $code );
}

function ledtranslate_current_language() {
	if ( $alias = ledtranslate_request_language() ) {
		return $alias;
	}
	$query = ledtranslate_target( ledtranslate_query_text( 'ledtaal' ) );
	return $query ?: ledtranslate_incoming_language_path()['locale'];
}

function ledtranslate_table() {
	global $wpdb;
	return $wpdb->prefix . 'ledtranslate_strings';
}

function ledtranslate_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table = ledtranslate_table();
	$collation = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE $table (
		locale varchar(12) NOT NULL,
		scope_key char(64) NOT NULL,
		segment char(64) NOT NULL,
		kind varchar(20) NOT NULL,
		source text NOT NULL,
		translation text NOT NULL,
		PRIMARY KEY  (locale,scope_key,segment)
	) $collation;" );
}

function ledtranslate_plain( $value ) {
	if ( ! is_string( $value ) || strlen( $value ) > 12000 ) {
		return '';
	}
	return trim( preg_replace( '/[\s\p{Z}]+/u', ' ', wp_check_invalid_utf8( $value ) ) ?? '' );
}

function ledtranslate_path_has_unsafe_segments( $path ) {
	return preg_match( '~%(?:00|2f|5c)|(?:^|/)\.{1,2}(?:/|$)|[\x00-\x20\x7f]|\\\\~i', $path ) ||
		preg_match( '~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x20\x7f]~', rawurldecode( $path ) );
}

function ledtranslate_page_path( $value ) {
	if ( ! is_string( $value ) || ! str_starts_with( $value, '/' ) || str_starts_with( $value, '//' ) ||
		str_contains( $value, '\\' ) || preg_match( '/[\x00-\x20]/', $value ) || strlen( $value ) > 1024 ) {
		return '';
	}
	$path = wp_parse_url( $value, PHP_URL_PATH );
	if ( ! is_string( $path ) || ledtranslate_path_has_unsafe_segments( $path ) ||
		preg_match( '~(?:^|/)(?:wp-admin|wp-json|wp-content|wp-includes|wp-login\.php)(?:/|$)~i', rawurldecode( $path ) ) ) {
		return '';
	}
	if ( $alias = ledtranslate_request_language() ) {
		return ledtranslate_base_route( '/' . $alias . untrailingslashit( apply_filters( 'ledtranslate_request_relative_path', $path ) ) );
	}
	return ledtranslate_uses_language_paths() ? ledtranslate_base_route( $path ) : ( untrailingslashit( $path ) ?: '/' );
}

function ledtranslate_key( $kind, $source ) {
	if ( in_array( $kind, ledtranslate_page_only_kinds(), true ) ) {
		return $kind;
	}
	return $kind . ':' . $source;
}

function ledtranslate_page_only_kinds() {
	return apply_filters( 'ledtranslate_page_only_kinds', array() );
}

function ledtranslate_kinds() {
	return array_merge( array( 'text' ), ledtranslate_attributes(), ledtranslate_page_only_kinds() );
}

function ledtranslate_excluded_tags() {
	return array( 'SCRIPT', 'STYLE', 'TEMPLATE', 'NOSCRIPT', 'IFRAME', 'TEXTAREA', 'CODE', 'PRE', 'SVG', 'MATH' );
}

function ledtranslate_is_switcher_token( $parser, $path, &$switcher_depth ) {
	$depth = count( $path );
	$opening = $parser->get_token_type() === '#tag' && ! $parser->is_tag_closer();
	if ( $depth < $switcher_depth || ( $opening && $depth === $switcher_depth ) ) {
		$switcher_depth = 0;
	}
	if ( $opening && $parser->get_tag() === 'NAV' && $parser->get_attribute( 'data-ledtranslate-switcher' ) !== null ) {
		$switcher_depth = $depth;
	}
	return $switcher_depth > 0;
}

function ledtranslate_dictionary( $locale, $page ) {
	global $wpdb;
	$table = ledtranslate_table();
	$page_key = hash( 'sha256', $page );
	$site_key = hash( 'sha256', '' );
	// Read the custom translation table by its indexed keys. Public rendering reuses the per-request dictionary.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$rows = $wpdb->get_results( $wpdb->prepare(
		'SELECT scope_key, kind, source, translation FROM %i WHERE locale = %s AND scope_key IN (%s, %s)',
		$table, $locale, $site_key, $page_key
	), ARRAY_A );
	$maps = array( 'page' => array(), 'site' => array() );
	$kinds = ledtranslate_kinds();
	foreach ( (array) $rows as $row ) {
		if ( ! in_array( $row['kind'], $kinds, true ) ) {
			continue;
		}
		$scope = $row['scope_key'] === $site_key ? 'site' : 'page';
		$maps[ $scope ][ ledtranslate_key( $row['kind'], $row['source'] ) ] = $row['translation'];
	}
	return $maps;
}

function ledtranslate_front_dictionary( $locale, $page ) {
	static $loaded = array();
	return $loaded[ $locale ][ $page ] ??= ledtranslate_dictionary( $locale, $page );
}

function ledtranslate_attributes() {
	return array( 'placeholder', 'title', 'alt', 'aria-label', 'aria-description', 'aria-placeholder' );
}

function ledtranslate_segments_endpoint( WP_REST_Request $request ) {
	$locale = ledtranslate_editor_language( $request['locale'] );
	$page = ledtranslate_page_path( $request['page'] );
	if ( ! $locale || ! $page ) {
		return new WP_Error( 'invalid_translation_context', __( 'Choose a language and a local page path.', 'translateall-client' ), array( 'status' => 400 ) );
	}
	if ( 'POST' === $request->get_method() ) {
		if ( strlen( $request->get_body() ) > 180000 ) {
			return new WP_Error( 'translation_request_too_large', __( 'The request contains too much data.', 'translateall-client' ), array( 'status' => 413 ) );
		}
		if ( $request['lookup'] !== null ) {
			if ( $locale === 'nl' ) {
				return rest_ensure_response( (object) array() );
			}
			$items = $request['lookup'];
			$sources = array();
			if ( ! is_array( $items ) || count( $items ) > 200 ) {
				return new WP_Error( 'invalid_translation_lookup', __( 'The text list is too large.', 'translateall-client' ), array( 'status' => 400 ) );
			}
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					return new WP_Error( 'invalid_translation_lookup', __( 'The text list has an invalid format.', 'translateall-client' ), array( 'status' => 400 ) );
				}
				$kind = $item['kind'] ?? '';
				$source = ledtranslate_plain( $item['source'] ?? '' );
				if ( $source && in_array( $kind, ledtranslate_kinds(), true ) ) {
					$sources[ $source ][ $kind ] = true;
				}
			}
			return rest_ensure_response( (object) ledtranslate_legacy_dictionary( $locale, $sources ) );
		}
		$kind = $request['kind'];
		$source = ledtranslate_plain( $request['source'] );
		$dst = $request['translation'];
		$scope = $request['scope'];
		if ( ! in_array( $kind, ledtranslate_kinds(), true ) || ! $source ||
			! is_string( $dst ) || strlen( $dst ) > 12000 || ! in_array( $scope, array( 'page', 'site' ), true ) ||
			( $scope === 'site' && in_array( $kind, ledtranslate_page_only_kinds(), true ) ) ) {
			return new WP_Error( 'invalid_translation', __( 'The translation could not be saved.', 'translateall-client' ), array( 'status' => 400 ) );
		}
		global $wpdb;
		$table = ledtranslate_table();
		$row = array(
			'locale' => $locale,
			'scope_key' => hash( 'sha256', $scope === 'site' ? '' : $page ),
			'segment' => hash( 'sha256', ledtranslate_key( $kind, $source ) ),
		);
		$dst = trim( wp_check_invalid_utf8( $dst ) );
		// A write to the custom translation table is immediately visible to subsequent editor reads.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $dst === '' ? $wpdb->delete( $table, $row, array( '%s', '%s', '%s' ) ) :
			// Both write branches use the format arrays for the custom translation table.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->replace( $table, $row + array( 'kind' => $kind, 'source' => $source, 'translation' => $dst ), array_fill( 0, 6, '%s' ) );
		if ( false === $result ) {
			return new WP_Error( 'translation_save_failed', __( 'WordPress could not save the translation.', 'translateall-client' ), array( 'status' => 500 ) );
		}
		if ( $result && $scope === 'site' ) {
			// These hooks are provided by LiteSpeed Cache.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action( 'litespeed_purge_all' );
		} elseif ( $result ) {
			// These hooks are provided by LiteSpeed Cache.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			do_action( 'litespeed_purge_url', ledtranslate_language_url( home_url( $page ), $locale ) );
		}
	}
	$maps = ledtranslate_dictionary( $locale, $page );
	return rest_ensure_response( array(
		'page' => (object) $maps['page'], 'site' => (object) $maps['site'],
		'publicUrl' => ledtranslate_language_url( home_url( $page ), $locale ),
	) );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'ledtranslate/v1', '/strings', array(
		'methods' => array( 'GET', 'POST' ),
		'permission_callback' => static fn() => current_user_can( 'manage_options' ),
		'callback' => 'ledtranslate_segments_endpoint',
	) );
} );

function ledtranslate_rewrite_link( $href, $locale ) {
	if ( ! is_string( $href ) || $href === '' || str_starts_with( $href, '#' ) || str_starts_with( $href, '//' ) || str_contains( $href, '\\' ) ) {
		return $href;
	}
	$url = wp_parse_url( $href );
	if ( ! is_array( $url ) || ( isset( $url['scheme'] ) && ! in_array( $url['scheme'], array( 'http', 'https' ), true ) ) ) {
		return $href;
	}
	$home = wp_parse_url( home_url( '/' ) );
	if ( isset( $url['host'] ) && ( $url['host'] !== $home['host'] || ( $url['port'] ?? null ) !== ( $home['port'] ?? null ) ||
		( $url['scheme'] ?? '' ) !== $home['scheme'] ) ) {
		return $href;
	}
	$path = $url['path'] ?? '';
	if ( preg_match( '~(?:^|/)(?:wp-admin|wp-json|wp-login\.php|wp-content|wp-includes)(?:/|$)|\.[a-z0-9]{2,6}$~i', $path ) ) {
		return $href;
	}
	if ( isset( $url['query'] ) ) {
		wp_parse_str( $url['query'], $params );
		if ( array_intersect( array( 'ledtaal', 'add-to-cart', 'remove_item', 'undo_item', 'wc-ajax', '_wpnonce', 'download_file' ), array_keys( $params ) ) ) {
			return $href;
		}
	}
	return ledtranslate_language_url( $href, $locale );
}

function ledtranslate_document_parts( $html ) {
	$end = strripos( $html, '</html>' );
	if ( $end === false ) {
		return array( $html, '' );
	}
	$end += strlen( '</html>' );
	$suffix = substr( $html, $end );
	// Some page caches append diagnostic comments that the full HTML parser cannot read.
	if ( strlen( $suffix ) > 16384 || ! preg_match( '~\A(?:\s|<!--(?:[^-]|-(?!->))*-->)*\z~s', $suffix ) ) {
		return array( $html, '' );
	}
	return array( substr( $html, 0, $end ), $suffix );
}

function ledtranslate_mark_split_terms( $pattern, $text, $nodes, &$protected ) {
	if ( count( $nodes ) < 2 || ! preg_match_all( $pattern, $text, $matches, PREG_OFFSET_CAPTURE ) ) {
		return;
	}
	$node = 0;
	$length = strlen( $text );
	foreach ( $matches[0] as list( $term, $start ) ) {
		$end = $start + strlen( $term );
		while ( isset( $nodes[ $node + 1 ] ) && $nodes[ $node + 1 ][1] <= $start ) {
			++$node;
		}
		if ( ( $nodes[ $node + 1 ][1] ?? $length ) >= $end ) {
			continue;
		}
		for ( $i = $node; ( $nodes[ $i ][1] ?? $length ) < $end; ++$i ) {
			$protected[ $nodes[ $i ][0] ] = true;
		}
	}
}

function ledtranslate_split_term_tokens( $document, $pattern, $excluded ) {
	$scan = WP_HTML_Processor::create_full_parser( $document );
	$inline = array( 'A', 'ABBR', 'B', 'BDI', 'BDO', 'CITE', 'DEL', 'DFN', 'EM', 'FONT', 'I', 'INS', 'MARK', 'Q', 'S', 'SMALL', 'SPAN', 'STRIKE', 'STRONG', 'SUB', 'SUP', 'TIME', 'U', 'VAR', 'WBR' );
	$protected = array();
	$text = '';
	$nodes = array();
	$token = 0;
	$switcher_depth = 0;
	while ( $scan && $scan->next_token() ) {
		++$token;
		$type = $scan->get_token_type();
		$path = $scan->get_breadcrumbs();
		$boundary = ledtranslate_is_switcher_token( $scan, $path, $switcher_depth ) ||
			! in_array( 'BODY', $path, true ) || array_intersect( $excluded, $path ) ||
			$scan->get_namespace() !== 'html' || ( $type === '#tag' && ! in_array( $scan->get_tag(), $inline, true ) );
		if ( $boundary ) {
			ledtranslate_mark_split_terms( $pattern, $text, $nodes, $protected );
			$text = '';
			$nodes = array();
		} elseif ( $type === '#text' ) {
			// Use the displayed characters and preserve a space between adjacent text nodes when present.
			$value = preg_replace( '/[\s\p{Z}]+/u', ' ', $scan->get_modifiable_text() ) ?? '';
			if ( str_ends_with( $text, ' ' ) && str_starts_with( $value, ' ' ) ) {
				$value = substr( $value, 1 );
			}
			if ( $value !== '' ) {
				$nodes[] = array( $token, strlen( $text ) );
				$text .= $value;
			}
		}
	}
	ledtranslate_mark_split_terms( $pattern, $text, $nodes, $protected );
	return $protected;
}

function ledtranslate_render( $html, $locale, $dictionary ) {
	if ( ! is_string( $html ) || strlen( $html ) > 5000000 || stripos( $html, '<html' ) === false ||
		! method_exists( 'WP_HTML_Processor', 'create_full_parser' ) || ! method_exists( 'WP_HTML_Processor', 'set_modifiable_text' ) ) {
		return $html;
	}
	list( $document, $suffix ) = ledtranslate_document_parts( $html );
	$doc = WP_HTML_Processor::create_full_parser( $document );
	if ( ! $doc ) {
		return $html;
	}
	$excluded = ledtranslate_excluded_tags();
	$is_default = $locale === 'nl';
	if ( $is_default && ! $dictionary ) {
		return $html;
	}
	if ( ! $is_default && get_option( 'ledtranslate_legacy_dictionary' ) ) {
		$sources = array();
		$scan = WP_HTML_Processor::create_full_parser( $document );
		$switcher_depth = 0;
		while ( $scan && $scan->next_token() ) {
			$path = $scan->get_breadcrumbs();
			if ( ledtranslate_is_switcher_token( $scan, $path, $switcher_depth ) || ! in_array( 'BODY', $path, true ) ||
				array_intersect( $excluded, $path ) || $scan->get_namespace() !== 'html' ) {
				continue;
			}
			if ( '#text' === $scan->get_token_type() ) {
				$values = array( 'text' => $scan->get_modifiable_text() );
			} elseif ( '#tag' === $scan->get_token_type() && ! $scan->is_tag_closer() ) {
				$values = array();
				foreach ( ledtranslate_attributes() as $attribute ) {
					$values[ $attribute ] = $scan->get_attribute( $attribute );
				}
			} else {
				continue;
			}
			foreach ( $values as $kind => $value ) {
				$source = ledtranslate_plain( $value );
				if ( $source && ! isset( $dictionary[ ledtranslate_key( $kind, $source ) ] ) ) {
					$sources[ $source ][ $kind ] = true;
				}
			}
		}
		if ( $scan && ! $scan->get_last_error() ) {
			$dictionary += ledtranslate_legacy_dictionary( $locale, $sources );
		}
	}
	$pattern = $dictionary ? apply_filters( 'ledtranslate_inline_exclusion_pattern', '' ) : '';
	$protected = $pattern ? ledtranslate_split_term_tokens( $document, $pattern, $excluded ) : array();
	$token = 0;
	$switcher_depth = 0;
	while ( $doc->next_token() ) {
		++$token;
		$type = $doc->get_token_type();
		$tag = $doc->get_tag();
		if ( ! $is_default && $type === '#tag' && $tag === 'HTML' && ! $doc->is_tag_closer() ) {
			$doc->set_attribute( 'lang', $locale );
			if ( ledtranslate_language_rtl( $locale ) ) { $doc->set_attribute( 'dir', 'rtl' ); }
		}
		$path = $doc->get_breadcrumbs();
		if ( ledtranslate_is_switcher_token( $doc, $path, $switcher_depth ) || ! in_array( 'BODY', $path, true ) ||
			array_intersect( $excluded, $path ) || $doc->get_namespace() !== 'html' ) {
			continue;
		}
		if ( '#text' === $type ) {
			if ( isset( $protected[ $token ] ) ) {
				continue;
			}
			$text = $doc->get_modifiable_text();
			$key = ledtranslate_key( 'text', ledtranslate_plain( $text ) );
			if ( isset( $dictionary[ $key ] ) && preg_match( '/^([\s\p{Z}]*).*?([\s\p{Z}]*)$/su', $text, $edges ) ) {
				$translation = apply_filters( 'ledtranslate_rendered_translation', $dictionary[ $key ], ledtranslate_plain( $text ), $locale );
				if ( is_string( $translation ) ) {
					$doc->set_modifiable_text( $edges[1] . $translation . $edges[2] );
				}
			}
		} elseif ( '#tag' === $type && ! $doc->is_tag_closer() ) {
			foreach ( ledtranslate_attributes() as $attribute ) {
				$value = $doc->get_attribute( $attribute );
				$key = ledtranslate_key( $attribute, ledtranslate_plain( $value ) );
				if ( isset( $dictionary[ $key ] ) ) {
					$translation = apply_filters( 'ledtranslate_rendered_translation', $dictionary[ $key ], ledtranslate_plain( $value ), $locale );
					if ( is_string( $translation ) ) {
						$doc->set_attribute( $attribute, $translation );
					}
				}
			}
			if ( ! $is_default && $tag === 'A' && $doc->get_attribute( 'data-ledtranslate-language-link' ) === null ) {
				$href = $doc->get_attribute( 'href' );
				$new_href = ledtranslate_rewrite_link( $href, $locale );
				if ( $new_href !== $href ) {
					$doc->set_attribute( 'href', $new_href );
				}
			}
			if ( ! $is_default && $tag === 'FORM' && ledtranslate_query_commerce_locale() &&
				strtolower( (string) $doc->get_attribute( 'method' ) ) === 'post' ) {
				$action = $doc->get_attribute( 'action' );
				$destination = is_string( $action ) ? ledtranslate_page_path( wp_parse_url( $action, PHP_URL_PATH ) ) : '';
				if ( $destination && in_array( $destination, ledtranslate_commerce_private_paths(), true ) ) {
					$localized_action = ledtranslate_rewrite_link( $action, $locale );
					if ( $localized_action !== $action ) {
						$doc->set_attribute( 'action', $localized_action );
					}
				}
			}
		}
	}
	return $doc->get_last_error() ? $html : $doc->get_updated_html() . $suffix;
}

function ledtranslate_translate_template( $locale, $dictionary ) {
	$render = static fn( $html ) => ledtranslate_render( $html, $locale, $dictionary );
	if ( function_exists( 'wp_should_output_buffer_template_for_enhancement' ) ) {
		add_filter( 'wp_template_enhancement_output_buffer', $render );
		return;
	}

	// WordPress 6.8 loads the selected template directly and has no output filter.
	add_filter( 'template_include', static function ( $template ) use ( $render ) {
		if ( ! $template ) {
			return $template;
		}
		add_filter( 'ledtranslate_template_context', static fn() => array( $template, $render ) );
		return __DIR__ . '/translated-template.php';
	}, PHP_INT_MAX );
}

add_action( 'template_redirect', function () {
	$locale = ledtranslate_current_language();
	$page = ledtranslate_page_path( ledtranslate_request_uri() );
	if ( ! $page || is_feed() || is_preview() || wp_doing_ajax() ) {
		return;
	}
	if ( ! $locale ) {
		if ( ledtranslate_raw_source( $page ) || is_404() || is_embed() ||
			( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) ||
			( function_exists( 'is_account_page' ) && is_account_page() ) ) {
			return;
		}
		$dict = ledtranslate_front_dictionary( 'nl', $page );
		$dictionary = array_diff_key( $dict['page'] + $dict['site'], array_flip( ledtranslate_page_only_kinds() ) );
		if ( $dictionary ) {
			ledtranslate_translate_template( 'nl', $dictionary );
		}
		return;
	}
	if ( ! ledtranslate_commerce_language() && function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
		return;
	}
	nocache_headers();
	$dict = ledtranslate_front_dictionary( $locale, $page );
	ledtranslate_translate_template( $locale, $dict['page'] + $dict['site'] );
} );

add_shortcode( 'ledshop_taalkeuze', function () {
	$path = ledtranslate_page_path( ledtranslate_request_uri() ) ?: '/';
	$url = home_url( $path );
	$current = ledtranslate_current_language() ?: 'nl';
	$languages = ledtranslate_languages();
	$more = count( $languages ) > 4;
	$out = '<nav aria-label="Taal">';
	if ( $more ) {
		$out .= '<details class="lt-language-select"><summary>' . esc_html( $languages[ $current ] ) . '</summary><div class="lt-language-options">';
	}
	foreach ( $languages as $locale => $name ) {
		$link = ledtranslate_language_url( $url, 'nl' === $locale ? '' : $locale );
		$out .= ' <a href="' . esc_url( $link ) . '" lang="' . esc_attr( $locale ) . '" hreflang="' . esc_attr( $locale ) . '" data-ledtranslate-language-link' .
			' data-ledtranslate-choice="' . esc_attr( $locale ) . '"' .
			( $locale === $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $name ) . '</a>';
	}
	if ( $more ) { $out .= '</div></details>'; }
	$editor = ledtranslate_front_editor_url();
	if ( $editor && ! is_admin_bar_showing() ) {
		$out .= ' <a class="ledtranslate-edit-link" href="' . esc_url( $editor ) . '" data-ledtranslate-language-link aria-label="Pagina vertalen" title="Pagina vertalen">' .
			'<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c5 5 5 13 0 18-5-5-5-13 0-18z"/></svg></a>';
	}
	return $out . '</nav>';
} );

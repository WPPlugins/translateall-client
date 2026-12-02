<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_prepare_legacy_routes() {
	if ( ! class_exists( 'TRP_Translate_Press' ) ) {
		return new WP_Error( 'ledtranslate_missing_translation_source', __( 'The existing TranslatePress installation is required to retrieve the language URLs.', 'translateall-client' ) );
	}
	$settings = (array) get_option( 'trp_settings', array() );
	$default = (string) ( $settings['default-language'] ?? '' );
	$locales = array();
	foreach ( (array) ( $settings['publish-languages'] ?? array() ) as $locale ) {
		$short = ledtranslate_target( strtolower( substr( $locale, 0, 2 ) ) );
		if ( $short && ( $settings['url-slugs'][ $locale ] ?? '' ) === $short ) {
			$locales[ $short ] = $locale;
		}
	}
	if ( $default !== 'nl_BE' || count( $locales ) !== 3 || ( $settings['add-subdirectory-to-default-language'] ?? 'no' ) === 'yes' ) {
		return new WP_Error( 'ledtranslate_incompatible_locales', __( 'The existing language settings differ from the prepared store routes.', 'translateall-client' ) );
	}
	$source = TRP_Translate_Press::get_trp_instance()->get_component( 'url_converter' );
	$urls = array( home_url( '/' ) );
	$posts = get_posts( array(
		'fields' => 'ids', 'post_type' => array( 'page', 'post', 'product' ), 'post_status' => 'publish',
		'has_password' => false, 'numberposts' => -1, 'update_post_meta_cache' => false,
	) );
	foreach ( $posts as $id ) {
		$urls[] = get_permalink( $id );
	}
	foreach ( array( 'category', 'product_cat', 'product_tag', 'product_brand' ) as $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$link = get_term_link( $term );
			if ( ! is_wp_error( $link ) ) {
				$urls[] = $link;
			}
		}
	}
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$routes = array();
	$destinations = array();
	foreach ( array_unique( array_filter( $urls ) ) as $url ) {
		if ( wp_parse_url( $url, PHP_URL_HOST ) !== $host || wp_parse_url( $url, PHP_URL_QUERY ) ) {
			return new WP_Error( 'ledtranslate_incompatible_url', __( 'A store URL cannot be migrated reliably.', 'translateall-client' ) );
		}
		$base = untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ?: '/';
		foreach ( $locales as $code => $locale ) {
			$translated = $source->get_url_for_language( $locale, $url, '' );
			$path = untrailingslashit( (string) wp_parse_url( $translated, PHP_URL_PATH ) );
			if ( wp_parse_url( $translated, PHP_URL_HOST ) !== $host || ! preg_match( '~^/' . preg_quote( $code, '~' ) . '(?=/|$)~D', $path ) ) {
				return new WP_Error( 'ledtranslate_unmapped_route', __( 'A translated store URL could not be migrated:', 'translateall-client' ) . ' ' . esc_html( $base ) );
			}
			if ( isset( $destinations[ $path ] ) && $destinations[ $path ] !== $base ) {
				return new WP_Error( 'ledtranslate_route_conflict', __( 'Two store pages share the same translated URL:', 'translateall-client' ) . ' ' . esc_html( $path ) );
			}
			$destinations[ $path ] = $base;
			$routes[ $base ][ $code ] = $path;
		}
	}
	return array( 'routes' => $routes, 'default' => $default, 'locales' => $locales );
}

function ledtranslate_legacy_dictionary( $locale, $sources ) {
	$config = get_option( 'ledtranslate_legacy_dictionary', array() );
	$target = $config['locales'][ $locale ] ?? '';
	$origin = $config['default'] ?? '';
	if ( ! $sources || ! preg_match( '/^[a-zA-Z0-9_]+$/D', $origin ) || ! preg_match( '/^[a-zA-Z0-9_]+$/D', $target ) ) {
		return array();
	}
	global $wpdb;
	$table = $wpdb->prefix . 'trp_dictionary_' . strtolower( $origin ) . '_' . strtolower( $target );
	static $existing_tables = array();
	// The legacy table is checked once per request so a later import can see changes made by TranslatePress.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$exists = $existing_tables[ $table ] ??= (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	if ( $exists !== $table ) {
		return array();
	}
	$translations = array();
	foreach ( array_chunk( array_keys( $sources ), 120 ) as $chunk ) {
		$arguments = array_merge( array( $table ), $chunk );
		$values = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
		// TranslatePress owns this table. Import batches read its current rows through bound values.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare(
			// Only generated %s placeholders are interpolated. Original strings are bound via $arguments.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT original, translated FROM %i WHERE status > 0 AND translated <> '' AND original IN ($values) ORDER BY status DESC, id DESC", $arguments
		), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$original = ledtranslate_plain( $row['original'] );
			$translation = $row['translated'];
			if ( ! isset( $sources[ $original ] ) || strpos( $translation, '<' ) !== false || strlen( $translation ) > 12000 ) {
				continue;
			}
			foreach ( array_keys( $sources[ $original ] ) as $kind ) {
				$key = ledtranslate_key( $kind, $original );
				$translations[ $key ] ??= html_entity_decode( $translation, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
	}
	return $translations;
}

function ledtranslate_legacy_gettext( $fallback, $original, $domain, $context = 'trp_context', $plural = 0 ) {
	if ( ! ledtranslate_commerce_language() ) {
		return $fallback;
	}
	$locale = get_option( 'ledtranslate_legacy_dictionary', array() )['locales'][ ledtranslate_current_language() ] ?? '';
	if ( ! preg_match( '/^[a-zA-Z0-9_]+$/D', $locale ) ) {
		return $fallback;
	}
	global $wpdb;
	static $tables = array();
	static $maps = array();
	$table = $wpdb->prefix . 'trp_gettext_' . strtolower( $locale );
	$originals = $wpdb->prefix . 'trp_gettext_original_strings';
	foreach ( array( $table, $originals ) as $candidate ) {
		// The legacy table checks are memoized per request and refreshed on the next request.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$tables[ $candidate ] ??= $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $candidate ) ) ) === $candidate;
		if ( ! $tables[ $candidate ] ) {
			return $fallback;
		}
	}
	if ( ! isset( $maps[ $locale ][ $domain ] ) ) {
		$maps[ $locale ][ $domain ] = array();
		// The legacy translation map is memoized per locale and domain for this request.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT origin.original, origin.context, localized.plural_form, localized.translated
			 FROM %i AS localized JOIN %i AS origin ON origin.id = localized.original_id
			 WHERE origin.domain = %s AND localized.status IN (1, 2)
			 AND localized.translated <> '' ORDER BY localized.status DESC, localized.id DESC",
			$table, $originals, $domain
		), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$key = array( $row['context'] ?: 'trp_context', (int) $row['plural_form'] );
			$maps[ $locale ][ $domain ][ $row['original'] ][ $key[0] ][ $key[1] ] ??= $row['translated'];
		}
	}
	$translation = $maps[ $locale ][ $domain ][ $original ][ $context ][ $plural ] ?? $fallback;
	return apply_filters( 'ledtranslate_rendered_translation', $translation, $original, ledtranslate_current_language() ) ?? $original;
}

add_filter( 'gettext', 'ledtranslate_legacy_gettext', 50, 3 );
add_filter( 'gettext_with_context', static function ( $value, $text, $context, $domain ) {
	return ledtranslate_legacy_gettext( $value, $text, $domain, $context );
}, 50, 4 );

function ledtranslate_plural_form( $number ) {
	return ledtranslate_current_language() === 'fr' ? (int) ( $number > 1 ) : (int) ( $number != 1 );
}

add_filter( 'ngettext', static function ( $value, $single, $plural, $number, $domain ) {
	return ledtranslate_legacy_gettext( $value, $single, $domain, 'trp_context', ledtranslate_plural_form( $number ) );
}, 50, 5 );
add_filter( 'ngettext_with_context', static function ( $value, $single, $plural, $number, $context, $domain ) {
	return ledtranslate_legacy_gettext( $value, $single, $domain, $context, ledtranslate_plural_form( $number ) );
}, 50, 6 );

function ledtranslate_legacy_block_counts() {
	$config = get_option( 'ledtranslate_legacy_dictionary', array() );
	$default = $config['default'] ?? '';
	if ( ! preg_match( '/^[a-zA-Z0-9_]+$/D', $default ) ) {
		return array();
	}
	global $wpdb;
	$counts = array();
	foreach ( $config['locales'] ?? array() as $code => $locale ) {
		if ( ! preg_match( '/^[a-zA-Z0-9_]+$/D', $locale ) ) {
			continue;
		}
		$table = $wpdb->prefix . 'trp_dictionary_' . strtolower( $default ) . '_' . strtolower( $locale );
		// The migration page needs the current set of legacy tables when it shows import counts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			// These counts must reflect recent writes by TranslatePress on every migration page load.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$counts[ $code ] = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE block_type = 1 AND status > 0 AND translated <> ''", $table
			) );
		}
	}
	return $counts;
}

add_action( 'admin_menu', static function () {
	add_submenu_page( 'ledshop-vertalen', __( 'Import existing translations', 'translateall-client' ), __( 'Existing translations', 'translateall-client' ), 'manage_options', 'ledshop-vertalen-migratie', static function () {
		$count = count( (array) get_option( 'ledtranslate_verified_routes', array() ) );
		?>
		<div class="wrap lt-admin">
			<?php ledtranslate_admin_header( __( 'Migration', 'translateall-client' ), __( 'Import existing translations and language URLs.', 'translateall-client' ), 'ledshop-vertalen-migratie' ); ?>
			<div class="lt-card lt-secondary-page">
			<p><?php
			/* translators: %d is the number of saved original-language URLs. */
			echo esc_html( sprintf( __( 'Saved %d Dutch URLs with their linked language versions.', 'translateall-client' ), $count ) ); ?></p>
			<p><?php esc_html_e( 'Retrieve existing language URLs while TranslatePress is active. The original dictionaries remain available to the visual editor.', 'translateall-client' ); ?></p>
			<?php foreach ( ledtranslate_legacy_block_counts() as $language => $blocks ) : ?>
				<p><?php
				/* translators: 1: Language code. 2: Number of existing translation blocks. */
				echo esc_html( sprintf( __( '%1$s · %2$d existing translation blocks with HTML formatting', 'translateall-client' ), strtoupper( $language ), $blocks ) ); ?></p>
			<?php endforeach; ?>
			<?php if ( function_exists( 'wc_get_checkout_url' ) && $count ) : ?>
				<p><?php foreach ( ledtranslate_languages() as $code => $label ) :
					if ( ! ledtranslate_target( $code ) ) {
						continue;
					}
					$url = add_query_arg( array(
						'ledtaal' => $code, 'ledtranslate_proef' => wp_create_nonce( 'ledtranslate_checkout_proef' ),
					), wc_get_checkout_url() ); ?>
					<a class="button" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( __( 'Checkout preview ·', 'translateall-client' ) . ' ' . $label ); ?></a>
				<?php endforeach; ?></p>
			<?php endif; ?>
			<?php settings_errors( 'ledtranslate_migration' ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ledtranslate_prepare_migration">
				<?php wp_nonce_field( 'ledtranslate_prepare_migration' ); ?>
				<?php submit_button( __( 'Retrieve existing language URLs', 'translateall-client' ) ); ?>
			</form>
			</div>
			<?php ledtranslate_admin_footer(); ?>
		</div>
		<?php
	} );
}, 20 );

add_action( 'admin_post_ledtranslate_prepare_migration', static function () {
	if ( ledtranslate_request_method() !== 'POST' ) {
		wp_die( esc_html__( 'Use the settings form to save changes.', 'translateall-client' ), '', array( 'response' => 405 ) );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions.', 'translateall-client' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'ledtranslate_prepare_migration' );
	$data = ledtranslate_prepare_legacy_routes();
	if ( is_wp_error( $data ) ) {
		add_settings_error( 'ledtranslate_migration', 'ledtranslate_error', $data->get_error_message() );
	} else {
		update_option( 'ledtranslate_verified_routes', $data['routes'], false );
		update_option( 'ledtranslate_legacy_dictionary', array_diff_key( $data, array( 'routes' => true ) ), false );
		update_option( 'ledtranslate_path_languages', true, false );
		add_settings_error( 'ledtranslate_migration', 'ledtranslate_saved', __( 'The existing language URLs were saved.', 'translateall-client' ), 'success' );
	}
	set_transient( 'settings_errors', get_settings_errors(), 30 );
	wp_safe_redirect( add_query_arg( array( 'page' => 'ledshop-vertalen-migratie', 'settings-updated' => 'true' ), admin_url( 'admin.php' ) ) );
	exit;
} );

<?php
defined( 'ABSPATH' ) || exit;

const LEDTRANSLATE_FREE_AI_URL = 'https://www.gettranslateall.com/';
const LEDTRANSLATE_FREE_AI_JOB = 'ledtranslate_free_ai_visit';

function ledtranslate_free_ai_settings() {
	$settings = (array) get_option( 'ledtranslate_free_ai', array() ) + array(
		'enabled' => false, 'key' => '', 'remaining' => 0,
	);
	// Older installs may have a target saved with the key. Always use the current language.
	$settings['target'] = (string) get_option( 'ledtranslate_free_language', '' );
	return $settings;
}

function ledtranslate_free_ai_paid() {
	return function_exists( 'ledtranslate_paid' ) && ledtranslate_paid();
}

function ledtranslate_free_ai_encrypt( $key ) {
	if ( ! function_exists( 'openssl_encrypt' ) ) {
		return '';
	}
	$iv = random_bytes( 12 );
	$value = openssl_encrypt( $key, 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, $iv, $tag, 'translateall-free-ai' );
	return $value === false ? '' : base64_encode( $iv . $tag . $value );
}

function ledtranslate_free_ai_key( $encoded ) {
	$value = base64_decode( $encoded, true );
	if ( ! is_string( $value ) || strlen( $value ) <= 28 || ! function_exists( 'openssl_decrypt' ) ) {
		return '';
	}
	return openssl_decrypt( substr( $value, 28 ), 'aes-256-gcm', hash( 'sha256', wp_salt( 'auth' ), true ), OPENSSL_RAW_DATA, substr( $value, 0, 12 ), substr( $value, 12, 16 ), 'translateall-free-ai' ) ?: '';
}

function ledtranslate_free_ai_request( $action, $key, $target, $sources = array() ) {
	$body = array( 'site' => home_url( '/' ), 'locale' => ledtranslate_language_tag( $target ) );
	if ( $sources ) {
		$body['sources'] = $sources;
	}
	$response = wp_safe_remote_post( add_query_arg( 'rest_route', '/translateall/v1/free-ai/' . $action, LEDTRANSLATE_FREE_AI_URL ), array(
		'timeout' => 23,
		'redirection' => 0,
		'limit_response_size' => 196608,
		'headers' => array( 'Content-Type' => 'application/json', 'X-TranslateAll-Key' => $key ),
		'body' => wp_json_encode( $body ),
	) );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	$status = (int) wp_remote_retrieve_response_code( $response );
	if ( $status !== 200 || ! is_int( $data['remaining'] ?? null ) || $data['remaining'] < 0 || $data['remaining'] > 3000 ) {
		return new WP_Error( $status === 402 ? 'tac_quota' : 'ledtranslate_free_ai_service', __( 'Free AI could not complete the request. Check the key, site address and target language.', 'translateall-client' ) );
	}
	return $data;
}

add_filter( 'ledtranslate_admin_sections', static function ( $sections ) {
	if ( ! ledtranslate_free_ai_paid() ) {
		$sections['ledshop-vertalen-free-ai'] = __( 'Free AI', 'translateall-client' );
	}
	return $sections;
} );

add_action( 'admin_menu', static function () {
	if ( ! ledtranslate_free_ai_paid() ) {
		add_submenu_page( 'ledshop-vertalen', __( 'Free AI', 'translateall-client' ), __( 'Free AI', 'translateall-client' ), 'manage_options', 'ledshop-vertalen-free-ai', 'ledtranslate_free_ai_page' );
	}
}, 25 );

add_action( 'admin_post_ledtranslate_free_ai', static function () {
	if ( ! current_user_can( 'manage_options' ) || ledtranslate_request_method() !== 'POST' || ledtranslate_free_ai_paid() ) {
		wp_die( esc_html__( 'You cannot change Free AI settings.', 'translateall-client' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'ledtranslate_free_ai' );
	$settings = ledtranslate_free_ai_settings();
	$input = ledtranslate_settings_input( 'free_ai_key' );
	$target = (string) get_option( 'ledtranslate_free_language', '' );
	$notice = 'saved';
	if ( ledtranslate_settings_input( 'disconnect' ) === '1' ) {
		delete_option( 'ledtranslate_free_ai' );
		wp_clear_scheduled_hook( LEDTRANSLATE_FREE_AI_JOB );
	} elseif ( ledtranslate_settings_input( 'enabled' ) !== '1' ) {
		$settings['enabled'] = false;
		update_option( 'ledtranslate_free_ai', $settings, false );
		wp_clear_scheduled_hook( LEDTRANSLATE_FREE_AI_JOB );
	} else {
		$key = $input ?: ledtranslate_free_ai_key( $settings['key'] );
		if ( ! ledtranslate_target( $target ) || ! preg_match( '/^taf_[a-f0-9]{64}$/D', $key ) || ! ( $encoded = ledtranslate_free_ai_encrypt( $key ) ) ) {
			$notice = 'key';
		} else {
			$status = ledtranslate_free_ai_request( 'status', $key, $target );
			if ( is_wp_error( $status ) ) {
				$notice = 'service';
			} else {
				update_option( 'ledtranslate_free_ai', array( 'enabled' => true, 'key' => $encoded, 'target' => $target, 'remaining' => $status['remaining'] ), false );
			}
		}
	}
	wp_safe_redirect( add_query_arg( 'free_ai_status', $notice, admin_url( 'admin.php?page=ledshop-vertalen-free-ai' ) ), 303 );
	exit;
} );

function ledtranslate_free_ai_page() {
	$s = ledtranslate_free_ai_settings();
	$notice = ledtranslate_query_text( 'free_ai_status' );
	?>
	<div class="wrap lt-admin">
		<?php ledtranslate_admin_header( __( 'Free AI', 'translateall-client' ), __( 'Automatically translate visited public pages with your one-time 3,000-word allowance.', 'translateall-client' ), 'ledshop-vertalen-free-ai' ); ?>
		<?php if ( $notice === 'saved' ) : ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'Free AI settings saved.', 'translateall-client' ); ?></p></div>
		<?php elseif ( $notice === 'key' || $notice === 'service' ) : ?>
			<div class="notice notice-error"><p><?php esc_html_e( 'Free AI could not connect. Set a target language, use the key emailed for this site and make sure OpenSSL is available.', 'translateall-client' ); ?></p></div>
		<?php endif; ?>
		<section class="lt-card lt-stack lt-form-area" aria-labelledby="lt-free-ai-title">
			<h2 id="lt-free-ai-title"><?php esc_html_e( 'Automatic translation', 'translateall-client' ); ?></h2>
			<p><?php esc_html_e( 'Choose a target language in Languages. If you change it, you can keep using the same key and remaining AI words on this site.', 'translateall-client' ); ?></p>
			<?php if ( $s['key'] ) : ?>
				<dl class="lt-balance">
					<dt><?php esc_html_e( 'AI words remaining', 'translateall-client' ); ?></dt>
					<dd><?php echo esc_html( number_format_i18n( $s['remaining'] ) ); ?></dd>
				</dl>
				<?php if ( ! ledtranslate_target( $s['target'] ) ) : ?><p><?php esc_html_e( 'Free AI is paused. Choose a target language in Languages to resume.', 'translateall-client' ); ?></p><?php endif; ?>
				<?php if ( ! $s['remaining'] ) : ?><p><?php esc_html_e( 'Your AI allowance is used up. Your saved translations remain available and you can continue translating manually.', 'translateall-client' ); ?></p><?php endif; ?>
			<?php endif; ?>
			<form class="lt-stack" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="ledtranslate_free_ai">
				<?php wp_nonce_field( 'ledtranslate_free_ai' ); ?>
				<div class="lt-field"><label for="lt-free-ai-key"><?php esc_html_e( 'Free AI key', 'translateall-client' ); ?></label>
					<input type="password" id="lt-free-ai-key" name="free_ai_key" maxlength="68" autocomplete="off"<?php if ( $s['key'] ) : ?> aria-describedby="lt-free-ai-key-help"<?php endif; ?>>
					<?php if ( $s['key'] ) : ?><p id="lt-free-ai-key-help"><?php esc_html_e( 'Leave blank to keep your current key.', 'translateall-client' ); ?></p><?php endif; ?>
					<a class="lt-field-link" href="<?php echo esc_url( LEDTRANSLATE_FREE_AI_URL . 'my-account/translateall/#tac-free-ai' ); ?>"><?php esc_html_e( 'Get a Free AI key', 'translateall-client' ); ?></a>
				</div>
				<div class="lt-option">
					<label class="lt-check"><input name="enabled" type="checkbox" value="1" aria-describedby="lt-free-ai-opt-in" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'Automatically translate visited public pages', 'translateall-client' ); ?></label>
					<p id="lt-free-ai-opt-in"><?php esc_html_e( 'When enabled, TranslateAll sends eligible public text, the target language and your site address to the hosted service. Processing uses OpenAI. Saved or manually translated text is kept.', 'translateall-client' ); ?>
					<a href="<?php echo esc_url( LEDTRANSLATE_FREE_AI_URL . 'privacy-policy/' ); ?>"><?php esc_html_e( 'Privacy policy', 'translateall-client' ); ?></a></p>
				</div>
				<div class="lt-form-actions">
					<button type="submit" class="lt-button lt-primary"><?php esc_html_e( 'Save Free AI settings', 'translateall-client' ); ?></button>
					<?php if ( $s['key'] ) : ?><button class="lt-button" name="disconnect" value="1" type="submit"><?php esc_html_e( 'Disconnect', 'translateall-client' ); ?></button><?php endif; ?>
				</div>
			</form>
			<p><a href="<?php echo esc_url( LEDTRANSLATE_FREE_AI_URL . 'plans/' ); ?>"><?php esc_html_e( 'See plans with more AI words', 'translateall-client' ); ?></a></p>
		</section>
		<?php ledtranslate_admin_footer(); ?>
	</div>
	<?php
}

function ledtranslate_free_ai_enabled( $settings ) {
	return $settings['enabled'] && $settings['remaining'] > 0 && $settings['key'] &&
		$settings['target'] === get_option( 'ledtranslate_free_language', '' ) &&
		ledtranslate_target( $settings['target'] ) && ! ledtranslate_free_ai_paid();
}

function ledtranslate_free_ai_source( $post_id ) {
	if ( $post_id && ! ledtranslate_public_post( get_post( $post_id ) ) ) {
		return array();
	}
	$url = $post_id ? get_permalink( $post_id ) : home_url( '/' );
	$home = wp_parse_url( home_url( '/' ) );
	$parts = $url ? wp_parse_url( $url ) : false;
	if ( ! is_array( $parts ) || ( $parts['scheme'] ?? '' ) !== $home['scheme'] ||
		( $parts['host'] ?? '' ) !== $home['host'] || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) ||
		isset( $parts['query'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return array();
	}
	$path = ledtranslate_queue_path( $parts['path'] ?? '/' );
	return $path ? array( $url, $path ) : array();
}

function ledtranslate_free_ai_schedule_visit() {
	$s = ledtranslate_free_ai_settings();
	if ( ! ledtranslate_free_ai_enabled( $s ) || ledtranslate_request_method() !== 'GET' || is_feed() || is_preview() ||
		is_embed() || is_404() || is_search() || is_paged() ||
		( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public query names only, never free-form paths or text.
	if ( array_diff( array_keys( $_GET ), array( 'ledtaal' ) ) || ( ! is_singular() && ! is_front_page() ) ) {
		return;
	}
	$id = is_singular() && ! is_front_page() ? get_queried_object_id() : 0;
	if ( is_singular() && ! ledtranslate_public_post( get_queried_object() ) ) {
		return;
	}
	$source = ledtranslate_free_ai_source( $id );
	if ( ! $source || ledtranslate_queue_path( ledtranslate_request_uri() ) !== $source[1] ||
		get_transient( 'ledtranslate_free_ai_done_' . $id . '_' . $s['target'] ) ) {
		return;
	}
	wp_schedule_single_event( time() + 5, LEDTRANSLATE_FREE_AI_JOB, array( $id, $s['target'] ) );
}
add_action( 'template_redirect', 'ledtranslate_free_ai_schedule_visit', 8 );

function ledtranslate_free_ai_count( $source ) {
	$count = preg_match_all( '/\p{Han}|(?:(?!\p{Han})[\p{L}\p{N}\p{M}])+(?:[’\x{27}-](?:(?!\p{Han})[\p{L}\p{N}\p{M}])+)*+/u', $source );
	return $count === false ? 0 : max( 1, $count );
}

function ledtranslate_free_ai_batch( $target, $path, $html, $remaining ) {
	$dict = ledtranslate_dictionary( $target, $path );
	$missing = array_diff_key( ledtranslate_scan_segments( $html ), $dict['page'], $dict['site'] );
	$legacy_sources = array();
	foreach ( $missing as $item ) {
		$legacy_sources[ $item['source'] ][ $item['kind'] ] = true;
	}
	$missing = array_diff_key( $missing, ledtranslate_legacy_dictionary( $target, $legacy_sources ) );
	$batch = array();
	$bytes = 0;
	foreach ( $missing as $item ) {
		$size = strlen( $item['source'] );
		$words = ledtranslate_free_ai_count( $item['source'] );
		if ( ! $words || $words > $remaining || $size > 8000 || $size > 128 * $words ) {
			continue;
		}
		if ( count( $batch ) >= 24 || $bytes + $size > 8000 ) {
			break;
		}
		$batch[] = $item;
		$bytes += $size;
		$remaining -= $words;
	}
	return $batch;
}

function ledtranslate_free_ai_store( $target, $path, $batch, $values ) {
	global $wpdb;
	if ( ! is_array( $values ) || ! array_is_list( $values ) || count( $batch ) !== count( $values ) ) {
		return false;
	}
	$values = array_map( 'ledtranslate_plain', $values );
	if ( in_array( '', $values, true ) ) {
		return false;
	}
	$table = ledtranslate_table();
	$page_scope = hash( 'sha256', $path );
	$site_scope = hash( 'sha256', '' );
	foreach ( $batch as $i => $item ) {
		$segment = hash( 'sha256', ledtranslate_key( $item['kind'], $item['source'] ) );
		// Respect translations saved manually even if they were added while the AI request was running.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (locale, scope_key, segment, kind, source, translation)
			 SELECT %s, %s, %s, %s, %s, %s WHERE NOT EXISTS
			 (SELECT 1 FROM %i WHERE locale = %s AND scope_key IN (%s, %s) AND segment = %s)
			 ON DUPLICATE KEY UPDATE segment = segment',
			$table, $target, $item['shared'] ? $site_scope : $page_scope, $segment, $item['kind'], $item['source'], $values[ $i ],
			$table, $target, $page_scope, $site_scope, $segment
		) );
		if ( $result === false ) {
			return false;
		}
	}
	return true;
}

function ledtranslate_free_ai_release_lock( $expires ) {
	global $wpdb;
	$lock = 'ledtranslate_free_ai_lock';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, $lock, (string) $expires ) );
	wp_cache_delete( $lock, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	return $deleted === 1;
}

function ledtranslate_free_ai_claim_lock( $expires ) {
	global $wpdb;
	// A duplicate option must not refresh another worker's lock.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return 1 === $wpdb->query( $wpdb->prepare(
		'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)',
		$wpdb->options, 'ledtranslate_free_ai_lock', (string) $expires, 'off'
	) );
}

function ledtranslate_free_ai_run_visit( $id, $target ) {
	$s = ledtranslate_free_ai_settings();
	if ( ! ledtranslate_free_ai_enabled( $s ) || $s['target'] !== $target ) {
		return;
	}
	$expires = time() + 120;
	if ( ! ledtranslate_free_ai_claim_lock( $expires ) ) {
		wp_cache_delete( 'ledtranslate_free_ai_lock', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$previous = (int) get_option( 'ledtranslate_free_ai_lock', 0 );
		if ( ! $previous || $previous > time() || ! ledtranslate_free_ai_release_lock( $previous ) || ! ledtranslate_free_ai_claim_lock( $expires ) ) {
			wp_schedule_single_event( time() + 130, LEDTRANSLATE_FREE_AI_JOB, array( $id, $target ) );
			return;
		}
	}
	$recent = 'ledtranslate_free_ai_done_' . $id . '_' . $target;
	try {
		$source = ledtranslate_free_ai_source( $id );
		if ( ! $source || ! ( $key = ledtranslate_free_ai_key( $s['key'] ) ) ) {
			return;
		}
		list( $url, $path ) = $source;
		$raw = wp_safe_remote_get( add_query_arg( 'ledtranslate_source', '1', $url ), array(
			'timeout' => 12, 'redirection' => 0, 'limit_response_size' => 5000000, 'cookies' => array(),
			'headers' => array( 'Accept' => 'text/html', 'X-TranslateAll-Source' => ledtranslate_source_token( $path, intdiv( time(), 300 ) ) ),
		) );
		$html = wp_remote_retrieve_body( $raw );
		if ( (int) wp_remote_retrieve_response_code( $raw ) !== 200 ||
			stripos( (string) wp_remote_retrieve_header( $raw, 'content-type' ), 'text/html' ) !== 0 || stripos( $html, '</body' ) === false ) {
			set_transient( $recent, 1, 5 * MINUTE_IN_SECONDS );
			return;
		}
		$batch = ledtranslate_free_ai_batch( $target, $path, $html, $s['remaining'] );
		if ( ! $batch ) {
			set_transient( $recent, 1, 10 * MINUTE_IN_SECONDS );
			return;
		}
		wp_cache_delete( 'ledtranslate_free_ai', 'options' );
		$current = ledtranslate_free_ai_settings();
		if ( $current !== $s || ! ledtranslate_free_ai_enabled( $current ) ) {
			return;
		}
		$data = ledtranslate_free_ai_request( 'translate', $key, $target, array_column( $batch, 'source' ) );
		wp_cache_delete( 'ledtranslate_free_ai', 'options' );
		if ( is_wp_error( $data ) && $data->get_error_code() === 'tac_quota' ) {
			$status = ledtranslate_free_ai_request( 'status', $key, $target );
			if ( ! is_wp_error( $status ) && ledtranslate_free_ai_settings() === $s ) {
				update_option( 'ledtranslate_free_ai', array_replace( $s, array( 'remaining' => $status['remaining'] ) ), false );
			}
		}
		if ( is_wp_error( $data ) || ! ledtranslate_free_ai_store( $target, $path, $batch, $data['translations'] ?? null ) ) {
			set_transient( $recent, 1, 5 * MINUTE_IN_SECONDS );
			return;
		}
		if ( ledtranslate_free_ai_settings() === $s ) {
			update_option( 'ledtranslate_free_ai', array_replace( $s, array( 'remaining' => $data['remaining'] ) ), false );
		}
		if ( $data['remaining'] > 0 ) {
			wp_schedule_single_event( time() + 30, LEDTRANSLATE_FREE_AI_JOB, array( $id, $target ) );
		}
	} finally {
		ledtranslate_free_ai_release_lock( $expires );
	}
}
add_action( LEDTRANSLATE_FREE_AI_JOB, 'ledtranslate_free_ai_run_visit', 10, 2 );

add_action( 'wp_after_insert_post', static function ( $id, $post ) {
	if ( ledtranslate_public_post( $post ) ) {
		$target = ledtranslate_free_ai_settings()['target'];
		delete_transient( 'ledtranslate_free_ai_done_' . $id . '_' . $target );
		if ( (int) get_option( 'page_on_front' ) === $id ) {
			delete_transient( 'ledtranslate_free_ai_done_0_' . $target );
		}
	}
}, 10, 2 );

<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_word_counter_types() {
	$types = array( 'page' => __( 'Pages', 'translateall-client' ), 'post' => __( 'Posts', 'translateall-client' ) );
	if ( post_type_exists( 'product' ) ) {
		$types['product'] = __( 'WooCommerce products', 'translateall-client' );
	}
	return $types;
}

function ledtranslate_count_source_words( $source ) {
	$source = preg_replace( '~https?://[^\s<>"\']+|\{\{.*?\}\}|\{%.*?%\}|%\d*\$?[sd]~u', ' ', $source ) ?? '';
	$words = preg_match_all( '/\p{Han}|(?:(?!\p{Han})[\p{L}\p{N}\p{M}])+(?:[’\x{27}-](?:(?!\p{Han})[\p{L}\p{N}\p{M}])+)*+/u', $source );
	return $words === false ? 0 : $words;
}

function ledtranslate_word_counter_segments( WP_Post $post ) {
	$content = strip_shortcodes( $post->post_content );
	$title = esc_html( $post->post_title );
	$excerpt = esc_html( ledtranslate_plain( wp_strip_all_tags( $post->post_excerpt ) ) );
	$html = '<!doctype html><html lang="en"><body><h1>' . $title . '</h1><p>' . $excerpt . '</p><div>' . $content . '</div></body></html>';
	return ledtranslate_scan_segments( $html, false );
}

function ledtranslate_word_counter_translation_keys( $locale, $scopes ) {
	global $wpdb;
	$scopes = array_values( array_unique( $scopes ) );
	if ( ! $scopes ) {
		return array();
	}
	$placeholders = implode( ', ', array_fill( 0, count( $scopes ), '%s' ) );
	$arguments = array_merge( array( ledtranslate_table(), $locale ), $scopes );
	// Each batch needs current translations for its set of scopes in the custom translation table.
	// The arguments array contains the two fixed values followed by every bounded scope value.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
	$rows = $wpdb->get_results( $wpdb->prepare(
		// Only generated %s placeholders are interpolated. Each scope is bound below.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		"SELECT scope_key, segment FROM %i WHERE locale = %s AND scope_key IN ($placeholders) AND translation <> ''",
		$arguments
	), ARRAY_A );
	$keys = array();
	foreach ( (array) $rows as $row ) {
		$keys[ $row['scope_key'] ][ $row['segment'] ] = true;
	}
	return $keys;
}

function ledtranslate_word_counter_batch( WP_REST_Request $request ) {
	$type = $request['type'];
	$locale = ledtranslate_editor_language( $request['locale'] );
	if ( ! is_string( $type ) || ! isset( ledtranslate_word_counter_types()[ $type ] ) || ! $locale ) {
		return new WP_Error( 'ledtranslate_word_count_input', __( 'Choose an active content type and language.', 'translateall-client' ), array( 'status' => 400 ) );
	}
	$page = max( 1, absint( $request['page'] ) );
	$size = 12;
	$ids = get_posts( array(
		'post_type' => $type, 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids',
		'posts_per_page' => $size + 1, 'offset' => ( $page - 1 ) * $size, 'orderby' => 'ID', 'order' => 'ASC',
		'no_found_rows' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false,
	) );
	$next = count( $ids ) > $size ? $page + 1 : 0;
	$ids = array_slice( $ids, 0, $size );
	_prime_post_caches( $ids, false, false );
	$posts = $scopes = array();
	foreach ( $ids as $id ) {
		$post = get_post( $id );
		if ( ! ledtranslate_public_post( $post ) ) {
			continue;
		}
		$page_path = ledtranslate_queue_path( wp_parse_url( get_permalink( $post ), PHP_URL_PATH ) );
		if ( ! $page_path ) {
			continue;
		}
		$posts[ $id ] = $post;
		$scopes[ $id ] = hash( 'sha256', $page_path );
	}
	$site = hash( 'sha256', '' );
	$all_keys = $locale !== 'nl' && $posts ? ledtranslate_word_counter_translation_keys( $locale, array_merge( $scopes, array( $site ) ) ) : array();
	$words = $missing = 0;
	$resources = count( $posts );
	foreach ( $posts as $id => $post ) {
		$local = $all_keys[ $scopes[ $id ] ] ?? array();
		$shared = $all_keys[ $site ] ?? array();
		foreach ( ledtranslate_word_counter_segments( $post ) as $key => $segment ) {
			$words_in_segment = ledtranslate_count_source_words( $segment['source'] );
			$words += $words_in_segment;
			if ( $locale !== 'nl' ) {
				$hash = hash( 'sha256', $key );
				if ( ! isset( $local[ $hash ] ) && ! isset( $shared[ $hash ] ) ) {
					$missing += $words_in_segment;
				}
			}
		}
	}
	return rest_ensure_response( compact( 'resources', 'words', 'missing', 'next' ) );
}

add_action( 'rest_api_init', static function () {
	register_rest_route( 'ledtranslate/v1', '/word-count', array(
		'methods' => 'POST',
		'permission_callback' => static fn() => current_user_can( 'manage_options' ),
		'callback' => 'ledtranslate_word_counter_batch',
		'args' => array(
			'type' => array( 'type' => 'string', 'required' => true ),
			'locale' => array( 'type' => 'string', 'required' => true ),
			'page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100000, 'default' => 1 ),
		),
	) );
} );

add_action( 'admin_menu', static function () {
	add_submenu_page( 'ledshop-vertalen', __( 'TranslateAll word counter', 'translateall-client' ), __( 'Word counter', 'translateall-client' ), 'manage_options', 'ledshop-vertalen-word-count', 'ledtranslate_word_counter_page' );
}, 23 );

add_action( 'admin_enqueue_scripts', static function () {
	if ( ledtranslate_query_text( 'page' ) === 'ledshop-vertalen-word-count' ) {
		wp_enqueue_script( 'ledtranslate-word-counter', plugins_url( 'assets/word-counter.js', __FILE__ ), array(), LEDTRANSLATE_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		wp_localize_script( 'ledtranslate-word-counter', 'ledtranslateWordMessages', array(
			'started' => __( 'Scan started.', 'translateall-client' ),
			'counting' => __( 'Counting · ', 'translateall-client' ),
			'failed' => __( 'Scan failed.', 'translateall-client' ),
			'failedShort' => __( 'Scan failed', 'translateall-client' ),
			'pageError' => __( 'Unexpected pagination.', 'translateall-client' ),
			'partial' => __( 'Scan finished with errors. Retry for a complete count.', 'translateall-client' ),
			'complete' => __( 'Scan complete.', 'translateall-client' ),
		) );
	}
} );

function ledtranslate_word_counter_page() {
	$languages = ledtranslate_languages();
	$selected = 'nl';
	$rows = array();
	$complete = true;
	if ( ledtranslate_request_method() === 'POST' && isset( $_POST['ta_word_counter_scan'] ) ) {
		check_admin_referer( 'ledtranslate_word_counter_scan' );
		$selected = ledtranslate_editor_language( sanitize_text_field( ledtranslate_settings_input( 'locale' ) ) ) ?: 'nl';
		foreach ( ledtranslate_word_counter_types() as $type => $label ) {
			$group = array( 'resources' => 0, 'words' => 0, 'missing' => 0 );
			$page = 1;
			do {
				$request = new WP_REST_Request( 'POST' );
				$request->set_body_params( array( 'type' => $type, 'locale' => $selected, 'page' => $page ) );
				$batch = ledtranslate_word_counter_batch( $request )->get_data();
				foreach ( $group as $metric => $value ) {
					$group[ $metric ] += $batch[ $metric ];
				}
				$page = $batch['next'];
			} while ( $page && $page <= 10 );
			$complete = $complete && ! $page;
			$rows[ $label ] = $group;
		}
	}
	?>
	<div class="wrap lt-admin">
		<?php ledtranslate_admin_header( __( 'Website word counter', 'translateall-client' ), __( 'Estimate how many translatable source words your site has and how many still need translation per language.', 'translateall-client' ), 'ledshop-vertalen-word-count' ); ?>
		<div class="lt-stack lt-form-area">
			<section class="lt-card lt-stack" id="lt-word-counter" data-endpoint="<?php echo esc_url( rest_url( 'ledtranslate/v1/word-count' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-types="<?php echo esc_attr( wp_json_encode( ledtranslate_word_counter_types() ) ); ?>">
				<h2><?php esc_html_e( 'Scan public content', 'translateall-client' ); ?></h2>
				<p><?php esc_html_e( 'The scan counts saved titles, excerpts, content and alt text in published pages, posts and product descriptions. It excludes dynamic theme text, drafts, password-protected pages, checkout and SEO fields from other plugins.', 'translateall-client' ); ?></p>
				<form class="lt-inline-form" method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=ledshop-vertalen-word-count' ) ); ?>">
					<?php wp_nonce_field( 'ledtranslate_word_counter_scan' ); ?>
					<input type="hidden" name="ta_word_counter_scan" value="1">
					<div class="lt-field">
						<label for="lt-word-locale"><?php esc_html_e( 'Language to scan', 'translateall-client' ); ?></label>
						<select id="lt-word-locale" name="locale">
							<option value="nl" <?php selected( $selected, 'nl' ); ?>><?php esc_html_e( 'Source words only', 'translateall-client' ); ?></option>
							<?php foreach ( array_diff_key( $languages, array( 'nl' => true ) ) as $locale => $name ) : ?>
								<option value="<?php echo esc_attr( $locale ); ?>" <?php selected( $selected, $locale ); ?>><?php echo esc_html( $name ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<button type="submit" class="lt-button lt-primary"><?php esc_html_e( 'Scan my website', 'translateall-client' ); ?></button>
				</form>
				<p role="status" id="lt-word-status"><?php echo $rows ? ( $complete ? esc_html__( 'Scan complete.', 'translateall-client' ) : esc_html__( 'Partial scan. Enable JavaScript for full results.', 'translateall-client' ) ) : ''; ?></p>
				<div class="lt-word-results"<?php echo $rows ? '' : ' hidden'; ?>>
					<table class="widefat striped">
						<thead><tr><th scope="col"><?php esc_html_e( 'Content', 'translateall-client' ); ?></th><th scope="col"><?php esc_html_e( 'Items', 'translateall-client' ); ?></th><th scope="col"><?php esc_html_e( 'Source words', 'translateall-client' ); ?></th><th scope="col" data-missing<?php echo $rows && $selected === 'nl' ? ' hidden' : ''; ?>><?php esc_html_e( 'Still to translate', 'translateall-client' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $rows as $label => $group ) : ?>
								<tr><th scope="row"><?php echo esc_html( $label ); ?></th>
								<td><?php echo esc_html( number_format_i18n( $group['resources'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $group['words'] ) ); ?></td>
								<?php if ( $selected !== 'nl' ) : ?><td><?php echo esc_html( number_format_i18n( $group['missing'] ) ); ?></td><?php endif; ?></tr>
							<?php endforeach; ?>
						</tbody><tfoot>
							<?php if ( $rows ) : ?>
								<tr><th scope="row"><?php echo $complete ? esc_html__( 'Total', 'translateall-client' ) : esc_html__( 'Subtotal', 'translateall-client' ); ?></th>
								<td><?php echo esc_html( number_format_i18n( array_sum( array_column( $rows, 'resources' ) ) ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( array_sum( array_column( $rows, 'words' ) ) ) ); ?></td>
								<?php if ( $selected !== 'nl' ) : ?><td><?php echo esc_html( number_format_i18n( array_sum( array_column( $rows, 'missing' ) ) ) ); ?></td><?php endif; ?></tr>
							<?php endif; ?>
						</tfoot>
					</table>
				</div>
			</section>
			<?php do_action( 'ledtranslate_after_word_counter' ); ?>
		</div>
		<?php ledtranslate_admin_footer(); ?>
	</div>
	<?php
}

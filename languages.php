<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_base_languages() {
	$primary = get_option( 'WPLANG' ) ?: 'en_US';
	$catalog = ledtranslate_language_catalog();
	$record = $catalog[ $primary ] ?? array();
	$languages = array(
		'nl' => array( 'name' => $record['name'] ?? $primary, 'locale' => $primary, 'tag' => str_replace( '_', '-', $primary ) ),
		'fr' => array( 'name' => 'Français', 'locale' => 'fr_FR', 'tag' => 'fr-FR' ),
		'de' => array( 'name' => 'Deutsch', 'locale' => 'de_DE', 'tag' => 'de-DE' ),
		'en' => array( 'name' => 'English', 'locale' => 'en_US', 'tag' => 'en-US' ),
		'nl-nl' => array( 'name' => 'Nederlands', 'locale' => 'nl_NL', 'tag' => 'nl-NL' ),
	);
	if ( str_starts_with( $primary, 'nl_' ) ) {
		unset( $languages['nl-nl'] );
	}
	return $languages;
}

function ledtranslate_registered_languages() {
	return ledtranslate_base_languages() + (array) get_option( 'ledtranslate_extra_languages', array() );
}

function ledtranslate_available_languages() {
	$all = ledtranslate_registered_languages();
	return array_filter( $all, static fn( $entry, $code ) => $code === 'nl' || $entry['locale'] !== $all['nl']['locale'], ARRAY_FILTER_USE_BOTH );
}

function ledtranslate_language_config() {
	$languages = ledtranslate_available_languages();
	$targets = array_diff_key( $languages, array( 'nl' => true ) );
	$target = get_option( 'ledtranslate_free_language', '' );
	$target = isset( $targets[ $target ] ) ? $target : array_key_first( $targets );
	$selected = array_intersect_key( $languages, array( 'nl' => true ) + ( $target ? array( $target => true ) : array() ) );
	return apply_filters( 'ledtranslate_active_languages', $selected, $languages );
}

function ledtranslate_languages() {
	return array_map( static fn( $entry ) => $entry['name'], ledtranslate_language_config() );
}

function ledtranslate_public_language_config( $page, $current = 'nl' ) {
	return apply_filters( 'ledtranslate_visible_languages', ledtranslate_language_config(), $page, $current );
}

function ledtranslate_language_catalog() {
	static $catalog;
	return $catalog ??= (array) json_decode( file_get_contents( __DIR__ . '/language-catalog.json' ), true );
}

function ledtranslate_language_slug( $slug ) {
	return is_string( $slug ) && preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D', $slug ) && strlen( $slug ) <= 12 ? $slug : '';
}

function ledtranslate_language_address_available( $code, $languages ) {
	return ledtranslate_language_slug( $code ) && ! isset( $languages[ $code ] ) &&
		! in_array( explode( '-', $code )[0], array( 'wp', 'api', 'app', 'feed', 'rss', 'rss2', 'rpc', 'amp' ), true ) &&
		! get_page_by_path( $code, OBJECT, array( 'page', 'post', 'product' ) ) &&
		! url_to_postid( home_url( '/' . $code . '/' ) );
}

function ledtranslate_choose_free_language( $locale ) {
	$languages = ledtranslate_available_languages();
	if ( $locale !== '' && $locale !== $languages['nl']['locale'] ) {
		$existing = array_search( $locale, array_map( static fn( $entry ) => $entry['locale'], $languages ), true );
		if ( $existing !== false ) {
			return $existing;
		}
		$record = ledtranslate_language_catalog()[ $locale ] ?? null;
		if ( ! $record && $locale !== 'nl' && isset( $languages[ $locale ] ) ) {
			return $locale;
		}
		if ( $record ) {
			$variant = strtolower( str_replace( '_', '-', $locale ) );
			$short_variant = preg_replace( '/-informal$/D', '-inf', $variant );
			$fallback = $record['code'] . '-' . substr( hash( 'sha256', $locale ), 0, 8 );
			$registered = ledtranslate_registered_languages();
			foreach ( array_unique( array( $record['code'], $short_variant, $fallback ) ) as $code ) {
				if ( ledtranslate_language_address_available( $code, $registered ) ) {
					return ledtranslate_register_language( $locale, $code );
				}
			}
			return new WP_Error( 'ledtranslate_language_conflict', __( 'No available language slug was found.', 'translateall-client' ) );
		}
	}
	return new WP_Error( 'ledtranslate_invalid_locale', __( 'Choose a target language from the list.', 'translateall-client' ) );
}

function ledtranslate_path_language( $path ) {
	if ( ! is_string( $path ) || ! preg_match( '~^/([a-z0-9-]+)(?=/|$)~D', $path, $parts ) ) {
		return '';
	}
	return ledtranslate_target( $parts[1] );
}

function ledtranslate_language_tag( $code ) {
	return ledtranslate_language_config()[ $code ]['tag'] ?? '';
}

function ledtranslate_language_rtl( $code ) {
	$lang = explode( '-', ledtranslate_language_tag( $code ) )[0];
	if ( preg_match( '/-(?:arab|hebr|thaa|nkoo|adlm)(?:-|$)/i', ledtranslate_language_tag( $code ) ) ) {
		return true;
	}
	return ! preg_match( '/-latn(?:-|$)/i', ledtranslate_language_tag( $code ) ) && in_array( $lang, array( 'ar', 'fa', 'he', 'ur', 'ps', 'sd', 'ug', 'yi', 'dv', 'ckb' ), true );
}

function ledtranslate_register_language( $locale, $code = '', $name = '' ) {
	$catalog = ledtranslate_language_catalog();
	$all = ledtranslate_registered_languages();
	$record = $catalog[ $locale ] ?? array();
	if ( ! preg_match( '/^[a-z]{2,3}(?:_[A-Za-z0-9]{2,12}){0,4}$/D', $locale ) ||
		( ! $record && $name === '' ) || in_array( $locale, array_column( $all, 'locale' ), true ) ) {
		return new WP_Error( 'ledtranslate_invalid_locale', __( 'Choose a new WordPress language or enter a code and name for a custom language.', 'translateall-client' ) );
	}
	$primary = $record['code'] ?? strtolower( explode( '_', $locale )[0] );
	$variant = strtolower( str_replace( '_', '-', $locale ) );
	$code = $code ?: ( isset( $all[ $primary ] ) ? $variant : $primary );
	$tag = preg_replace( '/-(formal|informal|in-formal)$/D', '', $variant );
	if ( ! ledtranslate_language_address_available( $code, $all ) || ( ! $record && ! ledtranslate_language_slug( $tag ) ) ) {
		return new WP_Error( 'ledtranslate_language_conflict', __( 'Choose an available language slug of up to 12 characters, such as it or pt-br.', 'translateall-client' ) );
	}
	$name = ledtranslate_plain( $name ?: ( $record['name'] ?? '' ) );
	if ( $name === '' || strlen( $name ) > 120 ) {
		return new WP_Error( 'ledtranslate_language_name', __( 'Give the language a name of up to 120 bytes.', 'translateall-client' ) );
	}
	$extras = (array) get_option( 'ledtranslate_extra_languages', array() );
	$extras[ $code ] = array( 'name' => $name, 'locale' => $locale, 'tag' => $tag );
	update_option( 'ledtranslate_extra_languages', $extras, false );
	return $code;
}

add_action( 'admin_menu', static function () {
	add_submenu_page( 'ledshop-vertalen', __( 'Languages', 'translateall-client' ), __( 'Languages', 'translateall-client' ), 'manage_options', 'ledshop-vertalen-talen', 'ledtranslate_languages_page' );
}, 21 );

add_action( 'admin_post_ledtranslate_languages', static function () {
	if ( ledtranslate_request_method() !== 'POST' ) {
		wp_die( esc_html__( 'Use the settings form to save changes.', 'translateall-client' ), '', array( 'response' => 405 ) );
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to change these settings.', 'translateall-client' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'ledtranslate_languages' );
	$mode = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
	$input = static fn( $name ) => isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
	$status = 'saved';
	if ( $mode === 'add' ) {
		$locale = apply_filters( 'ledtranslate_registration_locale', $input( 'locale' ), $input( 'catalog' ) );
		$result = ledtranslate_register_language( $locale, strtolower( $input( 'code' ) ), $input( 'name' ) );
		if ( is_wp_error( $result ) ) {
			$status = $result->get_error_code();
		} elseif ( apply_filters( 'ledtranslate_select_registered_target', true ) ) {
			update_option( 'ledtranslate_free_language', $result, false );
		}
	} elseif ( $mode === 'free_language' ) {
		if ( ! apply_filters( 'ledtranslate_target_picker_enabled', true ) ) {
			$status = 'invalid_mode';
		} else {
			$result = ledtranslate_choose_free_language( $input( 'free_language' ) );
			if ( is_wp_error( $result ) ) {
				$status = $result->get_error_code();
			} else {
				update_option( 'ledtranslate_free_language', $result, false );
				$status = 'free_language_saved';
			}
		}
	} elseif ( $mode === 'remove' ) {
		$extras = (array) get_option( 'ledtranslate_extra_languages', array() );
		unset( $extras[ strtolower( $input( 'code' ) ) ] );
		update_option( 'ledtranslate_extra_languages', $extras, false );
		$status = 'hidden';
	} elseif ( $mode === 'preferences' ) {
		update_option( 'ledtranslate_browser_preference', array(
			'suggest' => $input( 'suggest' ) === '1',
			'remember' => $input( 'remember' ) === '1',
			'days' => max( 7, min( 365, absint( $input( 'days' ) ) ) ),
		), false );
		$status = 'preferences_saved';
	} else {
		$status = apply_filters( 'ledtranslate_language_action_result', 'invalid_mode', $mode );
	}
	wp_safe_redirect( add_query_arg( array( 'page' => 'ledshop-vertalen-talen', 'status' => $status ), admin_url( 'admin.php' ) ) );
	exit;
} );

function ledtranslate_languages_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$show_target_picker = apply_filters( 'ledtranslate_target_picker_enabled', true );
	$config = ledtranslate_language_config();
	$base = ledtranslate_base_languages();
	$show_actions = (bool) array_diff_key( $config, $base );
	$available = ledtranslate_available_languages();
	$catalog = ledtranslate_language_catalog();
	$active_target_locale = '';
	$free_choices = $catalog;
	foreach ( $available as $code => $entry ) {
		if ( $code === 'nl' ) {
			unset( $free_choices[ $entry['locale'] ] );
		} else {
			$free_choices[ $entry['locale'] ] ??= array( 'name' => $entry['name'], 'english' => $entry['name'] );
			if ( $show_target_picker && isset( $config[ $code ] ) ) {
				$active_target_locale = $entry['locale'];
			}
		}
	}
	uasort( $free_choices, static fn( $a, $b ) => strcasecmp( $a['english'], $b['english'] ) );
	$preferences = ledtranslate_preference_settings();
	$status = sanitize_key( ledtranslate_query_text( 'status' ) );
	$notices = array(
		'invalid_mode' => __( 'This language setting is unavailable. Refresh the page and try again.', 'translateall-client' ),
		'saved' => __( 'The language was added to the switcher and visual editor.', 'translateall-client' ),
		'free_language_saved' => __( 'Your free target language was saved.', 'translateall-client' ),
		'hidden' => __( 'The language is hidden. Saved translations are retained.', 'translateall-client' ),
		'preferences_saved' => __( 'Browser language settings saved.', 'translateall-client' ),
		'ledtranslate_invalid_locale' => __( 'Choose a target language from the list or enter a valid WordPress locale and name.', 'translateall-client' ),
		'ledtranslate_language_conflict' => __( 'The language slug is taken or invalid. Choose an available code of up to 12 characters.', 'translateall-client' ),
		'ledtranslate_language_name' => __( 'Enter a short name for the language.', 'translateall-client' ),
	);
	$notices = apply_filters( 'ledtranslate_language_notices', $notices );
	$success = apply_filters( 'ledtranslate_language_success_statuses', array( 'saved', 'free_language_saved', 'hidden', 'preferences_saved' ) );
	$option_label = static function ( $entry, $locale ) {
		$name = $entry['english'] === $entry['name'] ? $entry['name'] : $entry['english'] . ' · ' . $entry['name'];
		return $name . ' (' . $locale . ')';
	};
	?>
	<div class="wrap lt-admin">
		<?php ledtranslate_admin_header( __( 'Languages', 'translateall-client' ), __( 'Manage your site languages, language URLs and browser language suggestions.', 'translateall-client' ), 'ledshop-vertalen-talen' ); ?>
		<?php if ( isset( $notices[ $status ] ) ) : ?>
			<div class="notice notice-<?php echo in_array( $status, $success, true ) ? 'success' : 'warning'; ?>"><p><?php echo esc_html( $notices[ $status ] ); ?></p></div>
		<?php endif; ?>
		<div class="lt-stack lt-form-area">
			<?php if ( $show_target_picker ) : ?>
				<section class="lt-card lt-stack" aria-labelledby="lt-free-title">
					<div>
						<h2 id="lt-free-title"><?php esc_html_e( 'Choose your free target language', 'translateall-client' ); ?></h2>
						<p><?php esc_html_e( 'Translate manually into one additional language. You can choose from every language in the list.', 'translateall-client' ); ?></p>
					</div>
					<form class="lt-stack" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<?php wp_nonce_field( 'ledtranslate_languages' ); ?>
						<input type="hidden" name="action" value="ledtranslate_languages">
						<input type="hidden" name="mode" value="free_language">
						<div class="lt-field">
							<label for="lt-free-language"><?php esc_html_e( 'Target language', 'translateall-client' ); ?></label>
							<select id="lt-free-language" name="free_language" required aria-describedby="lt-free-help">
								<?php foreach ( $free_choices as $locale => $entry ) : ?>
									<option value="<?php echo esc_attr( $locale ); ?>" <?php selected( $active_target_locale, $locale ); ?>><?php echo esc_html( $option_label( $entry, $locale ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<p id="lt-free-help" class="description"><?php esc_html_e( 'Changing the target language retains previously saved translations.', 'translateall-client' ); ?></p>
						</div>
						<div class="lt-form-actions">
							<button class="lt-button lt-primary" type="submit"><?php esc_html_e( 'Save target language', 'translateall-client' ); ?></button>
							<a class="lt-button" href="<?php echo esc_url( admin_url( 'admin.php?page=ledshop-vertalen' ) ); ?>"><?php esc_html_e( 'Open visual editor', 'translateall-client' ); ?></a>
						</div>
					</form>
				</section>
			<?php endif; ?>
			<section class="lt-card lt-stack" aria-labelledby="lt-languages-title">
				<h2 id="lt-languages-title"><?php esc_html_e( 'Active site languages', 'translateall-client' ); ?></h2>
				<div class="lt-table-scroll" role="region" aria-labelledby="lt-languages-title" tabindex="0">
					<table class="widefat striped">
						<thead><tr><th scope="col"><?php esc_html_e( 'Language', 'translateall-client' ); ?></th><th scope="col"><?php esc_html_e( 'Language URL', 'translateall-client' ); ?></th><th scope="col"><?php esc_html_e( 'WordPress locale', 'translateall-client' ); ?></th><?php if ( $show_actions ) : ?><th scope="col"><?php esc_html_e( 'Action', 'translateall-client' ); ?></th><?php endif; ?></tr></thead>
						<tbody>
						<?php foreach ( $config as $code => $entry ) : ?>
							<tr>
								<td><?php echo esc_html( $entry['name'] . ( $code === 'nl' ? ' · hoofdtaal' : '' ) ); ?></td>
								<td><?php echo esc_html( $code === 'nl' ? '/' : '/' . $code . '/' ); ?></td>
								<td><?php echo esc_html( $entry['locale'] ); ?></td>
								<?php if ( $show_actions ) : ?>
									<td>
										<?php if ( ! isset( $base[ $code ] ) ) : ?>
											<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
												<?php wp_nonce_field( 'ledtranslate_languages' ); ?>
												<input type="hidden" name="action" value="ledtranslate_languages">
												<input type="hidden" name="mode" value="remove">
												<input type="hidden" name="code" value="<?php echo esc_attr( $code ); ?>">
												<button class="lt-button lt-button-compact" type="submit"><?php esc_html_e( 'Hide', 'translateall-client' ); ?></button>
											</form>
										<?php else : ?><?php esc_html_e( 'Default language', 'translateall-client' ); ?><?php endif; ?>
									</td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>

			<section class="lt-card lt-stack" aria-labelledby="lt-add-title">
				<div>
					<h2 id="lt-add-title"><?php esc_html_e( 'Add language', 'translateall-client' ); ?></h2>
					<?php if ( $show_target_picker ) : ?><p><?php esc_html_e( 'Add a custom language if it is missing from the list. It becomes your active target language.', 'translateall-client' ); ?></p><?php endif; ?>
				</div>
				<form class="lt-stack" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<?php wp_nonce_field( 'ledtranslate_languages' ); ?>
					<input type="hidden" name="action" value="ledtranslate_languages">
					<input type="hidden" name="mode" value="add">
					<?php do_action( 'ledtranslate_language_registration_fields', $free_choices, $available, $option_label ); ?>
					<div class="lt-form-columns">
						<div class="lt-field">
							<label for="lt-custom-locale"><?php esc_html_e( 'Custom WordPress locale', 'translateall-client' ); ?></label>
							<input id="lt-custom-locale" name="locale" maxlength="60" placeholder="Bijvoorbeeld ast" <?php if ( $show_target_picker ) : ?>required<?php endif; ?>>
						</div>
						<div class="lt-field">
							<label for="lt-custom-name"><?php esc_html_e( 'Name in the language switcher', 'translateall-client' ); ?></label>
							<input id="lt-custom-name" name="name" maxlength="120" placeholder="Standaard de naam uit de lijst">
						</div>
						<div class="lt-field">
							<label for="lt-custom-code"><?php esc_html_e( 'Language URL', 'translateall-client' ); ?></label>
							<input id="lt-custom-code" name="code" maxlength="12" placeholder="Automatisch">
						</div>
					</div>
					<div class="lt-form-actions"><button class="lt-button" type="submit"><?php esc_html_e( 'Add language', 'translateall-client' ); ?></button></div>
				</form>
				<?php do_action( 'ledtranslate_after_language_registration', $free_choices, $available ); ?>
				<p><?php esc_html_e( 'WordPress and WooCommerce built-in text uses the available language pack. Translate your own store text in the visual editor.', 'translateall-client' ); ?></p>
			</section>

			<section class="lt-card lt-stack" aria-labelledby="lt-browser-title">
				<h2 id="lt-browser-title"><?php esc_html_e( 'Browser language and preference', 'translateall-client' ); ?></h2>
				<form class="lt-stack" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<?php wp_nonce_field( 'ledtranslate_languages' ); ?>
					<input type="hidden" name="action" value="ledtranslate_languages">
					<input type="hidden" name="mode" value="preferences">
					<label class="lt-check"><input type="checkbox" name="suggest" value="1" <?php checked( $preferences['suggest'] ); ?>> <?php esc_html_e( 'Suggest a language on the first visit based on the browser language', 'translateall-client' ); ?></label>
					<label class="lt-check"><input type="checkbox" name="remember" value="1" <?php checked( $preferences['remember'] ); ?>> <?php esc_html_e( 'Remember the selected language for later visits, cart and checkout', 'translateall-client' ); ?></label>
					<div class="lt-field lt-field-limited">
						<label for="lt-preference-days"><?php esc_html_e( 'Remember selected language for (days)', 'translateall-client' ); ?></label>
						<input id="lt-preference-days" name="days" type="number" min="7" max="365" required value="<?php echo esc_attr( $preferences['days'] ); ?>">
					</div>
					<p class="description"><?php esc_html_e( 'Visitors choose their language. A language URL opened directly takes precedence over the remembered preference.', 'translateall-client' ); ?></p>
					<div class="lt-form-actions"><button class="lt-button" type="submit"><?php esc_html_e( 'Save language preference', 'translateall-client' ); ?></button></div>
				</form>
			</section>
		</div>
		<?php ledtranslate_admin_footer(); ?>
	</div>
	<?php
}

add_action( 'wp_enqueue_scripts', static function () {
	if ( count( ledtranslate_languages() ) <= 4 ) { return; }
	wp_register_style( 'ledtranslate-switcher', false, array(), LEDTRANSLATE_VERSION );
	wp_enqueue_style( 'ledtranslate-switcher' );
	wp_add_inline_style( 'ledtranslate-switcher', '.lt-language-select{position:relative}.lt-language-select summary{cursor:pointer}.lt-language-select .lt-language-options{position:absolute;z-index:1001;inset-inline-end:0;min-width:10rem;max-height:55vh;overflow:auto;background:#fff;color:#202020;border:1px solid #e3ded6;border-radius:8px;box-shadow:0 8px 20px #0002;padding:.35rem}.lt-language-options a{display:block;padding:.45rem .65rem;white-space:nowrap}.lt-language-options a[aria-current=page]{font-weight:700}' );
} );

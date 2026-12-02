<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_switcher_choices() {
	$layouts = array( 'dropdown' => __( 'Dropdown', 'translateall-client' ), 'inline' => __( 'Side by side', 'translateall-client' ), 'alternate' => __( 'One toggle button for two languages', 'translateall-client' ), 'popup' => 'Popup' );
	$labels = array( 'name' => __( 'Language name', 'translateall-client' ), 'code' => __( 'Short language code', 'translateall-client' ), 'both' => __( 'Language name and code', 'translateall-client' ), 'flag' => __( 'Flag only', 'translateall-client' ) );
	return array(
		'layout'        => $layouts,
		'mobile_layout' => array( 'same' => __( 'Same as desktop', 'translateall-client' ) ) + $layouts,
		'labels'        => $labels,
		'trigger_labels' => array( 'same' => __( 'Same as the language label', 'translateall-client' ) ) + $labels,
		'theme'         => array( 'light' => __( 'Light', 'translateall-client' ), 'dark' => __( 'Dark', 'translateall-client' ), 'outline' => __( 'Outline', 'translateall-client' ), 'custom' => __( 'Custom colours', 'translateall-client' ) ),
		'floating'      => array( 'off' => __( 'Off', 'translateall-client' ), 'bottom-left' => __( 'Bottom left', 'translateall-client' ), 'bottom-right' => __( 'Bottom right', 'translateall-client' ), 'top-left' => __( 'Top left', 'translateall-client' ), 'top-right' => __( 'Top right', 'translateall-client' ) ),
	);
}

function ledtranslate_switcher_settings( $input = null ) {
	$input ??= (array) get_option( 'ledtranslate_switcher_settings', array() );
	$settings = array();
	foreach ( ledtranslate_switcher_choices() as $key => $choices ) {
		$value = $input[ $key ] ?? '';
		$settings[ $key ] = is_string( $value ) && isset( $choices[ $value ] ) ? $value : array_key_first( $choices );
	}
	foreach ( array( 'surface' => '#ffffff', 'ink' => '#20243a', 'accent' => '#5740c9' ) as $key => $color ) {
		$value = $input[ $key ] ?? '';
		$settings[ $key ] = ( is_string( $value ) ? sanitize_hex_color( $value ) : '' ) ?: $color;
	}
	$settings['flags'] = in_array( $input['flags'] ?? false, array( true, '1' ), true );
	$settings['button_text'] = ledtranslate_switcher_button_text( $input['button_text'] ?? '' );
	$menu = $input['menu'] ?? '';
	$settings['menu'] = is_string( $menu ) && isset( get_registered_nav_menus()[ $menu ] ) ? $menu : '';
	return $settings;
}

function ledtranslate_switcher_button_text( $value ) {
	return is_string( $value ) ? wp_html_excerpt( sanitize_text_field( $value ), 32 ) : '';
}

function ledtranslate_switcher_request() {
	$request = ledtranslate_request_uri();
	$parts = is_string( $request ) && str_starts_with( $request, '/' ) && ! str_starts_with( $request, '//' )
		? wp_parse_url( $request ) : false;
	$path = $parts['path'] ?? '/';
	$home = untrailingslashit( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' );
	if ( $home !== '' && ( $path === $home || str_starts_with( $path, $home . '/' ) ) ) {
		$path = substr( $path, strlen( $home ) ) ?: '/';
	}
	$base = ledtranslate_page_path( $path );
	if ( ! $base ) {
		return '/';
	}
	$url = user_trailingslashit( $base ) ?: '/';
	if ( ! empty( $parts['query'] ) && strlen( $parts['query'] ) <= 2000 ) {
		wp_parse_str( $parts['query'], $query );
		$keep = array_filter( $query, static function ( $value, $key ) {
			return is_string( $value ) && strlen( $value ) <= 400 &&
				preg_match( '/^(?:s|p|page_id|post_type|product|paged|orderby|min_price|max_price|rating_filter|(?:filter|query_type|utm)_[a-z0-9_-]+)$/D', (string) $key );
		}, ARRAY_FILTER_USE_BOTH );
		if ( $keep ) {
			$url .= '?' . http_build_query( $keep, '', '&', PHP_QUERY_RFC3986 );
		}
	}
	return $url;
}

function ledtranslate_switcher_flag( $locale ) {
	if ( ! preg_match( '/(?:^|_)([A-Z]{2})(?=_|$)/', $locale, $match ) ) {
		return '';
	}
	$first = ord( $match[1][0] ) + 127397;
	$second = ord( $match[1][1] ) + 127397;
	return html_entity_decode( '&#' . $first . ';&#' . $second . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

function ledtranslate_switcher_label( $entry, $style, $show_flags ) {
	$flag = $show_flags || 'flag' === $style ? ledtranslate_switcher_flag( $entry['locale'] ) : '';
	$content = $flag ? '<span class="lt-switcher__flag" aria-hidden="true">' . esc_html( $flag ) . '</span>' : '';
	if ( 'flag' === $style ) {
		if ( $flag ) {
			return $content;
		}
		$style = 'code';
	}
	if ( 'code' !== $style ) {
		$content .= '<span class="lt-switcher__name" dir="auto">' . esc_html( $entry['name'] ) . '</span>';
	}
	if ( 'name' !== $style ) {
		$content .= '<span class="lt-switcher__code" aria-hidden="true" dir="ltr">' . esc_html( $entry['short'] ) . '</span>';
	}
	return $content;
}

function ledtranslate_switcher_render( $settings, $placement = 'embedded', $preview = false ) {
	$current = $preview ? 'nl' : ( ledtranslate_current_language() ?: 'nl' );
	$page = $preview ? '' : ledtranslate_page_path( ledtranslate_request_uri() );
	$languages = $preview ? ledtranslate_language_config() : ledtranslate_public_language_config( $page, $current );
	$commerce_account = function_exists( 'is_account_page' ) && is_account_page() && ledtranslate_query_commerce_locale();
	if ( count( $languages ) < 2 || ( ! $preview && ( is_feed() ||
		( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() && ! $commerce_account ) ) ) ) {
		return '';
	}
	$current = isset( $languages[ $current ] ) ? $current : array_key_first( $languages );
	$primary = static fn( $entry ) => strtolower( explode( '-', $entry['tag'] )[0] );
	$frequencies = array_count_values( array_map( $primary, $languages ) );
	$url = $preview ? '/' : ledtranslate_switcher_request();
	$links = array();
	foreach ( $languages as $code => &$entry ) {
		$short = $primary( $entry );
		$entry['short'] = strtoupper( $frequencies[ $short ] > 1 ? $entry['tag'] : $short );
		$label = ledtranslate_switcher_label( $entry, $settings['labels'], $settings['flags'] );
		$language = ' lang="' . esc_attr( $entry['tag'] ) . '"';
		if ( $preview ) {
			$links[ $code ] = '<span class="lt-switcher__option"' . $language .
				( $code === $current ? ' aria-current="true"' : '' ) . '>' . $label . '</span>';
			continue;
		}
		$link = ledtranslate_language_url( $url, $code );
		if ( ! wp_parse_url( $link, PHP_URL_HOST ) ) {
			$link = home_url( $link );
		}
		$links[ $code ] = '<a class="lt-switcher__option" href="' . esc_url( $link ) . '"' . $language .
			' hreflang="' . esc_attr( $entry['tag'] ) . '" aria-label="' . esc_attr( $entry['name'] ) .
			'" data-ledtranslate-language-link data-ledtranslate-choice="' . esc_attr( $code ) . '"' .
			( $code === $current ? ' aria-current="page"' : '' ) . '>' . $label . '</a>';
	}
	unset( $entry );

	$variants = static function ( $layout ) use ( $links, $current, $languages, $settings ) {
		if ( 'alternate' === $layout && count( $links ) === 2 ) {
			$other = array_key_first( array_diff_key( $links, array( $current => true ) ) );
			return $links[ $other ];
		}
		$list = '<ul class="lt-switcher__list" role="list"><li>' . implode( '</li><li>', $links ) . '</li></ul>';
		if ( 'inline' === $layout ) {
			return $list;
		}
		$selected = $languages[ $current ];
		$trigger_style = 'same' === $settings['trigger_labels'] ? $settings['labels'] : $settings['trigger_labels'];
		$selection = $settings['button_text'] === ''
			? ledtranslate_switcher_label( $selected, $trigger_style, $settings['flags'] )
			: '<span class="lt-switcher__caption" dir="auto">' . esc_html( $settings['button_text'] ) . '</span>';
		$popup = 'popup' === $layout ? ' data-ledtranslate-popup data-title="' . esc_attr__( 'Choose your language', 'translateall-client' ) .
			'" data-close-label="' . esc_attr__( 'Close language selection', 'translateall-client' ) . '"' : '';
		$accessible_label = $settings['button_text'] !== '' ? $settings['button_text'] . '. ' : '';
		$current_language_label = sprintf(
			/* translators: %s: Name of the current language. */
			__( 'Choose language. Current language: %s', 'translateall-client' ),
			$selected['name']
		);
		return '<details class="lt-switcher__dropdown"' . $popup . '><summary class="lt-switcher__trigger" aria-label="' .
			esc_attr( $accessible_label ) .
			esc_attr( $current_language_label ) .
			'"><span class="lt-switcher__selection"' . ( $settings['button_text'] === '' ? ' lang="' . esc_attr( $selected['tag'] ) . '"' : '' ) . '>' .
			$selection .
			'</span></summary>' . $list . '</details>';
	};
	$layout = $settings['layout'];
	$mobile = $settings['mobile_layout'];
	$content = $variants( $layout );
	if ( 'same' !== $mobile && $mobile !== $layout ) {
		$content = '<div class="lt-switcher__wide">' . $content . '</div><div class="lt-switcher__narrow">' . $variants( $mobile ) . '</div>';
	}
	$classes = 'lt-switcher lt-switcher--' . $settings['theme'] . ' lt-switcher--' . $placement;
	if ( 'floating' === $placement ) {
		$classes .= ' lt-switcher--' . $settings['floating'];
	}
	$colors = '';
	if ( 'custom' === $settings['theme'] ) {
		$colors = ' style="' . esc_attr( '--lt-sw-surface:' . $settings['surface'] . ';--lt-sw-ink:' . $settings['ink'] . ';--lt-sw-accent:' . $settings['accent'] ) . '"';
	}
	wp_enqueue_style( 'ledtranslate-language-switcher' );
	return '<nav class="' . esc_attr( $classes ) . '" aria-label="' . esc_attr__( 'Language selection', 'translateall-client' ) .
		'" data-ledtranslate-switcher translate="no"' . $colors . '>' . $content . '</nav>';
}

function ledtranslate_switcher_allowed_html() {
	return array(
		'nav'     => array( 'class' => true, 'aria-label' => true, 'data-ledtranslate-switcher' => true, 'translate' => true, 'style' => true ),
		'details' => array( 'class' => true, 'data-ledtranslate-popup' => true, 'data-title' => true, 'data-close-label' => true ),
		'summary' => array( 'class' => true, 'aria-label' => true ),
		'div'     => array( 'class' => true ),
		'ul'      => array( 'class' => true, 'role' => true ),
		'li'      => array(),
		'a'       => array( 'class' => true, 'href' => true, 'lang' => true, 'hreflang' => true, 'aria-label' => true, 'aria-current' => true, 'data-ledtranslate-language-link' => true, 'data-ledtranslate-choice' => true ),
		'span'    => array( 'class' => true, 'dir' => true, 'lang' => true, 'aria-current' => true, 'aria-hidden' => true ),
	);
}

function ledtranslate_switcher_embedded( $attributes = array() ) {
	$settings = ledtranslate_switcher_settings();
	$choices = ledtranslate_switcher_choices();
	foreach ( array(
		'layout' => 'layout', 'mobileLayout' => 'mobile_layout', 'mobile_layout' => 'mobile_layout',
		'labels' => 'labels', 'triggerLabels' => 'trigger_labels', 'trigger_labels' => 'trigger_labels', 'theme' => 'theme',
	) as $attribute => $key ) {
		$value = $attributes[ $attribute ] ?? '';
		if ( is_string( $value ) && isset( $choices[ $key ][ $value ] ) ) {
			$settings[ $key ] = $value;
		}
	}
	$flags = $attributes['flags'] ?? '';
	if ( is_string( $flags ) && in_array( $flags, array( 'yes', 'no', 'true', 'false', '1', '0' ), true ) ) {
		$settings['flags'] = in_array( $flags, array( 'yes', 'true', '1' ), true );
	}
	foreach ( array( 'buttonText', 'button_text' ) as $attribute ) {
		if ( isset( $attributes[ $attribute ] ) && is_string( $attributes[ $attribute ] ) && $attributes[ $attribute ] !== '' ) {
			$settings['button_text'] = ledtranslate_switcher_button_text( $attributes[ $attribute ] );
		}
	}
	return ledtranslate_switcher_render( $settings );
}

function ledtranslate_switcher_block( $attributes ) {
	$markup = ledtranslate_switcher_embedded( $attributes );
	return $markup ? '<div ' . get_block_wrapper_attributes() . '>' . $markup . '</div>' : '';
}

add_action( 'init', static function () {
	wp_register_style( 'ledtranslate-language-switcher', plugins_url( 'assets/language-switcher.css', __FILE__ ), array(), LEDTRANSLATE_VERSION );
	wp_register_script( 'ledtranslate-language-switcher', plugins_url( 'assets/language-switcher.js', __FILE__ ), array(), LEDTRANSLATE_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	register_block_type( __DIR__ . '/blocks/language-switcher', array( 'render_callback' => 'ledtranslate_switcher_block' ) );
	add_shortcode( 'translateall_language_switcher', static fn( $attributes ) => ledtranslate_switcher_embedded( (array) $attributes ) );
} );

add_action( 'wp_enqueue_scripts', static function () {
	// Menu and shortcode placements can render after the theme has printed its head.
	if ( ! is_feed() && count( ledtranslate_language_config() ) > 1 ) {
		wp_enqueue_style( 'ledtranslate-language-switcher' );
		wp_enqueue_script( 'ledtranslate-language-switcher' );
	}
} );

add_action( 'wp_footer', static function () {
	$settings = ledtranslate_switcher_settings();
	if ( 'off' === $settings['floating'] || is_embed() || is_preview() || ledtranslate_canvas_requested() ||
		( function_exists( 'is_checkout' ) && ( is_checkout() || is_account_page() ) ) ) {
		return;
	}
	echo wp_kses( ledtranslate_switcher_render( $settings, 'floating' ), ledtranslate_switcher_allowed_html() );
} );

add_filter( 'wp_nav_menu_items', static function ( $items, $args ) {
	$settings = ledtranslate_switcher_settings();
	if ( $settings['menu'] === '' || ( $args->theme_location ?? '' ) !== $settings['menu'] ) {
		return $items;
	}
	$switcher = ledtranslate_switcher_render( $settings, 'menu' );
	return $switcher ? $items . '<li class="menu-item menu-item-translateall-switcher">' . $switcher . '</li>' : $items;
}, 20, 2 );

add_action( 'admin_menu', static function () {
	add_submenu_page( 'ledshop-vertalen', __( 'TranslateAll language switcher', 'translateall-client' ), __( 'Language switcher', 'translateall-client' ), 'manage_options', 'ledshop-vertalen-taalkiezer', 'ledtranslate_switcher_admin_page' );
}, 22 );

add_action( 'admin_enqueue_scripts', static function () {
	if ( ledtranslate_query_text( 'page' ) === 'ledshop-vertalen-taalkiezer' ) {
		wp_enqueue_style( 'ledtranslate-language-switcher' );
		wp_enqueue_script( 'ledtranslate-language-switcher' );
	}
} );

add_action( 'admin_post_ledtranslate_switcher', static function () {
	if ( ledtranslate_request_method() !== 'POST' || ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to change these settings.', 'translateall-client' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'ledtranslate_switcher' );
	$input = isset( $_POST['switcher'] ) && is_array( $_POST['switcher'] ) ? map_deep( wp_unslash( $_POST['switcher'] ), 'sanitize_text_field' ) : array();
	update_option( 'ledtranslate_switcher_settings', ledtranslate_switcher_settings( $input ), false );
	wp_safe_redirect( add_query_arg( array( 'page' => 'ledshop-vertalen-taalkiezer', 'updated' => '1' ), admin_url( 'admin.php' ) ), 303 );
	exit;
} );

function ledtranslate_switcher_select( $key, $label, $options, $current ) {
	?>
	<div class="lt-field">
		<label for="lt-switcher-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
		<select id="lt-switcher-<?php echo esc_attr( $key ); ?>" name="switcher[<?php echo esc_attr( $key ); ?>]">
			<?php foreach ( $options as $value => $name ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<?php
}

function ledtranslate_switcher_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = ledtranslate_switcher_settings();
	$choices = ledtranslate_switcher_choices();
	$menus = get_registered_nav_menus();
	?>
	<div class="wrap lt-admin">
		<?php ledtranslate_admin_header( __( 'Language switcher', 'translateall-client' ), __( 'Choose how and where visitors switch languages on your website.', 'translateall-client' ), 'ledshop-vertalen-taalkiezer' ); ?>
		<?php if ( ledtranslate_query_text( 'updated' ) === '1' ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Language switcher saved.', 'translateall-client' ); ?></p></div>
		<?php endif; ?>
		<div class="lt-stack lt-form-area">
			<section class="lt-card lt-stack" aria-labelledby="lt-switcher-preview-title">
				<h2 id="lt-switcher-preview-title"><?php esc_html_e( 'Preview', 'translateall-client' ); ?></h2>
				<p><?php esc_html_e( 'The preview uses your saved settings and active languages.', 'translateall-client' ); ?></p>
				<?php $preview = ledtranslate_switcher_render( $settings, 'embedded', true ); ?>
				<?php if ( $preview ) : ?>
					<?php echo wp_kses( $preview, ledtranslate_switcher_allowed_html() ); ?>
				<?php else : ?>
					<p><?php esc_html_e( 'Activate an additional language in Languages to see a preview.', 'translateall-client' ); ?></p>
				<?php endif; ?>
			</section>
			<form class="lt-stack" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'ledtranslate_switcher' ); ?>
				<input type="hidden" name="action" value="ledtranslate_switcher">
				<section class="lt-card lt-stack" aria-labelledby="lt-switcher-style-title">
					<h2 id="lt-switcher-style-title"><?php esc_html_e( 'Appearance', 'translateall-client' ); ?></h2>
					<div class="lt-form-columns">
						<?php
						ledtranslate_switcher_select( 'layout', 'Desktop', $choices['layout'], $settings['layout'] );
						ledtranslate_switcher_select( 'mobile_layout', __( 'Mobile', 'translateall-client' ), $choices['mobile_layout'], $settings['mobile_layout'] );
						ledtranslate_switcher_select( 'labels', __( 'Language label', 'translateall-client' ), $choices['labels'], $settings['labels'] );
						ledtranslate_switcher_select( 'trigger_labels', __( 'Button label', 'translateall-client' ), $choices['trigger_labels'], $settings['trigger_labels'] );
						ledtranslate_switcher_select( 'theme', __( 'Style', 'translateall-client' ), $choices['theme'], $settings['theme'] );
						?>
						<div class="lt-field">
							<label for="lt-switcher-button_text"><?php esc_html_e( 'Custom button text (optional)', 'translateall-client' ); ?></label>
							<input id="lt-switcher-button_text" type="text" name="switcher[button_text]" maxlength="32" value="<?php echo esc_attr( $settings['button_text'] ); ?>">
						</div>
					</div>
					<label class="lt-check"><input type="checkbox" name="switcher[flags]" value="1" <?php checked( $settings['flags'] ); ?>> <?php esc_html_e( 'Show flags for regional languages', 'translateall-client' ); ?></label>
					<details>
						<summary><?php esc_html_e( 'Custom style colours', 'translateall-client' ); ?></summary>
						<div class="lt-form-columns lt-switcher-admin-colors">
							<?php foreach ( array( 'surface' => __( 'Background', 'translateall-client' ), 'ink' => __( 'Text', 'translateall-client' ), 'accent' => 'Accent' ) as $key => $label ) : ?>
								<div class="lt-field">
									<label for="lt-switcher-color-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
									<input id="lt-switcher-color-<?php echo esc_attr( $key ); ?>" type="color" name="switcher[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>">
								</div>
							<?php endforeach; ?>
						</div>
					</details>
				</section>
				<section class="lt-card lt-stack" aria-labelledby="lt-switcher-placement-title">
					<h2 id="lt-switcher-placement-title"><?php esc_html_e( 'Placement', 'translateall-client' ); ?></h2>
					<div class="lt-form-columns">
						<?php
						ledtranslate_switcher_select( 'floating', __( 'Floating language switcher', 'translateall-client' ), $choices['floating'], $settings['floating'] );
						ledtranslate_switcher_select( 'menu', __( 'Classic menu location', 'translateall-client' ), array( '' => __( 'Off', 'translateall-client' ) ) + $menus, $settings['menu'] );
						?>
					</div>
					<p><?php esc_html_e( 'Add the', 'translateall-client' ); ?> <strong><?php esc_html_e( 'TranslateAll Language Switcher', 'translateall-client' ); ?></strong> <?php esc_html_e( 'block to a page or template, or use', 'translateall-client' ); ?> <code>[translateall_language_switcher]</code> <?php esc_html_e( 'in a shortcode block, widget or page builder.', 'translateall-client' ); ?></p>
					<p><code>[translateall_language_switcher layout="dropdown" mobile_layout="popup" labels="both" trigger_labels="code" flags="yes"]</code> <?php esc_html_e( 'uses a compact button with a flag and language code. The button opens a popup on mobile.', 'translateall-client' ); ?></p>
				</section>
				<div class="lt-form-actions"><button class="lt-button lt-primary" type="submit"><?php esc_html_e( 'Save language switcher', 'translateall-client' ); ?></button></div>
			</form>
		</div>
		<?php ledtranslate_admin_footer(); ?>
	</div>
	<?php
}

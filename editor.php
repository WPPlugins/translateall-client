<?php
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	$hook = add_menu_page( 'TranslateAll', 'TranslateAll', 'manage_options', 'ledshop-vertalen', 'ledtranslate_editor', plugins_url( 'assets/translateall-logo.png', __FILE__ ), 58 );
	add_filter( 'admin_body_class', static function ( $classes ) use ( $hook ) {
		return get_current_screen()?->id === $hook && ledtranslate_editor_fullscreen() ? $classes . ' lt-editor-fullscreen' : $classes;
	} );
	add_action( 'admin_enqueue_scripts', function ( $current ) use ( $hook ) {
		if ( $current !== $hook ) {
			return;
		}
		wp_dequeue_style( 'wp-view-transitions-admin' );
		wp_enqueue_style( 'ledtranslate-editor', plugins_url( 'assets/editor.css', __FILE__ ), array( 'ledtranslate-admin' ), LEDTRANSLATE_VERSION . '.' . filemtime( __DIR__ . '/assets/editor.css' ) );
		$dependencies = apply_filters( 'ledtranslate_editor_dependencies', array() );
		wp_enqueue_script( 'ledtranslate-editor', plugins_url( 'assets/editor.js', __FILE__ ), $dependencies, LEDTRANSLATE_VERSION, true );
		wp_localize_script( 'ledtranslate-editor', 'ledtranslateEditorMessages', array(
			'requestFailed' => __( 'WordPress could not process the request.', 'translateall-client' ),
			'unsaved' => __( 'You have an unsaved translation. Continue without saving?', 'translateall-client' ),
			'sourceNew' => __( 'New text in the primary language', 'translateall-client' ),
			'manual' => __( 'Manual translation', 'translateall-client' ),
			'saveChanges' => __( 'Save changes', 'translateall-client' ),
			'saveText' => __( 'Save text', 'translateall-client' ),
			'saveTranslation' => __( 'Save translation', 'translateall-client' ),
			'chooseSegment' => __( 'Choose a segment', 'translateall-client' ),
			'noSegments' => __( 'No segments found', 'translateall-client' ),
			'loadTranslations' => __( 'Loading translations…', 'translateall-client' ),
			'chooseText' => __( 'Click text in the preview or choose it from the list.', 'translateall-client' ),
			'choosePage' => __( 'Choose a public page, cart or checkout.', 'translateall-client' ),
			'siteUrl' => __( 'Enter a URL on this WordPress site.', 'translateall-client' ),
			'loadPage' => __( 'Loading page…', 'translateall-client' ),
			'saving' => __( 'Saving translation…', 'translateall-client' ),
			'textSaved' => __( 'Primary-language text saved.', 'translateall-client' ),
			'translationSaved' => __( 'Translation saved.', 'translateall-client' ),
		) );
		wp_localize_script( 'ledtranslate-editor', 'ledtranslateEditor', apply_filters( 'ledtranslate_editor_config', array(
			'home' => home_url( '/' ),
			'strings' => rest_url( 'ledtranslate/v1/strings' ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'canvasNonce' => wp_create_nonce( 'ledtranslate_canvas' ),
			'attributes' => ledtranslate_attributes(),
			'commercePaths' => ledtranslate_commerce_private_paths(),
			'accountPath' => function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'myaccount' ) > 0
				? ledtranslate_page_path( wp_parse_url( get_permalink( wc_get_page_id( 'myaccount' ) ), PHP_URL_PATH ) ) : '',
		) ) );
	} );
} );

function ledtranslate_editor_fullscreen() {
	return ledtranslate_query_text( 'lt_fullscreen' ) === '1';
}

function ledtranslate_editor_url( $path, $locale, $fullscreen ) {
	$args = array( 'page' => 'ledshop-vertalen', 'url' => $path );
	if ( $locale ) {
		$args['locale'] = $locale;
	}
	if ( $fullscreen ) {
		$args['lt_fullscreen'] = '1';
	}
	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

function ledtranslate_front_editor_url() {
	if ( is_admin() || ! current_user_can( 'manage_options' ) || '' !== ledtranslate_query_text( 'ledtranslate_canvas' ) || is_preview() || is_search() || is_404() ||
		( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) ||
		( function_exists( 'is_account_page' ) && is_account_page() ) ) {
		return '';
	}
	$path = ledtranslate_page_path( ledtranslate_request_uri() );
	return $path ? ledtranslate_editor_url( $path, ledtranslate_current_language(), true ) : '';
}

add_action( 'admin_bar_menu', function ( $bar ) {
	$url = ledtranslate_front_editor_url();
	if ( $url ) {
		$bar->add_node( array( 'id' => 'ledtranslate', 'title' => '<span class="ab-icon lt-toolbar-icon" aria-hidden="true"><img src="' . esc_url( plugins_url( 'assets/translateall-logo.png', __FILE__ ) ) . '" width="18" height="18" alt="" translate="no"></span><span class="ab-label">' . esc_html__( 'Translate page', 'translateall-client' ) . '</span>', 'href' => $url ) );
	}
}, 80 );

add_action( 'wp_enqueue_scripts', static function () {
	if ( is_admin_bar_showing() && ledtranslate_front_editor_url() ) {
		wp_add_inline_style( 'admin-bar', '
			#wpadminbar #wp-admin-bar-ledtranslate .lt-toolbar-icon img { display: block; width: 18px; height: 18px; margin: 0; }
			@media (max-width: 782px) {
				#wpadminbar li#wp-admin-bar-ledtranslate { display: block; }
				#wpadminbar #wp-admin-bar-ledtranslate > a { padding: 0 7px; }
				#wpadminbar #wp-admin-bar-ledtranslate .ab-icon { margin: 0; padding: 0; }
				#wpadminbar #wp-admin-bar-ledtranslate .lt-toolbar-icon { height: 46px; display: flex; align-items: center; }
				#wpadminbar #wp-admin-bar-ledtranslate .lt-toolbar-icon img { width: 24px; height: 24px; }
				#wpadminbar #wp-admin-bar-ledtranslate .ab-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
			}
		' );
	}
} );

add_filter( 'show_admin_bar', static fn( $show ) => ledtranslate_canvas_requested() ? false : $show );

function ledtranslate_editor() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$plan_label = apply_filters( 'ledtranslate_editor_plan_label', 'Free' );
	$show_target_picker = apply_filters( 'ledtranslate_target_picker_enabled', true );
	// The local-path validator preserves percent-encoded slugs. This only selects a preview.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$path = ledtranslate_page_path( isset( $_GET['url'] ) ? wp_unslash( $_GET['url'] ) : '' ) ?: wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$languages = ledtranslate_languages();
	$default_language = $show_target_picker ? ( array_key_first( array_diff_key( $languages, array( 'nl' => true ) ) ) ?? 'nl' ) : 'nl';
	$selected_language = ledtranslate_editor_language( ledtranslate_query_text( 'locale' ) ) ?: $default_language;
	$fullscreen = ledtranslate_editor_fullscreen();
	$actions = array(
		'lt-view-mode' => array( 'label' => $fullscreen ? __( 'WordPress view', 'translateall-client' ) : __( 'Full screen', 'translateall-client' ), 'url' => ledtranslate_editor_url( $path, $selected_language, ! $fullscreen ) ),
	);
	if ( $fullscreen ) {
		$actions['lt-return-to-page'] = array( 'label' => __( 'Back to page', 'translateall-client' ), 'url' => home_url( $path ) );
	}
	?>
	<div class="wrap lt-admin lt-editor">
		<?php ledtranslate_admin_header( __( 'Visual editor', 'translateall-client' ), __( 'Choose a language and click text in the live preview to translate it.', 'translateall-client' ), 'ledshop-vertalen', $plan_label, $actions ); ?>
		<div class="lt-workspace">
			<aside class="lt-panel" aria-labelledby="lt-panel-title">
				<header class="lt-card-header">
					<span class="lt-card-icon dashicons dashicons-edit" aria-hidden="true"></span>
					<h2 id="lt-panel-title"><?php esc_html_e( 'Edit translation', 'translateall-client' ); ?></h2>
				</header>
				<div class="lt-panel-body">
					<form id="lt-page" class="lt-form">
						<label for="lt-path"><?php esc_html_e( 'Page URL', 'translateall-client' ); ?></label>
						<div class="lt-input-row"><input id="lt-path" type="text" value="<?php echo esc_attr( $path ); ?>" required><button class="lt-button" type="submit"><?php esc_html_e( 'Open', 'translateall-client' ); ?></button></div>
						<?php if ( function_exists( 'wc_get_page_id' ) ) : ?>
							<div class="lt-actions" aria-label="Winkelpagina openen">
								<?php foreach ( array( 'cart' => __( 'Cart', 'translateall-client' ), 'checkout' => 'Checkout' ) as $kind => $label ) :
									$id = wc_get_page_id( $kind );
									if ( $id > 0 && ( $shop_path = ledtranslate_page_path( wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) ) ) ) :
									?>
										<button class="lt-button" type="button" data-page="<?php echo esc_attr( $shop_path ); ?>"><?php echo esc_html( $label ); ?></button>
									<?php endif;
								endforeach; ?>
							</div>
						<?php endif; ?>
						<label class="lt-language-label" for="lt-language"><?php esc_html_e( 'Language to edit', 'translateall-client' ); ?></label>
						<select id="lt-language">
							<?php foreach ( $languages as $locale => $name ) : ?>
								<option value="<?php echo esc_attr( $locale ); ?>" <?php selected( $selected_language, $locale ); ?>><?php echo esc_html( $locale === 'nl' ? $name . ' · hoofdtaal' : $name ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( $show_target_picker ) : ?>
							<a class="lt-language-settings-link" href="<?php echo esc_url( admin_url( 'admin.php?page=ledshop-vertalen-talen' ) ); ?>"><?php esc_html_e( 'Change free target language', 'translateall-client' ); ?></a>
						<?php endif; ?>
					</form>
					<div class="lt-fields">
						<label for="lt-search"><?php esc_html_e( 'Find segments', 'translateall-client' ); ?></label>
						<input id="lt-search" type="search" placeholder="<?php echo esc_attr__( 'Search the source text', 'translateall-client' ); ?>" autocomplete="off" disabled>
						<label for="lt-segment" class="screen-reader-text"><?php esc_html_e( 'Text on the page', 'translateall-client' ); ?></label>
						<select id="lt-segment" disabled><option value=""><?php esc_html_e( 'Click text in the preview', 'translateall-client' ); ?></option></select>
						<div id="lt-inspector" hidden>
							<span id="lt-source-label" class="lt-label"><?php esc_html_e( 'Original source text', 'translateall-client' ); ?></span>
							<p id="lt-source" tabindex="0" aria-labelledby="lt-source-label"></p>
							<div id="lt-scope-field">
								<label for="lt-scope"><?php esc_html_e( 'Apply', 'translateall-client' ); ?></label>
								<select id="lt-scope">
									<option value="page"><?php esc_html_e( 'Only on this page', 'translateall-client' ); ?></option>
									<option value="site"><?php esc_html_e( 'Wherever the same text appears', 'translateall-client' ); ?></option>
								</select>
							</div>
							<label id="lt-text-label" for="lt-text"><?php esc_html_e( 'Edit text', 'translateall-client' ); ?></label>
							<textarea id="lt-text" rows="5" maxlength="12000" spellcheck="true"></textarea>
							<p id="lt-source-mode" class="lt-note"><?php esc_html_e( 'Leave the text blank and save to restore the original.', 'translateall-client' ); ?></p>
							<?php do_action( 'ledtranslate_editor_inspector' ); ?>
							<button id="lt-save" class="lt-button lt-primary" type="button"><?php esc_html_e( 'Save translation', 'translateall-client' ); ?></button>
						</div>
					</div>
					<?php do_action( 'ledtranslate_editor_panel' ); ?>
					<p id="lt-status" role="status" aria-live="polite"><?php esc_html_e( 'Open a page to get started.', 'translateall-client' ); ?></p>
				</div>
			</aside>
			<section class="lt-preview" aria-labelledby="lt-preview-title">
				<header class="lt-card-header lt-preview-bar">
					<div class="lt-preview-title">
						<span class="lt-card-icon dashicons dashicons-visibility" aria-hidden="true"></span>
						<div>
							<h2 id="lt-preview-title"><?php esc_html_e( 'Live preview', 'translateall-client' ); ?></h2>
							<a id="lt-public" target="_blank" rel="noopener"><?php esc_html_e( 'Published page', 'translateall-client' ); ?> <span aria-hidden="true">↗</span></a>
						</div>
					</div>
					<div class="lt-device-switch" aria-label="Schermformaat" role="group">
						<button class="lt-button" type="button" data-size="desktop" aria-pressed="true"><span class="dashicons dashicons-desktop" aria-hidden="true"></span> Desktop</button>
						<button class="lt-button" type="button" data-size="mobile" aria-pressed="false"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span> <?php esc_html_e( 'Mobile', 'translateall-client' ); ?></button>
					</div>
				</header>
				<div id="lt-canvas"><iframe id="lt-iframe" title="Winkelvoorbeeld voor vertaling" sandbox="allow-same-origin" referrerpolicy="no-referrer"></iframe></div>
			</section>
		</div>
		<?php ledtranslate_admin_footer(); ?>
	</div>
	<?php
}

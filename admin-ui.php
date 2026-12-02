<?php
defined( 'ABSPATH' ) || exit;

function ledtranslate_admin_sections() {
	$sections = array(
		'ledshop-vertalen' => __( 'Visual editor', 'translateall-client' ),
		'ledshop-vertalen-talen' => __( 'Languages', 'translateall-client' ),
		'ledshop-vertalen-taalkiezer' => __( 'Language switcher', 'translateall-client' ),
		'ledshop-vertalen-word-count' => __( 'Word counter', 'translateall-client' ),
		'ledshop-vertalen-migratie' => __( 'Migration', 'translateall-client' ),
	);
	return apply_filters( 'ledtranslate_admin_sections', $sections );
}

add_action( 'admin_enqueue_scripts', static function () {
	$page = sanitize_key( ledtranslate_query_text( 'page' ) );
	if ( isset( ledtranslate_admin_sections()[ $page ] ) ) {
		wp_enqueue_style( 'ledtranslate-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), LEDTRANSLATE_VERSION . '.' . filemtime( __DIR__ . '/assets/admin.css' ) );
	}
} );

function ledtranslate_admin_header( $title, $description, $current, $plan_label = '', $actions = array() ) {
	?>
	<header class="lt-admin-header">
		<div class="lt-brand">
			<img class="lt-brand-icon" src="<?php echo esc_url( plugins_url( 'assets/translateall-logo.png', __FILE__ ) ); ?>" width="32" height="32" alt="" translate="no"> TranslateAll
			<?php if ( $plan_label !== '' ) : ?>
				<span class="screen-reader-text"><?php esc_html_e( 'Plan:', 'translateall-client' ); ?> </span><span class="lt-plan-badge" data-plan="<?php echo esc_attr( strtolower( $plan_label ) ); ?>"><?php echo esc_html( $plan_label ); ?></span>
			<?php endif; ?>
		</div>
		<h1><?php echo esc_html( $title ); ?></h1>
		<p><?php echo esc_html( $description ); ?></p>
		<nav class="lt-admin-nav" aria-label="TranslateAll menu">
			<?php foreach ( ledtranslate_admin_sections() as $slug => $label ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'page', $slug, admin_url( 'admin.php' ) ) ); ?>" <?php if ( $slug === $current ) : ?>aria-current="page"<?php endif; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
			<?php if ( $actions ) : ?>
				<div class="lt-header-actions">
					<?php foreach ( $actions as $id => $action ) : ?>
						<a id="<?php echo esc_attr( $id ); ?>" href="<?php echo esc_url( $action['url'] ); ?>"><?php echo esc_html( $action['label'] ); ?></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</nav>
	</header>
	<?php
}

function ledtranslate_admin_footer() {
	?>
	<footer class="lt-admin-footer"><a href="https://seoboost.be/" target="_blank" rel="noopener noreferrer">Made by seoboost</a></footer>
	<?php
}

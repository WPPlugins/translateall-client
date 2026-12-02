<?php
defined( 'ABSPATH' ) || exit;

$ledtranslate_template_context = apply_filters( 'ledtranslate_template_context', null );
if ( ! $ledtranslate_template_context ) {
	return;
}

list( $ledtranslate_template_path, $ledtranslate_render_template ) = $ledtranslate_template_context;
$ledtranslate_template_buffer_level = ob_get_level() + 1;
ob_start();
try {
	// Preserve the template loader's scope for both classic and block themes.
	include $ledtranslate_template_path;
} finally {
	// Only close our buffer if the template left it as the active buffer.
	if ( ob_get_level() === $ledtranslate_template_buffer_level ) {
		$ledtranslate_template_html = ob_get_clean();
		if ( is_string( $ledtranslate_template_html ) ) {
			// The template already escapes its HTML; the renderer escapes changed nodes.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $ledtranslate_render_template( $ledtranslate_template_html );
		}
	}
}

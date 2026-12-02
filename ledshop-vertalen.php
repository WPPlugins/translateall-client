<?php
/**
 * Plugin Name: TranslateAll – Visual Website Translation
 * Description: Translate pages and WooCommerce products in a live visual editor and add a language switcher.
 * Version: 2.0.10
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * Author: seoboost
 * Author URI: https://seoboost.be/
 * Text Domain: translateall-client
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', static function () {
	load_plugin_textdomain( 'translateall-client', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );

// The separately installed 2.0.x add-on reads this published API marker.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
define( 'TRANSLATEALL_CORE_API', 1 );
define( 'LEDTRANSLATE_VERSION', '2.0.10' );
require_once __DIR__ . '/languages.php';
require_once __DIR__ . '/routing.php';
require_once __DIR__ . '/translations.php';
require_once __DIR__ . '/source-preview.php';
require_once __DIR__ . '/migration.php';
require_once __DIR__ . '/commerce.php';
require_once __DIR__ . '/content-scan.php';
require_once __DIR__ . '/admin-ui.php';
require_once __DIR__ . '/word-counter.php';
require_once __DIR__ . '/editor.php';
require_once __DIR__ . '/language-preference.php';
require_once __DIR__ . '/language-switcher.php';

register_activation_hook( __FILE__, 'ledtranslate_install' );

<?php
/**
 * Plugin Name: WooCommerce Smart AI Agent
 * Description: Admin plugin with Dashboard and Settings pages for AI configuration.
 * Version: 1.0.0
 * Author: Alex Kovalev
 * Text Domain: wc-smart-ai-agent
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// PSR-4 style autoloader for this plugin without Composer.
spl_autoload_register( function ( $class ) {
    // Only load our namespace classes
    $prefix   = 'WCSAA\\';
    $base_dir = __DIR__ . '/src/';

    $len = strlen( $prefix );
    if ( strncmp( $prefix, $class, $len ) !== 0 ) {
        return; // not our class
    }

    $relative_class = substr( $class, $len );
    $file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

    if ( file_exists( $file ) ) {
        require $file;
    }
} );

// Basic constants
if ( ! defined( 'WCSAA_PLUGIN_FILE' ) ) {
    define( 'WCSAA_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'WCSAA_PLUGIN_DIR' ) ) {
    define( 'WCSAA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'WCSAA_PLUGIN_URL' ) ) {
    define( 'WCSAA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'WCSAA_VERSION' ) ) {
    define( 'WCSAA_VERSION', '1.0.0' );
}

// Activation hook for DB installation
register_activation_hook( WCSAA_PLUGIN_FILE, [ \WCSAA\Setup\Install::class, 'activate' ] );

// Bootstrap admin pages.
add_action( 'plugins_loaded', function () {
    // Ensure DB schema upgrades are applied without reactivation
    if ( class_exists( '\WCSAA\\Setup\\Install' ) ) {
        \WCSAA\Setup\Install::maybe_upgrade();
    }
    if ( is_admin() ) {
        ( new WCSAA\Admin\Menu() )->init();
        ( new WCSAA\Admin\Ajax() )->init();
    }
} );

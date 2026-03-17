<?php
/**
 * Plugin Name: VibeDrop
 * Plugin URI: https://github.com/vibedrop/vibedrop
 * Description: Drop your vibe-coded features into WordPress. Paste AI-generated HTML/CSS/JS and embed anywhere with a shortcode.
 * Version: 1.0.0
 * Author: VibeDrop
 * License: GPL v2 or later
 * Text Domain: vibedrop
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'VIBEDROP_VERSION', '1.0.0' );
define( 'VIBEDROP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VIBEDROP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Core includes
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-parser.php';
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-scoper.php';
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-js-wrapper.php';
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-post-type.php';
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-admin.php';
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-shortcode.php';
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-theme-bridge.php';
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-theme-dna.php';
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-admin-dna.php';
require_once VIBEDROP_PLUGIN_DIR . 'includes/class-framework-transformer.php';

/**
 * Initialize the plugin.
 */
function vibedrop_init() {
    VibeDrop_Post_Type::register();
    VibeDrop_Admin::init();
    VibeDrop_Admin_DNA::init();
    VibeDrop_Shortcode::init();

    // Register the Gutenberg block
    register_block_type( VIBEDROP_PLUGIN_DIR . 'blocks/vibedrop-block' );
}
add_action( 'init', 'vibedrop_init' );

/**
 * Enqueue admin assets.
 */
function vibedrop_admin_assets( $hook ) {
    $screen = get_current_screen();
    if ( ! $screen || $screen->post_type !== 'vibedrop_snippet' ) {
        return;
    }

    // CodeMirror (bundled with WordPress)
    wp_enqueue_code_editor( array( 'type' => 'text/html' ) );
    wp_enqueue_script( 'wp-theme-plugin-editor' );
    wp_enqueue_style( 'wp-codemirror' );

    wp_enqueue_style(
        'vibedrop-admin',
        VIBEDROP_PLUGIN_URL . 'assets/admin.css',
        array(),
        VIBEDROP_VERSION
    );
    wp_enqueue_script(
        'vibedrop-admin',
        VIBEDROP_PLUGIN_URL . 'assets/admin.js',
        array( 'jquery', 'wp-codemirror' ),
        VIBEDROP_VERSION,
        true
    );

    // Pass theme bridge data to JS for live preview
    wp_localize_script( 'vibedrop-admin', 'vibedropData', array(
        'themeStyles' => VibeDrop_Theme_Bridge::get_theme_css_vars(),
        'themeFonts'  => VibeDrop_Theme_Bridge::get_font_links(),
        'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
        'nonce'       => wp_create_nonce( 'vibedrop_nonce' ),
    ) );
}
add_action( 'admin_enqueue_scripts', 'vibedrop_admin_assets' );

/**
 * Enqueue frontend assets.
 */
function vibedrop_frontend_assets() {
    global $post;
    if ( ! $post ) return;

    $has_content = has_shortcode( $post->post_content, 'vibedrop' )
        || has_block( 'vibedrop/snippet', $post );

    if ( $has_content ) {
        wp_enqueue_style(
            'vibedrop-frontend',
            VIBEDROP_PLUGIN_URL . 'assets/frontend.css',
            array(),
            VIBEDROP_VERSION
        );
    }
}
add_action( 'wp_enqueue_scripts', 'vibedrop_frontend_assets' );

/**
 * Flush rewrite rules on activation.
 */
function vibedrop_activate() {
    VibeDrop_Post_Type::register();
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'vibedrop_activate' );

/**
 * Flush rewrite rules on deactivation.
 */
function vibedrop_deactivate() {
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'vibedrop_deactivate' );

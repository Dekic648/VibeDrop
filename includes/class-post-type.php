<?php
/**
 * VibeDrop Custom Post Type
 *
 * Registers the vibedrop_snippet post type for storing vibe-coded features.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_Post_Type {

    const POST_TYPE = 'vibedrop_snippet';
    const META_HTML = '_vibedrop_html';
    const META_STYLE_MODE = '_vibedrop_style_mode'; // 'standalone' or 'blend'

    /**
     * Register the custom post type.
     */
    public static function register() {
        register_post_type( self::POST_TYPE, array(
            'labels' => array(
                'name'               => 'VibeDrop',
                'singular_name'      => 'Snippet',
                'add_new'            => 'Add New',
                'add_new_item'       => 'Add New Snippet',
                'edit_item'          => 'Edit Snippet',
                'new_item'           => 'New Snippet',
                'view_item'          => 'View Snippet',
                'search_items'       => 'Search Snippets',
                'not_found'          => 'No snippets found',
                'not_found_in_trash' => 'No snippets found in Trash',
                'all_items'          => 'All Snippets',
                'menu_name'          => 'VibeDrop',
            ),
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'menu_icon'           => 'dashicons-editor-code',
            'menu_position'       => 80,
            'supports'            => array( 'title', 'revisions' ),
            'capability_type'     => 'post',
            'map_meta_cap'        => true,
            'register_meta_box_cb' => array( 'VibeDrop_Admin', 'register_meta_boxes' ),
        ) );
    }

    /**
     * Get the raw HTML for a snippet.
     */
    public static function get_html( $post_id ) {
        return get_post_meta( $post_id, self::META_HTML, true );
    }

    /**
     * Save the raw HTML for a snippet.
     */
    public static function save_html( $post_id, $html ) {
        update_post_meta( $post_id, self::META_HTML, $html );
    }

    /**
     * Get the style mode for a snippet.
     */
    public static function get_style_mode( $post_id ) {
        $mode = get_post_meta( $post_id, self::META_STYLE_MODE, true );
        return $mode ? $mode : 'standalone';
    }

    /**
     * Save the style mode for a snippet.
     */
    public static function save_style_mode( $post_id, $mode ) {
        $allowed = array( 'standalone', 'blend' );
        if ( in_array( $mode, $allowed, true ) ) {
            update_post_meta( $post_id, self::META_STYLE_MODE, $mode );
        }
    }
}

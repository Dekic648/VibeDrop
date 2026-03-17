<?php
/**
 * VibeDrop Admin
 *
 * Handles the admin UI: code editor, file upload, live preview, shortcode display.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_Admin {

    /**
     * Initialize admin hooks.
     */
    public static function init() {
        add_action( 'save_post_' . VibeDrop_Post_Type::POST_TYPE, array( __CLASS__, 'save_meta' ), 10, 2 );
        add_filter( 'post_updated_messages', array( __CLASS__, 'updated_messages' ) );
        add_action( 'admin_notices', array( __CLASS__, 'shortcode_notice' ) );

        // AJAX endpoint for live preview
        add_action( 'wp_ajax_vibedrop_preview', array( __CLASS__, 'ajax_preview' ) );

        // Handle file upload
        add_action( 'wp_ajax_vibedrop_upload', array( __CLASS__, 'ajax_upload' ) );
    }

    /**
     * Register meta boxes for the snippet editor.
     */
    public static function register_meta_boxes() {
        add_meta_box(
            'vibedrop_code_editor',
            'HTML Code',
            array( __CLASS__, 'render_code_editor' ),
            VibeDrop_Post_Type::POST_TYPE,
            'normal',
            'high'
        );

        add_meta_box(
            'vibedrop_preview',
            'Live Preview',
            array( __CLASS__, 'render_preview' ),
            VibeDrop_Post_Type::POST_TYPE,
            'normal',
            'default'
        );

        add_meta_box(
            'vibedrop_settings',
            'Settings',
            array( __CLASS__, 'render_settings' ),
            VibeDrop_Post_Type::POST_TYPE,
            'side',
            'default'
        );

        add_meta_box(
            'vibedrop_shortcode',
            'Embed',
            array( __CLASS__, 'render_shortcode_box' ),
            VibeDrop_Post_Type::POST_TYPE,
            'side',
            'high'
        );

        add_meta_box(
            'vibedrop_info',
            'Detected',
            array( __CLASS__, 'render_info_box' ),
            VibeDrop_Post_Type::POST_TYPE,
            'side',
            'default'
        );
    }

    /**
     * Render the code editor meta box.
     */
    public static function render_code_editor( $post ) {
        $html = VibeDrop_Post_Type::get_html( $post->ID );
        wp_nonce_field( 'vibedrop_save', 'vibedrop_nonce' );
        ?>
        <div class="vibedrop-editor-wrap">
            <div class="vibedrop-editor-toolbar">
                <button type="button" class="button vibedrop-upload-btn" id="vibedrop-upload-btn">
                    <span class="dashicons dashicons-upload" style="vertical-align: middle;"></span>
                    Upload .html file
                </button>
                <input type="file" id="vibedrop-file-input" accept=".html,.htm" style="display:none;">
                <span class="vibedrop-editor-hint">
                    Paste your complete HTML (including &lt;style&gt; and &lt;script&gt; tags)
                </span>
            </div>
            <textarea
                id="vibedrop-html-editor"
                name="vibedrop_html"
                class="large-text code"
                rows="25"
                placeholder="<!DOCTYPE html>
<html>
<head>
  <script src=&quot;https://cdn.tailwindcss.com&quot;></script>
</head>
<body>
  <!-- Your vibe-coded feature here -->
</body>
</html>"
            ><?php echo esc_textarea( $html ); ?></textarea>
        </div>
        <?php
    }

    /**
     * Render the live preview meta box.
     */
    public static function render_preview( $post ) {
        ?>
        <div class="vibedrop-preview-wrap">
            <div class="vibedrop-preview-toolbar">
                <button type="button" class="button" id="vibedrop-refresh-preview">
                    <span class="dashicons dashicons-update" style="vertical-align: middle;"></span>
                    Refresh Preview
                </button>
                <label style="margin-left: 12px;">
                    <input type="checkbox" id="vibedrop-preview-theme" checked>
                    Show with theme styles
                </label>
            </div>
            <div id="vibedrop-preview-container" class="vibedrop-preview-container">
                <p class="vibedrop-preview-placeholder">Click "Refresh Preview" to see your snippet.</p>
            </div>
        </div>
        <?php
    }

    /**
     * Render the settings meta box.
     */
    public static function render_settings( $post ) {
        $mode = VibeDrop_Post_Type::get_style_mode( $post->ID );
        ?>
        <p><strong>Style Mode</strong></p>
        <label style="display:block; margin-bottom: 8px;">
            <input type="radio" name="vibedrop_style_mode" value="standalone" <?php checked( $mode, 'standalone' ); ?>>
            <strong>Standalone</strong><br>
            <span class="description" style="margin-left: 22px;">Apply all your styles (scoped to prevent leaks)</span>
        </label>
        <label style="display:block; margin-bottom: 8px;">
            <input type="radio" name="vibedrop_style_mode" value="blend" <?php checked( $mode, 'blend' ); ?>>
            <strong>Blend</strong><br>
            <span class="description" style="margin-left: 22px;">Inherit theme fonts and colors as CSS variables</span>
        </label>

        <hr>
        <p><strong>Vibe Code Tip</strong></p>
        <p class="description">When prompting your AI, add:</p>
        <code style="display:block; padding: 8px; background: #f0f0f1; font-size: 11px; margin-top: 4px; word-break: break-all;">
            "Use CSS variables: var(--wp-font-family), var(--wp-color-primary), var(--wp-color-background), var(--wp-color-text)"
        </code>
        <?php
    }

    /**
     * Render the shortcode display box.
     */
    public static function render_shortcode_box( $post ) {
        if ( $post->post_status === 'publish' || $post->post_status === 'draft' ) {
            $shortcode = '[vibedrop id="' . $post->ID . '"]';
            ?>
            <div class="vibedrop-shortcode-display">
                <input
                    type="text"
                    value="<?php echo esc_attr( $shortcode ); ?>"
                    readonly
                    onclick="this.select();"
                    class="large-text"
                    style="font-family: monospace; text-align: center; font-size: 14px; padding: 8px;"
                >
                <p class="description" style="margin-top: 8px;">
                    Copy this shortcode and paste it into any page or post.
                </p>
            </div>
            <?php
        } else {
            echo '<p class="description">Publish this snippet to get your shortcode.</p>';
        }
    }

    /**
     * Render the info/detection box.
     */
    public static function render_info_box( $post ) {
        $html = VibeDrop_Post_Type::get_html( $post->ID );
        if ( empty( $html ) ) {
            echo '<p class="description">Save your HTML to see detected libraries.</p>';
            return;
        }

        // Check for framework first
        $framework = VibeDrop_Framework_Transformer::detect( $html );

        if ( $framework ) {
            $info = VibeDrop_Framework_Transformer::get_detection_info( $html, $framework );

            echo '<div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 4px; padding: 8px; margin-bottom: 8px;">';
            echo '<strong style="color: #1d4ed8;">' . esc_html( $info['display_name'] ) . ' Component</strong>';
            echo '</div>';

            echo '<ul style="margin: 0;">';
            echo '<li>' . esc_html( $info['cdn_count'] ) . ' package(s) mapped to CDN</li>';

            foreach ( $info['imports'] as $imp ) {
                $status = $imp['resolved'] ? '&#10003;' : '&#9888;';
                $color = $imp['resolved'] ? '#16a34a' : '#d97706';
                echo '<li style="color: ' . $color . ';">' . $status . ' ' . esc_html( $imp['package'] ) . '</li>';
            }

            foreach ( $info['warnings'] as $warning ) {
                echo '<li style="color: #d97706; font-size: 12px; margin-top: 4px;">' . esc_html( $warning ) . '</li>';
            }
            echo '</ul>';
            return;
        }

        // Standard HTML parsing info
        $parsed = VibeDrop_Parser::parse( $html );
        $css_count = count( $parsed['css_blocks'] );
        $js_count = count( $parsed['js_blocks'] );
        $dep_count = count( $parsed['css_links'] ) + count( $parsed['js_links'] );

        echo '<ul style="margin: 0;">';
        echo '<li>' . esc_html( $css_count ) . ' style block(s) — scoped</li>';
        echo '<li>' . esc_html( $js_count ) . ' script block(s) — wrapped</li>';
        echo '<li>' . esc_html( $dep_count ) . ' external dependency(ies)</li>';

        if ( ! empty( $parsed['meta'] ) ) {
            echo '<li style="margin-top: 8px;"><strong>Detected:</strong> ' . esc_html( implode( ', ', $parsed['meta'] ) ) . '</li>';
        }
        echo '</ul>';
    }

    /**
     * Save meta data when the snippet is saved.
     */
    public static function save_meta( $post_id, $post ) {
        if ( ! isset( $_POST['vibedrop_nonce'] ) || ! wp_verify_nonce( $_POST['vibedrop_nonce'], 'vibedrop_save' ) ) {
            return;
        }

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        if ( isset( $_POST['vibedrop_html'] ) ) {
            // We intentionally store unfiltered HTML — this is the core feature.
            // Only admins/editors can create snippets (capability_type = post).
            VibeDrop_Post_Type::save_html( $post_id, wp_unslash( $_POST['vibedrop_html'] ) );
        }

        if ( isset( $_POST['vibedrop_style_mode'] ) ) {
            VibeDrop_Post_Type::save_style_mode( $post_id, sanitize_text_field( $_POST['vibedrop_style_mode'] ) );
        }
    }

    /**
     * Custom post updated messages.
     */
    public static function updated_messages( $messages ) {
        global $post;
        $messages[ VibeDrop_Post_Type::POST_TYPE ] = array(
            0  => '',
            1  => 'Snippet updated.',
            2  => 'Custom field updated.',
            3  => 'Custom field deleted.',
            4  => 'Snippet updated.',
            5  => false,
            6  => 'Snippet published.',
            7  => 'Snippet saved.',
            8  => 'Snippet submitted.',
            9  => 'Snippet scheduled.',
            10 => 'Snippet draft updated.',
        );
        return $messages;
    }

    /**
     * Show shortcode notice after publishing.
     */
    public static function shortcode_notice() {
        $screen = get_current_screen();
        if ( ! $screen || $screen->post_type !== VibeDrop_Post_Type::POST_TYPE ) {
            return;
        }

        global $post;
        if ( $post && $post->post_status === 'publish' && isset( $_GET['message'] ) && $_GET['message'] == 6 ) {
            $shortcode = '[vibedrop id="' . $post->ID . '"]';
            echo '<div class="notice notice-success is-dismissible">';
            echo '<p><strong>Your snippet is live!</strong> Use this shortcode to embed it: ';
            echo '<code>' . esc_html( $shortcode ) . '</code></p>';
            echo '</div>';
        }
    }

    /**
     * AJAX handler for live preview.
     */
    public static function ajax_preview() {
        check_ajax_referer( 'vibedrop_nonce', 'nonce' );

        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Permission denied.' );
        }

        $html = isset( $_POST['html'] ) ? wp_unslash( $_POST['html'] ) : '';
        $with_theme = isset( $_POST['with_theme'] ) && $_POST['with_theme'] === 'true';

        if ( empty( $html ) ) {
            wp_send_json_error( 'No HTML provided.' );
        }

        $rendered = VibeDrop_Shortcode::render_html( $html, 'preview', $with_theme ? 'blend' : 'standalone' );
        wp_send_json_success( array( 'html' => $rendered ) );
    }

    /**
     * AJAX handler for file upload.
     */
    public static function ajax_upload() {
        check_ajax_referer( 'vibedrop_nonce', 'nonce' );

        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_send_json_error( 'Permission denied.' );
        }

        if ( empty( $_FILES['file'] ) ) {
            wp_send_json_error( 'No file provided.' );
        }

        $file = $_FILES['file'];
        $ext = pathinfo( $file['name'], PATHINFO_EXTENSION );

        if ( ! in_array( strtolower( $ext ), array( 'html', 'htm' ), true ) ) {
            wp_send_json_error( 'Only .html and .htm files are allowed.' );
        }

        $content = file_get_contents( $file['tmp_name'] );
        if ( $content === false ) {
            wp_send_json_error( 'Could not read file.' );
        }

        wp_send_json_success( array( 'html' => $content ) );
    }
}

<?php
/**
 * VibeDrop Theme DNA Admin Page
 *
 * Shows the extracted design system and provides a copyable AI prompt.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_Admin_DNA {

    /**
     * Initialize the admin page.
     */
    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'add_menu_page' ) );
    }

    /**
     * Register the submenu page under VibeDrop.
     */
    public static function add_menu_page() {
        add_submenu_page(
            'edit.php?post_type=vibedrop_snippet',
            'Theme DNA',
            'Theme DNA',
            'edit_posts',
            'vibedrop-theme-dna',
            array( __CLASS__, 'render_page' )
        );
    }

    /**
     * Render the Theme DNA page.
     */
    public static function render_page() {
        $dna = VibeDrop_Theme_DNA::scan();
        $prompt = VibeDrop_Theme_DNA::generate_prompt( $dna );
        $theme = wp_get_theme();
        ?>
        <div class="wrap">
            <h1>Theme DNA</h1>
            <p class="description">
                Your active theme (<strong><?php echo esc_html( $theme->get( 'Name' ) ); ?></strong>) design system, extracted automatically.
                Copy the AI prompt below into Claude, ChatGPT, or any AI tool when vibe coding — your output will match your site.
            </p>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 24px;">

                <!-- Left Column: AI Prompt -->
                <div>
                    <div class="postbox">
                        <div class="postbox-header">
                            <h2 style="padding: 8px 12px;">AI Prompt — Copy This</h2>
                        </div>
                        <div class="inside">
                            <p class="description" style="margin-bottom: 12px;">
                                Paste this at the start of your AI conversation before describing your feature.
                            </p>
                            <textarea
                                id="vibedrop-dna-prompt"
                                readonly
                                rows="22"
                                style="width: 100%; font-family: Consolas, Monaco, monospace; font-size: 12px; line-height: 1.5; padding: 12px; background: #f0f0f1; border: 1px solid #c3c4c7; resize: vertical;"
                            ><?php echo esc_textarea( $prompt ); ?></textarea>
                            <p style="margin-top: 8px;">
                                <button type="button" class="button button-primary" onclick="
                                    var ta = document.getElementById('vibedrop-dna-prompt');
                                    ta.select();
                                    document.execCommand('copy');
                                    this.textContent = 'Copied!';
                                    var btn = this;
                                    setTimeout(function(){ btn.textContent = 'Copy Prompt'; }, 2000);
                                ">Copy Prompt</button>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Design Tokens -->
                <div>
                    <!-- Colors -->
                    <div class="postbox">
                        <div class="postbox-header">
                            <h2 style="padding: 8px 12px;">Colors</h2>
                        </div>
                        <div class="inside">
                            <table class="widefat striped" style="border: none;">
                                <tbody>
                                    <?php foreach ( array( 'primary', 'secondary', 'background', 'surface', 'text', 'text_muted', 'border' ) as $key ) :
                                        $val = $dna['colors'][ $key ];
                                        $label = ucfirst( str_replace( '_', ' ', $key ) );
                                    ?>
                                    <tr>
                                        <td style="width: 120px;"><?php echo esc_html( $label ); ?></td>
                                        <td>
                                            <span style="
                                                display: inline-block;
                                                width: 20px; height: 20px;
                                                background: <?php echo esc_attr( $val ); ?>;
                                                border: 1px solid #ccc;
                                                border-radius: 4px;
                                                vertical-align: middle;
                                                margin-right: 8px;
                                            "></span>
                                            <code><?php echo esc_html( $val ); ?></code>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Typography -->
                    <div class="postbox" style="margin-top: 16px;">
                        <div class="postbox-header">
                            <h2 style="padding: 8px 12px;">Typography</h2>
                        </div>
                        <div class="inside">
                            <table class="widefat striped" style="border: none;">
                                <tbody>
                                    <tr>
                                        <td>Primary font</td>
                                        <td><code><?php echo esc_html( $dna['fonts']['primary'] ); ?></code></td>
                                    </tr>
                                    <tr>
                                        <td>Heading font</td>
                                        <td><code><?php echo esc_html( $dna['fonts']['heading'] ); ?></code></td>
                                    </tr>
                                    <tr>
                                        <td>Body size</td>
                                        <td><code><?php echo esc_html( $dna['fonts']['body_size'] ); ?></code></td>
                                    </tr>
                                    <tr>
                                        <td>Line height</td>
                                        <td><code><?php echo esc_html( $dna['fonts']['line_height'] ); ?></code></td>
                                    </tr>
                                    <?php if ( ! empty( $dna['fonts']['google_fonts'] ) ) : ?>
                                    <tr>
                                        <td>Google Fonts</td>
                                        <td><code><?php echo esc_html( implode( ', ', $dna['fonts']['google_fonts'] ) ); ?></code></td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Shape & Buttons -->
                    <div class="postbox" style="margin-top: 16px;">
                        <div class="postbox-header">
                            <h2 style="padding: 8px 12px;">Shape & Buttons</h2>
                        </div>
                        <div class="inside">
                            <table class="widefat striped" style="border: none;">
                                <tbody>
                                    <tr>
                                        <td>Border radius (sm)</td>
                                        <td><code><?php echo esc_html( $dna['shape']['radius_sm'] ); ?></code></td>
                                    </tr>
                                    <tr>
                                        <td>Border radius (md)</td>
                                        <td><code><?php echo esc_html( $dna['shape']['radius_md'] ); ?></code></td>
                                    </tr>
                                    <tr>
                                        <td>Border radius (lg)</td>
                                        <td><code><?php echo esc_html( $dna['shape']['radius_lg'] ); ?></code></td>
                                    </tr>
                                    <tr>
                                        <td>Button padding</td>
                                        <td><code><?php echo esc_html( $dna['buttons']['padding'] ); ?></code></td>
                                    </tr>
                                    <tr>
                                        <td>Button weight</td>
                                        <td><code><?php echo esc_html( $dna['buttons']['font_weight'] ); ?></code></td>
                                    </tr>
                                    <tr>
                                        <td>Card shadow</td>
                                        <td><code style="font-size: 11px;"><?php echo esc_html( $dna['shadows']['md'] ); ?></code></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Safety Net Preview -->
            <div class="postbox" style="margin-top: 24px;">
                <div class="postbox-header">
                    <h2 style="padding: 8px 12px;">Style Safety Net CSS (auto-applied to snippets in Blend mode)</h2>
                </div>
                <div class="inside">
                    <textarea
                        readonly
                        rows="12"
                        style="width: 100%; font-family: Consolas, Monaco, monospace; font-size: 12px; line-height: 1.5; padding: 12px; background: #f0f0f1; border: 1px solid #c3c4c7;"
                    ><?php echo esc_textarea( VibeDrop_Theme_DNA::generate_safety_net( '.vibedrop-example', $dna ) ); ?></textarea>
                    <p class="description" style="margin-top: 8px;">
                        This CSS is automatically injected into every snippet using "Blend" mode. Your vibe-coded styles take priority — these are fallback defaults.
                    </p>
                </div>
            </div>
        </div>
        <?php
    }
}

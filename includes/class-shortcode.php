<?php
/**
 * VibeDrop Shortcode
 *
 * Renders vibe-coded snippets on the frontend via [vibedrop id="X"].
 * Handles parsing, CSS scoping, JS wrapping, and dependency loading.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_Shortcode {

    /**
     * Track which dependencies have been enqueued (prevent duplicates).
     */
    private static $enqueued_deps = array();

    /**
     * Track snippet IDs rendered on the current page.
     */
    private static $rendered = array();

    /**
     * Initialize the shortcode.
     */
    public static function init() {
        add_shortcode( 'vibedrop', array( __CLASS__, 'handle_shortcode' ) );
    }

    /**
     * Handle the [vibedrop] shortcode.
     *
     * @param array $atts Shortcode attributes.
     * @return string Rendered HTML.
     */
    public static function handle_shortcode( $atts ) {
        $atts = shortcode_atts( array(
            'id' => 0,
        ), $atts, 'vibedrop' );

        $post_id = absint( $atts['id'] );
        if ( ! $post_id ) {
            return '<!-- VibeDrop: invalid ID -->';
        }

        $post = get_post( $post_id );
        if ( ! $post || $post->post_type !== VibeDrop_Post_Type::POST_TYPE || $post->post_status !== 'publish' ) {
            return '<!-- VibeDrop: snippet not found or not published -->';
        }

        $html = VibeDrop_Post_Type::get_html( $post_id );
        if ( empty( $html ) ) {
            return '<!-- VibeDrop: empty snippet -->';
        }

        $style_mode = VibeDrop_Post_Type::get_style_mode( $post_id );
        $scope_id = 'vibedrop-' . $post_id;

        return self::render_html( $html, $scope_id, $style_mode );
    }

    /**
     * Render HTML with full parsing, scoping, and wrapping.
     *
     * Used by both the shortcode and the admin preview.
     *
     * @param string $html       Raw HTML source.
     * @param string $scope_id   Unique scope identifier.
     * @param string $style_mode 'standalone' or 'blend'.
     * @return string Rendered output.
     */
    public static function render_html( $html, $scope_id, $style_mode = 'standalone' ) {
        $scope = '.' . $scope_id;

        // Check if this is a framework component (React/Vue/Svelte)
        $framework = VibeDrop_Framework_Transformer::detect( $html );
        if ( $framework ) {
            return self::render_framework( $html, $scope_id, $scope, $framework, $style_mode );
        }

        $parsed = VibeDrop_Parser::parse( $html );
        $output = '';

        // 1. Enqueue external dependencies
        $output .= self::render_dependencies( $parsed['css_links'], $parsed['js_links'], $parsed['meta'] );

        // 2. Theme DNA safety net (blend mode)
        if ( $style_mode === 'blend' ) {
            $safety_net = VibeDrop_Theme_DNA::generate_safety_net( $scope );
            $output .= '<style class="vibedrop-safety-net">' . $safety_net . '</style>' . "\n";

            // Also inject theme CSS vars
            $theme_css = VibeDrop_Theme_Bridge::get_theme_css_vars();
            $font_links = VibeDrop_Theme_Bridge::get_font_links();
            if ( $font_links ) {
                $output .= $font_links;
            }
            if ( $theme_css ) {
                $theme_css = str_replace( ':root', $scope, $theme_css );
                $output .= '<style class="vibedrop-theme-bridge">' . $theme_css . '</style>' . "\n";
            }
        }

        // 3. Scoped CSS (user's styles — higher specificity, override safety net)
        foreach ( $parsed['css_blocks'] as $css ) {
            $scoped_css = VibeDrop_Scoper::scope_css( $css, $scope );
            $output .= '<style class="vibedrop-scoped">' . $scoped_css . '</style>' . "\n";
        }

        // 4. Markup container
        $output .= '<div class="vibedrop-container ' . esc_attr( $scope_id ) . '" data-vibedrop-id="' . esc_attr( $scope_id ) . '">' . "\n";
        $output .= $parsed['markup'] . "\n";
        $output .= '</div>' . "\n";

        // 5. Wrapped JS
        foreach ( $parsed['js_blocks'] as $js ) {
            $wrapped_js = VibeDrop_JS_Wrapper::wrap( $js, $scope );
            $output .= '<script class="vibedrop-scoped">' . $wrapped_js . '</script>' . "\n";
        }

        return $output;
    }

    /**
     * Render a framework component (React/Vue/Svelte).
     */
    private static function render_framework( $code, $scope_id, $scope, $framework, $style_mode ) {
        $transformed = VibeDrop_Framework_Transformer::transform( $code, $scope_id, $framework );

        $output = '';

        // Safety net for blend mode
        if ( $style_mode === 'blend' ) {
            $safety_net = VibeDrop_Theme_DNA::generate_safety_net( $scope );
            $output .= '<style class="vibedrop-safety-net">' . $safety_net . '</style>' . "\n";
        }

        // CDN scripts
        foreach ( $transformed['scripts'] as $src ) {
            $key = md5( $src );
            if ( ! isset( self::$enqueued_deps[ $key ] ) ) {
                self::$enqueued_deps[ $key ] = true;
                $type = '';
                if ( strpos( $src, 'esm' ) !== false || strpos( $src, 'module' ) !== false ) {
                    $type = ' type="module"';
                }
                $output .= '<script src="' . esc_url( $src ) . '"' . $type . '></script>' . "\n";
            }
        }

        // CSS links
        foreach ( $transformed['styles'] as $href ) {
            $key = md5( $href );
            if ( ! isset( self::$enqueued_deps[ $key ] ) ) {
                self::$enqueued_deps[ $key ] = true;
                $output .= '<link rel="stylesheet" href="' . esc_url( $href ) . '">' . "\n";
            }
        }

        // Inline CSS
        if ( ! empty( $transformed['inline_css'] ) ) {
            $output .= '<style class="vibedrop-scoped">' . $transformed['inline_css'] . '</style>' . "\n";
        }

        // Mount point
        $output .= '<div class="vibedrop-container ' . esc_attr( $scope_id ) . '" data-vibedrop-id="' . esc_attr( $scope_id ) . '">' . "\n";
        $output .= '    <div id="' . esc_attr( $scope_id ) . '-root"></div>' . "\n";
        $output .= '</div>' . "\n";

        // Transformed code
        $output .= '<script type="text/babel" data-type="module">' . "\n";
        $output .= $transformed['code'] . "\n";
        $output .= '</script>' . "\n";

        return $output;
    }

    /**
     * Render external dependency tags.
     * Deduplicates across multiple snippets on the same page.
     */
    private static function render_dependencies( $css_links, $js_links, $meta ) {
        $output = '';

        // Handle Tailwind specially — needs config for scoping
        $has_tailwind = in_array( 'tailwind', $meta, true );

        foreach ( $css_links as $url ) {
            $key = md5( $url );
            if ( isset( self::$enqueued_deps[ $key ] ) ) {
                continue;
            }
            self::$enqueued_deps[ $key ] = true;

            // Skip Tailwind CDN link — handled separately
            if ( $has_tailwind && strpos( $url, 'tailwindcss' ) !== false ) {
                continue;
            }

            $output .= '<link rel="stylesheet" href="' . esc_url( $url ) . '">' . "\n";
        }

        foreach ( $js_links as $url ) {
            $key = md5( $url );
            if ( isset( self::$enqueued_deps[ $key ] ) ) {
                continue;
            }
            self::$enqueued_deps[ $key ] = true;

            // Tailwind CDN script — enqueue once
            if ( $has_tailwind && strpos( $url, 'tailwindcss' ) !== false ) {
                $output .= '<script src="' . esc_url( $url ) . '"></script>' . "\n";
                continue;
            }

            $output .= '<script src="' . esc_url( $url ) . '"></script>' . "\n";
        }

        return $output;
    }
}

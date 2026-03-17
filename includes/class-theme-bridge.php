<?php
/**
 * VibeDrop Theme Bridge
 *
 * Reads the active WordPress theme's key styles and exposes them
 * as CSS custom properties for injection into vibe-coded snippets.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_Theme_Bridge {

    /**
     * Generate CSS custom properties from the active theme.
     *
     * Uses the WordPress global styles system (theme.json) when available,
     * falls back to reading customizer settings.
     *
     * @return string CSS :root block with custom properties.
     */
    public static function get_theme_css_vars() {
        $vars = array();

        // Try to get from theme.json (block themes — WordPress 5.8+)
        if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            $theme_json = WP_Theme_JSON_Resolver::get_merged_data();
            $settings = $theme_json->get_settings();
            $styles = $theme_json->get_raw_data();

            // Colors from palette
            if ( ! empty( $settings['color']['palette']['theme'] ) ) {
                foreach ( $settings['color']['palette']['theme'] as $color ) {
                    $slug = sanitize_title( $color['slug'] );
                    $vars[ '--wp-color-' . $slug ] = $color['color'];
                }
            }

            // Typography
            if ( ! empty( $settings['typography']['fontFamilies']['theme'] ) ) {
                $primary_font = $settings['typography']['fontFamilies']['theme'][0];
                if ( ! empty( $primary_font['fontFamily'] ) ) {
                    $vars['--wp-font-family'] = $primary_font['fontFamily'];
                }
            }

            // Font sizes
            if ( ! empty( $settings['typography']['fontSizes']['theme'] ) ) {
                foreach ( $settings['typography']['fontSizes']['theme'] as $size ) {
                    $slug = sanitize_title( $size['slug'] );
                    $vars[ '--wp-font-size-' . $slug ] = $size['size'];
                }
            }

            // Spacing scale
            if ( ! empty( $settings['spacing']['spacingSizes']['theme'] ) ) {
                foreach ( $settings['spacing']['spacingSizes']['theme'] as $space ) {
                    $slug = sanitize_title( $space['slug'] );
                    $vars[ '--wp-spacing-' . $slug ] = $space['size'];
                }
            }
        }

        // Fallback: read from customizer
        if ( empty( $vars ) ) {
            $vars = self::get_customizer_vars();
        }

        if ( empty( $vars ) ) {
            return '';
        }

        // Build CSS string
        $css = ":root {\n";
        foreach ( $vars as $prop => $value ) {
            $css .= "    {$prop}: {$value};\n";
        }
        $css .= "}\n";

        return $css;
    }

    /**
     * Get font <link> tags that the theme uses.
     *
     * @return string HTML link tags for fonts.
     */
    public static function get_font_links() {
        $links = '';

        // Check for Google Fonts in theme.json
        if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            $theme_json = WP_Theme_JSON_Resolver::get_merged_data();
            $settings = $theme_json->get_settings();

            if ( ! empty( $settings['typography']['fontFamilies']['theme'] ) ) {
                $google_families = array();
                foreach ( $settings['typography']['fontFamilies']['theme'] as $font ) {
                    if ( ! empty( $font['google'] ) || ( ! empty( $font['fontFace'] ) && self::is_google_font( $font ) ) ) {
                        $google_families[] = str_replace( ' ', '+', $font['name'] ?? $font['slug'] );
                    }
                }
                if ( ! empty( $google_families ) ) {
                    $links = '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
                    $links .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
                    $links .= '<link href="https://fonts.googleapis.com/css2?family=' . implode( '&family=', $google_families ) . '&display=swap" rel="stylesheet">' . "\n";
                }
            }
        }

        // Also check enqueued styles for Google Fonts
        global $wp_styles;
        if ( ! empty( $wp_styles ) && ! empty( $wp_styles->registered ) ) {
            foreach ( $wp_styles->registered as $style ) {
                if ( ! empty( $style->src ) && strpos( $style->src, 'fonts.googleapis.com' ) !== false ) {
                    $links .= '<link href="' . esc_url( $style->src ) . '" rel="stylesheet">' . "\n";
                }
            }
        }

        return $links;
    }

    /**
     * Fallback: get variables from the customizer.
     */
    private static function get_customizer_vars() {
        $vars = array();

        // Background color
        $bg = get_background_color();
        if ( $bg ) {
            $vars['--wp-color-background'] = '#' . $bg;
        }

        // Header text color
        $header_color = get_header_textcolor();
        if ( $header_color && $header_color !== 'blank' ) {
            $vars['--wp-color-text'] = '#' . $header_color;
        }

        // Try to read primary color from custom CSS properties in the theme's stylesheet
        $custom_css = wp_get_custom_css();
        if ( preg_match( '/--[\w-]*primary[\w-]*\s*:\s*([^;]+)/i', $custom_css, $match ) ) {
            $vars['--wp-color-primary'] = trim( $match[1] );
        }

        return $vars;
    }

    /**
     * Check if a font family config points to Google Fonts.
     */
    private static function is_google_font( $font ) {
        if ( ! empty( $font['fontFace'] ) ) {
            foreach ( $font['fontFace'] as $face ) {
                if ( ! empty( $face['src'] ) ) {
                    $src = is_array( $face['src'] ) ? implode( ' ', $face['src'] ) : $face['src'];
                    if ( strpos( $src, 'fonts.gstatic.com' ) !== false || strpos( $src, 'fonts.googleapis.com' ) !== false ) {
                        return true;
                    }
                }
            }
        }
        return false;
    }
}

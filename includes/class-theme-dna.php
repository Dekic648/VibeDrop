<?php
/**
 * VibeDrop Theme DNA
 *
 * Scans the active WordPress theme and extracts its design system:
 * fonts, colors, spacing, border radius, button/input styles, shadows.
 * Generates an AI-ready prompt and a CSS safety net.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_Theme_DNA {

    /**
     * Extract the full design DNA from the active theme.
     *
     * @return array Design tokens grouped by category.
     */
    public static function scan() {
        $dna = array(
            'fonts'    => self::scan_fonts(),
            'colors'   => self::scan_colors(),
            'shape'    => self::scan_shape(),
            'buttons'  => self::scan_buttons(),
            'inputs'   => self::scan_inputs(),
            'spacing'  => self::scan_spacing(),
            'shadows'  => self::scan_shadows(),
        );

        return $dna;
    }

    /**
     * Extract font information.
     */
    private static function scan_fonts() {
        $fonts = array(
            'primary'     => 'system-ui, -apple-system, sans-serif',
            'heading'     => '',
            'body_size'   => '16px',
            'line_height' => '1.6',
            'weight_normal' => '400',
            'weight_bold'   => '700',
            'google_fonts'  => array(),
        );

        // Try theme.json first (block themes)
        if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            $theme_json = WP_Theme_JSON_Resolver::get_merged_data();
            $settings = $theme_json->get_settings();
            $styles = $theme_json->get_raw_data();

            if ( ! empty( $settings['typography']['fontFamilies']['theme'] ) ) {
                $families = $settings['typography']['fontFamilies']['theme'];

                // First font family = primary
                if ( ! empty( $families[0]['fontFamily'] ) ) {
                    $fonts['primary'] = $families[0]['fontFamily'];
                    $name = $families[0]['name'] ?? $families[0]['slug'] ?? '';
                    if ( $name && self::is_google_font_name( $name ) ) {
                        $fonts['google_fonts'][] = $name;
                    }
                }

                // If there's a second, use it as heading font
                if ( ! empty( $families[1]['fontFamily'] ) ) {
                    $fonts['heading'] = $families[1]['fontFamily'];
                    $name = $families[1]['name'] ?? $families[1]['slug'] ?? '';
                    if ( $name && self::is_google_font_name( $name ) ) {
                        $fonts['google_fonts'][] = $name;
                    }
                }
            }

            // Font sizes
            if ( ! empty( $settings['typography']['fontSizes']['theme'] ) ) {
                foreach ( $settings['typography']['fontSizes']['theme'] as $size ) {
                    if ( isset( $size['slug'] ) && $size['slug'] === 'medium' ) {
                        $fonts['body_size'] = $size['size'];
                    }
                }
            }

            // Line height from styles
            if ( ! empty( $styles['styles']['typography']['lineHeight'] ) ) {
                $fonts['line_height'] = $styles['styles']['typography']['lineHeight'];
            }
        }

        // Fallback: try to read from the theme's stylesheet
        if ( $fonts['primary'] === 'system-ui, -apple-system, sans-serif' ) {
            $fonts = array_merge( $fonts, self::scan_fonts_from_stylesheet() );
        }

        if ( empty( $fonts['heading'] ) ) {
            $fonts['heading'] = $fonts['primary'];
        }

        return $fonts;
    }

    /**
     * Extract color palette.
     */
    private static function scan_colors() {
        $colors = array(
            'primary'    => '#2563eb',
            'secondary'  => '#64748b',
            'background' => '#ffffff',
            'surface'    => '#f8fafc',
            'text'       => '#1e293b',
            'text_muted' => '#64748b',
            'border'     => '#e2e8f0',
            'accent'     => '',
            'all'        => array(),
        );

        // Theme.json colors
        if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            $theme_json = WP_Theme_JSON_Resolver::get_merged_data();
            $settings = $theme_json->get_settings();

            if ( ! empty( $settings['color']['palette']['theme'] ) ) {
                $palette = $settings['color']['palette']['theme'];

                foreach ( $palette as $color ) {
                    $slug = strtolower( $color['slug'] );
                    $hex = $color['color'];
                    $colors['all'][ $slug ] = $hex;

                    // Map common slug patterns to our tokens
                    if ( preg_match( '/primary|brand|accent|main/i', $slug ) && $colors['primary'] === '#2563eb' ) {
                        $colors['primary'] = $hex;
                    }
                    if ( preg_match( '/secondary/i', $slug ) && $colors['secondary'] === '#64748b' ) {
                        $colors['secondary'] = $hex;
                    }
                    if ( preg_match( '/background|base|bg/i', $slug ) && self::is_light_color( $hex ) ) {
                        $colors['background'] = $hex;
                    }
                    if ( preg_match( '/foreground|text|body/i', $slug ) && ! self::is_light_color( $hex ) ) {
                        $colors['text'] = $hex;
                    }
                }
            }

            // Global styles
            $raw = $theme_json->get_raw_data();
            if ( ! empty( $raw['styles']['color']['background'] ) ) {
                $colors['background'] = $raw['styles']['color']['background'];
            }
            if ( ! empty( $raw['styles']['color']['text'] ) ) {
                $colors['text'] = $raw['styles']['color']['text'];
            }
        }

        // Customizer fallbacks
        $bg = get_background_color();
        if ( $bg && $colors['background'] === '#ffffff' ) {
            $colors['background'] = '#' . $bg;
        }

        // Derive surface from background (slightly darker/lighter)
        if ( $colors['surface'] === '#f8fafc' && $colors['background'] !== '#ffffff' ) {
            $colors['surface'] = self::adjust_brightness( $colors['background'], -5 );
        }

        // Derive muted text
        if ( $colors['text_muted'] === '#64748b' && $colors['text'] !== '#1e293b' ) {
            $colors['text_muted'] = self::blend_colors( $colors['text'], $colors['background'], 0.5 );
        }

        // Derive border
        if ( $colors['border'] === '#e2e8f0' && $colors['background'] !== '#ffffff' ) {
            $colors['border'] = self::adjust_brightness( $colors['background'], -12 );
        }

        return $colors;
    }

    /**
     * Extract shape tokens (border-radius, etc).
     */
    private static function scan_shape() {
        $shape = array(
            'radius_sm'   => '4px',
            'radius_md'   => '8px',
            'radius_lg'   => '12px',
            'radius_full' => '9999px',
        );

        // Try to detect from theme.json custom properties
        if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            $theme_json = WP_Theme_JSON_Resolver::get_merged_data();
            $raw = $theme_json->get_raw_data();

            // Check for custom border radius in settings
            if ( ! empty( $raw['settings']['custom']['border']['radius'] ) ) {
                $r = $raw['settings']['custom']['border']['radius'];
                if ( is_string( $r ) ) {
                    $shape['radius_md'] = $r;
                    $shape['radius_sm'] = self::scale_value( $r, 0.5 );
                    $shape['radius_lg'] = self::scale_value( $r, 1.5 );
                }
            }
        }

        return $shape;
    }

    /**
     * Extract button style patterns.
     */
    private static function scan_buttons() {
        $buttons = array(
            'padding'     => '10px 20px',
            'font_weight' => '600',
            'radius'      => '8px',
            'uppercase'   => false,
            'letter_spacing' => 'normal',
        );

        // Read from theme.json block styles
        if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            $theme_json = WP_Theme_JSON_Resolver::get_merged_data();
            $raw = $theme_json->get_raw_data();

            // Button block styles
            if ( ! empty( $raw['styles']['blocks']['core/button'] ) ) {
                $btn = $raw['styles']['blocks']['core/button'];
                if ( ! empty( $btn['typography']['fontWeight'] ) ) {
                    $buttons['font_weight'] = $btn['typography']['fontWeight'];
                }
                if ( ! empty( $btn['typography']['textTransform'] ) ) {
                    $buttons['uppercase'] = $btn['typography']['textTransform'] === 'uppercase';
                }
                if ( ! empty( $btn['typography']['letterSpacing'] ) ) {
                    $buttons['letter_spacing'] = $btn['typography']['letterSpacing'];
                }
                if ( ! empty( $btn['border']['radius'] ) ) {
                    $buttons['radius'] = $btn['border']['radius'];
                }
                if ( ! empty( $btn['spacing']['padding'] ) ) {
                    $p = $btn['spacing']['padding'];
                    $buttons['padding'] = ( $p['top'] ?? '10px' ) . ' ' . ( $p['left'] ?? '20px' );
                }
            }
        }

        return $buttons;
    }

    /**
     * Extract input/form field styles.
     */
    private static function scan_inputs() {
        return array(
            'border'       => '1px solid',
            'border_color' => '', // filled by scan_colors border
            'radius'       => '8px',
            'padding'      => '10px 14px',
            'focus_color'  => '', // filled by primary color
        );
    }

    /**
     * Extract spacing scale.
     */
    private static function scan_spacing() {
        $spacing = array(
            'xs' => '4px',
            'sm' => '8px',
            'md' => '16px',
            'lg' => '24px',
            'xl' => '32px',
            'xxl' => '48px',
        );

        if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            $theme_json = WP_Theme_JSON_Resolver::get_merged_data();
            $settings = $theme_json->get_settings();

            if ( ! empty( $settings['spacing']['spacingSizes']['theme'] ) ) {
                $sizes = $settings['spacing']['spacingSizes']['theme'];
                $map = array( 0 => 'xs', 1 => 'sm', 2 => 'md', 3 => 'lg', 4 => 'xl', 5 => 'xxl' );
                foreach ( $sizes as $i => $size ) {
                    if ( isset( $map[ $i ] ) ) {
                        $spacing[ $map[ $i ] ] = $size['size'];
                    }
                }
            }
        }

        return $spacing;
    }

    /**
     * Extract shadow patterns.
     */
    private static function scan_shadows() {
        $shadows = array(
            'sm' => '0 1px 2px rgba(0, 0, 0, 0.05)',
            'md' => '0 1px 3px rgba(0, 0, 0, 0.1), 0 1px 2px rgba(0, 0, 0, 0.06)',
            'lg' => '0 4px 6px rgba(0, 0, 0, 0.1)',
        );

        if ( class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            $theme_json = WP_Theme_JSON_Resolver::get_merged_data();
            $settings = $theme_json->get_settings();

            if ( ! empty( $settings['shadow']['presets']['theme'] ) ) {
                $presets = $settings['shadow']['presets']['theme'];
                foreach ( $presets as $preset ) {
                    $slug = strtolower( $preset['slug'] );
                    if ( strpos( $slug, 'sm' ) !== false || strpos( $slug, 'small' ) !== false ) {
                        $shadows['sm'] = $preset['shadow'];
                    } elseif ( strpos( $slug, 'lg' ) !== false || strpos( $slug, 'large' ) !== false ) {
                        $shadows['lg'] = $preset['shadow'];
                    } else {
                        $shadows['md'] = $preset['shadow'];
                    }
                }
            }
        }

        return $shadows;
    }

    /**
     * Generate the AI prompt from theme DNA.
     *
     * @param array $dna The theme DNA array.
     * @return string The prompt text.
     */
    public static function generate_prompt( $dna = null ) {
        if ( ! $dna ) {
            $dna = self::scan();
        }

        $f = $dna['fonts'];
        $c = $dna['colors'];
        $s = $dna['shape'];
        $b = $dna['buttons'];
        $sh = $dna['shadows'];

        $google_line = '';
        if ( ! empty( $f['google_fonts'] ) ) {
            $google_line = ' (load from Google Fonts: ' . implode( ', ', $f['google_fonts'] ) . ')';
        }

        $heading_line = '';
        if ( $f['heading'] !== $f['primary'] ) {
            $heading_line = "\n- Heading font: {$f['heading']}, weight {$f['weight_bold']}";
        }

        $uppercase_line = $b['uppercase'] ? ', uppercase text' : '';

        $prompt = <<<PROMPT
Design this feature using these exact styles from my website:

TYPOGRAPHY
- Font: {$f['primary']}{$google_line}
- Body size: {$f['body_size']}, line-height: {$f['line_height']}{$heading_line}
- Headings: weight {$f['weight_bold']}

COLORS
- Primary/accent: {$c['primary']}
- Secondary: {$c['secondary']}
- Background: {$c['background']}
- Surface/cards: {$c['surface']}
- Text: {$c['text']}
- Muted text: {$c['text_muted']}
- Borders: {$c['border']}

SHAPE
- Border radius (buttons/inputs): {$s['radius_md']}
- Border radius (cards/containers): {$s['radius_lg']}
- Card shadow: {$sh['md']}

BUTTONS
- Padding: {$b['padding']}, font-weight: {$b['font_weight']}{$uppercase_line}
- Primary button: {$c['primary']} background, white text
- Border radius: {$b['radius']}

INPUTS
- Border: 1px solid {$c['border']}, radius {$s['radius_md']}
- Focus: ring/border using {$c['primary']}

TECHNICAL
- Use Tailwind CSS via CDN
- Output a single complete HTML file
- All CSS inline in <style> tags, all JS inline in <script> tags
PROMPT;

        return trim( $prompt );
    }

    /**
     * Generate the CSS safety net for a snippet.
     *
     * These are low-specificity base styles that make common elements
     * (buttons, inputs, headings, text) match the theme. The user's
     * vibe-coded styles override these when more specific.
     *
     * @param string     $scope The scope selector, e.g. ".vibedrop-42".
     * @param array|null $dna   The theme DNA array (scanned if null).
     * @return string CSS string.
     */
    public static function generate_safety_net( $scope, $dna = null ) {
        if ( ! $dna ) {
            $dna = self::scan();
        }

        $f = $dna['fonts'];
        $c = $dna['colors'];
        $s = $dna['shape'];
        $b = $dna['buttons'];
        $sh = $dna['shadows'];

        $heading_font = $f['heading'] ? $f['heading'] : $f['primary'];
        $uppercase = $b['uppercase'] ? 'text-transform: uppercase;' : '';
        $letter_spacing = $b['letter_spacing'] !== 'normal' ? "letter-spacing: {$b['letter_spacing']};" : '';

        $css = <<<CSS
/* VibeDrop Theme Safety Net */
{$scope} {
    font-family: {$f['primary']};
    font-size: {$f['body_size']};
    line-height: {$f['line_height']};
    color: {$c['text']};
}

{$scope} h1, {$scope} h2, {$scope} h3,
{$scope} h4, {$scope} h5, {$scope} h6 {
    font-family: {$heading_font};
    font-weight: {$f['weight_bold']};
    color: {$c['text']};
}

{$scope} p {
    color: {$c['text']};
}

{$scope} a {
    color: {$c['primary']};
}

{$scope} button,
{$scope} [type="submit"],
{$scope} [type="button"],
{$scope} .btn {
    font-family: {$f['primary']};
    font-weight: {$b['font_weight']};
    padding: {$b['padding']};
    border-radius: {$b['radius']};
    {$uppercase}
    {$letter_spacing}
    cursor: pointer;
}

{$scope} input:not([type="checkbox"]):not([type="radio"]),
{$scope} textarea,
{$scope} select {
    font-family: {$f['primary']};
    border: 1px solid {$c['border']};
    border-radius: {$s['radius_md']};
    padding: 10px 14px;
    font-size: {$f['body_size']};
    color: {$c['text']};
    background: {$c['background']};
    outline: none;
}

{$scope} input:focus,
{$scope} textarea:focus,
{$scope} select:focus {
    border-color: {$c['primary']};
    box-shadow: 0 0 0 2px {$c['primary']}33;
}

{$scope} label {
    font-family: {$f['primary']};
    color: {$c['text']};
}
CSS;

        return $css;
    }

    // ─── Utility Methods ─────────────────────────────────

    /**
     * Try to extract fonts from the theme stylesheet.
     */
    private static function scan_fonts_from_stylesheet() {
        $result = array();
        $stylesheet = get_stylesheet_directory() . '/style.css';
        if ( ! file_exists( $stylesheet ) ) {
            return $result;
        }

        $css = file_get_contents( $stylesheet );
        if ( ! $css ) {
            return $result;
        }

        // Look for body font-family
        if ( preg_match( '/body\s*\{[^}]*font-family\s*:\s*([^;]+)/i', $css, $match ) ) {
            $result['primary'] = trim( $match[1] );
        }

        // Look for Google Fonts imports
        if ( preg_match_all( '/fonts\.googleapis\.com\/css2?\?family=([^"\'&\s]+)/i', $css, $matches ) ) {
            $result['google_fonts'] = array();
            foreach ( $matches[1] as $family ) {
                $result['google_fonts'][] = str_replace( '+', ' ', explode( ':', $family )[0] );
            }
        }

        return $result;
    }

    /**
     * Check if a font name is likely a Google Font (not a system font).
     */
    private static function is_google_font_name( $name ) {
        $system_fonts = array(
            'system-ui', 'arial', 'helvetica', 'georgia', 'times',
            'courier', 'verdana', 'tahoma', 'sans-serif', 'serif', 'monospace',
        );
        return ! in_array( strtolower( $name ), $system_fonts, true );
    }

    /**
     * Determine if a hex color is "light" (HSL lightness > 50%).
     */
    private static function is_light_color( $hex ) {
        $hex = ltrim( $hex, '#' );
        if ( strlen( $hex ) === 3 ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $r = hexdec( substr( $hex, 0, 2 ) ) / 255;
        $g = hexdec( substr( $hex, 2, 2 ) ) / 255;
        $b = hexdec( substr( $hex, 4, 2 ) ) / 255;
        $luminance = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        return $luminance > 0.5;
    }

    /**
     * Adjust brightness of a hex color by a percentage.
     */
    private static function adjust_brightness( $hex, $percent ) {
        $hex = ltrim( $hex, '#' );
        if ( strlen( $hex ) === 3 ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        $r = max( 0, min( 255, hexdec( substr( $hex, 0, 2 ) ) + ( 255 * $percent / 100 ) ) );
        $g = max( 0, min( 255, hexdec( substr( $hex, 2, 2 ) ) + ( 255 * $percent / 100 ) ) );
        $b = max( 0, min( 255, hexdec( substr( $hex, 4, 2 ) ) + ( 255 * $percent / 100 ) ) );

        return sprintf( '#%02x%02x%02x', $r, $g, $b );
    }

    /**
     * Blend two hex colors by a ratio (0 = color1, 1 = color2).
     */
    private static function blend_colors( $hex1, $hex2, $ratio ) {
        $hex1 = ltrim( $hex1, '#' );
        $hex2 = ltrim( $hex2, '#' );
        if ( strlen( $hex1 ) === 3 ) $hex1 = $hex1[0].$hex1[0].$hex1[1].$hex1[1].$hex1[2].$hex1[2];
        if ( strlen( $hex2 ) === 3 ) $hex2 = $hex2[0].$hex2[0].$hex2[1].$hex2[1].$hex2[2].$hex2[2];

        $r = hexdec( substr( $hex1, 0, 2 ) ) * ( 1 - $ratio ) + hexdec( substr( $hex2, 0, 2 ) ) * $ratio;
        $g = hexdec( substr( $hex1, 2, 2 ) ) * ( 1 - $ratio ) + hexdec( substr( $hex2, 2, 2 ) ) * $ratio;
        $b = hexdec( substr( $hex1, 4, 2 ) ) * ( 1 - $ratio ) + hexdec( substr( $hex2, 4, 2 ) ) * $ratio;

        return sprintf( '#%02x%02x%02x', $r, $g, $b );
    }

    /**
     * Scale a CSS value by a factor (e.g., "8px" * 1.5 = "12px").
     */
    private static function scale_value( $value, $factor ) {
        if ( preg_match( '/^([\d.]+)(px|rem|em|%)$/', $value, $m ) ) {
            return round( $m[1] * $factor, 1 ) . $m[2];
        }
        return $value;
    }
}

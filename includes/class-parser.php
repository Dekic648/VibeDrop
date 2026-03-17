<?php
/**
 * VibeDrop HTML Parser
 *
 * Parses a complete HTML document into its component parts:
 * markup, CSS blocks, JS blocks, and external dependencies.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_Parser {

    /**
     * Parse a full HTML document string.
     *
     * @param string $html The complete HTML source.
     * @return array {
     *     @type string   $markup       The body content markup.
     *     @type string[] $css_blocks   Array of CSS code strings.
     *     @type string[] $js_blocks    Array of JS code strings.
     *     @type string[] $css_links    External stylesheet URLs.
     *     @type string[] $js_links     External script URLs.
     *     @type array    $meta         Detected libraries/frameworks.
     * }
     */
    public static function parse( $html ) {
        $result = array(
            'markup'     => '',
            'css_blocks' => array(),
            'js_blocks'  => array(),
            'css_links'  => array(),
            'js_links'   => array(),
            'meta'       => array(),
        );

        if ( empty( $html ) ) {
            return $result;
        }

        // Extract external stylesheets
        $result['css_links'] = self::extract_css_links( $html );

        // Extract external scripts
        $result['js_links'] = self::extract_js_links( $html );

        // Extract inline <style> blocks
        $result['css_blocks'] = self::extract_inline_styles( $html );

        // Extract inline <script> blocks (no src attribute)
        $result['js_blocks'] = self::extract_inline_scripts( $html );

        // Extract the body content
        $result['markup'] = self::extract_body( $html );

        // Detect known libraries
        $result['meta'] = self::detect_libraries( $html );

        return $result;
    }

    /**
     * Extract <link rel="stylesheet"> href values.
     */
    private static function extract_css_links( $html ) {
        $links = array();
        if ( preg_match_all( '/<link[^>]+rel=["\']stylesheet["\'][^>]*>/i', $html, $matches ) ) {
            foreach ( $matches[0] as $tag ) {
                if ( preg_match( '/href=["\']([^"\']+)["\']/i', $tag, $href ) ) {
                    $links[] = $href[1];
                }
            }
        }
        // Also match <link> where rel comes after href
        if ( preg_match_all( '/<link[^>]+href=["\']([^"\']+)["\'][^>]*rel=["\']stylesheet["\'][^>]*>/i', $html, $matches ) ) {
            foreach ( $matches[1] as $href ) {
                if ( ! in_array( $href, $links, true ) ) {
                    $links[] = $href;
                }
            }
        }
        return $links;
    }

    /**
     * Extract <script src="..."> URLs.
     */
    private static function extract_js_links( $html ) {
        $links = array();
        if ( preg_match_all( '/<script[^>]+src=["\']([^"\']+)["\'][^>]*>\s*<\/script>/i', $html, $matches ) ) {
            $links = $matches[1];
        }
        return $links;
    }

    /**
     * Extract contents of <style> tags.
     */
    private static function extract_inline_styles( $html ) {
        $styles = array();
        if ( preg_match_all( '/<style[^>]*>(.*?)<\/style>/si', $html, $matches ) ) {
            foreach ( $matches[1] as $css ) {
                $css = trim( $css );
                if ( ! empty( $css ) ) {
                    $styles[] = $css;
                }
            }
        }
        return $styles;
    }

    /**
     * Extract contents of inline <script> tags (those without a src attribute).
     */
    private static function extract_inline_scripts( $html ) {
        $scripts = array();
        // Match script tags that do NOT have a src attribute
        if ( preg_match_all( '/<script(?![^>]*\bsrc\b)[^>]*>(.*?)<\/script>/si', $html, $matches ) ) {
            foreach ( $matches[1] as $js ) {
                $js = trim( $js );
                if ( ! empty( $js ) ) {
                    $scripts[] = $js;
                }
            }
        }
        return $scripts;
    }

    /**
     * Extract the inner content of <body>, or return the whole HTML
     * if no <body> tag is found (fragment mode).
     */
    private static function extract_body( $html ) {
        // Try to get body content
        if ( preg_match( '/<body[^>]*>(.*)<\/body>/si', $html, $match ) ) {
            $body = $match[1];
        } else {
            // No body tag — treat as fragment, strip head/style/script
            $body = $html;
            // Remove doctype, html, head tags
            $body = preg_replace( '/<!DOCTYPE[^>]*>/i', '', $body );
            $body = preg_replace( '/<\/?html[^>]*>/i', '', $body );
            $body = preg_replace( '/<head[^>]*>.*?<\/head>/si', '', $body );
        }

        // Remove inline <style> and <script> tags from body
        // (we already extracted them separately)
        $body = preg_replace( '/<style[^>]*>.*?<\/style>/si', '', $body );
        $body = preg_replace( '/<script[^>]*>.*?<\/script>/si', '', $body );

        return trim( $body );
    }

    /**
     * Detect known libraries/frameworks from URLs and content.
     */
    private static function detect_libraries( $html ) {
        $detected = array();

        $patterns = array(
            'tailwind'   => '/cdn\.tailwindcss\.com|tailwind/i',
            'alpine'     => '/alpinejs|alpine\.js/i',
            'bootstrap'  => '/bootstrap/i',
            'fontawesome' => '/font-?awesome/i',
            'animate'    => '/animate\.css/i',
            'gsap'       => '/gsap/i',
            'aos'        => '/aos\.js|aos\.css/i',
            'jquery'     => '/jquery(?!-ui)/i',
        );

        foreach ( $patterns as $name => $pattern ) {
            if ( preg_match( $pattern, $html ) ) {
                $detected[] = $name;
            }
        }

        // Detect Google Fonts
        if ( preg_match( '/fonts\.googleapis\.com/i', $html ) ) {
            $detected[] = 'google-fonts';
        }

        return $detected;
    }
}

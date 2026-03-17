<?php
/**
 * VibeDrop CSS Scoper
 *
 * Prefixes all CSS selectors with a unique scope class
 * so styles don't leak into or from the WordPress theme.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_Scoper {

    /**
     * Scope a CSS string by prefixing all selectors with the given scope.
     *
     * @param string $css   The raw CSS.
     * @param string $scope The scope selector, e.g. ".vibedrop-42".
     * @return string The scoped CSS.
     */
    public static function scope_css( $css, $scope ) {
        if ( empty( $css ) || empty( $scope ) ) {
            return $css;
        }

        // Handle @import rules — pass them through unchanged
        $imports = '';
        if ( preg_match_all( '/@import\s+[^;]+;/i', $css, $import_matches ) ) {
            $imports = implode( "\n", $import_matches[0] ) . "\n";
            $css = preg_replace( '/@import\s+[^;]+;/i', '', $css );
        }

        // Process the CSS rule by rule
        $scoped = self::process_css( $css, $scope );

        return $imports . $scoped;
    }

    /**
     * Process CSS content, handling @-rules and regular rule blocks.
     */
    private static function process_css( $css, $scope ) {
        $result = '';
        $pos = 0;
        $len = strlen( $css );

        while ( $pos < $len ) {
            // Skip whitespace
            while ( $pos < $len && ctype_space( $css[ $pos ] ) ) {
                $result .= $css[ $pos ];
                $pos++;
            }

            if ( $pos >= $len ) {
                break;
            }

            // Check for @-rules
            if ( $css[ $pos ] === '@' ) {
                $at_rule = self::read_at_rule( $css, $pos );

                if ( self::is_conditional_at_rule( $at_rule['name'] ) ) {
                    // @media, @supports, etc. — recurse into the block
                    $result .= $at_rule['prelude'] . '{';
                    $result .= self::process_css( $at_rule['body'], $scope );
                    $result .= '}';
                } else {
                    // @keyframes, @font-face, etc. — pass through unchanged
                    $result .= $at_rule['raw'];
                }

                $pos = $at_rule['end'];
                continue;
            }

            // Regular rule: read selector + block
            $rule = self::read_rule( $css, $pos );
            if ( $rule === null ) {
                $pos++;
                continue;
            }

            // Scope the selector
            $scoped_selector = self::scope_selector( $rule['selector'], $scope );
            $result .= $scoped_selector . '{' . $rule['body'] . '}';
            $pos = $rule['end'];
        }

        return $result;
    }

    /**
     * Scope a single selector string (may contain comma-separated selectors).
     */
    private static function scope_selector( $selector, $scope ) {
        $parts = explode( ',', $selector );
        $scoped_parts = array();

        foreach ( $parts as $part ) {
            $part = trim( $part );
            if ( empty( $part ) ) {
                continue;
            }

            // Don't scope :root — replace with scope class
            if ( preg_match( '/^:root\b/', $part ) ) {
                $part = preg_replace( '/^:root/', $scope, $part );
                $scoped_parts[] = $part;
                continue;
            }

            // Don't scope body/html — replace with scope class
            if ( preg_match( '/^(body|html)\b/i', $part ) ) {
                $part = preg_replace( '/^(body|html)/i', $scope, $part );
                $scoped_parts[] = $part;
                continue;
            }

            // Don't double-scope
            if ( strpos( $part, $scope ) === 0 ) {
                $scoped_parts[] = $part;
                continue;
            }

            // Prefix with scope
            $scoped_parts[] = $scope . ' ' . $part;
        }

        return implode( ', ', $scoped_parts );
    }

    /**
     * Read a CSS rule (selector + block) starting at position.
     */
    private static function read_rule( $css, $pos ) {
        $len = strlen( $css );

        // Find the opening brace
        $brace_pos = strpos( $css, '{', $pos );
        if ( $brace_pos === false ) {
            return null;
        }

        $selector = trim( substr( $css, $pos, $brace_pos - $pos ) );
        if ( empty( $selector ) ) {
            return null;
        }

        // Find matching closing brace
        $body_start = $brace_pos + 1;
        $depth = 1;
        $i = $body_start;
        while ( $i < $len && $depth > 0 ) {
            if ( $css[ $i ] === '{' ) {
                $depth++;
            } elseif ( $css[ $i ] === '}' ) {
                $depth--;
            }
            $i++;
        }

        $body = substr( $css, $body_start, $i - $body_start - 1 );

        return array(
            'selector' => $selector,
            'body'     => $body,
            'end'      => $i,
        );
    }

    /**
     * Read an @-rule starting at position.
     */
    private static function read_at_rule( $css, $pos ) {
        $len = strlen( $css );

        // Read the @-rule name
        $name_end = $pos;
        while ( $name_end < $len && ! ctype_space( $css[ $name_end ] ) && $css[ $name_end ] !== '{' && $css[ $name_end ] !== ';' ) {
            $name_end++;
        }
        $name = substr( $css, $pos, $name_end - $pos );

        // Check if it's a block rule or a statement rule (like @import)
        $brace_pos = strpos( $css, '{', $name_end );
        $semi_pos = strpos( $css, ';', $name_end );

        if ( $semi_pos !== false && ( $brace_pos === false || $semi_pos < $brace_pos ) ) {
            // Statement @-rule
            $raw = substr( $css, $pos, $semi_pos - $pos + 1 );
            return array(
                'name'    => $name,
                'prelude' => '',
                'body'    => '',
                'raw'     => $raw,
                'end'     => $semi_pos + 1,
            );
        }

        if ( $brace_pos === false ) {
            return array(
                'name'    => $name,
                'prelude' => '',
                'body'    => '',
                'raw'     => substr( $css, $pos ),
                'end'     => $len,
            );
        }

        $prelude = trim( substr( $css, $pos, $brace_pos - $pos ) );

        // Find matching closing brace
        $body_start = $brace_pos + 1;
        $depth = 1;
        $i = $body_start;
        while ( $i < $len && $depth > 0 ) {
            if ( $css[ $i ] === '{' ) {
                $depth++;
            } elseif ( $css[ $i ] === '}' ) {
                $depth--;
            }
            $i++;
        }

        $body = substr( $css, $body_start, $i - $body_start - 1 );

        return array(
            'name'    => $name,
            'prelude' => $prelude,
            'body'    => $body,
            'raw'     => substr( $css, $pos, $i - $pos ),
            'end'     => $i,
        );
    }

    /**
     * Check if an @-rule is conditional (content should be scoped).
     */
    private static function is_conditional_at_rule( $name ) {
        return in_array( $name, array( '@media', '@supports', '@layer', '@container' ), true );
    }
}

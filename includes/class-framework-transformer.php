<?php
/**
 * VibeDrop Framework Transformer
 *
 * Detects React/Vue/Svelte code and transforms it to run in the browser
 * without a build step. Rewrites imports to CDN globals, adds runtime
 * dependencies, and generates mount points.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_Framework_Transformer {

    /**
     * Known npm packages and their CDN globals/URLs.
     *
     * Format: 'package-name' => array(
     *   'global'  => 'WindowGlobalName',
     *   'cdn'     => 'https://unpkg.com/...',
     *   'css'     => 'https://...' (optional stylesheet),
     *   'exports' => array( 'named1', 'named2' ),  // common named exports
     * )
     */
    private static $cdn_map = array(
        // React ecosystem
        'react' => array(
            'global'  => 'React',
            'cdn'     => 'https://unpkg.com/react@18/umd/react.production.min.js',
            'exports' => array(
                'useState', 'useEffect', 'useRef', 'useMemo', 'useCallback',
                'useContext', 'useReducer', 'createContext', 'memo', 'forwardRef',
                'Fragment', 'Suspense', 'lazy', 'createElement', 'cloneElement',
                'Children', 'StrictMode',
            ),
        ),
        'react-dom' => array(
            'global'  => 'ReactDOM',
            'cdn'     => 'https://unpkg.com/react-dom@18/umd/react-dom.production.min.js',
            'exports' => array( 'createRoot', 'createPortal', 'flushSync' ),
        ),
        'react-dom/client' => array(
            'global'  => 'ReactDOM',
            'cdn'     => 'https://unpkg.com/react-dom@18/umd/react-dom.production.min.js',
            'exports' => array( 'createRoot', 'hydrateRoot' ),
        ),

        // UI Libraries
        'recharts' => array(
            'global'  => 'Recharts',
            'cdn'     => 'https://unpkg.com/recharts@2/umd/Recharts.js',
            'exports' => array(
                'BarChart', 'Bar', 'LineChart', 'Line', 'PieChart', 'Pie',
                'AreaChart', 'Area', 'XAxis', 'YAxis', 'CartesianGrid',
                'Tooltip', 'Legend', 'ResponsiveContainer', 'Cell',
                'RadarChart', 'Radar', 'PolarGrid', 'PolarAngleAxis',
            ),
        ),
        'framer-motion' => array(
            'global'  => 'FramerMotion',
            'cdn'     => 'https://unpkg.com/framer-motion@11/dist/framer-motion.js',
            'exports' => array(
                'motion', 'AnimatePresence', 'useAnimation', 'useMotionValue',
                'useTransform', 'useSpring', 'useInView',
            ),
        ),
        'lucide-react' => array(
            'global'  => 'LucideReact',
            'cdn'     => 'https://unpkg.com/lucide-react@latest/dist/umd/lucide-react.js',
            'exports' => array(), // Too many — handled dynamically
        ),
        '@heroicons/react/24/outline' => array(
            'global'  => 'HeroiconsOutline',
            'cdn'     => 'https://unpkg.com/@heroicons/react@2/24/outline/esm/index.js',
            'exports' => array(),
        ),

        // State management
        'zustand' => array(
            'global'  => 'zustand',
            'cdn'     => 'https://unpkg.com/zustand@4/umd/zustand.production.js',
            'exports' => array( 'create' ),
        ),

        // Date libraries
        'date-fns' => array(
            'global'  => 'dateFns',
            'cdn'     => 'https://unpkg.com/date-fns@3/cdn.min.js',
            'exports' => array( 'format', 'parseISO', 'addDays', 'subDays', 'isAfter', 'isBefore' ),
        ),

        // Vue
        'vue' => array(
            'global'  => 'Vue',
            'cdn'     => 'https://unpkg.com/vue@3/dist/vue.global.prod.js',
            'exports' => array(
                'createApp', 'ref', 'reactive', 'computed', 'watch', 'watchEffect',
                'onMounted', 'onUnmounted', 'nextTick', 'defineComponent',
            ),
        ),

        // Utility
        'axios' => array(
            'global'  => 'axios',
            'cdn'     => 'https://unpkg.com/axios@1/dist/axios.min.js',
            'exports' => array(),
        ),
        'lodash' => array(
            'global'  => '_',
            'cdn'     => 'https://unpkg.com/lodash@4/lodash.min.js',
            'exports' => array(),
        ),
        'clsx' => array(
            'global'  => null, // Inline polyfill
            'cdn'     => null,
            'polyfill' => 'function clsx() { return [].slice.call(arguments).flat().filter(Boolean).join(" "); }',
            'exports' => array( 'clsx' ),
        ),
        'classnames' => array(
            'global'  => null,
            'cdn'     => null,
            'polyfill' => 'function classNames() { return [].slice.call(arguments).flat().filter(Boolean).join(" "); }',
            'exports' => array( 'classNames' ),
        ),
    );

    /**
     * Detect if code is a framework component.
     *
     * @param string $code The pasted code.
     * @return string|false Framework name ('react', 'vue', 'svelte') or false.
     */
    public static function detect( $code ) {
        // Quick check: if it looks like a full HTML document, it's not a framework component
        if ( preg_match( '/^\s*<!DOCTYPE|^\s*<html/i', $code ) ) {
            // But check if it has embedded JSX in script tags
            if ( ! preg_match( '/import\s+.*from\s+[\'"]react[\'"]/', $code ) ) {
                return false;
            }
        }

        // React detection
        $react_signals = 0;
        if ( preg_match( '/import\s+.*from\s+[\'"]react[\'"]/', $code ) ) $react_signals += 3;
        if ( preg_match( '/import\s+.*from\s+[\'"]react-dom/', $code ) ) $react_signals += 3;
        if ( preg_match( '/\buse(State|Effect|Ref|Memo|Callback|Context|Reducer)\b/', $code ) ) $react_signals += 2;
        if ( preg_match( '/\bJSX\b|className\s*=\s*[{"\']/', $code ) ) $react_signals += 1;
        if ( preg_match( '/<\w+[^>]*\{[^}]+\}[^>]*>/', $code ) ) $react_signals += 1; // JSX expressions
        if ( preg_match( '/export\s+default\s+function\s+\w+/', $code ) ) $react_signals += 1;
        if ( preg_match( '/createRoot|ReactDOM\.render/', $code ) ) $react_signals += 2;

        if ( $react_signals >= 3 ) {
            return 'react';
        }

        // Vue detection
        $vue_signals = 0;
        if ( preg_match( '/import\s+.*from\s+[\'"]vue[\'"]/', $code ) ) $vue_signals += 3;
        if ( preg_match( '/createApp\s*\(/', $code ) ) $vue_signals += 2;
        if ( preg_match( '/<template>/', $code ) ) $vue_signals += 2;
        if ( preg_match( '/\bref\s*\(|reactive\s*\(|computed\s*\(/', $code ) && preg_match( '/from\s+[\'"]vue[\'"]/', $code ) ) $vue_signals += 2;
        if ( preg_match( '/v-if|v-for|v-model|v-bind|v-on|@click/', $code ) ) $vue_signals += 2;
        if ( preg_match( '/<script\s+setup>/', $code ) ) $vue_signals += 3;

        if ( $vue_signals >= 3 ) {
            return 'vue';
        }

        // Svelte detection
        $svelte_signals = 0;
        if ( preg_match( '/\$:\s*\w+/', $code ) && preg_match( '/<script>/', $code ) ) $svelte_signals += 2;
        if ( preg_match( '/\{#if\b|\{#each\b|\{#await\b/', $code ) ) $svelte_signals += 3;
        if ( preg_match( '/on:click|bind:value/', $code ) ) $svelte_signals += 2;
        if ( preg_match( '/import\s+.*from\s+[\'"]svelte/', $code ) ) $svelte_signals += 3;

        if ( $svelte_signals >= 3 ) {
            return 'svelte';
        }

        return false;
    }

    /**
     * Transform framework code to run in the browser.
     *
     * @param string $code      The raw framework code.
     * @param string $scope_id  The scope ID for the mount point.
     * @param string $framework The detected framework.
     * @return array {
     *     @type string[] $scripts    CDN script URLs to load.
     *     @type string[] $styles     CSS URLs to load.
     *     @type string   $inline_css Inline CSS to inject.
     *     @type string   $code       Transformed code ready for browser.
     * }
     */
    public static function transform( $code, $scope_id, $framework ) {
        switch ( $framework ) {
            case 'react':
                return self::transform_react( $code, $scope_id );
            case 'vue':
                return self::transform_vue( $code, $scope_id );
            case 'svelte':
                return self::transform_svelte_fallback( $code, $scope_id );
            default:
                return self::passthrough( $code, $scope_id );
        }
    }

    /**
     * Transform React/JSX code.
     */
    private static function transform_react( $code, $scope_id ) {
        $scripts = array();
        $styles = array();
        $polyfills = array();
        $global_destructures = array();

        // Always need React + ReactDOM + Babel Standalone
        $scripts[] = self::$cdn_map['react']['cdn'];
        $scripts[] = self::$cdn_map['react-dom']['cdn'];
        $scripts[] = 'https://unpkg.com/@babel/standalone/babel.min.js';

        // Find all imports and process them
        $processed_code = $code;

        // Match all import statements
        preg_match_all(
            '/^import\s+(?:(\w+)\s*,?\s*)?(?:\{([^}]*)\}\s*)?from\s+[\'"]([^\'"]+)[\'"];?\s*$/m',
            $code,
            $import_matches,
            PREG_SET_ORDER
        );

        foreach ( $import_matches as $match ) {
            $full_match = $match[0];
            $default_import = trim( $match[1] ?? '' );
            $named_imports = $match[2] ?? '';
            $package = $match[3];

            // Skip relative imports (./something)
            if ( strpos( $package, '.' ) === 0 ) {
                continue;
            }

            // Look up in CDN map
            $pkg_info = self::resolve_package( $package );

            if ( $pkg_info ) {
                // Add CDN script
                if ( ! empty( $pkg_info['cdn'] ) && ! in_array( $pkg_info['cdn'], $scripts, true ) ) {
                    $scripts[] = $pkg_info['cdn'];
                }

                // Add CSS if any
                if ( ! empty( $pkg_info['css'] ) ) {
                    $styles[] = $pkg_info['css'];
                }

                // Add polyfill if any
                if ( ! empty( $pkg_info['polyfill'] ) ) {
                    $polyfills[] = $pkg_info['polyfill'];
                }

                // Build replacement: destructure from global
                $replacement = '';
                $global = $pkg_info['global'];

                if ( $global ) {
                    if ( $default_import ) {
                        $replacement .= "const {$default_import} = window.{$global};\n";
                    }
                    if ( $named_imports ) {
                        $names = self::parse_named_imports( $named_imports );
                        $replacement .= "const { " . implode( ', ', $names ) . " } = window.{$global};\n";
                    }
                }

                $processed_code = str_replace( $full_match, trim( $replacement ), $processed_code );
            } else {
                // Unknown package — try unpkg as fallback
                $cdn_url = 'https://unpkg.com/' . $package;
                $scripts[] = $cdn_url;

                // Comment out the import with a note
                $safe_package = preg_quote( $package, '/' );
                $replacement = "// VibeDrop: loaded {$package} via CDN — access it via window global";
                $processed_code = str_replace( $full_match, $replacement, $processed_code );
            }
        }

        // Remove any "import React from 'react'" style imports that we already handled
        // (catch edge cases the regex above might miss)
        $processed_code = preg_replace( '/^import\s+React\b.*?;\s*$/m', '', $processed_code );

        // Detect the main component name
        $component_name = self::detect_component_name( $processed_code );

        // Add polyfills at the top
        $polyfill_code = '';
        if ( ! empty( $polyfills ) ) {
            $polyfill_code = implode( "\n", $polyfills ) . "\n\n";
        }

        // Ensure there's a render call
        $has_render = preg_match( '/createRoot|ReactDOM\.render|\.render\s*\(/', $processed_code );
        $render_code = '';
        if ( ! $has_render && $component_name ) {
            $root_id = $scope_id . '-root';
            $render_code = "\n\n// VibeDrop: auto-generated mount\n";
            $render_code .= "const _vdContainer = document.getElementById('{$root_id}');\n";
            $render_code .= "if (_vdContainer) {\n";
            $render_code .= "    const _vdRoot = ReactDOM.createRoot(_vdContainer);\n";
            $render_code .= "    _vdRoot.render(React.createElement({$component_name}));\n";
            $render_code .= "}\n";
        }

        return array(
            'scripts'    => $scripts,
            'styles'     => $styles,
            'inline_css' => '',
            'code'       => $polyfill_code . $processed_code . $render_code,
        );
    }

    /**
     * Transform Vue code (SFC or composition API).
     */
    private static function transform_vue( $code, $scope_id ) {
        $scripts = array( self::$cdn_map['vue']['cdn'] );
        $styles = array();
        $root_id = $scope_id . '-root';

        // Check if it's a Vue SFC (has <template>)
        $is_sfc = preg_match( '/<template>/', $code );

        if ( $is_sfc ) {
            // Extract template, script, and style sections
            $template = '';
            $script_content = '';
            $style_content = '';

            if ( preg_match( '/<template>(.*?)<\/template>/s', $code, $m ) ) {
                $template = trim( $m[1] );
            }
            if ( preg_match( '/<script(?:\s+setup)?>(.* ?)<\/script>/s', $code, $m ) ) {
                $script_content = trim( $m[1] );
            }
            if ( preg_match( '/<style[^>]*>(.*?)<\/style>/s', $code, $m ) ) {
                $style_content = trim( $m[1] );
            }

            // Rewrite imports
            $script_content = self::rewrite_vue_imports( $script_content, $scripts );

            // Build Vue app code
            $vue_code = "const { createApp, ref, reactive, computed, watch, watchEffect, onMounted, onUnmounted, nextTick } = Vue;\n\n";
            $vue_code .= $script_content . "\n\n";
            $vue_code .= "const _vdApp = createApp({\n";
            $vue_code .= "    template: `{$template}`,\n";
            $vue_code .= "    setup() {\n";
            $vue_code .= "        // Re-export all reactive state\n";
            $vue_code .= "        return {};\n";
            $vue_code .= "    }\n";
            $vue_code .= "});\n";
            $vue_code .= "_vdApp.mount('#" . $root_id . "');\n";

            return array(
                'scripts'    => $scripts,
                'styles'     => $styles,
                'inline_css' => $style_content,
                'code'       => $vue_code,
            );
        }

        // Composition API / plain JS with Vue
        $processed = self::rewrite_vue_imports( $code, $scripts );

        // Ensure mount call exists
        if ( ! preg_match( '/\.mount\s*\(/', $processed ) ) {
            $processed .= "\n\n// VibeDrop: auto-mount\n";
            $processed .= "app.mount('#" . $root_id . "');\n";
        }

        return array(
            'scripts'    => $scripts,
            'styles'     => $styles,
            'inline_css' => '',
            'code'       => $processed,
        );
    }

    /**
     * Svelte can't easily run in the browser without compilation.
     * Provide a helpful fallback message.
     */
    private static function transform_svelte_fallback( $code, $scope_id ) {
        $message = '<div style="padding: 24px; background: #fef3c7; border: 1px solid #f59e0b; border-radius: 8px; font-family: system-ui;">';
        $message .= '<h3 style="margin: 0 0 8px;">Svelte Component Detected</h3>';
        $message .= '<p style="margin: 0; color: #92400e;">Svelte requires compilation and cannot run directly in the browser. ';
        $message .= 'To use this component:</p>';
        $message .= '<ol style="color: #92400e; margin: 8px 0;">';
        $message .= '<li>Run <code>npm run build</code> in your Svelte project</li>';
        $message .= '<li>Copy the contents of <code>dist/index.html</code></li>';
        $message .= '<li>Paste the built HTML here instead</li>';
        $message .= '</ol></div>';

        return array(
            'scripts'    => array(),
            'styles'     => array(),
            'inline_css' => '',
            'code'       => '',
            'markup_override' => $message,
        );
    }

    /**
     * Passthrough for unrecognized frameworks.
     */
    private static function passthrough( $code, $scope_id ) {
        return array(
            'scripts'    => array(),
            'styles'     => array(),
            'inline_css' => '',
            'code'       => $code,
        );
    }

    // ─── Helper Methods ─────────────────────────────────

    /**
     * Resolve a package name to CDN info.
     * Handles scoped packages and subpaths.
     */
    private static function resolve_package( $package ) {
        // Direct match
        if ( isset( self::$cdn_map[ $package ] ) ) {
            return self::$cdn_map[ $package ];
        }

        // Try base package (e.g., 'react-dom/client' → 'react-dom')
        $base = explode( '/', $package );
        if ( $base[0][0] === '@' && count( $base ) >= 2 ) {
            // Scoped package: @scope/name or @scope/name/subpath
            $base_name = $base[0] . '/' . $base[1];
        } else {
            $base_name = $base[0];
        }

        if ( isset( self::$cdn_map[ $base_name ] ) ) {
            return self::$cdn_map[ $base_name ];
        }

        return null;
    }

    /**
     * Parse named imports string into array of import names.
     * Handles aliased imports like "useState as myState".
     */
    private static function parse_named_imports( $str ) {
        $names = array();
        $parts = explode( ',', $str );
        foreach ( $parts as $part ) {
            $part = trim( $part );
            if ( empty( $part ) ) continue;

            // Handle "original as alias"
            if ( preg_match( '/^(\w+)\s+as\s+(\w+)$/', $part, $m ) ) {
                $names[] = $m[1] . ': ' . $m[2];
            } else {
                $names[] = $part;
            }
        }
        return $names;
    }

    /**
     * Detect the main component name from code.
     * Looks for: export default function X, function X, const X = () =>, etc.
     */
    private static function detect_component_name( $code ) {
        // export default function ComponentName
        if ( preg_match( '/export\s+default\s+function\s+(\w+)/', $code, $m ) ) {
            return $m[1];
        }

        // function ComponentName (PascalCase)
        if ( preg_match( '/^function\s+([A-Z]\w+)/m', $code, $m ) ) {
            return $m[1];
        }

        // const ComponentName = () => or const ComponentName = function
        if ( preg_match( '/(?:const|let|var)\s+([A-Z]\w+)\s*=\s*(?:\([^)]*\)\s*=>|function)/', $code, $m ) ) {
            return $m[1];
        }

        // export default ComponentName (already defined)
        if ( preg_match( '/export\s+default\s+([A-Z]\w+)\s*;/', $code, $m ) ) {
            return $m[1];
        }

        return null;
    }

    /**
     * Rewrite Vue imports to use CDN globals.
     */
    private static function rewrite_vue_imports( $code, &$scripts ) {
        // Remove vue imports (already loaded via CDN)
        $code = preg_replace( '/^import\s+.*from\s+[\'"]vue[\'"];?\s*$/m', '', $code );

        // Process other imports
        preg_match_all(
            '/^import\s+(?:(\w+)\s*,?\s*)?(?:\{([^}]*)\}\s*)?from\s+[\'"]([^\'"]+)[\'"];?\s*$/m',
            $code,
            $matches,
            PREG_SET_ORDER
        );

        foreach ( $matches as $match ) {
            $package = $match[3];
            if ( $package === 'vue' ) continue;

            $pkg_info = self::resolve_package( $package );
            if ( $pkg_info && ! empty( $pkg_info['cdn'] ) ) {
                $scripts[] = $pkg_info['cdn'];
            }

            // Remove the import line
            $code = str_replace( $match[0], '// VibeDrop: ' . $package . ' loaded via CDN', $code );
        }

        return $code;
    }

    /**
     * Get info about the detected framework for admin display.
     *
     * @param string $code      The pasted code.
     * @param string $framework The detected framework.
     * @return array Display info.
     */
    public static function get_detection_info( $code, $framework ) {
        $info = array(
            'framework'    => $framework,
            'display_name' => ucfirst( $framework ),
            'imports'      => array(),
            'cdn_count'    => 0,
            'warnings'     => array(),
        );

        // Find all imports
        preg_match_all( '/from\s+[\'"]([^\'"]+)[\'"]/', $code, $matches );
        $packages = array_unique( $matches[1] );

        foreach ( $packages as $pkg ) {
            if ( strpos( $pkg, '.' ) === 0 ) {
                $info['warnings'][] = "Relative import '{$pkg}' — this file must be included in your code.";
                continue;
            }

            $resolved = self::resolve_package( $pkg );
            $info['imports'][] = array(
                'package'  => $pkg,
                'resolved' => $resolved !== null,
                'cdn'      => $resolved ? ( $resolved['cdn'] ?? 'polyfill' ) : null,
            );

            if ( $resolved ) {
                $info['cdn_count']++;
            } else {
                $info['warnings'][] = "Package '{$pkg}' not in CDN map — will try unpkg.com fallback.";
            }
        }

        if ( $framework === 'svelte' ) {
            $info['warnings'][] = 'Svelte requires a build step. Please paste the compiled output instead.';
        }

        return $info;
    }
}

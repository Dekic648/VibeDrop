<?php
/**
 * VibeDrop JS Wrapper
 *
 * Wraps user JavaScript in a scoped closure so DOM queries
 * are confined to the snippet container.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class VibeDrop_JS_Wrapper {

    /**
     * Wrap a JS block in a scoped IIFE.
     *
     * Rewrites common global DOM queries to be scoped within the
     * snippet container. This prevents the vibe-coded JS from
     * accidentally grabbing elements outside its container.
     *
     * @param string $js    The raw JavaScript code.
     * @param string $scope The scope selector, e.g. ".vibedrop-42".
     * @return string The wrapped JavaScript.
     */
    public static function wrap( $js, $scope ) {
        if ( empty( $js ) ) {
            return '';
        }

        // Escape the scope for use in JS string
        $scope_escaped = addslashes( $scope );

        return <<<JSEOF
(function() {
    'use strict';
    var _vdRoot = document.querySelector('{$scope_escaped}');
    if (!_vdRoot) return;

    // Scoped query helpers — user code can use these or the rewrites below
    var _vdQuery = function(sel) { return _vdRoot.querySelector(sel); };
    var _vdQueryAll = function(sel) { return _vdRoot.querySelectorAll(sel); };
    var _vdById = function(id) { return _vdRoot.querySelector('#' + id); };

    // Store original methods
    var _origQS = document.querySelector.bind(document);
    var _origQSA = document.querySelectorAll.bind(document);
    var _origById = document.getElementById.bind(document);

    // Temporarily override global queries to scope them
    document.querySelector = function(sel) {
        var result = _vdRoot.querySelector(sel);
        return result !== null ? result : _origQS(sel);
    };
    document.querySelectorAll = function(sel) {
        var result = _vdRoot.querySelectorAll(sel);
        return result.length > 0 ? result : _origQSA(sel);
    };
    document.getElementById = function(id) {
        var result = _vdRoot.querySelector('#' + id);
        return result !== null ? result : _origById(id);
    };

    try {
{$js}
    } finally {
        // Restore original methods
        document.querySelector = _origQS;
        document.querySelectorAll = _origQSA;
        document.getElementById = _origById;
    }
})();
JSEOF;
    }
}

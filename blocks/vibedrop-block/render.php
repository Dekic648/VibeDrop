<?php
/**
 * VibeDrop Block — Server-side render.
 *
 * Uses the same parsing/scoping engine as the shortcode,
 * but rendered directly as a Gutenberg block.
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Block inner content (empty for dynamic blocks).
 * @var WP_Block $block      Block instance.
 */

if ( empty( $attributes['html'] ) ) {
    return '';
}

$html       = $attributes['html'];
$style_mode = $attributes['styleMode'] ?? 'blend';
$label      = $attributes['label'] ?? '';

// Generate a unique scope ID from the HTML content hash
$scope_id = 'vibedrop-b' . substr( md5( $html ), 0, 8 );

// Render using the existing engine
$rendered = VibeDrop_Shortcode::render_html( $html, $scope_id, $style_mode );

// Wrap in block wrapper for WP spacing/alignment support
$wrapper_attributes = get_block_wrapper_attributes( array(
    'class'            => 'vibedrop-block-wrap',
    'data-vibedrop-label' => esc_attr( $label ),
) );

printf(
    '<div %1$s>%2$s</div>',
    $wrapper_attributes,
    $rendered
);

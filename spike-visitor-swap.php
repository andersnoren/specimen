<?php
/**
 * SPIKE (not for release): tests swapping a selection's global styles client-side.
 *
 * - GET /wp-json/style-variation-switcher/v1/styles?style=&color=&typography=
 *   returns the global styles CSS, font faces and diagnostics for that selection.
 * - ?svs_spike=1&svs_style=&svs_color=&svs_typography= on any front-end page
 *   renders the page server-side with that selection, for anyone. Comparison only.
 */

defined( 'ABSPATH' ) || exit;

if ( isset( $_GET['svs_spike'] ) && ! is_admin() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	Style_Variation_Switcher::$forced = array(
		'style'      => isset( $_GET['svs_style'] ) ? wp_unslash( $_GET['svs_style'] ) : '', // phpcs:ignore
		'color'      => isset( $_GET['svs_color'] ) ? wp_unslash( $_GET['svs_color'] ) : '', // phpcs:ignore
		'typography' => isset( $_GET['svs_typography'] ) ? wp_unslash( $_GET['svs_typography'] ) : '', // phpcs:ignore
	);
}

// Spike only: preview another installed theme for this request, so themes can be compared without switching the site's theme.
if ( ! empty( $_GET['svs_theme'] ) && ! is_admin() ) { // phpcs:ignore
	$svs_spike_theme = sanitize_key( wp_unslash( $_GET['svs_theme'] ) ); // phpcs:ignore
	if ( wp_get_theme( $svs_spike_theme )->exists() ) {
		add_filter( 'stylesheet', fn() => $svs_spike_theme );
		add_filter( 'template', fn() => wp_get_theme( $svs_spike_theme )->get_template() );
	}
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'style-variation-switcher/v1',
			'/styles',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => 'svs_spike_styles',
			)
		);
	}
);

function svs_spike_styles( WP_REST_Request $request ) {
	$start = microtime( true );

	Style_Variation_Switcher::$forced = array(
		'style'      => (string) $request->get_param( 'style' ),
		'color'      => (string) $request->get_param( 'color' ),
		'typography' => (string) $request->get_param( 'typography' ),
	);
	wp_clean_theme_json_cache();
	$selection = Style_Variation_Switcher::validate_selection( Style_Variation_Switcher::$forced );

	// Same order as wp_enqueue_global_styles(): base styles without block nodes, Customizer CSS, global styles custom CSS, then every block's styles.
	add_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );
	$css = wp_get_global_stylesheet();
	remove_filter( 'wp_theme_json_get_style_nodes', 'wp_filter_out_block_nodes' );

	$custom_css = trim( wp_get_custom_css() );
	if ( $custom_css ) {
		$css .= "\n" . $custom_css;
	}
	$css .= wp_get_global_stylesheet( array( 'custom-css' ) );

	$tree   = WP_Theme_JSON_Resolver::resolve_theme_file_uris( WP_Theme_JSON_Resolver::get_merged_data() );
	$blocks = array();
	foreach ( $tree->get_styles_block_nodes() as $metadata ) {
		$name = isset( $metadata['name'] ) ? $metadata['name'] : ( ! empty( $metadata['path'] ) ? wp_get_block_name_from_theme_json_path( $metadata['path'] ) : '' );
		$block_css = $tree->get_styles_for_block( $metadata );
		if ( $block_css ) {
			$blocks[] = array(
				'block' => $name,
				'css'   => $block_css,
			);
		}
	}

	// Block style variation data per block, so the client can tell which instance styles would change.
	$raw        = $tree->get_raw_data();
	$variations = array();
	foreach ( isset( $raw['styles']['blocks'] ) ? $raw['styles']['blocks'] : array() as $block => $block_data ) {
		if ( ! empty( $block_data['variations'] ) ) {
			foreach ( $block_data['variations'] as $variation => $data ) {
				$variations[ $block ][ $variation ] = md5( wp_json_encode( $data ) );
			}
		}
	}

	// Block style variation instances on the page ("is-style-{variation}--{n}", with a block name hint from the client).
	// Core generates their CSS while each block renders, so regenerate it for the selection and rename the instance class to the page's.
	$instances = array();
	foreach ( array_filter( explode( ',', (string) $request->get_param( 'instances' ) ) ) as $item ) {
		list( $hint, $instance ) = array_pad( explode( '|', $item ), 2, '' );
		$instance = sanitize_html_class( $instance );
		if ( ! preg_match( '/^(.+)--\d+$/', $instance, $match ) ) {
			continue;
		}
		$variation = $match[1];
		$block     = '';
		foreach ( $variations as $block_name => $block_variations ) {
			if ( isset( $block_variations[ $variation ] ) && ( ! $block || $block_name === $hint ) ) {
				$block = $block_name;
			}
		}
		if ( ! $block ) {
			continue;
		}
		global $wp_styles;
		$original_styles = $wp_styles;
		$wp_styles       = new WP_Styles(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$parsed          = wp_render_block_style_variation_support_styles(
			array(
				'blockName' => $block,
				'attrs'     => array( 'className' => 'is-style-' . $variation ),
			)
		);
		$after           = (array) $wp_styles->get_data( 'block-style-variation-styles', 'after' );
		$wp_styles       = $original_styles; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( preg_match( '/is-style-(' . preg_quote( $variation, '/' ) . '--\d+)/', $parsed['attrs']['className'], $generated ) ) {
			$instances[ $instance ] = str_replace( 'is-style-' . $generated[1], 'is-style-' . $instance, implode( "\n", $after ) );
		}
	}

	// Inline styles that themes and plugins build from the global styles (like Hemingway Blocks' heading styles): run the
	// enqueue hooks with and without the selection, and return the inline styles that differ. The client replaces those.
	$selected_inline = svs_spike_collect_inline();
	$forced          = Style_Variation_Switcher::$forced;
	Style_Variation_Switcher::$forced = array();
	wp_clean_theme_json_cache();
	$default_inline = svs_spike_collect_inline();
	Style_Variation_Switcher::$forced = $forced;
	wp_clean_theme_json_cache();
	$inline = array();
	foreach ( $selected_inline as $handle => $handle_css ) {
		if ( ! isset( $default_inline[ $handle ] ) || $default_inline[ $handle ] !== $handle_css ) {
			$inline[ $handle ] = $handle_css;
		}
	}

	ob_start();
	wp_print_font_faces();
	$fonts = ob_get_clean();

	Style_Variation_Switcher::$forced = null;
	wp_clean_theme_json_cache();

	return rest_ensure_response(
		array(
			'selection'  => $selection,
			'css'        => $css,
			'blocks'     => $blocks,
			'fonts'      => $fonts,
			'inline'     => $inline,
			'instances'  => $instances,
			'variations' => $variations,
			'ms'         => round( ( microtime( true ) - $start ) * 1000 ),
		)
	);
}

function svs_spike_collect_inline() {
	global $wp_styles;
	$original_styles = $wp_styles;
	$wp_styles       = new WP_Styles(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	do_action( 'wp_enqueue_scripts' );
	do_action( 'enqueue_block_assets' );
	$inline = array();
	foreach ( $wp_styles->registered as $handle => $dependency ) {
		if ( in_array( $handle, array( 'global-styles', 'block-style-variation-styles', 'core-block-supports' ), true ) ) {
			continue;
		}
		$after = $wp_styles->get_data( $handle, 'after' );
		if ( $after ) {
			$inline[ $handle ] = implode( "\n", (array) $after );
		}
	}
	$wp_styles = $original_styles; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	return $inline;
}

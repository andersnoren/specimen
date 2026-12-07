<?php
/**
 * The active theme's style variations, grouped the way the Site Editor groups them.
 *
 * @package Style_Variation_Switcher
 */

namespace Anders_Noren\Style_Variation_Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, groups and validates the theme's style variations, and provides their preview data.
 */
final class Variations {

	/**
	 * Groups, in the order the variations are merged over the theme.
	 * Like the Site Editor: a full style first, then color and typography presets on top.
	 */
	const GROUPS = array( 'style', 'color', 'typography' );

	/**
	 * Variations by group and slug.
	 *
	 * @var array|null
	 */
	private static $variations = null;

	/**
	 * Guards against recursion while the variations are read.
	 *
	 * @var bool
	 */
	private static $reading = false;

	/**
	 * Whether the variations are being read right now.
	 *
	 * @return bool
	 */
	public static function is_reading() {
		return self::$reading;
	}

	/**
	 * The theme's style variations, sorted into full styles, color presets and typography presets the way the Site Editor does.
	 *
	 * @return array Variations by group and slug, each with a title and theme.json data.
	 */
	public static function get() {
		if ( null !== self::$variations ) {
			return self::$variations;
		}
		self::$reading    = true;
		self::$variations = array_fill_keys( self::GROUPS, array() );

		// Register the theme's block style variation partials first, like the resolver does. Otherwise, when the variations
		// are read before the theme data, their styles inside the presets are sanitized away.
		wp_register_block_style_variations_from_theme_json_partials( \WP_Theme_JSON_Resolver::get_style_variations( 'block' ) );

		foreach ( \WP_Theme_JSON_Resolver::get_style_variations() as $variation ) {
			$title = isset( $variation['title'] ) ? $variation['title'] : '';
			$data  = self::unwrap_origins( $variation );
			unset( $data['title'], $data['description'], $data['slug'] );
			if ( self::has_only_properties( $data, array( 'color' ) ) ) {
				$group = 'color';
			} elseif ( self::has_only_properties( $data, array( 'typography' ) ) ) {
				$group = 'typography';
			} else {
				$group = 'style';
			}
			self::$variations[ $group ][ sanitize_title( $title ) ] = array(
				'title' => $title,
				'data'  => $data,
			);
		}
		self::$reading = false;
		return self::$variations;
	}

	/**
	 * A selection with a variation slug per group, keeping only slugs that exist in the theme.
	 *
	 * @param mixed $input Slugs keyed by group.
	 * @return array Slugs keyed by group, empty for the theme's own styles.
	 */
	public static function validate( $input ) {
		$selection  = array_fill_keys( self::GROUPS, '' );
		$variations = self::get();
		if ( ! is_array( $input ) ) {
			return $selection;
		}
		foreach ( self::GROUPS as $group ) {
			$slug = isset( $input[ $group ] ) && is_string( $input[ $group ] ) ? sanitize_title( $input[ $group ] ) : '';
			if ( $slug && isset( $variations[ $group ][ $slug ] ) ) {
				$selection[ $group ] = $slug;
			}
		}
		return $selection;
	}

	/**
	 * The theme's own theme.json (child theme first), for the swatches and font names of the Default options.
	 * Read from the file, so the resolver's cached data isn't touched.
	 *
	 * @return array
	 */
	public static function get_theme_defaults() {
		$file = get_theme_file_path( 'theme.json' );
		$data = is_readable( $file ) ? wp_json_file_decode( $file, array( 'associative' => true ) ) : array();
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Swatches for a variation: the first five palette colors.
	 *
	 * @param array $data Theme.json data.
	 * @return string[]
	 */
	public static function get_swatches( $data ) {
		$palette = isset( $data['settings']['color']['palette'] ) ? $data['settings']['color']['palette'] : array();
		return array_slice( wp_list_pluck( $palette, 'color' ), 0, 5 );
	}

	/**
	 * Font family names in a variation.
	 *
	 * @param array $data Theme.json data.
	 * @return string[]
	 */
	public static function get_font_names( $data ) {
		$families = isset( $data['settings']['typography']['fontFamilies'] ) ? $data['settings']['typography']['fontFamilies'] : array();
		return array_values( array_unique( array_filter( wp_list_pluck( $families, 'name' ) ) ) );
	}

	/**
	 * Get_style_variations() returns presets keyed by origin ({"theme": [...]}). Unwrap them, so the data can be merged as theme.json again.
	 *
	 * @param mixed $data Variation data.
	 * @return mixed
	 */
	private static function unwrap_origins( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		if ( 1 === count( $data ) && isset( $data['theme'] ) && is_array( $data['theme'] ) && array_is_list( $data['theme'] ) ) {
			return $data['theme'];
		}
		foreach ( $data as $key => $value ) {
			$data[ $key ] = self::unwrap_origins( $value );
		}
		return $data;
	}

	/**
	 * Like isVariationWithProperties() in the Site Editor: true if every setting and style in the variation sits under one of the given keys.
	 *
	 * @param array    $data       Variation data.
	 * @param string[] $properties Keys.
	 * @return bool
	 */
	private static function has_only_properties( $data, $properties ) {
		$content = $data;
		unset( $content['version'], $content['$schema'] );
		return ! empty( $content ) && self::filter_by_properties( $content, $properties ) == $content; // phpcs:ignore Universal.Operators.StrictComparisons
	}

	/**
	 * The parts of the data that sit under one of the given keys, at any depth.
	 *
	 * @param array    $data       Variation data.
	 * @param string[] $properties Keys.
	 * @return array
	 */
	private static function filter_by_properties( $data, $properties ) {
		$filtered = array();
		foreach ( $data as $key => $value ) {
			if ( in_array( $key, $properties, true ) ) {
				$filtered[ $key ] = $value;
			} elseif ( is_array( $value ) && ! array_is_list( $value ) ) {
				$child = self::filter_by_properties( $value, $properties );
				if ( ! empty( $child ) ) {
					$filtered[ $key ] = $child;
				}
			}
		}
		return $filtered;
	}
}

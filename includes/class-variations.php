<?php
/**
 * The active theme's style variations, grouped the way the Site Editor groups them.
 *
 * @package Specimen
 */

namespace Anders_Noren\Specimen;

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
	 * The styles of the theme's theme.json files, as JSON. Set by get_theme_defaults().
	 *
	 * @var string
	 */
	private static $theme_styles = '';

	/**
	 * The styles of the theme's theme.json files, the child theme's over the parent's.
	 *
	 * @var array
	 */
	private static $theme_style_data = array();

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

		// The file each variation came from, for the developer tools. WordPress doesn't keep it, so the files are
		// listed the way it lists them; if the counts differ, no files are given.
		$list  = \WP_Theme_JSON_Resolver::get_style_variations();
		$files = self::get_variation_files();
		$files = count( $files ) === count( $list ) ? $files : array();

		foreach ( $list as $index => $variation ) {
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
			// Two variations in a group can share a title. Number the later ones, in file order, so both can be picked.
			$base = sanitize_title( $title );
			$base = '' !== $base ? $base : $group;
			$slug = $base;
			for ( $i = 2; isset( self::$variations[ $group ][ $slug ] ); $i++ ) {
				$slug = $base . '-' . $i;
			}
			self::$variations[ $group ][ $slug ] = array(
				'title' => $title,
				'data'  => $data,
				'file'  => isset( $files[ $index ] ) ? $files[ $index ] : '',
			);
		}
		self::$reading = false;

		/**
		 * Filters the theme's style variations that the switcher offers, to hide some or change their order. A
		 * variation left out can't be picked, in the switcher or through a page address.
		 *
		 * @param array  $variations Variations by group ("style", "color" and "typography"), each keyed by slug, with
		 *                           "title", "data" (its theme.json data) and "file" (its full path, or empty).
		 * @param string $stylesheet The active theme's stylesheet.
		 */
		$filtered         = apply_filters( 'specimen_variations', self::$variations, get_stylesheet() );
		self::$variations = array_fill_keys( self::GROUPS, array() );
		foreach ( self::GROUPS as $group ) {
			if ( isset( $filtered[ $group ] ) && is_array( $filtered[ $group ] ) ) {
				self::$variations[ $group ] = array_filter(
					$filtered[ $group ],
					function ( $variation ) {
						return isset( $variation['title'], $variation['data'] ) && is_array( $variation['data'] );
					}
				);
			}
		}
		return self::$variations;
	}

	/**
	 * The theme's style variation files, in the order WordPress reads them (WP_Theme_JSON_Resolver::
	 * get_style_variations()): the child theme's and the parent's styles folders, a child's file replacing the
	 * parent's of the same name, sorted by path, without block style partials.
	 *
	 * @return string[] Full paths.
	 */
	private static function get_variation_files() {
		$folders = array_unique( array( get_stylesheet_directory() . '/styles', get_template_directory() . '/styles' ) );
		$files   = array();
		$names   = array();
		foreach ( $folders as $folder ) {
			if ( ! is_dir( $folder ) ) {
				continue;
			}
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $folder ) );
			$found    = array();
			foreach ( new \RegexIterator( $iterator, '/^.+\.json$/i', \RecursiveRegexIterator::GET_MATCH ) as $path => $match ) {
				if ( ! isset( $names[ basename( $path ) ] ) ) {
					$found[ $path ] = true;
				}
			}
			foreach ( array_keys( $found ) as $path ) {
				$names[ basename( $path ) ] = true;
			}
			$files += $found;
		}
		ksort( $files );
		$list = array();
		foreach ( array_keys( $files ) as $path ) {
			// A file that doesn't parse counts as empty, like in WordPress, which lists it as an empty style.
			$decoded = wp_json_file_decode( $path, array( 'associative' => true ) );
			if ( ! is_array( $decoded ) || ! isset( $decoded['blockTypes'] ) ) {
				$list[] = $path;
			}
		}
		return $list;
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
	 * The theme's own palette, fonts and font choices, for the swatches and font preview of the Default options. Each
	 * comes from the child theme's theme.json if it has it, and from the parent theme's otherwise. Read from the files,
	 * so the resolver's cached data isn't touched.
	 *
	 * @return array Theme.json data.
	 */
	public static function get_theme_defaults() {
		static $defaults = null;
		if ( null !== $defaults ) {
			return $defaults;
		}
		$paths = array(
			array( 'settings', 'color', 'palette' ),
			array( 'settings', 'typography', 'fontFamilies' ),
			array( 'styles', 'typography', 'fontFamily' ),
			array( 'styles', 'elements', 'heading', 'typography', 'fontFamily' ),
			array( 'styles', 'elements', 'h1', 'typography', 'fontFamily' ),
			array( 'styles', 'color', 'background' ),
			array( 'styles', 'color', 'text' ),
			array( 'styles', 'elements', 'link', 'color', 'text' ),
			array( 'styles', 'elements', 'button', 'color', 'background' ),
			array( 'styles', 'elements', 'heading', 'color', 'text' ),
			array( 'styles', 'elements', 'h1', 'color', 'text' ),
		);
		$files = array_unique( array( get_stylesheet_directory() . '/theme.json', get_template_directory() . '/theme.json' ) );
		$data  = array();
		foreach ( $files as $file ) {
			$decoded = is_readable( $file ) ? wp_json_file_decode( $file, array( 'associative' => true ) ) : array();
			$data[]  = is_array( $decoded ) ? $decoded : array();
		}
		self::$theme_styles     = '';
		self::$theme_style_data = array();
		foreach ( $data as $theme_json ) {
			$styles                 = isset( $theme_json['styles'] ) && is_array( $theme_json['styles'] ) ? $theme_json['styles'] : array();
			self::$theme_styles    .= wp_json_encode( $styles );
			self::$theme_style_data = array_replace_recursive( $styles, self::$theme_style_data );
		}
		$defaults = array();
		foreach ( $paths as $path ) {
			foreach ( $data as $theme_json ) {
				$value = _wp_array_get( $theme_json, $path, null );
				if ( null !== $value ) {
					_wp_array_set( $defaults, $path, $value );
					break;
				}
			}
		}
		return $defaults;
	}

	/**
	 * The theme's styles with a variation's over them, and the palette its colors refer to: the variation's, then
	 * the theme's. Read from the files, like the theme's defaults.
	 *
	 * @param array $data Theme.json data of a variation, or the theme's defaults.
	 * @return array With "styles" and "palette".
	 */
	public static function get_merged_styles( $data ) {
		$theme  = self::get_theme_defaults();
		$styles = isset( $data['styles'] ) && is_array( $data['styles'] ) ? $data['styles'] : array();
		return array(
			'styles'  => array_replace_recursive( self::$theme_style_data, $styles ),
			'palette' => array_merge(
				isset( $data['settings']['color']['palette'] ) ? (array) $data['settings']['color']['palette'] : array(),
				(array) _wp_array_get( $theme, array( 'settings', 'color', 'palette' ), array() )
			),
		);
	}

	/**
	 * A color reference as a CSS value, looked up in a palette. See resolve_color().
	 *
	 * @param mixed $value   The reference or value.
	 * @param array $palette Colors to look references up in.
	 * @return string The color, or an empty string.
	 */
	public static function get_color( $value, $palette ) {
		return self::resolve_color( $value, $palette );
	}

	/**
	 * The styles of the theme's theme.json files (the child theme's and the parent's), as JSON, to look up which
	 * presets they use.
	 *
	 * @return string
	 */
	private static function get_theme_styles() {
		self::get_theme_defaults();
		return self::$theme_styles;
	}

	/**
	 * What a full style's preview card needs: its background and text colors, its heading font, and two more of
	 * its colors. What the style leaves out comes from the theme.
	 *
	 * @param array $data Theme.json data of a variation, or the theme's defaults.
	 * @return array With "background", "text", "heading" (CSS values, or empty strings) and "dots" (colors).
	 */
	public static function get_style_preview( $data ) {
		$theme   = self::get_theme_defaults();
		$palette = array_merge(
			isset( $data['settings']['color']['palette'] ) ? (array) $data['settings']['color']['palette'] : array(),
			isset( $theme['settings']['color']['palette'] ) ? (array) $theme['settings']['color']['palette'] : array()
		);

		$background = self::resolve_color( _wp_array_get( $data, array( 'styles', 'color', 'background' ), _wp_array_get( $theme, array( 'styles', 'color', 'background' ), '' ) ), $palette );
		$text       = self::resolve_color( _wp_array_get( $data, array( 'styles', 'color', 'text' ), _wp_array_get( $theme, array( 'styles', 'color', 'text' ), '' ) ), $palette );

		// Two of the style's own colors that aren't its background or text, like the dots on the Site Editor's cards.
		$own  = isset( $data['settings']['color']['palette'] ) ? (array) $data['settings']['color']['palette'] : (array) _wp_array_get( $theme, array( 'settings', 'color', 'palette' ), array() );
		$dots = array();
		foreach ( wp_list_pluck( $own, 'color' ) as $color ) {
			if ( is_string( $color ) && ! in_array( strtolower( $color ), array_map( 'strtolower', array_merge( array( $background, $text ), $dots ) ), true ) ) {
				$dots[] = $color;
			}
			if ( 2 === count( $dots ) ) {
				break;
			}
		}

		return array(
			'background' => $background,
			'text'       => $text,
			'heading'    => self::get_font_preview( $data )['heading'],
			'dots'       => $dots,
		);
	}

	/**
	 * A color reference, like "var:preset|color|base" or "var(--wp--preset--color--base)", as a CSS value. Values
	 * that aren't references are used as they are.
	 *
	 * @param mixed $value   The reference or value.
	 * @param array $palette Colors to look references up in, first match wins.
	 * @return string The color, or an empty string.
	 */
	private static function resolve_color( $value, $palette ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return '';
		}
		if ( ! preg_match( '/^var(?::preset\|color\||\(--wp--preset--color--)([a-z0-9-]+)\)?$/', $value, $match ) ) {
			return false === strpos( $value, 'var' ) ? $value : '';
		}
		foreach ( $palette as $color ) {
			if ( isset( $color['slug'], $color['color'] ) && $match[1] === $color['slug'] && is_string( $color['color'] ) ) {
				return $color['color'];
			}
		}
		return '';
	}

	/**
	 * Swatches for a color preset's tile: up to five colors, the ones the page actually shows first.
	 *
	 * The Site Editor shows the first four palette colors, in the theme's order. Many themes list their light and
	 * dark shades first and their accents last, so the colors that set the presets apart never show. This builds on
	 * the colors the Site Editor highlights on its style cards (the text color, then the button background): the
	 * background, text, link, button and heading colors from the styles (the preset's, else the theme's), resolved
	 * against the preset's palette, then the rest of the palette in order. Repeats are skipped.
	 *
	 * @param array $data Theme.json data of a variation, or the theme's defaults.
	 * @return string[]
	 */
	public static function get_swatches( $data ) {
		$theme   = self::get_theme_defaults();
		$own     = isset( $data['settings']['color']['palette'] ) ? (array) $data['settings']['color']['palette'] : (array) _wp_array_get( $theme, array( 'settings', 'color', 'palette' ), array() );
		$palette = array_merge( $own, (array) _wp_array_get( $theme, array( 'settings', 'color', 'palette' ), array() ) );
		$paths   = array(
			array( 'styles', 'color', 'background' ),
			array( 'styles', 'color', 'text' ),
			array( 'styles', 'elements', 'link', 'color', 'text' ),
			array( 'styles', 'elements', 'button', 'color', 'background' ),
			array( 'styles', 'elements', 'heading', 'color', 'text' ),
			array( 'styles', 'elements', 'h1', 'color', 'text' ),
		);

		$colors = array();
		foreach ( $paths as $path ) {
			$colors[] = self::resolve_color( _wp_array_get( $data, $path, _wp_array_get( $theme, $path, '' ) ), $palette );
		}
		$colors = array_merge( $colors, wp_list_pluck( $own, 'color' ) );

		$swatches = array();
		foreach ( $colors as $color ) {
			if ( is_string( $color ) && '' !== $color && ! in_array( strtolower( $color ), array_map( 'strtolower', $swatches ), true ) ) {
				$swatches[] = $color;
			}
			if ( 5 === count( $swatches ) ) {
				break;
			}
		}
		return $swatches;
	}

	/**
	 * What a typography preview needs: the heading and body font families as CSS values, and their names.
	 *
	 * A preset usually sets fonts by referring to its own font families, so references are looked up in the
	 * variation's font families first and the theme's after. What the variation leaves out comes from the theme.
	 *
	 * @param array $data Theme.json data of a variation, or the theme's defaults.
	 * @return array With "heading" and "body" (CSS font-family values, or empty strings) and "names".
	 */
	public static function get_font_preview( $data ) {
		$theme    = self::get_theme_defaults();
		$families = array_merge(
			isset( $data['settings']['typography']['fontFamilies'] ) ? (array) $data['settings']['typography']['fontFamilies'] : array(),
			isset( $theme['settings']['typography']['fontFamilies'] ) ? (array) $theme['settings']['typography']['fontFamilies'] : array()
		);

		$body    = _wp_array_get( $data, array( 'styles', 'typography', 'fontFamily' ), _wp_array_get( $theme, array( 'styles', 'typography', 'fontFamily' ), '' ) );
		$heading = self::get_heading_font( $data, $theme, $body );

		$body    = self::resolve_font_family( $body, $families );
		$heading = self::resolve_font_family( $heading, $families );

		// After the heading and body fonts, the other font families the variation (or the theme) defines that its
		// styles or the theme's use, like an accent font for buttons and meta. Defined but unused ones are left out.
		$own   = isset( $data['settings']['typography']['fontFamilies'] ) ? (array) $data['settings']['typography']['fontFamilies'] : (array) _wp_array_get( $theme, array( 'settings', 'typography', 'fontFamilies' ), array() );
		$used  = self::get_theme_styles() . wp_json_encode( isset( $data['styles'] ) ? $data['styles'] : array() );
		$names = array( $heading['name'], $body['name'] );
		foreach ( $own as $family ) {
			if ( isset( $family['slug'], $family['name'] ) && preg_match( '/font-family(?:\\||--)' . preg_quote( (string) $family['slug'], '/' ) . '(?![a-z0-9-])/', $used ) ) {
				$names[] = (string) $family['name'];
			}
		}
		$names = array_values( array_unique( array_filter( $names ) ) );

		return array(
			'heading' => $heading['css'],
			'body'    => $body['css'],
			'names'   => $names ? $names : self::get_font_names( $data ),
		);
	}

	/**
	 * The font family of headings, as the styles set it (a reference or a CSS value): an h1's, since WordPress prints
	 * the heading levels' styles after the "heading" element's, else the "heading" element's, else the body font. A
	 * variation's setting comes before the theme's, as when WordPress merges them.
	 *
	 * @param array  $data  Theme.json data of a variation.
	 * @param array  $theme Theme.json data of the theme.
	 * @param string $body  The body font family, for when headings have none of their own.
	 * @return string
	 */
	public static function get_heading_font( $data, $theme, $body ) {
		foreach ( array( 'h1', 'heading' ) as $element ) {
			$path  = array( 'styles', 'elements', $element, 'typography', 'fontFamily' );
			$value = _wp_array_get( $data, $path, _wp_array_get( $theme, $path, '' ) );
			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}
		return $body;
	}

	/**
	 * A font family reference, like "var:preset|font-family|body" or "var(--wp--preset--font-family--body)", as a CSS
	 * value and a name. Values that aren't references are used as they are.
	 *
	 * @param mixed $value    The reference or value.
	 * @param array $families Font families to look references up in, first match wins.
	 * @return array With "css" and "name".
	 */
	private static function resolve_font_family( $value, $families ) {
		$none = array(
			'css'  => '',
			'name' => '',
		);
		if ( ! is_string( $value ) || '' === $value ) {
			return $none;
		}
		if ( ! preg_match( '/^var(?::preset\|font-family\||\(--wp--preset--font-family--)([a-z0-9-]+)\)?$/', $value, $match ) ) {
			return false === strpos( $value, 'var' ) ? array(
				'css'  => $value,
				'name' => '',
			) : $none;
		}
		foreach ( $families as $family ) {
			if ( isset( $family['slug'], $family['fontFamily'] ) && $match[1] === $family['slug'] ) {
				return array(
					'css'  => (string) $family['fontFamily'],
					'name' => isset( $family['name'] ) ? (string) $family['name'] : '',
				);
			}
		}
		return $none;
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
		if ( 1 === count( $data ) && isset( $data['theme'] ) && is_array( $data['theme'] ) && self::is_list( $data['theme'] ) ) {
			return $data['theme'];
		}
		foreach ( $data as $key => $value ) {
			$data[ $key ] = self::unwrap_origins( $value );
		}
		return $data;
	}

	/**
	 * Whether an array is a list: keys 0, 1, 2… in order. Like array_is_list(), which needs PHP 8.1.
	 *
	 * @param array $data The array.
	 * @return bool
	 */
	public static function is_list( $data ) {
		return array() === $data || array_keys( $data ) === range( 0, count( $data ) - 1 );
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
			} elseif ( is_array( $value ) && ! self::is_list( $value ) ) {
				$child = self::filter_by_properties( $value, $properties );
				if ( ! empty( $child ) ) {
					$filtered[ $key ] = $child;
				}
			}
		}
		return $filtered;
	}
}

<?php
/**
 * Preset checks for the developer tools: problems in the theme's theme.json and style variation files that WordPress
 * doesn't report.
 *
 * @package Style_Variation_Switcher
 */

namespace Anders_Noren\Style_Variation_Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Checks the theme's JSON files: files that don't parse, references to presets that aren't defined, missing font
 * files, duplicate titles and presets that land in another group than their folder suggests.
 */
final class Checks {

	/**
	 * Preset types, by the name used in references (var:preset|{type}|{slug}), with where they're defined.
	 */
	const TYPES = array(
		'color'       => array( 'color', 'palette' ),
		'gradient'    => array( 'color', 'gradients' ),
		'duotone'     => array( 'color', 'duotone' ),
		'font-family' => array( 'typography', 'fontFamilies' ),
		'font-size'   => array( 'typography', 'fontSizes' ),
		'spacing'     => array( 'spacing', 'spacingSizes' ),
		'shadow'      => array( 'shadow', 'presets' ),
	);

	/**
	 * Groups of properties, for naming what a preset changes.
	 */
	const PROPERTIES = array( 'color', 'typography', 'spacing', 'border', 'shadow', 'dimensions', 'filter', 'background', 'layout', 'position', 'css' );

	/**
	 * The files read, by full path, with their contents and decoded data, for this request.
	 *
	 * @var array|null
	 */
	private static $files = null;

	/**
	 * How many checks were made: one per file for valid JSON, per preset reference, per font file, and per variation
	 * for its title and (in a colors or typography folder) its group.
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * The findings, cached until a theme file changes.
	 *
	 * @return array {
	 *     @type int     $checked  How many files were checked.
	 *     @type array[] $findings Each with "severity" ("error" or "warning"), "file" (the path in the themes folder,
	 *                             like "hemingway-blocks/styles/colors/dark.json"), "path" (the path in the theme),
	 *                             "line" (0 when unknown) and "message".
	 * }
	 */
	public static function get() {
		// The plugin's version and this file's time, so changed checks run again while developing.
		$signature = array( VERSION, filemtime( __FILE__ ), get_bloginfo( 'version' ) );
		foreach ( self::get_paths() as $path ) {
			$signature[] = $path . ':' . filemtime( $path );
		}
		$key    = 'style_variation_switcher_checks_' . md5( implode( '|', $signature ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = array(
			'checked'  => count( self::get_paths() ),
			'findings' => self::run(),
			'checks'   => self::$count,
		);
		set_transient( $key, $result, DAY_IN_SECONDS );
		return $result;
	}

	/**
	 * The files the checks read, which the JSON viewer may show: theme.json and every JSON file in styles/, the child
	 * theme's and the parent's (a child's file replacing the parent's of the same name, like WordPress does).
	 *
	 * @return string[] Full paths.
	 */
	public static function get_paths() {
		$paths = array();
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $directory ) {
			if ( file_exists( $directory . '/theme.json' ) ) {
				$paths[] = wp_normalize_path( $directory . '/theme.json' );
			}
		}
		$names = array();
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $directory ) {
			if ( ! is_dir( $directory . '/styles' ) ) {
				continue;
			}
			$found    = array();
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $directory . '/styles', \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( $file->isFile() && 'json' === strtolower( $file->getExtension() ) && ! isset( $names[ $file->getFilename() ] ) ) {
					$found[] = wp_normalize_path( $file->getPathname() );
				}
			}
			foreach ( $found as $path ) {
				$names[ basename( $path ) ] = true;
			}
			sort( $found );
			$paths = array_merge( $paths, $found );
		}
		return $paths;
	}

	/**
	 * A file's path in the themes folder, like "hemingway-blocks/styles/colors/dark.json".
	 *
	 * @param string $path The file's full path.
	 * @return string
	 */
	public static function get_key( $path ) {
		return str_replace( wp_normalize_path( get_theme_root() ) . '/', '', wp_normalize_path( $path ) );
	}

	/**
	 * Run the checks.
	 *
	 * @return array[] The findings, errors first, by file.
	 */
	private static function run() {
		self::$files = array();
		self::$count = 0;
		$findings    = array();
		$theme_files = array();

		foreach ( self::get_paths() as $path ) {
			++self::$count;
			$raw  = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local theme file.
			$data = json_decode( $raw, true );
			if ( ! is_array( $data ) ) {
				$findings[] = self::finding(
					'error',
					$path,
					0,
					/* translators: %s: The JSON parser's error message. */
					sprintf( __( 'The file isn’t valid JSON (%s), so WordPress lists it as an empty style named after the file.', 'style-variation-switcher' ), json_last_error_msg() )
				);
				continue;
			}
			self::$files[ $path ] = array(
				'raw'  => $raw,
				'data' => $data,
			);
			if ( 'theme.json' === basename( $path ) ) {
				$theme_files[] = $path;
			}
		}

		// The theme's own settings and styles: the parent's, with the child's on top.
		$theme_settings = array();
		$theme_styles   = array();
		foreach ( array_reverse( $theme_files ) as $path ) {
			$data           = self::$files[ $path ]['data'];
			$theme_settings = self::merge_settings( $theme_settings, isset( $data['settings'] ) ? $data['settings'] : array() );
			$theme_styles   = array_replace_recursive( $theme_styles, isset( $data['styles'] ) && is_array( $data['styles'] ) ? $data['styles'] : array() );
		}
		$core = self::get_core_slugs();

		// theme.json's references, against what the theme and WordPress define.
		$theme_slugs = self::add_slugs( $core, self::get_slugs( $theme_settings ) );
		foreach ( self::get_references( $theme_styles ) as $reference ) {
			if ( ! self::is_defined( $reference, $theme_slugs ) ) {
				$file       = self::find_file( $theme_files, $reference['text'] );
				$findings[] = self::finding( 'error', $file, self::find_line( $file, $reference['text'] ), self::undefined_message( $reference ) );
			}
		}

		foreach ( self::$files as $path => $file ) {
			if ( in_array( $path, $theme_files, true ) ) {
				continue;
			}
			$data     = $file['data'];
			$settings = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
			$styles   = isset( $data['styles'] ) && is_array( $data['styles'] ) ? $data['styles'] : array();

			// Block style partials only add styles; they get the theme's presets.
			if ( isset( $data['blockTypes'] ) ) {
				foreach ( self::get_references( $styles ) as $reference ) {
					if ( ! self::is_defined( $reference, $theme_slugs ) ) {
						$findings[] = self::finding( 'error', $path, self::find_line( $path, $reference['text'] ), self::undefined_message( $reference ) );
					}
				}
				continue;
			}

			// A variation's presets replace the theme's of the same type, so its references and the theme's
			// styles that it leaves in place are checked against what's left.
			$own_slugs  = self::get_slugs( $settings );
			$slugs      = self::add_slugs( $core, self::replace_slugs( self::get_slugs( $theme_settings ), $own_slugs ) );
			$own_text   = wp_json_encode( $styles );
			$merged     = array_replace_recursive( $theme_styles, $styles );
			$theme_seen = array();
			foreach ( self::get_references( $merged ) as $reference ) {
				if ( self::is_defined( $reference, $slugs ) ) {
					continue;
				}
				if ( false !== strpos( (string) $own_text, $reference['text'] ) ) {
					$findings[] = self::finding( 'error', $path, self::find_line( $path, $reference['text'] ), self::undefined_message( $reference ) );
				} elseif ( ! isset( $theme_seen[ $reference['text'] ] ) && isset( $own_slugs[ $reference['type'] ] ) ) {
					// Only when this preset replaced the type; otherwise theme.json's own check reports it.
					$theme_seen[ $reference['text'] ] = true;
					$theme_file                       = self::find_file( $theme_files, $reference['text'] );
					$findings[]                       = self::finding(
						'error',
						$path,
						self::find_line( $path, '"' . self::TYPES[ $reference['type'] ][1] . '"' ),
						sprintf(
							/* translators: 1: A preset type, like "color". 2: A preset slug. 3: A file name, like "theme.json". 4: A line number. 5: A preset type in plural, like "colors". */
							__( 'Doesn’t define the %1$s “%2$s”, which %3$s uses on line %4$d. This preset’s %5$s replace the theme’s, so it’s missing while the preset is picked.', 'style-variation-switcher' ),
							self::type_name( $reference['type'] ),
							$reference['slug'],
							$theme_file ? basename( $theme_file ) : 'theme.json',
							$theme_file ? self::find_line( $theme_file, $reference['text'] ) : 0,
							self::type_name( $reference['type'], true )
						)
					);
				}
			}

			$findings = array_merge( $findings, self::check_fonts( $path, $settings ) );
		}
		foreach ( $theme_files as $path ) {
			$settings = isset( self::$files[ $path ]['data']['settings'] ) ? self::$files[ $path ]['data']['settings'] : array();
			$findings = array_merge( $findings, self::check_fonts( $path, is_array( $settings ) ? $settings : array() ) );
		}

		$findings = array_merge( $findings, self::check_groups() );

		// By file, files with errors first; in a file, errors first, then by line.
		$worst = array();
		foreach ( $findings as $finding ) {
			$worst[ $finding['file'] ] = min( isset( $worst[ $finding['file'] ] ) ? $worst[ $finding['file'] ] : 1, 'error' === $finding['severity'] ? 0 : 1 );
		}
		usort(
			$findings,
			function ( $a, $b ) use ( $worst ) {
				return array( $worst[ $a['file'] ], $a['file'], 'error' === $a['severity'] ? 0 : 1, $a['line'] ) <=> array( $worst[ $b['file'] ], $b['file'], 'error' === $b['severity'] ? 0 : 1, $b['line'] );
			}
		);
		return $findings;
	}

	/**
	 * Font faces whose files don't exist, in the child theme or the parent.
	 *
	 * @param string $path     The file's full path.
	 * @param array  $settings The file's settings.
	 * @return array[] Findings.
	 */
	private static function check_fonts( $path, $settings ) {
		$findings = array();
		$families = isset( $settings['typography']['fontFamilies'] ) && is_array( $settings['typography']['fontFamilies'] ) ? $settings['typography']['fontFamilies'] : array();
		foreach ( $families as $family ) {
			$faces = isset( $family['fontFace'] ) && is_array( $family['fontFace'] ) ? $family['fontFace'] : array();
			foreach ( $faces as $face ) {
				foreach ( isset( $face['src'] ) ? (array) $face['src'] : array() as $src ) {
					if ( ! is_string( $src ) || 0 !== strpos( $src, 'file:./' ) ) {
						continue;
					}
					++self::$count;
					$relative = substr( $src, strlen( 'file:./' ) );
					if ( file_exists( get_stylesheet_directory() . '/' . $relative ) || file_exists( get_template_directory() . '/' . $relative ) ) {
						continue;
					}
					$findings[] = self::finding(
						'error',
						$path,
						self::find_line( $path, $relative ),
						/* translators: %s: A font file's path in the theme. */
						sprintf( __( 'The font file %s doesn’t exist.', 'style-variation-switcher' ), $relative )
					);
				}
			}
		}
		return $findings;
	}

	/**
	 * Duplicate titles in a group, and presets that land in another group than their folder suggests.
	 *
	 * @return array[] Findings.
	 */
	private static function check_groups() {
		$findings = array();
		$names    = array(
			'style'      => __( 'Styles', 'style-variation-switcher' ),
			'color'      => __( 'Colors', 'style-variation-switcher' ),
			'typography' => __( 'Typography', 'style-variation-switcher' ),
		);
		foreach ( Variations::get() as $group => $variations ) {
			$titles = array();
			foreach ( $variations as $variation ) {
				// Files that don't parse are reported as such.
				if ( empty( $variation['file'] ) || ( empty( $variation['data']['settings'] ) && empty( $variation['data']['styles'] ) ) ) {
					continue;
				}
				$path = wp_normalize_path( $variation['file'] );
				$titles[ strtolower( $variation['title'] ) ][] = $path;
				++self::$count;

				// A file in a colors or typography folder that WordPress lists elsewhere.
				$folder = basename( dirname( $path ) );
				$meant  = in_array( $folder, array( 'colors', 'color' ), true ) ? 'color' : ( in_array( $folder, array( 'typography', 'fonts' ), true ) ? 'typography' : '' );
				if ( $meant ) {
					++self::$count;
				}
				if ( $meant && $meant !== $group ) {
					$other      = array_diff( self::get_properties( $variation['data'] ), array( $meant ) );
					$findings[] = self::finding(
						'warning',
						$path,
						1,
						$other ? sprintf(
							/* translators: 1: A group name, like "Styles". 2: A group name, like "Colors". 3: Like "colors". 4: A list of properties, like "typography and spacing". */
							__( 'Listed under %1$s instead of %2$s, because besides %3$s it also sets %4$s.', 'style-variation-switcher' ),
							$names[ $group ],
							$names[ $meant ],
							'color' === $meant ? __( 'colors', 'style-variation-switcher' ) : __( 'typography', 'style-variation-switcher' ),
							wp_sprintf( '%l', $other )
						) : sprintf(
							/* translators: 1: A group name, like "Styles". 2: A group name, like "Colors". 3: Like "colors". */
							__( 'Listed under %1$s instead of %2$s, because it sets more than %3$s.', 'style-variation-switcher' ),
							$names[ $group ],
							$names[ $meant ],
							'color' === $meant ? __( 'colors', 'style-variation-switcher' ) : __( 'typography', 'style-variation-switcher' )
						)
					);
				}
			}
			foreach ( $titles as $paths ) {
				if ( count( $paths ) < 2 ) {
					continue;
				}
				foreach ( $paths as $path ) {
					$others     = array_map( array( __CLASS__, 'get_display_path' ), array_diff( $paths, array( $path ) ) );
					$findings[] = self::finding(
						'warning',
						$path,
						self::find_line( $path, '"title"' ),
						sprintf(
							/* translators: 1: A group name, like "Colors". 2: A list of files. */
							__( 'Shares its title with %2$s, so %1$s shows two presets with the same name.', 'style-variation-switcher' ),
							$names[ $group ],
							wp_sprintf( '%l', $others )
						)
					);
				}
			}
		}
		return $findings;
	}

	/**
	 * The property groups that theme.json data sets, like color, typography and spacing, at any depth.
	 *
	 * @param array $data Theme.json data.
	 * @return string[]
	 */
	private static function get_properties( $data ) {
		$found = array();
		$walk  = function ( $value ) use ( &$walk, &$found ) {
			if ( ! is_array( $value ) ) {
				return;
			}
			foreach ( $value as $key => $child ) {
				if ( in_array( $key, self::PROPERTIES, true ) ) {
					$found[ $key ] = true;
				}
				$walk( $child );
			}
		};
		$walk( array_intersect_key( (array) $data, array_flip( array( 'settings', 'styles' ) ) ) );
		return array_keys( $found );
	}

	/**
	 * The preset references in styles: var:preset|{type}|{slug} and var(--wp--preset--{type}--{slug}).
	 *
	 * @param array $styles Styles.
	 * @return array[] Each with "type", "slug" and "text" (the reference as written), once per text.
	 */
	private static function get_references( $styles ) {
		$text  = wp_json_encode( $styles, JSON_UNESCAPED_SLASHES );
		$types = implode( '|', array_keys( self::TYPES ) );
		$found = array();
		if ( preg_match_all( '/var:preset\|(' . $types . ')\|([a-z0-9_-]+)/i', (string) $text, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$found[ $match[0] ] = array(
					'type' => strtolower( $match[1] ),
					'slug' => $match[2],
					'text' => $match[0],
				);
			}
		}
		if ( preg_match_all( '/var\(--wp--preset--(' . $types . ')--([a-z0-9_-]+)\)/i', (string) $text, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$found[ $match[0] ] = array(
					'type' => strtolower( $match[1] ),
					'slug' => $match[2],
					'text' => '--wp--preset--' . $match[1] . '--' . $match[2],
				);
			}
		}
		return array_values( $found );
	}

	/**
	 * Whether a reference's preset is defined. CSS custom properties use the slug in kebab case.
	 *
	 * @param array $reference A reference.
	 * @param array $slugs     Slugs by type.
	 * @return bool
	 */
	private static function is_defined( $reference, $slugs ) {
		++self::$count;
		$defined = isset( $slugs[ $reference['type'] ] ) ? $slugs[ $reference['type'] ] : array();
		return isset( $defined[ $reference['slug'] ] ) || isset( $defined[ _wp_to_kebab_case( $reference['slug'] ) ] );
	}

	/**
	 * The preset slugs that settings define, by type. Spacing sizes generated from a spacing scale are included.
	 *
	 * @param array $settings Settings.
	 * @return array Slugs (as keys) by type, only for the types the settings define.
	 */
	private static function get_slugs( $settings ) {
		if ( ! is_array( $settings ) || ! $settings ) {
			return array();
		}
		// Spacing sizes generated from a spacing scale, when there's no list of sizes.
		if ( ! isset( $settings['spacing']['spacingSizes'] ) && ! empty( $settings['spacing']['spacingScale']['steps'] ) ) {
			$generated = ( new \WP_Theme_JSON(
				array(
					'version'  => \WP_Theme_JSON::LATEST_SCHEMA,
					'settings' => array( 'spacing' => $settings['spacing'] ),
				)
			) )->get_settings();
			if ( isset( $generated['spacing']['spacingSizes'] ) ) {
				$settings['spacing']['spacingSizes'] = $generated['spacing']['spacingSizes'];
			}
		}
		$slugs = array();
		foreach ( self::TYPES as $type => $path ) {
			if ( ! isset( $settings[ $path[0] ][ $path[1] ] ) || ! is_array( $settings[ $path[0] ][ $path[1] ] ) ) {
				continue;
			}
			$presets = $settings[ $path[0] ][ $path[1] ];
			// A list as written in a file, or lists by origin.
			$lists          = Variations::is_list( $presets ) ? array( $presets ) : $presets;
			$slugs[ $type ] = array();
			foreach ( $lists as $list ) {
				foreach ( is_array( $list ) ? $list : array() as $preset ) {
					if ( is_array( $preset ) && isset( $preset['slug'] ) ) {
						$slugs[ $type ][ (string) $preset['slug'] ]                      = true;
						$slugs[ $type ][ _wp_to_kebab_case( (string) $preset['slug'] ) ] = true;
					}
				}
			}
		}
		return $slugs;
	}

	/**
	 * WordPress's own preset slugs, which are always there.
	 *
	 * @return array Slugs by type.
	 */
	private static function get_core_slugs() {
		$settings = \WP_Theme_JSON_Resolver::get_core_data()->get_settings();
		$slugs    = array();
		foreach ( self::TYPES as $type => $path ) {
			$slugs[ $type ] = array();
			$origins        = isset( $settings[ $path[0] ][ $path[1] ] ) && is_array( $settings[ $path[0] ][ $path[1] ] ) ? $settings[ $path[0] ][ $path[1] ] : array();
			foreach ( $origins as $presets ) {
				foreach ( is_array( $presets ) ? $presets : array() as $preset ) {
					if ( isset( $preset['slug'] ) ) {
						$slugs[ $type ][ $preset['slug'] ] = true;
					}
				}
			}
		}
		return $slugs;
	}

	/**
	 * Merge settings like WordPress merges theme.json files: a later file's presets replace the earlier's of the same
	 * type, other settings merge.
	 *
	 * @param array $base     Settings.
	 * @param mixed $settings Settings to put on top.
	 * @return array
	 */
	private static function merge_settings( $base, $settings ) {
		if ( ! is_array( $settings ) ) {
			return $base;
		}
		foreach ( self::TYPES as $path ) {
			if ( isset( $settings[ $path[0] ][ $path[1] ] ) ) {
				unset( $base[ $path[0] ][ $path[1] ] );
			}
		}
		return array_replace_recursive( $base, $settings );
	}

	/**
	 * Slugs by type, with another set's types replacing the first's.
	 *
	 * @param array $slugs Slugs by type.
	 * @param array $other Slugs by type, replacing.
	 * @return array
	 */
	private static function replace_slugs( $slugs, $other ) {
		return array_merge( $slugs, $other );
	}

	/**
	 * Slugs by type, with another set's added.
	 *
	 * @param array $slugs Slugs by type.
	 * @param array $other Slugs by type, added.
	 * @return array
	 */
	private static function add_slugs( $slugs, $other ) {
		foreach ( $other as $type => $defined ) {
			// A union, not array_merge(), which would renumber numeric slugs like spacing's "40".
			$slugs[ $type ] = ( isset( $slugs[ $type ] ) ? $slugs[ $type ] : array() ) + $defined;
		}
		return $slugs;
	}

	/**
	 * The first of some files whose text contains a string.
	 *
	 * @param string[] $paths Full paths.
	 * @param string   $text  The text.
	 * @return string The file's full path, or the first file.
	 */
	private static function find_file( $paths, $text ) {
		foreach ( array_reverse( $paths ) as $path ) {
			if ( isset( self::$files[ $path ] ) && false !== strpos( self::$files[ $path ]['raw'], $text ) ) {
				return $path;
			}
		}
		return $paths ? $paths[0] : '';
	}

	/**
	 * The line of a file where a string first appears.
	 *
	 * @param string $path Full path.
	 * @param string $text The text.
	 * @return int The line number, 0 when it isn't found.
	 */
	private static function find_line( $path, $text ) {
		if ( ! isset( self::$files[ $path ] ) ) {
			return 0;
		}
		$offset = strpos( self::$files[ $path ]['raw'], $text );
		return false === $offset ? 0 : substr_count( self::$files[ $path ]['raw'], "\n", 0, $offset ) + 1;
	}

	/**
	 * A preset type's name, for messages.
	 *
	 * @param string $type   A preset type, like "font-size".
	 * @param bool   $plural Whether to return the plural, like "font sizes".
	 * @return string
	 */
	private static function type_name( $type, $plural = false ) {
		$plurals = array(
			'color'       => __( 'colors', 'style-variation-switcher' ),
			'gradient'    => __( 'gradients', 'style-variation-switcher' ),
			'duotone'     => __( 'duotone filters', 'style-variation-switcher' ),
			'font-family' => __( 'font families', 'style-variation-switcher' ),
			'font-size'   => __( 'font sizes', 'style-variation-switcher' ),
			'spacing'     => __( 'spacing sizes', 'style-variation-switcher' ),
			'shadow'      => __( 'shadows', 'style-variation-switcher' ),
		);
		if ( $plural ) {
			return $plurals[ $type ];
		}
		$names = array(
			'color'       => __( 'color', 'style-variation-switcher' ),
			'gradient'    => __( 'gradient', 'style-variation-switcher' ),
			'duotone'     => __( 'duotone filter', 'style-variation-switcher' ),
			'font-family' => __( 'font family', 'style-variation-switcher' ),
			'font-size'   => __( 'font size', 'style-variation-switcher' ),
			'spacing'     => __( 'spacing size', 'style-variation-switcher' ),
			'shadow'      => __( 'shadow', 'style-variation-switcher' ),
		);
		return $names[ $type ];
	}

	/**
	 * The message for a reference to a preset that isn't defined.
	 *
	 * @param array $reference A reference.
	 * @return string
	 */
	private static function undefined_message( $reference ) {
		/* translators: 1: A preset type, like "color". 2: A preset slug. */
		return sprintf( __( 'Uses the %1$s “%2$s”, which isn’t defined.', 'style-variation-switcher' ), self::type_name( $reference['type'] ), $reference['slug'] );
	}

	/**
	 * A file's path in its theme, with the parent theme's folder name when it's the parent's.
	 *
	 * @param string $path Full path.
	 * @return string
	 */
	public static function get_display_path( $path ) {
		$path = wp_normalize_path( $path );
		return str_replace( array( wp_normalize_path( get_stylesheet_directory() ) . '/', wp_normalize_path( get_theme_root() ) . '/' ), '', $path );
	}

	/**
	 * A finding.
	 *
	 * @param string $severity "error" or "warning".
	 * @param string $path     The file's full path.
	 * @param int    $line     The line, 0 when unknown.
	 * @param string $message  What's wrong.
	 * @return array
	 */
	private static function finding( $severity, $path, $line, $message ) {
		return array(
			'severity' => $severity,
			'file'     => self::get_key( $path ),
			'path'     => self::get_display_path( $path ),
			'line'     => (int) $line,
			'message'  => $message,
		);
	}
}

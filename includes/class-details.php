<?php
/**
 * The details view for the current choice: the colors with their values and contrast, and the fonts with their weights
 * and sizes.
 *
 * @package Style_Variation_Switcher
 */

namespace Anders_Noren\Style_Variation_Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the details views of the Colors and Typography groups. The page is already rendered with the current
 * choice, so WordPress's global settings and styles hold its values. Colors are resolved and contrast is worked out in
 * the browser (switcher.js), where every CSS color format and custom property is understood.
 */
final class Details {

	/**
	 * The groups with a details view.
	 */
	const GROUPS = array( 'color', 'typography' );

	/**
	 * Whether the details views show.
	 *
	 * @return bool
	 */
	public static function shows() {
		/**
		 * Filters whether the switcher's panel offers the details of the current colors and fonts. On for users who
		 * can switch and save, and for visitors when the setting "Show color and font details to visitors" is on.
		 *
		 * @param bool   $show Whether to show them.
		 * @param string $type "saving" for users whose choice is saved, "visitor" for visitors.
		 */
		$type = Selection::get_switcher_type();
		return (bool) apply_filters( 'style_variation_switcher_show_details', 'visitor' === $type ? (bool) Settings::get( 'visitor_details' ) : true, $type );
	}

	/**
	 * The button in a group's heading that opens its details.
	 *
	 * @param string $group "color" or "typography".
	 */
	public static function the_button( $group ) {
		if ( ! in_array( $group, self::GROUPS, true ) || ! self::shows() ) {
			return;
		}
		$labels = array(
			'color'      => __( 'Color details', 'style-variation-switcher' ),
			'typography' => __( 'Typography details', 'style-variation-switcher' ),
		);
		?>
		<button type="button" class="svs__details-button" aria-controls="svs-details-<?php echo esc_attr( $group ); ?>" aria-expanded="false" aria-label="<?php echo esc_attr( $labels[ $group ] ); ?>" data-svs-details="<?php echo esc_attr( $group ); ?>">
			<span aria-hidden="true"><?php esc_html_e( 'Details', 'style-variation-switcher' ); ?></span>
			<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M10 17l5-5-5-5" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
		</button>
		<?php
	}

	/**
	 * A group's details view, hidden until its button is pressed.
	 *
	 * @param string $group   "color" or "typography".
	 * @param string $title   The group's name, like "Colors".
	 * @param string $current The current pick's title, "Default" for the theme's own.
	 */
	public static function the_view( $group, $title, $current ) {
		if ( ! in_array( $group, self::GROUPS, true ) || ! self::shows() ) {
			return;
		}
		?>
		<div id="svs-details-<?php echo esc_attr( $group ); ?>" class="svs__details" role="region" aria-labelledby="svs-details-title-<?php echo esc_attr( $group ); ?>" hidden>
			<div class="svs__details-head">
				<button type="button" class="svs__details-back" aria-label="<?php esc_attr_e( 'Back to the styles', 'style-variation-switcher' ); ?>">
					<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M14 17l-5-5 5-5" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
				</button>
				<p class="svs__details-title" id="svs-details-title-<?php echo esc_attr( $group ); ?>">
					<span class="svs__group-name"><?php echo esc_html( $title ); ?></span>
					<span class="svs__group-current"><?php echo esc_html( $current ); ?></span>
				</p>
			</div>
			<?php // The group's tiles, to pick another preset without leaving the details; filled by the script. ?>
			<div class="svs__grid svs__grid--row" role="group" aria-label="<?php echo esc_attr( $title ); ?>" data-group="<?php echo esc_attr( $group ); ?>"></div>
			<div class="svs__details-body">
				<?php
				if ( 'color' === $group ) {
					self::the_colors();
				} else {
					self::the_typography();
				}
				self::the_edit_link( $group );
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * A link to the group's screen in the Site Editor, for users who can edit the theme's styles.
	 *
	 * @param string $group "color" or "typography".
	 */
	private static function the_edit_link( $group ) {
		if ( ! current_user_can( 'edit_theme_options' ) || ! wp_is_block_theme() ) {
			return;
		}
		// The Styles screen's sections are in its address since WordPress 6.8; before, the link goes to Styles.
		$section = 'color' === $group ? '%2Fcolors' : '%2Ftypography';
		$path    = version_compare( get_bloginfo( 'version' ), '6.8', '>=' ) ? 'site-editor.php?p=%2Fstyles&section=' . $section : 'site-editor.php?path=%2Fwp_global_styles';
		?>
		<a class="svs__details-edit" href="<?php echo esc_url( admin_url( $path ) ); ?>"><?php echo esc_html( 'color' === $group ? __( 'Edit colors', 'style-variation-switcher' ) : __( 'Edit typography', 'style-variation-switcher' ) ); ?></a>
		<?php
	}

	/**
	 * The colors: the key pairs with their contrast, then each palette color with its value and its contrast against
	 * the background. The values are printed as written; the script resolves them and fills in the contrast.
	 */
	private static function the_colors() {
		$styles     = wp_get_global_styles();
		$background = self::get( $styles, array( 'color', 'background' ) );
		$pairs      = array(
			array( __( 'Text', 'style-variation-switcher' ), self::get( $styles, array( 'color', 'text' ) ), $background ),
			array( __( 'Links', 'style-variation-switcher' ), self::get( $styles, array( 'elements', 'link', 'color', 'text' ) ), $background ),
			array( __( 'Headings', 'style-variation-switcher' ), self::get( $styles, array( 'elements', 'heading', 'color', 'text' ) ), $background ),
			array( __( 'Buttons', 'style-variation-switcher' ), self::get( $styles, array( 'elements', 'button', 'color', 'text' ) ), self::get( $styles, array( 'elements', 'button', 'color', 'background' ) ) ),
		);
		?>
		<p class="svs__details-heading"><?php esc_html_e( 'Contrast', 'style-variation-switcher' ); ?></p>
		<ul class="svs__pairs" data-background="<?php echo esc_attr( $background ); ?>">
			<?php
			foreach ( $pairs as $pair ) :
				if ( ! $pair[1] ) {
					continue;
				}
				// Headings with the text color are no pair of their own.
				if ( __( 'Headings', 'style-variation-switcher' ) === $pair[0] && $pair[1] === $pairs[0][1] ) {
					continue;
				}
				?>
				<li class="svs__pair" data-fg="<?php echo esc_attr( $pair[1] ); ?>" data-bg="<?php echo esc_attr( $pair[2] ? $pair[2] : $background ); ?>">
					<span class="svs__pair-sample" aria-hidden="true">Aa</span>
					<span class="svs__pair-name"><?php echo esc_html( $pair[0] ); ?></span>
					<span class="svs__ratio"></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="svs__details-heading"><?php esc_html_e( 'Palette', 'style-variation-switcher' ); ?></p>
		<ul class="svs__colors">
			<?php foreach ( self::get_palette() as $color ) : ?>
				<li class="svs__color<?php echo $color['divider'] ? ' has-divider' : ''; ?>" data-color="<?php echo esc_attr( $color['color'] ); ?>">
					<span class="svs__color-swatch" aria-hidden="true"></span>
					<span class="svs__color-text">
						<span class="svs__color-name"><?php echo esc_html( isset( $color['name'] ) ? $color['name'] : $color['slug'] ); ?></span>
						<button type="button" class="svs__copy-value" data-value="<?php echo esc_attr( $color['color'] ); ?>"><?php echo esc_html( $color['color'] ); ?></button>
					</span>
					<span class="svs__ratio"></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="svs__details-note"><?php esc_html_e( 'Contrast against the background. AA needs 4.5:1 for text, and 3:1 for large text.', 'style-variation-switcher' ); ?></p>
		<span class="svs__details-status" role="status"></span>
		<?php
	}

	/**
	 * The palette, with a divider before each family of colors, like Hemingway's "Base", "Base 2", then "Contrast"
	 * to "Contrast 5": colors next to each other whose slugs match apart from a number at the end. A divider only
	 * goes where a family of two or more colors starts or ends, so a palette without families stays one list.
	 *
	 * @return array[] Colors with a value, each with "divider" set.
	 */
	private static function get_palette() {
		$runs = array();
		foreach ( self::get_presets( array( 'color', 'palette' ) ) as $color ) {
			if ( empty( $color['color'] ) ) {
				continue;
			}
			$slug   = isset( $color['slug'] ) ? (string) $color['slug'] : '';
			$family = preg_replace( '/-?\d+$/', '', $slug );
			$family = '' === $family ? $slug : $family;
			$last   = count( $runs ) - 1;
			if ( $last >= 0 && $runs[ $last ]['family'] === $family ) {
				$runs[ $last ]['colors'][] = $color;
			} else {
				$runs[] = array(
					'family' => $family,
					'colors' => array( $color ),
				);
			}
		}
		$palette = array();
		foreach ( $runs as $index => $run ) {
			foreach ( $run['colors'] as $position => $color ) {
				$color['divider'] = $index > 0 && 0 === $position && ( count( $run['colors'] ) > 1 || count( $runs[ $index - 1 ]['colors'] ) > 1 );
				$palette[]        = $color;
			}
		}
		return $palette;
	}

	/**
	 * The fonts: each family with a sample, the weights and styles it loads and what it's used for, then the font
	 * sizes, with the range of fluid ones (as text: a fluid size has no one value to copy).
	 */
	private static function the_typography() {
		$styles = wp_json_encode( wp_get_global_styles() );
		$uses   = array(
			__( 'Body', 'style-variation-switcher' )     => self::get( wp_get_global_styles(), array( 'typography', 'fontFamily' ) ),
			__( 'Headings', 'style-variation-switcher' ) => self::get( wp_get_global_styles(), array( 'elements', 'heading', 'typography', 'fontFamily' ) ),
			__( 'Buttons', 'style-variation-switcher' )  => self::get( wp_get_global_styles(), array( 'elements', 'button', 'typography', 'fontFamily' ) ),
		);
		?>
		<p class="svs__details-heading"><?php esc_html_e( 'Fonts', 'style-variation-switcher' ); ?></p>
		<ul class="svs__fonts">
			<?php foreach ( self::get_fonts( $uses, (string) $styles ) as $font ) : ?>
				<li class="svs__font">
					<span class="svs__font-sample" style="font-family: <?php echo esc_attr( $font['family'] ); ?>">Aa Bb Cc 123</span>
					<span class="svs__font-name"><?php echo esc_html( $font['name'] ); ?></span>
					<?php if ( $font['faces'] ) : ?>
						<span class="svs__font-faces"><?php echo esc_html( implode( ', ', $font['faces'] ) ); ?></span>
					<?php endif; ?>
					<?php if ( $font['uses'] ) : ?>
						<?php /* translators: %s: A list of uses, like "Body and Headings". */ ?>
						<span class="svs__font-uses"><?php echo esc_html( sprintf( __( 'Used for: %s', 'style-variation-switcher' ), wp_sprintf( '%l', $font['uses'] ) ) ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="svs__details-heading"><?php esc_html_e( 'Font sizes', 'style-variation-switcher' ); ?></p>
		<ul class="svs__sizes">
			<?php
			foreach ( self::get_presets( array( 'typography', 'fontSizes' ) ) as $size ) :
				if ( empty( $size['size'] ) ) {
					continue;
				}
				$value = self::get_size_range( $size );
				?>
				<li class="svs__size">
					<span class="svs__size-name"><?php echo esc_html( isset( $size['name'] ) ? $size['name'] : $size['slug'] ); ?></span>
					<span class="svs__size-value"><?php echo esc_html( $value ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * The font families, with families that use the same font (like Hemingway's "Body" and "Heading", both Lato)
	 * shown once, with their uses together.
	 *
	 * @param array  $uses   Style values by use, like "Body" => "var:preset|font-family|body".
	 * @param string $styles All styles, as JSON, for uses elsewhere.
	 * @return array[] Each with "family" (CSS), "name", "faces" (like "400", "400 italic", "100–900") and "uses".
	 */
	private static function get_fonts( $uses, $styles ) {
		$fonts = array();
		foreach ( self::get_presets( array( 'typography', 'fontFamilies' ) ) as $family ) {
			if ( empty( $family['fontFamily'] ) ) {
				continue;
			}
			$key  = strtolower( preg_replace( '/\s+/', '', (string) $family['fontFamily'] ) );
			$slug = isset( $family['slug'] ) ? (string) $family['slug'] : '';
			if ( ! isset( $fonts[ $key ] ) ) {
				$fonts[ $key ] = array(
					'family' => (string) $family['fontFamily'],
					'name'   => isset( $family['name'] ) ? (string) $family['name'] : $slug,
					'faces'  => array(),
					'uses'   => array(),
					'slugs'  => array(),
				);
			}
			$fonts[ $key ]['slugs'][] = $slug;
			foreach ( $uses as $label => $value ) {
				if ( $value && self::refers_to( $value, $slug ) ) {
					$fonts[ $key ]['uses'][ $label ] = $label;
				}
			}
			foreach ( isset( $family['fontFace'] ) && is_array( $family['fontFace'] ) ? $family['fontFace'] : array() as $face ) {
				// A variable font's range, like "100 900", as "100–900".
				$weight                                     = isset( $face['fontWeight'] ) ? str_replace( ' ', '–', trim( (string) $face['fontWeight'] ) ) : '400';
				$style                                      = isset( $face['fontStyle'] ) && 'normal' !== $face['fontStyle'] ? ' ' . $face['fontStyle'] : '';
				$fonts[ $key ]['faces'][ $weight . $style ] = array( (int) $weight, $style );
			}
		}
		foreach ( $fonts as $key => $font ) {
			// Used elsewhere in the styles, like Hemingway's accent font on navigation and labels.
			if ( ! $font['uses'] ) {
				foreach ( $font['slugs'] as $slug ) {
					if ( self::refers_to( $styles, $slug ) ) {
						$fonts[ $key ]['uses'][] = __( 'Elsewhere', 'style-variation-switcher' );
						break;
					}
				}
			}
			uasort(
				$fonts[ $key ]['faces'],
				function ( $a, $b ) {
					return $a <=> $b;
				}
			);
			$fonts[ $key ]['faces'] = array_keys( $fonts[ $key ]['faces'] );
			$fonts[ $key ]['uses']  = array_values( $fonts[ $key ]['uses'] );
		}
		return array_values( $fonts );
	}

	/**
	 * A font size as the page uses it: WordPress's own value for the preset (with fluid sizes worked out, whether set
	 * per size, partly, or for the whole theme), and a clamp() as the range from its minimum to its maximum, like
	 * "20px – 23px". Other values, like min() or a plain size, as they are.
	 *
	 * @param array $size A font size preset.
	 * @return string
	 */
	private static function get_size_range( $size ) {
		$value = function_exists( 'wp_get_typography_font_size_value' ) ? wp_get_typography_font_size_value( $size ) : $size['size'];
		$value = trim( (string) ( $value ? $value : $size['size'] ) );
		if ( ! preg_match( '/^clamp\((.*)\)$/is', $value, $match ) ) {
			return $value;
		}
		// The arguments at the top level, so commas inside calc() or var() don't split them.
		$arguments = array();
		$depth     = 0;
		$current   = '';
		foreach ( str_split( $match[1] ) as $character ) {
			if ( ',' === $character && 0 === $depth ) {
				$arguments[] = trim( $current );
				$current     = '';
				continue;
			}
			$depth   += '(' === $character ? 1 : ( ')' === $character ? -1 : 0 );
			$current .= $character;
		}
		$arguments[] = trim( $current );
		return 3 === count( $arguments ) ? self::round_size( $arguments[0] ) . ' – ' . self::round_size( $arguments[2] ) : $value;
	}

	/**
	 * A size with at most two decimals, like "17.91px" for WordPress's computed "17.905px".
	 *
	 * @param string $size A size.
	 * @return string
	 */
	private static function round_size( $size ) {
		if ( ! preg_match( '/^(-?\d*\.?\d+)([a-z%]*)$/i', $size, $match ) ) {
			return $size;
		}
		return rtrim( rtrim( number_format( (float) $match[1], 2, '.', '' ), '0' ), '.' ) . $match[2];
	}

	/**
	 * The presets of a type: the theme's (with the current choice), then the user's from the Site Editor.
	 *
	 * @param string[] $path The path in the settings, like array( 'color', 'palette' ).
	 * @return array[]
	 */
	private static function get_presets( $path ) {
		$origins = wp_get_global_settings( $path );
		$presets = array();
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			if ( isset( $origins[ $origin ] ) && is_array( $origins[ $origin ] ) ) {
				$presets = array_merge( $presets, $origins[ $origin ] );
			}
		}
		return $presets;
	}

	/**
	 * Whether a style value refers to a font family preset.
	 *
	 * @param string $value A style value, like "var:preset|font-family|body" or "var(--wp--preset--font-family--body)".
	 * @param string $slug  The preset's slug.
	 * @return bool
	 */
	private static function refers_to( $value, $slug ) {
		return '' !== $slug && ( false !== strpos( $value, 'var:preset|font-family|' . $slug ) || false !== strpos( $value, '--wp--preset--font-family--' . _wp_to_kebab_case( $slug ) . ')' ) );
	}

	/**
	 * A value from nested data.
	 *
	 * @param array    $data The data.
	 * @param string[] $path The keys.
	 * @return string The value, empty when it isn't a string.
	 */
	private static function get( $data, $path ) {
		foreach ( $path as $key ) {
			if ( ! is_array( $data ) || ! isset( $data[ $key ] ) ) {
				return '';
			}
			$data = $data[ $key ];
		}
		return is_string( $data ) ? $data : '';
	}
}

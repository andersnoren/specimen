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
		<a class="svs__details-edit svs__viewer-button" href="<?php echo esc_url( admin_url( $path ) ); ?>"><?php echo esc_html( 'color' === $group ? __( 'Edit colors', 'style-variation-switcher' ) : __( 'Edit typography', 'style-variation-switcher' ) ); ?></a>
		<?php
	}

	/**
	 * The colors: the pairs the theme sets, with their contrast, then each palette color with its value, its slug and
	 * its contrast as text on the background. The values are printed as written; the script resolves them and fills
	 * in the contrast.
	 */
	private static function the_colors() {
		$styles     = wp_get_global_styles();
		$background = self::get( $styles, array( 'color', 'background' ) );
		$palette    = self::get_palette();
		$on         = self::get_color_name( $background, $palette );
		?>
		<p class="svs__details-heading"><?php esc_html_e( 'Contrast', 'style-variation-switcher' ); ?></p>
		<ul class="svs__pairs" data-background="<?php echo esc_attr( $background ); ?>">
			<?php foreach ( self::get_pairs( $styles, $background ) as $pair ) : ?>
				<li class="svs__pair" data-fg="<?php echo esc_attr( $pair['fg'] ); ?>" data-bg="<?php echo esc_attr( $pair['bg'] ); ?>">
					<span class="svs__pair-sample" aria-hidden="true">Aa</span>
					<span class="svs__pair-name"><span><?php echo esc_html( $pair['label'] ); ?></span></span>
					<span class="svs__ratio"></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="svs__details-heading"><?php esc_html_e( 'Palette', 'style-variation-switcher' ); ?></p>
		<p class="svs__details-intro">
			<?php
			echo esc_html(
				$on
					/* translators: %s: The background color's name, like "Base". */
					? sprintf( __( 'Contrast as text on %s. AA needs 4.5:1, or 3:1 for large text.', 'style-variation-switcher' ), $on )
					: __( 'Contrast as text on the background. AA needs 4.5:1, or 3:1 for large text.', 'style-variation-switcher' )
			);
			?>
		</p>
		<ul class="svs__colors">
			<?php
			foreach ( $palette as $color ) :
				$slug     = isset( $color['slug'] ) ? (string) $color['slug'] : '';
				$variable = 'var(--wp--preset--color--' . _wp_to_kebab_case( $slug ) . ')';
				?>
				<li class="svs__color<?php echo $color['divider'] ? ' has-divider' : ''; ?>" data-color="<?php echo esc_attr( $color['color'] ); ?>">
					<span class="svs__color-swatch" aria-hidden="true"></span>
					<span class="svs__color-text">
						<span class="svs__color-name"><?php echo esc_html( isset( $color['name'] ) ? $color['name'] : $slug ); ?></span>
						<span class="svs__color-values">
							<?php self::the_copy_button( $color['color'], $color['color'] ); ?>
							<?php
							if ( '' !== $slug ) {
								self::the_copy_button( $slug, $variable );
							}
							?>
						</span>
					</span>
					<span class="svs__ratio"></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<span class="svs__details-status" role="status"></span>
		<?php
	}

	/**
	 * A value that copies on click, with a copy icon on hover and focus. The slug copies as its CSS variable.
	 *
	 * @param string $text  What it shows.
	 * @param string $value What it copies.
	 */
	private static function the_copy_button( $text, $value ) {
		?>
		<?php /* translators: %s: A value, like "#f7f2e8" or "var(--wp--preset--color--base)". */ ?>
		<button type="button" class="svs__copy-value" data-value="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Copy %s', 'style-variation-switcher' ), $value ) ); ?>" title="<?php echo esc_attr( $value ); ?>">
			<span class="svs__copy-text"><?php echo esc_html( $text ); ?></span>
			<?php Switcher::the_icon( 'copy', 'svs__copy-icon' ); ?>
		</button>
		<?php
	}

	/**
	 * The color pairs the theme sets, as text on a background: the page's text, then elements (with their hover
	 * colors), then blocks with a background of their own, then the headings by level. A missing text or background
	 * is inherited, as on the page. Blocks with only a text color are left out: they often sit on a background set
	 * elsewhere, like a tagline in a dark header, so the pair could be wrong. The same pair is shown once, under its first
	 * name, and there are at most eight (filterable), so the list stays short.
	 *
	 * @param array  $styles     The merged styles.
	 * @param string $background The page's background.
	 * @return array[] Each with "label", "fg" and "bg".
	 */
	private static function get_pairs( $styles, $background ) {
		$text     = self::get( $styles, array( 'color', 'text' ) );
		$nodes    = array(
			array( __( 'Text', 'style-variation-switcher' ), array() ),
			array( __( 'Links', 'style-variation-switcher' ), array( 'elements', 'link' ) ),
			array( __( 'Link hover', 'style-variation-switcher' ), array( 'elements', 'link', ':hover' ) ),
			array( __( 'Headings', 'style-variation-switcher' ), array( 'elements', 'heading' ) ),
			array( __( 'Buttons', 'style-variation-switcher' ), array( 'elements', 'button' ) ),
			array( __( 'Button hover', 'style-variation-switcher' ), array( 'elements', 'button', ':hover' ) ),
			array( __( 'Captions', 'style-variation-switcher' ), array( 'elements', 'caption' ) ),
		);
		$registry = \WP_Block_Type_Registry::get_instance();
		foreach ( isset( $styles['blocks'] ) && is_array( $styles['blocks'] ) ? $styles['blocks'] : array() as $name => $block ) {
			// A separator's colors are the line's, not text.
			if ( 'core/separator' === $name || ! self::get( $block, array( 'color', 'background' ) ) ) {
				continue;
			}
			$type    = $registry->get_registered( $name );
			$title   = $type && $type->title ? $type->title : $name;
			$nodes[] = array( $title, array( 'blocks', $name ) );
			/* translators: %s: A block's name, like "Code". */
			$nodes[] = array( sprintf( __( '%s hover', 'style-variation-switcher' ), $title ), array( 'blocks', $name, ':hover' ) );
		}
		foreach ( range( 1, 6 ) as $level ) {
			/* translators: %d: A heading level, 1 to 6. */
			$nodes[] = array( sprintf( __( 'Heading %d', 'style-variation-switcher' ), $level ), array( 'elements', 'h' . $level ) );
		}

		$pairs = array();
		foreach ( $nodes as $node ) {
			list( $label, $path ) = $node;
			// A hover state inherits from its element or block, which inherits from the page.
			$parent = ':hover' === end( $path ) ? array_slice( $path, 0, -1 ) : array();
			$fg     = self::get( $styles, array_merge( $path, array( 'color', 'text' ) ) );
			$bg     = self::get( $styles, array_merge( $path, array( 'color', 'background' ) ) );
			if ( ! $fg && ! $bg ) {
				continue;
			}
			$fg  = $fg ? $fg : ( $parent ? self::get( $styles, array_merge( $parent, array( 'color', 'text' ) ) ) : '' );
			$fg  = $fg ? $fg : $text;
			$bg  = $bg ? $bg : ( $parent ? self::get( $styles, array_merge( $parent, array( 'color', 'background' ) ) ) : '' );
			$bg  = $bg ? $bg : $background;
			$key = strtolower( $fg . '|' . $bg );
			if ( ! $fg || isset( $pairs[ $key ] ) ) {
				continue;
			}
			$pairs[ $key ] = array(
				'label' => $label,
				'fg'    => $fg,
				'bg'    => $bg,
			);
		}

		/**
		 * Filters how many color pairs the details view shows.
		 *
		 * @param int $limit The most pairs. Default 8.
		 */
		$limit = max( 1, (int) apply_filters( 'style_variation_switcher_color_pairs_limit', 8 ) );
		return array_slice( array_values( $pairs ), 0, $limit );
	}

	/**
	 * Whether color tiles show a dot when the preset's color pairs fall short of AA. For users who can edit the
	 * theme, who can do something about it.
	 *
	 * @return bool
	 */
	public static function shows_contrast_dots() {
		/**
		 * Filters whether color and style tiles show a dot when their color pairs fall short of AA for text.
		 *
		 * @param bool $show Whether to show the dots. Default: whether the user can edit theme options.
		 */
		return (bool) apply_filters( 'style_variation_switcher_show_contrast_dots', current_user_can( 'edit_theme_options' ) );
	}

	/**
	 * The names of a variation's color pairs that fall short of AA for text (4.5:1), worked out on the server from
	 * the theme's styles with the variation's over them. Pairs with a color that can't be read here (anything but
	 * hex, rgb() and hsl(), or not opaque) are skipped, so there's no dot rather than a wrong one.
	 *
	 * @param array $data Theme.json data of a variation, or the theme's defaults.
	 * @return string[] The pairs' names, like "Links".
	 */
	public static function get_low_contrast_pairs( $data ) {
		$merged = Variations::get_merged_styles( $data );
		$styles = $merged['styles'];
		$low    = array();
		foreach ( self::get_pairs( $styles, self::get( $styles, array( 'color', 'background' ) ) ) as $pair ) {
			$fg = self::parse_color( Variations::get_color( $pair['fg'], $merged['palette'] ) );
			$bg = self::parse_color( Variations::get_color( $pair['bg'], $merged['palette'] ) );
			if ( $fg && $bg && self::contrast( $fg, $bg ) < 4.5 ) {
				$low[] = $pair['label'];
			}
		}
		return $low;
	}

	/**
	 * A CSS color as sRGB: hex, rgb() and hsl(), with commas or spaces, plus black and white.
	 *
	 * @param string $value The color.
	 * @return int[]|null Red, green and blue, 0–255, or null when it can't be read or isn't opaque.
	 */
	private static function parse_color( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$named = array(
			'black' => '#000000',
			'white' => '#ffffff',
		);
		$value = isset( $named[ $value ] ) ? $named[ $value ] : $value;
		if ( preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value, $match ) ) {
			$hex = $match[1];
			if ( strlen( $hex ) <= 4 ) {
				$hex = preg_replace( '/(.)/', '$1$1', $hex );
			}
			if ( 8 === strlen( $hex ) && 'ff' !== substr( $hex, 6, 2 ) ) {
				return null;
			}
			return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
		}
		if ( ! preg_match( '/^(rgba?|hsla?)\(\s*([^)]*)\)$/', $value, $match ) ) {
			return null;
		}
		$parts = preg_split( '/[\s,\/]+/', trim( $match[2] ) );
		if ( count( $parts ) < 3 ) {
			return null;
		}
		if ( isset( $parts[3] ) ) {
			$alpha = '%' === substr( $parts[3], -1 ) ? (float) $parts[3] / 100 : (float) $parts[3];
			if ( $alpha < 1 ) {
				return null;
			}
		}
		if ( 'r' === $match[1][0] ) {
			$rgb = array();
			foreach ( array_slice( $parts, 0, 3 ) as $part ) {
				$rgb[] = (int) round( max( 0, min( 255, '%' === substr( $part, -1 ) ? (float) $part * 2.55 : (float) $part ) ) );
			}
			return $rgb;
		}
		// Hue in degrees (or turns), saturation and lightness in percent.
		$hue        = 'turn' === substr( $parts[0], -4 ) ? (float) $parts[0] * 360 : (float) $parts[0];
		$hue        = fmod( fmod( $hue, 360 ) + 360, 360 ) / 360;
		$saturation = max( 0, min( 1, (float) $parts[1] / 100 ) );
		$lightness  = max( 0, min( 1, (float) $parts[2] / 100 ) );
		$q          = $lightness < 0.5 ? $lightness * ( 1 + $saturation ) : $lightness + $saturation - $lightness * $saturation;
		$p          = 2 * $lightness - $q;
		$rgb        = array();
		foreach ( array( $hue + 1 / 3, $hue, $hue - 1 / 3 ) as $t ) {
			$t     = $t < 0 ? $t + 1 : ( $t > 1 ? $t - 1 : $t );
			$c     = $t < 1 / 6 ? $p + ( $q - $p ) * 6 * $t : ( $t < 1 / 2 ? $q : ( $t < 2 / 3 ? $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6 : $p ) );
			$rgb[] = (int) round( $c * 255 );
		}
		return $rgb;
	}

	/**
	 * The WCAG contrast ratio of two sRGB colors, as the script works it out.
	 *
	 * @param int[] $one A color.
	 * @param int[] $two Another color.
	 * @return float
	 */
	private static function contrast( $one, $two ) {
		$luminance = function ( $rgb ) {
			$channels = array();
			foreach ( $rgb as $channel ) {
				$channel    = $channel / 255;
				$channels[] = $channel <= 0.03928 ? $channel / 12.92 : pow( ( $channel + 0.055 ) / 1.055, 2.4 );
			}
			return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
		};
		$light     = max( $luminance( $one ), $luminance( $two ) );
		$dark      = min( $luminance( $one ), $luminance( $two ) );
		return ( $light + 0.05 ) / ( $dark + 0.05 );
	}

	/**
	 * The name of the palette color a style value refers to, like "Base" for "var:preset|color|base".
	 *
	 * @param string  $value   A style value.
	 * @param array[] $palette The palette.
	 * @return string The name, or empty when the value isn't a palette color.
	 */
	private static function get_color_name( $value, $palette ) {
		foreach ( $palette as $color ) {
			$slug = isset( $color['slug'] ) ? (string) $color['slug'] : '';
			if ( '' !== $slug && ( 'var:preset|color|' . $slug === $value || 'var(--wp--preset--color--' . _wp_to_kebab_case( $slug ) . ')' === $value ) ) {
				return isset( $color['name'] ) ? (string) $color['name'] : $slug;
			}
		}
		return '';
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
	 * The fonts: each family with a sample set as the theme uses it (headings in their weight, case and spacing; the
	 * body as a line of text at its size and line height), the weights and styles it loads, the files that takes,
	 * and what it's used for. Then the font sizes, each drawn at its size (up to 32px) with its value or range.
	 */
	private static function the_typography() {
		$styles = wp_get_global_styles();
		$uses   = array(
			__( 'Body', 'style-variation-switcher' )     => self::get( $styles, array( 'typography', 'fontFamily' ) ),
			__( 'Headings', 'style-variation-switcher' ) => self::get( $styles, array( 'elements', 'heading', 'typography', 'fontFamily' ) ),
			__( 'Buttons', 'style-variation-switcher' )  => self::get( $styles, array( 'elements', 'button', 'typography', 'fontFamily' ) ),
		);
		$set    = array(
			__( 'Headings', 'style-variation-switcher' ) => self::get_type_style( $styles, array( 'elements', 'heading', 'typography' ), array( 'fontWeight', 'fontStyle', 'textTransform', 'letterSpacing' ) ),
			__( 'Buttons', 'style-variation-switcher' )  => self::get_type_style( $styles, array( 'elements', 'button', 'typography' ), array( 'fontWeight', 'fontStyle', 'textTransform', 'letterSpacing' ) ),
		);
		$body   = self::get_type_style( $styles, array( 'typography' ), array( 'fontWeight', 'fontStyle', 'letterSpacing' ) );
		$cap    = 'calc(32 * var(--svs-u))';
		?>
		<p class="svs__details-heading"><?php esc_html_e( 'Fonts', 'style-variation-switcher' ); ?></p>
		<ul class="svs__fonts">
			<?php
			foreach ( self::get_fonts( $uses, (string) wp_json_encode( $styles ) ) as $font ) :
				$family  = 'font-family: ' . $font['family'] . ';';
				$used    = array_intersect( array_keys( $set ), $font['uses'] );
				$is_body = in_array( __( 'Body', 'style-variation-switcher' ), $font['uses'], true );
				?>
				<li class="svs__font">
					<?php // The same sample for every font, set as the theme uses it: its first use's weight, style, case and spacing. ?>
					<span class="svs__font-sample" style="<?php echo esc_attr( $family . ( $used ? $set[ reset( $used ) ] : ( $is_body ? $body : '' ) ) ); ?>">
						<?php /* translators: A sample line of text, shown in each font. A pangram in your language works well. */ ?>
						<span><?php esc_html_e( 'The quick brown fox jumps over the lazy dog.', 'style-variation-switcher' ); ?></span>
						<span>0123456789 &amp; ? ! @ # % ( ) “ ” ’ – —</span>
					</span>
					<span class="svs__font-head">
						<span class="svs__font-name"><?php echo esc_html( $font['name'] ); ?></span>
						<?php if ( $font['uses'] ) : ?>
							<span class="svs__font-uses"><?php echo esc_html( wp_sprintf( '%l', $font['uses'] ) ); ?></span>
						<?php endif; ?>
					</span>
					<?php
					$meta = array();
					if ( $font['faces'] ) {
						$meta[] = self::describe_faces( $font['faces'] );
					}
					if ( $font['files'] ) {
						/* translators: %d: The number of font files. */
						$files  = sprintf( _n( '%d file', '%d files', $font['files'], 'style-variation-switcher' ), $font['files'] );
						$meta[] = null === $font['bytes'] ? $files : $files . ', ' . size_format( $font['bytes'], $font['bytes'] < MB_IN_BYTES ? 0 : 1 );
					}
					?>
					<?php if ( $meta ) : ?>
						<span class="svs__font-meta"><?php echo esc_html( implode( ' · ', $meta ) ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<p class="svs__details-heading"><?php esc_html_e( 'Font sizes', 'style-variation-switcher' ); ?></p>
		<ul class="svs__sizes">
			<?php
			$body_family = self::to_css( self::get( $styles, array( 'typography', 'fontFamily' ) ) );
			foreach ( self::get_presets( array( 'typography', 'fontSizes' ) ) as $size ) :
				if ( empty( $size['size'] ) || empty( $size['slug'] ) ) {
					continue;
				}
				// Drawn with the page's own value for the size, so fluid sizes show as they are at this width.
				$draw = 'font-size: min(var(--wp--preset--font-size--' . _wp_to_kebab_case( $size['slug'] ) . '), ' . $cap . ');' . ( $body_family ? ' font-family: ' . $body_family . ';' : '' );
				?>
				<li class="svs__size">
					<span class="svs__size-name" style="<?php echo esc_attr( $draw ); ?>"><?php echo esc_html( isset( $size['name'] ) ? $size['name'] : $size['slug'] ); ?></span>
					<span class="svs__size-value"><?php echo esc_html( self::get_size_range( $size ) ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Typography from the styles as inline CSS, like "font-weight: 500; text-transform: uppercase;". Values that
	 * aren't strings (like a "ref") are left out.
	 *
	 * @param array    $styles     The merged styles.
	 * @param string[] $path       The path to a typography object.
	 * @param string[] $properties The properties to include, in theme.json's names.
	 * @return string
	 */
	private static function get_type_style( $styles, $path, $properties ) {
		$css = '';
		foreach ( $properties as $property ) {
			$value = self::to_css( self::get( $styles, array_merge( $path, array( $property ) ) ) );
			if ( '' !== $value && ! preg_match( '/[;{}<>]/', $value ) ) {
				$css .= ' ' . _wp_to_kebab_case( $property ) . ': ' . $value . ';';
			}
		}
		return $css;
	}

	/**
	 * A font's faces in short: "200–800, with italics" when the italics have the same weights as the upright faces,
	 * else the list, like "400, 700, 400 italic".
	 *
	 * @param string[] $faces Faces, like "200–800" and "200–800 italic".
	 * @return string
	 */
	private static function describe_faces( $faces ) {
		$upright = array();
		$italic  = array();
		foreach ( $faces as $face ) {
			if ( ' italic' === substr( $face, -7 ) ) {
				$italic[] = substr( $face, 0, -7 );
			} else {
				$upright[] = $face;
			}
		}
		if ( $upright && $italic === $upright ) {
			/* translators: %s: Font weights, like "200–800" or "400, 700". */
			return sprintf( __( '%s, with italics', 'style-variation-switcher' ), implode( ', ', $upright ) );
		}
		return implode( ', ', $faces );
	}

	/**
	 * A style value as CSS: "var:preset|font-size|small" becomes var(--wp--preset--font-size--small).
	 *
	 * @param string $value A style value.
	 * @return string
	 */
	private static function to_css( $value ) {
		if ( 0 !== strpos( $value, 'var:' ) ) {
			return $value;
		}
		$parts = explode( '|', substr( $value, 4 ) );
		return 'var(--wp--' . implode( '--', array_map( '_wp_to_kebab_case', $parts ) ) . ')';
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
					'src'    => array(),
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
				// The browser loads one source per face: the first it supports, usually the first listed.
				$src = isset( $face['src'] ) ? ( is_array( $face['src'] ) ? reset( $face['src'] ) : $face['src'] ) : '';
				if ( is_string( $src ) && '' !== $src ) {
					$fonts[ $key ]['src'][ $src ] = $src;
				}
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
			// The files and their total size, when every file can be found on the server.
			$fonts[ $key ]['files'] = count( $font['src'] );
			$fonts[ $key ]['bytes'] = $font['src'] ? 0 : null;
			foreach ( $font['src'] as $src ) {
				$path = self::get_font_path( $src );
				if ( ! $path ) {
					$fonts[ $key ]['bytes'] = null;
					break;
				}
				$fonts[ $key ]['bytes'] += filesize( $path );
			}
			$fonts[ $key ]['uses'] = array_values( $fonts[ $key ]['uses'] );
		}
		return array_values( $fonts );
	}

	/**
	 * A font file's path on the server: "file:./" paths in the theme (the child theme's, then the parent's), and
	 * addresses in the content folder, like the Font Library's uploads.
	 *
	 * @param string $src A font face's source.
	 * @return string The path, or an empty string when it isn't found.
	 */
	private static function get_font_path( $src ) {
		if ( 0 === strpos( $src, 'file:./' ) ) {
			$path = get_theme_file_path( substr( $src, 7 ) );
		} else {
			$url  = set_url_scheme( $src, 'http' );
			$base = set_url_scheme( content_url(), 'http' );
			$path = 0 === strpos( $url, $base . '/' ) ? WP_CONTENT_DIR . substr( strtok( $url, '?#' ), strlen( $base ) ) : '';
		}
		return $path && false === strpos( $path, '..' ) && is_file( $path ) ? $path : '';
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

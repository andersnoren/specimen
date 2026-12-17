<?php
/**
 * The details view for the current choice: the colors with their values and contrast, and the fonts with their weights
 * and sizes.
 *
 * @package Specimen
 */

namespace Anders_Noren\Specimen;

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
		return (bool) apply_filters( 'specimen_show_details', 'visitor' === $type ? (bool) Settings::get( 'visitor_details' ) : true, $type );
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
			/* translators: The name, for screen readers, of the "Details" button next to the Colors group. It opens the color details. */
			'color'      => __( 'Color details', 'specimen-style-switcher' ),
			/* translators: The name, for screen readers, of the "Details" button next to the Typography group. It opens the typography details. */
			'typography' => __( 'Typography details', 'specimen-style-switcher' ),
		);
		?>
		<button type="button" class="specimen__details-button" aria-controls="specimen-details-<?php echo esc_attr( $group ); ?>" aria-expanded="false" aria-label="<?php echo esc_attr( $labels[ $group ] ); ?>" data-specimen-details="<?php echo esc_attr( $group ); ?>">
			<span aria-hidden="true"><?php /* translators: The visible label of the button next to the Colors and Typography groups that opens their details. Screen readers get "Color details" or "Typography details" instead. */ esc_html_e( 'Details', 'specimen-style-switcher' ); ?></span>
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
		<div id="specimen-details-<?php echo esc_attr( $group ); ?>" class="specimen__details" role="region" aria-labelledby="specimen-details-title-<?php echo esc_attr( $group ); ?>" hidden>
			<div class="specimen__details-head">
				<button type="button" class="specimen__details-back" aria-label="<?php /* translators: A button label for screen readers in the color and typography details: goes back to the switcher's groups of styles and presets. */ esc_attr_e( 'Back to the styles', 'specimen-style-switcher' ); ?>">
					<svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false"><path d="M14 17l-5-5 5-5" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
				</button>
				<p class="specimen__details-title" id="specimen-details-title-<?php echo esc_attr( $group ); ?>">
					<span class="specimen__group-name"><?php echo esc_html( $title ); ?></span>
					<span class="specimen__group-current"><?php echo esc_html( $current ); ?></span>
				</p>
				<?php self::the_edit_link( $group ); ?>
			</div>
			<?php // The group's tiles, to pick another preset without leaving the details; filled by the script. ?>
			<div class="specimen__grid specimen__grid--row" role="group" aria-label="<?php echo esc_attr( $title ); ?>" data-group="<?php echo esc_attr( $group ); ?>"></div>
			<div class="specimen__details-body">
				<?php
				if ( 'color' === $group ) {
					self::the_colors();
				} else {
					self::the_typography();
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * A link to the group's screen in the Site Editor, for users who can edit the theme's styles: a pencil at the end
	 * of the heading row, in view without scrolling, named in its label and tooltip.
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
		<?php
		$label = 'color' === $group
			/* translators: The label of a pencil in the color details. It opens the Colors section of the Site Editor's Styles screen. */
			? __( 'Edit colors', 'specimen-style-switcher' )
			/* translators: The label of a pencil in the typography details. It opens the Typography section of the Site Editor's Styles screen. */
			: __( 'Edit typography', 'specimen-style-switcher' );
		?>
		<a class="specimen__details-edit" href="<?php echo esc_url( admin_url( $path ) ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" data-name="<?php echo esc_attr( $label ); ?>">
			<?php Switcher::the_icon( 'pencil', 'specimen__details-edit-icon' ); ?>
		</a>
		<?php
	}

	/**
	 * The colors: the pairs the theme sets, with their contrast, then each palette color with its value and slug,
	 * to copy. The values are printed as written; the script resolves them and fills
	 * in the contrast.
	 */
	private static function the_colors() {
		$styles     = wp_get_global_styles();
		$background = self::get( $styles, array( 'color', 'background' ) );
		$palette    = self::get_palette();
		?>
		<p class="specimen__details-heading"><?php /* translators: A heading in the color details, over the contrast of each color pair. Not the theme color some themes call "Contrast". */ esc_html_e( 'Contrast', 'specimen-style-switcher' ); ?></p>
		<?php // The summary is filled in by the script, which works out the ratios. ?>
		<p class="specimen__details-intro"></p>
		<ul class="specimen__pairs" data-background="<?php echo esc_attr( $background ); ?>">
			<?php foreach ( self::get_pairs( $styles, $background ) as $pair ) : ?>
				<li class="specimen__pair" data-fg="<?php echo esc_attr( $pair['fg'] ); ?>" data-bg="<?php echo esc_attr( $pair['bg'] ); ?>">
					<span class="specimen__pair-sample" aria-hidden="true">Aa</span>
					<span class="specimen__pair-name">
						<span><?php echo esc_html( $pair['label'] ); ?></span>
						<?php
						/* translators: 1: The text color, like "Contrast 2". 2: The background color, like "Base". */
						$colors = sprintf( __( '%1$s on %2$s', 'specimen-style-switcher' ), self::get_color_label( $pair['fg'], $palette ), self::get_color_label( $pair['bg'], $palette ) );
						?>
						<span class="specimen__pair-colors"><span><?php echo esc_html( $colors ); ?></span></span>
					</span>
					<span class="specimen__ratio"></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php
		$dots = '<span class="specimen__fold-dots" aria-hidden="true">';
		foreach ( array_slice( $palette, 0, 6 ) as $color ) {
			$dots .= '<span style="background: ' . esc_attr( $color['color'] ) . '"></span>';
		}
		$dots .= '</span>';
		self::the_fold_start(
			'palette',
			/* translators: The heading of a folded section in the color details, listing the colors of the palette. */
			__( 'Palette', 'specimen-style-switcher' ),
			/* translators: %d: The number of colors in the palette. */
			sprintf( _n( '%d color', '%d colors', count( $palette ), 'specimen-style-switcher' ), count( $palette ) ),
			$dots
		);
		?>
		<ul class="specimen__colors specimen__fold-content" id="specimen-fold-palette">
			<?php
			foreach ( $palette as $color ) :
				$slug     = isset( $color['slug'] ) ? (string) $color['slug'] : '';
				$variable = 'var(--wp--preset--color--' . _wp_to_kebab_case( $slug ) . ')';
				?>
				<li class="specimen__color<?php echo $color['divider'] ? ' has-divider' : ''; ?>" data-color="<?php echo esc_attr( $color['color'] ); ?>">
					<span class="specimen__color-swatch" aria-hidden="true"></span>
					<span class="specimen__color-text">
						<span class="specimen__color-name"><?php echo esc_html( isset( $color['name'] ) ? $color['name'] : $slug ); ?></span>
						<?php
						// The slug under the name, as its machine form, copying the CSS variable.
						if ( '' !== $slug ) {
							self::the_copy_button( $slug, $variable );
						}
						?>
					</span>
					<?php // The value apart, on the right: what the name stands for in this preset. ?>
					<span class="specimen__color-value"><?php self::the_copy_button( $color['color'], $color['color'] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		</div>
		<span class="specimen__details-status" role="status"></span>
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
		<?php /* translators: %s: The value the button copies: a color, like #f7f2e8, or the CSS variable of a palette color. */ ?>
		<button type="button" class="specimen__copy-value" data-value="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Copy %s', 'specimen-style-switcher' ), $value ) ); ?>" title="<?php echo esc_attr( $value ); ?>">
			<span class="specimen__copy-text"><?php echo esc_html( $text ); ?></span>
			<?php Switcher::the_icon( 'copy', 'specimen__copy-icon' ); ?>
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
		// "inherit", "currentColor" and the like aren't colors of their own: such a color is the one it inherits.
		$color = function ( $path ) use ( $styles ) {
			$value = self::get( $styles, $path );
			return is_string( $value ) && in_array( strtolower( trim( $value ) ), array( 'inherit', 'currentcolor', 'unset', 'initial', 'revert', 'revert-layer' ), true ) ? '' : $value;
		};
		$text  = $color( array( 'color', 'text' ) );
		$nodes = array(
			/* translators: A color pair in the color details: the body text on the background. */
			array( __( 'Text', 'specimen-style-switcher' ), array() ),
			/* translators: A color pair in the color details: links. */
			array( __( 'Links', 'specimen-style-switcher' ), array( 'elements', 'link' ) ),
			/* translators: A color pair in the color details: links while the pointer is over them. */
			array( __( 'Link hover', 'specimen-style-switcher' ), array( 'elements', 'link', ':hover' ) ),
			/* translators: Headings. In the color details, the name of a color pair (the headings' colors); in the typography details, a label over the font sizes meant for headings. */
			array( __( 'Headings', 'specimen-style-switcher' ), array( 'elements', 'heading' ) ),
			/* translators: A color pair in the color details: buttons. */
			array( __( 'Buttons', 'specimen-style-switcher' ), array( 'elements', 'button' ) ),
			/* translators: A color pair in the color details: buttons while the pointer is over them. */
			array( __( 'Button hover', 'specimen-style-switcher' ), array( 'elements', 'button', ':hover' ) ),
			/* translators: A color pair in the color details: captions, like those under images. */
			array( __( 'Captions', 'specimen-style-switcher' ), array( 'elements', 'caption' ) ),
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
			/* translators: %s: A block's name, like "Code". A color pair in the color details: the block while the pointer is over it. */
			$nodes[] = array( sprintf( __( '%s hover', 'specimen-style-switcher' ), $title ), array( 'blocks', $name, ':hover' ) );
		}
		foreach ( range( 1, 6 ) as $level ) {
			/* translators: %d: A heading level, 1 to 6. */
			$nodes[] = array( sprintf( __( 'Heading %d', 'specimen-style-switcher' ), $level ), array( 'elements', 'h' . $level ) );
		}

		$pairs = array();
		foreach ( $nodes as $node ) {
			list( $label, $path ) = $node;
			// A hover state inherits from its element or block, which inherits from the page.
			$parent = ':hover' === end( $path ) ? array_slice( $path, 0, -1 ) : array();
			$fg     = $color( array_merge( $path, array( 'color', 'text' ) ) );
			$bg     = $color( array_merge( $path, array( 'color', 'background' ) ) );
			if ( ! $fg && ! $bg ) {
				continue;
			}
			$fg  = $fg ? $fg : ( $parent ? $color( array_merge( $parent, array( 'color', 'text' ) ) ) : '' );
			$fg  = $fg ? $fg : $text;
			$bg  = $bg ? $bg : ( $parent ? $color( array_merge( $parent, array( 'color', 'background' ) ) ) : '' );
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
		$limit = max( 1, (int) apply_filters( 'specimen_color_pairs_limit', 8 ) );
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
		return (bool) apply_filters( 'specimen_show_contrast_dots', current_user_can( 'edit_theme_options' ) );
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
	 * A color as people know it: the palette color's name, or the value as written, like "#1a1a1a".
	 *
	 * @param string  $value   A style value.
	 * @param array[] $palette The palette.
	 * @return string
	 */
	private static function get_color_label( $value, $palette ) {
		$name = self::get_color_name( $value, $palette );
		return '' !== $name ? $name : $value;
	}

	/**
	 * The name of the palette color a style value refers to, like "Base" for "var:preset|color|base", or that has
	 * the same value.
	 *
	 * @param string  $value   A style value.
	 * @param array[] $palette The palette.
	 * @return string The name, or empty when the value isn't a palette color.
	 */
	private static function get_color_name( $value, $palette ) {
		foreach ( $palette as $color ) {
			$slug   = isset( $color['slug'] ) ? (string) $color['slug'] : '';
			$refers = '' !== $slug && ( 'var:preset|color|' . $slug === $value || 'var(--wp--preset--color--' . _wp_to_kebab_case( $slug ) . ')' === $value );
			// A value written out, like "#ffffff", that's also in the palette.
			if ( $refers || ( isset( $color['color'] ) && strtolower( (string) $color['color'] ) === strtolower( $value ) ) ) {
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
	 * The fonts, the body font first: each family with the same sample, its files and their size, the weights and
	 * styles it loads, and which aren't used in the styles. Then the font sizes, with their values or ranges, and
	 * heading sizes apart from the rest.
	 */
	private static function the_typography() {
		$styles = wp_get_global_styles();
		// No list of uses: fonts can be set on any element, block or heading level, so a list would look complete
		// without being so. In the order of the tiles' "Aa": the headings' font, then the body's, then the others the
		// styles use, then the ones they don't, each group in the theme's order.
		$body  = (string) self::get( $styles, array( 'typography', 'fontFamily' ) );
		$fonts = self::get_fonts(
			array(
				'heading' => Variations::get_heading_font( array( 'styles' => $styles ), array(), $body ),
				'body'    => $body,
			),
			(string) wp_json_encode( $styles )
		);
		$order = array();
		foreach ( array_values( $fonts ) as $index => $font ) {
			$rank    = in_array( 'heading', $font['uses'], true ) ? 0 : ( in_array( 'body', $font['uses'], true ) ? 1 : ( $font['uses'] ? 2 : 3 ) );
			$order[] = $rank * 1000 + $index;
		}
		$fonts = array_values( $fonts );
		array_multisort( $order, $fonts );
		?>
		<p class="specimen__details-heading"><?php /* translators: A heading in the typography details, over the fonts the current choice loads. */ esc_html_e( 'Fonts', 'specimen-style-switcher' ); ?></p>
		<ul class="specimen__fonts">
			<?php foreach ( $fonts as $font ) : ?>
				<li class="specimen__font">
					<?php // The same sample for every font, at its regular weight, so they compare side by side. ?>
					<span class="specimen__font-sample" style="<?php echo esc_attr( 'font-family: ' . $font['family'] . ';' ); ?>">
						<?php /* translators: A sample line of text, shown in each font. A pangram in your language works well. */ ?>
						<span><?php esc_html_e( 'The quick brown fox jumps over the lazy dog.', 'specimen-style-switcher' ); ?></span>
						<span>0123456789 &amp; ? ! @ # % ( ) “ ” ’ – —</span>
					</span>
					<span class="specimen__font-head">
						<span class="specimen__font-name"><?php echo esc_html( $font['name'] ); ?></span>
						<?php if ( $font['files'] ) : ?>
							<span class="specimen__font-files">
								<?php
								/* translators: %d: The number of font files. */
								$files = sprintf( _n( '%d file', '%d files', $font['files'], 'specimen-style-switcher' ), $font['files'] );
								/* translators: 1: A number of files, like "2 files". 2: Their total size, like "196 KB". */
								echo esc_html( null === $font['bytes'] ? $files : sprintf( _x( '%1$s (%2$s)', 'number of font files, total size', 'specimen-style-switcher' ), $files, size_format( $font['bytes'], $font['bytes'] < MB_IN_BYTES ? 0 : 1 ) ) );
								?>
							</span>
						<?php endif; ?>
					</span>
					<?php
					$meta = array();
					if ( $font['faces'] ) {
						$meta[] = self::describe_faces( $font['faces'] );
					}
					if ( ! $font['uses'] ) {
						// WordPress loads a theme's fonts whether or not anything uses them.
						/* translators: Said of a font in the typography details: the theme loads it, but none of its styles uses it. */
						$meta[] = __( 'Not used in the styles', 'specimen-style-switcher' );
					}
					?>
					<?php if ( $meta ) : ?>
						<span class="specimen__font-meta"><?php echo esc_html( implode( ' · ', $meta ) ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php
		// Sizes for headings ("heading-1", "h1", "Heading 1") apart from the rest, after a line and a "Headings" label,
		// when a theme has both. The others need no label: they're what "Font sizes" leads you to expect.
		$runs = array();
		foreach ( self::get_presets( array( 'typography', 'fontSizes' ) ) as $size ) {
			if ( empty( $size['size'] ) ) {
				continue;
			}
			$slug       = isset( $size['slug'] ) ? (string) $size['slug'] : '';
			$name       = isset( $size['name'] ) ? (string) $size['name'] : $slug;
			$is_heading = (bool) ( preg_match( '/^(heading-?|h)\d$/i', $slug ) || preg_match( '/^(heading\s*|h)\d$/i', $name ) );
			$last       = count( $runs ) - 1;
			if ( $last < 0 || $runs[ $last ]['heading'] !== $is_heading ) {
				$runs[] = array(
					'heading' => $is_heading,
					'sizes'   => array(),
				);
				++$last;
			}
			$runs[ $last ]['sizes'][] = array( $name, self::get_size_range( $size ) );
		}
		// Folded behind a row with how many sizes there are and the span from the smallest to the largest, in px.
		$count = 0;
		$low   = null;
		$high  = null;
		foreach ( $runs as $run ) {
			foreach ( $run['sizes'] as $size ) {
				++$count;
				if ( preg_match( '/^([\d.]+)(?:–([\d.]+))?px$/', $size[1], $match ) ) {
					$low  = null === $low ? (float) $match[1] : min( $low, (float) $match[1] );
					$high = max( (float) $high, (float) ( isset( $match[2] ) && '' !== $match[2] ? $match[2] : $match[1] ) );
				} else {
					$low = false;
				}
			}
		}
		/* translators: %d: The number of font sizes. */
		$summary = sprintf( _n( '%d size', '%d sizes', $count, 'specimen-style-switcher' ), $count );
		if ( $low && $high ) {
			$summary .= ' · ' . ( $low === $high ? $low . 'px' : $low . '–' . $high . 'px' );
		}
		/* translators: The heading of a folded section in the typography details, listing the font sizes. */
		self::the_fold_start( 'sizes', __( 'Font sizes', 'specimen-style-switcher' ), $summary );
		echo '<div class="specimen__fold-content" id="specimen-fold-sizes">';
		foreach ( $runs as $index => $run ) :
			?>
			<?php if ( $run['heading'] && count( $runs ) > 1 ) : ?>
				<p class="specimen__sizes-label<?php echo $index ? ' has-divider' : ''; ?>"><?php /* translators: Headings. In the color details, the name of a color pair (the headings' colors); in the typography details, a label over the font sizes meant for headings. */ esc_html_e( 'Headings', 'specimen-style-switcher' ); ?></p>
			<?php elseif ( $index ) : ?>
				<p class="specimen__sizes-label has-divider"></p>
			<?php endif; ?>
			<ul class="specimen__sizes">
				<?php foreach ( $run['sizes'] as $size ) : ?>
					<li class="specimen__size">
						<span class="specimen__size-name"><?php echo esc_html( $size[0] ); ?></span>
						<span class="specimen__size-value"><?php echo esc_html( $size[1] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php
		endforeach;
		echo '</div></div>';
	}

	/**
	 * The start of a section that folds behind a row with the section's name, a summary, optional dots and a chevron. The section opens and closes in place; the script
	 * keeps it as it was last left. Close with the content's element and this one's: two closing tags.
	 *
	 * @param string $key     The section, like "palette": its content's id is "specimen-fold-{$key}".
	 * @param string $label   Its name, like "Palette".
	 * @param string $summary What's in it, like "9 colors".
	 * @param string $extra   Optional markup after the summary, escaped, like the palette's dots.
	 */
	private static function the_fold_start( $key, $label, $summary, $extra = '' ) {
		?>
		<div class="specimen__fold" data-fold="<?php echo esc_attr( $key ); ?>">
		<button type="button" class="specimen__fold-toggle" aria-expanded="false" aria-controls="specimen-fold-<?php echo esc_attr( $key ); ?>">
			<span class="specimen__fold-label"><?php echo esc_html( $label ); ?></span>
			<span class="specimen__fold-summary">
				<?php // What's in the section, for while it's folded; hidden while it's open, where the list says it. ?>
				<span class="specimen__fold-info">
					<?php echo esc_html( $summary ); ?>
					<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it's built. ?>
				</span>
				<svg class="specimen__fold-chevron" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M10 7l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
			</span>
		</button>
		<?php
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
			return sprintf( __( '%s, with italics', 'specimen-style-switcher' ), implode( ', ', $upright ) );
		}
		return implode( ', ', $faces );
	}

	/**
	 * The font families, with families that use the same font (like Hemingway's "Body" and "Heading", both Lato)
	 * shown once, with their uses together.
	 *
	 * @param array  $uses   Style values by use, like "body" => "var:preset|font-family|body".
	 * @param string $styles All styles, as JSON, for uses elsewhere.
	 * @return array[] Each with "family" (CSS), "name", "faces" (like "400", "400 italic", "100–900"), "uses" (the
	 *                 uses that refer to it, "elsewhere" when only other styles do, or none), "files" and "bytes".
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
						$fonts[ $key ]['uses'][] = 'elsewhere';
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
		if ( 3 !== count( $arguments ) ) {
			return $value;
		}
		$min = self::round_size( $arguments[0] );
		$max = self::round_size( $arguments[2] );
		// "20–23px" when both are in the same unit, else "1rem – 32px".
		if ( preg_match( '/^([\d.]+)([a-z%]+)$/i', $min, $low ) && preg_match( '/^([\d.]+)([a-z%]+)$/i', $max, $high ) && strtolower( $low[2] ) === strtolower( $high[2] ) ) {
			return $low[1] . '–' . $high[1] . $high[2];
		}
		return $min . ' – ' . $max;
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

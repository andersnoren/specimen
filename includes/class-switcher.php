<?php
/**
 * The front-end switcher.
 *
 * @package Style_Variation_Switcher
 */

namespace Anders_Noren\Style_Variation_Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Enqueues the switcher's assets and renders its panel.
 */
final class Switcher {

	const HANDLE = 'style-variation-switcher';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_item' ), 81 );
	}

	/**
	 * Whether to show the switcher on this request.
	 *
	 * @return bool
	 */
	private static function is_shown() {
		return Selection::is_active_request() && array_filter( Variations::get() );
	}

	/**
	 * Whether the floating button shows in the corner. Without it, another toggle opens the panel, and the button
	 * shows only while the panel is open, as its Close button.
	 *
	 * @return bool
	 */
	public static function shows_floating_button() {
		/**
		 * Filters whether the floating button shows, for sites that open the switcher with a toggle of their own,
		 * printed with style_variation_switcher_toggle().
		 *
		 * @param bool $show Whether the floating button shows.
		 */
		return (bool) apply_filters( 'style_variation_switcher_show_floating_button', ! self::uses_admin_bar() );
	}

	/**
	 * Whether the switcher opens from the admin bar: with the placement set to the admin bar, for anyone who sees
	 * the admin bar. Everyone else gets the floating button.
	 *
	 * @return bool
	 */
	private static function uses_admin_bar() {
		return 'admin-bar' === Settings::get( 'placement' ) && is_admin_bar_showing();
	}

	/**
	 * A "Styles" item in the admin bar, with the admin bar placement. The panel's script makes it a toggle.
	 *
	 * @param \WP_Admin_Bar $admin_bar The admin bar.
	 */
	public static function add_admin_bar_item( $admin_bar ) {
		if ( ! self::uses_admin_bar() || ! self::is_shown() ) {
			return;
		}
		$label = '<span class="ab-label">' . esc_html( self::get_button_label() ) . '</span>';

		// WordPress 7.2 draws core icons in the admin bar; before that, the Appearance Dashicon.
		$icon = function_exists( 'wp_is_valid_icon_name' );
		$admin_bar->add_node(
			array(
				'id'    => 'style-variation-switcher',
				'title' => $icon ? $label : '<span class="ab-icon svs-ab-icon" aria-hidden="true"></span>' . $label,
				'href'  => '#',
				'icon'  => $icon ? 'core/styles' : false,
			)
		);
	}

	/**
	 * Enqueue the switcher's styles and scripts.
	 */
	public static function enqueue() {
		if ( ! self::is_shown() ) {
			return;
		}
		$type = Selection::get_switcher_type();

		// Visitors' selection lives in their browser, so pages on different sites of the same domain need keys of their own.
		$storage_key = 'style-variation-switcher|' . home_url( '/' ) . '|' . get_stylesheet();

		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/css/switcher.css', FILE ), array(), self::asset_version( 'assets/css/switcher.css' ) );
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/js/switcher.js', FILE ), array(), self::asset_version( 'assets/js/switcher.js' ), array( 'in_footer' => true ) );
		wp_add_inline_script(
			self::HANDLE,
			'var styleVariationSwitcher = ' . wp_json_encode(
				array(
					'type'       => $type,
					'cookie'     => Selection::COOKIE,
					'path'       => COOKIEPATH,
					'domain'     => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'theme'      => get_stylesheet(),
					'queryVar'   => Selection::get_query_var(),
					'storageKey' => $storage_key,
					'selection'  => Selection::get(),
					'i18n'       => array(
						'loading' => __( 'Loading the styles…', 'style-variation-switcher' ),
					),
				)
			) . ';',
			'before'
		);

		if ( 'visitor' !== $type ) {
			return;
		}

		// The visitor script runs in the head, before the page is drawn, so a visitor coming back to the site is sent to
		// the address with their selection before they see the default styles. It is small, so it's printed inline.
		$visitor_handle = self::HANDLE . '-visitor';
		$visitor_script = file_get_contents( dirname( FILE ) . '/assets/js/visitor.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$home_path      = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		wp_register_script( $visitor_handle, false, array(), VERSION, array( 'in_footer' => false ) );
		wp_enqueue_script( $visitor_handle );
		wp_add_inline_script(
			$visitor_handle,
			'var styleVariationSwitcherVisitor = ' . wp_json_encode(
				array(
					'queryVar'   => Selection::get_query_var(),
					'storageKey' => $storage_key,
					'homePath'   => $home_path ? $home_path : '/',
					// What the server accepted from the address, so a bad link isn't stored and carried along.
					'selection'  => Selection::has_query_var() ? Selection::get() : null,
				)
			) . ";\n" . $visitor_script
		);
	}


	/**
	 * Print one of core's icons, the ones the Site Editor and (since 7.2) the admin menu use, from WordPress's icon
	 * library (7.1+). On older versions, a copy of the same icon.
	 *
	 * @param string $name       Icon name in core's "core" collection: "settings" or "styles".
	 * @param string $class_name Optional. A class for the SVG.
	 */
	private static function the_icon( $name, $class_name = '' ) {
		if ( function_exists( 'wp_get_icon' ) ) {
			$icon = wp_get_icon( 'core/' . $name, array( 'class' => $class_name ) );
			if ( $icon ) {
				echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core's icon library sanitizes the SVG when it registers it.
				return;
			}
		}
		$paths = array(
			'settings' => '<path d="M5 8H19M19 16H5M10.75 8C10.75 8.82843 10.0784 9.5 9.25 9.5C8.42157 9.5 7.75 8.82843 7.75 8C7.75 7.17157 8.42157 6.5 9.25 6.5C10.0784 6.5 10.75 7.17157 10.75 8ZM16.25 16C16.25 16.8284 15.5784 17.5 14.75 17.5C13.9216 17.5 13.25 16.8284 13.25 16C13.25 15.1716 13.9216 14.5 14.75 14.5C15.5784 14.5 16.25 15.1716 16.25 16Z" />',
			'styles'   => '<path d="M12 4.75C7.99594 4.75 4.75 7.99593 4.75 12C4.75 16.0041 7.99594 19.25 12 19.25L12 4.75Z" fill="currentColor" stroke="none" /><path d="M12 19.25C16.0041 19.25 19.25 16.0041 19.25 12C19.25 7.99594 16.0041 4.75 12 4.75C7.99594 4.75 4.75 7.99594 4.75 12C4.75 16.0041 7.99594 19.25 12 19.25Z" stroke-linejoin="round" />',
		);
		if ( isset( $paths[ $name ] ) ) {
			printf(
				'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"%1$s>%2$s</svg>',
				$class_name ? ' class="' . esc_attr( $class_name ) . '"' : '',
				$paths[ $name ] // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup above.
			);
		}
	}

	/**
	 * An asset's version: the plugin's, plus the file's modification time, so browsers load a changed file after an
	 * update or while developing.
	 *
	 * @param string $path The file's path in the plugin.
	 * @return string
	 */
	private static function asset_version( $path ) {
		$time = filemtime( dirname( FILE ) . '/' . $path );
		return $time ? VERSION . '.' . $time : VERSION;
	}

	/**
	 * The label of the button that opens the switcher.
	 *
	 * @return string
	 */
	public static function get_button_label() {
		/**
		 * Filters the label of the button that opens the switcher, like "Try other styles" on a demo site.
		 *
		 * @param string $label The label.
		 */
		return (string) apply_filters( 'style_variation_switcher_button_label', __( 'Styles', 'style-variation-switcher' ) );
	}

	/**
	 * Print the switcher's markup: the panel, then the button that opens it.
	 *
	 * The panel follows the Site Editor's Styles tab: a grid of tiles per group, with the names shown on hover
	 * and focus, and given to screen readers as the tiles' labels.
	 */
	public static function render() {
		if ( ! self::is_shown() ) {
			return;
		}

		// Font faces for every variation, for the typography previews. The browser only downloads a font when
		// something on screen uses it, so nothing loads until the panel is opened.
		if ( function_exists( 'wp_print_font_faces_from_style_variations' ) ) {
			wp_print_font_faces_from_style_variations();
		}

		$variations = Variations::get();
		$selection  = Selection::get();
		$labels     = array(
			'style'      => __( 'Styles', 'style-variation-switcher' ),
			'color'      => __( 'Colors', 'style-variation-switcher' ),
			'typography' => __( 'Typography', 'style-variation-switcher' ),
		);
		?>
		<div id="svs" class="svs<?php echo array_filter( $selection ) ? ' has-selection' : ''; ?><?php echo self::shows_floating_button() ? '' : ' is-floating-off'; ?>" hidden>
			<div id="svs-panel" class="svs__panel" role="region" aria-labelledby="svs-title" hidden>
				<div class="svs__header">
					<p class="svs__title" id="svs-title"><?php echo esc_html( self::get_button_label() ); ?></p>
					<button type="button" class="svs__reset"<?php echo array_filter( $selection ) ? '' : ' hidden'; ?>><span><?php esc_html_e( 'Reset styles', 'style-variation-switcher' ); ?></span></button>
				</div>

				<div class="svs__body">
					<?php
					foreach ( Variations::GROUPS as $group ) :
						if ( empty( $variations[ $group ] ) ) {
							continue;
						}
						$options  = array(
							'' => array(
								'title' => __( 'Default', 'style-variation-switcher' ),
								'data'  => Variations::get_theme_defaults(),
							),
						) + $variations[ $group ];
						$current  = '' !== $selection[ $group ] && isset( $options[ $selection[ $group ] ] ) ? $options[ $selection[ $group ] ]['title'] : '';
						$label_id = 'svs-label-' . $group;
						?>
						<div class="svs__group" role="group" aria-labelledby="<?php echo esc_attr( $label_id ); ?>">
							<p class="svs__group-title" id="<?php echo esc_attr( $label_id ); ?>">
								<span class="svs__group-name"><?php echo esc_html( $labels[ $group ] ); ?></span>
								<?php if ( $current ) : ?>
									<span class="svs__group-current"><?php echo esc_html( $current ); ?></span>
								<?php endif; ?>
							</p>
							<div class="svs__grid svs__grid--<?php echo esc_attr( $group ); ?>">
								<?php
								foreach ( $options as $slug => $variation ) {
									self::the_tile( $group, (string) $slug, $variation, $selection[ $group ] === (string) $slug );
								}
								?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<?php if ( current_user_can( Settings::capability() ) ) : ?>
					<a class="svs__settings" href="<?php echo esc_url( admin_url( 'themes.php?page=' . Settings::PAGE ) ); ?>">
						<span class="svs__icon" aria-hidden="true"><?php self::the_icon( 'settings' ); ?></span>
						<span><?php esc_html_e( 'Settings', 'style-variation-switcher' ); ?></span>
					</a>
				<?php endif; ?>
				<span class="svs__status" role="status"></span>
			</div>

			<button type="button" id="svs-toggle" class="svs__toggle" aria-expanded="false" aria-controls="svs-panel" data-svs-toggle>
				<span class="svs__icon" aria-hidden="true">
					<?php // The Styles icon: a half-filled circle, as in the Site Editor. An × while the panel is open. ?>
					<?php self::the_icon( 'styles', 'svs__icon-styles' ); ?>
					<svg class="svs__icon-close" viewBox="0 0 24 24" width="24" height="24" focusable="false"><path d="M7 7l10 10M17 7L7 17" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
					<span class="svs__dot"></span>
				</span>
				<span class="svs__label">
					<span class="svs__label-open"><?php echo esc_html( self::get_button_label() ); ?></span>
					<span class="svs__label-close"><?php esc_html_e( 'Close', 'style-variation-switcher' ); ?></span>
				</span>
			</button>
			<span class="svs__tooltip" aria-hidden="true" hidden></span>
		</div>
		<?php
	}

	/**
	 * A tile: a button with the variation's preview. Its name is the button's label, and shows as a tooltip.
	 *
	 * @param string $group     The tile's group.
	 * @param string $slug      The variation's slug, empty for the theme's own.
	 * @param array  $variation The variation, with its title and data.
	 * @param bool   $selected  Whether it's the current choice.
	 */
	private static function the_tile( $group, $slug, $variation, $selected ) {
		$name  = $variation['title'];
		$label = $name;
		$fonts = '';
		if ( 'typography' === $group ) {
			$fonts = implode( ' / ', Variations::get_font_preview( $variation['data'] )['names'] );
			if ( $fonts ) {
				/* translators: 1: Typography preset name. 2: Font names, like "Lato / Literata". */
				$label = sprintf( __( '%1$s (%2$s)', 'style-variation-switcher' ), $name, $fonts );
			}
		}
		?>
		<button type="button" class="svs__tile svs__tile--<?php echo esc_attr( $group ); ?>" data-group="<?php echo esc_attr( $group ); ?>" data-slug="<?php echo esc_attr( $slug ); ?>" data-name="<?php echo esc_attr( $name ); ?>" data-fonts="<?php echo esc_attr( $fonts ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" aria-pressed="<?php echo $selected ? 'true' : 'false'; ?>">
			<?php
			if ( 'color' === $group ) {
				echo '<span class="svs__stripes">';
				foreach ( Variations::get_swatches( $variation['data'] ) as $color ) {
					printf( '<span style="background:%s"></span>', esc_attr( $color ) );
				}
				echo '</span>';
			} elseif ( 'typography' === $group ) {
				$fonts = Variations::get_font_preview( $variation['data'] );
				printf(
					'<span class="svs__aa"><span style="font-family:%1$s">A</span><span style="font-family:%2$s">a</span></span>',
					esc_attr( $fonts['heading'] ? $fonts['heading'] : 'inherit' ),
					esc_attr( $fonts['body'] ? $fonts['body'] : 'inherit' )
				);
			} else {
				$preview = Variations::get_style_preview( $variation['data'] );
				printf(
					'<span class="svs__card" style="%1$s"><span class="svs__aa" style="%2$s">Aa</span><span class="svs__dots">',
					esc_attr( $preview['background'] ? 'background:' . $preview['background'] : '' ),
					esc_attr( ( $preview['heading'] ? 'font-family:' . $preview['heading'] . ';' : '' ) . ( $preview['text'] ? 'color:' . $preview['text'] : '' ) )
				);
				foreach ( $preview['dots'] as $color ) {
					printf( '<span style="background:%s"></span>', esc_attr( $color ) );
				}
				echo '</span></span>';
			}
			?>
		</button>
		<?php
	}
}

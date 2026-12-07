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
	 * Enqueue the switcher's styles and scripts.
	 */
	public static function enqueue() {
		if ( ! self::is_shown() ) {
			return;
		}
		$type = Selection::get_switcher_type();

		// Visitors' selection lives in their browser, so pages on different sites of the same domain need keys of their own.
		$storage_key = 'style-variation-switcher|' . home_url( '/' ) . '|' . get_stylesheet();

		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/css/switcher.css', FILE ), array(), VERSION );
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/js/switcher.js', FILE ), array(), VERSION, array( 'in_footer' => true ) );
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
		return (string) apply_filters( 'style_variation_switcher_button_label', __( 'Style variations', 'style-variation-switcher' ) );
	}

	/**
	 * Print the switcher's markup: the panel, then the button that opens it.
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

		/**
		 * Filters how many variations a group can have before it's shown as a searchable dropdown instead of buttons.
		 *
		 * @param int $threshold The most variations shown as buttons. "Default" isn't counted.
		 */
		$threshold = (int) apply_filters( 'style_variation_switcher_dropdown_threshold', 3 );
		?>
		<div id="svs" class="svs" hidden>
			<div id="svs-panel" class="svs__panel" role="region" aria-label="<?php echo esc_attr( self::get_button_label() ); ?>" hidden>
				<div class="svs__groups">
					<?php
					foreach ( Variations::GROUPS as $group ) :
						if ( empty( $variations[ $group ] ) ) {
							continue;
						}
						$options = array(
							'' => array(
								'title' => __( 'Default', 'style-variation-switcher' ),
								'data'  => Variations::get_theme_defaults(),
							),
						) + $variations[ $group ];
						$label_id = 'svs-label-' . $group;
						?>
						<div class="svs__group" role="group" aria-labelledby="<?php echo esc_attr( $label_id ); ?>">
							<p class="svs__group-title" id="<?php echo esc_attr( $label_id ); ?>"><?php echo esc_html( $labels[ $group ] ); ?></p>

							<?php if ( count( $variations[ $group ] ) <= $threshold ) : ?>
								<div class="svs__options">
									<?php foreach ( $options as $slug => $variation ) : ?>
										<button type="button" class="svs__option" data-group="<?php echo esc_attr( $group ); ?>" data-slug="<?php echo esc_attr( $slug ); ?>" aria-pressed="<?php echo $selection[ $group ] === (string) $slug ? 'true' : 'false'; ?>">
											<?php self::the_option_content( $group, $variation ); ?>
										</button>
									<?php endforeach; ?>
								</div>
							<?php else : ?>
								<?php
								$current  = isset( $options[ $selection[ $group ] ] ) ? $options[ $selection[ $group ] ] : $options[''];
								$list_id  = 'svs-list-' . $group;
								$input_id = 'svs-input-' . $group;
								?>
								<div class="svs__combobox" data-group="<?php echo esc_attr( $group ); ?>">
									<div class="svs__field">
										<span class="svs__field-preview" aria-hidden="true"><?php self::the_preview( $group, $current ); ?></span>
										<input type="text" id="<?php echo esc_attr( $input_id ); ?>" class="svs__input" role="combobox" aria-expanded="false" aria-controls="<?php echo esc_attr( $list_id ); ?>" aria-autocomplete="list" aria-labelledby="<?php echo esc_attr( $label_id ); ?>" autocomplete="off" spellcheck="false" value="<?php echo esc_attr( $current['title'] ); ?>" data-current="<?php echo esc_attr( $current['title'] ); ?>" />
									</div>
									<ul id="<?php echo esc_attr( $list_id ); ?>" class="svs__listbox" role="listbox" aria-labelledby="<?php echo esc_attr( $label_id ); ?>" hidden>
										<?php
										$index = 0;
										foreach ( $options as $slug => $variation ) :
											$fonts  = 'typography' === $group ? Variations::get_font_preview( $variation['data'] )['names'] : array();
											$search = function_exists( 'mb_strtolower' ) ? mb_strtolower( $variation['title'] . ' ' . implode( ' ', $fonts ) ) : strtolower( $variation['title'] . ' ' . implode( ' ', $fonts ) );
											?>
											<li id="<?php echo esc_attr( $list_id . '-' . $index++ ); ?>" class="svs__option" role="option" data-group="<?php echo esc_attr( $group ); ?>" data-slug="<?php echo esc_attr( $slug ); ?>" data-search="<?php echo esc_attr( $search ); ?>" aria-selected="<?php echo $selection[ $group ] === (string) $slug ? 'true' : 'false'; ?>">
												<?php self::the_option_content( $group, $variation ); ?>
											</li>
										<?php endforeach; ?>
									</ul>
								</div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="svs__footer">
					<button type="button" class="svs__reset"<?php echo array_filter( $selection ) ? '' : ' hidden'; ?>><span><?php esc_html_e( 'Reset', 'style-variation-switcher' ); ?></span></button>
					<span class="svs__status" role="status"></span>
				</div>
			</div>

			<button type="button" id="svs-toggle" class="svs__toggle" aria-expanded="false" aria-controls="svs-panel"><span><?php echo esc_html( self::get_button_label() ); ?></span></button>
		</div>
		<?php
	}

	/**
	 * An option's preview and text.
	 *
	 * @param string $group     The option's group.
	 * @param array  $variation The variation, with its title and data.
	 */
	private static function the_option_content( $group, $variation ) {
		$fonts = 'typography' === $group ? Variations::get_font_preview( $variation['data'] )['names'] : array();
		?>
		<span class="svs__preview" aria-hidden="true"><?php self::the_preview( $group, $variation ); ?></span>
		<span class="svs__text">
			<span class="svs__title"><?php echo esc_html( $variation['title'] ); ?></span>
			<?php if ( $fonts ) : ?>
				<span class="svs__fonts"><?php echo esc_html( implode( ' / ', $fonts ) ); ?></span>
			<?php endif; ?>
		</span>
		<?php
	}

	/**
	 * The preview of an option: color swatches, or "Aa" in the heading and body fonts for typography.
	 *
	 * @param string $group     The option's group.
	 * @param array  $variation The variation, with its title and data.
	 */
	private static function the_preview( $group, $variation ) {
		if ( 'typography' === $group ) {
			$fonts = Variations::get_font_preview( $variation['data'] );
			printf(
				'<span class="svs__aa"><span style="font-family:%1$s">A</span><span style="font-family:%2$s">a</span></span>',
				esc_attr( $fonts['heading'] ? $fonts['heading'] : 'inherit' ),
				esc_attr( $fonts['body'] ? $fonts['body'] : 'inherit' )
			);
			return;
		}
		echo '<span class="svs__swatches">';
		foreach ( Variations::get_swatches( $variation['data'] ) as $color ) {
			printf( '<span style="background:%s"></span>', esc_attr( $color ) );
		}
		echo '</span>';
	}
}

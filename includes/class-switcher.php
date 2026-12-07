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
	 * Print the switcher's markup.
	 */
	public static function render() {
		if ( ! self::is_shown() ) {
			return;
		}
		$variations = Variations::get();
		$selection  = Selection::get();
		$labels     = array(
			'style'      => __( 'Styles', 'style-variation-switcher' ),
			'color'      => __( 'Colors', 'style-variation-switcher' ),
			'typography' => __( 'Typography', 'style-variation-switcher' ),
		);
		?>
		<div id="svs" hidden>
			<button type="button" id="svs-toggle" aria-expanded="false" aria-controls="svs-panel"><?php esc_html_e( 'Style variations', 'style-variation-switcher' ); ?></button>
			<div id="svs-panel">
				<?php
				foreach ( Variations::GROUPS as $group ) :
					if ( empty( $variations[ $group ] ) ) {
						continue;
					}
					$default = array(
						'title' => __( 'Default', 'style-variation-switcher' ),
						'data'  => 'style' === $group ? array() : Variations::get_theme_defaults(),
					);
					$options = array( '' => $default ) + $variations[ $group ];
					?>
					<div class="svs-group">
						<strong><?php echo esc_html( $labels[ $group ] ); ?></strong>
						<?php
						foreach ( $options as $slug => $variation ) :
							$swatches = 'typography' === $group ? array() : Variations::get_swatches( $variation['data'] );
							$fonts    = 'color' === $group ? array() : Variations::get_font_names( $variation['data'] );
							?>
							<button type="button" class="svs-option" data-group="<?php echo esc_attr( $group ); ?>" data-slug="<?php echo esc_attr( $slug ); ?>" aria-pressed="<?php echo $selection[ $group ] === (string) $slug ? 'true' : 'false'; ?>">
								<?php if ( $swatches ) : ?>
									<span class="svs-swatches">
										<?php foreach ( $swatches as $color ) : ?>
											<span style="background:<?php echo esc_attr( $color ); ?>"></span>
										<?php endforeach; ?>
									</span>
								<?php endif; ?>
								<span class="svs-title"><?php echo esc_html( $variation['title'] ); ?></span>
								<?php if ( $fonts ) : ?>
									<span class="svs-fonts"><?php echo esc_html( implode( ' / ', $fonts ) ); ?></span>
								<?php endif; ?>
							</button>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}

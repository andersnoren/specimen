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
	 * Enqueue the switcher's styles and script.
	 */
	public static function enqueue() {
		if ( ! self::is_shown() ) {
			return;
		}
		wp_enqueue_style( self::HANDLE, plugins_url( 'assets/css/switcher.css', FILE ), array(), VERSION );
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/js/switcher.js', FILE ), array(), VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			self::HANDLE,
			'var styleVariationSwitcher = ' . wp_json_encode(
				array(
					'cookie'    => Selection::COOKIE,
					'path'      => COOKIEPATH,
					'domain'    => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'theme'     => get_stylesheet(),
					'selection' => Selection::get(),
				)
			) . ';',
			'before'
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

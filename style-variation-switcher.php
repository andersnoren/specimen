<?php
/**
 * Plugin Name:       Style Variation Switcher
 * Description:       A front-end switcher for the active block theme’s style variations. Pick a full style, a color preset and a typography preset separately and see them together, rendered by WordPress’s own global styles engine. Only shown to users who can edit theme options.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Anders Norén
 * Author URI:        https://andersnoren.se
 * License:           GPLv2 or later
 * Text Domain:       style-variation-switcher
 */

defined( 'ABSPATH' ) || exit;

final class Style_Variation_Switcher {

	const COOKIE = 'style_variation_switcher';

	/**
	 * Groups, in the order the variations are merged over the theme.
	 * Like the Site Editor: a full style first, then color and typography presets on top.
	 */
	const GROUPS = array( 'style', 'color', 'typography' );

	/** @var array|null Variations by group and slug. */
	private static $variations = null;

	/** @var bool Guards against recursion while the variations are read. */
	private static $reading = false;

	/** @var array|null SPIKE: a selection to merge regardless of the request (endpoint, query parameter). */
	public static $forced = null;

	public static function init() {
		add_filter( 'wp_theme_json_data_theme', array( __CLASS__, 'merge_selection' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_switcher' ) );
	}

	/**
	 * Whether the switcher applies to this request: front-end page views by users who can edit theme options.
	 */
	private static function is_active_request() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		// REST_REQUEST is defined late, so also check the URL. Keeps the Site Editor's data untouched.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		if ( false !== strpos( $uri, '/' . rest_get_url_prefix() . '/' ) || false !== strpos( $uri, 'rest_route=' ) ) {
			return false;
		}
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && is_user_logged_in() && current_user_can( 'edit_theme_options' );
	}

	/**
	 * The selection from the cookie: a variation slug per group, validated against the theme's variations.
	 */
	private static function get_selection() {
		$selection = array_fill_keys( self::GROUPS, '' );
		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			return $selection;
		}
		$cookie = json_decode( wp_unslash( $_COOKIE[ self::COOKIE ] ), true );
		if ( ! is_array( $cookie ) ) {
			return $selection;
		}
		$variations = self::get_variations();
		foreach ( self::GROUPS as $group ) {
			$slug = isset( $cookie[ $group ] ) ? sanitize_title( $cookie[ $group ] ) : '';
			if ( $slug && isset( $variations[ $group ][ $slug ] ) ) {
				$selection[ $group ] = $slug;
			}
		}
		return $selection;
	}

	/**
	 * SPIKE: validate a selection array against the theme's variations.
	 */
	public static function validate_selection( $input ) {
		$selection  = array_fill_keys( self::GROUPS, '' );
		$variations = self::get_variations();
		foreach ( self::GROUPS as $group ) {
			$slug = isset( $input[ $group ] ) ? sanitize_title( $input[ $group ] ) : '';
			if ( $slug && isset( $variations[ $group ][ $slug ] ) ) {
				$selection[ $group ] = $slug;
			}
		}
		return $selection;
	}

	/**
	 * Merge the selected variations into the theme's data, so WordPress outputs the global styles and font faces for them.
	 */
	public static function merge_selection( $theme_json ) {
		if ( self::$reading ) {
			return $theme_json;
		}
		if ( null !== self::$forced ) {
			$selection = self::validate_selection( self::$forced );
		} elseif ( self::is_active_request() ) {
			$selection = self::get_selection();
		} else {
			return $theme_json;
		}
		$variations = self::get_variations();
		foreach ( self::GROUPS as $group ) {
			if ( $selection[ $group ] ) {
				$theme_json->update_with( $variations[ $group ][ $selection[ $group ] ]['data'] );
			}
		}
		return $theme_json;
	}

	/**
	 * The theme's style variations, sorted into full styles, color presets and typography presets the way the Site Editor does.
	 */
	private static function get_variations() {
		if ( null !== self::$variations ) {
			return self::$variations;
		}
		self::$reading    = true;
		self::$variations = array_fill_keys( self::GROUPS, array() );
		// Register the theme's block style variation partials first, like the resolver does, or their styles inside the
		// presets are sanitized away when the variations are read before the theme data (as in a REST request).
		wp_register_block_style_variations_from_theme_json_partials( WP_Theme_JSON_Resolver::get_style_variations( 'block' ) );
		foreach ( WP_Theme_JSON_Resolver::get_style_variations() as $variation ) {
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
	 * get_style_variations() returns presets keyed by origin ({"theme": [...]}). Unwrap them, so the data can be merged as theme.json again.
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
	 */
	private static function has_only_properties( $data, $properties ) {
		$content = $data;
		unset( $content['version'], $content['$schema'] );
		return ! empty( $content ) && self::filter_by_properties( $content, $properties ) == $content; // phpcs:ignore Universal.Operators.StrictComparisons
	}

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

	/**
	 * The theme's own theme.json (child theme first), for the swatches and font names of the Default options.
	 * Read from the file, so the resolver's cached data isn't touched.
	 */
	private static function get_theme_defaults() {
		$file = get_theme_file_path( 'theme.json' );
		$data = is_readable( $file ) ? wp_json_file_decode( $file, array( 'associative' => true ) ) : array();
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Swatches for a variation: the first five palette colors, or the default palette for typography presets.
	 */
	private static function get_swatches( $data ) {
		$palette = isset( $data['settings']['color']['palette'] ) ? $data['settings']['color']['palette'] : array();
		return array_slice( wp_list_pluck( $palette, 'color' ), 0, 5 );
	}

	/**
	 * Font family names in a variation.
	 */
	private static function get_font_names( $data ) {
		$families = isset( $data['settings']['typography']['fontFamilies'] ) ? $data['settings']['typography']['fontFamilies'] : array();
		return array_values( array_unique( array_filter( wp_list_pluck( $families, 'name' ) ) ) );
	}

	public static function render_switcher() {
		if ( ! self::is_active_request() ) {
			return;
		}
		$variations = self::get_variations();
		if ( ! array_filter( $variations ) ) {
			return;
		}
		$selection = self::get_selection();
		$labels    = array(
			'style'      => __( 'Styles', 'style-variation-switcher' ),
			'color'      => __( 'Colors', 'style-variation-switcher' ),
			'typography' => __( 'Typography', 'style-variation-switcher' ),
		);
		?>
		<div id="svs" hidden>
			<button type="button" id="svs-toggle" aria-expanded="false" aria-controls="svs-panel"><?php esc_html_e( 'Style variations', 'style-variation-switcher' ); ?></button>
			<div id="svs-panel">
				<?php
				foreach ( self::GROUPS as $group ) :
					if ( empty( $variations[ $group ] ) ) {
						continue;
					}
					?>
					<div class="svs-group">
						<strong><?php echo esc_html( $labels[ $group ] ); ?></strong>
						<?php
						$options = array( '' => array( 'title' => __( 'Default', 'style-variation-switcher' ), 'data' => 'style' === $group ? array() : self::get_theme_defaults() ) ) + $variations[ $group ];
						foreach ( $options as $slug => $variation ) :
							$swatches = 'typography' === $group ? array() : self::get_swatches( $variation['data'] );
							$fonts    = 'color' === $group ? array() : self::get_font_names( $variation['data'] );
							?>
							<button type="button" class="svs-option" data-group="<?php echo esc_attr( $group ); ?>" data-slug="<?php echo esc_attr( $slug ); ?>" aria-pressed="<?php echo $selection[ $group ] === (string) $slug ? 'true' : 'false'; ?>">
								<?php if ( $swatches ) : ?>
									<span class="svs-swatches"><?php foreach ( $swatches as $color ) : ?><span style="background:<?php echo esc_attr( $color ); ?>"></span><?php endforeach; ?></span>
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
		<style>
			#svs{position:fixed;bottom:16px;right:16px;z-index:100000;font:13px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Helvetica,Arial,sans-serif;color:#1e1e1e;text-align:left;letter-spacing:normal;text-transform:none;}
			#svs :where(button){all:unset;box-sizing:border-box;cursor:pointer;}
			#svs #svs-toggle{display:block;margin-left:auto;padding:8px 12px;background:#1e1e1e;color:#fff;border-radius:4px;box-shadow:0 2px 8px rgba(0,0,0,.2);}
			#svs-panel{display:none;gap:16px;margin-bottom:8px;padding:12px;max-height:70vh;overflow:auto;background:#fff;border-radius:6px;box-shadow:0 4px 20px rgba(0,0,0,.2);}
			#svs.is-open #svs-panel{display:flex;}
			#svs .svs-group{display:flex;flex-direction:column;gap:2px;min-width:180px;}
			#svs .svs-group strong{padding:0 8px 4px;font-size:11px;font-weight:600;letter-spacing:.05em;text-transform:uppercase;color:#757575;}
			#svs .svs-option{display:flex;flex-wrap:wrap;align-items:center;gap:2px 8px;padding:6px 8px;border-radius:4px;}
			#svs .svs-option:hover{background:#f0f0f0;}
			#svs .svs-option[aria-pressed="true"]{box-shadow:inset 0 0 0 1.5px #1e1e1e;font-weight:600;}
			#svs .svs-option:focus-visible{outline:2px solid #3858e9;outline-offset:1px;}
			#svs .svs-swatches{display:flex;}
			#svs .svs-swatches span{width:12px;height:12px;box-shadow:inset 0 0 0 1px rgba(0,0,0,.1);}
			#svs .svs-fonts{flex-basis:100%;font-size:11px;font-weight:400;color:#757575;}
		</style>
		<script>
			( function () {
				const root = document.getElementById( 'svs' );
				const cookie = '<?php echo esc_js( self::COOKIE ); ?>';
				const selection = <?php echo wp_json_encode( $selection ); ?>;
				let open = false;
				try { open = '1' === localStorage.getItem( 'svsOpen' ); } catch ( e ) {}
				const setOpen = ( value ) => {
					root.classList.toggle( 'is-open', value );
					root.querySelector( '#svs-toggle' ).setAttribute( 'aria-expanded', value ? 'true' : 'false' );
					try { localStorage.setItem( 'svsOpen', value ? '1' : '0' ); } catch ( e ) {}
				};
				setOpen( open );
				root.hidden = false;
				root.querySelector( '#svs-toggle' ).addEventListener( 'click', () => setOpen( ! root.classList.contains( 'is-open' ) ) );
				root.querySelectorAll( '.svs-option' ).forEach( ( button ) => button.addEventListener( 'click', () => {
					selection[ button.dataset.group ] = button.dataset.slug;
					// Picking a full style starts over from it, like in the Site Editor.
					if ( 'style' === button.dataset.group ) {
						selection.color = '';
						selection.typography = '';
					}
					const value = Object.values( selection ).some( Boolean ) ? encodeURIComponent( JSON.stringify( selection ) ) : '';
					document.cookie = cookie + '=' + value + ';path=/;SameSite=Lax' + ( value ? ';max-age=31536000' : ';max-age=0' );
					location.reload();
				} ) );
			} )();
		</script>
		<?php
	}
}

Style_Variation_Switcher::init();

require __DIR__ . '/spike-visitor-swap.php';

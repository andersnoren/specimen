<?php
/**
 * The current selection, and merging it into the theme's data.
 *
 * @package Style_Variation_Switcher
 */

namespace Anders_Noren\Style_Variation_Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Works out the selection for a request and merges it into the theme's theme.json data.
 */
final class Selection {

	const COOKIE = 'style_variation_switcher';

	/**
	 * The query parameters a pick loads the page with, for saving switchers: the selection to save and its nonce.
	 */
	const SAVE_VAR   = 'svs-save';
	const SAVE_NONCE = 'svs-save-nonce';

	/**
	 * The option listing the saved block styles caches, with when each was saved.
	 */
	const BLOCKS_CACHES = 'style_variation_switcher_blocks_caches';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_theme_json_data_theme', array( __CLASS__, 'merge' ) );
		add_filter( 'pre_transient_wp_styles_for_blocks', array( __CLASS__, 'get_blocks_cache' ) );
		add_filter( 'pre_update_option__transient_wp_styles_for_blocks', array( __CLASS__, 'set_blocks_cache' ), 10, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'template_redirect', array( __CLASS__, 'save' ), 0 );
	}

	/**
	 * The query parameter that holds a selection: style, color and typography slugs separated by dots.
	 *
	 * @return string
	 */
	public static function get_query_var() {
		/**
		 * Filters the name of the query parameter that holds a selection.
		 *
		 * @param string $query_var The parameter's name.
		 */
		return (string) apply_filters( 'style_variation_switcher_query_var', 'style-variation' );
	}

	/**
	 * Which kind of switcher this request is for: "saving" for logged-in users in the roles that can switch (their
	 * selection is saved in a cookie), "visitor" for everyone else when visitors can switch (their selection is in the
	 * address and their browser's storage), or an empty string when the switcher doesn't apply.
	 *
	 * Only front-end page views on block themes. Never in the admin, AJAX or REST requests, so the Site Editor's data
	 * is untouched.
	 *
	 * @return string
	 */
	public static function get_switcher_type() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! wp_is_block_theme() ) {
			return '';
		}
		// REST_REQUEST is defined late, so also check the URL.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( false !== strpos( $uri, '/' . rest_get_url_prefix() . '/' ) || false !== strpos( $uri, 'rest_route=' ) ) {
			return '';
		}
		if ( Settings::user_can_switch() ) {
			$type = 'saving';
		} else {
			$type = Settings::get( 'visitors' ) ? 'visitor' : '';
		}

		/**
		 * Filters whether the switcher is on for this request, to turn it off on some pages, like a checkout. When
		 * it's off, the page has no switcher and shows the site's own styles. Conditional tags like is_page() work
		 * once WordPress has run the main query, which it has by the time the styles and the switcher are printed.
		 *
		 * @param bool   $active Whether the switcher is on.
		 * @param string $type   "saving" for users whose choice is saved in a cookie, "visitor" for visitors.
		 */
		if ( '' !== $type && ! apply_filters( 'style_variation_switcher_is_active', true, $type ) ) {
			return '';
		}
		return $type;
	}

	/**
	 * Whether the switcher applies to this request.
	 *
	 * @return bool
	 */
	public static function is_active_request() {
		return '' !== self::get_switcher_type();
	}

	/**
	 * Whether the address has the query parameter.
	 *
	 * @return bool
	 */
	public static function has_query_var() {
		return isset( $_GET[ self::get_query_var() ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only read, to choose styles.
	}

	/**
	 * The selection for this request, validated against the theme's variations.
	 *
	 * The query parameter comes first, for anyone who can switch. For saving switchers it applies to that page view only.
	 * Then the cookie, for saving switchers. It holds a selection per theme, keyed by stylesheet, so slugs don't carry
	 * over to another theme that happens to have a variation with the same name.
	 *
	 * @return array Slugs keyed by group, empty for the theme's own styles.
	 */
	public static function get() {
		$type = self::get_switcher_type();

		if ( $type && self::has_query_var() ) {
			$value = sanitize_text_field( wp_unslash( $_GET[ self::get_query_var() ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- Only read, to choose styles; has_query_var() checked that it's set.
			return Variations::validate( array_combine( Variations::GROUPS, array_pad( explode( '.', $value, 3 ), 3, '' ) ) );
		}

		if ( 'saving' === $type && isset( $_COOKIE[ self::COOKIE ] ) ) {
			$cookie = json_decode( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ), true );
			$theme  = get_stylesheet();
			return Variations::validate( is_array( $cookie ) && isset( $cookie[ $theme ] ) ? $cookie[ $theme ] : array() );
		}

		return Variations::validate( array() );
	}

	/**
	 * Save a pick for saving switchers. The panel loads the page with the selection and a nonce in the address; the
	 * cookie is set here and the page redirects to its address without them. Setting it on the server, rather than
	 * in the browser, also works where only cookies a server sets reach PHP, like WordPress Playground.
	 */
	public static function save() {
		if ( ! isset( $_GET[ self::SAVE_VAR ], $_GET[ self::SAVE_NONCE ] ) || 'saving' !== self::get_switcher_type() ) {
			return;
		}
		$redirect = remove_query_arg( array( self::SAVE_VAR, self::SAVE_NONCE, self::get_query_var() ) );

		if ( wp_verify_nonce( sanitize_key( wp_unslash( $_GET[ self::SAVE_NONCE ] ) ), self::SAVE_VAR ) ) {
			$value     = sanitize_text_field( wp_unslash( $_GET[ self::SAVE_VAR ] ) );
			$selection = Variations::validate( array_combine( Variations::GROUPS, array_pad( explode( '.', $value, 3 ), 3, '' ) ) );

			// The other themes' selections stay as they are.
			$themes = isset( $_COOKIE[ self::COOKIE ] ) ? json_decode( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ), true ) : array();
			$themes = is_array( $themes ) ? $themes : array();
			if ( array_filter( $selection ) ) {
				$themes[ get_stylesheet() ] = $selection;
			} else {
				unset( $themes[ get_stylesheet() ] );
			}

			$options = array(
				'expires'  => $themes ? time() + YEAR_IN_SECONDS : time() - YEAR_IN_SECONDS,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			);
			setcookie( self::COOKIE, $themes ? wp_json_encode( $themes ) : '', $options );
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * An address with a selection in it, which opens the page in those styles for anyone who gets the switcher. For
	 * saving switchers it applies to that page view only; visitors keep it as their choice.
	 *
	 * @param array  $selection Slugs keyed by group (style, color, typography). Groups left out or empty use the
	 *                          theme's own styles; slugs the theme doesn't have are dropped.
	 * @param string $url       Optional. The address to add it to. Default the home page.
	 * @return string The address, with the parameter removed when nothing is picked.
	 */
	public static function get_url( $selection, $url = '' ) {
		$url       = $url ? $url : home_url( '/' );
		$selection = Variations::validate( $selection );
		if ( ! array_filter( $selection ) ) {
			return remove_query_arg( self::get_query_var(), $url );
		}
		return add_query_arg( self::get_query_var(), implode( '.', $selection ), $url );
	}

	/**
	 * Classes on the body for the selection, so a theme can adjust things that theme.json can't reach:
	 * "svs-has-selection" when anything is picked, and "svs-style-{slug}", "svs-color-{slug}" and
	 * "svs-typography-{slug}" for each pick. Prefixed, so they can't clash with classes WordPress adds.
	 *
	 * @param string[] $classes The body's classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( ! self::is_active_request() ) {
			return $classes;
		}
		$selection = self::get();
		if ( array_filter( $selection ) ) {
			$classes[] = 'svs-has-selection';
		}
		foreach ( $selection as $group => $slug ) {
			if ( $slug ) {
				$classes[] = 'svs-' . $group . '-' . $slug;
			}
		}
		return $classes;
	}

	/**
	 * Ask search engines not to index pages with a selection in the address. Posts and pages already point them to the
	 * address without it, with their canonical link.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( self::has_query_var() && self::is_active_request() ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}

	/**
	 * Merge the selected variations into the theme's data, so WordPress outputs the global styles and font faces for them.
	 *
	 * @param \WP_Theme_JSON_Data $theme_json The theme's data.
	 * @return \WP_Theme_JSON_Data
	 */
	public static function merge( $theme_json ) {
		if ( Variations::is_reading() || ! self::is_active_request() ) {
			return $theme_json;
		}
		$selection  = self::get();
		$variations = Variations::get();
		foreach ( Variations::GROUPS as $group ) {
			if ( $selection[ $group ] ) {
				$theme_json->update_with( $variations[ $group ][ $selection[ $group ] ]['data'] );
			}
		}
		return $theme_json;
	}

	/*
	 * WordPress caches the global styles of every block in one transient, labeled with a hash of the merged theme.json
	 * data, and rebuilds and rewrites it whenever the hash changes. Requests with a selection would rewrite it on every
	 * page view that follows one with another selection. So they get a cache of their own, one per selection, which
	 * expires and isn't autoloaded, and leave the shared one to requests without a selection.
	 *
	 * With a persistent object cache, transients live there instead of in the options table, so writes are cheap.
	 *
	 * At most 20 selections are cached at a time (see set_blocks_cache()).
	 */

	/**
	 * The key of the block styles cache for this request's selection, or an empty string to use WordPress's own.
	 *
	 * @return string
	 */
	private static function get_blocks_cache_key() {
		if ( wp_using_ext_object_cache() || Variations::is_reading() || ! self::is_active_request() ) {
			return '';
		}
		$selection = self::get();
		if ( ! array_filter( $selection ) ) {
			return '';
		}
		return 'style_variation_switcher_blocks_' . md5( get_stylesheet() . '|' . implode( '|', $selection ) );
	}

	/**
	 * Read the block styles cache for the selection instead of the shared one.
	 *
	 * @param mixed $pre The value to return instead of the transient's, or false.
	 * @return mixed
	 */
	public static function get_blocks_cache( $pre ) {
		$key = self::get_blocks_cache_key();
		if ( ! $key ) {
			return $pre;
		}
		$cached = get_transient( $key );
		// An empty cache rather than false, so WordPress doesn't fall back to the shared one.
		return is_array( $cached ) ? $cached : array(
			'hash'   => '',
			'blocks' => array(),
		);
	}

	/**
	 * Save the block styles cache for the selection, and keep the shared one as it was.
	 *
	 * @param mixed $value     The new value.
	 * @param mixed $old_value The current value.
	 * @return mixed The value to save; the current value cancels the update.
	 */
	public static function set_blocks_cache( $value, $old_value ) {
		$key = self::get_blocks_cache_key();
		if ( ! $key ) {
			return $value;
		}

		/*
		 * Anyone can ask for any combination through a page address, and each cache is about 25 KB, so only a limited
		 * number are saved at a time. Beyond that, a combination's block styles are built on each page view instead.
		 * A cache's place frees up when it expires, after a day. The list isn't autoloaded.
		 */
		$saved  = get_option( self::BLOCKS_CACHES, array() );
		$saved  = is_array( $saved ) ? $saved : array();
		$caches = array_filter(
			$saved,
			function ( $time ) {
				return (int) $time > time() - DAY_IN_SECONDS;
			}
		);

		/**
		 * Filters how many combinations of style variations have their block styles cached at a time.
		 *
		 * @param int $limit The number of combinations. Default 20.
		 */
		$limit = (int) apply_filters( 'style_variation_switcher_blocks_cache_limit', 20 );
		if ( isset( $caches[ $key ] ) || count( $caches ) < $limit ) {
			set_transient( $key, $value, DAY_IN_SECONDS );
			$caches[ $key ] = time();
		}
		// Written only when it changes, since uncached combinations come through here on every page view.
		if ( $caches !== $saved ) {
			update_option( self::BLOCKS_CACHES, $caches, false );
		}
		return $old_value;
	}
}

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
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_theme_json_data_theme', array( __CLASS__, 'merge' ) );
		add_filter( 'pre_transient_wp_styles_for_blocks', array( __CLASS__, 'get_blocks_cache' ) );
		add_filter( 'pre_update_option__transient_wp_styles_for_blocks', array( __CLASS__, 'set_blocks_cache' ), 10, 2 );
	}

	/**
	 * Whether the switcher applies to this request: front-end page views by users who can edit theme options.
	 *
	 * @return bool
	 */
	public static function is_active_request() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		// REST_REQUEST is defined late, so also check the URL. Keeps the Site Editor's data untouched.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( false !== strpos( $uri, '/' . rest_get_url_prefix() . '/' ) || false !== strpos( $uri, 'rest_route=' ) ) {
			return false;
		}
		return wp_is_block_theme() && is_user_logged_in() && current_user_can( 'edit_theme_options' );
	}

	/**
	 * The selection from the cookie: a variation slug per group, validated against the theme's variations.
	 *
	 * The cookie holds a selection per theme, keyed by stylesheet, so slugs don't carry over to another theme
	 * that happens to have a variation with the same name.
	 *
	 * @return array Slugs keyed by group.
	 */
	public static function get() {
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? json_decode( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ), true ) : array();
		$theme  = get_stylesheet();
		return Variations::validate( is_array( $cookie ) && isset( $cookie[ $theme ] ) ? $cookie[ $theme ] : array() );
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
		set_transient( $key, $value, DAY_IN_SECONDS );
		return $old_value;
	}
}

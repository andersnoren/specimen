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
	 * @return array Slugs keyed by group.
	 */
	public static function get() {
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? json_decode( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ), true ) : array();
		return Variations::validate( $cookie );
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
}

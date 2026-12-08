<?php
/**
 * Template functions, for themes, plugins and demo bars that open the switcher from a button of their own.
 *
 * @package Style_Variation_Switcher
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'style_variation_switcher_get_toggle' ) ) {
	/**
	 * A button that opens and closes the style switcher's panel, like the floating button, as HTML. Empty for anyone
	 * who doesn't get the switcher, so it's safe to print for everyone.
	 *
	 * To hide the floating button when using your own toggle:
	 * add_filter( 'style_variation_switcher_show_floating_button', '__return_false' );
	 *
	 * @param array $args {
	 *     Optional. Arguments for the button.
	 *
	 *     @type string $label      The button's text. Default the button label ("Styles", filterable with
	 *                              style_variation_switcher_button_label).
	 *     @type bool   $icon       Whether to show the Styles icon. Default true.
	 *     @type bool   $show_label Whether the text is visible. Without it, it's the button's accessible name.
	 *                              Default true.
	 *     @type string $class      Classes for the button. Default "wp-element-button", the theme's button style;
	 *                              your own classes replace it.
	 * }
	 * @return string
	 */
	function style_variation_switcher_get_toggle( $args = array() ) {
		return \Anders_Noren\Style_Variation_Switcher\Switcher::get_toggle( $args );
	}
}

if ( ! function_exists( 'style_variation_switcher_toggle' ) ) {
	/**
	 * Print a button that opens and closes the style switcher's panel. Prints nothing for anyone who doesn't get
	 * the switcher. See style_variation_switcher_get_toggle() for the arguments.
	 *
	 * @param array $args Optional. Arguments for the button.
	 */
	function style_variation_switcher_toggle( $args = array() ) {
		echo style_variation_switcher_get_toggle( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built.
	}
}

if ( ! function_exists( 'style_variation_switcher_get_selection' ) ) {
	/**
	 * The style variations picked for this page view, like for content that differs by preset.
	 *
	 * @return array Slugs keyed by group: "style", "color" and "typography". An empty slug is the theme's own styles,
	 *               and all three are empty for anyone who doesn't get the switcher.
	 */
	function style_variation_switcher_get_selection() {
		return \Anders_Noren\Style_Variation_Switcher\Selection::get();
	}
}

if ( ! function_exists( 'style_variation_switcher_get_url' ) ) {
	/**
	 * An address that opens a page in the given style variations, like for "See it in Dark" links on a demo site.
	 * Anyone who gets the switcher sees the page in those styles; for logged-in users whose choice is saved, it
	 * applies to that page view only.
	 *
	 * Example: style_variation_switcher_get_url( array( 'color' => 'dark' ), get_permalink() )
	 *
	 * @param array  $selection Slugs keyed by group: "style", "color" and "typography". Groups left out use the
	 *                          theme's own styles, and slugs the theme doesn't have are dropped.
	 * @param string $url       Optional. The address to add it to. Default the home page.
	 * @return string Not escaped; use esc_url() when printing it.
	 */
	function style_variation_switcher_get_url( $selection, $url = '' ) {
		return \Anders_Noren\Style_Variation_Switcher\Selection::get_url( $selection, $url );
	}
}

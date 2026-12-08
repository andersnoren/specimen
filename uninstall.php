<?php
/**
 * Removes what the plugin stored when it's deleted: its settings, the list of saved block styles caches, and the
 * caches themselves (block styles per combination, and the preset checks), on every site of a network.
 *
 * Cookies and browser storage stay in people's browsers, where they do nothing without the plugin. With a persistent
 * object cache, the caches live there instead of in the database, and expire on their own within a day.
 *
 * @package Style_Variation_Switcher
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove the plugin's data from the current site.
 */
function style_variation_switcher_uninstall_site() {
	global $wpdb;

	delete_option( 'style_variation_switcher_settings' );
	delete_option( 'style_variation_switcher_blocks_caches' );

	// The caches are transients named by a hash, so they're found by their prefix.
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin's transients by prefix on uninstall.
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_style_variation_switcher_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_style_variation_switcher_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $style_variation_switcher_site ) {
		switch_to_blog( $style_variation_switcher_site );
		style_variation_switcher_uninstall_site();
		restore_current_blog();
	}
} else {
	style_variation_switcher_uninstall_site();
}

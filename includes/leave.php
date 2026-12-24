<?php
/**
 * What the last OpenPlugWP plugin takes away with it: the settings that belong to none.
 *
 * Loaded by uninstall.php, where nothing else of the plugin runs.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/leave.php, not the copies.
 *
 * @package OpenPlug
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

( static function () {
	$others = array_filter(
		(array) glob( WP_PLUGIN_DIR . '/openplug-*', GLOB_ONLYDIR ),
		static function ( $folder ) {
			return is_file( $folder . '/includes/suite.php' ) && dirname( __DIR__ ) !== $folder && realpath( dirname( __DIR__ ) ) !== realpath( $folder );
		}
	);
	if ( $others ) {
		return;
	}
	foreach ( is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
		$site && switch_to_blog( $site );
		delete_option( 'openplug_suite' );
		delete_option( 'openplug_history' );
		delete_option( 'openplug_move_photo' );
		delete_option( 'openplug_move_look' );
		delete_transient( 'openplug_moves' );
		wp_clear_scheduled_hook( 'openplug_move_look' );
		$GLOBALS['wpdb']->query( "DROP TABLE IF EXISTS {$GLOBALS['wpdb']->prefix}openplug_history" ); // phpcs:ignore WordPress.DB -- Our own table.
		wp_clear_scheduled_hook( 'openplug_suite_weekly' );
		$site && restore_current_blog();
	}
} )();

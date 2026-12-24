<?php
/**
 * Removes languages, links and settings. Translated pages are the work of a person: they stay as drafts, or go to the
 * Trash if that was chosen in the settings.
 *
 * @package OpenPlug\Translations
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require __DIR__ . '/includes/leave.php';

( static function () {
	global $wpdb;
	$sites = is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 );
	foreach ( $sites as $site ) {
		$site && switch_to_blog( $site );
		$settings = (array) get_option( 'openplug_translations', array() );
		$trash    = isset( $settings['on_delete'] ) && 'trash' === $settings['on_delete'] && EMPTY_TRASH_DAYS; // Without a Trash, WordPress would delete them for good.
		// phpcs:disable WordPress.DB -- Runs once, when the plugin is deleted.
		$find  = "SELECT r.object_id FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE t.taxonomy = %s";
		$posts = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $find, 'openplug_language' ) ) );
		$terms = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $find, 'openplug_term_language' ) ) );
		foreach ( array_chunk( $posts, 200 ) as $ids ) {
			if ( $trash ) {
				array_map( 'wp_trash_post', $ids );
			} else {
				$wpdb->query( "UPDATE {$wpdb->posts} SET post_status = 'draft' WHERE post_status IN ('publish', 'future', 'private') AND post_type NOT IN ('revision') AND ID IN (" . implode( ',', $ids ) . ')' );
				array_map( 'clean_post_cache', $ids );
			}
		}
		if ( $trash ) {
			foreach ( $terms as $id ) {
				$term = $wpdb->get_var( $wpdb->prepare( "SELECT taxonomy FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $id ) );
				if ( $term && taxonomy_exists( $term ) ) {
					wp_delete_term( $id, $term );
				}
			}
		}
		// The two hidden taxonomies: WordPress does not know them here, because the plugin does not run.
		foreach ( array( 'openplug_language', 'openplug_term_language' ) as $taxonomy ) {
			$hidden = $wpdb->get_results( $wpdb->prepare( "SELECT term_id, term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $taxonomy ) );
			foreach ( $hidden as $term ) {
				$wpdb->delete( $wpdb->term_relationships, array( 'term_taxonomy_id' => $term->term_taxonomy_id ) );
				$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => $term->term_taxonomy_id ) );
				if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $term->term_id ) ) ) {
					$wpdb->delete( $wpdb->terms, array( 'term_id' => $term->term_id ) );
				}
			}
		}
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%openplug\_translations\_%'" );
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_openplug_translations_fields' ) );
		$wpdb->delete( $wpdb->termmeta, array( 'meta_key' => '_openplug_translations_fields' ) );
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_openplug_translations_swaps' ) );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_translations_links" );
		$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_openplug\_shop\_text\_%' OR meta_key IN ('_openplug_translations_shop_was', '_openplug_translations_language')" );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'wc_orders_meta' ) ) ) ) {
			$wpdb->delete( $wpdb->prefix . 'wc_orders_meta', array( 'meta_key' => '_openplug_translations_language' ) );
		}
		foreach ( array( 'held', 'of', 'trashed', 'skip' ) as $mark ) {
			$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_openplug_translations_' . $mark ) );
		}
		foreach ( array( 'person', 'list', 'bulk', 'bulk_at' ) as $name ) {
			$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => $wpdb->get_blog_prefix() . 'openplug_translations_' . $name ) );
		}
		foreach ( array( 'texts', 'memory', 'words', 'history', 'tasks', 'import' ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}openplug_translations_$table" );
		}
		// phpcs:enable
		delete_option( 'openplug_translations' );
		delete_option( 'openplug_translations_db' );
		delete_option( 'openplug_translations_languages' );
		delete_option( 'openplug_translations_parked' );
		delete_option( 'openplug_translations_job' );
		delete_option( 'openplug_translations_stop' );
		delete_option( 'openplug_translations_list' );
		delete_option( 'openplug_translations_style' );
		delete_option( 'openplug_translations_refresh' );
		delete_option( 'openplug_translations_sent' );
		delete_option( 'openplug_translations_fine' );
		delete_option( 'openplug_translations_mail' );
		remove_role( 'openplug_translator' );
		array_map( 'delete_option', array( 'openplug_translations_strings', 'openplug_translations_bases', 'openplug_translations_media', 'openplug_translations_reading', 'openplug_translations_inside' ) );
		foreach ( array( 'files', 'blocks', 'options', 'shop_parked', 'shop_texts' ) as $name ) { // The language files, what people said of the blocks, options translated, what we know of the shop.
			delete_option( 'openplug_translations_' . $name );
		}
		wp_clear_scheduled_hook( 'openplug_translations_job' );
		wp_clear_scheduled_hook( 'openplug_translations_mail' );
		wp_unschedule_hook( 'openplug_translations_bulk' );
		delete_option( 'openplug_translations_import' );
		delete_option( 'openplug_translations_import_stop' );
		wp_clear_scheduled_hook( 'openplug_translations_import' );
		$site && restore_current_blog();
	}
	wp_cache_flush();
} )();

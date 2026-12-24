<?php
/**
 * Turning the plugin off and taking a language away, without losing anything and without surprises.
 *
 * Without us, translated pages are pages like the others: they would appear among those of the main language. So who
 * leaves can put them among the drafts first, and get them back with one button.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Pages we turned into drafts, and what they were. Only these go back online.
 */
const PARKED = 'openplug_translations_parked';

/**
 * How many translated pages are online.
 *
 * @param string $code Language, or empty for all of them.
 * @return int[] Post ID => status.
 */
function online_pages( $code = '' ) {
	global $wpdb;
	$others = other_languages();
	$terms  = array_map( 'intval', wp_list_pluck( '' === $code ? $others : array_intersect_key( $others, array( $code => 1 ) ), 'term' ) );
	if ( ! $terms ) {
		return array();
	}
	// phpcs:ignore WordPress.DB -- Asked in the dashboard only. The list is made of integers.
	$rows = $wpdb->get_results( "SELECT p.ID, p.post_status FROM {$wpdb->posts} p JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID WHERE r.term_taxonomy_id IN (" . implode( ',', $terms ) . ") AND p.post_status IN ('publish', 'future') AND p.post_type <> 'wp_block'" );
	return array_column( (array) $rows, 'post_status', 'ID' );
}

/**
 * Turns the translated pages that are online into drafts, and remembers which.
 *
 * It writes in the database directly: publishing them again must not send emails or posts to social networks.
 *
 * @param string $code Language, or empty for all of them.
 * @return int How many.
 */
function park_pages( $code = '' ) {
	$pages = online_pages( $code );
	if ( ! $pages ) {
		return 0;
	}
	// First the list, then the change: if it stops half way, every page can still go back.
	update_option( PARKED, $pages + (array) get_option( PARKED, array() ), false );
	foreach ( array_chunk( array_keys( $pages ), 200 ) as $ids ) {
		change_status( $ids, 'draft' );
	}
	array_map( __NAMESPACE__ . '\\refresh_live', array_map( 'strval', array_keys( other_languages() ) ) );
	return count( $pages );
}

/**
 * Pages waiting to go back online, in the languages the site has.
 *
 * @return string[] Post ID => the status they had.
 */
function parked_pages() {
	$pages = (array) get_option( PARKED, array() );
	if ( ! $pages ) {
		return array();
	}
	_prime_post_caches( array_keys( $pages ), true, false );
	return array_filter(
		$pages,
		static function ( $id ) {
			return 'draft' === get_post_status( $id ) && isset( other_languages()[ post_language( $id ) ] );
		},
		ARRAY_FILTER_USE_KEY
	);
}

/**
 * Puts back online the pages that we had turned into drafts, and only those.
 *
 * @return int How many.
 */
function unpark_pages() {
	$pages = parked_pages();
	foreach ( array( 'publish', 'future' ) as $status ) {
		foreach ( array_chunk( array_keys( $pages, $status, true ), 200 ) as $ids ) {
			change_status( $ids, $status );
			foreach ( 'future' === $status ? $ids : array() as $id ) {
				// One whose time has come in the meantime is published at once.
				wp_schedule_single_event( max( time(), (int) get_post_time( 'U', true, $id ) ), 'publish_future_post', array( $id ) );
			}
		}
	}
	$left = array_diff_key( (array) get_option( PARKED, array() ), $pages );
	$left ? update_option( PARKED, $left, false ) : delete_option( PARKED );
	array_map( __NAMESPACE__ . '\\refresh_live', array_map( 'strval', array_keys( other_languages() ) ) );
	return count( $pages );
}

/**
 * Changes the status of some posts, and nothing else.
 *
 * @param int[]  $ids    Post IDs.
 * @param string $status Status.
 */
function change_status( array $ids, $status ) {
	global $wpdb;
	$ids = array_map( 'intval', $ids );
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_status = %s WHERE ID IN (" . implode( ',', $ids ) . ')', $status ) ); // phpcs:ignore WordPress.DB -- The caches are emptied below.
	array_map( 'clean_post_cache', $ids );
}

/**
 * On the Plugins page, "Deactivate" asks first when there are translated pages online.
 *
 * @param string[] $links Links.
 * @return string[]
 */
function ask_before_leaving( $links ) {
	if ( isset( $links['deactivate'] ) && current_user_can( 'manage_options' ) && ! is_network_admin() && online_pages() ) {
		$links['deactivate'] = sprintf(
			'<a href="%s" aria-label="%s">%s</a>',
			esc_url( settings()->url( 'settings', array( 'leave' => 1 ) ) ),
			esc_attr__( 'Deactivate OPTranslations', 'openplug-translations' ),
			esc_html__( 'Deactivate', 'openplug-translations' )
		);
	}
	return $links;
}
add_filter( 'plugin_action_links_openplug-translations/openplug-translations.php', __NAMESPACE__ . '\\ask_before_leaving', 20 );

/**
 * The address that turns the plugin off, the one WordPress has on its page.
 *
 * @return string
 */
function deactivate_url() {
	$file = 'openplug-translations/openplug-translations.php';
	return add_query_arg(
		array(
			'action'   => 'deactivate',
			'plugin'   => rawurlencode( $file ),
			'_wpnonce' => wp_create_nonce( 'deactivate-plugin_' . $file ),
		),
		admin_url( 'plugins.php' )
	);
}

/**
 * After the original went to the Trash, says what happens to its translations: nothing, unless the person wants.
 */
function tell_after_trash() {
	$screen = get_current_screen();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Written by WordPress, only read.
	$ids = isset( $_GET['trashed'], $_GET['ids'] ) && is_string( $_GET['ids'] ) ? array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_GET['ids'] ) ) ) ) : array();
	if ( ! $ids || ! $screen || 'edit' !== $screen->base || 'together' === settings()->get( 'on_trash' ) ) {
		return;
	}
	$online = array();
	foreach ( array_slice( $ids, 0, 100 ) as $id ) {
		$group = group_of( $id );
		foreach ( $group['original'] === $id ? $group['links'] : array() as $code => $link ) {
			if ( 'publish' === get_post_status( $link['object_id'] ) && current_user_can( 'delete_post', $link['object_id'] ) ) {
				$online[ $link['object_id'] ] = language_name( (string) $code );
			}
		}
	}
	if ( ! $online ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	/* translators: %s: names of languages. */
	echo esc_html( sprintf( __( 'What you moved to the Trash is still online in: %s.', 'openplug-translations' ), implode( ', ', array_unique( $online ) ) ) );
	echo '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p><input type="hidden" name="action" value="openplug_translations_trash"><input type="hidden" name="ids" value="' . esc_attr( implode( ',', array_keys( $online ) ) ) . '">';
	wp_nonce_field( 'openplug_translations_trash' );
	echo '<button type="submit" class="button">' . esc_html__( 'Move the translations to the Trash too', 'openplug-translations' ) . '</button> <span class="description">' . esc_html__( 'If you restore the original, they come back with it.', 'openplug-translations' ) . '</span></p></form></div>';
}
add_action( 'admin_notices', __NAMESPACE__ . '\\tell_after_trash' );
add_action(
	'admin_post_openplug_translations_trash',
	static function () {
		check_admin_referer( 'openplug_translations_trash' );
		$count = 0;
		foreach ( isset( $_POST['ids'] ) && is_string( $_POST['ids'] ) ? array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) : array() as $id ) {
			if ( ! current_user_can( 'delete_post', $id ) || ! isset( other_languages()[ post_language( $id ) ] ) ) {
				continue;
			}
			$original = group_of( $id )['original'];
			$count   += $original !== $id ? trash_translations( $original, array( $id ) ) : (int) (bool) wp_trash_post( $id );
		}
		wp_safe_redirect( add_query_arg( 'trashed', $count, remove_query_arg( array( 'ids', 'trashed' ), wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php' ) ) ) );
		exit;
	}
);

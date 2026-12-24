<?php
/**
 * What a translation keeps equal to its original, and what happens when one of them is deleted. And a hidden note on each
 * translation that says which page it comes from, so that the two find each other after they go to another site.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * On a translation: which page it comes from. Our tables don't travel with the export of WordPress, this does.
 */
const REFERENCE = '_openplug_translations_of';

/**
 * On a translation in the Trash: the original it went there with.
 */
const TRASHED = '_openplug_translations_trashed';

/**
 * Settings about what stays equal.
 *
 * @return array[]
 */
function sync_sections() {
	return array(
		array(
			'title'  => __( 'What follows the original', 'openplug-translations' ),
			'closed' => true,
			'text'   => __( 'When you change it in the original, it changes in the translations too.', 'openplug-translations' ),
			'id'     => 'sync',
			'fields' => array(
				'sync'     => array(
					'type'    => 'checks',
					'label'   => __( 'Kept equal', 'openplug-translations' ),
					'options' => array(
						'order'    => __( 'Order among the pages', 'openplug-translations' ),
						'parent'   => array( __( 'Page above', 'openplug-translations' ), __( 'Its translation, if there is one.', 'openplug-translations' ) ),
						'template' => __( 'Template', 'openplug-translations' ),
						'picture'  => __( 'Featured picture', 'openplug-translations' ),
						'format'   => __( 'Format of the post', 'openplug-translations' ),
						'terms'    => array( __( 'Categories and tags', 'openplug-translations' ), __( 'Their translations. Those you add by hand to a translation stay.', 'openplug-translations' ) ),
						'comments' => __( 'Whether comments are open', 'openplug-translations' ),
						'sticky'   => __( 'Posts kept at the top', 'openplug-translations' ),
						'date'     => array( __( 'Date', 'openplug-translations' ), __( 'A new translation always starts with the date of its original.', 'openplug-translations' ) ),
					),
					'help'    => __( 'What you leave out is copied once, when the translation begins, and then each page has its own. A new choice counts from the next time you save the original. Pages on their own never follow.', 'openplug-translations' ),
				),
				'on_trash' => array(
					'type'    => 'radio',
					'label'   => __( 'When an original goes to the Trash', 'openplug-translations' ),
					'options' => array(
						'ask'      => array( __( 'Ask about its translations', 'openplug-translations' ), __( 'They stay online until you say so.', 'openplug-translations' ) ),
						'together' => array( __( 'Move its translations too', 'openplug-translations' ), __( 'If you restore the original, they come back with it.', 'openplug-translations' ) ),
					),
				),
			),
		),
	);
}

/**
 * Data of the original that a translation takes, each time it is written again.
 *
 * @param \WP_Post $original Original.
 * @param \WP_Post $post     Translation, as it is.
 * @param string   $code     Language.
 * @return array
 */
function equal_data( $original, $post, $code ) {
	$data = array( 'post_password' => $original->post_password ); // Not a choice: it says who can read the page.
	if ( keeps_equal( 'order' ) ) {
		$data['menu_order'] = $original->menu_order;
	}
	if ( keeps_equal( 'comments' ) ) {
		$data['comment_status'] = $original->comment_status;
		$data['ping_status']    = $original->ping_status;
	}
	if ( keeps_equal( 'parent' ) ) {
		$data['post_parent'] = $original->post_parent ? version_in( $original->post_parent, $code ) : 0;
	}
	if ( keeps_equal( 'date' ) && in_array( $original->post_status, array( 'publish', 'private' ), true ) && 'future' !== $post->post_status && $post->post_date !== $original->post_date ) {
		$data += dates_of( $original );
	}
	return $data;
}

/**
 * Moves the translations of a page to the Trash, and remembers that they went with it.
 *
 * @param int        $original Original.
 * @param int[]|null $only     Post IDs of the translations to move, or null for all.
 * @return int How many.
 */
function trash_translations( $original, $only = null ) {
	$group = group_of( $original );
	$count = 0;
	if ( $group['original'] !== (int) $original || ! EMPTY_TRASH_DAYS ) { // Without a Trash they would be deleted for good.
		return 0;
	}
	foreach ( $group['links'] as $link ) {
		$status = get_post_status( $link['object_id'] );
		if ( ! $status || 'trash' === $status || ( null !== $only && ! in_array( $link['object_id'], $only, true ) ) ) {
			continue;
		}
		update_post_meta( $link['object_id'], TRASHED, (int) $original );
		if ( wp_trash_post( $link['object_id'] ) ) {
			++$count;
		} else {
			delete_post_meta( $link['object_id'], TRASHED );
		}
	}
	return $count;
}
add_action(
	'trashed_post',
	static function ( $id ) {
		if ( 'together' === settings()->get( 'on_trash' ) && other_languages() ) {
			trash_translations( $id );
		}
	}
);

/**
 * The original comes back from the Trash: the translations that went there with it come back too. WordPress brings a page
 * back as a draft, so they wait for it, and go online again together.
 *
 * @param int $original Original.
 */
function restore_translations( $original ) {
	if ( ! other_languages() ) {
		return;
	}
	$group = group_of( $original );
	foreach ( $group['original'] === (int) $original ? $group['links'] : array() as $link ) {
		$id = $link['object_id'];
		if ( 'trash' !== get_post_status( $id ) || (int) get_post_meta( $id, TRASHED, true ) !== (int) $original ) {
			continue;
		}
		$was = get_post_meta( $id, '_wp_trash_meta_status', true );
		is_saving( 1 );
		$back = wp_untrash_post( $id );
		is_saving( -1 );
		if ( $back ) {
			delete_post_meta( $id, TRASHED );
			if ( in_array( $was, ONLINE, true ) && ! in_array( get_post_status( $id ), ONLINE, true ) ) {
				update_post_meta( $id, HELD, 'publish' );
			}
		}
	}
}
add_action( 'untrashed_post', __NAMESPACE__ . '\\restore_translations' );
// Restored alone, a translation is not tied to what happens to its original any more.
add_action(
	'untrashed_post',
	static function ( $id ) {
		delete_post_meta( $id, TRASHED );
	},
	20
);

/**
 * Writes on a translation which page it comes from.
 *
 * @param int    $original Original.
 * @param string $code     Language.
 * @param int    $object   Translation.
 */
function write_reference( $original, $code, $object ) {
	$post = get_post( $original );
	if ( $post && $object ) {
		update_post_meta(
			$object,
			REFERENCE,
			wp_slash(
				array(
					'id'    => $post->ID,
					'guid'  => $post->guid, // The number changes on another site, this does not.
					'path'  => get_page_uri( $post ),
					'title' => $post->post_title,
					'code'  => (string) $code,
				)
			)
		);
	}
}

/**
 * Before WordPress writes its export, brings the notes up to date: addresses and titles may have changed.
 */
function refresh_references() {
	global $wpdb;
	if ( ! get_option( 'openplug_translations_db' ) ) {
		return;
	}
	$rows = $wpdb->get_results( 'SELECT original_id, object_id, language FROM ' . links_table() . " WHERE kind = 'post'" ); // phpcs:ignore WordPress.DB -- Our table, when somebody exports the site.
	foreach ( array_chunk( (array) $rows, 200 ) as $some ) {
		_prime_post_caches( array_map( 'intval', wp_list_pluck( $some, 'original_id' ) ), false, false );
		update_meta_cache( 'post', array_map( 'intval', wp_list_pluck( $some, 'object_id' ) ) );
		foreach ( $some as $row ) {
			write_reference( (int) $row->original_id, $row->language, (int) $row->object_id );
		}
	}
}
add_action( 'export_wp', __NAMESPACE__ . '\\refresh_references' );

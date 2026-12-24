<?php
/**
 * Who translates: the role Translator, with its languages, and what each person may do.
 *
 * Who can change the pages of the site can translate them, into every language. A translator can only translate: the
 * role has no right of WordPress besides reading, so nothing else opens. What it may write is decided here, at each
 * saving: translations, never originals, only in the languages chosen for that person.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Name of the role, and of the right to translate. Who can change pages has the right without having the role.
 */
const TRANSLATOR = 'openplug_translator';
const TRANSLATE  = 'openplug_translate';

/**
 * What we know of a translator: languages, and whether what they finish goes online.
 */
const PERSON = 'openplug_translations_person';

/**
 * Messages about tasks that wait to leave together: name of the option, and of the scheduled event.
 */
const MAIL = 'openplug_translations_mail';

/**
 * The right of WordPress that allows to translate everything.
 *
 * @return string
 */
function wide_capability() {
	/**
	 * Filters the capability needed to translate into every language. Each page also asks for the right to edit it.
	 *
	 * @param string $capability Capability of WordPress.
	 */
	return (string) apply_filters( 'openplug_translations_capability', 'edit_pages' );
}

add_filter(
	'user_has_cap',
	static function ( $all, $asked ) {
		if ( in_array( TRANSLATE, $asked, true ) && ! empty( $all[ wide_capability() ] ) ) {
			$all[ TRANSLATE ] = true;
		}
		return $all;
	},
	10,
	2
);

/**
 * Makes the role, if it is not there.
 */
function make_role() {
	if ( ! get_role( TRANSLATOR ) ) {
		add_role(
			TRANSLATOR,
			__( 'Translator', 'openplug-translations' ),
			array(
				'read'    => true,
				TRANSLATE => true,
			)
		);
	}
}
add_action( 'admin_init', __NAMESPACE__ . '\\make_role' );

/**
 * Whether somebody translates and does nothing else on the site.
 *
 * @param int $person User ID, or 0 for who is looking.
 * @return bool
 */
function is_translator( $person = 0 ) {
	if ( ! $person || get_current_user_id() === (int) $person ) {
		return get_current_user_id() && ! current_user_can( wide_capability() ) && current_user_can( TRANSLATE );
	}
	return ! user_can( (int) $person, wide_capability() ) && user_can( (int) $person, TRANSLATE );
}

/**
 * What was chosen for a translator.
 *
 * @param int $person User ID.
 * @return array{languages:string[],publish:bool}
 */
function person_about( $person ) {
	$kept = get_user_option( PERSON, (int) $person );
	return array(
		'languages' => is_array( $kept ) && isset( $kept['languages'] ) ? array_values( array_filter( (array) $kept['languages'], 'is_string' ) ) : array(),
		'publish'   => is_array( $kept ) && ! empty( $kept['publish'] ),
	);
}

/**
 * Chooses the languages of a translator, and whether what they finish goes online without anybody reading it.
 *
 * @param int      $person    User ID.
 * @param string[] $languages Codes.
 * @param bool     $publish   Whether they may publish.
 */
function save_person( $person, array $languages, $publish ) {
	update_user_option(
		(int) $person,
		PERSON,
		array(
			'languages' => array_values( array_intersect( array_map( 'strval', array_keys( other_languages() ) ), $languages ) ),
			'publish'   => $publish ? 1 : 0,
		)
	);
}

/**
 * Languages somebody can translate into. For a translator without any, none: the choice is made in Settings.
 *
 * @param int $person User ID, or 0 for who is looking.
 * @return string[] Codes, in the order of the site.
 */
function languages_of( $person = 0 ) {
	$all    = array_map( 'strval', array_keys( other_languages() ) );
	$person = $person ? (int) $person : get_current_user_id();
	return is_translator( $person ) ? array_values( array_intersect( $all, person_about( $person )['languages'] ) ) : $all;
}

/**
 * Who has a translation among their tasks.
 *
 * @param int    $original Original.
 * @param string $code     Language.
 * @return int User ID, or 0.
 */
function has_task( $original, $code ) {
	global $wpdb;
	if ( ! has_memory() ) {
		return 0;
	}
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT person FROM ' . table_of( 'tasks' ) . " WHERE original_id = %d AND language = %s AND stage <> 'done'", $original, $code ) ); // phpcs:ignore WordPress.DB -- Our table. Asked only for pages that are not online.
}

/**
 * Whether a translator may write a translation. Asked by can_translate() at each saving.
 *
 * They read what visitors read, and the pages they were given. A page on its own, or made with a page builder, is
 * changed in the editor of WordPress, where a translator does not go.
 *
 * @param \WP_Post $post   Original.
 * @param string   $code   Language.
 * @param int      $person User ID, or 0 for who is looking.
 * @return bool
 */
function translator_may( $post, $code, $person = 0 ) {
	$person = $person ? (int) $person : get_current_user_id();
	if ( ! in_array( (string) $code, languages_of( $person ), true ) ) {
		return false;
	}
	$links = group_of( $post->ID )['links'];
	if ( isset( $links[ $code ] ) ? 'own' === $links[ $code ]['mode'] : is_built( $post->ID ) ) {
		return false;
	}
	return ( 'publish' === $post->post_status && '' === $post->post_password ) || has_task( $post->ID, $code ) === $person;
}

/**
 * Whether somebody else could translate a page, before it is given to them.
 *
 * @param int      $person User ID.
 * @param \WP_Post $post   Original.
 * @param string   $code   Language.
 * @return true|\WP_Error
 */
function person_may( $person, $post, $code ) {
	$user = get_userdata( (int) $person );
	if ( ! $user || ( is_multisite() && ! is_user_member_of_blog( $user->ID ) && ! is_super_admin( $user->ID ) ) ) {
		return new \WP_Error( 'openplug_person', __( 'This person is not on the site.', 'openplug-translations' ) );
	}
	if ( ! user_can( $user, TRANSLATE ) ) {
		/* translators: %s: name of a person. */
		return new \WP_Error( 'openplug_person', sprintf( __( '%s can’t translate. Give them the role Translator, or a role that can change pages.', 'openplug-translations' ), $user->display_name ) );
	}
	if ( ! is_translator( $user->ID ) ) {
		/* translators: %s: name of a person. */
		return user_can( $user, 'edit_post', $post->ID ) ? true : new \WP_Error( 'openplug_person', sprintf( __( '%s is not allowed to change this page.', 'openplug-translations' ), $user->display_name ) );
	}
	if ( ! in_array( (string) $code, languages_of( $user->ID ), true ) ) {
		/* translators: 1: name of a person, 2: name of a language. */
		return new \WP_Error( 'openplug_person', sprintf( __( '%1$s does not translate into %2$s. Choose their languages in Settings.', 'openplug-translations' ), $user->display_name, language_name( $code ) ) );
	}
	$links = group_of( $post->ID )['links'];
	if ( isset( $links[ $code ] ) ? 'own' === $links[ $code ]['mode'] : is_built( $post->ID ) ) {
		return new \WP_Error( 'openplug_person', __( 'This page is on its own, or made with a page builder: only who can change the pages of the site can translate it.', 'openplug-translations' ) );
	}
	return true;
}

/**
 * Whether who is looking may put a translation online.
 *
 * @param \WP_Post $post Original, or translation: they are of the same type.
 * @return bool
 */
function can_publish( $post ) {
	if ( is_translator() ) {
		return person_about( get_current_user_id() )['publish'];
	}
	return current_user_can( get_post_type_object( $post->post_type )->cap->publish_posts );
}

/**
 * Whether who is looking may translate a category or a tag. It is seen at once on every page, so who can't publish only
 * writes those that have no translation yet.
 *
 * @param \WP_Term $term Original.
 * @param string   $code Language.
 * @return bool
 */
function can_translate_term( $term, $code ) {
	if ( is_translator() ) {
		return in_array( (string) $code, languages_of(), true ) && ( person_about( get_current_user_id() )['publish'] || ! version_in( $term->term_id, $code, 'term' ) );
	}
	return current_user_can( get_taxonomy( $term->taxonomy )->cap->edit_terms );
}

/**
 * Settings about people. The list of the translators is above the settings: see translators.php.
 *
 * @return array[]
 */
function people_sections() {
	return array(
		array(
			'title'  => __( 'Messages to who translates', 'openplug-translations' ),
			'closed' => true,
			'text'   => __( 'When you give pages to somebody, and when they finish.', 'openplug-translations' ),
			'id'     => 'people',
			'fields' => array(
				'mail' => array(
					'type'  => 'checkbox',
					'label' => __( 'Tasks by email', 'openplug-translations' ),
					'text'  => __( 'Write to a person when pages are given to them, sent back, or ready for them to read', 'openplug-translations' ),
					'help'  => __( 'One message for all the pages of that moment, not one for each. Without it they find them in Tasks.', 'openplug-translations' ),
				),
			),
		),
	);
}

/**
 * A translator lands on the translations: the Dashboard of WordPress has nothing for them.
 */
function lead_translator() {
	global $pagenow;
	if ( 'index.php' === $pagenow && ! wp_doing_ajax() && ! is_network_admin() && ! is_user_admin() && is_translator() ) {
		wp_safe_redirect( settings()->url() );
		exit;
	}
}
add_action( 'admin_init', __NAMESPACE__ . '\\lead_translator', 20 );
add_action(
	'admin_menu',
	static function () {
		if ( is_translator() ) {
			remove_menu_page( 'index.php' );
		}
	},
	999
);
add_filter(
	'login_redirect',
	static function ( $to, $asked, $user ) {
		return $user instanceof \WP_User && ( '' === (string) $asked || admin_url() === $asked ) && is_translator( $user->ID ) ? admin_url( 'admin.php?page=openplug-translations' ) : $to;
	},
	20,
	3
);
// A shop sends who can't write posts away from the dashboard.
foreach ( array( 'woocommerce_prevent_admin_access', 'woocommerce_disable_admin_bar' ) as $openplug_translations_hook ) {
	add_filter(
		$openplug_translations_hook,
		static function ( $closed ) {
			return $closed && ! is_translator();
		}
	);
}
unset( $openplug_translations_hook );

// A page deleted for good has no tasks.
add_action(
	'deleted_post',
	static function ( $id ) {
		global $wpdb;
		if ( has_memory() ) {
			$wpdb->delete( table_of( 'tasks' ), array( 'original_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		}
	}
);
// Somebody leaves the site: what was theirs to do is nobody's.
add_action(
	'deleted_user',
	static function ( $id ) {
		global $wpdb;
		if ( has_memory() ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Our table.
			$wpdb->delete(
				table_of( 'tasks' ),
				array(
					'person' => (int) $id,
					'stage'  => 'todo',
				)
			);
			$wpdb->update( table_of( 'tasks' ), array( 'person' => 0 ), array( 'person' => (int) $id ) );
			$wpdb->update( table_of( 'tasks' ), array( 'made_by' => 0 ), array( 'made_by' => (int) $id ) );
			// phpcs:enable
		}
	}
);

/**
 * Loads what is written for the dashboard, for the work that WordPress does by itself at its time.
 */
function load_for_later() {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	load_admin();
}
add_action(
	MAIL,
	static function () {
		load_for_later();
		send_task_mails();
	}
);
// What somebody asked for many pages goes on also when their page is closed, with their name and their rights.
add_action(
	'openplug_translations_bulk',
	static function ( $person ) {
		if ( get_userdata( (int) $person ) && is_active() ) {
			wp_set_current_user( (int) $person );
			load_for_later();
			run_bulk( 20 );
		}
	}
);

<?php
/**
 * What a visit needs of the files that write, and when those files are loaded.
 *
 * Writing a translation takes a lot of code, and almost every visit only reads. So a visitor loads the reading part, and
 * the rest comes when something is about to be written: see load_work(). A function that calls one of those files, in a file
 * loaded at every visit, calls load_work() first.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the files that read an original, translate it and write.
 */
function load_work() {
	require_once __DIR__ . '/reader.php';
	require_once __DIR__ . '/sentences.php';
	require_once __DIR__ . '/memory.php';
	require_once __DIR__ . '/fields.php';
	require_once __DIR__ . '/swaps.php';
	require_once __DIR__ . '/translate.php';
	require_once __DIR__ . '/exit.php';
	require_once __DIR__ . '/work.php';
	require_once __DIR__ . '/service.php';
	require_once __DIR__ . '/job.php';
	require_once __DIR__ . '/preview.php';
	require_once __DIR__ . '/on-site.php';
	require_once __DIR__ . '/sync.php';
}

/**
 * Whether somebody only reads a page: nobody is signed in, and nothing is sent. When in doubt it is false.
 *
 * @return bool
 */
function only_reads() {
	if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || isset( $_GET[ PREVIEW ] ) || isset( $_GET[ WORDS ] ) || ! empty( $_SERVER['PHP_AUTH_USER'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to load.
		return false;
	}
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || ! in_array( $_SERVER['REQUEST_METHOD'], array( 'GET', 'HEAD' ), true ) ) {
		return false;
	}
	foreach ( array_keys( $_COOKIE ) as $name ) {
		if ( 0 === strpos( (string) $name, 'wordpress_logged_in' ) || ( defined( 'LOGGED_IN_COOKIE' ) && LOGGED_IN_COOKIE === $name ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Loads the files that write: now, or just before something is written during a visit, by another plugin for example.
 */
function prepare_work() {
	if ( ! only_reads() ) {
		load_work();
		return;
	}
	spl_autoload_register(
		static function ( $name ) {
			if ( __NAMESPACE__ . '\\Reader' === $name ) {
				require_once __DIR__ . '/reader.php';
			} elseif ( __NAMESPACE__ . '\\Page' === $name ) {
				load_work();
			}
		}
	);
	// What those files listen to, and the planned work, that some sites do during a visit. They come first, and find their own place after.
	foreach ( array( 'post_updated', 'wp_after_insert_post', 'edited_term', 'created_term', 'trashed_post', 'untrashed_post', 'deleted_post', 'rest_api_init', 'export_wp', 'openplug_weekly', 'openplug_translations_job', 'openplug_translations_bulk', 'openplug_translations_mail' ) as $hook ) {
		add_filter(
			$hook,
			static function ( $value = null ) {
				load_work();
				return $value;
			},
			-9999
		);
	}
}

/**
 * Fingerprint of a sentence. Spaces and the address of its links don't count.
 *
 * @param string $text Sentence.
 * @return string
 */
function fingerprint( $text ) {
	return substr( md5( trim( preg_replace( '~[\s\x{00A0}]+~u', ' ', $text ) ) ), 0, 16 );
}

/**
 * A sentence as people see and type it: plain text, with marks such as <1> and </1> for links and bold.
 *
 * @param string|null $text Sentence as we keep it.
 * @return string
 */
function to_field( $text ) {
	// "&lt;1&gt;" written on the page is not a mark: it stays as it is, so that it can't become one.
	return str_replace( array( '&lt;', '&gt;', '&amp;' ), array( '<', '>', '&' ), preg_replace( '~&lt;(/?\d+/?)&gt;~', '&amp;lt;$1&amp;gt;', (string) $text ) );
}

/**
 * What somebody typed, as we keep it. It can't add tags, nor break the ones there are.
 *
 * @param string    $typed Text.
 * @param \stdClass $unit  Sentence it translates.
 * @return string|null Null when it is empty.
 */
function from_field( $typed, $unit ) {
	$text = wp_check_invalid_utf8( str_replace( array( "\r\n", "\r" ), "\n", (string) $typed ) );
	$text = preg_replace( '~[\x00-\x08\x0B\x0C\x0E-\x1F]~', '', $text );
	if ( '' === trim( $text, " \t\n\xC2\xA0" ) ) {
		return null;
	}
	$text = Reader::escape( preg_replace( '~&lt;(/?\d+/?)&gt;~', "\x01$1\x02", $text ) );
	$open = array();
	$out  = array();
	foreach ( preg_split( '~(&lt;/?\d{1,4}/?&gt;)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
		$at = count( $out );
		if ( ! preg_match( '~^&lt;(/?)(\d+)(/?)&gt;$~', $part, $match ) || ! isset( $unit->marks[ (int) $match[2] ] ) ) {
			$out[] = $part;
			continue;
		}
		$n = (int) $match[2];
		if ( ! $unit->marks[ $n ]['pair'] ) {
			$out[] = '' === $match[1] ? '<' . $n . '/>' : '';
		} elseif ( '' === $match[1] ) {
			$open[ $at ] = $n;
			$out[]       = '<' . $n . '>';
		} else {
			$last = $open ? array_key_last( $open ) : null;
			if ( null !== $last && $open[ $last ] === $n ) {
				unset( $open[ $last ] );
				$out[] = '</' . $n . '>';
			} else {
				$out[] = ''; // It closes something that is not open there.
			}
		}
	}
	foreach ( array_keys( $open ) as $at ) {
		$out[ $at ] = ''; // It is never closed.
	}
	$text = str_replace( array( "\x01", "\x02" ), array( '&lt;', '&gt;' ), implode( '', $out ) );
	if ( 'pre' !== $unit->tag ) {
		// An empty line would be a new paragraph.
		$text = Reader::tidy( preg_replace( '~\n\s*\n~', "\n", $text ) );
	}
	return '' === $text ? null : $text;
}

/**
 * Whether WordPress is answering to an application, such as its own editor.
 *
 * @return bool
 */
function is_rest() {
	return defined( 'REST_REQUEST' ) && REST_REQUEST;
}

/**
 * The field of ACF behind a reference such as field_5f2a.
 *
 * @param mixed $reference Reference.
 * @return array Empty when it is not one, or ACF is not there.
 */
function acf_field_of( $reference ) {
	if ( ! is_string( $reference ) || ! preg_match( '~(?:^|_)field_[^\s<>"]+$~', $reference ) || ! function_exists( 'acf_get_field' ) ) {
		return array();
	}
	static $known = array();
	if ( ! isset( $known[ $reference ] ) ) {
		$field = 0 === strpos( $reference, 'field_' ) ? acf_get_field( $reference ) : false; // Keys made from the name of a group can have "field_" twice.
		if ( ! is_array( $field ) ) {
			$field = acf_get_field( preg_replace( '~^.*(?=field_)~', '', $reference ) ); // Copied groups put theirs in front.
		}
		if ( ! is_array( $field ) || ! isset( $field['type'] ) ) {
			return array(); // Maybe it is registered later: ask again.
		}
		$known[ $reference ] = $field;
	}
	return $known[ $reference ];
}

/**
 * What somebody said about a field.
 *
 * @param string $name  Name of the custom field, or empty.
 * @param array  $field The field of ACF, or empty.
 * @param string $kind  post, term or option.
 * @return string[] Rule, and who said it. Empty when nobody did.
 */
function explicit_rule( $name, array $field, $kind ) {
	$all   = array( 'translate', 'same', 'alone' );
	$rules = (array) settings()->get( 'field_rules' );
	foreach ( array( isset( $field['key'] ) ? $field['key'] : '', $name ) as $key ) {
		if ( '' !== $key && isset( $rules[ $key ] ) && in_array( $rules[ $key ], $all, true ) ) {
			return array( $rules[ $key ], 'you' );
		}
	}
	if ( isset( $field['openplug_translations'] ) && in_array( $field['openplug_translations'], $all, true ) ) {
		return array( $field['openplug_translations'], 'field' );
	}
	$files = 'option' === $kind ? array() : told_by_files()[ 'term' === $kind ? 'terms' : 'fields' ]; // Options are read at every visit: no file is looked at.
	if ( '' !== $name && isset( $files[ $name ] ) ) {
		return array( $files[ $name ], 'file' );
	}
	// The choice another plugin for languages kept in the field.
	$had = isset( $field['wpml_cf_preferences'] ) ? (int) $field['wpml_cf_preferences'] : 0;
	$had = $had && isset( array( 1 => 'same', 2 => 'translate', 3 => 'alone' )[ $had ] ) ? array( 1 => 'same', 2 => 'translate', 3 => 'alone' )[ $had ] : '';
	return '' === $had ? array() : array( $had, 'field' );
}

/**
 * Pages, categories and links chosen in a field of ACF, in the language of the visit. Those without a translation online
 * stay as they are.
 *
 * @param mixed $value Value, as it is kept.
 * @param mixed $post  Where it is.
 * @param array $field Field.
 * @return mixed
 */
function visit_field( $value, $post, $field ) {
	if ( ! is_translated_visit() || is_admin() || is_rest() || empty( $value ) || empty( $field['type'] ) ) {
		return $value;
	}
	$code = visit_language();
	if ( 'link' === $field['type'] ) {
		if ( is_array( $value ) && ! empty( $value['url'] ) && is_string( $value['url'] ) ) {
			$new          = translated_addresses( array( $value['url'] ) );
			$value['url'] = isset( $new[ $value['url'] ] ) ? $new[ $value['url'] ] : $value['url'];
		}
		return $value;
	}
	$one = static function ( $id ) use ( $code, $field ) {
		if ( is_numeric( $id ) ) {
			$term = 'taxonomy' === $field['type'];
			$own  = version_in( (int) $id, $code, $term ? 'term' : 'post' );
			return $own && ( $term || 'publish' === get_post_status( $own ) ) ? $own : $id;
		}
		$new = is_string( $id ) ? translated_addresses( array( $id ) ) : array(); // An archive, in a list of links.
		return $new ? reset( $new ) : $id;
	};
	return is_array( $value ) ? array_map( $one, $value ) : $one( $value );
}

/**
 * Page being shown in the editor.
 *
 * @param int|null $set Used at the start of the visit.
 * @return int Original, or 0 in any other visit.
 */
function previewed( $set = null ) {
	static $id = 0;
	$id = null === $set ? $id : $set;
	return $id;
}

/**
 * Whether the tables of this file are there: right after an update they are made at the first visit to the dashboard.
 *
 * @return bool
 */
function has_memory() {
	return (int) get_option( 'openplug_translations_db' ) >= 3;
}

/**
 * Whether a page is made with a page builder, that keeps it in its own way: it is copied whole and translated there.
 *
 * @param int $id Post ID.
 * @return bool
 */
function is_built( $id ) {
	$built = false;
	foreach ( array( '_elementor_edit_mode', '_fl_builder_enabled', '_bricks_page_content_2', '_breakdance_data', 'ct_builder_shortcodes', '_brizy_post_uid', 'brizy_post_uid', '_themify_builder_settings_json', 'panels_data', 'vcv-pageContent' ) as $key ) {
		$built = $built || ! empty( get_post_meta( $id, $key, true ) );
	}
	$built = $built || 'on' === get_post_meta( $id, '_et_pb_use_builder', true );

	/**
	 * Filters whether a page is made with a page builder.
	 *
	 * @param bool $built Whether it is.
	 * @param int  $id    Post ID.
	 */
	return (bool) apply_filters( 'openplug_translations_is_built', $built, $id );
}

/**
 * Whether something of the translations follows the original.
 *
 * @param string $what order, parent, template, picture, format, comments, sticky, terms or date.
 * @return bool
 */
function keeps_equal( $what ) {
	return in_array( $what, (array) settings()->get( 'sync' ), true );
}

/**
 * Posts kept at the top in one language, when each translation decides for itself.
 *
 * @param array  $ids  Post IDs.
 * @param string $code Language.
 * @return int[]
 */
function sticky_in( array $ids, $code ) {
	$ids = array_map( 'intval', $ids );
	prime( $ids, 'post', false );
	return array_values(
		array_filter(
			$ids,
			static function ( $id ) use ( $code ) {
				return post_language( $id ) === $code;
			}
		)
	);
}

if ( is_active() ) {
	foreach ( array( 'post_object', 'relationship', 'page_link', 'taxonomy', 'link' ) as $openplug_translations_hook ) {
		add_filter( 'acf/load_value/type=' . $openplug_translations_hook, __NAMESPACE__ . '\\visit_field', 20, 3 );
	}
	unset( $openplug_translations_hook );
}

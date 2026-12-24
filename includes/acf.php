<?php
/**
 * Pages of options of ACF, one version for each language.
 *
 * ACF already knows how to keep them: with a language set, the fields of "options" are in "options_en". We only say which
 * language it is, and add what is missing: a field that is empty in a language, or was never written there, is the one of
 * the original. So a language keeps only what is different, and the rest goes on following.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Name, in the address of the dashboard, of the language in which a page of options is being changed.
 */
const OPTIONS_IN = 'openplug_language';

/**
 * Pages of options of ACF.
 *
 * @return array[] Slug => title, base (where ACF keeps its fields), capability, rule (translate or same), by (you or guess).
 */
function option_pages() {
	static $kept = null;
	if ( null !== $kept ) {
		return $kept;
	}
	$pages = array();
	$rules = (array) settings()->get( 'field_rules' );
	foreach ( function_exists( 'acf_get_options_pages' ) ? (array) acf_get_options_pages() : array() as $slug => $page ) {
		if ( empty( $page['menu_slug'] ) || ! isset( $page['post_id'] ) || is_numeric( $page['post_id'] ) || preg_match( '~^(?:post|user|term|comment|block|widget|site|blog)_~', (string) $page['post_id'] ) ) {
			continue; // Its fields are those of a page or of a person.
		}
		$slug           = (string) $page['menu_slug'];
		$title          = isset( $page['page_title'] ) ? wp_strip_all_tags( $page['page_title'] ) : $slug;
		$said           = isset( $rules[ 'page:' . $slug ] ) ? $rules[ 'page:' . $slug ] : '';
		$pages[ $slug ] = array(
			'title'      => $title,
			'base'       => 'option' === $page['post_id'] ? 'options' : (string) $page['post_id'],
			'capability' => isset( $page['capability'] ) ? $page['capability'] : 'edit_posts',
			'rule'       => in_array( $said, array( 'same', 'translate' ), true ) ? $said : ( preg_match( '~global~i', $slug . ' ' . $title ) ? 'same' : 'translate' ),
			'by'         => in_array( $said, array( 'same', 'translate' ), true ) ? 'you' : 'guess',
		);
	}
	if ( did_action( 'wp_loaded' ) ) {
		$kept = $pages;
	}
	return $pages;
}

/**
 * Where a page of options keeps its fields, and in which language.
 *
 * @param mixed $post_id As ACF writes it, such as options_en.
 * @return string[] Place of the original, and language. Empty when it is not a page of options in another language.
 */
function option_place( $post_id ) {
	static $known = array();
	if ( ! is_string( $post_id ) || false === strpos( $post_id, '_' ) ) {
		return array();
	}
	if ( ! isset( $known[ $post_id ] ) ) {
		$known[ $post_id ] = array();
		$cut               = strrpos( $post_id, '_' );
		$base              = substr( $post_id, 0, $cut );
		$code              = substr( $post_id, $cut + 1 );
		if ( isset( other_languages()[ $code ] ) && ( 'options' === $base || in_array( $base, array_column( option_pages(), 'base' ), true ) ) ) {
			$known[ $post_id ] = array( $base, $code );
		}
	}
	return $known[ $post_id ];
}

/**
 * Language of the pages of options in this request: the one of the visit, or the one chosen in the dashboard.
 *
 * @return string Code.
 */
function options_language() {
	if ( ! is_admin() ) {
		return is_translated_visit() ? visit_language() : main_language()['code'];
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show. ACF checks who saves.
	$code = isset( $_GET[ OPTIONS_IN ], $_GET['page'] ) && is_string( $_GET[ OPTIONS_IN ] ) && is_string( $_GET['page'] ) ? sanitize_key( $_GET[ OPTIONS_IN ] ) : '';
	$page = '' !== $code ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	// phpcs:enable
	if ( '' === $code || ! isset( other_languages()[ $code ] ) ) {
		return main_language()['code'];
	}
	$pages = option_pages();
	return isset( $pages[ $page ] ) && 'translate' === $pages[ $page ]['rule'] ? $code : main_language()['code'];
}

/**
 * Every value kept in one place of ACF, with one question to the database.
 *
 * @param string $place Such as options, or options_en.
 * @return array{0:string[],1:string[]} Values and keys of the fields, by name, as they are in the database.
 */
function option_rows( $place ) {
	global $wpdb;
	$rows = wp_cache_get( 'options-' . $place, 'openplug_translations' );
	if ( ! is_array( $rows ) ) {
		$rows  = array( array(), array() );
		$skip  = array();
		$start = strlen( $place ) + 1;
		foreach ( array_keys( other_languages() ) as $code ) {
			$skip[] = $place . '_' . $code . '_';
		}
		// phpcs:ignore WordPress.DB -- Kept in the cache.
		$found = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( $place . '_' ) . '%', $wpdb->esc_like( '_' . $place . '_' ) . '%' ) );
		foreach ( (array) $found as $row ) {
			$hidden = '_' === $row->option_name[0] && '_' !== $place[0] ? 1 : 0;
			$name   = substr( $row->option_name, $hidden );
			foreach ( $skip as $other ) {
				if ( 0 === strpos( $name, $other ) ) {
					continue 2; // Of another language.
				}
			}
			$rows[ $hidden ][ substr( $name, $start ) ] = $row->option_value;
		}
		wp_cache_set( 'options-' . $place, $rows, 'openplug_translations' );
	}
	return $rows;
}

/**
 * Whether a language has a list with other rows than the original around a field: there what is empty stays empty, because
 * the same row of the original is another thing.
 *
 * @param string   $name Name of the field, such as links_1_text.
 * @param string[] $own  Values of the language, by name.
 * @param string   $base Place of the original, such as options. Empty: every list here is one with other rows.
 * @return bool
 */
function in_own_list( $name, array $own, $base = '' ) {
	if ( preg_match_all( '~(?=(_\d+_))~', $name, $all, PREG_OFFSET_CAPTURE ) ) {
		foreach ( $all[1] as $match ) {
			$list = substr( $name, 0, $match[1] );
			if ( isset( $own[ $list ] ) && ( '' === $base || (string) maybe_serialize( get_option( $base . '_' . $list, '' ) ) !== (string) $own[ $list ] ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * A field of a page of options in another language, or the one of the original.
 *
 * @param mixed  $value  Null, unless somebody else answered.
 * @param mixed  $place  Where ACF is looking.
 * @param string $name   Name of the field.
 * @param bool   $hidden Whether ACF wants the key of the field, and not its value.
 * @return mixed
 */
function load_option( $value, $place, $name, $hidden = false ) {
	$where = null === $value ? option_place( $place ) : array();
	if ( ! $where ) {
		return $value;
	}
	$rows = option_rows( $place );
	$name = (string) $name;
	$own  = isset( $rows[ $hidden ? 1 : 0 ][ $name ] ) ? maybe_unserialize( $rows[ $hidden ? 1 : 0 ][ $name ] ) : null;
	if ( null !== $own && ( '' !== $own || in_own_list( $name, $rows[0], $where[0] ) ) && 'same' !== option_rule( $rows, $name ) ) {
		return $own;
	}
	$original = get_option( ( $hidden ? '_' : '' ) . $where[0] . '_' . $name, null );
	return null === $original ? '__return_null' : $original;
}

/**
 * What somebody said about a field of a page of options.
 *
 * @param array  $rows As option_rows() gives them.
 * @param string $name Name of the field.
 * @return string Rule, or empty.
 */
function option_rule( array $rows, $name ) {
	$told = isset( $rows[1][ $name ] ) ? explicit_rule( '', acf_field_of( $rows[1][ $name ] ), 'option' ) : array();
	return $told ? $told[0] : '';
}

/**
 * After the options of a language are saved: what is as in the original goes away, so that it follows it again.
 *
 * @param string $place Such as options_en.
 * @param string $base  Such as options.
 */
function clean_options( $place, $base ) {
	wp_cache_delete( 'options-' . $place, 'openplug_translations' );
	wp_cache_delete( 'options-' . $base, 'openplug_translations' );
	$rows             = option_rows( $place );
	$own              = $rows[0];
	list( $original ) = option_rows( $base );
	$lists            = array(); // Those with other rows than the original.
	foreach ( $own as $name => $value ) {
		$name = (string) $name;
		if ( isset( $original[ $name ] ) && $original[ $name ] !== $value && is_list_of_rows( $base, $name ) ) {
			$lists[ $name ] = 1;
		}
	}
	foreach ( $own as $name => $value ) {
		$name = (string) $name;
		if ( isset( $lists[ $name ] ) || in_own_list( $name, $lists ) || 'alone' === option_rule( $rows, $name ) ) {
			continue;
		}
		if ( ( isset( $original[ $name ] ) && $original[ $name ] === $value ) || '' === $value ) {
			delete_option( $place . '_' . $name );
			delete_option( '_' . $place . '_' . $name );
		}
	}
	wp_cache_delete( 'options-' . $place, 'openplug_translations' );
}

/**
 * Whether a field of the original options is a list of rows.
 *
 * @param string $base Such as options.
 * @param string $name Name of the field.
 * @return bool
 */
function is_list_of_rows( $base, $name ) {
	$rows  = option_rows( $base );
	$field = isset( $rows[1][ $name ] ) ? acf_field_of( $rows[1][ $name ] ) : array();
	return $field && in_array( $field['type'], array( 'repeater', 'flexible_content' ), true );
}

/**
 * Which row was which, when a list of the original was saved again: first the same ones, then those that look alike, then
 * those in the same place.
 *
 * @param array[] $before Rows, each with its values by name.
 * @param array[] $after  Rows.
 * @return int[] Number now => number before.
 */
function match_rows( array $before, array $after ) {
	$map  = array();
	$free = array_keys( $before );
	foreach ( $after as $new => $row ) {
		foreach ( $free as $at => $old ) {
			if ( $before[ $old ] == $row ) { // phpcs:ignore Universal.Operators.StrictComparisons -- The order does not matter.
				$map[ $new ] = $old;
				unset( $free[ $at ] );
				break;
			}
		}
	}
	foreach ( $after as $new => $row ) {
		$best  = -1;
		$score = 0.5;
		foreach ( isset( $map[ $new ] ) ? array() : $free as $at => $old ) {
			$filled = array_filter( $before[ $old ], 'strlen' );
			$same   = count( array_intersect_assoc( $filled, $row ) ) / max( 1, count( $filled ) );
			if ( $same > $score ) {
				$best  = $at;
				$score = $same;
			}
		}
		if ( $best >= 0 ) {
			$map[ $new ] = $free[ $best ];
			unset( $free[ $best ] );
		}
	}
	foreach ( $after as $new => $row ) {
		if ( ! isset( $map[ $new ] ) && in_array( $new, $free, true ) ) {
			$map[ $new ] = $new;
			unset( $free[ array_search( $new, $free, true ) ] );
		}
	}
	return $map;
}

/**
 * Rows of a list, each with its values.
 *
 * @param string[] $values All values, by name.
 * @param string   $list   Name of the list.
 * @return array[]
 */
function rows_of_list( array $values, $list ) {
	$rows = array();
	foreach ( $values as $name => $value ) {
		if ( preg_match( '~^' . preg_quote( $list, '~' ) . '_(\d+)_(.+)$~s', (string) $name, $match ) ) {
			$rows[ (int) $match[1] ][ $match[2] ] = $value;
		}
	}
	ksort( $rows );
	return $rows;
}

/**
 * Values of a list with its rows in another order.
 *
 * @param string[] $values All values, by name.
 * @param string   $list   Name of the list.
 * @param int[]    $map    Number now => number before. A row that is not there goes away.
 * @return string[]
 */
function move_rows( array $values, $list, array $map ) {
	$back = array_flip( $map );
	$new  = array();
	foreach ( $values as $name => $value ) {
		if ( preg_match( '~^' . preg_quote( $list, '~' ) . '_(\d+)_(.+)$~s', (string) $name, $match ) ) {
			if ( isset( $back[ (int) $match[1] ] ) ) {
				$new[ $list . '_' . $back[ (int) $match[1] ] . '_' . $match[2] ] = $value;
			}
			continue;
		}
		$new[ $name ] = $value;
	}
	return $new;
}

/**
 * After the options of the original are saved: the translated texts of a list go with their row.
 *
 * @param string $base   Such as options.
 * @param array  $before What was there, as option_rows() gives it.
 */
function follow_rows( $base, array $before ) {
	wp_cache_delete( 'options-' . $base, 'openplug_translations' );
	$after = option_rows( $base );
	if ( $after[0] === $before[0] ) {
		return;
	}
	$lists = array();
	foreach ( $before[0] as $name => $value ) {
		$field = isset( $before[1][ $name ] ) ? acf_field_of( $before[1][ $name ] ) : array();
		if ( $field && in_array( $field['type'], array( 'repeater', 'flexible_content' ), true ) ) {
			$lists[ (string) $name ] = substr_count( (string) $name, '_' );
		}
	}
	asort( $lists ); // The outer ones first.
	foreach ( array_keys( other_languages() ) as $code ) {
		$place = $base . '_' . $code;
		wp_cache_delete( 'options-' . $place, 'openplug_translations' );
		$own  = option_rows( $place );
		$new  = $own;
		$was  = $before[0];
		$todo = array_keys( $lists );
		while ( $own[0] && $todo ) {
			$list = (string) array_shift( $todo );
			if ( isset( $new[0][ $list ], $was[ $list ] ) && $new[0][ $list ] === $was[ $list ] ) {
				unset( $new[0][ $list ], $new[1][ $list ] ); // The same rows as the original: they follow it.
			}
			if ( isset( $new[0][ $list ] ) || in_own_list( $list, $new[0] ) ) {
				continue; // This language has rows of its own.
			}
			$move   = match_rows( rows_of_list( $was, $list ), rows_of_list( $after[0], $list ) );
			$new[0] = move_rows( $new[0], $list, $move );
			$new[1] = move_rows( $new[1], $list, $move );
			$was    = move_rows( $was, $list, $move );
			$back   = array_flip( $move );
			$left   = array();
			foreach ( $todo as $inner ) { // Lists inside this one have moved too.
				if ( preg_match( '~^' . preg_quote( $list, '~' ) . '_(\d+)_(.+)$~s', (string) $inner, $match ) ) {
					if ( isset( $back[ (int) $match[1] ] ) ) {
						$left[] = $list . '_' . $back[ (int) $match[1] ] . '_' . $match[2];
					}
					continue;
				}
				$left[] = $inner;
			}
			$todo = $left;
		}
		foreach ( array( '', '_' ) as $hidden => $sign ) {
			foreach ( array_diff_key( $own[ $hidden ], $new[ $hidden ] ) as $name => $value ) {
				delete_option( $sign . $place . '_' . $name );
			}
			foreach ( $new[ $hidden ] as $name => $value ) {
				if ( ! isset( $own[ $hidden ][ $name ] ) || $own[ $hidden ][ $name ] !== $value ) {
					update_option( $sign . $place . '_' . $name, maybe_unserialize( $value ), false );
				}
			}
		}
		wp_cache_delete( 'options-' . $place, 'openplug_translations' );
	}
}

/**
 * Saves of the pages of options: what was there before, and what to do after.
 *
 * @param mixed $post_id Where ACF saves.
 */
function on_options_saved( $post_id ) {
	static $before = array();
	$place = option_place( $post_id );
	$base  = $place ? $place[0] : ( is_string( $post_id ) && in_array( $post_id, array_merge( array( 'options' ), array_column( option_pages(), 'base' ) ), true ) ? $post_id : '' );
	if ( '' === $base ) {
		return;
	}
	if ( ! isset( $before[ $post_id ] ) ) {
		$before[ $post_id ] = $place ? array() : option_rows( $base );
		return; // The first of the two calls: ACF has not saved yet.
	}
	if ( $place ) {
		clean_options( $post_id, $base );
	} else {
		follow_rows( $base, $before[ $post_id ] );
	}
	unset( $before[ $post_id ] );

	/** This action is documented in texts.php. */
	do_action( 'openplug_translations_visibility', $place ? $place[1] : main_language()['code'] );
}

/**
 * Fields of the pages of options that are translated.
 *
 * @return array[] Slug of the page => title, fields: name => value, text, kind, names, label, key (of ACF), base.
 */
function option_fields() {
	load_work();
	$found = array();
	$pages = wp_list_filter( option_pages(), array( 'rule' => 'translate' ) );
	$tops  = array(); // Base => name of a first field => page.
	foreach ( $pages as $slug => $page ) {
		if ( ! current_user_can( $page['capability'] ) ) {
			continue;
		}
		$found[ $slug ] = array(
			'title'  => $page['title'],
			'fields' => array(),
		);
		$rows           = option_rows( $page['base'] );
		foreach ( (array) acf_get_field_groups( array( 'options_page' => $slug ) ) as $group ) {
			foreach ( (array) acf_get_fields( $group ) as $field ) {
				if ( empty( $field['name'] ) ) {
					continue;
				}
				$tops[ $page['base'] ][ $field['name'] ] = $slug;
				// Never saved: visitors read the text ACF has ready.
				if ( ! isset( $rows[0][ $field['name'] ] ) && isset( $field['default_value'] ) && is_string( $field['default_value'] ) && in_array( $field['type'], array( 'text', 'textarea', 'wysiwyg' ), true ) ) {
					$texts = texts_in_fields(
						array(
							$field['name']       => array( $field['default_value'] ),
							'_' . $field['name'] => array( $field['key'] ),
						),
						'option'
					);
					foreach ( $texts as $name => $text ) {
						$found[ $slug ]['fields'][ $name ] = $text + array(
							'key'  => $field['key'],
							'base' => $page['base'],
						);
					}
				}
			}
		}
	}
	foreach ( $tops as $base => $names ) {
		$rows = option_rows( $base );
		$all  = array();
		uksort(
			$names,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);
		foreach ( $rows[0] as $name => $value ) {
			if ( isset( $rows[1][ $name ] ) ) {
				$all[ $name ]       = array( $value );
				$all[ '_' . $name ] = array( $rows[1][ $name ] );
			}
		}
		foreach ( texts_in_fields( $all, 'option' ) as $name => $text ) {
			foreach ( $names as $top => $slug ) {
				if ( $name === $top || 0 === strpos( $name, $top . '_' ) ) {
					$found[ $slug ]['fields'][ $name ] = $text + array(
						'key'  => $rows[1][ $name ],
						'base' => $base,
					);
					break;
				}
			}
		}
	}
	return array_filter(
		$found,
		static function ( $page ) {
			return (bool) $page['fields'];
		}
	);
}

/**
 * Texts of the pages of options, and of the options that the theme and the plugins name, to translate with the texts of
 * the site.
 *
 * @param string $code Language.
 * @return array[] As text_groups() in site.php: title, text and lines. The name of each field begins with "options[".
 */
function option_texts( $code ) {
	load_work();
	$groups = array();
	if ( ! isset( other_languages()[ $code ] ) ) {
		return $groups;
	}
	foreach ( function_exists( 'acf_get_field_groups' ) ? option_fields() : array() as $slug => $page ) {
		$lines = array();
		foreach ( $page['fields'] as $name => $field ) {
			$rows = option_rows( $field['base'] . '_' . $code );
			if ( in_own_list( (string) $name, $rows[0], $field['base'] ) ) {
				continue; // Its rows are others: they are changed in the page of options.
			}
			foreach ( pair_texts( $field['text'], option_own( $rows, $name, $field ), $field['kind'], $field['names'] )[1] as $number => $pair ) {
				$lines[] = array( 'options[' . ( 'options' === $field['base'] ? '' : $field['base'] . '|' ) . $name . ':' . $number . ']', $field['label'], $pair['original'], $pair['translation'] );
			}
		}
		if ( $lines ) {
			$groups[ 'options-' . sanitize_key( $slug ) ] = array(
				'title' => $page['title'],
				'text'  => __( 'Empty: visitors read the original. Pictures and links of this page can be changed there, language by language.', 'openplug-translations' ),
				'lines' => $lines,
			);
		}
	}
	$lines = array();
	foreach ( named_options() as $text ) {
		foreach ( pair_texts( $text['value'], named_option_in( $text, $code ), option_kind( $text['value'] ) )[1] as $number => $pair ) {
			$lines[] = array( 'options[' . named_option_key( $text ) . ':' . $number . ']', field_label( (string) ( $text['path'] ? end( $text['path'] ) : $text['option'] ) ), $pair['original'], $pair['translation'] );
		}
	}
	if ( $lines ) {
		$groups['options-named'] = array(
			'title' => __( 'Settings of the theme and of plugins', 'openplug-translations' ),
			'text'  => __( 'Texts written in their settings. Empty: visitors read the original.', 'openplug-translations' ),
			'lines' => $lines,
		);
	}
	return $groups;
}

/**
 * Kind of a text of an option, for the Reader.
 *
 * @param string $value Text.
 * @return string
 */
function option_kind( $value ) {
	return preg_match( '~\R\s*\R|<[a-zA-Z/!]~', $value ) ? 'page' : 'plain';
}

/**
 * Key of a text of an option named by a language file.
 *
 * @param array $text One of named_options().
 * @return string
 */
function named_option_key( array $text ) {
	return 'named|' . substr( md5( $text['option'] . "\n" . told_exact_path( $text['path'] ) ), 0, 16 );
}

/**
 * Text a language has in a field of a page of options.
 *
 * @param array  $rows  As option_rows() gives them, of that language.
 * @param string $name  Name of the field.
 * @param array  $field One of option_fields().
 * @return string Empty when it has none.
 */
function option_own( array $rows, $name, array $field ) {
	$own = isset( $rows[0][ $name ] ) ? maybe_unserialize( $rows[0][ $name ] ) : '';
	if ( 'json' === $field['kind'] ) {
		return is_array( $own ) ? (string) only_values( $own ) : (string) $own;
	}
	return words_of_value( $own );
}

/**
 * Saves the texts given by option_texts().
 *
 * @param string[] $sent What is inside "options[...]" => text. The others stay as they are; an empty one goes back to the original.
 * @param string   $code Language.
 * @return int How many changed.
 */
function save_option_texts( array $sent, $code ) {
	load_work();
	$typed = array();
	$count = 0;
	if ( ! isset( other_languages()[ $code ] ) ) {
		return 0;
	}
	foreach ( $sent as $key => $text ) {
		$cut = strrpos( (string) $key, ':' );
		if ( $cut && is_string( $text ) && ctype_digit( substr( $key, $cut + 1 ) ) ) {
			$typed[ substr( $key, 0, $cut ) ][ (int) substr( $key, $cut + 1 ) ] = $text;
		}
	}
	foreach ( $typed && function_exists( 'acf_get_field_groups' ) ? option_fields() : array() as $page ) {
		foreach ( $page['fields'] as $name => $field ) {
			$key = ( 'options' === $field['base'] ? '' : $field['base'] . '|' ) . $name;
			if ( ! isset( $typed[ $key ] ) ) {
				continue;
			}
			$place = $field['base'] . '_' . $code;
			$rows  = option_rows( $place );
			$new   = in_own_list( (string) $name, $rows[0], $field['base'] ) ? null : translate_value( $field['text'], option_own( $rows, $name, $field ), $field['kind'], $typed[ $key ], $field['names'] );
			if ( null === $new ) {
				continue;
			}
			if ( $new === $field['text'] ) {
				delete_option( $place . '_' . $name );
				delete_option( '_' . $place . '_' . $name );
			} else {
				$own = isset( $rows[0][ $name ] ) ? maybe_unserialize( $rows[0][ $name ] ) : '';
				update_option( $place . '_' . $name, field_value( is_array( $own ) && $own ? $own : $field['value'], $new ), false );
				update_option( '_' . $place . '_' . $name, $field['key'], false );
			}
			wp_cache_delete( 'options-' . $place, 'openplug_translations' );
			function_exists( 'acf_flush_value_cache' ) && acf_flush_value_cache( $place, $name );
			++$count;
		}
	}
	foreach ( $typed ? named_options() : array() as $text ) {
		$key = named_option_key( $text );
		if ( isset( $typed[ $key ] ) ) {
			$new = translate_value( $text['value'], named_option_in( $text, $code ), option_kind( $text['value'] ), $typed[ $key ] );
			if ( null !== $new ) {
				save_named_option( $text, $new, $code );
				++$count;
			}
		}
	}
	if ( $count ) {
		/** This action is documented in texts.php. */
		do_action( 'openplug_translations_visibility', $code );
	}
	return $count;
}

/**
 * In a page of options: which language it is, and the others.
 *
 * @param array $page Page of options.
 */
function options_switcher( $page ) {
	$pages = option_pages();
	$slug  = isset( $page['menu_slug'] ) ? (string) $page['menu_slug'] : '';
	if ( ! isset( $pages[ $slug ] ) ) {
		return;
	}
	echo '<div class="misc-pub-section openplug-options-language">';
	if ( 'same' === $pages[ $slug ]['rule'] ) {
		esc_html_e( 'These options are the same in every language.', 'openplug-translations' );
		if ( current_user_can( 'manage_options' ) ) {
			echo ' <a href="' . esc_url( settings()->url( 'settings', array( 'fields' => 1 ) ) ) . '">' . esc_html__( 'Change', 'openplug-translations' ) . '</a>';
		}
		echo '</div>';
		return;
	}
	$now  = options_language();
	$main = main_language()['code'];
	echo '<strong id="openplug-options-language">' . esc_html__( 'Language', 'openplug-translations' ) . '</strong><ul aria-labelledby="openplug-options-language" style="margin:4px 0 0">';
	foreach ( array_merge( array( $main ), array_map( 'strval', array_keys( other_languages() ) ) ) as $code ) {
		$url = menu_page_url( $slug, false );
		$url = $main === $code ? $url : add_query_arg( OPTIONS_IN, $code, $url );
		echo '<li style="margin:2px 0">' . ( $now === $code ? '<strong aria-current="true">' . esc_html( language_name( $code ) ) . '</strong>' : '<a href="' . esc_url( $url ) . '">' . esc_html( language_name( $code ) ) . '</a>' ) . '</li>';
	}
	echo '</ul>';
	if ( $main !== $now ) {
		echo '<p class="description">' . esc_html__( 'What you leave as it is, or empty, follows the original also when it changes. If you add or remove a row of a list, that list is on its own from then on.', 'openplug-translations' ) . '</p>';
	}
	echo '</div>';
}

if ( is_active() ) {
	add_filter(
		'acf/settings/default_language',
		static function () {
			return main_language()['code'];
		}
	);
	add_filter( 'acf/settings/current_language', __NAMESPACE__ . '\\options_language' );
	// Pages that keep their fields in a place of their own: ACF adds the language only to "options".
	add_filter(
		'acf/validate_post_id',
		static function ( $post_id ) {
			if ( ! is_string( $post_id ) || '' === $post_id || 0 === strpos( $post_id, 'options' ) || is_numeric( $post_id ) || preg_match( '~^(?:post|user|term|comment|block|widget|site|blog|field|group)_~', $post_id ) ) {
				return $post_id;
			}
			$code = options_language();
			return main_language()['code'] !== $code && in_array( $post_id, array_column( option_pages(), 'base' ), true ) ? $post_id . '_' . $code : $post_id;
		}
	);
	add_filter( 'acf/pre_load_metadata', __NAMESPACE__ . '\\load_option', 20, 4 );
	add_action( 'acf/save_post', __NAMESPACE__ . '\\on_options_saved', 1 );
	add_action( 'acf/save_post', __NAMESPACE__ . '\\on_options_saved', 30 );
	add_action( 'acf/options_page/submitbox_before_major_actions', __NAMESPACE__ . '\\options_switcher' );
	add_filter( 'acf_the_content', __NAMESPACE__ . '\\translate_links', 50 );
	foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $openplug_translations_hook ) {
		add_action(
			$openplug_translations_hook,
			static function ( $option ) {
				if ( preg_match( '~^_?options_~', (string) $option ) ) {
					foreach ( array_merge( array( '' ), array_keys( other_languages() ) ) as $code ) {
						wp_cache_delete( 'options-options' . ( '' === $code ? '' : '_' . $code ), 'openplug_translations' );
					}
				}
			}
		);
	}
	unset( $openplug_translations_hook );
	// In the settings of each field, among the others of ACF.
	add_action(
		'acf/render_field_presentation_settings',
		static function ( $field ) {
			if ( ! function_exists( 'acf_render_field_setting' ) || in_array( isset( $field['type'] ) ? $field['type'] : '', array( 'tab', 'accordion', 'message' ), true ) ) {
				return;
			}
			acf_render_field_setting(
				$field,
				array(
					'label'        => __( 'In the other languages', 'openplug-translations' ),
					'instructions' => __( 'Usually the plugin understands by itself.', 'openplug-translations' ),
					'type'         => 'select',
					'name'         => 'openplug_translations',
					'choices'      => array(
						''          => __( 'Automatic', 'openplug-translations' ),
						'translate' => __( 'Translate', 'openplug-translations' ),
						'same'      => __( 'Same in every language', 'openplug-translations' ),
						'alone'     => __( 'Each language its own', 'openplug-translations' ),
					),
				)
			);
		}
	);
}

/**
 * Where ACF keeps the version of an option in a language.
 *
 * @param string $option Name of the option in the main language, such as options_phone.
 * @param string $code   Language.
 * @return string Such as options_en_phone. Empty when it is not of a page of options.
 */
function option_version_name( $option, $code ) {
	foreach ( array_unique( array_merge( wp_list_pluck( option_pages(), 'base' ), array( 'options' ) ) ) as $base ) {
		if ( 0 === strpos( $option, $base . '_' ) ) {
			return $base . '_' . $code . substr( $option, strlen( $base ) );
		}
	}
	return '';
}

/**
 * Whether a language already has its version of an option. Other plugins use the same place of ACF: there is nothing to
 * bring then, and nothing to take away.
 *
 * @param string $option Name of the option in the main language.
 * @param string $code   Language.
 * @return bool
 */
function has_option_version( $option, $code ) {
	$name = option_version_name( $option, $code );
	return '' !== $name && null !== get_option( $name, null );
}

/**
 * Writes the version of an option in a language, or takes it away.
 *
 * @param string $option Name of the option in the main language, such as options_phone.
 * @param string $code   Language.
 * @param mixed  $value  Value, or null to take it away.
 * @return true|\WP_Error
 */
function set_option_version( $option, $code, $value ) {
	$name = option_version_name( $option, $code );
	if ( '' === $name || ! isset( other_languages()[ $code ] ) ) {
		return new \WP_Error( 'openplug_option', __( 'This is not in a page of options of ACF. Nothing was saved.', 'openplug-translations' ) );
	}
	if ( null === $value ) {
		delete_option( $name );
		delete_option( '_' . $name );
	} else {
		update_option( $name, $value, false );
		$field = get_option( '_' . $option );
		$field && update_option( '_' . $name, $field, false );
	}
	foreach ( array_unique( wp_list_pluck( option_pages(), 'base' ) ) as $base ) {
		wp_cache_delete( 'options-' . $base . '_' . $code, 'openplug_translations' );
	}
	return true;
}

<?php
/**
 * Answers to the themes and plugins that ask another plugin which language it is.
 *
 * A theme made years ago asks its questions with the names of another plugin: filters, functions, one constant. With us
 * nobody would answer, and some themes would stop. So we answer, in the shapes they expect, with our languages and texts.
 *
 * We never say that we are that plugin: its version, its classes and its objects are not here, because who looks for them
 * then uses its database. The functions are in compat-functions.php, and only where nobody else has them.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Language of the visit for who asks from outside: there is always one.
 *
 * @return string Code.
 */
function asked_language() {
	$code = visit_language();
	return '' === $code ? main_language()['code'] : $code;
}

/**
 * Whether something is a term or a post, from the names others use: category, tax_category, post_page, page.
 *
 * @param string $type Type.
 * @return string term or post.
 */
function asked_kind( $type ) {
	$type = (string) $type;
	return taxonomy_exists( $type ) || ( 0 === strpos( $type, 'tax_' ) && taxonomy_exists( substr( $type, 4 ) ) ) ? 'term' : 'post';
}

/**
 * ID of the version of something in a language.
 *
 * @param mixed       $id       ID.
 * @param string      $kind     post or term.
 * @param string|null $code     Language, or null for the one of the visit.
 * @param bool        $original Whether to have the ID itself when there is no version.
 * @return int 0 when there is none. Visitors don't get what is not online.
 */
function asked_version( $id, $kind = 'post', $code = null, $original = false ) {
	$id   = is_scalar( $id ) ? (int) $id : 0;
	$code = is_string( $code ) && '' !== $code ? $code : asked_language();
	if ( ! $id || ! has_language( $id, $kind ) || language_of_object( $id, $kind ) === $code ) {
		return $id; // A picture, a menu, or what has no language: it is the same everywhere.
	}
	$own = version_in( $id, $code, $kind );
	if ( $own && 'post' === $kind && 'publish' !== get_post_status( $own ) && ! ( did_action( 'init' ) && current_user_can( 'edit_post', $own ) ) ) {
		$own = 0;
	}
	return $own ? $own : ( $original ? $id : 0 );
}

/**
 * Versions of something, by language.
 *
 * @param int    $id   ID.
 * @param string $kind post or term.
 * @return int[]
 */
function asked_versions( $id, $kind = 'post' ) {
	$id = (int) $id;
	return $id && has_language( $id, $kind ) ? array_map( 'intval', versions_of( $id, $kind ) ) : array();
}

/**
 * Name of a language, as it is said in another one.
 *
 * @param string $code Language.
 * @param string $in   Language of the name.
 * @return string
 */
function asked_name( $code, $in = '' ) {
	$one = language( $code );
	$two = language( '' === $in ? asked_language() : $in );
	if ( ! $one ) {
		return '';
	}
	if ( ! $two || $code === $two['code'] ) {
		return $one['name'];
	}
	$name = class_exists( 'Locale' ) ? (string) \Locale::getDisplayLanguage( $one['locale'], $two['locale'] ) : '';
	$name = '' === $name || strtolower( $name ) === strtok( $one['locale'], '_' ) ? ( 0 === strpos( $two['locale'], 'en' ) ? $one['english'] : $one['name'] ) : $name;
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 ) : ucfirst( $name );
}

/**
 * The languages visitors can see, with everything a switcher made by a theme reads.
 *
 * @param array|string $args skip_missing, orderby (id, code or name), order.
 * @return array[] Code => details.
 */
function languages_for_themes( $args = array() ) {
	$args     = wp_parse_args(
		$args,
		array(
			'skip_missing' => 0,
			'orderby'      => 'custom',
			'order'        => 'asc',
		)
	);
	$versions = did_action( 'wp' ) && ! is_admin() ? page_versions() : array();
	$list     = is_archive_or_search();
	$all      = array();
	$number   = 0;
	foreach ( is_admin() ? array_merge( array( main_language()['code'] ), array_map( 'strval', array_keys( other_languages() ) ) ) : visible_languages() as $code ) {
		$language = language( $code );
		$missing  = isset( $versions[ $code ] ) && ! $versions[ $code ]['exact'] && ! $list;
		++$number;
		if ( ! $language || ( $missing && $args['skip_missing'] ) ) {
			continue;
		}
		$all[ $code ] = array(
			'id'               => (string) $number,
			'code'             => $code,
			'language_code'    => $code,
			'active'           => asked_language() === $code ? '1' : 0,
			'native_name'      => $language['name'],
			'translated_name'  => asked_name( $code ),
			'english_name'     => $language['english'],
			'display_name'     => asked_name( $code ),
			'name'             => $language['name'],
			'default_locale'   => $language['locale'],
			'locale'           => $language['locale'],
			'tag'              => hreflang( $code ),
			'major'            => '1',
			'encode_url'       => '0',
			'missing'          => $missing ? 1 : 0,
			'url'              => isset( $versions[ $code ] ) ? $versions[ $code ]['url'] : home_of( $code ),
			'country_flag_url' => asked_flag( $code ),
			'rtl'              => $language['rtl'] ? 1 : 0,
		);
	}
	if ( in_array( $args['orderby'], array( 'code', 'name' ), true ) ) {
		$all = wp_list_sort( $all, 'code' === $args['orderby'] ? 'code' : 'translated_name', 'desc' === strtolower( (string) $args['order'] ) ? 'DESC' : 'ASC', true );
	}
	return $all;
}

/**
 * Whether the page is a list, that every language has.
 *
 * @return bool
 */
function is_archive_or_search() {
	return did_action( 'wp' ) && ! is_admin() && ( ( is_archive() && ! is_category() && ! is_tag() && ! is_tax() ) || is_search() );
}

/**
 * Picture of the flag a theme shows next to a language. A language is not a country, so there is one only if the theme or
 * somebody else gives it.
 *
 * @param string $code Language.
 * @return string Address, or empty.
 */
function asked_flag( $code ) {
	/**
	 * Filters the address of the flag given to a theme that makes its own switcher.
	 *
	 * @param string $url  Address. Empty: no flag.
	 * @param string $code Language.
	 */
	return (string) apply_filters( 'openplug_translations_flag_url', '', $code );
}

/**
 * Words of the theme or of a plugin, in the language of the visit. They are in "Texts of the site", with the others.
 *
 * @param mixed  $text Original.
 * @param string $code Language, or empty for the one of the visit.
 * @return mixed The original, when it has no translation.
 */
function asked_text( $text, $code = '' ) {
	$code = is_string( $code ) && '' !== $code ? $code : visit_language();
	if ( ! is_string( $text ) || '' === trim( $text ) || ! isset( other_languages()[ $code ] ) ) {
		return $text;
	}
	if ( ! preg_match( '~[<&]~', $text ) ) {
		$own = text_in( $text, 'page', $code );
		return '' === $own ? $text : $own;
	}
	$reader = new Reader( $text, 'html' );
	$new    = array();
	foreach ( $reader->units() as $number => $unit ) {
		$own = text_in( $unit->text, 'page', $code );
		if ( '' !== $own ) {
			$new[ $number ] = from_field( $own, $unit );
		}
	}
	return $new ? $reader->build( $new ) : $text;
}

/**
 * Puts the words a theme or a plugin wants translated in the list of "Texts of the site". Only in the dashboard: a visit
 * writes nothing.
 *
 * @param mixed $text Text.
 */
function note_text( $text ) {
	static $found = array();
	if ( ! is_admin() || ! is_string( $text ) || '' === trim( $text ) || mb_strlen( $text ) > 2000 ) {
		return;
	}
	if ( ! $found ) {
		add_action(
			'shutdown',
			static function () use ( &$found ) {
				keep_texts( array_keys( $found ) );
			}
		);
	}
	$found[ $text ] = 1;
}

/**
 * Writes down the words given by note_text(), once a day or when they change.
 *
 * @param string[] $texts Texts.
 */
function keep_texts( array $texts ) {
	global $wpdb;
	if ( (int) get_option( 'openplug_translations_db' ) !== DB_VERSION ) {
		return;
	}
	$codes = array_map( 'strval', array_keys( other_languages() ) );
	$mark  = md5( implode( "\n", $texts ) . implode( ',', $codes ) );
	if ( get_transient( 'openplug_translations_noted' ) === $mark ) {
		return;
	}
	set_transient( 'openplug_translations_noted', $mark, DAY_IN_SECONDS );
	$units = array();
	foreach ( array_slice( $texts, 0, 2000 ) as $text ) {
		foreach ( ( new Reader( (string) $text, 'html' ) )->units() as $unit ) {
			if ( mb_strlen( $unit->text ) <= 500 ) {
				$units[ fingerprint( $unit->text ) ] = $unit->text;
			}
		}
	}
	$table = texts_table();
	$today = gmdate( 'Y-m-d' );
	foreach ( $codes as $code ) {
		foreach ( array_chunk( $units, 200, true ) as $some ) {
			$rows = array();
			foreach ( $some as $print => $text ) {
				$rows[] = $wpdb->prepare( '(%s, %s, %s, %s, %s, %s)', $code, 'page', (string) $print, $text, '', $today );
			}
			// phpcs:ignore WordPress.DB -- Our table, prepared above.
			$wpdb->query( "INSERT INTO $table (language, place, print, original, translation, seen) VALUES " . implode( ', ', $rows ) . ' ON DUPLICATE KEY UPDATE seen = VALUES(seen)' );
		}
	}
}

/**
 * Changes language in the middle of a visit, as some plugins do to write an email. Null goes back.
 *
 * @param string|null $code Language. "all": no language, as in the dashboard.
 */
function switch_visit( $code = null ) {
	static $first = null;
	if ( null === $first ) {
		$first = visit_language();
	}
	if ( null === $code || '' === $code ) {
		visit_language( $first );
		$first = null;
	} elseif ( 'all' === $code ) {
		visit_language( '' );
	} elseif ( is_string( $code ) && language( $code ) ) {
		visit_language( $code );
	}
}

/**
 * What others want to know of the language of something.
 *
 * @param int    $id   ID. Of a term, its number in the taxonomy.
 * @param string $type Such as post_page or tax_category.
 * @return object|null
 */
function asked_details( $id, $type ) {
	$kind = asked_kind( $type );
	$id   = 'term' === $kind ? asked_term( $id ) : (int) $id;
	if ( ! $id || ! has_language( $id, $kind ) ) {
		return null;
	}
	$group = group_of( $id, $kind );
	return (object) array(
		'element_id'           => $id,
		'trid'                 => $group['original'],
		'language_code'        => language_of_object( $id, $kind ),
		'source_language_code' => $group['original'] === $id ? null : language_of_object( $group['original'], $kind ),
	);
}

/**
 * ID of a term, from its number in the taxonomy. Nearly always they are the same.
 *
 * @param int $number term_taxonomy_id.
 * @return int
 */
function asked_term( $number ) {
	$term = get_term_by( 'term_taxonomy_id', (int) $number );
	return $term instanceof \WP_Term ? (int) $term->term_id : (int) $number;
}

/**
 * All the versions of something, as objects.
 *
 * @param int    $id   ID of any of them.
 * @param string $type Such as post_page or tax_category.
 * @return object[] By language.
 */
function asked_translations( $id, $type ) {
	$kind = asked_kind( $type );
	$all  = asked_versions( $id, $kind );
	$from = group_of( (int) $id, $kind )['original'];
	$rows = array();
	foreach ( $all as $code => $own ) {
		$row = array(
			'translation_id'       => $own,
			'language_code'        => (string) $code,
			'element_id'           => $own,
			'source_language_code' => $own === $from ? null : language_of_object( $from, $kind ),
			'element_type'         => (string) $type,
			'original'             => $own === $from ? '1' : '0',
		);
		if ( 'term' === $kind ) {
			$term = get_term( $own );
			$row += $term instanceof \WP_Term ? array(
				'name'    => $term->name,
				'term_id' => $term->term_id,
			) : array();
		} else {
			$row += array(
				'post_title'  => get_post_field( 'post_title', $own ),
				'post_status' => get_post_status( $own ),
			);
		}
		$rows[ $code ] = (object) $row;
	}
	return $rows;
}

/**
 * Language of a post, with its names.
 *
 * @param int|null $id Post ID, or null for the one being shown.
 * @return array
 */
function asked_information( $id = null ) {
	$id       = $id ? (int) $id : (int) get_the_ID();
	$code     = $id && has_language( $id ) ? post_language( $id ) : asked_language();
	$language = language( $code );
	return array(
		'language_code'      => $code,
		'locale'             => $language['locale'],
		'text_direction'     => (bool) $language['rtl'],
		'display_name'       => asked_name( $code ),
		'native_name'        => $language['name'],
		'different_language' => asked_language() !== $code,
	);
}

/**
 * Address of a page of the site in a language.
 *
 * @param string      $url  Address.
 * @param string|null $code Language, or null for the one of the visit.
 * @return string
 */
function asked_address( $url, $code = null ) {
	$code = is_string( $code ) && language( $code ) ? $code : asked_language();
	$new  = in_language(
		$code,
		static function () use ( $url ) {
			return translated_addresses( array( (string) $url ) );
		}
	);
	return $new ? (string) reset( $new ) : address_in( (string) $url, $code );
}

/**
 * Whether our functions can take the names others use. Not while a plugin is being installed or activated: if it was the
 * one those names belong to, it could not start.
 *
 * @return bool
 */
function can_take_names() {
	// phpcs:disable WordPress.Security -- Only looks at what is being done.
	$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? $_REQUEST['action'] : '';
	$second = isset( $_REQUEST['action2'] ) && is_string( $_REQUEST['action2'] ) ? $_REQUEST['action2'] : '';
	$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
	$route  = isset( $_REQUEST['rest_route'] ) && is_string( $_REQUEST['rest_route'] ) ? $_REQUEST['rest_route'] : '';
	// phpcs:enable
	return ! ( defined( 'WP_CLI' ) && WP_CLI )
		&& ! defined( 'WP_SANDBOX_SCRAPING' )
		&& ! ( is_admin() && preg_match( '~activate|plugin|error_scrape~', $action . ' ' . $second ) )
		&& ! preg_match( '~/wp/v2/plugins|/wp-admin/(?:network/)?update(?:-core)?\.php~', $uri . ' ' . $route );
}

/**
 * Answers to the filters and to the actions others use.
 */
function answer_others() {
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- The names are those themes ask for.
	$answers = array(
		'wpml_current_language'              => __NAMESPACE__ . '\\asked_language',
		'wpml_default_language'              => static function () {
			return main_language()['code'];
		},
		'wpml_active_languages'              => static function ( $none = null, $args = array() ) {
			return languages_for_themes( $args );
		},
		'wpml_object_id'                     => static function ( $id = 0, $type = 'post', $original = false, $code = null ) {
			$own = asked_version( $id, asked_kind( $type ), $code, (bool) $original );
			return $own ? $own : null;
		},
		'wpml_translate_single_string'       => static function ( $text = '', $domain = '', $name = '', $code = null ) {
			return asked_text( $text, (string) $code );
		},
		'wpml_translate_string'              => static function ( $text = '' ) {
			return asked_text( $text );
		},
		'wpml_home_url'                      => static function () {
			return home_of( asked_language() );
		},
		'wpml_permalink'                     => static function ( $url = '', $code = null ) {
			return asked_address( $url, $code );
		},
		'wpml_post_language_details'         => static function ( $none = null, $id = null ) {
			return asked_information( $id );
		},
		'wpml_element_language_code'         => static function ( $none = null, $args = array() ) {
			$details = isset( $args['element_id'] ) ? asked_details( $args['element_id'], isset( $args['element_type'] ) ? $args['element_type'] : 'post' ) : null;
			return $details ? $details->language_code : null;
		},
		'wpml_element_language_details'      => static function ( $none = null, $args = array() ) {
			return isset( $args['element_id'] ) ? asked_details( $args['element_id'], isset( $args['element_type'] ) ? $args['element_type'] : 'post' ) : null;
		},
		'wpml_element_trid'                  => static function ( $none = null, $id = 0, $type = 'post_post' ) {
			$details = asked_details( $id, $type );
			return $details ? $details->trid : null;
		},
		'wpml_original_element_id'           => static function ( $none = null, $id = 0, $type = 'post_post' ) {
			$details = asked_details( $id, $type );
			return $details ? $details->trid : null;
		},
		'wpml_get_element_translations'      => static function ( $none = null, $id = 0, $type = 'post_post' ) {
			return asked_translations( $id, $type );
		},
		'wpml_element_has_translations'      => static function ( $none = null, $id = 0, $type = 'post' ) {
			return count( asked_versions( $id, asked_kind( $type ) ) ) > 1;
		},
		'wpml_is_translated_post_type'       => static function ( $none = null, $type = '' ) {
			return in_array( $type, translatable_types(), true );
		},
		'wpml_is_translated_taxonomy'        => static function ( $none = null, $taxonomy = '' ) {
			return in_array( preg_replace( '~^tax_~', '', (string) $taxonomy ), translatable_taxonomies(), true );
		},
		'wpml_is_rtl'                        => static function () {
			return (bool) language( asked_language() )['rtl'];
		},
		'wpml_language_is_active'            => static function ( $none = null, $code = '' ) {
			return (bool) language( (string) $code );
		},
		'wpml_translated_language_name'      => static function ( $none = null, $code = '', $in = '' ) {
			return asked_name( (string) $code, is_string( $in ) ? $in : '' );
		},
	);
	foreach ( $answers as $hook => $answer ) {
		add_filter( $hook, $answer, 10, 4 );
	}
	add_action(
		'wpml_register_single_string',
		static function ( $domain = '', $name = '', $text = '' ) {
			note_text( $text );
		},
		10,
		3
	);
	add_action( 'wpml_switch_language', __NAMESPACE__ . '\\switch_visit' );
	$print = static function () {
		echo switcher(); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by switcher().
	};
	foreach ( array( 'wpml_add_language_selector', 'wpml_footer_language_selector', 'wpml_language_switcher', 'icl_language_selector' ) as $hook ) {
		add_action( $hook, $print );
	}
	add_action(
		'wpml_add_language_form_field',
		static function () {
			echo language_input(); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
		}
	);
	add_action(
		'init',
		static function () {
			foreach ( array( 'wpml_language_selector_widget', 'wpml_language_selector_footer', 'wpml_language_switcher' ) as $tag ) {
				shortcode_exists( $tag ) || add_shortcode(
					$tag,
					static function () {
						return switcher();
					}
				);
			}
			shortcode_exists( 'wpml_language_form_field' ) || add_shortcode( 'wpml_language_form_field', __NAMESPACE__ . '\\language_input' );
			shortcode_exists( 'wpml-string' ) || add_shortcode(
				'wpml-string',
				static function ( $attributes, $text = '' ) {
					return asked_text( do_shortcode( (string) $text ) );
				}
			);
		},
		99
	);
	// phpcs:enable
}

/**
 * Hidden field that keeps the language in a form of search.
 *
 * @return string
 */
function language_input() {
	return uses_folders() ? '' : '<input type="hidden" name="lang" value="' . esc_attr( asked_language() ) . '">';
}

if ( is_active() ) {
	answer_others();
	add_action(
		'plugins_loaded',
		static function () {
			if ( ! can_take_names() ) {
				return;
			}
			require_once __DIR__ . '/compat-functions.php';
			// Read by themes to know the language. Those that only want to know which plugin is there look at others.
			foreach ( array(
				'ICL_LANGUAGE_CODE'    => asked_language(),
				'ICL_LANGUAGE_NAME'    => language_name( asked_language() ),
				'ICL_LANGUAGE_NAME_EN' => language( asked_language() )['english'],
			) as $name => $value ) {
				defined( $name ) || define( $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			}
		},
		20
	);
}

/**
 * Names this plugin answers for in place of another one: a theme that calls them does not stop.
 *
 * @return string[]
 */
function compat_names() {
	$code = (string) file_get_contents( __DIR__ . '/compat-functions.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Our file. It is not loaded while the other plugin is there.
	preg_match_all( '~^\s*function\s+(\w+)~m', $code, $match );
	return array_merge( $match[1], array( 'ICL_LANGUAGE_CODE', 'ICL_LANGUAGE_NAME', 'ICL_LANGUAGE_NAME_EN' ) );
}

<?php
/**
 * Words of the theme and of plugins that go through the translation system of WordPress, such as __( 'Read more', 'shop' ),
 * and texts that a theme or a plugin tells us by name.
 *
 * Translations are given through the filters gettext_{domain}, only for the domains that have some: a visit to the main
 * language, and the words of every other domain, cost nothing. We don't write language files: a file in the uploads folder
 * would run as code or be read again at every visit, would need a copy on each server, and a folder that can't be written
 * would lose the work. What a person changed is a few hundred texts: one query loads them, the first time a word of one
 * of those domains is needed, and an object cache keeps them.
 *
 * In the table, a row without a language is the text itself: domain, context, plural, where it is. A row with a language
 * is its translation. "original" there is the text at the time of the translation.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Option, read at every visit: domains with a translation, by language.
 */
const STRING_DOMAINS = 'openplug_translations_strings';

/**
 * What is between the forms of a plural, where they are kept.
 */
const BETWEEN_FORMS = "\x1F";

/**
 * What we know of a text of the code: it is in a script, it is only in the dashboard, or the reading that goes on has
 * not met it again yet.
 */
const IN_SCRIPT    = 1;
const IN_DASHBOARD = 2;
const NOT_MET      = 4;
const ON_SITE      = 8; // Met on a page of the site: visitors read it, whatever the code seems to say.

/**
 * Whether the columns of this file are there: right after an update they are made at the first visit to the dashboard.
 *
 * @return bool
 */
function has_strings() {
	return (int) get_option( 'openplug_translations_db' ) >= 4;
}

/**
 * Name of a text of the code in the table.
 *
 * @param string $domain  Domain.
 * @param string $text    Text, as the code has it.
 * @param string $context Context.
 * @return string
 */
function string_print( $domain, $text, $context = '' ) {
	return substr( md5( $domain . "\4" . $context . "\4" . $text ), 0, 16 );
}

/**
 * Name of a text told by a theme or a plugin.
 *
 * @param string $domain Who tells it.
 * @param string $name   Its name there.
 * @return string
 */
function told_print( $domain, $name ) {
	return substr( md5( 'told' . "\4" . $domain . "\4" . $name ), 0, 16 );
}

/**
 * Domains that have a translation in a language. Those of texts told by name start with a star.
 *
 * @param string $code Code.
 * @return string[]
 */
function string_domains( $code ) {
	$all = get_option( STRING_DOMAINS, array() );
	return is_array( $all ) && isset( $all[ $code ] ) ? array_map( 'strval', (array) $all[ $code ] ) : array();
}

/**
 * Takes note of which domains have a translation, after some were saved.
 *
 * @param string $code Code.
 */
function refresh_string_domains( $code ) {
	global $wpdb;
	$table = texts_table();
	// phpcs:ignore WordPress.DB -- Our table, when texts are saved.
	$found = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT CONCAT( IF( c.place = 'own', '*', '' ), c.domain ) FROM $table t JOIN $table c ON c.language = '' AND c.place = t.place AND c.print = t.print WHERE t.language = %s AND t.place IN ('code', 'own') AND t.translation <> ''", $code ) );
	$all   = get_option( STRING_DOMAINS, array() );
	$all   = is_array( $all ) ? $all : array();
	if ( $found ) {
		$all[ $code ] = $found;
	} else {
		unset( $all[ $code ] );
	}
	update_option( STRING_DOMAINS, $all, true );
	wp_cache_delete( 'strings-' . $code, 'openplug_translations' );
}

/**
 * Translations of one language, loaded once.
 *
 * @param string $code Code.
 * @return array code: domain => key => text; own: domain => name => text; script: domain => keys that scripts use.
 */
function strings_in( $code ) {
	global $wpdb;
	$all = wp_cache_get( 'strings-' . $code, 'openplug_translations' );
	if ( is_array( $all ) ) {
		return $all;
	}
	$table = texts_table();
	$all   = array(
		'code'   => array(),
		'own'    => array(),
		'script' => array(),
	);
	// phpcs:ignore WordPress.DB -- Our table, kept in the cache.
	$rows = has_strings() ? $wpdb->get_results( $wpdb->prepare( "SELECT c.place, c.domain, c.context, c.original, c.traits, t.translation FROM $table t JOIN $table c ON c.language = '' AND c.place = t.place AND c.print = t.print WHERE t.language = %s AND t.place IN ('code', 'own') AND t.translation <> ''", $code ) ) : array();
	foreach ( (array) $rows as $row ) {
		$context = (string) $row->context;
		if ( 'own' === $row->place ) {
			$all['own'][ $row->domain ][ $context ] = $row->translation;
			continue;
		}
		$key = '' === $context ? $row->original : $context . "\4" . $row->original;

		$all['code'][ $row->domain ][ $key ] = $row->translation;
		if ( (int) $row->traits & IN_SCRIPT ) {
			$all['script'][ $row->domain ][] = $key;
		}
	}
	wp_cache_set( 'strings-' . $code, $all, 'openplug_translations' );
	return $all;
}

/**
 * Language of the words right now: the one of the visit, or the one WordPress switched to, as it does for an e-mail.
 *
 * @param string|null $set New one.
 * @return string Code, or empty.
 */
function words_language( $set = null ) {
	static $code = '';
	if ( null !== $set ) {
		$code = $set;
	}
	return $code;
}

/**
 * Starts giving the translations of a language.
 *
 * @param string $code Code, or empty to stop.
 */
function start_strings( $code ) {
	static $hooked = array();
	words_language( $code );
	foreach ( '' === $code ? array() : string_domains( $code ) as $domain ) {
		if ( '*' === $domain[0] || isset( $hooked[ $domain ] ) ) {
			continue;
		}
		$hooked[ $domain ] = true;
		add_filter( 'gettext_' . $domain, __NAMESPACE__ . '\\own_gettext', 10, 3 );
		add_filter( 'gettext_with_context_' . $domain, __NAMESPACE__ . '\\own_gettext_with_context', 10, 4 );
		add_filter( 'ngettext_' . $domain, __NAMESPACE__ . '\\own_ngettext', 10, 5 );
		add_filter( 'ngettext_with_context_' . $domain, __NAMESPACE__ . '\\own_ngettext_with_context', 10, 6 );
	}
}

/**
 * Our translation of a text of the code.
 *
 * @param string $domain Domain.
 * @param string $key    Text, with its context in front if it has one.
 * @return string|null As it is kept.
 */
function own_string( $domain, $key ) {
	static $kept = array();
	$code = words_language();
	if ( '' === $code ) {
		return null;
	}
	if ( ! isset( $kept[ $code ] ) ) {
		$kept[ $code ] = strings_in( $code )['code'];
	}
	return isset( $kept[ $code ][ $domain ][ $key ] ) ? $kept[ $code ][ $domain ][ $key ] : null;
}

/**
 * Filter: a text.
 *
 * @param string $new    Translation of the language files.
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return string
 */
function own_gettext( $new, $text, $domain ) {
	$own = own_string( $domain, $text );
	return null === $own ? $new : explode( BETWEEN_FORMS, $own )[0];
}

/**
 * Filter: a text with a context.
 *
 * @param string $new     Translation of the language files.
 * @param string $text    Text.
 * @param string $context Context.
 * @param string $domain  Domain.
 * @return string
 */
function own_gettext_with_context( $new, $text, $context, $domain ) {
	return own_gettext( $new, $context . "\4" . $text, $domain );
}

/**
 * Filter: a text that changes with a number.
 *
 * @param string $new    Translation of the language files.
 * @param string $single For one.
 * @param string $plural For many.
 * @param int    $number Number.
 * @param string $domain Domain.
 * @return string
 */
function own_ngettext( $new, $single, $plural, $number, $domain ) {
	$own = own_string( $domain, $single );
	if ( null === $own ) {
		return $new;
	}
	$forms = explode( BETWEEN_FORMS, $own );
	$form  = plural_form( language( words_language() )['locale'], $number );
	return isset( $forms[ $form ] ) && '' !== $forms[ $form ] ? $forms[ $form ] : $new;
}

/**
 * Filter: a text that changes with a number, with a context.
 *
 * @param string $new     Translation of the language files.
 * @param string $single  For one.
 * @param string $plural  For many.
 * @param int    $number  Number.
 * @param string $context Context.
 * @param string $domain  Domain.
 * @return string
 */
function own_ngettext_with_context( $new, $single, $plural, $number, $context, $domain ) {
	return own_ngettext( $new, $context . "\4" . $single, $plural, $number, $domain );
}

/**
 * How a language counts, as language files write it.
 *
 * @param string $locale Locale.
 * @return array{0:int,1:string} How many forms, and which one goes with a number n.
 */
function plural_rule( $locale ) {
	$short  = strtok( (string) $locale, '_' );
	$slavic = array( 3, '(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2)' );
	$rules  = array(
		'pt_BR' => array( 2, 'n > 1' ),
		'pl'    => array( 3, '(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<10 || n%100>=20) ? 1 : 2)' ),
		'cs'    => array( 3, '(n==1 ? 0 : n>=2 && n<=4 ? 1 : 2)' ),
		'lt'    => array( 3, '(n%10==1 && n%100!=11 ? 0 : n%10>=2 && (n%100<10 || n%100>=20) ? 1 : 2)' ),
		'lv'    => array( 3, '(n%10==1 && n%100!=11 ? 0 : n != 0 ? 1 : 2)' ),
		'ro'    => array( 3, '(n==1 ? 0 : n==0 || (n%100>0 && n%100<20) ? 1 : 2)' ),
		'sl'    => array( 4, '(n%100==1 ? 0 : n%100==2 ? 1 : n%100==3 || n%100==4 ? 2 : 3)' ),
		'ga'    => array( 5, '(n==1 ? 0 : n==2 ? 1 : n<7 ? 2 : n<11 ? 3 : 4)' ),
		'gd'    => array( 4, '(n==1 || n==11 ? 0 : n==2 || n==12 ? 1 : n>2 && n<20 ? 2 : 3)' ),
		'cy'    => array( 4, '(n==1 ? 0 : n==2 ? 1 : n!=8 && n!=11 ? 2 : 3)' ),
		'ar'    => array( 6, '(n==0 ? 0 : n==1 ? 1 : n==2 ? 2 : n%100>=3 && n%100<=10 ? 3 : n%100>=11 ? 4 : 5)' ),
		'is'    => array( 2, '(n%10!=1 || n%100==11)' ),
		'mk'    => array( 2, '(n%10!=1 || n%100==11)' ),
	);
	$same   = array(
		'sk'  => 'cs',
		'ary' => 'ar',
	);
	if ( isset( $rules[ $locale ] ) ) {
		return $rules[ $locale ];
	}
	if ( in_array( $short, array( 'ru', 'uk', 'bel', 'sr', 'hr', 'bs' ), true ) ) {
		return $slavic;
	}
	if ( in_array( $short, array( 'id', 'ja', 'km', 'ko', 'lo', 'ms', 'my', 'th', 'vi', 'zh' ), true ) ) {
		return array( 1, '0' );
	}
	if ( in_array( $short, array( 'am', 'fa', 'fr', 'oci', 'tl', 'tr' ), true ) ) {
		return array( 2, 'n > 1' );
	}
	$short = isset( $same[ $short ] ) ? $same[ $short ] : $short;
	return isset( $rules[ $short ] ) ? $rules[ $short ] : array( 2, 'n != 1' );
}

/**
 * Which form of a plural goes with a number.
 *
 * @param string $locale Locale.
 * @param int    $number Number.
 * @return int From 0.
 */
function plural_form( $locale, $number ) {
	static $kept = array();
	if ( ! isset( $kept[ $locale ] ) ) {
		class_exists( 'Plural_Forms', false ) || require_once ABSPATH . WPINC . '/pomo/plural-forms.php';
		$kept[ $locale ] = new \Plural_Forms( plural_rule( $locale )[1] );
	}
	return (int) $kept[ $locale ]->get( abs( (int) $number ) );
}

/**
 * Numbers that go with each form, to explain it: "1, 21, 31…".
 *
 * @param string $locale Locale.
 * @return string[]
 */
function plural_examples( $locale ) {
	$found = array_fill( 0, plural_rule( $locale )[0], array() );
	for ( $number = 0; $number < 130; $number++ ) {
		$found[ plural_form( $locale, $number ) ][] = $number;
	}
	return array_map(
		static function ( $numbers ) {
			return implode( ', ', array_slice( $numbers, 0, 4 ) ) . ( count( $numbers ) > 4 ? '…' : '' );
		},
		$found
	);
}

/**
 * Words of scripts, given to them together with those of their language file.
 *
 * @param string|false|null $json   What somebody else has already answered.
 * @param string|false      $file   Language file.
 * @param string            $handle Script.
 * @param string            $domain Domain.
 * @return string|false|null
 */
function own_script_texts( $json, $file, $handle, $domain ) {
	$code = words_language();
	if ( null !== $json || '' === $code || ! in_array( $domain, string_domains( $code ), true ) || ( $file && ! is_readable( $file ) ) ) {
		return $json; // Not the right file yet: WordPress tries more than one, and at last none.
	}
	$all = strings_in( $code );
	if ( empty( $all['script'][ $domain ] ) ) {
		return $json;
	}
	$data = $file ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions -- A file of the site.
	$data = is_array( $data ) ? $data : array();
	$name = isset( $data['locale_data'][ $domain ] ) ? $domain : 'messages';
	$rule = plural_rule( language( $code )['locale'] );
	$list = isset( $data['locale_data'][ $name ] ) && is_array( $data['locale_data'][ $name ] ) ? $data['locale_data'][ $name ] : array(
		'' => array(
			'domain'       => $domain,
			'lang'         => language( $code )['locale'],
			'plural-forms' => 'nplurals=' . $rule[0] . '; plural=' . $rule[1] . ';',
		),
	);
	foreach ( $all['script'][ $domain ] as $key ) {
		$list[ $key ] = explode( BETWEEN_FORMS, $all['code'][ $domain ][ $key ] );
	}
	$data['domain']               = $name;
	$data['locale_data'][ $name ] = $list;
	return wp_json_encode( $data );
}

/**
 * Takes note of a text that visitors read and that no page has, such as an option of a theme, so that it can be
 * translated in "Texts of the site".
 *
 * Call it where the text is shown or saved. It writes only while somebody works on the site, never on visits.
 *
 *     OpenPlug\Translations\register_text( 'my-theme', 'footer-phone', get_theme_mod( 'phone_text' ) );
 *
 * @param string $domain Who has the text: the name of the theme or of the plugin.
 * @param string $name   Its name there. If the text changes, its translation asks to be read again.
 * @param string $value  Text, in the main language.
 */
function register_text( $domain, $name, $value ) {
	if ( ! is_scalar( $value ) || ! is_active() || ! ( ( is_admin() && ! wp_doing_ajax() ) || previewed() || picking() || ( defined( 'WP_CLI' ) && WP_CLI ) ) ) {
		return;
	}
	$value = (string) wp_check_invalid_utf8( (string) $value );
	if ( preg_match( '~\pL~u', $value ) ) {
		told_texts( mb_substr( (string) $domain, 0, 100 ), (string) $name, $value );
	}
}

/**
 * Translation of a text told with register_text().
 *
 * @param string $value  Text, in the main language.
 * @param string $domain Who has it.
 * @param string $name   Its name there.
 * @param string $code   Language, or empty for the one of the visit.
 * @return string The text itself, when it has no translation.
 */
function translate_text( $value, $domain, $name, $code = '' ) {
	$code   = '' === $code ? words_language() : (string) $code;
	$domain = mb_substr( (string) $domain, 0, 100 );
	if ( '' === $code || ! is_scalar( $value ) || ! in_array( '*' . $domain, string_domains( $code ), true ) ) {
		return $value;
	}
	$all = strings_in( $code )['own'];
	return isset( $all[ $domain ][ $name ] ) ? $all[ $domain ][ $name ] : $value;
}

/**
 * Texts told on this visit, written all together when it ends.
 *
 * @param string|null $domain Who has it. Null: gives them.
 * @param string      $name   Name.
 * @param string      $value  Text.
 * @return array[] By name in the table: domain, name, value.
 */
function told_texts( $domain = null, $name = '', $value = '' ) {
	static $told = array();
	if ( null !== $domain ) {
		$told || add_action( 'shutdown', __NAMESPACE__ . '\\keep_told', 20 );
		$told[ told_print( $domain, $name ) ] = array( $domain, $name, $value );
	}
	return $told;
}

/**
 * Writes the texts that were told, when they are new or have changed.
 */
function keep_told() {
	global $wpdb;
	if ( ! has_strings() ) {
		return;
	}
	$table = texts_table();
	foreach ( array_chunk( told_texts(), 500, true ) as $told ) {
		// phpcs:disable WordPress.DB -- Our table, while somebody works on the site. Each value is prepared.
		$known = $wpdb->get_results( $wpdb->prepare( "SELECT print, original, seen FROM $table WHERE language = '' AND place = 'own' AND print IN (" . implode( ',', array_fill( 0, count( $told ), '%s' ) ) . ')', array_map( 'strval', array_keys( $told ) ) ), OBJECT_K );
		$rows  = array();
		foreach ( $told as $print => $text ) {
			if ( ! isset( $known[ $print ] ) || $known[ $print ]->original !== $text[2] || null === $known[ $print ]->seen ) {
				$rows[] = $wpdb->prepare( "('', 'own', %s, %s, '', %s, %s, %s)", (string) $print, $text[2], gmdate( 'Y-m-d' ), $text[0], $text[1] );
			}
		}
		if ( $rows ) {
			$wpdb->query( "INSERT INTO $table (language, place, print, original, translation, seen, domain, context) VALUES " . implode( ', ', $rows ) . ' ON DUPLICATE KEY UPDATE original = VALUES(original), seen = VALUES(seen)' );
		}
		// phpcs:enable
	}
}

/**
 * Writes down texts of the code. Those already there stay, with their translations.
 *
 * @param array[] $found Each with domain, text, context, plural, source (theme or plugin, and file) and traits.
 */
function keep_strings( array $found ) {
	global $wpdb;
	$table = texts_table();
	$today = gmdate( 'Y-m-d' );
	foreach ( array_chunk( $found, 200 ) as $some ) {
		$rows = array();
		foreach ( $some as $one ) {
			$rows[] = $wpdb->prepare( "('', 'code', %s, %s, '', %s, %s, %s, %s, %s, %d)", string_print( $one['domain'], $one['text'], $one['context'] ), $one['text'], $today, mb_substr( $one['domain'], 0, 100 ), $one['context'], $one['plural'], mb_substr( $one['source'], 0, 190 ), $one['traits'] );
		}
		// A text is of the dashboard only when every place where it is, is there.
		$traits = sprintf( 'IF( traits & %1$d, VALUES(traits) | ( traits & %4$d ), ( ( traits | VALUES(traits) ) & %2$d ) | ( traits & VALUES(traits) & %3$d ) )', NOT_MET, IN_SCRIPT | ON_SITE, IN_DASHBOARD, ON_SITE );
		// phpcs:ignore WordPress.DB -- Our table. Each row is prepared above.
		$wpdb->query( "INSERT INTO $table (language, place, print, original, translation, seen, domain, context, plural, source, traits) VALUES " . implode( ', ', $rows ) . " ON DUPLICATE KEY UPDATE seen = VALUES(seen), plural = IF( VALUES(plural) = '', plural, VALUES(plural) ), source = IF( VALUES(source) = '' OR ( source <> '' AND NOT traits & " . NOT_MET . " ), source, VALUES(source) ), traits = $traits" );
	}
}

/**
 * Whether a translation could break the page where it goes: the code puts a name or a number in place of signs such as
 * %s, and stops with an error when there is one it does not expect.
 *
 * @param string $original    Text of the code. With a plural, the one with more signs.
 * @param string $translation Translation.
 * @param bool   $fewer       Whether some can be missing: "One comment" in place of "%s comment".
 * @return string What is wrong, or empty.
 */
function wrong_signs( $original, $translation, $fewer = false ) {
	$read = static function ( $text ) {
		$found = array();
		$next  = 1;
		preg_match_all( '~%(?:(\d+)\$)?(?:[-+0]|\'.)*\d*(?:\.\d+)?([bcdeEfFgGosuxX%])~', $text, $all, PREG_SET_ORDER );
		foreach ( $all as $one ) {
			if ( '%' !== $one[2] ) {
				$found[ '' === $one[1] ? $next++ : (int) $one[1] ] = in_array( $one[2], array( 'd', 'u' ), true ) ? 'd' : $one[2];
			}
		}
		ksort( $found );
		return $found;
	};
	$want = $read( $original );
	if ( ! $want && false === strpos( $original, '%%' ) ) {
		return ''; // Nothing is put in it: a % is only a %.
	}
	$have  = $read( $translation );
	$loose = preg_match( '~%~', preg_replace( '~%(?:\d+\$)?(?:[-+0]|\'.)*\d*(?:\.\d+)?[bcdeEfFgGosuxX%]~', '', $translation ) );
	if ( $loose ) {
		return __( 'Here a % must be written twice, %%, or it breaks the page.', 'openplug-translations' );
	}
	if ( array_diff_assoc( $have, $want ) || ( ! $fewer && array_diff_key( $want, $have ) ) ) {
		preg_match_all( '~%(?:\d+\$)?(?:[-+0]|\'.)*\d*(?:\.\d+)?[bcdeEfFgGosuxX]~', $original, $signs );
		/* translators: %s: signs such as %1$s, %2$d. */
		return sprintf( __( 'Keep these signs as they are, a name or a number takes their place: %s. To change their order, number them: %%1$s, %%2$s.', 'openplug-translations' ), implode( ' ', $signs[0] ) );
	}
	return '';
}

/**
 * Saves the translation of a text of the code, or of one told by name. An empty one takes it away.
 *
 * @param object   $row   The text, as it is in the table.
 * @param string[] $forms Translation: one, or one for each form of the plural.
 * @param string   $code  Language.
 * @param string   $by    Who wrote it: empty for a person, service or ai.
 * @return true|\WP_Error
 */
function save_string( $row, array $forms, $code, $by = '' ) {
	load_work();
	global $wpdb;
	$forms = array_map(
		static function ( $text ) {
			$text = str_replace( BETWEEN_FORMS, '', wp_check_invalid_utf8( str_replace( "\r\n", "\n", (string) $text ) ) );
			return current_user_can( 'unfiltered_html' ) ? $text : wp_kses_post( $text );
		},
		array_values( $forms )
	);
	$empty = '' === trim( implode( '', $forms ) );
	if ( ! $empty && 'code' === $row->place ) {
		$plural = '' !== (string) $row->plural;
		foreach ( $forms as $text ) {
			$wrong = '' === trim( $text ) ? '' : wrong_signs( $plural && substr_count( $row->plural, '%' ) > substr_count( $row->original, '%' ) ? $row->plural : $row->original, $text, $plural );
			if ( '' !== $wrong ) {
				return new \WP_Error( 'openplug_signs', $wrong . ' ' . __( 'This text was not saved.', 'openplug-translations' ) );
			}
		}
	}
	$key = array(
		'language' => $code,
		'place'    => $row->place,
		'print'    => $row->print,
	);
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Our table. The cache is emptied by refresh_string_domains().
	$done = $empty ? $wpdb->delete( texts_table(), $key ) : $wpdb->replace(
		texts_table(),
		$key + array(
			'original'    => $row->original,
			'translation' => implode( BETWEEN_FORMS, $forms ),
			'made_by'     => $by,
		)
	);
	// phpcs:enable
	return false === $done ? save_failed() : true;
}

if ( is_active() ) {
	is_translated_visit() && start_strings( visit_language() );
	add_action(
		'change_locale', // WordPress speaks another language for a moment: an e-mail to a customer, for example.
		static function ( $locale ) {
			$codes = wp_list_pluck( other_languages(), 'locale' );
			start_strings( (string) array_search( $locale, $codes, true ) );
		}
	);
	add_filter( 'pre_load_script_translations', __NAMESPACE__ . '\\own_script_texts', 20, 4 );
}

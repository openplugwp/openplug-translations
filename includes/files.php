<?php
/**
 * Language files of WordPress: dates, "Search", "Leave a comment". They come from WordPress.org, and only after
 * somebody said yes.
 *
 * And the files of the theme and of plugins: their words are read in the code, when somebody asks, a few files at a time.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Whether the files of a language are on the site.
 *
 * @param string $code Code.
 * @return bool
 */
function has_files( $code ) {
	$language = language( $code );
	return $language && ( 'en_US' === $language['locale'] || in_array( $language['locale'], get_available_languages(), true ) );
}

/**
 * Downloads the files of a language from WordPress.org: those of WordPress, then those of the theme and the plugins
 * that have them. As in Settings, General, WordPress sends the language, its version and the address of the site.
 *
 * @param string $code Code.
 * @return true|\WP_Error
 */
function download_files( $code ) {
	$language = language( $code );
	if ( ! $language ) {
		return new \WP_Error( 'openplug_files', __( 'This language is not on the site.', 'openplug-translations' ) );
	}
	if ( has_files( $code ) ) {
		return true;
	}
	require_once ABSPATH . 'wp-admin/includes/translation-install.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( ! wp_can_install_language_pack() ) {
		return new \WP_Error(
			'openplug_files',
			/* translators: %s: name of a language. */
			sprintf( __( 'WordPress can’t write files on this site, so the files for %s were not downloaded. The language works all the same: only dates and a few words of WordPress and of the theme stay as they are. Whoever runs your server can add them.', 'openplug-translations' ), $language['name'] )
		);
	}
	if ( wp_download_language_pack( $language['locale'] ) !== $language['locale'] ) {
		return new \WP_Error(
			'openplug_files',
			/* translators: %s: name of a language. */
			sprintf( __( 'The files for %s did not arrive from WordPress.org. The language works all the same: only dates and a few words of WordPress and of the theme stay as they are. Try again later.', 'openplug-translations' ), $language['name'] )
		);
	}
	// WordPress looks for the files of theme and plugins by itself twice a day: this makes it look at the next occasion.
	delete_site_transient( 'update_plugins' );
	delete_site_transient( 'update_themes' );
	return true;
}

/**
 * Option with the reading of the code: what is being read, how far it is, and what was read before.
 */
const READING = 'openplug_translations_reading';

/**
 * Functions that translate, with the places of: text, plural, context, domain. A context or a plural that is not there is -1.
 *
 * @return array[]
 */
function code_functions() {
	$plain = array( 0, -1, -1, 1 );
	$about = array( 0, -1, 1, 2 );

	/**
	 * Filters the functions whose texts are found in the code, for a theme with some of its own.
	 *
	 * @param array[] $functions Name => places of the text, the plural, the context and the domain among its arguments. -1: it has none.
	 */
	return (array) apply_filters(
		'openplug_translations_functions',
		array(
			'__'         => $plain,
			'_e'         => $plain,
			'esc_html__' => $plain,
			'esc_attr__' => $plain,
			'esc_html_e' => $plain,
			'esc_attr_e' => $plain,
			'_x'         => $about,
			'_ex'        => $about,
			'esc_html_x' => $about,
			'esc_attr_x' => $about,
			'_n'         => array( 0, 1, -1, 3 ),
			'_nx'        => array( 0, 1, 3, 4 ),
			'_n_noop'    => array( 0, 1, -1, 2 ),
			'_nx_noop'   => array( 0, 1, 2, 3 ),
		)
	);
}

/**
 * Where words can be looked for: the theme, the theme it comes from, and the active plugins.
 *
 * @return array[] Name (theme/shop, plugin/shop) => title, folder, domain, version, languages (folder of its language files).
 */
function code_sources() {
	$all   = array();
	$theme = wp_get_theme();
	foreach ( array_filter( array( $theme, $theme->parent() ) ) as $one ) {
		$all[ 'theme/' . $one->get_stylesheet() ] = array(
			'title'     => $one->get( 'Name' ),
			'folder'    => $one->get_stylesheet_directory(),
			'domain'    => (string) $one->get( 'TextDomain' ),
			'version'   => (string) $one->get( 'Version' ),
			'languages' => $one->get_stylesheet_directory() . '/' . trim( $one->get( 'DomainPath' ) ? $one->get( 'DomainPath' ) : 'languages', '/' ),
		);
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	foreach ( get_plugins() as $file => $about ) {
		if ( ! is_plugin_active( $file ) || plugin_basename( dirname( __DIR__ ) . '/openplug-translations.php' ) === $file ) {
			continue;
		}
		$folder = dirname( $file );
		$alone  = '.' === $folder;

		$all[ 'plugin/' . ( $alone ? basename( $file ) : $folder ) ] = array(
			'title'     => $about['Name'],
			'folder'    => WP_PLUGIN_DIR . '/' . ( $alone ? $file : $folder ),
			'domain'    => (string) $about['TextDomain'],
			'version'   => (string) $about['Version'],
			'languages' => WP_PLUGIN_DIR . '/' . ( $alone ? '' : $folder . '/' ) . trim( $about['DomainPath'] ? $about['DomainPath'] : 'languages', '/' ),
		);
	}
	return $all;
}

/**
 * Files of a theme or a plugin that can have words, always in the same order.
 *
 * @param string $folder Folder, or the only file of a plugin.
 * @return string[] Paths, inside the folder.
 */
function code_files( $folder ) {
	if ( is_file( $folder ) ) {
		return array( '' );
	}
	$found = array();
	$look  = static function ( $below, $deep ) use ( &$look, &$found, $folder ) {
		$list = @scandir( $folder . $below ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- A folder that can't be read has nothing for us.
		foreach ( $list ? $list : array() as $name ) {
			$path = $below . '/' . $name;
			if ( '.' === $name[0] || is_link( $folder . $path ) ) {
				continue;
			}
			if ( is_dir( $folder . $path ) ) {
				if ( $deep < 12 && ! preg_match( '~^(?:node_modules|vendor|vendors|tests?|languages|cache)$~i', $name ) ) {
					$look( $path, $deep + 1 );
				}
			} elseif ( preg_match( '~\.(?:php|twig|jsx?|mjs|tsx?|vue)$~i', $name ) && ! preg_match( '~\.(?:asset\.php|map|d\.ts|config\.\w+)$~i', $name ) ) {
				$size = (int) @filesize( $folder . $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- The same.
				if ( $size > 0 && $size < 3 * MB_IN_BYTES ) {
					$found[] = ltrim( $path, '/' );
				}
			}
		}
	};
	$look( '', 0 );
	return $found;
}

/**
 * Texts to translate in a piece of code.
 *
 * @param string $code   PHP, Twig or JavaScript.
 * @param string $domain Domain, for a function whose domain is not written there, such as a constant.
 * @param bool   $script Whether it is JavaScript: there only the functions of WordPress with a written domain count, because short names are used for anything.
 * @return array[] Each with domain, text, context, plural and at (its place).
 */
function texts_of_code( $code, $domain, $script = false ) {
	static $functions = null;
	static $names     = '';
	if ( null === $functions ) {
		$functions = code_functions();
		$list      = array_map(
			static function ( $name ) {
				return preg_quote( (string) $name, '~' );
			},
			array_keys( $functions )
		);
		usort(
			$list,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$names = implode( '|', $list );
	}
	$found = array();
	if ( ! preg_match_all( $script ? '~(?<![\w$])(__|_x|_nx?)\)?\s*\(~' : '~(?<![\w$>:])(' . $names . ')\s*\(~', $code, $calls, PREG_OFFSET_CAPTURE ) ) {
		return $found;
	}
	foreach ( $calls[1] as $number => $call ) {
		$places = $functions[ $call[0] ];
		$sent   = call_arguments( $code, $calls[0][ $number ][1] + strlen( $calls[0][ $number ][0] ), max( $places ) + 1, $script );
		$text   = isset( $sent[ $places[0] ] ) ? $sent[ $places[0] ] : null;
		$given  = array_key_exists( $places[3], $sent );
		if ( ! is_string( $text ) || ! preg_match( '~\pL~u', $text ) || ( $script && ( ! $given || ! is_string( $sent[ $places[3] ] ) ) ) ) {
			continue;
		}
		$context = $places[2] >= 0 && isset( $sent[ $places[2] ] ) ? $sent[ $places[2] ] : '';
		$found[] = array(
			'at'      => $call[1],
			'domain'  => ! $given ? 'default' : ( is_string( $sent[ $places[3] ] ) && '' !== $sent[ $places[3] ] ? $sent[ $places[3] ] : $domain ),
			'text'    => $text,
			'context' => (string) $context,
			'plural'  => $places[1] >= 0 && isset( $sent[ $places[1] ] ) ? (string) $sent[ $places[1] ] : '',
		);
	}
	return $found;
}

/**
 * Arguments of a function, as they are written in the code.
 *
 * @param string $code   Code.
 * @param int    $at     Where the first one starts.
 * @param int    $most   How many are needed.
 * @param bool   $script Whether it is JavaScript.
 * @return array Texts. Null for what is not a text written there.
 */
function call_arguments( $code, $at, $most, $script ) {
	$all  = array();
	$text = null;  // What the argument says so far.
	$only = true;  // Whether it is only text.
	$some = false; // Whether there is anything.
	$deep = 0;
	$end  = min( strlen( $code ), $at + 20000 );
	while ( $at < $end && count( $all ) < $most ) {
		$sign = $code[ $at ];
		if ( ctype_space( $sign ) ) {
			++$at;
			continue;
		}
		if ( '/' === $sign && preg_match( '~/\*.*?\*/|//[^\n]*~sA', $code, $note, 0, $at ) ) {
			$at += strlen( $note[0] );
			continue;
		}
		if ( 0 === $deep && ( ',' === $sign || ')' === $sign ) ) {
			if ( $some ) {
				$all[] = $only ? $text : null;
			}
			if ( ')' === $sign ) {
				return $all;
			}
			$text = null;
			$only = true;
			$some = false;
			++$at;
			continue;
		}
		$some = true;
		if ( ( '"' === $sign || "'" === $sign || '`' === $sign ) && preg_match( '~' . $sign . '((?:[^\\\\' . $sign . ']|\\\\.)*+)' . $sign . '~sA', $code, $match, 0, $at ) ) {
			$at += strlen( $match[0] );
			$piece = written_text( $match[1], $script ? '`' : $sign );
			if ( null === $piece ) {
				$only = false;
			} elseif ( 0 === $deep ) {
				$text .= $piece;
			}
			continue;
		}
		if ( false !== strpos( '([{', $sign ) ) {
			++$deep;
			$only = false;
		} elseif ( false !== strpos( ')]}', $sign ) ) {
			--$deep;
			if ( $deep < 0 ) {
				return $all; // Not what it looked like.
			}
		} elseif ( null === $text || ( '.' !== $sign && '+' !== $sign && '~' !== $sign ) ) {
			$only = false; // Two texts can be put together. Anything else is known only when the code runs.
		}
		++$at;
	}
	return $all;
}

/**
 * A text written between quotes, as the code reads it.
 *
 * @param string $text  What is between the quotes.
 * @param string $quote Which quotes. Those of JavaScript count all as `.
 * @return string|null Null when something is put in it while the code runs.
 */
function written_text( $text, $quote ) {
	if ( ( '"' === $quote && preg_match( '~(?<!\\\\)(?:\{\$|\$[a-zA-Z_{])~', $text ) ) || ( '`' === $quote && false !== strpos( $text, '${' ) ) ) {
		return null;
	}
	if ( false === strpos( $text, '\\' ) ) {
		return $text;
	}
	return (string) preg_replace_callback(
		'~\\\\(?:u\{([0-9a-fA-F]+)\}|u([0-9a-fA-F]{4})|x([0-9a-fA-F]{2})|(.))~s',
		static function ( $match ) use ( $quote ) {
			$number = $match[1] . ( isset( $match[2] ) ? $match[2] : '' );
			if ( '' === $number && isset( $match[3] ) ) {
				$number = $match[3];
			}
			if ( '' !== $number ) {
				$sign = "'" === $quote ? '&' : html_entity_decode( '&#x' . $number . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				return '&' === $sign[0] && '26' !== ltrim( $number, '0' ) ? $match[0] : $sign; // Half of an emoji, or quotes where these signs mean nothing.
			}
			if ( "'" !== $quote && false !== strpos( 'nrt', $match[4] ) ) {
				return strtr( $match[4], 'nrt', "\n\r\t" );
			}
			return false !== strpos( "'" === $quote ? "\\'" : "\\'\"`\$/", $match[4] ) ? $match[4] : $match[0];
		},
		$text
	);
}

/**
 * How the reading of the code is going.
 *
 * @return array queue (what is left, the first is being read), place (which file), found, total and part (files of the one being read), stage (files or languages); done: name => version, date and texts of what was read.
 */
function reading() {
	$now = get_option( READING );
	return ( is_array( $now ) ? $now : array() ) + array(
		'queue' => array(),
		'place' => 0,
		'total' => 0,
		'stage' => 'files',
		'found' => 0,
		'done'  => array(),
	);
}

/**
 * Starts reading the code of a theme or of some plugins. Nothing that was translated is lost.
 *
 * @param string[] $names Names, from code_sources().
 * @return int How many there are to read.
 */
function start_reading( array $names ) {
	$now          = reading();
	$now['queue'] = array_values( array_intersect( array_map( 'strval', array_keys( code_sources() ) ), $names ) );
	$now['place'] = 0;
	$now['total'] = 0;
	$now['stage'] = 'files';
	$now['found'] = 0;
	update_option( READING, $now, false );
	return count( $now['queue'] );
}

/**
 * Reads for a few seconds. The page that is open asks for the next step, and so does an AI: nothing runs by itself.
 *
 * @param int $seconds How long.
 * @return array As reading().
 */
function read_code( $seconds ) {
	global $wpdb;
	$until   = microtime( true ) + $seconds;
	$now     = reading();
	$sources = code_sources();
	$table   = texts_table();
	if ( ! has_strings() ) {
		return array( 'queue' => array() ) + $now;
	}
	while ( $now['queue'] && microtime( true ) < $until ) {
		$name = $now['queue'][0];
		if ( ! isset( $sources[ $name ] ) ) {
			array_shift( $now['queue'] ); // Turned off in the meantime.
			$now['place'] = 0;
			$now['stage'] = 'files';
			continue;
		}
		$source = $sources[ $name ];
		$like   = $wpdb->esc_like( $name . '/' ) . '%';
		// phpcs:disable WordPress.DB -- Our table, when somebody asks to read the code.
		if ( 'files' === $now['stage'] ) {
			$files        = code_files( $source['folder'] );
			$now['total'] = count( $files );
			if ( ! $now['place'] ) {
				update_option( INSIDE, dashboard_parts( $source['folder'], $files, microtime( true ) + 20 ), false );
				$wpdb->query( $wpdb->prepare( "UPDATE $table SET traits = traits | %d WHERE language = '' AND place = 'code' AND source LIKE %s", NOT_MET, $like ) );
			}
			while ( isset( $files[ $now['place'] ] ) && microtime( true ) < $until ) {
				$now['found'] += read_code_file( $source, $name, $files[ $now['place'] ] );
				++$now['place'];
			}
			if ( ! isset( $files[ $now['place'] ] ) ) {
				after_reading( $like );
				delete_option( INSIDE );
				$now['stage'] = 'languages';
			}
		} else {
			look_in_language_files( $like, $source );
			$now['done'][ $name ] = array(
				'version' => $source['version'],
				'date'    => time(),
				'texts'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE language = '' AND place = 'code' AND seen IS NOT NULL AND source LIKE %s", $like ) ),
			);
			array_shift( $now['queue'] );
			$now['place'] = 0;
			$now['total'] = 0;
			$now['stage'] = 'files';
		}
		// phpcs:enable
		update_option( READING, $now, false );
	}
	return $now;
}

/**
 * Reads one file.
 *
 * @param array  $source One of code_sources().
 * @param string $name   Its name.
 * @param string $file   Path inside its folder, or empty for a plugin of one file.
 * @return int How many texts it has.
 */
function read_code_file( array $source, $name, $file ) {
	$code = @file_get_contents( $source['folder'] . ( '' === $file ? '' : '/' . $file ) ); // phpcs:ignore WordPress -- A file of the site. If it can't be read, it has nothing for us.
	if ( ! is_string( $code ) || '' === $code || ! preg_match( '//u', $code ) ) {
		return 0;
	}
	$script = (bool) preg_match( '~\.(?:jsx?|mjs|tsx?|vue)$~i', $file );
	$inside = is_dashboard_file( $file ) || ( $script && is_dashboard_script( $code ) );
	$parts  = $script ? array() : get_option( INSIDE );
	$parts  = isset( $parts[ $file ] ) ? $parts[ $file ] : array();
	$found  = array();
	foreach ( texts_of_code( $code, '' === $source['domain'] ? 'default' : $source['domain'], $script ) as $text ) {
		$desk    = $inside || is_inside( $parts, $text['at'] );
		$text   += array(
			'source' => $name . '/' . $file,
			'traits' => ( $script ? IN_SCRIPT : 0 ) | ( $desk ? IN_DASHBOARD : 0 ),
		);
		$print   = string_print( $text['domain'], $text['text'], $text['context'] );
		if ( ! $desk || ! isset( $found[ $print ] ) ) {
			$found[ $print ] = $text; // Of the dashboard only when it is there every time.
		}
	}
	$found && keep_strings( array_values( $found ) );
	return count( $found );
}

/**
 * Texts that are not in the code any more go away. A translated one stays in the table, in case it comes back; and if
 * there is now a text that looks like it in the same file, its translation goes there and asks to be read again.
 *
 * @param string $like Start of the name of the files, for LIKE.
 */
function after_reading( $like ) {
	global $wpdb;
	$table = texts_table();
	$codes = "'" . implode( "','", array_map( 'esc_sql', array_map( 'strval', array_keys( other_languages() ) ) ) ) . "'";
	// phpcs:disable WordPress.DB -- Our table, when somebody asks to read the code. The codes are escaped above.
	$lost = $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.print, c.original, c.context, c.plural, c.domain, c.source FROM $table c WHERE c.language = '' AND c.place = 'code' AND c.traits & %d AND c.seen IS NOT NULL AND c.source LIKE %s AND EXISTS ( SELECT 1 FROM $table t WHERE t.language IN ($codes) AND t.place = 'code' AND t.print = c.print ) LIMIT 500", NOT_MET, $like ) );
	foreach ( (array) $lost as $row ) {
		$near = $wpdb->get_results( $wpdb->prepare( "SELECT c.print, c.original, c.plural FROM $table c WHERE c.language = '' AND c.place = 'code' AND NOT c.traits & %d AND c.source = %s AND c.domain = %s AND c.context = %s AND NOT EXISTS ( SELECT 1 FROM $table t WHERE t.language IN ($codes) AND t.place = 'code' AND t.print = c.print ) LIMIT 300", NOT_MET, $row->source, $row->domain, (string) $row->context ) );
		$best = null;
		$much = 0.6;
		foreach ( (array) $near as $one ) {
			$like_it = ( '' === (string) $one->plural ) === ( '' === (string) $row->plural ) && '' === wrong_signs( $one->original, $row->original ) ? likeness( traits_of( $row->original ), traits_of( $one->original ) ) : 0;
			if ( $like_it > $much ) {
				$much = $like_it;
				$best = $one;
			}
		}
		if ( $best ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $table (language, place, print, original, translation, made_by) SELECT language, place, %s, original, translation, made_by FROM $table WHERE place = 'code' AND language IN ($codes) AND print = %s", $best->print, $row->print ) );
		}
	}
	$wpdb->query( $wpdb->prepare( "UPDATE $table c JOIN $table t ON t.language IN ($codes) AND t.place = 'code' AND t.print = c.print SET c.seen = NULL WHERE c.language = '' AND c.place = 'code' AND c.traits & %d AND c.source LIKE %s", NOT_MET, $like ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE language = '' AND place = 'code' AND traits & %d AND seen IS NOT NULL AND source LIKE %s", NOT_MET, $like ) );
	// phpcs:enable
	foreach ( $lost ? array_map( 'strval', array_keys( other_languages() ) ) : array() as $code ) {
		refresh_string_domains( $code );
		texts_changed( $code );
	}
}

/**
 * Takes note of the languages in which a text is already translated by a language file: nobody has to do it again.
 *
 * @param string $like   Start of the name of the files, for LIKE.
 * @param array  $source One of code_sources().
 */
function look_in_language_files( $like, array $source ) {
	global $wpdb;
	$table = texts_table();
	// phpcs:disable WordPress.DB -- Our table, when somebody asks to read the code. The lists are made of integers.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, domain, context, original FROM $table WHERE language = '' AND place = 'code' AND source LIKE %s", $like ) );
	$sets = array();
	foreach ( (array) $rows as $row ) {
		$codes = '';
		foreach ( other_languages() as $code => $language ) {
			$texts = language_file_texts( $row->domain, $language['locale'], $source['languages'] );
			$key   = '' === (string) $row->context ? $row->original : $row->context . "\4" . $row->original;
			if ( isset( $texts[ $key ] ) && '' !== $texts[ $key ] ) {
				$codes .= $code . ',';
			}
		}
		$sets[ '' === $codes ? '' : ',' . $codes ][] = (int) $row->id;
	}
	foreach ( $sets as $codes => $ids ) {
		foreach ( array_chunk( $ids, 1000 ) as $some ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $table SET filed = %s WHERE id IN (" . implode( ',', $some ) . ')', mb_substr( (string) $codes, 0, 250 ) ) );
		}
	}
	// phpcs:enable
}

/**
 * What the language files of a domain say, read without loading them.
 *
 * @param string $domain Domain.
 * @param string $locale Locale.
 * @param string $folder Where the theme or the plugin keeps its own, or empty.
 * @return string[] Text, with its context in front if it has one => translation. The first form, if there are more.
 */
function language_file_texts( $domain, $locale, $folder = '' ) {
	static $kept = array();
	$name = $domain . '|' . $locale . '|' . $folder;
	if ( isset( $kept[ $name ] ) ) {
		return $kept[ $name ];
	}
	$bases = 'default' === $domain ? array( WP_LANG_DIR . '/' . $locale ) : array( WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale, WP_LANG_DIR . '/themes/' . $domain . '-' . $locale );
	if ( '' !== $folder && 'default' !== $domain ) {
		$bases[] = $folder . '/' . $domain . '-' . $locale;
		$bases[] = $folder . '/' . $locale;
	}
	$texts = array();
	foreach ( $bases as $base ) {
		if ( is_readable( $base . '.mo' ) ) {
			class_exists( 'MO', false ) || require_once ABSPATH . WPINC . '/pomo/mo.php';
			$file = new \MO();
			if ( $file->import_from_file( $base . '.mo' ) ) {
				foreach ( $file->entries as $key => $entry ) {
					$texts += array( (string) $key => isset( $entry->translations[0] ) ? (string) $entry->translations[0] : '' );
				}
			}
		} elseif ( is_readable( $base . '.l10n.php' ) ) {
			$file = include $base . '.l10n.php';
			foreach ( is_array( $file ) && isset( $file['messages'] ) ? (array) $file['messages'] : array() as $key => $text ) {
				$text   = is_array( $text ) ? (string) reset( $text ) : (string) $text;
				$texts += array( (string) strtok( (string) $key, "\0" ) => explode( "\0", $text )[0] );
			}
		}
		foreach ( (array) glob( $base . '-*.json' ) as $path ) { // Those of scripts.
			$file = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- A file of the site.
			$list = is_array( $file ) && isset( $file['locale_data'] ) && is_array( $file['locale_data'] ) ? reset( $file['locale_data'] ) : array();
			foreach ( is_array( $list ) ? $list : array() as $key => $forms ) {
				if ( '' !== $key && is_array( $forms ) && isset( $forms[0] ) ) {
					$texts += array( (string) $key => (string) $forms[0] );
				}
			}
		}
	}
	$kept[ $name ] = $texts;
	return $texts;
}

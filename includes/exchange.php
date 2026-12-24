<?php
/**
 * Files for who translates outside the site: XLIFF, that every program of translators opens, and CSV for spreadsheets.
 *
 * Each sentence travels with its key, that begins with the fingerprint of the original. When the file comes back, the
 * sentences whose original is still the same are taken, as texts that somebody has to read. Only the others are refused.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * The biggest file we read, in bytes. For a ZIP, all that is inside it.
 */
const FILE_SIZE = 20971520;

/**
 * How many pages go in a file, and come back from one.
 */
const FILE_PAGES = 500;

/**
 * Columns of a CSV. In English in every language: they tell the file from any other when it comes back.
 */
const FILE_COLUMNS = array( 'Page', 'Language', 'Key', 'Title', 'What', 'Original', 'Translation', 'State', 'Note' );

/*
 * Writing.
 */

/**
 * The sentences of some pages in a language, as they go in a file. Pages on their own and those made with a page builder
 * are changed in their editor: they are left out.
 *
 * @param int[]  $ids  Posts.
 * @param string $code Language.
 * @param bool   $only Only the sentences still to translate or to look at.
 * @return array[] id, title, url, rows (as open_translation()).
 */
function pages_for_file( array $ids, $code, $only = false ) {
	$pages = array();
	$ids   = array_slice( array_unique( array_filter( array_map( 'absint', $ids ) ) ), 0, FILE_PAGES );
	_prime_post_caches( $ids );
	prime( $ids );
	foreach ( $ids as $id ) {
		$open = open_translation( $id, $code );
		if ( is_wp_error( $open ) || 'own' === $open['mode'] || isset( $pages[ $open['original']->ID ] ) || ! can_translate( $open['original'], $code ) ) {
			continue;
		}
		$rows = $only ? array_filter(
			$open['sentences'],
			static function ( $row ) {
				return 'done' !== $row['state'] || $row['auto'];
			}
		) : $open['sentences'];
		if ( $rows ) {
			$pages[ $open['original']->ID ] = array(
				'id'    => $open['original']->ID,
				'title' => post_name( $open['original'] ),
				'url'   => is_post_type_viewable( $open['original']->post_type ) ? (string) get_permalink( $open['original'] ) : '',
				'rows'  => array_values( $rows ),
			);
		}
	}
	return array_values( $pages );
}

/**
 * A language as the programs of translators write it: it-IT.
 *
 * @param string $code Code.
 * @return string
 */
function file_language( $code ) {
	$language = language( $code );
	preg_match( '~^([a-z]{2,3})(?:_([A-Z][a-z]{3}))?(?:_([A-Z]{2}|\d{3}))?~', $language ? $language['locale'] : '', $part );
	return $part ? implode( '-', array_filter( array_slice( $part, 1 ) ) ) : $code;
}

/**
 * A text inside XML.
 *
 * @param string $text Text.
 * @return string
 */
function xml_text( $text ) {
	return htmlspecialchars( (string) preg_replace( '~[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]~u', '', wp_check_invalid_utf8( (string) $text ) ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

/**
 * A sentence inside XML: its marks become elements, that the programs of translators keep whole.
 *
 * @param string  $text  Sentence, as in the editor.
 * @param array[] $marks Its marks.
 * @param bool    $two   Whether it is for XLIFF 2.0.
 * @return string
 */
function xml_sentence( $text, array $marks, $two ) {
	$kinds = $two ? array(
		'link'    => 'link',
		'picture' => 'image',
		'piece'   => 'other',
	) : array(
		'link'    => 'link',
		'bold'    => 'bold',
		'italic'  => 'italic',
		'picture' => 'image',
	);
	$open  = array();
	$out   = '';
	foreach ( preg_split( '~(</?\d{1,4}/?>)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
		if ( ! preg_match( '~^<(/?)(\d+)/?>$~', $part, $match ) || ! isset( $marks[ (int) $match[2] ] ) ) {
			$out .= xml_text( $part );
			continue;
		}
		$n    = (int) $match[2];
		$kind = mark_kind( $marks[ $n ] );
		$type = $two ? ' type="' . ( isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : 'fmt' ) . '"' : ' ctype="' . ( isset( $kinds[ $kind ] ) ? $kinds[ $kind ] : 'x-' . $kind ) . '"';
		if ( ! $marks[ $n ]['pair'] ) {
			$out .= $two ? '<ph id="' . $n . '"' . $type . '/>' : '<x id="' . $n . '"' . $type . '/>';
		} elseif ( '' === $match[1] ) {
			$open[] = $n;
			$out   .= ( $two ? '<pc id="' : '<g id="' ) . $n . '"' . $type . '>';
		} elseif ( array_pop( $open ) === $n ) {
			$out .= $two ? '</pc>' : '</g>';
		} else {
			return xml_text( preg_replace( '~</?\d{1,4}/?>~', '', $text ) ); // Closed in another order: only its words.
		}
	}
	return $open ? xml_text( preg_replace( '~</?\d{1,4}/?>~', '', $text ) ) : $out;
}

/**
 * What a translator has to know about a sentence.
 *
 * @param array  $row  Sentence, as open_translation() gives it.
 * @param string $code Language.
 * @return string[]
 */
function file_notes( array $row, $code ) {
	$notes = array( $row['label'] );
	if ( '' !== $row['note'] ) {
		$notes[] = $row['note'];
	}
	if ( '' !== $row['was'] ) {
		/* translators: %s: text. */
		$notes[] = sprintf( __( 'The original has changed. Before it was: %s', 'openplug-translations' ), $row['was'] );
	}
	foreach ( words_in( $row['original'], $code ) as $word ) {
		$notes[] = word_line( $word );
	}
	return $notes;
}

/**
 * A word of the glossary in a line.
 *
 * @param array $word As glossary().
 * @return string
 */
function word_line( array $word ) {
	/* translators: 1: word, 2: its translation. */
	return ( '' === $word['translation'] ? sprintf( /* translators: %s: word. */ __( 'Glossary: “%s” is never translated.', 'openplug-translations' ), $word['word'] ) : sprintf( __( 'Glossary: “%1$s” is “%2$s”.', 'openplug-translations' ), $word['word'], $word['translation'] ) ) . ( '' === $word['note'] ? '' : ' ' . $word['note'] );
}

/**
 * Writes an XLIFF file.
 *
 * @param array[] $pages As pages_for_file().
 * @param string  $code  Language.
 * @param bool    $two   Version 2.0, or 1.2.
 * @return string
 */
function write_xliff( array $pages, $code, $two = false ) {
	$from = xml_text( file_language( main_language()['code'] ) );
	$to   = xml_text( file_language( $code ) );
	$out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . ( $two ? '<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" xmlns:gls="urn:oasis:names:tc:xliff:glossary:2.0" version="2.0" srcLang="' . $from . '" trgLang="' . $to . '">' : '<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">' ) . "\n";
	foreach ( $pages as $page ) {
		$name  = 'page-' . $page['id'] . '.' . xml_text( $code );
		$about = xml_text( $page['title'] . ( '' === $page['url'] ? '' : ' – ' . $page['url'] ) );
		if ( $two ) {
			$out .= '<file id="' . $name . '" original="' . $name . '"><notes><note category="page">' . $about . "</note></notes>\n";
		} else {
			$words = words_in( implode( "\n", array_column( $page['rows'], 'original' ) ), $code );
			$out  .= '<file original="' . $name . '" datatype="html" source-language="' . $from . '" target-language="' . $to . '"><header>' . ( $words ? '<glossary><internal-file form="text/plain">' . xml_text( implode( "\n", array_map( __NAMESPACE__ . '\\word_line', $words ) ) ) . '</internal-file></glossary>' : '' ) . '<note>' . $about . "</note></header><body>\n";
		}
		foreach ( $page['rows'] as $row ) {
			$notes  = '';
			$source = xml_sentence( $row['original'], $row['marks'], $two );
			$target = '' === $row['translation'] ? '' : xml_sentence( $row['translation'], $row['marks'], $two );
			$sure   = 'done' === $row['state'] && ! $row['auto'];
			foreach ( file_notes( $row, $code ) as $note ) {
				$notes .= '<note>' . xml_text( $note ) . '</note>';
			}
			if ( $two ) {
				$words = '';
				foreach ( words_in( $row['original'], $code ) as $word ) {
					$words .= '<gls:glossEntry><gls:term>' . xml_text( $word['word'] ) . '</gls:term><gls:translation>' . xml_text( '' === $word['translation'] ? $word['word'] : $word['translation'] ) . '</gls:translation></gls:glossEntry>';
				}
				$out .= '<unit id="' . $row['key'] . '">' . ( '' === $words ? '' : '<gls:glossary>' . $words . '</gls:glossary>' ) . '<notes>' . $notes . '</notes><segment state="' . ( '' === $target ? 'initial' : ( $sure ? 'final' : 'translated' ) ) . '"><source xml:space="preserve">' . $source . '</source>' . ( '' === $target ? '' : '<target xml:space="preserve">' . $target . '</target>' ) . "</segment></unit>\n";
			} else {
				$out .= '<trans-unit id="' . $row['key'] . '" xml:space="preserve"><source>' . $source . '</source>' . ( '' === $target ? '' : '<target state="' . ( $sure ? 'translated' : 'needs-review-translation' ) . '">' . $target . '</target>' ) . $notes . "</trans-unit>\n";
			}
		}
		$out .= $two ? "</file>\n" : "</body></file>\n";
	}
	return $out . '</xliff>' . "\n";
}

/**
 * What separates the columns where the person is: where decimals have a comma, spreadsheets want a semicolon.
 *
 * @return string
 */
function csv_separator() {
	return in_array( substr( get_user_locale(), 0, 2 ), array( 'en', 'ja', 'zh', 'ko', 'he', 'th', 'hi' ), true ) ? ',' : ';';
}

/**
 * Writes a CSV that spreadsheets open with the right letters. No cell can be taken for a formula.
 *
 * @param array[] $rows      Cells.
 * @param string  $separator Between them.
 * @return string
 */
function write_csv( array $rows, $separator ) {
	$out = "\xEF\xBB\xBF";
	foreach ( $rows as $row ) {
		$out .= implode(
			$separator,
			array_map(
				static function ( $cell ) {
					$cell = (string) $cell;
					$cell = preg_match( '~^\'*[=+\-@\t\r]~', $cell ) ? "'" . $cell : $cell;
					return '"' . str_replace( '"', '""', $cell ) . '"';
				},
				$row
			)
		) . "\r\n";
	}
	return $out;
}

/**
 * The rows of a CSV for translators.
 *
 * @param array[] $pages As pages_for_file().
 * @param string  $code  Language.
 * @return array[]
 */
function csv_rows( array $pages, $code ) {
	$rows   = array();
	$states = array(
		'new'     => __( 'to translate', 'openplug-translations' ),
		'changed' => __( 'original changed', 'openplug-translations' ),
		'done'    => __( 'translated', 'openplug-translations' ),
	);
	foreach ( $pages as $page ) {
		foreach ( $page['rows'] as $row ) {
			$rows[] = array( $page['id'], $code, $row['key'], $page['title'], $row['label'], $row['original'], $row['translation'], $row['auto'] ? __( 'to read', 'openplug-translations' ) : $states[ $row['state'] ], implode( "\n", array_slice( file_notes( $row, $code ), 1 ) ) );
		}
	}
	return $rows;
}

/**
 * Makes the files for some pages.
 *
 * @param int[]    $ids    Posts.
 * @param string[] $codes  Languages.
 * @param string   $format xliff (1.2), xliff2 (2.0), csv, csv-comma or csv-semicolon.
 * @param bool     $only   Only the sentences still to translate or to look at.
 * @return string[]|\WP_Error Name => content, one for each language.
 */
function files_for_translator( array $ids, array $codes, $format, $only = false ) {
	$files = array();
	$csv   = 0 === strpos( $format, 'csv' );
	$cut   = 'csv-comma' === $format ? ',' : ( 'csv-semicolon' === $format ? ';' : csv_separator() );
	foreach ( array_intersect( array_map( 'strval', array_keys( other_languages() ) ), array_map( 'strval', $codes ) ) as $code ) {
		$pages = pages_for_file( $ids, $code, $only );
		if ( $pages ) {
			$files[ 'translation-' . $code . '-' . wp_date( 'Y-m-d' ) . ( $csv ? '.csv' : '.xlf' ) ] = $csv ? write_csv( array_merge( array( FILE_COLUMNS ), csv_rows( $pages, $code ) ), $cut ) : write_xliff( $pages, $code, 'xliff2' === $format );
		}
	}
	return $files ? $files : new \WP_Error( 'openplug_file', __( 'There is no sentence to put in a file. Pages on their own, and those made with a page builder, are translated in their editor.', 'openplug-translations' ) );
}

/**
 * Sends a file to who asked for it, and ends the request.
 *
 * @param string $name    Name.
 * @param string $content Content.
 * @param string $type    What it is.
 */
function send_file( $name, $content, $type ) {
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	nocache_headers();
	header( 'Content-Type: ' . $type . '; charset=UTF-8' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '"' );
	header( 'Content-Length: ' . strlen( $content ) );
	echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- A file to download, not a page.
	exit;
}

/**
 * Downloads some pages for who translates outside the site. For the bulk actions too: the caller checks the nonce, and
 * the pages that the person may not translate are left out.
 *
 * @param int[]    $ids    Posts.
 * @param string[] $codes  Languages.
 * @param string   $format See files_for_translator().
 * @param bool     $only   Only the sentences still to translate or to look at.
 * @return \WP_Error Only when there is nothing to send: otherwise the request ends here.
 */
function download_for_translator( array $ids, array $codes, $format, $only = false ) {
	if ( ! current_user_can( capability() ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to do this.', 'openplug-translations' ) );
	}
	wp_raise_memory_limit( 'admin' );
	$files = files_for_translator( $ids, $codes, $format, $only );
	if ( is_wp_error( $files ) ) {
		return $files;
	}
	if ( 1 === count( $files ) ) {
		$name = (string) array_key_first( $files );
		send_file( $name, $files[ $name ], 0 === strpos( $format, 'csv' ) ? 'text/csv' : 'application/xliff+xml' );
	}
	if ( ! class_exists( 'ZipArchive' ) ) {
		return new \WP_Error( 'openplug_zip', __( 'This server can’t put many files together. Download one language at a time.', 'openplug-translations' ) );
	}
	$path = wp_tempnam( 'openplug-translations' );
	$zip  = new \ZipArchive();
	if ( ! $path || true !== $zip->open( $path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
		return new \WP_Error( 'openplug_zip', __( 'This server can’t put many files together. Download one language at a time.', 'openplug-translations' ) );
	}
	foreach ( $files as $name => $content ) {
		$zip->addFromString( $name, $content );
	}
	$zip->close();
	$content = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- The file we have just written.
	wp_delete_file( $path );
	send_file( 'translations-' . wp_date( 'Y-m-d' ) . '.zip', $content, 'application/zip' );
}

/*
 * Reading.
 */

/**
 * A text from outside as UTF-8, the only one we read.
 *
 * @param string $raw Text.
 * @return string|\WP_Error
 */
function read_utf8( $raw ) {
	$two = substr( $raw, 0, 2 );
	if ( "\xFF\xFE" === $two || "\xFE\xFF" === $two ) {
		$raw = mb_convert_encoding( substr( $raw, 2 ), 'UTF-8', "\xFF\xFE" === $two ? 'UTF-16LE' : 'UTF-16BE' );
	}
	$raw = 0 === strpos( $raw, "\xEF\xBB\xBF" ) ? substr( $raw, 3 ) : $raw;
	return mb_check_encoding( $raw, 'UTF-8' ) && false === strpos( $raw, "\0" ) ? $raw : new \WP_Error( 'openplug_file', __( 'The letters of this file can’t be read safely. Save it again as UTF-8: in Excel, “CSV UTF-8”. Nothing was changed.', 'openplug-translations' ) );
}

/**
 * Reads a file that came back.
 *
 * @param string $raw  Content.
 * @param string $name Its name.
 * @return array[]|\WP_Error Sentences: page, language, key, text (as in the editor).
 */
function read_translator_file( $raw, $name ) {
	if ( strlen( $raw ) > FILE_SIZE ) {
		return new \WP_Error( 'openplug_file', __( 'This file is too big. Bring it in as smaller ones. Nothing was changed.', 'openplug-translations' ) );
	}
	$rows = 0 === strpos( $raw, "PK\x03\x04" ) ? read_zip( $raw ) : null;
	if ( null === $rows ) {
		$raw = read_utf8( $raw );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$rows = preg_match( '~^\s*<~', $raw ) ? read_xliff( $raw ) : read_csv( $raw );
	}
	if ( is_wp_error( $rows ) ) {
		return $rows;
	}
	if ( ! $rows ) {
		/* translators: %s: name of a file. */
		return new \WP_Error( 'openplug_file', sprintf( __( 'There is no translation in “%s”. Nothing was changed.', 'openplug-translations' ), $name ) );
	}
	$pages = array();
	foreach ( $rows as $row ) {
		$pages[ $row['page'] . $row['language'] ] = true;
	}
	return count( $pages ) > FILE_PAGES ? new \WP_Error( 'openplug_file', __( 'There are too many pages in this file. Bring it in as smaller ones. Nothing was changed.', 'openplug-translations' ) ) : $rows;
}

/**
 * Reads the files inside a ZIP, without writing them on the server.
 *
 * @param string $raw Content.
 * @return array[]|\WP_Error As read_translator_file().
 */
function read_zip( $raw ) {
	$bad = new \WP_Error( 'openplug_file', __( 'This ZIP can’t be read here. Take the files out of it, and bring them in one at a time. Nothing was changed.', 'openplug-translations' ) );
	if ( ! class_exists( 'ZipArchive' ) ) {
		return $bad;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$path = wp_tempnam( 'openplug-translations' );
	if ( ! $path || false === file_put_contents( $path, $raw ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- A file of our own, deleted below.
		return $bad;
	}
	$zip  = new \ZipArchive();
	$rows = array();
	$left = FILE_SIZE;
	if ( true !== $zip->open( $path ) || $zip->numFiles > 200 ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
		wp_delete_file( $path );
		return $bad;
	}
	for ( $i = 0; $i < $zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
		$about = $zip->statIndex( $i );
		if ( ! $about || ! preg_match( '~\.(?:xlf|xliff|xml|csv)$~i', $about['name'] ) || false !== strpos( $about['name'], '__MACOSX' ) ) {
			continue;
		}
		// What the ZIP says of its sizes can be false: we never read more than what is left.
		$text  = $about['size'] > $left ? false : $zip->getFromIndex( $i, $left + 1 );
		$left -= strlen( (string) $text );
		$text  = false === $text || $left < 0 ? $bad : read_utf8( $text );
		$some  = is_wp_error( $text ) ? $text : ( preg_match( '~^\s*<~', $text ) ? read_xliff( $text ) : read_csv( $text ) );
		if ( is_wp_error( $some ) ) {
			$rows = $some;
			break;
		}
		$rows = array_merge( $rows, $some );
	}
	$zip->close();
	wp_delete_file( $path );
	return $rows;
}

/**
 * Reads a CSV that came back from a spreadsheet.
 *
 * @param string $text Content.
 * @return array[]|\WP_Error As read_translator_file().
 */
function read_csv( $text ) {
	$first  = (string) strtok( $text, "\r\n" );
	$counts = array(
		';'  => substr_count( $first, ';' ),
		','  => substr_count( $first, ',' ),
		"\t" => substr_count( $first, "\t" ),
	);
	$cut    = (string) array_search( max( $counts ), $counts, true );
	$file   = fopen( 'php://temp', 'w+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- In the memory.
	fwrite( $file, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- In the memory.
	rewind( $file );
	$head  = array_map( 'trim', array_map( 'strval', (array) fgetcsv( $file, 0, $cut, '"', '' ) ) );
	$where = array();
	foreach ( array( 'Page', 'Language', 'Key', 'Translation' ) as $name ) {
		$where[ $name ] = array_search( $name, $head, true );
	}
	if ( in_array( false, $where, true ) ) {
		fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- In the memory.
		return new \WP_Error( 'openplug_file', __( 'This is not one of our files, or its first line is gone: the columns Page, Language, Key and Translation are needed. Nothing was changed.', 'openplug-translations' ) );
	}
	$rows = array();
	while ( false !== ( $line = fgetcsv( $file, 0, $cut, '"', '' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition,Generic.CodeAnalysis.AssignmentInCondition -- Line by line.
		$cell = static function ( $name ) use ( $line, $where ) {
			return isset( $line[ $where[ $name ] ] ) ? (string) preg_replace( '~^\'(?=\'*[=+\-@\t\r])~', '', $line[ $where[ $name ] ] ) : '';
		};
		$rows[] = array(
			'page'     => absint( $cell( 'Page' ) ),
			'language' => trim( $cell( 'Language' ) ),
			'key'      => trim( $cell( 'Key' ) ),
			'text'     => $cell( 'Translation' ),
		);
	}
	fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- In the memory.
	return good_rows( $rows );
}

/**
 * The rows that say something: a key as ours, and a text.
 *
 * @param array[] $rows Rows.
 * @return array[]
 */
function good_rows( array $rows ) {
	return array_values(
		array_filter(
			$rows,
			static function ( $row ) {
				return $row['page'] && preg_match( '/^[0-9a-f]{16}-\d{1,6}$/', $row['key'] ) && '' !== trim( $row['text'] );
			}
		)
	);
}

/**
 * Reads an XLIFF file, of version 1 or 2. It can't ask for anything outside itself.
 *
 * @param string $text Content.
 * @return array[]|\WP_Error As read_translator_file().
 */
function read_xliff( $text ) {
	$bad = new \WP_Error( 'openplug_file', __( 'This is not an XLIFF file, or it is broken. Export it again from your program. Nothing was changed.', 'openplug-translations' ) );
	if ( ! class_exists( 'DOMDocument' ) ) {
		return new \WP_Error( 'openplug_file', __( 'This server can’t read XLIFF files. Use CSV. Nothing was changed.', 'openplug-translations' ) );
	}
	if ( preg_match( '~<!\s*(?:DOCTYPE|ENTITY)~i', $text ) ) {
		return $bad; // No XLIFF needs them, and they are how a file reads others.
	}
	$text = preg_replace( '~^(\s*<\?xml[^>]*?encoding\s*=\s*["\'])[^"\']*~i', '$1UTF-8', $text, 1 );
	$was  = libxml_use_internal_errors( true );
	// phpcs:ignore Generic.PHP.DeprecatedFunctions,PHPCompatibility.FunctionUse.RemovedFunctions -- Needed only before PHP 8.
	$load = PHP_VERSION_ID < 80000 ? libxml_disable_entity_loader( true ) : null;
	$file = new \DOMDocument();
	$done = $file->loadXML( trim( (string) $text ), LIBXML_NONET | LIBXML_COMPACT );
	libxml_clear_errors();
	libxml_use_internal_errors( $was );
	if ( null !== $load ) {
		libxml_disable_entity_loader( $load ); // phpcs:ignore Generic.PHP.DeprecatedFunctions,PHPCompatibility.FunctionUse.RemovedFunctions -- As it was.
	}
	if ( ! $done || ! $file->documentElement || 'xliff' !== $file->documentElement->localName || $file->doctype ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Names given by PHP.
		return $bad;
	}
	$codes = array();
	foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $code ) {
		$codes[ strtolower( file_language( $code ) ) ] = $code;
	}
	$two  = 0 === strpos( $file->documentElement->getAttribute( 'version' ), '2' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
	$rows = array();
	foreach ( $file->getElementsByTagNameNS( '*', 'file' ) as $part ) {
		if ( ! preg_match( '~page-(\d+)\.([\w-]+)$~', $part->getAttribute( 'original' ) ? $part->getAttribute( 'original' ) : $part->getAttribute( 'id' ), $about ) ) {
			continue;
		}
		$said = strtolower( $two ? $file->documentElement->getAttribute( 'trgLang' ) : $part->getAttribute( 'target-language' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
		$code = isset( other_languages()[ $about[2] ] ) ? $about[2] : ( isset( $codes[ $said ] ) ? $codes[ $said ] : $about[2] );
		foreach ( $part->getElementsByTagNameNS( '*', $two ? 'unit' : 'trans-unit' ) as $unit ) {
			$rows[] = array(
				'page'     => (int) $about[1],
				'language' => $code,
				'key'      => $unit->getAttribute( 'id' ),
				'text'     => $two ? text_of_unit( $unit ) : text_of_pair( $unit, $unit ),
			);
		}
	}
	return good_rows( $rows );
}

/**
 * The translation of a sentence of XLIFF 1, or of a piece of a sentence of XLIFF 2.
 *
 * @param \DOMElement $pair  Where source and target are.
 * @param \DOMElement $state Where the state can be, besides the target.
 * @return string Empty when nobody translated it.
 */
function text_of_pair( $pair, $state ) {
	$found = array();
	foreach ( $pair->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
		if ( $child instanceof \DOMElement && in_array( $child->localName, array( 'source', 'target' ), true ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
			$found[ $child->localName ] = $child; // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
		}
	}
	if ( ! isset( $found['target'] ) ) {
		return '';
	}
	$text  = text_of_node( $found['target'] );
	$state = $found['target']->getAttribute( 'state' ) ? $found['target']->getAttribute( 'state' ) : $state->getAttribute( 'state' );
	// Some programs fill what is not translated with the original.
	return in_array( $state, array( 'new', 'needs-translation', 'initial' ), true ) && isset( $found['source'] ) && text_of_node( $found['source'] ) === $text ? '' : $text;
}

/**
 * The translation of a sentence of XLIFF 2, that a program can have cut in pieces.
 *
 * @param \DOMElement $unit Sentence.
 * @return string Empty when a piece is not translated.
 */
function text_of_unit( $unit ) {
	$text = '';
	foreach ( $unit->childNodes as $piece ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
		if ( ! $piece instanceof \DOMElement ) {
			continue;
		}
		if ( 'segment' === $piece->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
			$own = text_of_pair( $piece, $piece );
			if ( '' === $own ) {
				return '';
			}
			$text .= $own;
		} elseif ( 'ignorable' === $piece->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP. Spaces between two pieces.
			$own   = text_of_pair( $piece, $piece );
			$text .= '' === $own ? $piece->textContent : $own; // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Name given by PHP.
		}
	}
	return $text;
}

/**
 * The text inside an element, with our marks in place of its own. What is not one of our marks is only text.
 *
 * @param \DOMNode $node Element.
 * @param int      $deep How deep we are.
 * @return string
 */
function text_of_node( $node, $deep = 0 ) {
	$out = '';
	// phpcs:disable WordPress.NamingConventions.ValidVariableName -- Names given by PHP.
	foreach ( $deep < 50 ? $node->childNodes : array() as $child ) {
		if ( $child instanceof \DOMText ) {
			$out .= preg_replace( '~<(/?\d+/?)>~', '&lt;$1&gt;', $child->nodeValue ); // Written by somebody, it is not a mark.
			continue;
		}
		if ( ! $child instanceof \DOMElement ) {
			continue;
		}
		$name = $child->localName;
		$id   = '';
		foreach ( in_array( $name, array( 'ex', 'ept' ), true ) ? array( 'rid', 'id' ) : ( 'ec' === $name ? array( 'startRef', 'id' ) : array( 'id' ) ) as $attribute ) {
			$id = '' === $id && preg_match( '~^\d{1,4}$~', $child->getAttribute( $attribute ) ) ? $child->getAttribute( $attribute ) : $id;
		}
		if ( in_array( $name, array( 'g', 'pc', 'mrk' ), true ) ) {
			$inside = text_of_node( $child, $deep + 1 );
			$out   .= '' === $id || 'mrk' === $name ? $inside : '<' . $id . '>' . $inside . '</' . $id . '>';
		} elseif ( '' !== $id && in_array( $name, array( 'x', 'ph', 'it' ), true ) ) {
			$out .= '<' . $id . '/>';
		} elseif ( '' !== $id && in_array( $name, array( 'bx', 'bpt', 'sc' ), true ) ) {
			$out .= '<' . $id . '>';
		} elseif ( '' !== $id && in_array( $name, array( 'ex', 'ept', 'ec' ), true ) ) {
			$out .= '</' . $id . '>';
		}
	}
	// phpcs:enable
	return $out;
}

/**
 * Puts what a file says next to what the site has.
 *
 * @param array[] $rows As read_translator_file().
 * @return array[] For each page and language: page, language, title, problem (empty when it can be brought in), same (how many are already like this), changes (key => original, was, now, lost: how many links or styles the translation left out), refused (texts whose original changed).
 */
function compare_translator_file( array $rows ) {
	$pages = array();
	foreach ( $rows as $row ) {
		$pages[ $row['page'] . '.' . $row['language'] ][ $row['key'] ] = $row['text'];
	}
	prime( array_map( 'absint', array_keys( $pages ) ) );
	$all = array();
	foreach ( $pages as $name => $texts ) {
		list( $id, $code ) = explode( '.', (string) $name, 2 );
		$open              = open_translation( (int) $id, $code );
		$here              = array(
			'page'     => (int) $id,
			'language' => $code,
			'title'    => is_wp_error( $open ) ? '#' . $id : post_name( $open['original'] ),
			'problem'  => '',
			'same'     => 0,
			'changes'  => array(),
			'refused'  => array(),
		);
		if ( is_wp_error( $open ) ) {
			$here['problem'] = $open->get_error_message();
		} elseif ( ! can_translate( $open['original'], $code ) ) {
			$here['problem'] = __( 'You are not allowed to translate this page.', 'openplug-translations' );
		} elseif ( 'own' === $open['mode'] ) {
			$here['problem'] = __( 'Its translation is a page on its own: it is changed in the editor of WordPress.', 'openplug-translations' );
		}
		if ( '' !== $here['problem'] ) {
			$all[] = $here;
			continue;
		}
		$known = array();
		$twins = array();
		foreach ( $open['sentences'] as $row ) {
			$known[ $row['key'] ]                             = $row;
			$twins[ (string) strtok( $row['key'], '-' ) ][] = $row['key'];
		}
		foreach ( $texts as $key => $text ) {
			$print = (string) strtok( (string) $key, '-' );
			if ( ! isset( $known[ $key ] ) && isset( $twins[ $print ] ) ) {
				// The same sentence was there more times than now.
				$free = array_diff( $twins[ $print ], array_keys( $texts ), array_keys( $here['changes'] ) );
				$key  = $free ? reset( $free ) : $twins[ $print ][0];
			}
			if ( ! isset( $known[ $key ] ) ) {
				$here['refused'][] = $text;
				continue;
			}
			$row  = $known[ $key ];
			$unit = (object) array(
				'marks' => $row['marks'],
				'tag'   => $row['tag'],
			);
			$own  = from_field( $text, $unit );
			if ( null === $own || to_field( $own ) === $row['translation'] ) {
				++$here['same'];
				continue;
			}
			$here['changes'][ $key ] = array(
				'original' => $row['original'],
				'was'      => $row['translation'],
				'now'      => to_field( $own ),
				'lost'     => count( lost_marks( $unit, $own ) ),
			);
		}
		$all[] = $here;
	}
	return $all;
}

/**
 * Brings in the changes of one page. They wait for somebody to read them, and nothing goes online by itself.
 *
 * @param array $page As compare_translator_file().
 * @return array|\WP_Error As save_translation().
 */
function bring_translator_page( array $page ) {
	$new  = array_column( $page['changes'], 'now' );
	$keys = array_map( 'strval', array_keys( $page['changes'] ) );
	return save_translation(
		$page['page'],
		$page['language'],
		array_combine( $keys, $new ),
		array(
			'auto' => $keys,
			'by'   => 'file',
			'seen' => array_combine( $keys, array_column( $page['changes'], 'was' ) ), // What somebody wrote meanwhile stays.
		)
	);
}

/*
 * The page.
 */

/**
 * Where the file somebody sent waits, until they say yes.
 *
 * @return string
 */
function waiting_file() {
	return 'openplug_translations_file_' . get_current_user_id();
}

/**
 * Address of the page of the files.
 *
 * @return string
 */
function files_url() {
	return settings()->url( 'settings', array( 'files' => 1 ) );
}

/**
 * Prints the page: files that go out, files that come back, and what is in the last one.
 */
function render_exchange() {
	echo '<p class="openplug-back"><a href="' . esc_url( settings()->url( 'settings' ) ) . '">' . esc_html__( 'Back to the settings', 'openplug-translations' ) . '</a></p>';
	if ( ! is_active() ) {
		settings()->nothing( __( 'There is no other language yet', 'openplug-translations' ), __( 'Add one, then come back here.', 'openplug-translations' ), settings()->url( 'settings' ), __( 'Add a language', 'openplug-translations' ) );
		return;
	}
	$waiting = get_transient( waiting_file() );
	if ( is_array( $waiting ) ) {
		render_waiting_file( $waiting );
	}
	settings()->open_panel( __( 'Give the texts to a translator', 'openplug-translations' ), esc_html__( 'A file for each language, with the sentences, the notes, the glossary and the translation there is. Links and bold are marks the translator can’t break.', 'openplug-translations' ) );
	echo '<div class="openplug-body">';
	settings()->open_form( 'openplug_translations_file_out' );
	echo '<fieldset class="openplug-import-choice"><legend>' . esc_html__( 'Languages', 'openplug-translations' ) . '</legend>';
	foreach ( other_languages() as $code => $language ) {
		echo '<label><input type="checkbox" name="codes[]" value="' . esc_attr( (string) $code ) . '" checked> ' . esc_html( $language['name'] ) . '</label>';
	}
	echo '</fieldset><fieldset class="openplug-import-choice"><legend>' . esc_html__( 'Pages', 'openplug-translations' ) . '</legend>';
	foreach ( array(
		'todo'   => __( 'Those still to translate, or whose original has changed', 'openplug-translations' ),
		'all'    => __( 'All of them', 'openplug-translations' ),
		'chosen' => __( 'Those I choose', 'openplug-translations' ),
	) as $value => $label ) {
		echo '<label><input type="radio" name="which" value="' . esc_attr( $value ) . '"' . checked( 'todo', $value, false ) . '> ' . esc_html( $label ) . '</label>';
	}
	$posts = work_query( 'all', array( 'posts_per_page' => 300 ) )->posts;
	echo '<details class="openplug-file-pages"><summary>' . esc_html__( 'Choose the pages', 'openplug-translations' ) . '</summary><p class="hide-if-no-js"><label class="screen-reader-text" for="openplug-find-page">' . esc_html__( 'Find a page', 'openplug-translations' ) . '</label><input type="search" id="openplug-find-page" placeholder="' . esc_attr__( 'Find a page', 'openplug-translations' ) . '" autocomplete="off"></p><div class="openplug-file-list">';
	foreach ( $posts as $post ) {
		echo '<label><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $post->ID ) . '"> ' . esc_html( post_name( $post ) ) . '</label>';
	}
	echo '</div></details><label><input type="checkbox" name="only" value="1"> ' . esc_html__( 'Only the sentences to translate, without those already done', 'openplug-translations' ) . '</label></fieldset><fieldset class="openplug-import-choice"><legend>' . esc_html__( 'Kind of file', 'openplug-translations' ) . '</legend>';
	foreach ( array(
		'xliff'         => array( __( 'XLIFF 1.2', 'openplug-translations' ), __( 'For translators and agencies: every program of theirs opens it.', 'openplug-translations' ) ),
		'xliff2'        => array( __( 'XLIFF 2.0', 'openplug-translations' ), __( 'Only if they ask for it.', 'openplug-translations' ) ),
		'csv-semicolon' => array( __( 'CSV with semicolons', 'openplug-translations' ), __( 'For Excel in Italian, French, German and most languages of Europe.', 'openplug-translations' ) ),
		'csv-comma'     => array( __( 'CSV with commas', 'openplug-translations' ), __( 'For Excel in English, and for Google Sheets.', 'openplug-translations' ) ),
	) as $value => $about ) {
		echo '<label><input type="radio" name="format" value="' . esc_attr( $value ) . '"' . checked( 'xliff', $value, false ) . '> <strong>' . esc_html( $about[0] ) . '</strong> ' . esc_html( $about[1] ) . '</label>';
	}
	echo '</fieldset><p><button type="submit" class="button button-primary">' . esc_html__( 'Download', 'openplug-translations' ) . '</button></p></form>';
	/* translators: %s: number of pages. */
	echo '<p class="description">' . esc_html( sprintf( __( 'Pages on their own and those made with a page builder are not in the files. At most %s pages at a time. The file holds the texts of your pages: give it only to who translates.', 'openplug-translations' ), number_format_i18n( FILE_PAGES ) ) ) . '</p></div>';
	settings()->close_panel();

	settings()->open_panel( __( 'Bring a file back', 'openplug-translations' ), esc_html__( 'First you see what changes. Then the texts wait for somebody to read them: nothing goes online by itself.', 'openplug-translations' ) );
	echo '<div class="openplug-body">';
	settings()->open_form( 'openplug_translations_file_in' );
	echo '<p><label for="openplug-file">' . esc_html__( 'File from the translator: XLIFF, CSV, or a ZIP with more than one', 'openplug-translations' ) . '</label></p><p><input type="file" id="openplug-file" name="file" accept=".xlf,.xliff,.xml,.csv,.zip" required></p><p><button type="submit" class="button">' . esc_html__( 'Look at what changes', 'openplug-translations' ) . '</button></p></form></div>';
	settings()->close_panel();
}

/**
 * Prints what a file would change.
 *
 * @param array $waiting name, pages (as compare_translator_file()) and done (how many pages were brought in).
 */
function render_waiting_file( array $waiting ) {
	$changes = 0;
	$refused = 0;
	$lost    = 0;
	foreach ( $waiting['pages'] as $page ) {
		$changes += count( $page['changes'] );
		$refused += count( $page['refused'] );
		$lost    += count( array_filter( array_column( $page['changes'], 'lost' ) ) );
	}
	settings()->open_panel(
		/* translators: %s: name of a file. */
		sprintf( __( 'What is in “%s”', 'openplug-translations' ), $waiting['name'] ),
		/* translators: 1: number of sentences, 2: number of sentences. */
		esc_html( sprintf( __( 'New or different sentences: %1$s. Refused, because their original has changed since: %2$s.', 'openplug-translations' ), number_format_i18n( $changes ), number_format_i18n( $refused ) ) )
	);
	echo '<div class="openplug-body">';
	if ( $lost ) {
		/* translators: %s: number of sentences. */
		echo '<p class="openplug-mood openplug-warning">' . esc_html( sprintf( _n( 'In %s sentence a link or a style of the original is missing. You can put it back in the editor.', 'In %s sentences a link or a style of the original is missing. You can put them back in the editor.', $lost, 'openplug-translations' ), number_format_i18n( $lost ) ) ) . '</p>';
	}
	echo '<div class="openplug-buttons">';
	if ( $changes ) {
		button_form( 'file_yes', $waiting['done'] ? __( 'Go on', 'openplug-translations' ) : __( 'Bring them in, to read', 'openplug-translations' ), array(), '', 'button button-primary' );
	}
	button_form( 'file_no', __( 'Leave this file', 'openplug-translations' ) );
	echo '</div>';
	foreach ( $waiting['pages'] as $number => $page ) {
		if ( '' === $page['problem'] && ! $page['changes'] && ! $page['refused'] ) {
			continue;
		}
		/* translators: 1: number of sentences that change, 2: refused. */
		$about = '' === $page['problem'] ? sprintf( __( '%1$s to bring in, %2$s refused', 'openplug-translations' ), number_format_i18n( count( $page['changes'] ) ), number_format_i18n( count( $page['refused'] ) ) ) : $page['problem'];
		echo '<details class="openplug-file-page"' . ( $number ? '' : ' open' ) . '><summary><strong>' . esc_html( $page['title'] ) . '</strong> ' . esc_html( language_name( $page['language'] ) . ' – ' . $about ) . '</summary>';
		if ( $page['changes'] ) {
			$language = language( $page['language'] );
			echo '<div class="openplug-scroll"><table class="widefat striped openplug-import-table"><thead><tr><th scope="col">' . esc_html( main_language()['name'] ) . '</th><th scope="col">' . esc_html__( 'Now', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'In the file', 'openplug-translations' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $page['changes'], 0, 100 ) as $one ) {
				$own = '<td lang="' . esc_attr( $page['language'] ) . '" dir="' . ( $language && $language['rtl'] ? 'rtl' : 'ltr' ) . '">';
				echo '<tr><td>' . esc_html( $one['original'] ) . '</td>' . $own . esc_html( $one['was'] ) . '</td>' . $own . esc_html( $one['now'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- The cell is escaped above.
			}
			echo '</tbody></table></div>';
			if ( count( $page['changes'] ) > 100 ) {
				/* translators: %s: number of sentences. */
				echo '<p>' . esc_html( sprintf( __( 'And %s more.', 'openplug-translations' ), number_format_i18n( count( $page['changes'] ) - 100 ) ) ) . '</p>';
			}
		}
		if ( $page['refused'] ) {
			echo '<p>' . esc_html__( 'Refused, because the original has changed since the file was made. Copy from here what is still good:', 'openplug-translations' ) . '</p><ul class="openplug-import-lines">';
			foreach ( array_slice( $page['refused'], 0, 100 ) as $text ) {
				echo '<li>' . esc_html( $text ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</details>';
	}
	echo '</div>';
	settings()->close_panel();
}

on_form(
	'file_out',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- The nonce is checked by on_form(), and the value only compared.
		$which = isset( $_POST['which'] ) && in_array( $_POST['which'], array( 'all', 'chosen' ), true ) ? $_POST['which'] : 'todo';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- As above.
		$format = isset( $_POST['format'] ) && in_array( $_POST['format'], array( 'xliff2', 'csv-comma', 'csv-semicolon' ), true ) ? $_POST['format'] : 'xliff';
		$codes  = array_values( array_intersect( array_map( 'strval', array_keys( other_languages() ) ), sent_list( 'codes' ) ) );
		$ids    = array();
		if ( 'chosen' === $which ) {
			$ids = array_map( 'absint', sent_list( 'ids' ) );
		} else {
			$ids = pages_to_send( $codes, 'all' === $which );
		}
		$said = $codes ? ( $ids ? download_for_translator( $ids, $codes, $format, ! empty( $_POST['only'] ) ) : new \WP_Error( 'openplug_file', 'chosen' === $which ? __( 'Choose at least one page.', 'openplug-translations' ) : __( 'Every page is translated: there is nothing to send.', 'openplug-translations' ) ) ) : new \WP_Error( 'openplug_file', __( 'Choose at least one language.', 'openplug-translations' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		settings()->finish( 'settings', $said->get_error_message(), 'error', array( 'files' => 1 ) );
	}
);

/**
 * Pages to put in the files, the most important first.
 *
 * @param string[] $codes Languages.
 * @param bool     $all   All of them, or only those still to translate in one of the languages.
 * @return int[]
 */
function pages_to_send( array $codes, $all ) {
	$ids = array();
	foreach ( $all ? array( '' ) : $codes as $code ) {
		$more = array(
			'posts_per_page' => FILE_PAGES,
			'fields'         => 'ids',
		) + ( '' === $code ? array() : array( 'openplug_into' => $code ) );
		$ids  = array_merge( $ids, work_query( $all ? 'all' : 'todo', $more )->posts );
	}
	return array_slice( array_values( array_unique( array_map( 'intval', $ids ) ) ), 0, FILE_PAGES );
}

on_form(
	'file_in',
	static function () {
		$back = static function ( $message ) {
			settings()->finish( 'settings', $message, 'error', array( 'files' => 1 ) );
		};
		// phpcs:disable WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- The nonce is checked by on_form(). The path is the one PHP gave to the file.
		$file = isset( $_FILES['file']['tmp_name'], $_FILES['file']['name'], $_FILES['file']['size'], $_FILES['file']['error'] ) && is_string( $_FILES['file']['tmp_name'] ) ? $_FILES['file'] : null;
		// phpcs:enable
		if ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			/* translators: %s: a size, such as 8 MB. */
			$back( sprintf( __( 'The file did not arrive. This server takes files up to %s.', 'openplug-translations' ), size_format( min( FILE_SIZE, wp_max_upload_size() ) ) ) );
		}
		if ( $file['size'] > FILE_SIZE ) {
			$back( __( 'This file is too big. Bring it in as smaller ones. Nothing was changed.', 'openplug-translations' ) );
		}
		wp_raise_memory_limit( 'admin' );
		$name = sanitize_file_name( wp_unslash( $file['name'] ) );
		$rows = read_translator_file( (string) file_get_contents( $file['tmp_name'] ), $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- The file that has just arrived.
		if ( is_wp_error( $rows ) ) {
			$back( $rows->get_error_message() );
		}
		set_transient(
			waiting_file(),
			array(
				'name'  => $name,
				'done'  => 0,
				'pages' => compare_translator_file( $rows ),
			),
			DAY_IN_SECONDS
		);
		settings()->finish( 'settings', '', 'success', array( 'files' => 1 ) );
	}
);

on_form(
	'file_yes',
	static function () {
		$waiting = get_transient( waiting_file() );
		$failed  = array();
		$end     = microtime( true ) + 20;
		while ( is_array( $waiting ) && $waiting['pages'] && microtime( true ) < $end ) {
			$page = array_shift( $waiting['pages'] );
			$done = $page['changes'] ? bring_translator_page( $page ) : null;
			if ( is_wp_error( $done ) ) {
				$failed[] = $page['title'] . ': ' . $done->get_error_message();
			} elseif ( $done ) {
				++$waiting['done'];
			}
			set_transient( waiting_file(), $waiting, DAY_IN_SECONDS );
		}
		if ( ! is_array( $waiting ) ) {
			settings()->finish( 'settings', __( 'The file is not here any more. Send it again.', 'openplug-translations' ), 'error', array( 'files' => 1 ) );
		}
		/* translators: %s: number of pages. */
		$said = sprintf( _n( 'The translations of %s page are here, to read.', 'The translations of %s pages are here, to read.', $waiting['done'], 'openplug-translations' ), number_format_i18n( $waiting['done'] ) );
		if ( $waiting['pages'] ) {
			settings()->finish( 'settings', trim( $said . ' ' . __( 'There are others: press Go on.', 'openplug-translations' ) . ' ' . implode( ' ', $failed ) ), 'warning', array( 'files' => 1 ) );
		}
		delete_transient( waiting_file() );
		settings()->finish( $failed ? 'settings' : 'pages', trim( $said . ' ' . implode( ' ', $failed ) ), $failed ? 'warning' : 'success', $failed ? array( 'files' => 1 ) : array() );
	}
);

on_form(
	'file_no',
	static function () {
		delete_transient( waiting_file() );
		settings()->finish( 'settings', '', 'success', array( 'files' => 1 ) );
	}
);

/*
 * The actions.
 */

/**
 * The actions about files.
 *
 * @param array $language See abilities.php.
 * @return array[]
 */
function exchange_actions( array $language ) {
	$content = array(
		'type'        => 'string',
		'minLength'   => 1,
		'description' => 'Whole content of the file: XLIFF or CSV, as text in UTF-8.',
	);
	return array(
		'make-translator-file'  => array(
			'label'       => __( 'Make a file for a translator', 'openplug-translations' ),
			'description' => 'Makes a file with the sentences of some pages in one language, for who translates outside the site: XLIFF, or CSV for a spreadsheet. Pages on their own are left out. To translate yourself, read-page is better.',
			'capability'  => capability(),
			'input'       => array(
				'language' => $language,
				'pages'    => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'integer' ),
					'maxItems'    => 50,
					'description' => 'IDs of the pages. Without it: the first 50 still to translate.',
				),
				'format'   => array(
					'type'        => 'string',
					'enum'        => array( 'xliff', 'xliff2', 'csv-comma', 'csv-semicolon' ),
					'description' => 'xliff (default): version 1.2. xliff2: version 2.0.',
				),
				'only_todo' => array(
					'type'        => 'boolean',
					'description' => 'true: only the sentences to translate or to look at.',
				),
			),
			'required'    => array( 'language' ),
			'returns'     => 'name, content.',
			'run'         => static function ( $input ) {
				$known = known_code( $input['language'] );
				if ( is_wp_error( $known ) ) {
					return $known;
				}
				$ids   = isset( $input['pages'] ) ? $input['pages'] : array_slice( pages_to_send( array( $input['language'] ), false ), 0, 50 );
				$files = files_for_translator( $ids, array( $input['language'] ), isset( $input['format'] ) ? $input['format'] : 'xliff', ! empty( $input['only_todo'] ) );
				return is_wp_error( $files ) ? $files : array(
					'name'    => (string) array_key_first( $files ),
					'content' => reset( $files ),
				);
			},
		),
		'check-translator-file' => array(
			'label'       => __( 'Look at a file from a translator', 'openplug-translations' ),
			'description' => 'Says what a file that came back would change, without changing anything.',
			'capability'  => capability(),
			'input'       => array( 'content' => $content ),
			'required'    => array( 'content' ),
			'returns'     => 'pages: page, language, title, problem, same (sentences already like this), changes: key => original, was, now, lost (links or styles left out); refused (translations whose original has changed since).',
			'run'         => static function ( $input ) {
				$rows = read_translator_file( $input['content'], 'file' );
				return is_wp_error( $rows ) ? $rows : array( 'pages' => compare_translator_file( $rows ) );
			},
		),
		'bring-translator-file' => array(
			'label'       => __( 'Bring in a file from a translator', 'openplug-translations' ),
			'told'        => __( 'File of a translator brought in', 'openplug-translations' ),
			'description' => 'Writes the translations of a file that came back. Use check-translator-file first, and tell the person what changes. The texts are marked to read, and visitors see nothing until somebody publishes.',
			'kind'        => 'change',
			'capability'  => capability(),
			'input'       => array( 'content' => $content ),
			'required'    => array( 'content' ),
			'returns'     => 'saved (sentences), pages, refused, problems, and undo: it brings back the translations there were. Sentences that had none keep the new one, to read.',
			'run'         => static function ( $input ) {
				$rows = read_translator_file( $input['content'], 'file' );
				if ( is_wp_error( $rows ) ) {
					return $rows;
				}
				$answer = array(
					'saved'    => 0,
					'pages'    => 0,
					'refused'  => 0,
					'problems' => array(),
				);
				$before = array();
				foreach ( compare_translator_file( $rows ) as $page ) {
					$answer['refused'] += count( $page['refused'] );
					$done               = '' !== $page['problem'] ? new \WP_Error( 'openplug_file', $page['problem'] ) : ( $page['changes'] ? bring_translator_page( $page ) : null );
					if ( is_wp_error( $done ) ) {
						$answer['problems'][] = $page['title'] . ' (' . $page['language'] . '): ' . $done->get_error_message();
					} elseif ( $done ) {
						++$answer['pages'];
						$answer['saved'] += count( $page['changes'] ) - count( $done['other'] );
						foreach ( $page['changes'] as $key => $one ) {
							if ( '' !== $one['was'] ) {
								$before[] = array( $page['page'], $page['language'], $key, '', '', '', $one['was'], '', '' );
							}
						}
					}
				}
				return $answer + array(
					'undo' => $before ? array(
						'action' => 'openplug-translations/bring-translator-file',
						'input'  => array( 'content' => write_csv( array_merge( array( FILE_COLUMNS ), $before ), ',' ) ),
					) : null,
				);
			},
		),
	);
}

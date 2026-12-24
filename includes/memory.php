<?php
/**
 * What the site remembers of its translations: sentences translated once are ready on every other page, the words that
 * are always translated in the same way, how to address the reader, and the earlier versions of each sentence.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Earlier versions we keep of each sentence.
 */
const VERSIONS = 5;

/**
 * Translations of some sentences, wherever they were written.
 *
 * @param string[] $prints Fingerprints.
 * @param string   $code   Language.
 * @return string[] Fingerprint => translation, as we keep it.
 */
function recall( array $prints, $code ) {
	global $wpdb;
	$found = array();
	if ( ! $prints || ! has_memory() ) {
		return $found;
	}
	$table = table_of( 'memory' );
	foreach ( array_chunk( array_values( array_unique( $prints ) ), 500 ) as $some ) {
		$in = implode( ',', array_fill( 0, count( $some ), '%s' ) );
		// phpcs:ignore WordPress.DB -- Our table, while somebody translates.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT print, translation FROM $table WHERE language = %s AND print IN ($in)", array_merge( array( $code ), $some ) ) ) as $row ) {
			$found[ $row->print ] = $row->translation;
		}
	}
	return $found;
}

/**
 * Remembers some translations that a person wrote or read. The last one written wins.
 *
 * @param array  $sentences Sentences as we keep them.
 * @param string $code      Language.
 */
function remember( array $sentences, $code ) {
	global $wpdb;
	if ( ! has_memory() ) {
		return;
	}
	$new = array();
	foreach ( $sentences as $sentence ) {
		if ( null !== $sentence['t'] && ! isset( $sentence['m'] ) && ! isset( $sentence['w'] ) ) {
			$new[ $sentence['f'] ] = $sentence;
		}
	}
	$table = table_of( 'memory' );
	foreach ( array_chunk( array_diff_key( $new, array_filter( recall( array_keys( $new ), $code ), static function ( $text, $print ) use ( $new ) {
		return $new[ $print ]['t'] === $text;
	}, ARRAY_FILTER_USE_BOTH ) ), 100 ) as $some ) {
		$values = array();
		foreach ( $some as $sentence ) {
			array_push( $values, $code, $sentence['f'], $sentence['o'], $sentence['t'], gmdate( 'Y-m-d H:i:s' ) );
		}
		$in = implode( ',', array_fill( 0, count( $some ), '(%s,%s,%s,%s,%s)' ) );
		// phpcs:ignore WordPress.DB -- Our table.
		$wpdb->query( $wpdb->prepare( "INSERT INTO $table (language, print, original, translation, updated) VALUES $in ON DUPLICATE KEY UPDATE translation = VALUES(translation), updated = VALUES(updated)", $values ) );
	}
}

/**
 * Writes, where a translation is missing, the one the same sentence has on another page. It is marked: somebody reads it
 * before it goes online.
 *
 * @param array       $list  Sentences as we keep them, in the order of the units.
 * @param \stdClass[] $units Sentences of the page.
 * @param string      $code  Language.
 * @return array
 */
function complete_from_memory( array $list, array $units, $code ) {
	$empty = array();
	foreach ( $units as $number => $unit ) {
		if ( null === $list[ $number ]['t'] ) {
			$empty[ $number ] = $unit->print;
		}
	}
	$known = recall( $empty, $code );
	foreach ( $empty as $number => $print ) {
		if ( isset( $known[ $print ] ) && ! lost_marks( $units[ $number ], $known[ $print ] ) ) {
			$list[ $number ]['t'] = $known[ $print ];
			$list[ $number ]['m'] = 'memory';
			unset( $list[ $number ]['h'] );
		}
	}
	return $list;
}

/**
 * Sentences like one of the page, translated elsewhere: for who translates and wants to see how it was said.
 *
 * @param string $text Sentence of the main language, as in the editor.
 * @param string $code Language.
 * @param int    $most How many.
 * @return array[] original, translation and likeness (0 to 100), the closest first.
 */
function similar_sentences( $text, $code, $most = 3 ) {
	global $wpdb;
	if ( ! has_memory() ) {
		return array();
	}
	preg_match_all( '~[\pL\pN]{4,}~u', preg_replace( '~</?\d+/?>~', ' ', $text ), $words );
	$words = array_values( array_unique( $words[0] ) );
	usort(
		$words,
		static function ( $a, $b ) {
			return mb_strlen( $b ) <=> mb_strlen( $a );
		}
	);
	if ( ! $words ) {
		return array();
	}
	$table = table_of( 'memory' );
	$likes = array();
	foreach ( array_slice( $words, 0, 3 ) as $word ) {
		$likes[] = '%' . $wpdb->esc_like( $word ) . '%';
	}
	$in = implode( ' OR ', array_fill( 0, count( $likes ), 'original LIKE %s' ) );
	// phpcs:ignore WordPress.DB -- Our table, when somebody asks.
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT original, translation, print FROM $table WHERE language = %s AND ($in) ORDER BY updated DESC LIMIT 200", array_merge( array( $code ), $likes ) ) );
	$mine  = traits_of( $text );
	$print = fingerprint( Reader::escape( $text ) );
	$found = array();
	foreach ( $rows as $row ) {
		$score = $row->print === $print ? 0 : likeness( traits_of( $row->original ), $mine );
		if ( $score >= 0.4 ) {
			$found[] = array(
				'original'    => to_field( $row->original ),
				'translation' => to_field( $row->translation ),
				'likeness'    => (int) round( 100 * $score ),
			);
		}
	}
	usort(
		$found,
		static function ( $a, $b ) {
			return $b['likeness'] <=> $a['likeness'];
		}
	);
	return array_slice( $found, 0, $most );
}

/**
 * The glossary of a language.
 *
 * @param string $code Language, or empty for every one.
 * @return array[] id, word, language (empty: all of them), translation (empty: the word stays as it is), note. The longest words first.
 */
function glossary( $code = '' ) {
	global $wpdb;
	if ( ! has_memory() ) {
		return array();
	}
	$rows = wp_cache_get( 'glossary', 'openplug_translations' );
	if ( ! is_array( $rows ) ) {
		$rows = (array) $wpdb->get_results( 'SELECT id, word, language, translation, note FROM ' . table_of( 'words' ) . ' ORDER BY CHAR_LENGTH(word) DESC, word', ARRAY_A ); // phpcs:ignore WordPress.DB -- Our table, kept in the cache below.
		wp_cache_set( 'glossary', $rows, 'openplug_translations' );
	}
	$own = array();
	foreach ( $rows as $row ) {
		if ( '' === $code || '' === $row['language'] || $code === $row['language'] ) {
			$row['id'] = (int) $row['id'];
			$own[]     = $row;
		}
	}
	return $own;
}

/**
 * Writes a word of the glossary. The same word in the same language is there once.
 *
 * @param string $word        Word or name, as it is in the main language.
 * @param string $code        Language, or empty for all of them.
 * @param string $translation How it is always said. Empty: it is never translated.
 * @param string $note        When to use it, for who translates.
 * @return int|\WP_Error ID.
 */
function save_word( $word, $code, $translation, $note = '' ) {
	$done = save_words(
		array(
			array(
				'word'        => $word,
				'language'    => $code,
				'translation' => $translation,
				'note'        => $note,
			),
		)
	);
	return $done[0];
}

/**
 * Cleans a word of the glossary.
 *
 * @param array $row word, language, translation and note.
 * @return array|\WP_Error The same, or why it can't be kept.
 */
function clean_word( array $row ) {
	$row = array_map( 'strval', array_intersect_key( $row, array_flip( array( 'word', 'language', 'translation', 'note' ) ) ) ) + array(
		'word'        => '',
		'language'    => '',
		'translation' => '',
		'note'        => '',
	);
	foreach ( array(
		'word'        => 190,
		'translation' => 190,
		'note'        => 250,
	) as $name => $most ) {
		$row[ $name ] = mb_substr( trim( preg_replace( '~\s+~u', ' ', wp_strip_all_tags( wp_check_invalid_utf8( $row[ $name ] ) ) ) ), 0, $most );
	}
	if ( '' === $row['word'] ) {
		return new \WP_Error( 'openplug_word', __( 'Write a word. Nothing was saved.', 'openplug-translations' ) );
	}
	if ( '' !== $row['language'] && ! isset( other_languages()[ $row['language'] ] ) ) {
		return new \WP_Error( 'openplug_language', __( 'This language is not on the site. Nothing was saved.', 'openplug-translations' ) );
	}
	if ( '' === $row['language'] && '' !== $row['translation'] ) {
		return new \WP_Error( 'openplug_word', __( 'Choose the language of this translation. Only a word that is never translated can be for all of them.', 'openplug-translations' ) );
	}
	return $row;
}

/**
 * Writes many words of the glossary.
 *
 * @param array[] $rows Each with word, language, translation and note: see save_word().
 * @return array Same keys => ID, or a \WP_Error for those that can't be kept.
 */
function save_words( array $rows ) {
	global $wpdb;
	if ( ! has_memory() ) {
		maybe_install();
	}
	$have = array();
	foreach ( glossary() as $row ) {
		$have[ $row['language'] . ' ' . $row['word'] ] = $row['id'];
	}
	$done = array();
	foreach ( $rows as $key => $row ) {
		$row = clean_word( $row );
		if ( is_wp_error( $row ) ) {
			$done[ $key ] = $row;
			continue;
		}
		$name = $row['language'] . ' ' . $row['word'];
		$id   = isset( $have[ $name ] ) ? $have[ $name ] : 0;
		// phpcs:disable WordPress.DB -- Our table. The cache is emptied below.
		$fine = $id ? $wpdb->update( table_of( 'words' ), $row, array( 'id' => $id ) ) : $wpdb->insert( table_of( 'words' ), $row );
		$id   = $id ? $id : (int) $wpdb->insert_id;
		// phpcs:enable
		$have[ $name ] = $id;
		$done[ $key ]  = false === $fine ? save_failed() : $id;
	}
	wp_cache_delete( 'glossary', 'openplug_translations' );
	return $done;
}

/**
 * Takes a word out of the glossary. The translations written with it stay.
 *
 * @param int $id ID.
 * @return bool
 */
function delete_word( $id ) {
	global $wpdb;
	$done = $wpdb->delete( table_of( 'words' ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The cache is emptied below.
	wp_cache_delete( 'glossary', 'openplug_translations' );
	return (bool) $done;
}

/**
 * Whether a word is in a text, as a word and not as a piece of another. A capital letter makes no difference, unless the
 * word is all in capitals, such as IT.
 *
 * @param string $word Word.
 * @param string $text Text.
 * @return bool
 */
function has_word( $word, $text ) {
	$whole = mb_strlen( $word ) > 1 && mb_strtoupper( $word ) === $word;
	return (bool) preg_match( '~(?<![\pL\pN])' . preg_quote( $word, '~' ) . '(?![\pL\pN])~u' . ( $whole ? '' : 'i' ), $text );
}

/**
 * Words of the glossary that are in a sentence.
 *
 * @param string $text Sentence of the main language.
 * @param string $code Language.
 * @return array[] As glossary(). A word inside a longer one of the glossary is not repeated.
 */
function words_in( $text, $code ) {
	$found = array();
	$text  = preg_replace( '~</?\d+/?>~', '', $text );
	foreach ( glossary( $code ) as $word ) {
		if ( has_word( $word['word'], $text ) ) {
			$found[] = $word;
			$text    = preg_replace( '~(?<![\pL\pN])' . preg_quote( $word['word'], '~' ) . '(?![\pL\pN])~ui', ' ', $text );
		}
	}
	return $found;
}

/**
 * Words of the glossary that a translation does not follow. Only a warning: a verb or a plural can be right.
 *
 * @param string $text        Sentence of the main language.
 * @param string $translation Translation.
 * @param string $code        Language.
 * @return string[] What was expected.
 */
function forgotten_words( $text, $translation, $code ) {
	$forgotten = array();
	$plain     = preg_replace( '~</?\d+/?>~', '', $translation );
	foreach ( words_in( $text, $code ) as $word ) {
		$want = '' === $word['translation'] ? $word['word'] : $word['translation'];
		if ( false === mb_stripos( $plain, $want ) ) {
			$forgotten[] = $want;
		}
	}
	return $forgotten;
}

/**
 * The digits of any writing, as 0 to 9.
 *
 * @param string $text Text.
 * @return string
 */
function plain_digits( $text ) {
	return (string) preg_replace_callback(
		'~[\x{0660}-\x{0669}\x{06F0}-\x{06F9}\x{0966}-\x{096F}\x{09E6}-\x{09EF}\x{0E50}-\x{0E59}\x{FF10}-\x{FF19}]~u',
		static function ( $match ) {
			$code = ord( $match[0][0] ) & ( 2 === strlen( $match[0] ) ? 31 : 15 ); // mb_ord() is not on every server.
			for ( $i = 1; isset( $match[0][ $i ] ); $i++ ) {
				$code = $code << 6 | ord( $match[0][ $i ] ) & 63;
			}
			foreach ( array( 0xFF10, 0x0E50, 0x09E6, 0x0966, 0x06F0, 0x0660 ) as $zero ) {
				if ( $code >= $zero ) {
					return (string) ( $code - $zero );
				}
			}
			return $match[0];
		},
		$text
	);
}

/**
 * A number as it is written in any language: 1,299.00 and 1.299,00 and 1 299,00. Or a date, or a phone.
 */
const FIGURE = '\d{1,3}(?:[ \x{00A0}\x{202F}\x{2009}]\d{3})+(?!\d)(?:[.,]\d+)?|\d+(?:[.,:/\'’\x{2013}-]\d+)*';

/**
 * Emails and numbers of a sentence that its translation must have too: prices, years, phones, measures.
 *
 * What a language writes in another way is left out: small numbers, that can be words, 19th, 1990s, and the hours that
 * become 3 pm.
 *
 * @param string $text Sentence of the main language.
 * @return array[] shown, and either mail, or digits and groups (the digits between its points, without the zeros in front).
 */
function figures_of( $text ) {
	$found = array();
	$text  = preg_replace( array( '~</?\d+/?>~', '~&#?\w+;~', '~https?://\S+~i' ), ' ', plain_digits( (string) $text ) );
	$text  = (string) preg_replace_callback(
		'~[\w.+-]+@[\w-]+(?:\.[\w-]+)+~u',
		static function ( $match ) use ( &$found ) {
			$found[ mb_strtolower( $match[0] ) ] = array(
				'shown' => $match[0],
				'mail'  => mb_strtolower( $match[0] ),
			);
			return ' ';
		},
		$text
	);
	if ( ! preg_match_all( '~(' . FIGURE . ')(?!\d)(st|nd|rd|th|s)?(?!\pL)|(' . FIGURE . ')~u', $text, $all, PREG_SET_ORDER ) ) {
		return array_values( $found );
	}
	foreach ( $all as $match ) {
		$shown = isset( $match[3] ) && '' !== $match[3] ? $match[3] : $match[1];
		if ( ! empty( $match[2] ) || ( ctype_digit( $shown ) && (int) $shown <= 12 ) || preg_match( '~^(?:1[3-9]|2[0-4]):\d\d$~', $shown ) ) {
			continue;
		}
		$found[ $shown ] = array(
			'shown'  => $shown,
			'digits' => preg_replace( '~\D+~u', '', $shown ),
			'groups' => array_map(
				static function ( $group ) {
					$group = ltrim( $group, '0' );
					return '' === $group ? '0' : $group;
				},
				preg_split( '~\D+~u', $shown )
			),
		);
	}
	return array_values( $found );
}

/**
 * Emails and numbers of a sentence that are not in its translation. Only a warning: a measure can be another one there.
 * The editor does the same while somebody writes: see warn() in editor.js.
 *
 * @param string $text        Sentence of the main language.
 * @param string $translation Translation.
 * @return string[] As they are written in the original.
 */
function lost_figures( $text, $translation ) {
	$wanted = preg_match( '~[\p{Nd}@]~u', (string) $text ) ? figures_of( $text ) : array();
	if ( ! $wanted ) {
		return array();
	}
	$plain = preg_replace( '~</?\d+/?>~', ' ', plain_digits( (string) $translation ) );
	$small = mb_strtolower( $plain );
	preg_match_all( '~' . FIGURE . '~u', $plain, $all );
	$there = array();
	foreach ( $all[0] as $figure ) {
		$there[ 'd' . preg_replace( '~\D+~u', '', $figure ) ] = true;
		foreach ( preg_split( '~\D+~u', $figure ) as $group ) {
			$group                 = ltrim( $group, '0' );
			$there[ 'g' . ( '' === $group ? '0' : $group ) ] = true;
		}
	}
	$lost = array();
	foreach ( $wanted as $one ) {
		if ( isset( $one['mail'] ) ) {
			$is = false !== mb_strpos( $small, $one['mail'] );
		} else {
			$is = isset( $there[ 'd' . $one['digits'] ] );
			if ( ! $is ) {
				$is = true;
				foreach ( $one['groups'] as $group ) {
					$is = $is && isset( $there[ 'g' . $group ] ); // A date in another order.
				}
			}
		}
		if ( ! $is ) {
			$lost[] = $one['shown'];
		}
	}
	return $lost;
}

/**
 * Puts some words in place of others in a sentence. Links and styles stay where they are. What is looked for in small
 * letters is found with capitals too, and the new words take the capital letter of those they replace.
 *
 * @param string $text  Sentence, as in a field.
 * @param string $find  What to look for. In one piece: not across the border of a link.
 * @param string $with  What to write there.
 * @param bool   $whole Whether it must be a whole word, and not a piece of another.
 * @return string
 */
function replace_words( $text, $find, $with, $whole ) {
	$find = trim( $find );
	if ( '' === $find ) {
		return $text;
	}
	$small = mb_strtolower( $find ) === $find;
	$sign  = preg_replace( array( '~\s+~u', '~[\'’]~u' ), array( '[\\s\\x{00A0}]+', '[\'’]' ), preg_quote( $find, '~' ) );
	$sign  = '~' . ( $whole ? '(?<![\pL\pN])' : '' ) . $sign . ( $whole ? '(?![\pL\pN])' : '' ) . '~u' . ( $small ? 'i' : '' );
	$parts = preg_split( '~(</?\d+/?>)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	foreach ( $parts as $place => $part ) {
		if ( $place % 2 ) {
			continue; // A mark.
		}
		$new = preg_replace_callback(
			$sign,
			static function ( $match ) use ( $with, $small ) {
				$first = mb_substr( $match[0], 0, 1 );
				if ( ! $small || mb_strtolower( $first ) === $first || '' === $with ) {
					return $with;
				}
				return mb_strlen( $match[0] ) > 1 && mb_strtoupper( $match[0] ) === $match[0] ? mb_strtoupper( $with ) : mb_strtoupper( mb_substr( $with, 0, 1 ) ) . mb_substr( $with, 1 );
			},
			$part
		);
		$parts[ $place ] = null === $new ? $part : $new;
	}
	return implode( '', $parts );
}

/**
 * Puts some words in place of others in what the site remembers, so that the old ones don't come back on a new page.
 *
 * @param string   $code  Language.
 * @param array    $about find, with and whole: see replace_words().
 * @param int      $after ID of the last one looked at.
 * @param string[] $skip  Fingerprints of the sentences to leave as they are.
 * @return array{next:int,before:string[]} Where to go on from, or 0 at the end; and what was there, by fingerprint.
 */
function replace_in_memory( $code, array $about, $after = 0, array $skip = array() ) {
	global $wpdb;
	$done = array(
		'next'   => 0,
		'before' => array(),
	);
	if ( ! has_memory() ) {
		return $done;
	}
	$table = table_of( 'memory' );
	// phpcs:ignore WordPress.DB -- Our table, when somebody asks.
	$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, print, translation FROM $table WHERE language = %s AND id > %d ORDER BY id LIMIT 2000", $code, $after ) );
	$skip  = array_flip( $skip );
	foreach ( $rows as $row ) {
		$parts = isset( $skip[ $row->print ] ) ? array() : preg_split( '~(</?\d+/?>)~', $row->translation, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $parts as $place => $part ) {
			if ( 0 === $place % 2 ) {
				$parts[ $place ] = Reader::escape( replace_words( str_replace( array( '&lt;', '&gt;', '&amp;' ), array( '<', '>', '&' ), $part ), $about['find'], $about['with'], $about['whole'] ) );
			}
		}
		$new = implode( '', $parts );
		if ( $parts && $new !== $row->translation && '' !== trim( $new ) ) {
			$done['before'][ $row->print ] = $row->translation;
			$wpdb->update( $table, array( 'translation' => $new ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
		}
	}
	$done['next'] = 2000 === count( $rows ) ? (int) end( $rows )->id : 0;
	return $done;
}

/**
 * Writes back what the site remembered.
 *
 * @param string   $code Language.
 * @param string[] $was  Fingerprint => translation.
 */
function restore_memory( $code, array $was ) {
	global $wpdb;
	foreach ( has_memory() ? $was : array() as $print => $translation ) {
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
			table_of( 'memory' ),
			array( 'translation' => $translation ),
			array(
				'language' => $code,
				'print'    => (string) $print,
			)
		);
	}
}

/**
 * How to write in a language: how to address the reader, and what to know about the site.
 *
 * @param string $code Language.
 * @return array{tone:string,about:string} Tone: formal, informal, or empty.
 */
function style_of( $code ) {
	$all  = get_option( 'openplug_translations_style', array() );
	$all  = is_array( $all ) ? $all : array();
	$tone = isset( $all['tone'][ $code ] ) ? $all['tone'][ $code ] : '';
	return array(
		'tone'  => in_array( $tone, array( 'formal', 'informal' ), true ) ? $tone : '',
		'about' => isset( $all['about'] ) ? (string) $all['about'] : '',
	);
}

/**
 * Writes how to address the reader in some languages, or what the site is about.
 *
 * @param array       $tones Code => formal, informal or empty.
 * @param string|null $about What the site is about, or null to leave it.
 */
function save_style( array $tones, $about = null ) {
	$all = get_option( 'openplug_translations_style', array() );
	$all = is_array( $all ) ? $all : array();
	foreach ( $tones as $code => $tone ) {
		if ( isset( other_languages()[ $code ] ) && in_array( $tone, array( '', 'formal', 'informal' ), true ) ) {
			$all['tone'][ $code ] = $tone;
		}
	}
	if ( null !== $about ) {
		$all['about'] = mb_substr( trim( sanitize_textarea_field( $about ) ), 0, 1000 );
	}
	update_option( 'openplug_translations_style', $all, false );
}

/**
 * Keeps the version of a sentence that is about to be replaced. While somebody types, saving happens many times: only
 * the text there was before they began is kept.
 *
 * @param int      $original Original.
 * @param string   $code     Language.
 * @param array[]  $before   Sentences as they were: only those that change.
 */
function keep_versions( $original, $code, array $before ) {
	global $wpdb;
	$before = array_filter(
		$before,
		static function ( $sentence ) {
			return null !== $sentence['t'];
		}
	);
	if ( ! $before || ! has_memory() ) {
		return;
	}
	$table  = table_of( 'history' );
	$person = get_current_user_id();
	$prints = array_values( array_unique( array_column( $before, 'f' ) ) );
	$in     = implode( ',', array_fill( 0, count( $prints ), '%s' ) );
	// phpcs:disable WordPress.DB -- Our table.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, print, translation, person, created FROM $table WHERE original_id = %d AND language = %s AND print IN ($in) ORDER BY id DESC", array_merge( array( $original, $code ), $prints ) ) );
	$have = array();
	foreach ( $rows as $row ) {
		$have[ $row->print ][] = $row;
	}
	foreach ( $before as $sentence ) {
		$mine = isset( $have[ $sentence['f'] ] ) ? $have[ $sentence['f'] ] : array();
		if ( $mine && ( $mine[0]->translation === $sentence['t'] || ( (int) $mine[0]->person === $person && ! isset( $sentence['m'] ) && strtotime( $mine[0]->created . ' UTC' ) > time() - 10 * MINUTE_IN_SECONDS ) ) ) {
			continue;
		}
		$wpdb->insert(
			$table,
			array(
				'original_id' => (int) $original,
				'language'    => $code,
				'print'       => $sentence['f'],
				'translation' => $sentence['t'],
				'source'      => isset( $sentence['m'] ) ? (string) $sentence['m'] : '',
				'person'      => $person,
				'created'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		foreach ( array_slice( $mine, VERSIONS - 1 ) as $old ) {
			$wpdb->delete( $table, array( 'id' => $old->id ) );
		}
	}
	// phpcs:enable
}

/**
 * Earlier versions of a sentence.
 *
 * @param int    $original Original.
 * @param string $code     Language.
 * @param string $print    Fingerprint of the sentence.
 * @return array[] text, when (seconds since 1970), who. The last one first.
 */
function versions_of_sentence( $original, $code, $print ) {
	global $wpdb;
	if ( ! has_memory() ) {
		return array();
	}
	$list = array();
	// phpcs:ignore WordPress.DB -- Our table, when somebody asks.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT translation, person, created FROM ' . table_of( 'history' ) . ' WHERE original_id = %d AND language = %s AND print = %s ORDER BY id DESC LIMIT %d', $original, $code, $print, VERSIONS ) ) as $row ) {
		$person = $row->person ? get_userdata( (int) $row->person ) : null;
		$list[] = array(
			'text' => to_field( $row->translation ),
			'when' => strtotime( $row->created . ' UTC' ),
			'who'  => $person ? $person->display_name : '',
		);
	}
	return $list;
}

add_action(
	'deleted_post',
	static function ( $id ) {
		global $wpdb;
		if ( has_memory() ) {
			foreach ( array( 'history', 'tasks' ) as $name ) {
				$wpdb->delete( table_of( $name ), array( 'original_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}
);

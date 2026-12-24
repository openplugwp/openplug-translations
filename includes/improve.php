<?php
/**
 * Reading and correcting many translations together: the sentences a machine wrote and nobody has read, a word to put in
 * place of another everywhere, and the translations that don't follow the glossary.
 *
 * The sentences are inside the links, one list for each page: here they are read a few pages at a time, and every step
 * says where to go on from. What changes is always written by save_translation().
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Sentences shown together.
 */
const SHOWN = 50;

/**
 * The actions to read and correct translations.
 *
 * @param array $language See abilities.php.
 * @param array $page See abilities.php.
 * @return array[]
 */
function improve_actions( array $language, array $page ) {
	$after = array(
		'type'        => 'string',
		'description' => 'Where to go on from: the "after" of the answer before. Left out: from the beginning.',
	);
	$key   = array(
		'type'        => 'string',
		'description' => 'Key of the sentence, as given by read-page or by the lists here.',
	);
	return array(
		'list-sentences-to-read'  => array(
			'label'       => __( 'Sentences written by a machine, that nobody has read', 'openplug-translations' ),
			'description' => 'Lists the translations that came from a translation service, from an AI or from another page, and that no person has read yet. Show them to the person, then approve-sentences.',
			'capability'  => capability(),
			'input'       => array(
				'language' => $language,
				'after'    => $after,
			),
			'required'    => array( 'language' ),
			'returns'     => 'total (in this language), sentences: page, title, key, what, original, translation, by (service, ai or memory); after (empty at the end).',
			'run'         => static function ( $input ) {
				$known = known_code( $input['language'] );
				if ( is_wp_error( $known ) ) {
					return $known;
				}
				$found = find_to_improve( 'read', $input['language'], array(), isset( $input['after'] ) ? $input['after'] : '', 20 );
				return array(
					'total'     => count_unread( $input['language'] ),
					'sentences' => array_map( __NAMESPACE__ . '\\row_for_action', $found['rows'] ),
					'after'     => $found['after'],
				);
			},
		),
		'approve-sentences'       => array(
			'label'       => __( 'Approve or correct sentences', 'openplug-translations' ),
			'told'        => __( 'Sentences approved or corrected', 'openplug-translations' ),
			'description' => 'Says that somebody has read these translations and that they are right, or corrects them. Only a person can say so: do it when they asked for it. Pages already online keep their old text until they are published again with save-translation.',
			'kind'        => 'change',
			'capability'  => capability(),
			'input'       => array(
				'language'  => $language,
				'sentences' => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => 500,
					'items'    => array(
						'type'                 => 'object',
						'properties'           => array(
							'page'        => $page,
							'key'         => $key,
							'translation' => array(
								'type'        => 'string',
								'description' => 'The corrected text, with its marks. Left out: it is right as it is.',
							),
						),
						'required'             => array( 'page', 'key' ),
						'additionalProperties' => false,
					),
				),
			),
			'required'    => array( 'language', 'sentences' ),
			'returns'     => 'saved, problems, and undo, that brings back the texts that were corrected.',
			'run'         => __NAMESPACE__ . '\\act_approve',
		),
		'replace-in-translations' => array(
			'label'       => __( 'Find and replace in all the translations', 'openplug-translations' ),
			'told'        => __( 'Words replaced in the translations', 'openplug-translations' ),
			'description' => 'Puts some words in place of others in every translation of a language: pages, categories and texts of the site. The originals are not touched. Use preview first, and show the person what changes. On a large site it takes more than one call: when the answer has "after", call it again with that "after" and that "token".',
			'kind'        => 'change',
			'input'       => array(
				'language' => $language,
				'find'     => array(
					'type'        => 'string',
					'minLength'   => 1,
					'description' => 'In small letters it finds capitals too, and keeps them.',
				),
				'with'     => array( 'type' => 'string' ),
				'whole'    => array(
					'type'        => 'boolean',
					'description' => 'true (default): only whole words. false: also inside longer words.',
				),
				'online'   => array(
					'type'        => 'boolean',
					'description' => 'true (default): pages online are updated now, when nothing else is waiting on them. false: they wait until somebody updates them.',
				),
				'leave'    => array(
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
					'description' => 'IDs of changes, as given by the preview, that the person does not want.',
				),
				'preview'  => array(
					'type'        => 'boolean',
					'description' => 'true: says what would change, and changes nothing.',
				),
				'after'    => $after,
				'token'    => array( 'type' => 'string' ),
			),
			'required'    => array( 'language', 'find', 'with' ),
			'returns'     => 'With preview: changes (id, page, title, before, after_change) and after. Otherwise: changed (how many so far), waiting (pages that somebody has to update), problems, after, token, and undo.',
			'example'     => array(
				'language' => 'en',
				'find'     => 'estimate',
				'with'     => 'quote',
				'preview'  => true,
			),
			'run'         => __NAMESPACE__ . '\\act_replace',
		),
		'undo-replacement'        => array(
			'label'       => __( 'Undo a find and replace', 'openplug-translations' ),
			'told'        => __( 'Words of before put back', 'openplug-translations' ),
			'description' => 'Brings back the texts that replace-in-translations changed, within one day. Those that somebody changed again since then stay as they are.',
			'kind'        => 'change',
			'input'       => array( 'token' => array( 'type' => 'string' ) ),
			'required'    => array( 'token' ),
			'returns'     => 'back (how many texts), finished (false: call it again to go on).',
			'run'         => static function ( $input ) {
				return undo_replacement( $input['token'], 20 );
			},
		),
		'find-ignored-words'      => array(
			'label'       => __( 'Translations that do not follow the glossary', 'openplug-translations' ),
			'description' => 'Lists the translations where a word of the glossary is in the original and its translation is not there. Another form of the word, such as a plural or a verb, can be right: look at each one. Correct them with approve-sentences, and those with page 0 with save-site-texts.',
			'input'       => array(
				'language' => $language,
				'word'     => array(
					'type'        => 'string',
					'description' => 'Only for this word of the glossary.',
				),
				'after'    => $after,
			),
			'required'    => array( 'language' ),
			'returns'     => 'sentences: page (0 for a text of the site or a category), title, key, what, original, translation, expected (words that are not there); after (empty at the end).',
			'run'         => static function ( $input ) {
				$known = known_code( $input['language'] );
				if ( is_wp_error( $known ) ) {
					return $known;
				}
				$word = 0;
				foreach ( isset( $input['word'] ) ? glossary( $input['language'] ) : array() as $row ) {
					$word = $row['word'] === $input['word'] ? $row['id'] : $word;
				}
				if ( isset( $input['word'] ) && ! $word ) {
					return new \WP_Error( 'openplug_word', 'This word is not in the glossary of this language. Look at read-glossary.', array( 'status' => 404 ) );
				}
				$found = find_to_improve( 'words', $input['language'], array( 'word' => $word ), isset( $input['after'] ) ? $input['after'] : '', 20 );
				return array(
					'sentences' => array_map( __NAMESPACE__ . '\\row_for_action', $found['rows'] ),
					'after'     => $found['after'],
				);
			},
		),
		'find-different-figures'  => array(
			'label'       => __( 'Translations with other numbers than the original', 'openplug-translations' ),
			'description' => 'Lists the translations where a price, a year, a phone, another number or an email of the original is not there. A measure or an address of that country can be right: look at each one, and never guess a number. Correct them with approve-sentences, and those with page 0 with save-site-texts.',
			'capability'  => capability(),
			'input'       => array(
				'language' => $language,
				'after'    => $after,
			),
			'required'    => array( 'language' ),
			'returns'     => 'sentences: page (0 for a text of the site or a category), title, key, what, original, translation, expected (as written in the original); after (empty at the end).',
			'run'         => static function ( $input ) {
				$known = known_code( $input['language'] );
				if ( is_wp_error( $known ) ) {
					return $known;
				}
				$found = find_to_improve( 'figures', $input['language'], array(), isset( $input['after'] ) ? $input['after'] : '', 20 );
				return array(
					'sentences' => array_map( __NAMESPACE__ . '\\row_for_action', $found['rows'] ),
					'after'     => $found['after'],
				);
			},
		),
		'earlier-versions'        => array(
			'label'       => __( 'Earlier versions of a sentence', 'openplug-translations' ),
			'description' => 'Gives how a sentence was translated before, and what visitors read while a newer text is waiting. To bring one back, send it with write-pages and replace: true.',
			'capability'  => capability(),
			'input'       => array(
				'page'     => $page,
				'language' => $language,
				'key'      => $key,
			),
			'required'    => array( 'page', 'language', 'key' ),
			'returns'     => 'versions: text, when, who (the last one first); online: what visitors read, or null when it is the text of now.',
			'run'         => static function ( $input ) {
				$original = check_original( $input['page'], $input['language'] );
				if ( is_wp_error( $original ) ) {
					return $original;
				}
				if ( ! can_translate( $original, $input['language'] ) ) {
					return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate this page.', 'openplug-translations' ), array( 'status' => 403 ) );
				}
				$answer = earlier_versions( $original->ID, $input['language'], $input['key'] );
				foreach ( $answer['versions'] as $number => $version ) {
					$answer['versions'][ $number ]['when'] = gmdate( 'c', $version['when'] );
				}
				return $answer;
			},
		),
	);
}

/**
 * A sentence found, for an action.
 *
 * @param array $row See find_to_improve().
 * @return array
 */
function row_for_action( array $row ) {
	$id = str_replace( array( 'site:', 'term:' ), array( 'texts:', 'terms:' ), substr( $row['id'], 0, 5 ) ) . substr( $row['id'], 5 ); // As save-site-texts calls it.
	return array(
		'page'        => $row['page'],
		'title'       => $row['title'],
		'key'         => $row['page'] ? $row['key'] : $id,
		'what'        => $row['label'],
		'original'    => $row['original'],
		'translation' => $row['translation'],
	) + ( empty( $row['forgotten'] ) ? array( 'by' => $row['by'] ) : array( 'expected' => $row['forgotten'] ) );
}

/**
 * Action: approves or corrects sentences.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_approve( array $input ) {
	$known = known_code( $input['language'] );
	if ( is_wp_error( $known ) ) {
		return $known;
	}
	$pages    = array();
	$problems = array();
	$undo     = array();
	$saved    = 0;
	foreach ( $input['sentences'] as $sentence ) {
		$pages[ $sentence['page'] ][ $sentence['key'] ] = isset( $sentence['translation'] ) ? $sentence['translation'] : null;
	}
	foreach ( $pages as $id => $texts ) {
		$open = open_for_action(
			array(
				'page'     => $id,
				'language' => $input['language'],
			)
		);
		if ( is_wp_error( $open ) ) {
			$problems[] = $id . ': ' . $open->get_error_message();
			continue;
		}
		$before = array_column( $open['sentences'], 'translation', 'key' );
		foreach ( $texts as $key => $text ) {
			if ( ! isset( $before[ $key ] ) || '' === ( null === $text ? $before[ $key ] : trim( $text ) ) ) {
				$problems[] = $id . ', ' . $key . ': there is no such sentence, or it has no translation.';
				unset( $texts[ $key ] );
			} else {
				$texts[ $key ] = null === $text ? $before[ $key ] : $text;
			}
		}
		$done = $texts ? save_translation( $id, $input['language'], $texts, array( 'checked' => array_keys( $texts ) ) ) : null;
		if ( is_wp_error( $done ) ) {
			$problems[] = $id . ': ' . $done->get_error_message();
			continue;
		}
		$saved += count( $texts );
		foreach ( $texts as $key => $text ) {
			if ( $text !== $before[ $key ] && '' !== $before[ $key ] ) {
				$undo[] = array(
					'page'        => $id,
					'key'         => (string) $key,
					'translation' => $before[ $key ],
				);
			}
		}
	}
	return array(
		'saved'    => $saved,
		'problems' => $problems,
		'undo'     => $undo ? array(
			'action' => 'openplug-translations/approve-sentences',
			'input'  => array(
				'language'  => $input['language'],
				'sentences' => $undo,
			),
		) : null,
	);
}

/**
 * Action: finds and replaces.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_replace( array $input ) {
	$known = known_code( $input['language'] );
	if ( is_wp_error( $known ) ) {
		return $known;
	}
	$code  = $input['language'];
	$about = array(
		'find'  => trim( $input['find'] ),
		'with'  => trim( $input['with'] ),
		'whole' => ! isset( $input['whole'] ) || $input['whole'],
	);
	$wrong = check_replacement( $about );
	if ( $wrong ) {
		return $wrong;
	}
	$after = isset( $input['after'] ) ? $input['after'] : '';
	if ( ! empty( $input['preview'] ) ) {
		$found   = find_to_improve( 'replace', $code, $about, $after, 20 );
		$changes = array();
		foreach ( $found['rows'] as $row ) {
			$changes[] = array(
				'id'           => $row['id'],
				'page'         => $row['page'],
				'title'        => $row['title'],
				'before'       => $row['translation'],
				'after_change' => $row['new'],
			);
		}
		return array(
			'preview' => true,
			'changes' => $changes,
			'after'   => $found['after'],
		);
	}
	$token = isset( $input['token'] ) ? $input['token'] : '';
	$leave = isset( $input['leave'] ) ? $input['leave'] : array();
	$until = microtime( true ) + 20;
	do {
		$found = find_to_improve( 'replace', $code, $about, $after, max( 1, $until - microtime( true ) ) );
		$items = array_diff_key( array_column( $found['rows'], 'mark', 'id' ), array_flip( $leave ) );
		$done  = apply_replacement( $token, $code, $about, $items, array_intersect( $leave, array_column( $found['rows'], 'id' ) ), ! isset( $input['online'] ) || $input['online'], 60 );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$token = $done['token'];
		if ( $done['left'] ) {
			break; // The same place again: what is already replaced is not found any more.
		}
		$after = $found['after'];
	} while ( '' !== $after && microtime( true ) < $until );
	$whole = '' === $after && ! $done['left'];
	while ( $whole && finish_replacement( $token ) ) {
		continue;
	}
	$record = read_replacement( $token );
	return array(
		'changed'  => $record['count'],
		'waiting'  => count( $record['waiting'] ),
		'problems' => $record['problems'],
		'after'    => $whole ? '' : ( '' === $after ? '0.0' : $after ),
		'token'    => $token,
		'undo'     => $record['count'] ? array(
			'action' => 'openplug-translations/undo-replacement',
			'input'  => array( 'token' => $token ),
		) : null,
	);
}

/**
 * What the script of the tab needs.
 *
 * @return array
 */
function improve_words() {
	return array(
		'url'      => admin_url( 'admin-ajax.php' ),
		'nonce'    => wp_create_nonce( 'openplug_translations_improve' ),
		'saving'   => __( 'Saving…', 'openplug-translations' ),
		'saved'    => __( 'Saved.', 'openplug-translations' ),
		'read'     => __( 'Read.', 'openplug-translations' ),
		'fine'     => __( 'Noted: it is right like this.', 'openplug-translations' ),
		'failed'   => __( 'The site did not answer. Your text is still here: try again in a moment.', 'openplug-translations' ),
		'old'      => __( 'This page has been open for too long. Load it again: what you see as saved is saved.', 'openplug-translations' ),
		'other'    => __( 'Somebody else has changed this one in the meantime. This is their text: approve it, or correct it.', 'openplug-translations' ),
		'approve'  => __( 'It is right', 'openplug-translations' ),
		'correct'  => __( 'Save the correction', 'openplug-translations' ),
		'whole'    => __( 'Every sentence of this page is read.', 'openplug-translations' ),
		'publish'  => __( 'Publish this page', 'openplug-translations' ),
		'update'   => __( 'Update this page', 'openplug-translations' ),
		/* translators: 1: pages looked at, 2: all pages. */
		'looking'  => __( 'Looking: %1$s of %2$s pages…', 'openplug-translations' ),
		/* translators: 1: changes chosen, 2: all changes. */
		'chosen'   => __( '%1$s of %2$s changes chosen', 'openplug-translations' ),
		/* translators: 1: texts replaced, 2: all of them. */
		'doing'    => __( 'Replacing: %1$s of %2$s… Keep this page open.', 'openplug-translations' ),
		'memory'   => __( 'Almost done: what the site remembers follows too…', 'openplug-translations' ),
		'stopped'  => __( 'It stopped before the end. What is replaced is saved. Press the button again to go on.', 'openplug-translations' ),
		'nothing'  => __( 'Choose at least one change.', 'openplug-translations' ),
		'finished' => __( 'This group is finished.', 'openplug-translations' ),
	);
}

/**
 * Keys of some sentences, as the editor and the Page call them.
 *
 * @param array $sentences Sentences as we keep them.
 * @return string[] Number => key.
 */
function sentence_keys( array $sentences ) {
	$count = array();
	$keys  = array();
	foreach ( $sentences as $number => $sentence ) {
		$print           = $sentence['f'];
		$count[ $print ] = isset( $count[ $print ] ) ? $count[ $print ] + 1 : 1;
		$keys[ $number ] = $print . '-' . $count[ $print ];
	}
	return $keys;
}

/**
 * Sentences to read in a language.
 *
 * @param string $code Language.
 * @return int
 */
function count_unread( $code ) {
	global $wpdb;
	$table = links_table();
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(l.unread) FROM $table l JOIN {$wpdb->posts} t ON t.ID = l.object_id AND t.post_status NOT IN ('trash', 'auto-draft') WHERE l.kind = 'post' AND l.mode = 'follows' AND l.language = %s", $code ) ); // phpcs:ignore WordPress.DB -- Our table, in the dashboard only.
}

/**
 * SQL that leaves out the pages where some words can't be. It can let too many through: each sentence is looked at.
 *
 * @param string[] $texts Any of them is enough.
 * @return string
 */
function likely_sql( array $texts ) {
	global $wpdb;
	$any = array();
	foreach ( count( $texts ) > 30 ? array() : $texts as $text ) {
		$parts = array_filter( preg_split( '~[\s\x{00A0}\'’"&<>\\\\/]+~u', $text ), 'strlen' );
		$any[] = $parts ? $wpdb->prepare( 'l.sentences LIKE %s', '%' . implode( '%', array_map( array( $wpdb, 'esc_like' ), $parts ) ) . '%' ) : '1 = 1';
	}
	return $any ? ' AND ( ' . implode( ' OR ', $any ) . ' )' : '';
}

/**
 * Looks for sentences in all the translations of a language, for a few seconds.
 *
 * @param string $job     read (written by a machine, and nobody has read them), replace (with some words in them) or words (they don't follow the glossary).
 * @param string $code    Language.
 * @param array  $about   For replace: find, with and whole. For words: word, the ID of the only one to look at, or 0.
 * @param string $after   Where to begin: the "after" of the answer before, or empty.
 * @param float  $seconds How long to look.
 * @return array rows (id, page, title, key, label, marks, original, translation, by, before: the sentence above it; for replace also new and mark; for words also forgotten and better), after (empty at the end), done and total (pages looked at).
 */
function find_to_improve( $job, $code, array $about, $after, $seconds = 4 ) {
	global $wpdb;
	$words = array();
	if ( 'words' === $job ) {
		foreach ( glossary( $code ) as $word ) {
			if ( empty( $about['word'] ) || $word['id'] === (int) $about['word'] ) {
				$words[] = $word;
			}
		}
	}
	$take  = static function ( $original, $translation, $sentence ) use ( $job, $code, $about, $words ) {
		if ( 'read' === $job ) {
			return $sentence && isset( $sentence['m'] ) && ! isset( $sentence['w'] ) ? array() : null;
		}
		if ( 'replace' === $job ) {
			$new = replace_words( $translation, $about['find'], $about['with'], $about['whole'] );
			return $new === $translation || '' === trim( preg_replace( '~</?\d+/?>~', '', $new ) ) ? null : array(
				'new'  => $new,
				'mark' => substr( md5( $translation ), 0, 8 ),
			);
		}
		if ( 'figures' === $job ) {
			$lost = lost_figures( $original, $translation );
			return ! $lost || is_fine( $code, $original, $translation, $lost ) ? null : array(
				'forgotten' => $lost,
				'better'    => '',
			);
		}
		$forgotten = forgotten_words( $original, $translation, $code );
		if ( ! $forgotten || is_fine( $code, $original, $translation, $forgotten ) ) {
			return null;
		}
		$better = $translation;
		$ours   = false;
		foreach ( $words as $word ) {
			$want = '' === $word['translation'] ? $word['word'] : $word['translation'];
			if ( in_array( $want, $forgotten, true ) && has_word( $word['word'], $original ) ) {
				$ours   = true;
				$better = replace_words( $better, mb_strtolower( $word['word'] ), $want, true ); // The word of the original, left there.
			}
		}
		return $ours ? array(
			'forgotten' => $forgotten,
			'better'    => $better === $translation ? '' : $better,
		) : null;
	};
	$table = links_table();
	$where = $wpdb->prepare( "l.kind = 'post' AND l.mode = 'follows' AND l.language = %s", $code );
	$found = array(
		'rows'  => array(),
		'after' => '',
		'done'  => 0,
		'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table l WHERE $where" ), // phpcs:ignore WordPress.DB -- Prepared above.
	);
	if ( 'words' === $job && ! $words ) {
		return $found;
	}
	$types = translatable_types();
	if ( 'read' === $job ) {
		$likely = ' AND l.unread > 0';
	} else {
		$likely = 'figures' === $job ? '' : likely_sql( 'replace' === $job ? array( $about['find'] ) : array_column( $words, 'word' ) );
	}
	if ( '' === $after && 'read' !== $job && current_user_can( 'manage_options' ) ) {
		$found['rows'] = find_in_site( $code, $take );
	}
	$until               = microtime( true ) + $seconds;
	list( $from, $skip ) = array_map( 'intval', explode( '.', ( '' === $after ? '0' : $after ) . '.0' ) );
	while ( $types ) {
		$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB -- Our table, when somebody looks. The pieces are prepared.
		$links = (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.id, l.original_id, l.sentences FROM $table l JOIN {$wpdb->posts} p ON p.ID = l.original_id AND p.post_status NOT IN ('trash', 'auto-draft') AND p.post_type IN ($in) JOIN {$wpdb->posts} t ON t.ID = l.object_id AND t.post_status NOT IN ('trash', 'auto-draft') WHERE $where$likely AND l.id >= %d ORDER BY l.id LIMIT 20", array_merge( array_values( $types ), array( $from ) ) ) );
		$ids   = array_map( 'intval', wp_list_pluck( $links, 'original_id' ) );
		_prime_post_caches( $ids );
		prime( $ids );
		foreach ( $links as $link ) {
			$first = (int) $link->id === $from ? $skip : 0;
			$from  = (int) $link->id;
			$skip  = $first;
			$post  = get_post( (int) $link->original_id );
			$list  = $post && can_translate( $post, $code ) ? json_decode( (string) $link->sentences, true ) : array();
			$rows  = array();
			foreach ( sentence_keys( is_array( $list ) ? $list : array() ) as $number => $key ) {
				if ( $number < $first || null === $list[ $number ]['t'] ) {
					continue;
				}
				if ( count( $found['rows'] ) + count( $rows ) >= SHOWN ) {
					$found['after'] = $from . '.' . $number;
					break;
				}
				$original    = to_field( $list[ $number ]['o'] );
				$translation = to_field( $list[ $number ]['t'] );
				$more        = $take( $original, $translation, $list[ $number ] );
				if ( null !== $more ) {
					$rows[ $key ] = $more + array(
						'id'          => $post->ID . ':' . $key,
						'page'        => $post->ID,
						'title'       => post_name( $post ),
						'key'         => $key,
						'original'    => $original,
						'translation' => $translation,
						'by'          => isset( $list[ $number ]['m'] ) ? ( is_string( $list[ $number ]['m'] ) ? $list[ $number ]['m'] : 'service' ) : '',
						'before'      => $number && isset( $list[ $number - 1 ] ) ? preg_replace( '~</?\d+/?>~', '', to_field( $list[ $number - 1 ]['o'] ) ) : '',
					);
				}
			}
			$found['rows'] = array_merge( $found['rows'], $rows ? dress_rows( $rows, $post ) : array() );
			if ( '' !== $found['after'] ) {
				break 2;
			}
			++$from;
			$skip = 0;
			if ( microtime( true ) > $until ) {
				$found['after'] = $from . '.0';
				break 2;
			}
		}
		if ( count( $links ) < 20 ) {
			break;
		}
	}
	$found['done'] = '' === $found['after'] ? $found['total'] : (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table l WHERE $where AND l.id < %d", $from ) ); // phpcs:ignore WordPress.DB -- As above.
	return $found;
}

/**
 * Adds to some sentences of a page what they are, and their links and styles. Those that are not on the page any more go away.
 *
 * @param array[]  $rows Key => sentence.
 * @param \WP_Post $post Original.
 * @return array[]
 */
function dress_rows( array $rows, $post ) {
	$dressed = array();
	foreach ( Page::of( $post )->units() as $unit ) {
		if ( isset( $rows[ $unit->key ] ) ) {
			$dressed[] = $rows[ $unit->key ] + array(
				'label' => describe_unit( $unit ),
				'marks' => $unit->marks,
			);
		}
	}
	return $dressed;
}

/**
 * Looks in the texts of every page: name of the site, menus, words of the theme, categories and tags.
 *
 * @param string   $code Language.
 * @param callable $take See find_to_improve().
 * @return array[]
 */
function find_in_site( $code, $take ) {
	global $wpdb;
	$lines = array();
	foreach ( site_texts( $code ) as $text ) {
		$lines[ 'site:' . $text['place'] . ':' . fingerprint( $text['original'] ) ] = array( $text['label'], 'page' === $text['place'] ? to_field( $text['original'] ) : $text['original'], typed_text( $text, $code ) );
	}
	$table = links_table();
	// phpcs:ignore WordPress.DB -- Our table, when somebody looks.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT l.original_id, o.name AS original, n.name AS translation, x.taxonomy FROM $table l JOIN {$wpdb->terms} o ON o.term_id = l.original_id JOIN {$wpdb->terms} n ON n.term_id = l.object_id JOIN {$wpdb->term_taxonomy} x ON x.term_id = l.object_id WHERE l.kind = 'term' AND l.language = %s", $code ) ) as $term ) {
		$taxonomy = get_taxonomy( $term->taxonomy );
		if ( $taxonomy && current_user_can( $taxonomy->cap->edit_terms ) ) {
			$lines[ 'term:' . $term->original_id ] = array( $taxonomy->labels->singular_name, wp_specialchars_decode( $term->original, ENT_QUOTES ), wp_specialchars_decode( $term->translation, ENT_QUOTES ) );
		}
	}
	$rows = array();
	foreach ( $lines as $id => $line ) {
		$more = '' === $line[2] ? null : $take( $line[1], $line[2], null );
		if ( null !== $more ) {
			$rows[] = $more + array(
				'id'          => $id,
				'page'        => 0,
				'title'       => __( 'On every page', 'openplug-translations' ),
				'key'         => '',
				'label'       => $line[0],
				'marks'       => array(),
				'original'    => $line[1],
				'translation' => $line[2],
				'by'          => '',
				'before'      => '',
			);
		}
	}
	return $rows;
}

/**
 * The text there is now, for a sentence or a text of the site.
 *
 * @param string $id   As in find_to_improve().
 * @param string $code Language.
 * @return string|null Null when it is not there any more.
 */
function text_now( $id, $code ) {
	list( $kind, $rest ) = explode( ':', $id . ':', 2 );
	$rest                = rtrim( $rest, ':' );
	if ( 'term' === $kind ) {
		$own = get_term( version_in( (int) $rest, $code, 'term' ) );
		return $own instanceof \WP_Term ? wp_specialchars_decode( $own->name, ENT_QUOTES ) : null;
	}
	if ( 'site' === $kind ) {
		foreach ( site_texts( $code ) as $text ) {
			if ( $rest === $text['place'] . ':' . fingerprint( $text['original'] ) ) {
				return typed_text( $text, $code );
			}
		}
		return null;
	}
	$link = read_link( (int) $kind, $code );
	foreach ( $link ? sentence_keys( $link['sentences'] ) : array() as $number => $key ) {
		if ( $key === $rest ) {
			return to_field( $link['sentences'][ $number ]['t'] );
		}
	}
	return null;
}

/**
 * Saves one text that was read or corrected.
 *
 * @param string $id   As in find_to_improve().
 * @param string $code Language.
 * @param string $text Text.
 * @param string $seen Text the person had in front.
 * @return array|\WP_Error As save_translation(). For a text of the site, empty.
 */
function save_one( $id, $code, $text, $seen ) {
	if ( '' === trim( $text ) ) {
		return new \WP_Error( 'openplug_empty', __( 'Write a translation. Nothing was saved.', 'openplug-translations' ) );
	}
	if ( preg_match( '~^(\d+):([0-9a-f]{16}-\d+)$~', $id, $match ) ) {
		return save_translation(
			(int) $match[1],
			$code,
			array( $match[2] => $text ),
			array(
				'checked' => array( $match[2] ),
				'seen'    => array( $match[2] => $seen ),
			)
		);
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to change the texts of the site. Nothing was saved.', 'openplug-translations' ) );
	}
	if ( 0 === strpos( $id, 'term:' ) ) {
		$done = save_term( (int) substr( $id, 5 ), $code, array( 'name' => $text ) );
		return is_wp_error( $done ) ? $done : array();
	}
	save_site_texts( array( substr( $id, 5 ) => $text ), $code );
	return array();
}

/**
 * Whether some words can be put in place of others.
 *
 * @param array $about find, with and whole.
 * @return \WP_Error|null Null when they can.
 */
function check_replacement( array $about ) {
	if ( '' === $about['find'] ) {
		return new \WP_Error( 'openplug_find', __( 'Write what to look for. Nothing was changed.', 'openplug-translations' ) );
	}
	if ( $about['find'] === $about['with'] ) {
		return new \WP_Error( 'openplug_find', __( 'The two texts are the same: there is nothing to replace.', 'openplug-translations' ) );
	}
	if ( preg_match( '~</?\d+/?>~', $about['find'] . $about['with'] ) ) {
		return new \WP_Error( 'openplug_find', __( 'Marks such as <1> can’t be replaced here. Nothing was changed.', 'openplug-translations' ) );
	}
	return null;
}

/**
 * What was replaced, to undo it for a day.
 *
 * @param string $token Name of the replacement.
 * @return array|null code, find, with, whole, person, parts (how many pieces hold the old texts), count, waiting (pages to update), problems, skip (fingerprints left as they were) and memory (where to go on in what the site remembers, or -1 at the end).
 */
function read_replacement( $token ) {
	$record = preg_match( '~^[A-Za-z0-9]{12}$~', (string) $token ) ? get_transient( 'openplug_translations_replaced_' . $token ) : null;
	return is_array( $record ) && get_current_user_id() === $record['person'] ? $record : null;
}

/**
 * Keeps what was replaced.
 *
 * @param string     $token  Name of the replacement.
 * @param array      $record See read_replacement().
 * @param array|null $part   A new piece with the old texts.
 */
function write_replacement( $token, array $record, $part = null ) {
	if ( $part ) {
		++$record['parts'];
		set_transient( 'openplug_translations_replaced_' . $token . '_' . $record['parts'], $part, DAY_IN_SECONDS );
	}
	set_transient( 'openplug_translations_replaced_' . $token, $record, DAY_IN_SECONDS );
}

/**
 * Replaces in the texts the person chose.
 *
 * @param string   $token   Name of the replacement, or empty to begin one.
 * @param string   $code    Language.
 * @param array    $about   find, with and whole.
 * @param string[] $items   ID => mark of the text in the preview: if it is another now, it stays.
 * @param string[] $leave   IDs the person took away.
 * @param bool     $online  Whether pages online are updated now.
 * @param float    $seconds How long to work.
 * @return array|\WP_Error token, changed (in this step), left (IDs still to do).
 */
function apply_replacement( $token, $code, array $about, array $items, array $leave, $online, $seconds ) {
	$record = '' === $token ? array(
		'code'     => $code,
		'person'   => get_current_user_id(),
		'parts'    => 0,
		'count'    => 0,
		'waiting'  => array(),
		'problems' => array(),
		'skip'     => array(),
		'memory'   => 0,
	) + $about : read_replacement( $token );
	if ( ! $record || $record['code'] !== $code || $record['find'] !== $about['find'] || $record['with'] !== $about['with'] ) {
		return new \WP_Error( 'openplug_token', __( 'Too much time has passed since you began. What was replaced is saved: look for the words again to go on.', 'openplug-translations' ) );
	}
	$token  = '' === $token ? wp_generate_password( 12, false ) : $token;
	$until  = microtime( true ) + $seconds;
	$part   = array();
	$groups = array();
	foreach ( $leave as $id ) {
		if ( preg_match( '~^\d+:([0-9a-f]{16})-~', $id, $match ) ) {
			$record['skip'][ $match[1] ] = $match[1];
		}
	}
	foreach ( $items as $id => $mark ) {
		$groups[ (int) $id ? (int) $id : $id ][ $id ] = $mark;
	}
	foreach ( $groups as $page => $marks ) {
		if ( microtime( true ) > $until ) {
			break;
		}
		$items = array_diff_key( $items, $marks );
		$texts = array();
		if ( is_int( $page ) ) {
			$link = read_link( $page, $code );
			foreach ( $link ? sentence_keys( $link['sentences'] ) : array() as $number => $key ) {
				$texts[ $page . ':' . $key ] = to_field( $link['sentences'][ $number ]['t'] );
			}
		} else {
			$texts[ $page ] = (string) text_now( $page, $code );
		}
		$changes = array();
		foreach ( $marks as $id => $mark ) {
			$was = isset( $texts[ $id ] ) ? $texts[ $id ] : '';
			$new = replace_words( $was, $about['find'], $about['with'], $about['whole'] );
			if ( '' !== $was && substr( md5( $was ), 0, 8 ) === $mark && $new !== $was ) {
				$changes[ $id ] = array( $was, $new );
			} else {
				$record['problems']['changed'] = __( 'Some texts were changed by somebody else in the meantime, and stay as they are.', 'openplug-translations' );
			}
		}
		if ( ! $changes ) {
			continue;
		}
		$done = write_changes( $page, $code, $changes, $online );
		if ( is_wp_error( $done ) ) {
			$name                        = is_int( $page ) && get_post( $page ) ? post_name( get_post( $page ) ) : $texts[ $page ];
			$record['problems'][ $page ] = $name . ': ' . $done->get_error_message();
			continue;
		}
		foreach ( $changes as $id => $change ) {
			$part[ $id ] = array( $change[0], $change[1], $done['updated'] );
		}
		$record['count'] += count( $changes );
		if ( $done['waiting'] ) {
			$record['waiting'][ $page ] = $page;
		}
	}
	write_replacement( $token, $record, $part );
	return array(
		'token'   => $token,
		'changed' => count( $part ),
		'left'    => array_map( 'strval', array_keys( $items ) ),
	);
}

/**
 * Writes some texts where only a word changes. What was to read or to look at stays so.
 *
 * @param int|string $page    Original, or the ID of a text of the site.
 * @param string     $code    Language.
 * @param array[]    $changes ID => the text there is, and the new one.
 * @param bool       $online  Whether the page is updated, when nothing else was waiting on it.
 * @return array|\WP_Error updated (visitors read it now) and waiting (somebody has to update the page).
 */
function write_changes( $page, $code, array $changes, $online ) {
	if ( ! is_int( $page ) ) {
		$done = save_one( $page, $code, $changes[ $page ][1], $changes[ $page ][0] );
		return is_wp_error( $done ) ? $done : array(
			'updated' => true,
			'waiting' => false,
		);
	}
	$typed = array();
	$seen  = array();
	foreach ( $changes as $id => $change ) {
		$key           = substr( strstr( $id, ':' ), 1 );
		$seen[ $key ]  = $change[0];
		$typed[ $key ] = $change[1];
	}
	$link   = read_link( $page, $code );
	$live   = $link && in_array( get_post_status( $link['object_id'] ), ONLINE, true );
	$update = $online && $live && ! $link['waiting'] && ! $link['missing'] && ! $link['unread'] && ! array_filter( array_column( $link['sentences'], 'm' ) );
	$done   = save_translation(
		$page,
		$code,
		$typed,
		array(
			'same'    => array_keys( $typed ),
			'seen'    => $seen,
			'publish' => $update,
		)
	);
	if ( is_wp_error( $done ) && ! is_kept( $done ) ) {
		return $done;
	}
	return array(
		'updated' => $update && ! is_wp_error( $done ),
		'waiting' => $live && ( ! $update || is_wp_error( $done ) ),
	);
}

/**
 * After the texts: what the site remembers follows too, a piece at a time.
 *
 * @param string $token Name of the replacement.
 * @return bool Whether there is more to do.
 */
function finish_replacement( $token ) {
	$record = read_replacement( $token );
	if ( ! $record || $record['memory'] < 0 ) {
		return false;
	}
	$done             = replace_in_memory( $record['code'], $record, $record['memory'], array_values( $record['skip'] ) );
	$record['memory'] = $done['next'] ? $done['next'] : -1;
	write_replacement( $token, $record, $done['before'] ? array( 'memory' => $done['before'] ) : null );
	return $record['memory'] > 0;
}

/**
 * Brings back the texts there were before a replacement. Those changed again since then stay.
 *
 * @param string $token   Name of the replacement.
 * @param float  $seconds How long to work.
 * @return array|\WP_Error back (how many texts) and finished.
 */
function undo_replacement( $token, $seconds ) {
	$record = read_replacement( $token );
	if ( ! $record ) {
		return new \WP_Error( 'openplug_token', __( 'This can’t be undone together any more. Each sentence still has its earlier versions, in the editor of its page. Nothing was changed.', 'openplug-translations' ) );
	}
	$until = microtime( true ) + $seconds;
	$code  = $record['code'];
	$back  = 0;
	while ( $record['parts'] > 0 && microtime( true ) < $until ) {
		$name = 'openplug_translations_replaced_' . $token . '_' . $record['parts'];
		$part = get_transient( $name );
		$part = is_array( $part ) ? $part : array();
		if ( isset( $part['memory'] ) ) {
			restore_memory( $code, $part['memory'] );
			$part = array();
		}
		$pages = array();
		foreach ( $part as $id => $change ) {
			$page                  = (int) $id ? (int) $id : $id;
			$pages[ $page ][ $id ] = $change;
		}
		foreach ( $pages as $page => $changes ) {
			$undo   = array();
			$online = false;
			$texts  = array();
			if ( is_int( $page ) ) {
				$link = read_link( $page, $code );
				foreach ( $link ? sentence_keys( $link['sentences'] ) : array() as $number => $key ) {
					$texts[ $page . ':' . $key ] = to_field( $link['sentences'][ $number ]['t'] );
				}
			} else {
				$texts[ $page ] = text_now( $page, $code );
			}
			foreach ( $changes as $id => $change ) {
				if ( isset( $texts[ $id ] ) && $texts[ $id ] === $change[1] ) {
					$undo[ $id ] = array( $change[1], $change[0] );
					$online      = $online || $change[2];
				}
			}
			if ( $undo && ! is_wp_error( write_changes( $page, $code, $undo, $online ) ) ) {
				$back += count( $undo );
			}
		}
		delete_transient( $name );
		--$record['parts'];
		write_replacement( $token, $record );
	}
	if ( ! $record['parts'] ) {
		delete_transient( 'openplug_translations_replaced_' . $token );
	}
	return array(
		'back'     => $back,
		'finished' => ! $record['parts'],
	);
}

/**
 * Prints the tab.
 */
function render_improve() {
	if ( ! is_active() ) {
		settings()->nothing( __( 'Add a language first', 'openplug-translations' ), __( 'Then the translations to read and to correct are here, from every page.', 'openplug-translations' ), rival() ? '' : first_step_url(), __( 'Add a language', 'openplug-translations' ) );
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show. Nothing is changed from here.
	$get   = static function ( $name ) {
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? trim( wp_check_invalid_utf8( wp_unslash( $_GET[ $name ] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only looked for, and escaped when printed.
	};
	// phpcs:enable
	$codes  = array_map( 'strval', array_keys( other_languages() ) );
	$unread = array_combine( $codes, array_map( __NAMESPACE__ . '\\count_unread', $codes ) );
	$code   = $get( 'to' );
	if ( ! in_array( $code, $codes, true ) ) {
		$code = (string) ( array_sum( $unread ) ? array_search( max( $unread ), $unread, true ) : $codes[0] );
	}
	$job = $get( 'job' );
	$job = in_array( $job, array( 'read', 'replace', 'words', 'figures' ), true ) ? $job : 'read';
	if ( count( $codes ) > 1 ) {
		echo '<nav class="openplug-improve-languages" aria-label="' . esc_attr__( 'Language', 'openplug-translations' ) . '">';
		foreach ( $codes as $one ) {
			$args = array(
				'to'  => $one,
				'job' => $job,
			);
			echo '<a class="openplug-pill" href="' . esc_url( settings()->url( 'improve', $args ) ) . '"' . ( $one === $code ? ' aria-current="true"' : '' ) . '>' . esc_html( language_name( $one ) ) . '</a>';
		}
		echo '</nav>';
	}
	$jobs = array(
		'read'    => array( __( 'To read', 'openplug-translations' ), __( 'Written by a machine, and nobody has read them', 'openplug-translations' ) ),
		'replace' => array( __( 'Find and replace', 'openplug-translations' ), __( 'A word in place of another, on every page', 'openplug-translations' ) ),
		'words'   => array( __( 'Words not followed', 'openplug-translations' ), __( 'Translations without the words of the glossary', 'openplug-translations' ) ),
		'figures' => array( __( 'Other numbers', 'openplug-translations' ), __( 'Prices, years, phones and emails that are not those of the original', 'openplug-translations' ) ),
	);
	echo '<nav class="openplug-jobs" aria-label="' . esc_attr__( 'What to do', 'openplug-translations' ) . '">';
	foreach ( $jobs as $name => $words ) {
		$args = array(
			'to'  => $code,
			'job' => $name,
		);
		echo '<a href="' . esc_url( settings()->url( 'improve', $args ) ) . '"' . ( $name === $job ? ' aria-current="page"' : '' ) . '><strong>' . esc_html( $words[0] ) . ( 'read' === $name && $unread[ $code ] ? ' <span class="openplug-number">' . esc_html( number_format_i18n( $unread[ $code ] ) ) . '</span>' : '' ) . '</strong><span>' . esc_html( $words[1] ) . '</span></a>';
	}
	echo '</nav>';
	if ( 'replace' === $job ) {
		$about = array(
			'find'  => $get( 'find' ),
			'with'  => $get( 'with' ),
			'whole' => '' === $get( 'find' ) || '' !== $get( 'whole' ),
		);
		render_replace( $code, $about, $get( 'after' ), $get( 'token' ), $get( 'done' ) );
		return;
	}
	$word = 'words' === $job ? absint( $get( 'word' ) ) : 0;
	if ( 'words' === $job && ! glossary( $code ) ) {
		settings()->nothing( __( 'The glossary is empty', 'openplug-translations' ), __( 'Say which words are never translated, or always in the same way: here you find the translations that don’t follow them.', 'openplug-translations' ), settings()->url( 'words' ), __( 'Open the glossary', 'openplug-translations' ) );
		return;
	}
	$found = find_to_improve( $job, $code, array( 'word' => $word ), $get( 'after' ) );
	if ( ! $found['rows'] && '' === $found['after'] ) {
		if ( '' !== $get( 'after' ) ) {
			settings()->nothing( __( 'You are at the end', 'openplug-translations' ), __( 'Those you left are at the beginning of the list.', 'openplug-translations' ), settings()->url( 'improve', array( 'to' => $code, 'job' => $job ) ), __( 'Back to the beginning', 'openplug-translations' ) );
		} elseif ( 'read' === $job ) {
			settings()->nothing( __( 'Nothing to read', 'openplug-translations' ), __( 'Every translation was written or read by a person. Those that a machine writes will be here.', 'openplug-translations' ) );
		} elseif ( 'figures' === $job ) {
			settings()->nothing( __( 'Numbers and emails are the same', 'openplug-translations' ), __( 'In every translation of this language. Small numbers and hours are not looked at, because they can be written in words.', 'openplug-translations' ) );
		} else {
			settings()->nothing( __( 'Every translation follows the glossary', 'openplug-translations' ), __( 'When a word changes, look here again.', 'openplug-translations' ) );
		}
		return;
	}
	if ( 'words' === $job && $word ) {
		foreach ( glossary( $code ) as $row ) {
			if ( $row['id'] === $word ) {
				/* translators: %s: a word. */
				echo '<p>' . esc_html( sprintf( __( 'Only for the word “%s”.', 'openplug-translations' ), $row['word'] ) ) . ' <a href="' . esc_url( settings()->url( 'improve', array( 'to' => $code, 'job' => 'words' ) ) ) . '">' . esc_html__( 'Look for all the words', 'openplug-translations' ) . '</a></p>';
			}
		}
	}
	echo '<div class="openplug-improve" data-job="' . esc_attr( $job ) . '" data-to="' . esc_attr( $code ) . '" data-word="' . (int) $word . '">';
	settings()->open_form( 'openplug_translations_improve_save' );
	echo '<input type="hidden" name="to" value="' . esc_attr( $code ) . '"><input type="hidden" name="job" value="' . esc_attr( $job ) . '"><p class="openplug-improve-keys hide-if-no-js"><kbd>Enter</kbd> ' . esc_html( 'read' === $job ? __( 'it is right, go to the next', 'openplug-translations' ) : __( 'save, go to the next', 'openplug-translations' ) ) . ' &nbsp; <kbd>Alt + ↓</kbd> ' . esc_html__( 'leave it, go to the next', 'openplug-translations' ) . ' &nbsp; <kbd>Alt + ↑</kbd> ' . esc_html__( 'the one before', 'openplug-translations' ) . '</p><div class="openplug-found">';
	render_found( $found['rows'], $job, $code );
	echo '</div><p class="hide-if-js"><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'openplug-translations' ) . '</button></p></form>';
	render_more( $found, array( 'to' => $code, 'job' => $job ) + ( $word ? array( 'word' => $word ) : array() ) );
	echo '</div>';
}

/**
 * Prints how to go on, when there is more.
 *
 * @param array $found As find_to_improve() answers.
 * @param array $args  Address of this list.
 */
function render_more( array $found, array $args ) {
	echo '<p class="openplug-looking" role="status"></p><p class="openplug-more"' . ( '' === $found['after'] ? ' hidden' : '' ) . '><a class="button" data-after="' . esc_attr( $found['after'] ) . '" data-done="' . (int) $found['done'] . '" data-total="' . (int) $found['total'] . '" href="' . esc_url( settings()->url( 'improve', array( 'after' => $found['after'] ) + $args ) ) . '">' . esc_html__( 'Show the next ones', 'openplug-translations' ) . '</a></p>';
}

/**
 * Prints the sentences found, page by page.
 *
 * @param array[] $rows As find_to_improve() answers.
 * @param string  $job  read, replace, words or figures.
 * @param string  $code Language.
 */
function render_found( array $rows, $job, $code ) {
	$main = main_language();
	$from = ' lang="' . esc_attr( hreflang( $main['code'] ) ) . '" dir="' . ( $main['rtl'] ? 'rtl' : 'ltr' ) . '"';
	$to   = ' lang="' . esc_attr( hreflang( $code ) ) . '" dir="' . ( language( $code )['rtl'] ? 'rtl' : 'ltr' ) . '"';
	$page = null;
	foreach ( $rows as $row ) {
		if ( $row['page'] !== $page ) {
			echo null === $page ? '' : '</section>';
			$page = $row['page'];
			echo '<section class="openplug-of-page" data-page="' . (int) $page . '"><h2>' . ( $page ? '<a href="' . esc_url( translate_url( $page, $code ) ) . '" title="' . esc_attr__( 'Open the whole page', 'openplug-translations' ) . '">' . esc_html( $row['title'] ) . '</a>' : esc_html( $row['title'] ) . ' <small>' . esc_html__( 'Visitors see it at once', 'openplug-translations' ) . '</small>' ) . '</h2>';
		}
		$field = 'openplug-' . str_replace( ':', '-', $row['id'] );
		if ( 'replace' === $job ) {
			// phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above and by word_changes().
			echo '<label class="openplug-change"><input type="checkbox" name="items[' . esc_attr( $row['id'] ) . ']" value="' . esc_attr( $row['mark'] ) . '" checked> <span><input type="hidden" name="shown[]" value="' . esc_attr( $row['id'] ) . '"><span class="openplug-changes"' . $to . '>' . change_html( $row['translation'], $row['new'] ) . '</span><small' . $from . '>' . esc_html( preg_replace( '~</?\d+/?>~', '', $row['original'] ) ) . '</small></span></label>';
			continue;
		}
		$marks = array();
		foreach ( $row['marks'] as $n => $mark ) {
			$marks[ $n ] = array(
				'kind' => mark_kind( $mark ),
				'pair' => $mark['pair'],
				'raw'  => $mark['raw'],
			);
		}
		// phpcs:disable WordPress.Security.EscapeOutput -- Escaped above and by show_sentence().
		echo '<div class="openplug-pair' . ( 'read' === $job ? ' is-auto' : '' ) . '" data-id="' . esc_attr( $row['id'] ) . '" data-key="' . esc_attr( $row['key'] ) . '"' . ( $marks ? ' data-marks="' . esc_attr( wp_json_encode( $marks ) ) . '"' : '' ) . '><div class="openplug-from"><label for="' . esc_attr( $field ) . '" id="' . esc_attr( $field ) . '-label"><small>' . esc_html( $row['label'] ) . '</small><span' . $from . '>' . ( $marks ? show_sentence( $row['original'], $row['marks'] ) : esc_html( $row['original'] ) ) . '</span></label>';
		if ( '' !== $row['before'] ) {
			/* translators: %s: the sentence above this one on the page. */
			echo '<p class="openplug-before">' . esc_html__( 'Before it:', 'openplug-translations' ) . ' <span' . $from . '>' . esc_html( wp_html_excerpt( $row['before'], 120, '…' ) ) . '</span></p>';
		}
		echo '</div><div class="openplug-to"><textarea rows="' . (int) min( 12, 1 + ceil( mb_strlen( $row['original'] ) / 50 ) ) . '" id="' . esc_attr( $field ) . '" name="texts[' . esc_attr( $row['id'] ) . ']"' . $to . ' enterkeyhint="next" data-original="' . esc_attr( $row['original'] ) . '">' . "\n" . esc_textarea( $row['translation'] ) . '</textarea><noscript><input type="hidden" name="seen[' . esc_attr( $row['id'] ) . ']" value="' . esc_attr( $row['translation'] ) . '"></noscript>';
		// phpcs:enable
		if ( 'read' === $job ) {
			echo '<p class="openplug-auto-note">' . esc_html( auto_words( $row['by'] ) ) . '</p><label class="hide-if-js"><input type="checkbox" name="read[]" value="' . esc_attr( $row['id'] ) . '"> ' . esc_html__( 'I have read it: it is right', 'openplug-translations' ) . '</label><p class="openplug-row-buttons hide-if-no-js"><button type="button" class="button openplug-approve">' . esc_html__( 'It is right', 'openplug-translations' ) . '</button><button type="button" class="button-link openplug-skip">' . esc_html__( 'Leave it for later', 'openplug-translations' ) . '</button><span class="openplug-row-said" role="status"></span></p>';
		} else {
			/* translators: %s: one or more words, or numbers. */
			echo '<p class="openplug-asked">' . esc_html( sprintf( 'figures' === $job ? __( 'In the original there is %s.', 'openplug-translations' ) : __( 'The glossary asks for %s.', 'openplug-translations' ), '“' . implode( '”, “', $row['forgotten'] ) . '”' ) ) . '</p><label class="hide-if-js"><input type="checkbox" name="fine[]" value="' . esc_attr( $row['id'] ) . '"> ' . esc_html__( 'It is right like this', 'openplug-translations' ) . '</label><p class="openplug-row-buttons hide-if-no-js">';
			if ( '' !== $row['better'] ) {
				echo '<button type="button" class="button openplug-better" data-text="' . esc_attr( $row['better'] ) . '">' . esc_html__( 'Put it in', 'openplug-translations' ) . '</button>';
			}
			echo '<button type="button" class="button openplug-approve" disabled>' . esc_html__( 'Save the correction', 'openplug-translations' ) . '</button><button type="button" class="button-link openplug-is-fine">' . esc_html__( 'It is right like this', 'openplug-translations' ) . '</button><span class="openplug-row-said" role="status"></span></p>';
		}
		echo '</div></div>';
	}
	echo null === $page ? '' : '</section>';
}

/**
 * What a replacement changes in a text, as HTML.
 *
 * @param string $was Text there is.
 * @param string $new New text.
 * @return string
 */
function change_html( $was, $new ) {
	$html  = word_changes( $was, $new );
	$plain = static function ( $text ) {
		return esc_html( preg_replace( '~</?\d+/?>~', '', $text ) );
	};
	return '' === $html ? '<del>' . $plain( $was ) . '</del> <ins>' . $plain( $new ) . '</ins>' : $html;
}

/**
 * Prints "Find and replace".
 *
 * @param string $code  Language.
 * @param array  $about find, with and whole.
 * @param string $after Where to begin.
 * @param string $token Replacement that goes on, without JavaScript.
 * @param string $done  Replacement that is finished, to show how it went.
 */
function render_replace( $code, array $about, $after, $token, $done ) {
	$record = '' === $done ? null : read_replacement( $done );
	if ( $record ) {
		render_replaced( $record, $done );
	}
	settings()->open_panel( __( 'What to replace', 'openplug-translations' ), __( 'It looks in every translation of this language. The originals are not touched, and you see each change before it is made.', 'openplug-translations' ) );
	echo '<div class="openplug-body"><form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="openplug-replace-form"><input type="hidden" name="page" value="openplug-translations"><input type="hidden" name="tab" value="improve"><input type="hidden" name="job" value="replace"><input type="hidden" name="to" value="' . esc_attr( $code ) . '"><p><label for="openplug-replace-find">' . esc_html__( 'Find', 'openplug-translations' ) . '</label><input type="text" id="openplug-replace-find" name="find" value="' . esc_attr( $about['find'] ) . '" lang="' . esc_attr( hreflang( $code ) ) . '" required></p><p><label for="openplug-replace-with">' . esc_html__( 'Replace with', 'openplug-translations' ) . '</label><input type="text" id="openplug-replace-with" name="with" value="' . esc_attr( $about['with'] ) . '" lang="' . esc_attr( hreflang( $code ) ) . '"></p><p class="openplug-replace-whole"><label><input type="checkbox" name="whole" value="1"' . checked( $about['whole'], true, false ) . '> ' . esc_html__( 'Only whole words', 'openplug-translations' ) . '</label></p><p><button type="submit" class="button' . ( '' === $about['find'] ? ' button-primary' : '' ) . '">' . esc_html__( 'See what changes', 'openplug-translations' ) . '</button></p></form><p class="description">' . esc_html__( 'Written in small letters, it finds capitals too, and keeps them.', 'openplug-translations' ) . '</p></div>';
	settings()->close_panel();
	if ( '' === $about['find'] || $record ) {
		return;
	}
	$wrong = check_replacement( $about );
	if ( $wrong ) {
		settings()->nothing( __( 'Nothing to replace', 'openplug-translations' ), $wrong->get_error_message() );
		return;
	}
	$found = find_to_improve( 'replace', $code, $about, $after );
	if ( ! $found['rows'] && '' === $found['after'] && '' === $token ) {
		/* translators: 1: words, 2: name of a language. */
		settings()->nothing( __( 'Not found', 'openplug-translations' ), sprintf( __( '“%1$s” is in no translation in %2$s.', 'openplug-translations' ), $about['find'], language_name( $code ) ) );
		return;
	}
	echo '<div class="openplug-improve" data-job="replace" data-to="' . esc_attr( $code ) . '" data-find="' . esc_attr( $about['find'] ) . '" data-with="' . esc_attr( $about['with'] ) . '" data-whole="' . ( $about['whole'] ? 1 : 0 ) . '">';
	settings()->open_form( 'openplug_translations_replace' );
	foreach ( array(
		'to'    => $code,
		'find'  => $about['find'],
		'with'  => $about['with'],
		'whole' => $about['whole'] ? '1' : '',
		'token' => $token,
		'after' => $found['after'],
	) as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}
	if ( '' === $about['with'] ) {
		/* translators: %s: words. */
		echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( '“%s” is taken away, and nothing goes in its place.', 'openplug-translations' ), $about['find'] ) ) . '</p></div>';
	}
	echo '<p class="openplug-choose hide-if-no-js"><label><input type="checkbox" class="openplug-all" checked> ' . esc_html__( 'All', 'openplug-translations' ) . '</label> <span class="openplug-chosen" role="status"></span></p><div class="openplug-found">';
	render_found( $found['rows'], 'replace', $code );
	echo '</div>';
	render_more( $found, array( 'to' => $code, 'job' => 'replace', 'find' => rawurlencode( $about['find'] ), 'with' => rawurlencode( $about['with'] ), 'token' => $token ) + ( $about['whole'] ? array( 'whole' => 1 ) : array() ) );
	echo '<fieldset class="openplug-replace-online"><legend>' . esc_html__( 'Pages that are online', 'openplug-translations' ) . '</legend><label><input type="radio" name="online" value="1" checked> ' . esc_html__( 'Visitors see the change now', 'openplug-translations' ) . '</label><label><input type="radio" name="online" value="0"> ' . esc_html__( 'Wait: I update each page myself', 'openplug-translations' ) . '</label><p class="description">' . esc_html__( 'Pages where other corrections are waiting go on waiting in any case. Texts of every page change at once.', 'openplug-translations' ) . '</p></fieldset><p class="openplug-buttons"><button type="submit" class="button button-primary" data-whole="' . esc_attr__( 'Replace', 'openplug-translations' ) . '">' . esc_html( '' === $found['after'] ? __( 'Replace', 'openplug-translations' ) : __( 'Replace, and go on', 'openplug-translations' ) ) . '</button></p></form></div>';
}

/**
 * Prints how a replacement went.
 *
 * @param array  $record See read_replacement().
 * @param string $token  Its name.
 */
function render_replaced( array $record, $token ) {
	/* translators: 1: old words, 2: new words. */
	settings()->open_panel( sprintf( __( '“%1$s” is now “%2$s”', 'openplug-translations' ), $record['find'], $record['with'] ), sprintf( /* translators: %s: number of texts. */ _n( '%s text was changed.', '%s texts were changed.', $record['count'], 'openplug-translations' ), number_format_i18n( $record['count'] ) ) );
	echo '<div class="openplug-body">';
	if ( $record['waiting'] ) {
		/* translators: %s: number of pages. */
		echo '<p><strong>' . esc_html( sprintf( _n( '%s page online is waiting for you to update it:', '%s pages online are waiting for you to update them:', count( $record['waiting'] ), 'openplug-translations' ), number_format_i18n( count( $record['waiting'] ) ) ) ) . '</strong></p><ul class="ul-disc">';
		foreach ( array_slice( $record['waiting'], 0, 50 ) as $page ) {
			$post = get_post( $page );
			echo $post ? '<li><a href="' . esc_url( translate_url( $page, $record['code'] ) ) . '">' . esc_html( post_name( $post ) ) . '</a></li>' : '';
		}
		echo '</ul>';
	}
	if ( $record['problems'] ) {
		echo '<p><strong>' . esc_html__( 'Not changed:', 'openplug-translations' ) . '</strong></p><ul class="ul-disc">';
		foreach ( array_slice( $record['problems'], 0, 50 ) as $problem ) {
			echo '<li>' . esc_html( $problem ) . '</li>';
		}
		echo '</ul>';
	}
	if ( $record['parts'] ) {
		button_form(
			'replace_undo',
			__( 'Undo everything', 'openplug-translations' ),
			array(
				'token' => $token,
				'to'    => $record['code'],
			)
		);
		echo '<p class="description">' . esc_html__( 'You can undo it all for a day. Texts changed again since then stay as they are.', 'openplug-translations' ) . '</p>';
	}
	echo '</div>';
	settings()->close_panel();
}

// Without JavaScript: the sentences of a group together.
on_form(
	'improve_save',
	static function ( $code ) {
		$texts = sent_list( 'texts' );
		$seen  = sent_list( 'seen' );
		$read  = sent_list( 'read' );
		$fine  = sent_list( 'fine' );
		$job   = isset( $_POST['job'] ) && in_array( $_POST['job'], array( 'words', 'figures' ), true ) ? sanitize_key( $_POST['job'] ) : 'read'; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		$saved = 0;
		$wrong = array();
		foreach ( $texts as $id => $text ) {
			$text = trim( str_replace( "\r\n", "\n", $text ) );
			$was  = isset( $seen[ $id ] ) ? trim( str_replace( "\r\n", "\n", $seen[ $id ] ) ) : $text;
			if ( $text !== $was || in_array( (string) $id, $read, true ) ) {
				$done = save_one( (string) $id, $code, $text, $was );
				if ( is_wp_error( $done ) ) {
					$wrong[] = $done->get_error_message();
				} else {
					++$saved;
				}
			} elseif ( in_array( (string) $id, $fine, true ) ) {
				note_fine( (string) $id, $code );
				++$saved;
			}
		}
		$args = array(
			'to'  => $code,
			'job' => $job,
		);
		/* translators: %s: number of sentences. */
		settings()->finish( 'improve', implode( ' ', array_unique( $wrong ) ) . ( $wrong ? ' ' : '' ) . sprintf( _n( '%s sentence is saved. Pages that are online change when you update them.', '%s sentences are saved. Pages that are online change when you update them.', $saved, 'openplug-translations' ), number_format_i18n( $saved ) ), $wrong ? 'warning' : 'success', $args );
	}
);

/**
 * Takes note that a translation is right, although it doesn't have a word of the glossary.
 *
 * @param string $id   As in find_to_improve().
 * @param string $code Language.
 */
function note_fine( $id, $code ) {
	$text     = text_now( $id, $code );
	$original = null;
	if ( preg_match( '~^(\d+):(.+)$~', $id, $match ) ) {
		$link = read_link( (int) $match[1], $code );
		foreach ( $link ? sentence_keys( $link['sentences'] ) : array() as $number => $key ) {
			$original = $key === $match[2] ? to_field( $link['sentences'][ $number ]['o'] ) : $original;
		}
	} elseif ( 0 === strpos( $id, 'term:' ) ) {
		$term     = get_term( (int) substr( $id, 5 ) );
		$original = $term instanceof \WP_Term ? wp_specialchars_decode( $term->name, ENT_QUOTES ) : null;
	} else {
		foreach ( site_texts( $code ) as $line ) {
			if ( 'site:' . $line['place'] . ':' . fingerprint( $line['original'] ) === $id ) {
				$original = 'page' === $line['place'] ? to_field( $line['original'] ) : $line['original'];
			}
		}
	}
	if ( null !== $text && null !== $original ) {
		foreach ( array( forgotten_words( $original, $text, $code ), lost_figures( $original, $text ) ) as $expected ) {
			$expected && is_fine( $code, $original, $text, $expected, true );
		}
	}
}

// Without JavaScript: the changes of a group, then the next ones.
on_form(
	'replace',
	static function ( $code ) {
		// phpcs:disable WordPress.Security -- Checked by on_form(). The words are only looked for, and escaped when they are written.
		$sent  = static function ( $name ) {
			return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? trim( wp_check_invalid_utf8( wp_unslash( $_POST[ $name ] ) ) ) : '';
		};
		// phpcs:enable
		$about = array(
			'find'  => $sent( 'find' ),
			'with'  => $sent( 'with' ),
			'whole' => '' !== $sent( 'whole' ),
		);
		$items = sent_list( 'items' );
		$leave = array_values( array_diff( sent_list( 'shown' ), array_map( 'strval', array_keys( $items ) ) ) );
		$wrong = isset( other_languages()[ $code ] ) ? check_replacement( $about ) : new \WP_Error( 'openplug_language', __( 'This language is not on the site. Nothing was changed.', 'openplug-translations' ) );
		$done  = $wrong ? $wrong : apply_replacement( $sent( 'token' ), $code, $about, $items, $leave, '0' !== $sent( 'online' ), 20 );
		$args  = array(
			'to'  => $code,
			'job' => 'replace',
		);
		if ( is_wp_error( $done ) ) {
			settings()->finish( 'improve', $done->get_error_message(), 'error', $args );
		}
		note_replacement( $done['token'], $code, $about );
		$after = $done['left'] ? '0.0' : $sent( 'after' );
		if ( '' !== $after ) {
			$args += array(
				'find'  => rawurlencode( $about['find'] ),
				'with'  => rawurlencode( $about['with'] ),
				'whole' => $about['whole'] ? '1' : '',
				'token' => $done['token'],
				'after' => $after,
			);
			settings()->finish( 'improve', __( 'Replaced. Here are the next ones.', 'openplug-translations' ), 'success', $args );
		}
		$until = microtime( true ) + 15;
		while ( microtime( true ) < $until && finish_replacement( $done['token'] ) ) {
			continue;
		}
		settings()->finish( 'improve', '', 'success', array( 'done' => $done['token'] ) + $args );
	}
);
on_form(
	'replace_undo',
	static function ( $code ) {
		$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		$done  = undo_replacement( $token, 20 );
		is_wp_error( $done ) || History::settle( 'replacement-' . $token );
		$args  = array(
			'to'  => $code,
			'job' => 'replace',
		);
		if ( is_wp_error( $done ) ) {
			settings()->finish( 'improve', $done->get_error_message(), 'error', $args );
		}
		if ( ! $done['finished'] ) {
			settings()->finish( 'improve', __( 'Many texts are back, and there are more: press “Undo everything” again to go on.', 'openplug-translations' ), 'warning', array( 'done' => $token ) + $args );
		}
		/* translators: %s: number of texts. */
		settings()->finish( 'improve', sprintf( _n( '%s text is back as it was.', '%s texts are back as they were.', $done['back'], 'openplug-translations' ), number_format_i18n( $done['back'] ) ), 'success', $args );
	}
);

// The same from the page, one sentence or one step at a time.
add_action(
	'wp_ajax_openplug_translations_improve',
	static function () {
		if ( ! check_ajax_referer( 'openplug_translations_improve', '_wpnonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => improve_words()['old'] ), 403 );
		}
		// phpcs:disable WordPress.Security -- Checked above. Texts are cleaned by who saves them.
		$sent = static function ( $name ) {
			return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? wp_check_invalid_utf8( wp_unslash( $_POST[ $name ] ) ) : '';
		};
		// phpcs:enable
		$code  = sanitize_key( $sent( 'to' ) );
		$what  = $sent( 'what' );
		$about = array(
			'find'  => trim( $sent( 'find' ) ),
			'with'  => trim( $sent( 'with' ) ),
			'whole' => '1' === $sent( 'whole' ),
			'word'  => absint( $sent( 'word' ) ),
		);
		if ( ! isset( other_languages()[ $code ] ) ) {
			wp_send_json_error( array( 'message' => __( 'This language is not on the site. Nothing was changed.', 'openplug-translations' ) ), 400 );
		}
		$fail = static function ( $error ) {
			wp_send_json_error( array( 'message' => $error->get_error_message() ) );
		};
		if ( 'find' === $what ) {
			$job   = $sent( 'job' );
			$wrong = 'replace' === $job ? check_replacement( $about ) : null;
			if ( $wrong || ! in_array( $job, array( 'read', 'replace', 'words', 'figures' ), true ) ) {
				$fail( $wrong ? $wrong : new \WP_Error( 'openplug_job', __( 'Load the page again.', 'openplug-translations' ) ) );
			}
			$found = find_to_improve( $job, $code, $about, $sent( 'after' ) );
			ob_start();
			render_found( $found['rows'], $job, $code );
			$found['rows'] = count( $found['rows'] );
			wp_send_json_success( array( 'html' => ob_get_clean() ) + $found );
		}
		if ( 'save' === $what || 'publish' === $what ) {
			$page = absint( $sent( 'id' ) );
			$was  = $page && 'save' === $what ? translation_now( $page, $code ) : null;
			$done = 'save' === $what ? save_one( $sent( 'id' ), $code, $sent( 'text' ), $sent( 'seen' ) ) : save_translation( $page, $code, array(), array( 'publish' => true ) );
			$was && note_sentences( $page, $code, $was, false );
			if ( is_wp_error( $done ) ) {
				is_kept( $done ) && 'openplug_missing' !== $done->get_error_code() ? wp_send_json_success( array( 'message' => $done->get_error_message() ) ) : $fail( $done );
			}
			if ( ! empty( $done['other'] ) ) {
				wp_send_json_success( array( 'other' => reset( $done['other'] ) ) );
			}
			$post = $page ? get_post( version_in( $page, $code ) ) : null;
			$live = $post && in_array( $post->post_status, ONLINE, true );
			wp_send_json_success(
				array(
					// Nothing left to read, and something visitors don't see yet.
					'whole'   => 'save' === $what && $page && isset( $done['missing'] ) && ! $done['missing'] && ! $done['changed'] && ! $done['unread'] && 'ready' !== $done['state'],
					'online'  => $live,
					'message' => 'publish' === $what ? work_message( $done, $page, $code, true, false ) : '',
				)
			);
		}
		if ( 'fine' === $what ) {
			note_fine( $sent( 'id' ), $code );
			wp_send_json_success();
		}
		if ( 'replace' === $what ) {
			$wrong = check_replacement( $about );
			$items = json_decode( $sent( 'items' ), true );
			$leave = json_decode( $sent( 'leave' ), true );
			$done  = $wrong ? $wrong : apply_replacement( $sent( 'token' ), $code, $about, array_filter( (array) $items, 'is_string' ), array_filter( (array) $leave, 'is_string' ), '0' !== $sent( 'online' ), 15 );
			is_wp_error( $done ) || note_replacement( $done['token'], $code, $about );
			is_wp_error( $done ) ? $fail( $done ) : wp_send_json_success( $done );
		}
		if ( 'memory' === $what ) {
			$more = finish_replacement( $sent( 'token' ) );
			$args = array(
				'to'   => $code,
				'job'  => 'replace',
				'done' => $sent( 'token' ),
			);
			wp_send_json_success(
				array(
					'more' => $more,
					'url'  => settings()->url( 'improve', $args ),
				)
			);
		}
		wp_send_json_error( array( 'message' => __( 'Load the page again.', 'openplug-translations' ) ), 400 );
	}
);

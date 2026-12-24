<?php
/**
 * Translating a page: opening it, saving what somebody typed, publishing, and keeping up with the original.
 *
 * For the screens. The usual way:
 *
 *     $page = open_translation( $original_id, 'en' );          // What to show.
 *     save_translation( $original_id, 'en', $typed );          // While writing. Visitors see nothing of it.
 *     save_translation( $original_id, 'en', $typed, array( 'publish' => true ) );
 *
 * Two ways for a translation to live. "follows": layout and pictures are the ones of the original, and only the
 * sentences are its own. "own": a page like any other, edited by hand, that the original does not touch.
 *
 * What is online never gets worse by itself. If the original changes and every sentence still has a translation, the
 * translated page is made again at once. If something new has no translation, the page online stays as it is until
 * somebody translates it.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * What a post can be when visitors read it, or will at its time.
 */
const ONLINE = array( 'publish', 'private', 'future' );

/**
 * On a translation: the status it takes when its original is online, or public, again.
 */
const HELD = '_openplug_translations_held';

/**
 * Whether we are the ones who are saving, or somebody else is.
 *
 * @param int $change 1 when we begin, -1 when we end.
 * @return bool
 */
function is_saving( $change = 0 ) {
	static $deep = 0;
	$deep += $change;
	return $deep > 0;
}

/**
 * Saves a post as it is. Its HTML was already accepted in the original, and what is new has no tags.
 *
 * @param array $data Data for wp_insert_post(), without slashes. With an ID it updates.
 * @return int|\WP_Error
 */
function store_post( array $data ) {
	$kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	$kses && kses_remove_filters();
	// A draft is written again at each pause of who types: WordPress would keep a whole copy each time. The earlier versions of its sentences are ours.
	$quiet = isset( $data['ID'] ) && ! isset( $data['post_status'] ) && 'draft' === get_post_status( $data['ID'] );
	$quiet && add_filter( 'wp_revisions_to_keep', '__return_zero', 99 );
	is_saving( 1 );
	try {
		// WordPress refuses to save a page whose template the theme does not have any more. Templates are copied apart, as they are.
		$data['page_template'] = '';
		return isset( $data['ID'] ) ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );
	} finally {
		is_saving( -1 );
		$quiet && remove_filter( 'wp_revisions_to_keep', '__return_zero', 99 );
		$kses && kses_init_filters();
	}
}

/**
 * Whether a post can be translated, and why not.
 *
 * @param int    $id   Post ID.
 * @param string $code Language.
 * @return \WP_Post|\WP_Error The original.
 */
function check_original( $id, $code ) {
	$group = group_of( $id );
	$post  = get_post( $group['original'] );
	if ( $post && in_array( $post->post_type, array( 'product', 'product_variation' ), true ) && ! in_array( $post->post_type, translatable_types(), true ) ) {
		return new \WP_Error( 'openplug_original', __( 'Products are not translated yet. First turn on “Translate the shop” in Settings, Shop: for an AI, the setting shop with change-settings.', 'openplug-translations' ) );
	}
	if ( ! $post || ! in_array( $post->post_type, translatable_types(), true ) ) {
		return new \WP_Error( 'openplug_original', __( 'The original is not there any more, or it is of a type that is not translated.', 'openplug-translations' ) );
	}
	if ( ! isset( other_languages()[ $code ] ) ) {
		return new \WP_Error( 'openplug_language', __( 'This language is not on the site. Add it in Settings first.', 'openplug-translations' ) );
	}
	if ( post_language( $post->ID ) === $code ) {
		/* translators: %s: name of a language. */
		return new \WP_Error( 'openplug_language', sprintf( __( 'This page is already in %s.', 'openplug-translations' ), language_name( $code ) ) );
	}
	return $post;
}

/**
 * Whether somebody may translate a post.
 *
 * @param \WP_Post $post The original.
 * @param string   $code Language.
 * @return bool
 */
function can_translate( $post, $code ) {
	if ( is_translator() ) {
		return translator_may( $post, $code );
	}
	$own  = version_in( $post->ID, $code );
	$type = get_post_type_object( $post->post_type );
	return current_user_can( 'edit_post', $post->ID ) && ( $own ? current_user_can( 'edit_post', $own ) : current_user_can( $type->cap->create_posts ) );
}

/**
 * Everything a screen needs to translate a page.
 *
 * @param int    $id   Post ID, of the original or of any translation.
 * @param string $code Language.
 * @return array|\WP_Error See the end of the function.
 */
function open_translation( $id, $code ) {
	$original = check_original( $id, $code );
	if ( is_wp_error( $original ) ) {
		return $original;
	}
	$link = read_link( $original->ID, $code );
	$post = $link ? get_post( $link['object_id'] ) : null;
	$page = Page::of( $original );
	$list = match_sentences( $link ? $link['sentences'] : array(), $page->units(), $link ? $link['spare'] : array() )[0];
	$rows = array();
	if ( ! $link || 'follows' === $link['mode'] ) {
		$list = complete_from_memory( $list, $page->units(), $code );
	}
	foreach ( $page->units() as $number => $unit ) {
		$sentence = $list[ $number ];
		$rows[]   = array(
			'key'         => $unit->key,
			'part'        => $unit->part,
			'label'       => describe_unit( $unit ),
			'original'    => to_field( $unit->text ),
			'translation' => to_field( $sentence['t'] ),
			'auto'        => null !== $sentence['t'] && isset( $sentence['m'] ), // To read before it goes online.
			'state'       => null === $sentence['t'] ? 'new' : ( isset( $sentence['w'] ) ? 'changed' : 'done' ),
			'by'          => null !== $sentence['t'] && isset( $sentence['m'] ) ? ( is_string( $sentence['m'] ) ? $sentence['m'] : 'service' ) : '', // memory, service, ai or file.
			'was'         => isset( $sentence['w'] ) ? to_field( $sentence['w'] ) : '',
			'hint'        => null === $sentence['t'] && isset( $sentence['h'] ) ? array_map( __NAMESPACE__ . '\\to_field', $sentence['h'] ) : null, // What was here before, another text.
			'proposal'    => isset( $sentence['w'], $sentence['q'] ) ? to_field( $sentence['q'] ) : '', // For a sentence that changed: what the service would write now.
			'online'      => array_key_exists( 'p', $sentence ) ? to_field( $sentence['p'] ) : null, // What visitors read until the page is updated.
			'note'        => isset( $sentence['n'] ) ? $sentence['n'] : '',
			'forgotten'   => null === $sentence['t'] ? array() : forgotten_words( to_field( $unit->text ), to_field( $sentence['t'] ), $code ),
			'figures'     => null === $sentence['t'] ? array() : lost_figures( to_field( $unit->text ), to_field( $sentence['t'] ) ), // Numbers and emails that are not the same.
			'tag'         => $unit->tag,
			'kind'        => $unit->kind, // attribute, setting or a text of the page.
			'name'        => isset( $unit->name ) ? (string) $unit->name : '', // Of the attribute or of the setting.
			'block'       => $unit->block,
			'marks'       => $unit->marks,
			'number'      => $number, // The one it has in the preview.
			'quiet'       => $unit->quiet, // Not in sight on the page.
		);
	}
	return array(
		'original'  => $original,
		'post'      => $post, // Null until something is saved.
		'language'  => $code,
		'mode'      => $link ? $link['mode'] : ( is_built( $original->ID ) ? 'own' : 'follows' ),
		'state'     => $link ? link_state( $link ) : 'missing',
		'waiting'   => $link ? (bool) $link['waiting'] : false, // Something is saved and not online yet.
		'sentences' => $rows,
		'slug'      => $post ? $post->post_name : '',
		'unread'    => $page->unread(),
		'built'     => is_built( $original->ID ),
		'patterns'  => array_map( static function ( $pattern ) use ( $code ) {
			return array(
				'id'    => $pattern,
				'title' => get_the_title( $pattern ),
				'state' => state_in( $pattern, $code ),
			);
		}, patterns_in( $original->post_content ) ),
		'terms'     => terms_to_translate( $original, $code ),
	);
}

/**
 * What a sentence is, in a word.
 *
 * @param \stdClass $unit Sentence.
 * @return string
 */
function describe_unit( $unit ) {
	if ( '' !== $unit->label ) {
		return $unit->label;
	}
	if ( 'content' !== $unit->part ) {
		$names = array(
			'title'     => __( 'Title', 'openplug-translations' ),
			'excerpt'   => __( 'Summary', 'openplug-translations' ),
			'footnotes' => __( 'Footnote', 'openplug-translations' ),
		);
		return $names[ $unit->part ];
	}
	if ( 'attribute' === $unit->kind ) {
		$names = array(
			'alt'         => __( 'Description of the picture', 'openplug-translations' ),
			'title'       => __( 'Text shown on hover', 'openplug-translations' ),
			'placeholder' => __( 'Example inside a field', 'openplug-translations' ),
			'value'       => __( 'Button', 'openplug-translations' ),
		);
		return isset( $names[ $unit->name ] ) ? $names[ $unit->name ] : __( 'Text for screen readers', 'openplug-translations' );
	}
	if ( 'setting' === $unit->kind ) {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( $unit->block );
		/* translators: %s: name of a block. */
		return sprintf( __( 'Text of the block %s', 'openplug-translations' ), $type && $type->title ? $type->title : $unit->block );
	}
	if ( 'core/button' === $unit->block || 'button' === $unit->tag ) {
		return __( 'Button', 'openplug-translations' );
	}
	if ( preg_match( '/^h[1-6]$/', $unit->tag ) ) {
		return __( 'Heading', 'openplug-translations' );
	}
	$names = array(
		'li'         => __( 'Item of a list', 'openplug-translations' ),
		'td'         => __( 'Cell of a table', 'openplug-translations' ),
		'th'         => __( 'Heading of a table', 'openplug-translations' ),
		'figcaption' => __( 'Caption', 'openplug-translations' ),
		'summary'    => __( 'Question or summary', 'openplug-translations' ),
	);
	return isset( $names[ $unit->tag ] ) ? $names[ $unit->tag ] : __( 'Text', 'openplug-translations' );
}

/**
 * State of a translation in one word.
 *
 * @param array $link Link.
 * @return string ready, changed (the original is different since), waiting (corrected, and visitors still read the old version), draft (not online), review (not online, and complete: somebody reads it and publishes it), missing (in the Trash, or gone).
 */
function link_state( array $link ) {
	$status = get_post_status( $link['object_id'] );
	if ( ! $status || 'trash' === $status ) {
		return 'missing';
	}
	if ( ! in_array( $status, ONLINE, true ) ) {
		return $link['total'] && ! $link['missing'] && ! $link['changed'] && 'follows' === $link['mode'] ? 'review' : 'draft';
	}
	return $link['changed'] || $link['missing'] ? 'changed' : ( $link['waiting'] ? 'waiting' : 'ready' );
}

/**
 * State of the translation of a post.
 *
 * @param int    $id   Post ID.
 * @param string $code Language.
 * @return string As link_state(), or original when the post is in that language itself.
 */
function state_in( $id, $code ) {
	$group = group_of( $id );
	if ( isset( $group['links'][ $code ] ) ) {
		return link_state( $group['links'][ $code ] );
	}
	return post_language( $group['original'] ) === $code ? 'original' : 'missing';
}

/**
 * Saves what somebody typed.
 *
 * Nothing typed is ever thrown away: what can't be put online is kept, and the answer says why.
 *
 * @param int    $id    Post ID.
 * @param string $code  Language.
 * @param array  $typed Key of the sentence => text. Those not named here stay as they are.
 * @param array  $args  publish (bool), slug (string), checked (keys of changed sentences whose translation is still right), auto (keys of those a machine translated, to read again), by (which machine: service or ai), fill (bool: only sentences without a translation), protect (bool: what a person wrote stays), same (keys of those where only a word changes: what was to look at, or to read, stays so), notes (key => note for who translates), seen (key => translation somebody had in front: if another person changed it meanwhile, theirs stays).
 * @return array|\WP_Error post (ID), state, missing, changed, lost (key => marks the translation left out), unplaced (texts whose sentence is gone, kept aside), left (keys not written, because of protect), other (key => what somebody else wrote in the meantime).
 */
function save_translation( $id, $code, array $typed, array $args = array() ) {
	$original = check_original( $id, $code );
	if ( is_wp_error( $original ) ) {
		return $original;
	}
	if ( ! can_translate( $original, $code ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate this page. Nothing was saved.', 'openplug-translations' ) );
	}
	return one_at_a_time(
		$original->ID,
		$code,
		static function () use ( $original, $code, $typed, $args ) {
			return save_typed( $original, $code, $typed, $args );
		}
	);
}

/**
 * Two savings of the same translation, such as the automatic one and Publish, wait for each other.
 *
 * @param int      $id   Original.
 * @param string   $code Language.
 * @param callable $do   What to do.
 * @return mixed
 */
function one_at_a_time( $id, $code, $do ) {
	global $wpdb;
	$name = substr( md5( $wpdb->prefix . DB_NAME ), 0, 12 ) . '_openplug_' . $id . '_' . $code;
	$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 15)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( '0' === (string) $got ) {
		return new \WP_Error( 'openplug_busy', __( 'Somebody else is saving this translation right now. Your text is still on this page: try again in a moment.', 'openplug-translations' ) );
	}
	try {
		return $do();
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

/**
 * The work of save_translation().
 *
 * @param \WP_Post $original Original.
 * @param string   $code     Language.
 * @param array    $typed    Texts by key.
 * @param array    $args     See save_translation().
 * @return array|\WP_Error
 */
function save_typed( $original, $code, array $typed, array $args ) {
	$link = read_link( $original->ID, $code );
	if ( $link && ! get_post( $link['object_id'] ) ) {
		delete_link( $link['object_id'] );
		$link = array( 'object_id' => 0 ) + $link; // Its sentences are still good.
	}
	if ( $link && 'own' === $link['mode'] ) {
		return new \WP_Error( 'openplug_own', __( 'This page is on its own: you change it in the editor of WordPress. Nothing was saved here.', 'openplug-translations' ) );
	}
	$page                  = Page::of( $original );
	list( $list, $spare ) = match_sentences( $link ? $link['sentences'] : array(), $page->units(), $link ? $link['spare'] : array() );
	$typed                 = array_filter( $typed, 'is_string' );
	$checked               = isset( $args['checked'] ) ? array_map( 'strval', (array) $args['checked'] ) : array();
	$auto                  = isset( $args['auto'] ) ? array_map( 'strval', (array) $args['auto'] ) : array();
	$by                    = isset( $args['by'] ) && in_array( $args['by'], array( 'ai', 'file' ), true ) ? $args['by'] : 'service';
	$same                  = isset( $args['same'] ) ? array_map( 'strval', (array) $args['same'] ) : array();
	$notes                 = isset( $args['notes'] ) ? array_filter( (array) $args['notes'], 'is_string' ) : array();
	$seen                  = isset( $args['seen'] ) ? array_filter( (array) $args['seen'], 'is_string' ) : array();
	$lost                  = array();
	$left                  = array();
	$other                 = array();
	$replaced              = array();
	$edited                = ! $link;
	$written               = $link ? get_post( $link['object_id'] ) : null;
	$live                  = $written && in_array( $written->post_status, ONLINE, true );
	$start                 = $list;
	$list                  = complete_from_memory( $list, $page->units(), $code );
	foreach ( $page->units() as $number => $unit ) {
		if ( isset( $list[ $number ]['w'] ) && in_array( $unit->key, $checked, true ) ) {
			unset( $list[ $number ]['w'], $list[ $number ]['q'] );
			$edited = true;
		}
		if ( isset( $notes[ $unit->key ] ) ) {
			$note = mb_substr( trim( sanitize_textarea_field( $notes[ $unit->key ] ) ), 0, 500 );
			unset( $list[ $number ]['n'] );
			$list[ $number ] += '' === $note ? array() : array( 'n' => $note );
		}
		if ( ! isset( $typed[ $unit->key ] ) ) {
			continue;
		}
		$text = from_field( $typed[ $unit->key ], $unit );
		unset( $typed[ $unit->key ] );
		$have = $list[ $number ];
		if ( ! empty( $args['fill'] ) && null !== $have['t'] && 'memory' !== ( isset( $have['m'] ) ? $have['m'] : '' ) ) {
			continue; // Somebody wrote it in the meantime.
		}
		if ( ! empty( $args['protect'] ) && null !== $have['t'] && $text !== $have['t'] && ! isset( $have['m'] ) && ! isset( $have['w'] ) ) {
			$left[] = $unit->key; // The work of a person.
			continue;
		}
		if ( isset( $seen[ $unit->key ] ) && null !== $have['t'] && ! isset( $have['m'] ) && $text !== $have['t'] && from_field( $seen[ $unit->key ], $unit ) !== $have['t'] ) {
			$other[ $unit->key ] = to_field( $have['t'] );
			if ( null !== $text ) {
				keep_versions( $original->ID, $code, array( array( 't' => $text ) + $have ) ); // Neither of the two is lost.
			}
			continue;
		}
		$keep = in_array( $unit->key, $same, true );
		$read = ! $keep && ! in_array( $unit->key, $auto, true );
		if ( $read && isset( $list[ $number ]['m'] ) ) {
			unset( $list[ $number ]['m'] );
			$edited = true;
		}
		if ( $text !== $list[ $number ]['t'] ) {
			if ( null !== $list[ $number ]['t'] && null === $text ) {
				// Emptied by mistake? It comes back if the sentence is written again.
				$spare[ $unit->print ] = array(
					'o' => $unit->text,
					't' => $list[ $number ]['t'],
				);
			}
			if ( null !== $have['t'] ) {
				$replaced[] = $have;
			}
			$list[ $number ]['t'] = $text;
			if ( ! $keep ) {
				unset( $list[ $number ]['w'], $list[ $number ]['h'], $list[ $number ]['q'] );
			}
			$edited = true;
			if ( ! $read && ! $keep && null !== $text ) {
				$list[ $number ]['m'] = $by;
			}
		}
		if ( null !== $text && lost_marks( $unit, $text ) ) {
			$lost[ $unit->key ] = lost_marks( $unit, $text );
		}
	}
	// The same sentence twice on the page: once is enough.
	$known = array();
	foreach ( $list as $sentence ) {
		if ( null !== $sentence['t'] && ! isset( $sentence['w'] ) ) {
			$known[ $sentence['f'] ] = $sentence;
		}
	}
	foreach ( $list as $number => $sentence ) {
		if ( null === $sentence['t'] && isset( $known[ $sentence['f'] ] ) ) {
			$list[ $number ]['t'] = $known[ $sentence['f'] ]['t'];
			$edited               = true;
			if ( isset( $known[ $sentence['f'] ]['m'] ) ) {
				$list[ $number ]['m'] = $known[ $sentence['f'] ]['m'];
			}
		}
	}
	foreach ( $live ? $list : array() as $number => $sentence ) {
		// What visitors read until the page is updated.
		if ( $sentence['t'] !== $start[ $number ]['t'] && ! array_key_exists( 'p', $sentence ) ) {
			$list[ $number ]['p'] = $start[ $number ]['t'];
		} elseif ( array_key_exists( 'p', $sentence ) && $sentence['p'] === $sentence['t'] ) {
			unset( $list[ $number ]['p'] );
		}
		$edited = $edited || $sentence['t'] !== $start[ $number ]['t'];
	}
	// The original changed while somebody was writing: what has no place any more is kept aside.
	$unplaced = 0;
	foreach ( $typed as $key => $text ) {
		$print = strtok( (string) $key, '-' );
		if ( '' !== trim( $text ) && preg_match( '/^[0-9a-f]{16}-\d+$/', (string) $key ) && ! isset( $known[ $print ] ) ) {
			$spare[ $print ] = array(
				'o' => isset( $spare[ $print ]['o'] ) ? $spare[ $print ]['o'] : '',
				't' => Reader::escape( wp_check_invalid_utf8( $text ) ),
			);
			++$unplaced;
		}
	}

	$object  = $link ? $link['object_id'] : 0;
	$post    = $object ? get_post( $object ) : null;
	$count   = count_sentences( $list );
	$publish = ! empty( $args['publish'] );
	if ( $publish && ! $count['new'] ) {
		foreach ( array_keys( $list ) as $number ) {
			unset( $list[ $number ]['m'] ); // Who publishes a page has read it.
		}
	}
	keep_versions( $original->ID, $code, $replaced );
	remember( $list, $code );
	$online  = $post && in_array( $post->post_status, ONLINE, true );
	$values  = array(
		'sentences' => $list,
		'spare'     => $spare,
		'waiting'   => $online && ( $edited || $link['waiting'] ) ? 1 : 0,
	);
	$answer  = array(
		'missing'  => $count['new'],
		'changed'  => $count['changed'],
		'lost'     => $lost,
		'unplaced' => $unplaced,
		'left'     => $left,
		'other'    => $other,
		'unread'   => $publish && ! $count['new'] ? 0 : $count['unread'],
	);
	// First what was typed, whatever happens next.
	if ( $object && ! write_link( $original->ID, $code, $values ) ) {
		return save_failed();
	}

	$built = $page->build( $list );
	if ( is_wp_error( $built ) ) {
		$built->add_data( $answer );
		return $built;
	}
	$slug = isset( $args['slug'] ) && is_string( $args['slug'] ) ? sanitize_title( $args['slug'] ) : '';
	if ( ! $object || 'trash' === $post->post_status ) {
		$object = make_post( $original, $code, $built, $slug, $object );
		if ( is_wp_error( $object ) ) {
			return $object;
		}
		if ( ! write_link( $original->ID, $code, array( 'object_id' => $object, 'mode' => 'follows', 'waiting' => 0 ) + $values ) ) {
			return save_failed();
		}
		$online = false;
	} elseif ( ! $online ) {
		$done = update_post_from( $original, $object, $code, $built, '' === $slug ? array() : array( 'post_name' => $slug ) );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
	}
	$answer['post'] = $object;
	if ( ! $online && is_new_to_read( $list, $start, can_publish( $original ) ) ) {
		delete_post_meta( $object, HELD ); // Who said yes to this page had read other words: it does not go online with the original any more.
	}

	if ( $publish ) {
		if ( $count['new'] ) {
			$answer['state'] = state_in( $original->ID, $code );
			return new \WP_Error(
				'openplug_missing',
				sprintf(
					/* translators: %s: number of sentences. */
					_n( 'Everything is saved, but %s sentence has no translation yet, so the page was not published. Write it, or copy the original if it is the same in both languages.', 'Everything is saved, but %s sentences have no translation yet, so the page was not published. Write them, or copy the original where it is the same in both languages.', $count['new'], 'openplug-translations' ),
					number_format_i18n( $count['new'] )
				),
				$answer
			);
		}
		$done = publish_translation( $original, $object, $code, $built, $slug );
		if ( is_wp_error( $done ) ) {
			$done->add_data( $answer );
			return $done;
		}
	}
	$answer['state'] = state_in( $original->ID, $code );

	/**
	 * Fires when a translation is saved.
	 *
	 * @param int    $object   Post ID of the translation.
	 * @param int    $original Post ID of the original.
	 * @param string $code     Language.
	 * @param bool   $publish  Whether it went online.
	 */
	do_action( 'openplug_translations_saved', $object, $original->ID, $code, $publish );
	return $answer;
}

/**
 * The database did not take it.
 *
 * @return \WP_Error
 */
function save_failed() {
	return new \WP_Error( 'openplug_database', __( 'The database did not save the translation. Your text is still on this page: copy it somewhere safe, then try again. If it happens again, ask your hosting provider about database errors.', 'openplug-translations' ) );
}

/**
 * Makes the post of a translation, as a draft.
 *
 * @param \WP_Post $original Original.
 * @param string   $code     Language.
 * @param array    $built    Title, summary, content and footnotes.
 * @param string   $slug     Slug, or empty: WordPress makes it from the title.
 * @param int      $trashed  Post in the Trash to use again, or 0.
 * @return int|\WP_Error
 */
function make_post( $original, $code, array $built, $slug = '', $trashed = 0 ) {
	if ( $trashed ) {
		is_saving( 1 );
		$back = wp_untrash_post( $trashed );
		is_saving( -1 );
		if ( $back ) {
			$done = update_post_from( $original, $trashed, $code, $built, array( 'post_status' => 'draft' ) + ( '' === $slug ? array() : array( 'post_name' => $slug ) ) );
			return is_wp_error( $done ) ? $done : $trashed;
		}
	}
	$dated = in_array( $original->post_status, ONLINE, true );
	$id    = store_post(
		array(
			'post_type'      => $original->post_type,
			'post_status'    => 'draft',
			'post_title'     => $built['post_title'],
			'post_excerpt'   => $built['post_excerpt'],
			'post_content'   => $built['post_content'],
			'post_name'      => $slug,
			'post_author'    => $original->post_author,
			'post_parent'    => $original->post_parent ? version_in( $original->post_parent, $code ) : 0,
			'post_password'  => $original->post_password,
			'menu_order'     => $original->menu_order,
			'comment_status' => $original->comment_status,
			'ping_status'    => $original->ping_status,
		) + ( $dated ? array(
			'post_date'     => $original->post_date,
			'post_date_gmt' => $original->post_date_gmt,
			'edit_date'     => true,
		) : array() )
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	if ( ! set_language( $id, $code ) ) {
		wp_delete_post( $id, true ); // Without its language it would be a page of the main one.
		return save_failed();
	}
	copy_fields( $original->ID, $id );
	follow_extras( $original, $id, $code, $built, true );
	return $id;
}

/**
 * Writes the translated page again.
 *
 * @param \WP_Post $original Original.
 * @param int      $object   Translation.
 * @param string   $code     Language.
 * @param array    $built    Title, summary, content and footnotes.
 * @param array    $more     Other data of the post.
 * @return int|\WP_Error
 */
function update_post_from( $original, $object, $code, array $built, array $more = array() ) {
	$built = with_swaps( $built, $object );
	$post  = get_post( $object );
	$data  = array_diff_key(
		$built,
		array(
			'footnotes' => 1,
			'fields'    => 1,
		)
	) + $more + equal_data( $original, $post, $code );
	$same = true;
	foreach ( $data as $name => $value ) {
		$same = $same && (string) $post->$name === (string) $value;
	}
	if ( ! $same ) {
		$done = store_post( array( 'ID' => $object ) + $data );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
	}
	follow_extras( $original, $object, $code, $built );
	return $object;
}

/**
 * Puts a translation online.
 *
 * @param \WP_Post $original Original.
 * @param int      $object   Translation.
 * @param string   $code     Language.
 * @param array    $built    Title, summary, content and footnotes.
 * @param string   $slug     Slug, or empty to keep it.
 * @return int|\WP_Error
 */
function publish_translation( $original, $object, $code, array $built, $slug = '' ) {
	$post   = get_post( $object );
	$online = in_array( $post->post_status, ONLINE, true );
	$may    = can_publish( $original );
	$status = $online ? $post->post_status : ( in_array( $original->post_status, array( 'private', 'future' ), true ) ? $original->post_status : 'publish' );
	$more   = array( 'post_status' => $status );
	$held   = false;
	if ( ! $may && is_translator() ) {
		if ( in_array( state_in( $original->ID, $code ), TO_WRITE, true ) ) {
			return new \WP_Error( 'openplug_missing', __( 'Everything is saved, but the original changed: look at the sentences marked as changed first, then press again.', 'openplug-translations' ) );
		}
		// Not "pending": WordPress would throw the address away. What is online stays as visitors read it.
		return hand_over( $original, $object, $code );
	}
	if ( ! $online && ! $may ) {
		$more = array( 'post_status' => 'pending' );
	} elseif ( ! $online && in_array( $original->post_status, array( 'draft', 'pending' ), true ) ) {
		$held = true; // Visitors would read the translation of a page that is not there yet.
		$more = array( 'post_status' => 'draft' );
	} elseif ( ! $online && 'future' === $status ) {
		$more += dates_of( $original ); // Without them WordPress would publish it now.
	}
	if ( '' !== $slug ) {
		$more['post_name'] = $slug;
	}
	$done = update_post_from( $original, $object, $code, $built, $more );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	$link = read_link( $original->ID, $code );
	foreach ( $link ? array_keys( $link['sentences'] ) : array() as $number ) {
		unset( $link['sentences'][ $number ]['p'] ); // Visitors read what we have.
	}
	write_link( $original->ID, $code, array( 'waiting' => 0 ) + ( $link ? array( 'sentences' => $link['sentences'] ) : array() ) );
	$held ? update_post_meta( $object, HELD, 'publish' ) : delete_post_meta( $object, HELD );
	adopt_children( $original->ID, $object, $code );
	if ( 'pending' !== $more['post_status'] ) {
		/**
		 * Fires when somebody who can do it publishes a translation, or its corrections. It may still wait for its original.
		 *
		 * @param int    $original Post ID of the original.
		 * @param string $code     Language.
		 * @param int    $object   Post ID of the translation.
		 */
		do_action( 'openplug_translations_approved', $original->ID, $code, $object );
	}
	if ( $held ) {
		return new \WP_Error( 'openplug_held', __( 'Saved. The original is not online yet, so visitors don’t see this page either: it goes online by itself, together with the original.', 'openplug-translations' ) );
	}
	return 'pending' === $more['post_status'] ? hand_over( $original, $object, $code ) : $done;
}

/**
 * Whether a page has new words that nobody who can publish has read.
 *
 * @param array[] $list Its sentences.
 * @param array[] $was  The same ones before.
 * @param bool    $may  Whether who wrote them can publish.
 * @return bool
 */
function is_new_to_read( array $list, array $was, $may ) {
	foreach ( $list as $number => $sentence ) {
		$read = array_key_exists( 'p', $was[ $number ] ) ? $was[ $number ]['p'] : $was[ $number ]['t']; // What visitors knew, when newer words were waiting.
		if ( null !== $sentence['t'] && $sentence['t'] !== $read && ( ! $may || isset( $sentence['m'] ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * A translation is finished by somebody who can't publish: it waits for who can.
 *
 * @param \WP_Post $original Original.
 * @param int      $object   Translation.
 * @param string   $code     Language.
 * @return \WP_Error
 */
function hand_over( $original, $object, $code ) {
	/**
	 * Fires when a translation is finished, and somebody else has to read it and publish it.
	 *
	 * @param int    $original Post ID of the original.
	 * @param string $code     Language.
	 * @param int    $object   Post ID of the translation.
	 */
	do_action( 'openplug_translations_finished', $original->ID, $code, $object );
	return new \WP_Error( 'openplug_pending', __( 'Saved, and waiting for review: who can publish finds it among the tasks to read.', 'openplug-translations' ) );
}

/**
 * Dates of a post, for its translation.
 *
 * @param \WP_Post $original Original.
 * @return array
 */
function dates_of( $original ) {
	return array(
		'post_date'     => $original->post_date,
		'post_date_gmt' => $original->post_date_gmt,
		'edit_date'     => true,
	);
}

/**
 * Who can read a translation follows who can read its original: the password, private pages, planned ones, and those
 * that go back to being drafts before their time. A page that visitors already read is never taken away: see "offline"
 * in work.php.
 *
 * @param \WP_Post $original Original.
 * @param array    $link     Link.
 */
function follow_status( $original, array $link ) {
	$post = get_post( $link['object_id'] );
	if ( ! $post || 'trash' === $post->post_status ) {
		return;
	}
	$held = get_post_meta( $post->ID, HELD, true );
	$data = $post->post_password === $original->post_password ? array() : array( 'post_password' => $original->post_password );
	$keep = null; // What to remember, or an empty text to forget it.
	if ( 'private' === $original->post_status && in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		$data['post_status'] = 'private';
		$keep                = 'publish';
	} elseif ( 'publish' === $original->post_status && ( 'future' === $post->post_status || ( $held && ! $link['missing'] ) ) && 'publish' !== $post->post_status ) {
		$data['post_status'] = 'publish';
		$data               += dates_of( $original );
		$keep                = '';
	} elseif ( 'future' === $original->post_status && ( 'future' === $post->post_status || ( $held && ! $link['missing'] && 'draft' === $post->post_status ) ) && ( 'future' !== $post->post_status || $post->post_date_gmt !== $original->post_date_gmt ) ) {
		$data['post_status'] = 'future';
		$data               += dates_of( $original );
		$keep                = '';
	} elseif ( in_array( $original->post_status, array( 'draft', 'pending' ), true ) && 'future' === $post->post_status ) {
		$data['post_status'] = 'draft';
		$keep                = 'publish';
	}
	if ( $data ) {
		store_post( array( 'ID' => $post->ID ) + $data );
	}
	if ( null !== $keep ) {
		'' === $keep ? delete_post_meta( $post->ID, HELD ) : update_post_meta( $post->ID, HELD, $keep );
	}
}

/**
 * Pages under this one, translated before it, go under its translation.
 *
 * @param int    $original Original.
 * @param int    $object   Translation.
 * @param string $code     Language.
 */
function adopt_children( $original, $object, $code ) {
	$children = get_children(
		array(
			'post_parent' => $original,
			'post_type'   => translatable_types(),
			'fields'      => 'ids',
			QUERY_VAR     => 'all',
		)
	);
	prime( $children );
	foreach ( $children as $child ) {
		$group = group_of( $child );
		$own   = isset( $group['links'][ $code ] ) ? get_post( $group['links'][ $code ]['object_id'] ) : null;
		if ( $own && 0 === (int) $own->post_parent && 'trash' !== $own->post_status ) {
			store_post(
				array(
					'ID'          => $own->ID,
					'post_parent' => $object,
				)
			);
		}
	}
}

/**
 * Copies the custom fields, once, when a translation begins. Those of the theme and of other plugins are needed to
 * look the same; from then on each page has its own.
 *
 * @param int $from Original.
 * @param int $to   Translation.
 */
function copy_fields( $from, $to ) {
	$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', '_encloseme', '_pingme', '_elementor_css', '_openplug_seo_title', '_openplug_seo_description', '_openplug_seo_canonical', '_openplug_seo_main_category', '_openplug_seo_about', WRITTEN, HELD, REFERENCE, TRASHED, SKIP );

	/**
	 * Filters the custom fields that a new translation does not take from the original: an address written by hand, or
	 * texts that would stay in the wrong language.
	 *
	 * @param string[] $skip Names.
	 * @param int      $from Original.
	 */
	$skip = (array) apply_filters( 'openplug_translations_skip_fields', $skip, $from );
	foreach ( (array) get_post_meta( $from ) as $key => $values ) {
		if ( is_search_text( (string) $key ) || in_array( $key, $skip, true ) || metadata_exists( 'post', $to, $key ) ) {
			continue;
		}
		foreach ( $values as $value ) {
			add_post_meta( $to, wp_slash( $key ), wp_slash( maybe_unserialize( $value ) ) );
		}
	}
}

/**
 * Whether a custom field is a text for search engines or for sharing, whoever keeps it: a wrong language there is worse
 * than nothing.
 *
 * @param string $key Name of the field.
 * @return bool
 */
function is_search_text( $key ) {
	$words = (bool) preg_match( '~(seo|rank_math|aioseo|metadesc|opengraph|twitter|facebook).*(title|desc|keyw|focuskw|canonical)|metadesc|focuskw|_canonical~i', $key );

	/**
	 * Filters whether a custom field is a text for search engines, that a new translation does not take.
	 *
	 * @param bool   $words Whether it is.
	 * @param string $key   Name of the field.
	 */
	return (bool) apply_filters( 'openplug_translations_is_search_text', $words, $key );
}

/**
 * What a translation that follows takes from its original besides the layout: featured picture, template, format,
 * categories. Which of them is chosen in the settings: see sync.php.
 *
 * @param \WP_Post $original Original.
 * @param int      $object   Translation.
 * @param string   $code     Language.
 * @param array    $built    Page made again, or empty to leave footnotes and custom fields alone.
 * @param bool     $first    Whether the translation begins now: it takes everything, once.
 */
function follow_extras( $original, $object, $code, array $built = array(), $first = false ) {
	$kept = array_filter(
		array(
			'_thumbnail_id'     => $first || keeps_equal( 'picture' ),
			'_wp_page_template' => $first || keeps_equal( 'template' ),
		)
	);
	foreach ( array_keys( $kept ) as $key ) {
		$value = get_post_meta( $original->ID, $key, true );
		$value = '_thumbnail_id' === $key ? swap_picture( $value, $object ) : $value;
		if ( '' === $value || false === $value ) {
			delete_post_meta( $object, $key );
		} elseif ( get_post_meta( $object, $key, true ) !== $value ) {
			update_post_meta( $object, $key, wp_slash( $value ) );
		}
	}
	if ( isset( $built['footnotes'] ) && ( '' !== $built['footnotes'] || metadata_exists( 'post', $object, 'footnotes' ) ) ) {
		update_post_meta( $object, 'footnotes', wp_slash( $built['footnotes'] ) );
	}
	if ( isset( $built['fields'] ) ) {
		write_fields( $original->ID, $object, $built['fields'] );
	}
	$translated = translatable_taxonomies();
	foreach ( get_object_taxonomies( $original->post_type ) as $taxonomy ) {
		if ( TAXONOMY === $taxonomy || ! taxonomy_exists( $taxonomy ) || ( ! $first && ! keeps_equal( 'post_format' === $taxonomy ? 'format' : 'terms' ) ) ) {
			continue;
		}
		$terms = wp_get_object_terms( $original->ID, $taxonomy, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $terms ) ) {
			continue;
		}
		if ( in_array( $taxonomy, $translated, true ) ) {
			prime( $terms, 'term' );
			$own = array();
			foreach ( $terms as $term ) {
				$own[] = version_in( $term, $code, 'term' );
			}
			// Those somebody added by hand to the translation stay.
			foreach ( (array) wp_get_object_terms( $object, $taxonomy, array( 'fields' => 'ids' ) ) as $term ) {
				if ( language_of_object( $term, 'term' ) === $code && ! group_of( $term, 'term' )['links'] ) {
					$own[] = $term;
				}
			}
			$terms = $own;
		}
		$terms = array_values( array_unique( array_map( 'intval', array_filter( $terms ) ) ) );
		$now   = array_map( 'intval', (array) wp_get_object_terms( $object, $taxonomy, array( 'fields' => 'ids' ) ) );
		sort( $terms );
		sort( $now );
		if ( $terms !== $now ) {
			wp_set_object_terms( $object, $terms, $taxonomy );
		}
	}
}

/**
 * Keeps the translations up with an original that was saved, and the other way round.
 *
 * @param int      $id   Post ID.
 * @param \WP_Post $post Post.
 */
function on_saved( $id, $post ) {
	if ( is_saving() || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || in_array( $post->post_status, array( 'auto-draft', 'inherit', 'trash' ), true ) || ! in_array( $post->post_type, translatable_types(), true ) ) {
		return;
	}
	$group = group_of( $id );
	if ( ! $group['links'] ) {
		return;
	}
	$post = get_post( $id );
	if ( $group['original'] !== (int) $id ) {
		foreach ( $group['links'] as $code => $link ) {
			if ( $link['object_id'] === (int) $id && 'follows' === $link['mode'] ) {
				one_at_a_time(
					$group['original'],
					(string) $code,
					static function () use ( $group, $code, $post ) {
						take_back( $group['original'], (string) $code, $post );
					}
				);
			}
		}
		return;
	}
	$page = Page::of( $post );
	foreach ( array_keys( $group['links'] ) as $code ) {
		one_at_a_time(
			$id,
			(string) $code,
			static function () use ( $post, $page, $code ) {
				keep_up( $post, $page, (string) $code );
			}
		);
	}
}
add_action( 'wp_after_insert_post', __NAMESPACE__ . '\\on_saved', 20, 2 );

/**
 * The original has changed: looks at what it means for a translation.
 *
 * @param \WP_Post $original Original.
 * @param Page     $page     Its sentences.
 * @param string   $code     Language.
 */
function keep_up( $original, Page $page, $code ) {
	$link = read_link( $original->ID, $code );
	$post = $link ? get_post( $link['object_id'] ) : null;
	if ( ! $post ) {
		return;
	}
	if ( 'own' === $link['mode'] ) {
		// We only say how much of the original is different since somebody looked at it.
		$before = array_column( $link['sentences'], 'f' );
		$now    = wp_list_pluck( $page->units(), 'print' );
		update_changed( $original->ID, $code, count( array_diff( $now, $before ) ) + max( 0, count( array_diff( $before, $now ) ) - count( array_diff( $now, $before ) ) ) );
		return;
	}
	list( $list, $spare ) = match_sentences( $link['sentences'], $page->units(), $link['spare'] );
	$count                = count_sentences( $list );
	write_link(
		$original->ID,
		$code,
		array(
			'sentences' => $list,
			'spare'     => $spare,
		)
	);
	follow_status( $original, array( 'missing' => $count['new'] ) + $link );
	$post = get_post( $link['object_id'] );
	if ( ! $post || 'trash' === $post->post_status ) {
		return;
	}
	$online = in_array( $post->post_status, ONLINE, true );
	if ( $online && ( $link['waiting'] || $count['new'] ) ) {
		follow_extras( $original, $post->ID, $code );
		return; // It stays as it is until somebody finishes it.
	}
	if ( $link['waiting'] && get_post_meta( $post->ID, HELD, true ) ) {
		return; // Back from the Trash with words that were waiting: it goes online again as visitors knew it.
	}
	$built = $page->build( $list );
	if ( ! is_wp_error( $built ) ) {
		update_post_from( $original, $post->ID, $code, $built );
	}
}

/**
 * Writes only how many sentences changed, for a page on its own.
 *
 * @param int    $original Original.
 * @param string $code     Language.
 * @param int    $changed  How many.
 */
function update_changed( $original, $code, $changed ) {
	write_link( $original, $code, array( 'changed' => (int) $changed ) );
}

/**
 * Somebody changed a translation that follows, in the editor of WordPress. If only words changed, they become its
 * sentences. If more changed, the page goes on its own: otherwise the next change of the original would undo it.
 *
 * The page that is online can be older than the sentences we have, when some are waiting for Update. We know what it said
 * ("p" in each sentence), so only what the person really changed is taken, and the others go on waiting.
 *
 * @param int      $id   Original.
 * @param string   $code Language.
 * @param \WP_Post $post Translation, as it is now.
 */
function take_back( $id, $code, $post ) {
	$original = get_post( $id );
	$link     = read_link( $id, $code );
	if ( ! $original || ! $link ) {
		return;
	}
	$page = Page::of( $original );
	$list = match_sentences( $link['sentences'], $page->units(), $link['spare'] )[0];
	$own  = Page::of( $post );
	if ( same_page( $page->build( $list ), $post ) ) {
		return; // Nothing we keep has changed.
	}
	if ( ( $link['waiting'] || $link['missing'] ) && ! post_changed_by_hand( $post ) ) {
		// The page online is older than what we have, on purpose. Only a field written by hand is newer.
		$hand = changed_fields( $post->ID );
		$new  = $hand ? read_fields( $page, $own, $list, $hand ) : null;
		if ( $new && $new !== $list ) {
			write_link( $id, $code, array( 'sentences' => $new ) );
		}
		return;
	}
	$was = $list; // As visitors read them until now.
	foreach ( $list as $number => $sentence ) {
		if ( array_key_exists( 'p', $sentence ) ) {
			$was[ $number ]['t'] = $sentence['p'];
			unset( $was[ $number ]['p'] );
		}
	}
	$new = read_sentences( $page, $own, $was );
	if ( $new && same_page( $page->build( $new ), $post ) ) {
		$waiting = 0;
		$both    = array();
		foreach ( $new as $number => $sentence ) {
			if ( ! array_key_exists( 'p', $list[ $number ] ) ) {
				if ( $sentence['t'] !== $list[ $number ]['t'] ) {
					$both[] = $list[ $number ];
				}
				continue;
			}
			// Somebody else has a newer text for this one: it stays, and the other is among its earlier versions.
			if ( $sentence['t'] !== $was[ $number ]['t'] ) {
				$both[] = $sentence;
			}
			$new[ $number ] = array( 'p' => $sentence['t'] ) + $list[ $number ];
			$waiting        = 1;
		}
		keep_versions( $id, $code, $both );
		write_link(
			$id,
			$code,
			array(
				'sentences' => $new,
				'waiting'   => $waiting,
			)
		);
		remember( $new, $code );
		return;
	}
	if ( learn_swaps( $original, $post ) ) {
		take_back( $id, $code, $post ); // Only another picture, file or link: the page goes on following.
		return;
	}
	detach_translation( $post->ID );
	set_transient( 'openplug_translations_alone_' . $post->ID, 1, DAY_IN_SECONDS );
}

/**
 * Gives up what is not online yet: the translation goes back to what visitors read. What is given up stays among the
 * earlier versions of its sentences.
 *
 * @param int    $id   Post ID, of the original or of any translation.
 * @param string $code Language.
 * @return true|\WP_Error
 */
function give_up_waiting( $id, $code ) {
	$original = check_original( $id, $code );
	if ( is_wp_error( $original ) ) {
		return $original;
	}
	if ( ! can_translate( $original, $code ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate this page. Nothing was saved.', 'openplug-translations' ) );
	}
	return one_at_a_time(
		$original->ID,
		$code,
		static function () use ( $original, $code ) {
			$link = read_link( $original->ID, $code );
			if ( ! $link || ! $link['waiting'] ) {
				return new \WP_Error( 'openplug_waiting', __( 'Nothing is waiting: visitors already read what is here.', 'openplug-translations' ) );
			}
			$given = array();
			foreach ( $link['sentences'] as $number => $sentence ) {
				if ( array_key_exists( 'p', $sentence ) ) {
					$given[] = $sentence;
					$link['sentences'][ $number ]['t'] = $sentence['p'];
					unset( $link['sentences'][ $number ]['p'], $link['sentences'][ $number ]['m'] );
				}
			}
			keep_versions( $original->ID, $code, $given );
			return write_link(
				$original->ID,
				$code,
				array(
					'sentences' => $link['sentences'],
					'waiting'   => 0,
				)
			) ? true : save_failed();
		}
	);
}

/**
 * Whether the last saving of a post changed its texts.
 *
 * @param \WP_Post|null $post Post to ask about, or null to only listen.
 * @param \WP_Post|null $now  Post after the saving.
 * @param \WP_Post|null $was  Post before.
 * @return bool
 */
function post_changed_by_hand( $post = null, $now = null, $was = null ) {
	static $changed = array();
	if ( $now && $was ) {
		$changed[ $now->ID ] = $now->post_title !== $was->post_title || $now->post_excerpt !== $was->post_excerpt || $now->post_content !== $was->post_content;
	}
	return $post && ! empty( $changed[ $post->ID ] );
}
add_action(
	'post_updated',
	static function ( $id, $now, $was ) {
		post_changed_by_hand( null, $now, $was );
	},
	10,
	3
);

/**
 * Whether a post is, word by word, the page we would make. The editor may write spaces and signs in another way.
 *
 * @param array|\WP_Error $built Page made by us.
 * @param \WP_Post        $post  Post.
 * @return bool
 */
function same_page( $built, $post ) {
	if ( is_wp_error( $built ) ) {
		return false;
	}
	$built = with_swaps( $built, $post->ID );
	$plain = static function ( $html ) {
		$html = html_entity_decode( preg_replace( '~\s*/?>~', '>', (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( array( '~[\s\x{00A0}]+~u', '~> | <~' ), array( ' ', ' ' ), str_replace( array( '\\u003c', '\\u003e', '\\u0026', '\\u0022', '\\u002d', '\\u005c' ), array( '<', '>', '&', '"', '-', '\\' ), $html ) ) );
	};
	foreach ( array( 'post_title', 'post_excerpt', 'post_content' ) as $name ) {
		if ( $built[ $name ] !== $post->$name && $plain( $built[ $name ] ) !== $plain( $post->$name ) ) {
			return false;
		}
	}
	foreach ( isset( $built['fields'] ) ? $built['fields'] : array() as $key => $value ) {
		$own   = get_post_meta( $post->ID, (string) $key, true );
		$own   = words_of_value( $own );
		$value = words_of_value( $value );
		// A field that is empty on one side was never written there.
		if ( is_string( $own ) && '' !== $own && '' !== $value && $own !== $value && $plain( $value ) !== $plain( $own ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Takes the translations out of a page with the same layout.
 *
 * @param Page  $page Original.
 * @param Page  $own  Translated page.
 * @param array $list Sentences as we have them, to keep those that did not change.
 * @return array|null Null when the two pages don't have the same sentences.
 */
function read_sentences( Page $page, Page $own, array $list ) {
	if ( $page->outline() !== $own->outline() ) {
		return null;
	}
	$a    = units_by_part( $page );
	$b    = units_by_part( $own );
	$list = read_units( $a[''], $b[''], $list );
	return null === $list ? null : read_fields( $page, $own, $list );
}

/**
 * Takes the translations out of the custom fields of a page.
 *
 * @param Page          $page Original.
 * @param Page          $own  Translated page.
 * @param array         $list Sentences as we have them.
 * @param string[]|null $only Names of the fields to look at, or null for all.
 * @return array|null Null when a field does not have the same sentences.
 */
function read_fields( Page $page, Page $own, array $list, $only = null ) {
	$b = units_by_part( $own );
	foreach ( units_by_part( $page ) as $part => $units ) {
		if ( '' === $part || ! isset( $b[ $part ] ) || ( null !== $only && ! in_array( substr( $part, 6 ), $only, true ) ) ) {
			continue; // A field that was never written in the translation says nothing.
		}
		$list = read_units( $units, $b[ $part ], $list );
		if ( null === $list ) {
			return null;
		}
	}
	return $list;
}

/**
 * Sentences of a page, those of each custom field apart.
 *
 * @param Page $page Page.
 * @return array[] Part => sentences by number. The page itself has an empty name.
 */
function units_by_part( Page $page ) {
	$parts = array( '' => array() );
	foreach ( $page->units() as $number => $unit ) {
		$parts[ 0 === strpos( $unit->part, 'field:' ) ? $unit->part : '' ][ $number ] = $unit;
	}
	return $parts;
}

/**
 * Takes the translations out of some sentences.
 *
 * @param \stdClass[] $a    Those of the original, by number.
 * @param \stdClass[] $b    Those of the translation, in the same order.
 * @param array       $list Sentences as we have them.
 * @return array|null Null when they are not the same sentences.
 */
function read_units( array $a, array $b, array $list ) {
	if ( count( $a ) !== count( $b ) ) {
		return null;
	}
	$b = $a ? array_combine( array_keys( $a ), $b ) : array();
	foreach ( $a as $number => $unit ) {
		$text = $b[ $number ]->text;
		if ( $unit->part !== $b[ $number ]->part || $unit->kind !== $b[ $number ]->kind ) {
			return null;
		}
		// The marks of a translation can be in another order: each is the tag it was.
		$free = $unit->marks;
		$as   = array();
		foreach ( $b[ $number ]->marks as $n => $mark ) {
			$found = null;
			foreach ( $free as $m => $other ) {
				if ( $other['pair'] === $mark['pair'] && ( $other['raw'] === $mark['raw'] || ( isset( $b[ $number ]->swaps ) && swap_html( $other['raw'], $b[ $number ]->swaps ) === $mark['raw'] ) ) ) {
					$found = $m;
					break;
				}
			}
			if ( null === $found ) {
				return null; // A new link, or a new address of a link.
			}
			unset( $free[ $found ] );
			$as[ $n ] = $found;
		}
		$text = preg_replace_callback(
			'~<(/?)(\d+)(/?)>~',
			static function ( $match ) use ( $as ) {
				return '<' . $match[1] . $as[ (int) $match[2] ] . $match[3] . '>';
			},
			$text
		);
		if ( $text === $list[ $number ]['t'] || ( null === $list[ $number ]['t'] && fingerprint( $text ) === $unit->print ) ) {
			continue;
		}
		$list[ $number ]['t'] = $text;
		unset( $list[ $number ]['w'], $list[ $number ]['m'], $list[ $number ]['h'] );
	}
	return $list;
}

/**
 * From now on a translation is a page on its own: the original does not touch it any more.
 *
 * @param int $object Translation.
 * @return bool
 */
function detach_translation( $object ) {
	$group = group_of( $object );
	foreach ( $group['links'] as $code => $link ) {
		if ( $link['object_id'] === (int) $object ) {
			$original = get_post( $group['original'] );
			$whole    = read_link( $group['original'], (string) $code );
			// The sentences stay, for who changes their mind. From here on they tell what the original was like.
			$list = $original && $whole ? match_sentences( $whole['sentences'], Page::of( $original )->units(), $whole['spare'] ) : array( array(), array() );
			return write_link(
				$group['original'],
				(string) $code,
				array(
					'mode'      => 'own',
					'waiting'   => 0,
					'sentences' => $list[0],
					'spare'     => $list[1],
					'changed'   => 0,
					'missing'   => 0,
				)
			);
		}
	}
	return false;
}

/**
 * What happens if a page on its own goes back to following the original.
 *
 * @param int $object Translation.
 * @return array|\WP_Error same: whether nothing would be lost. missing: sentences without a translation. texts: texts of the page that would go away. sentences: for attach_translation().
 */
function look_before_attach( $object ) {
	$group    = group_of( $object );
	$original = get_post( $group['original'] );
	$post     = get_post( $object );
	$code     = $post ? post_language( $post->ID ) : '';
	$link     = $post ? read_link( $group['original'], $code ) : null;
	if ( ! $original || ! $link ) {
		return new \WP_Error( 'openplug_original', __( 'The original of this page is not there any more, so there is nothing to follow.', 'openplug-translations' ) );
	}
	$page = Page::of( $original );
	$own  = Page::of( $post );
	$list = match_sentences( $link['sentences'], $page->units(), $link['spare'] )[0];
	$read = read_sentences( $page, $own, $list );
	if ( $read && same_page( $page->build( $read ), $post ) ) {
		return array(
			'same'      => true,
			'missing'   => count_sentences( $read )['new'],
			'texts'     => array(),
			'sentences' => $read,
		);
	}
	$kept = array_column( $list, 't', 't' );
	return array(
		'same'      => false,
		'missing'   => count_sentences( $list )['new'],
		'texts'     => array_values(
			array_map(
				static function ( $unit ) {
					return to_field( $unit->text );
				},
				array_filter(
					$own->units(),
					static function ( $unit ) use ( $kept ) {
						return ! isset( $kept[ $unit->text ] );
					}
				)
			)
		),
		'sentences' => $list,
	);
}

/**
 * A page on its own follows the original again. The page as it was stays among its revisions.
 *
 * @param int  $object Translation.
 * @param bool $sure   Go on also where WordPress keeps no revisions.
 * @return int|\WP_Error ID of the revision with the page as it was, or 0.
 */
function attach_translation( $object, $sure = false ) {
	$look = look_before_attach( $object );
	if ( is_wp_error( $look ) ) {
		return $look;
	}
	$post     = get_post( $object );
	$group    = group_of( $object );
	$original = get_post( $group['original'] );
	$code     = post_language( $post->ID );
	$revision = 0;
	if ( ! $look['same'] ) {
		$revision = wp_save_post_revision( $post->ID );
		if ( ! $revision ) {
			$last     = wp_revisions_enabled( $post ) ? array_values( wp_get_post_revisions( $post->ID, array( 'numberposts' => 1 ) ) ) : array();
			$revision = $last && $last[0]->post_content === $post->post_content ? $last[0]->ID : 0;
		}
		if ( ( ! $revision || is_wp_error( $revision ) ) && ! $sure ) {
			return new \WP_Error( 'openplug_no_revision', __( 'WordPress keeps no older versions of this page, so what you wrote in it could not be brought back. Nothing was changed.', 'openplug-translations' ) );
		}
	}
	$online = in_array( $post->post_status, ONLINE, true );
	$count  = count_sentences( $look['sentences'] );
	write_link(
		$original->ID,
		$code,
		array(
			'mode'      => 'follows',
			'sentences' => $look['sentences'],
			'waiting'   => $online && $count['new'] ? 1 : 0,
		)
	);
	if ( ! $online || ! $count['new'] ) {
		$built = Page::of( $original )->build( $look['sentences'] );
		$done  = is_wp_error( $built ) ? $built : update_post_from( $original, $post->ID, $code, $built );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
	}
	return (int) $revision;
}

/**
 * Somebody looked at a page on its own, and it is up to date with the original.
 *
 * @param int $object Translation.
 * @return bool
 */
function mark_as_seen( $object ) {
	$group = group_of( $object );
	$link  = null;
	foreach ( $group['links'] as $code => $row ) {
		$link = $row['object_id'] === (int) $object ? read_link( $group['original'], (string) $code ) : $link;
	}
	$original = get_post( $group['original'] );
	if ( ! $link || ! $original || 'own' !== $link['mode'] ) {
		return false;
	}
	list( $list, $spare ) = match_sentences( $link['sentences'], Page::of( $original )->units(), $link['spare'] );
	return write_link(
		$original->ID,
		$link['language'],
		array(
			'sentences' => $list,
			'spare'     => $spare,
			'changed'   => 0,
			'missing'   => 0,
		)
	);
}

/**
 * Starts a translation as a whole copy, to change by hand: for pages made with a page builder, or by choice.
 *
 * @param int    $id   Original.
 * @param string $code Language.
 * @return int|\WP_Error Post ID of the copy, a draft.
 */
function start_on_its_own( $id, $code ) {
	$original = check_original( $id, $code );
	if ( is_wp_error( $original ) ) {
		return $original;
	}
	if ( is_translator() || ! can_translate( $original, $code ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate this page. Nothing was saved.', 'openplug-translations' ) );
	}
	return one_at_a_time(
		$original->ID,
		$code,
		static function () use ( $original, $code ) {
			$link = read_link( $original->ID, $code );
			if ( $link && get_post( $link['object_id'] ) ) {
				if ( 'trash' === get_post_status( $link['object_id'] ) ) {
					return new \WP_Error( 'openplug_trash', __( 'The translation of this page is in the Trash. Restore it from there, or delete it for good to start again.', 'openplug-translations' ) );
				}
				return $link['object_id'];
			}
			$page = Page::of( $original );
			$list = match_sentences( array(), $page->units() )[0];
			$copy = make_post( $original, $code, $page->build( $list ) );
			if ( is_wp_error( $copy ) ) {
				return $copy;
			}
			$link && delete_link( $link['object_id'] );
			return write_link(
				$original->ID,
				$code,
				array(
					'object_id' => $copy,
					'mode'      => 'own',
					'sentences' => $list,
					'missing'   => 0,
				)
			) ? $copy : save_failed();
		}
	);
}

/**
 * Says that a page written before is the translation of another.
 *
 * @param int    $id     Original.
 * @param int    $object The page that is already there.
 * @param string $code   Its language.
 * @return true|\WP_Error
 */
function connect_page( $id, $object, $code ) {
	$original = check_original( $id, $code );
	$post     = get_post( $object );
	if ( is_wp_error( $original ) ) {
		return $original;
	}
	if ( ! $post || $post->post_type !== $original->post_type || $post->ID === $original->ID ) {
		return new \WP_Error( 'openplug_connect', __( 'Choose another page of the same type. Nothing was changed.', 'openplug-translations' ) );
	}
	if ( ! can_translate( $original, $code ) || ! current_user_can( 'edit_post', $post->ID ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate this page. Nothing was saved.', 'openplug-translations' ) );
	}
	if ( group_of( $post->ID )['links'] ) {
		return new \WP_Error( 'openplug_connect', __( 'That page already has translations, or is one. Nothing was changed.', 'openplug-translations' ) );
	}
	if ( version_in( $original->ID, $code ) ) {
		/* translators: %s: name of a language. */
		return new \WP_Error( 'openplug_connect', sprintf( __( 'This page already has a translation in %s. Nothing was changed.', 'openplug-translations' ), language_name( $code ) ) );
	}
	if ( ! set_language( $post->ID, $code ) ) {
		return save_failed();
	}
	settle_slug( $post->ID );
	return write_link(
		$original->ID,
		$code,
		array(
			'object_id' => $post->ID,
			'mode'      => 'own',
			'sentences' => match_sentences( array(), Page::of( $original )->units() )[0],
			'missing'   => 0,
		)
	) ? true : save_failed();
}

/**
 * Categories and tags of a post, with their translation.
 *
 * @param \WP_Post $post Original.
 * @param string   $code Language.
 * @return array[] id, taxonomy, label (Category), name, translation.
 */
function terms_to_translate( $post, $code ) {
	$all = array();
	foreach ( array_intersect( get_object_taxonomies( $post->post_type ), translatable_taxonomies() ) as $taxonomy ) {
		$terms = wp_get_object_terms( $post->ID, $taxonomy );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$own   = get_term( version_in( $term->term_id, $code, 'term' ) );
			$all[] = array(
				'id'          => $term->term_id,
				'taxonomy'    => $taxonomy,
				'label'       => get_taxonomy( $taxonomy )->labels->singular_name,
				'name'        => wp_specialchars_decode( $term->name, ENT_QUOTES ),
				'translation' => $own instanceof \WP_Term ? wp_specialchars_decode( $own->name, ENT_QUOTES ) : '',
			);
		}
	}
	return $all;
}

/**
 * Copies the custom fields of a term that have more than one value, once, when its translation is made. The others follow
 * the original: see write_term_fields(). The texts for search engines are not copied: they would be in the wrong language.
 *
 * @param int $from Original.
 * @param int $to   Translation.
 */
function copy_term_fields( $from, $to ) {
	foreach ( (array) get_term_meta( $from ) as $key => $values ) {
		if ( is_search_text( (string) $key ) || metadata_exists( 'term', $to, $key ) ) {
			continue;
		}
		foreach ( $values as $value ) {
			add_term_meta( $to, wp_slash( (string) $key ), wp_slash( maybe_unserialize( $value ) ) );
		}
	}
}

/**
 * Translates a category, a tag or another term, and gives it to the posts already translated.
 *
 * @param int    $id   Term ID of the original.
 * @param string $code Language.
 * @param array  $data name, and also slug, description and texts (key, as term_texts() gives it => text). Without a name a translation keeps the one it has.
 * @return int|\WP_Error Term ID of the translation.
 */
function save_term( $id, $code, array $data ) {
	global $wpdb;
	$term = get_term( $id );
	if ( ! $term instanceof \WP_Term || ! in_array( $term->taxonomy, translatable_taxonomies(), true ) || ! isset( other_languages()[ $code ] ) || language_of_object( $term->term_id, 'term' ) === $code ) {
		return new \WP_Error( 'openplug_term', __( 'This can’t be translated. Nothing was saved.', 'openplug-translations' ) );
	}
	if ( ! can_translate_term( $term, $code ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate categories and tags. Nothing was saved.', 'openplug-translations' ) );
	}
	$own  = version_in( $term->term_id, $code, 'term' );
	$own  = $own && get_term( $own ) instanceof \WP_Term ? $own : 0;
	$name = isset( $data['name'] ) ? trim( wp_strip_all_tags( (string) $data['name'] ) ) : ( $own ? wp_specialchars_decode( get_term( $own )->name, ENT_QUOTES ) : '' );
	if ( '' === $name ) {
		return new \WP_Error( 'openplug_term', __( 'Write a name. Nothing was saved.', 'openplug-translations' ) );
	}
	$texts  = isset( $data['texts'] ) && is_array( $data['texts'] ) ? $data['texts'] : array();
	$values = array_filter(
		array(
			'slug'        => isset( $data['slug'] ) ? sanitize_title( (string) $data['slug'] ) : '',
			'description' => isset( $data['description'] ) ? (string) $data['description'] : '',
		)
	);
	if ( is_taxonomy_hierarchical( $term->taxonomy ) ) {
		$values['parent'] = $term->parent ? version_in( $term->parent, $code, 'term' ) : 0;
	}
	if ( $own ) {
		$done = wp_update_term( $own, $term->taxonomy, wp_slash( array( 'name' => $name ) + $values ) );
		is_wp_error( $done ) || write_link( $term->term_id, $code, array( 'print' => term_print( $term ) ), 'term' );
		$texts && ! is_wp_error( $done ) && save_term_texts( $term->term_id, $own, $code, $texts );
		return is_wp_error( $done ) ? $done : $own;
	}
	if ( empty( $values['slug'] ) ) {
		// "News" can be a category in two languages: the second one is news-en.
		$slug           = sanitize_title( $name );
		$values['slug'] = get_term_by( 'slug', $slug, $term->taxonomy ) ? $slug . '-' . $code : $slug;
	}
	$done = wp_insert_term( wp_slash( $name ), $term->taxonomy, wp_slash( $values ) );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	$own = (int) $done['term_id'];
	write_term_fields( $term->term_id, $own );
	copy_term_fields( $term->term_id, $own );
	if ( ! set_language( $own, $code, 'term' ) || ! write_link( $term->term_id, $code, array( 'object_id' => $own, 'print' => term_print( $term ) ), 'term' ) ) {
		wp_delete_term( $own, $term->taxonomy );
		return save_failed();
	}
	$texts && save_term_texts( $term->term_id, $own, $code, $texts );
	$table = links_table();
	// phpcs:ignore WordPress.DB -- Our table, once, when a category is translated.
	$posts = $wpdb->get_col( $wpdb->prepare( "SELECT l.object_id FROM $table l JOIN {$wpdb->term_relationships} r ON r.object_id = l.original_id WHERE l.kind = 'post' AND l.language = %s AND r.term_taxonomy_id = %d", $code, $term->term_taxonomy_id ) );
	foreach ( $posts as $post ) {
		wp_add_object_terms( (int) $post, $own, $term->taxonomy );
	}
	// Categories under this one, translated before it.
	foreach ( is_taxonomy_hierarchical( $term->taxonomy ) ? get_terms(
		array(
			'taxonomy'   => $term->taxonomy,
			'parent'     => $term->term_id,
			'hide_empty' => false,
			'fields'     => 'ids',
			QUERY_VAR    => 'all',
		)
	) : array() as $child ) {
		$below = version_in( (int) $child, $code, 'term' );
		if ( $below ) {
			wp_update_term( $below, $term->taxonomy, array( 'parent' => $own ) );
		}
	}
	return $own;
}

/**
 * How far a language is.
 *
 * @param string $code Language.
 * @return array{total:int,ready:int,changed:int,waiting:int,review:int,draft:int,missing:int} Pages, by state: see link_state(). Those of the main language are the total, without the ones that are not to translate.
 */
function progress( $code ) {
	global $wpdb;
	$types = array_diff( translatable_types(), array( 'wp_block' ) );
	$all   = array(
		'total'   => 0,
		'ready'   => 0,
		'changed' => 0,
		'waiting' => 0,
		'review'  => 0,
		'draft'   => 0,
		'missing' => 0,
	);
	if ( ! $types ) {
		return $all;
	}
	$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$table = links_table();
	// phpcs:disable WordPress.DB -- Counted in the dashboard only.
	$all['total'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_type IN ($in)" . language_sql( 'p.ID', main_language()['code'] ) . skip_sql( 'p.ID' ), $types ) );
	$rows         = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT ' . state_case() . " AS state, COUNT(*) AS number FROM $table l JOIN {$wpdb->posts} p ON p.ID = l.original_id AND p.post_status = 'publish' JOIN {$wpdb->posts} t ON t.ID = l.object_id AND t.post_status NOT IN ('trash', 'auto-draft') WHERE l.kind = 'post' AND l.language = %s AND p.post_type IN ($in)" . skip_sql( 'p.ID' ) . ' GROUP BY state',
			array_merge( array( $code ), array_values( $types ) )
		)
	);
	// phpcs:enable
	foreach ( (array) $rows as $row ) {
		$all[ $row->state ] = (int) $row->number;
	}
	$all['missing'] = max( 0, 2 * $all['total'] - array_sum( $all ) );
	return $all;
}

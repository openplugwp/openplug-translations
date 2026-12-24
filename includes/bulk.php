<?php
/**
 * The same thing for many pages: publishing what is ready, giving pages to a person, leaving some out.
 *
 * It goes on in small steps, so 200 pages don't stop the server: the page that is open asks for the next step, and if it
 * is closed WordPress goes on by itself. For each person there is one at a time. At the end it says how many went well,
 * and which did not and why.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * What can be done with many pages, for who is looking.
 *
 * @return array[] Name => label, question (or empty), languages (whether it is about some languages), page.
 */
function bulk_kinds() {
	$kinds = array();
	$sure  = is_translator() ? person_about( get_current_user_id() )['publish'] : current_user_can( 'publish_pages' );
	if ( function_exists( __NAMESPACE__ . '\\start_job_for' ) && current_user_can( 'manage_options' ) ) {
		$kinds['first'] = array( __( 'Prepare a first version', 'openplug-translations' ), '', true );
	}
	if ( can_give() ) {
		$kinds['give'] = array( __( 'Give to a person', 'openplug-translations' ), '', true );
	}
	if ( function_exists( __NAMESPACE__ . '\\download_for_translator' ) ) {
		$kinds['file'] = array( __( 'Download for a translator', 'openplug-translations' ), '', true );
	}
	if ( $sure ) {
		$kinds['publish'] = array( __( 'Publish those that are complete', 'openplug-translations' ), __( 'Publish the chosen translations? Visitors see them at once. Those with something missing, or that nobody has read, are left as they are.', 'openplug-translations' ), true );
		$kinds['update']  = array( __( 'Update those that are waiting', 'openplug-translations' ), '', true );
		$kinds['draft']   = array( __( 'Make drafts', 'openplug-translations' ), __( 'Make drafts of the chosen translations? Visitors don’t find them any more. Nothing is deleted.', 'openplug-translations' ), true );
	}
	if ( can_give() ) {
		$kinds['skip']   = array( __( 'Not to translate', 'openplug-translations' ), '', false );
		$kinds['unskip'] = array( __( 'To translate again', 'openplug-translations' ), '', false );
	}
	return $kinds;
}

/**
 * Does one thing for one page.
 *
 * @param string $what One of bulk_kinds(), except first and file.
 * @param int    $id   Original.
 * @param string $code Language.
 * @param array  $args person, due and note for "give"; unread (bool) for "publish" and "update": also what a machine wrote and nobody read.
 * @param bool   $try  Only says what would happen.
 * @return bool|\WP_Error True when it is done, false when there was nothing to do.
 */
function bulk_one( $what, $id, $code, array $args = array(), $try = false ) {
	if ( 'skip' === $what || 'unskip' === $what ) {
		if ( ! can_give() || ! has_language( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to change this page.', 'openplug-translations' ) );
		}
		if ( is_skipped( $id ) === ( 'skip' === $what ) ) {
			return false;
		}
		$try || ( 'skip' === $what ? update_post_meta( $id, SKIP, 1 ) : delete_post_meta( $id, SKIP ) );
		return true;
	}
	$post = check_original( $id, $code );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( 'give' === $what ) {
		$may = person_may( isset( $args['person'] ) ? $args['person'] : 0, $post, $code );
		if ( $try || is_wp_error( $may ) ) {
			return $may;
		}
		return give_task( $post->ID, $code, $args['person'], $args );
	}
	$links = group_of( $post->ID )['links'];
	$link  = isset( $links[ $code ] ) ? $links[ $code ] : null;
	$state = state_in( $post->ID, $code );
	if ( 'draft' === $what && ( ! $link || ! in_array( get_post_status( $link['object_id'] ), ONLINE, true ) ) ) {
		return false;
	}
	if ( 'publish' === $what && in_array( $state, array( 'ready', 'waiting', 'changed', 'original' ), true ) ) {
		return false; // Online already.
	}
	if ( 'update' === $what && 'waiting' !== $state && ! ( 'changed' === $state && $link['waiting'] ) ) {
		return false;
	}
	$own = $link && 'own' === $link['mode'];
	if ( $own && 'publish' === $what ) {
		return new \WP_Error( 'openplug_own', __( 'This page is on its own: publish it from the editor of WordPress.', 'openplug-translations' ) );
	}
	// A page on its own is no work for a translator, but it can go offline with the others.
	if ( ! ( $own ? current_user_can( 'edit_post', $link['object_id'] ) : can_translate( $post, $code ) ) || ! can_publish( $post ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to publish this page.', 'openplug-translations' ) );
	}
	if ( 'draft' === $what ) {
		if ( $try ) {
			return true;
		}
		delete_post_meta( $link['object_id'], HELD ); // Or it would go back online with the next change of the original.
		$done = store_post(
			array(
				'ID'          => $link['object_id'],
				'post_status' => 'draft',
			)
		);
		return is_wp_error( $done ) ? $done : true;
	}
	if ( ! $link || 'missing' === $state ) {
		return new \WP_Error( 'openplug_missing', __( 'It is not translated yet.', 'openplug-translations' ) );
	}
	if ( $link['missing'] ) {
		/* translators: 1: number of sentences, 2: all sentences. */
		return new \WP_Error( 'openplug_missing', sprintf( _n( '%1$s sentence of %2$s has no translation.', '%1$s sentences of %2$s have no translation.', $link['missing'], 'openplug-translations' ), number_format_i18n( $link['missing'] ), number_format_i18n( $link['total'] ) ) );
	}
	if ( $link['changed'] ) {
		/* translators: %s: number of sentences. */
		return new \WP_Error( 'openplug_changed', sprintf( _n( '%s sentence changed in the original: look at its translation first.', '%s sentences changed in the original: look at their translation first.', $link['changed'], 'openplug-translations' ), number_format_i18n( $link['changed'] ) ) );
	}
	if ( $link['unread'] && empty( $args['unread'] ) ) {
		/* translators: %s: number of sentences. */
		return new \WP_Error( 'openplug_unread', sprintf( _n( '%s sentence was translated automatically, and nobody has read it yet.', '%s sentences were translated automatically, and nobody has read them yet.', $link['unread'], 'openplug-translations' ), number_format_i18n( $link['unread'] ) ) );
	}
	if ( $try ) {
		return true;
	}
	$done = save_translation( $post->ID, $code, array(), array( 'publish' => true ) );
	return is_wp_error( $done ) && 'openplug_held' !== $done->get_error_code() ? $done : true;
}

/**
 * Hands some pages to the automatic translation: only what has sentences to translate. It counts them, says what it
 * costs, and waits for a yes.
 *
 * @param int[]    $ids   Originals.
 * @param string[] $codes Languages.
 * @return int|\WP_Error How many translations.
 */
function bulk_first( array $ids, array $codes ) {
	global $wpdb;
	if ( ! function_exists( __NAMESPACE__ . '\\start_job_for' ) || ! current_user_can( 'manage_options' ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'Only an administrator can start the automatic translation. Nothing was sent.', 'openplug-translations' ), array( 'status' => 403 ) );
	}
	if ( ! has_service() ) {
		return new \WP_Error( 'openplug_key', __( 'This needs a key of DeepL or Google: add it in “A first version, automatically”. Or ask your own AI, which needs no key. Nothing was sent.', 'openplug-translations' ) );
	}
	if ( is_running( job() ) ) {
		return new \WP_Error( 'openplug_busy', __( 'An automatic translation is already going on. Wait for it, or stop it, then choose these pages again.', 'openplug-translations' ) );
	}
	$types = translatable_types();
	$pairs = array();
	foreach ( $types && $codes ? array_chunk( array_map( 'intval', $ids ), 500 ) : array() as $some ) {
		$in = implode( ',', $some );
		// phpcs:disable WordPress.DB -- Our table. IDs are integers, codes and types are escaped.
		$whole = $wpdb->get_results( 'SELECT l.original_id, l.language FROM ' . links_table() . " l JOIN {$wpdb->posts} t ON t.ID = l.object_id WHERE l.kind = 'post' AND l.original_id IN ($in) AND ( t.post_status = 'trash' OR l.mode = 'own' OR l.missing = 0 )" );
		$good  = array_flip( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE ID IN ($in) AND post_type IN ('" . implode( "', '", array_map( 'esc_sql', $types ) ) . "')" . skip_sql( 'ID' ) ) );
		// phpcs:enable
		$done = array();
		foreach ( (array) $whole as $row ) {
			$done[ $row->original_id . ':' . $row->language ] = true;
		}
		foreach ( $some as $id ) {
			foreach ( isset( $good[ $id ] ) ? $codes : array() as $code ) {
				if ( ! isset( $done[ $id . ':' . $code ] ) ) {
					$pairs[] = array( $id, (string) $code );
				}
			}
		}
	}
	if ( ! $pairs ) {
		return new \WP_Error( 'openplug_nothing', __( 'These pages have nothing left to translate in these languages. Nothing was sent.', 'openplug-translations' ) );
	}
	$done = call_user_func( __NAMESPACE__ . '\\start_job_for', $pairs );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	if ( ! $done ) {
		return new \WP_Error( 'openplug_nothing', __( 'Nothing to send: these pages are complete, or an automatic translation is already open. Nothing was sent.', 'openplug-translations' ) );
	}
	return count( $pairs );
}

/**
 * Begins something for many pages, for who is looking.
 *
 * @param string   $what  One of bulk_kinds().
 * @param int[]    $ids   Originals.
 * @param string[] $codes Languages.
 * @param array    $args  See bulk_one().
 */
function start_bulk( $what, array $ids, array $codes, array $args = array() ) {
	$me = get_current_user_id();
	update_user_option(
		$me,
		'openplug_translations_bulk',
		array(
			'what'  => $what,
			'ids'   => array_values( array_unique( array_map( 'intval', $ids ) ) ),
			'codes' => bulk_kinds()[ $what ][2] ? array_values( $codes ) : array( '' ),
			'args'  => $args,
		)
	);
	save_bulk(
		array(
			'at'       => 0,
			'done'     => 0,
			'same'     => 0,
			'wrong'    => 0,
			'tries'    => 0,
			'stopped'  => false,
			'problems' => array(),
		)
	);
}

/**
 * What who is looking asked for many pages, and how far it is.
 *
 * @return array|null what, ids, codes, args, total, at, done, same, wrong (how many), problems (the first ones: ID, language, why), stopped.
 */
function bulk() {
	$me   = get_current_user_id();
	$list = $me ? get_user_option( 'openplug_translations_bulk', $me ) : null;
	$now  = $list ? get_user_option( 'openplug_translations_bulk_at', $me ) : null;
	if ( ! is_array( $list ) || ! is_array( $now ) || ! isset( $list['what'], $list['ids'], $list['codes'], $now['at'] ) ) {
		return null;
	}
	return $list + $now + array( 'total' => count( $list['ids'] ) * count( $list['codes'] ) );
}

/**
 * Whether there is something left to do.
 *
 * @param array|null $bulk See bulk().
 * @return bool
 */
function is_bulk_running( $bulk ) {
	return $bulk && ! $bulk['stopped'] && $bulk['at'] < $bulk['total'];
}

/**
 * Writes how far it is. The list of the pages is written only once.
 *
 * @param array $now See bulk().
 */
function save_bulk( array $now ) {
	update_user_option( get_current_user_id(), 'openplug_translations_bulk_at', array_intersect_key( $now, array_flip( array( 'at', 'done', 'same', 'wrong', 'tries', 'stopped', 'problems' ) ) ) );
}

/**
 * Forgets it.
 */
function forget_bulk() {
	delete_user_option( get_current_user_id(), 'openplug_translations_bulk' );
	delete_user_option( get_current_user_id(), 'openplug_translations_bulk_at' );
	wp_clear_scheduled_hook( 'openplug_translations_bulk', array( get_current_user_id() ) );
}

/**
 * Goes on for some seconds. One at a time for each person.
 *
 * @param int $seconds For how long.
 */
function run_bulk( $seconds ) {
	global $wpdb;
	$me   = get_current_user_id();
	$name = substr( md5( $wpdb->prefix . DB_NAME ), 0, 12 ) . '_openplug_bulk_' . $me;
	if ( '0' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return; // Another page of the same person is on it.
	}
	try {
		wp_cache_delete( $me, 'user_meta' ); // It may have gone on since this page was asked.
		$end  = microtime( true ) + $seconds;
		$bulk = bulk();
		if ( ! is_bulk_running( $bulk ) ) {
			return;
		}
		$event = array( $me );
		wp_next_scheduled( 'openplug_translations_bulk', $event ) || wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'openplug_translations_bulk', $event );
		$many = count( $bulk['codes'] );
		while ( is_bulk_running( $bulk ) && microtime( true ) < $end ) {
			$id   = $bulk['ids'][ (int) floor( $bulk['at'] / $many ) ];
			$code = (string) $bulk['codes'][ $bulk['at'] % $many ];
			// Written before: a page that stops PHP must not stop all the others.
			++$bulk['tries'];
			save_bulk( $bulk );
			$done = $bulk['tries'] > 2 ? new \WP_Error( 'openplug_broken', __( 'It could not be done, after some attempts.', 'openplug-translations' ) ) : bulk_one( $bulk['what'], $id, $code, $bulk['args'] );
			if ( is_wp_error( $done ) ) {
				++$bulk['wrong'];
				if ( count( $bulk['problems'] ) < 100 ) {
					$bulk['problems'][] = array( $id, $code, $done->get_error_message() );
				}
			} else {
				++$bulk[ $done ? 'done' : 'same' ];
			}
			++$bulk['at'];
			$bulk['tries'] = 0;
			save_bulk( $bulk );
			if ( 0 === $bulk['at'] % 20 ) {
				wp_cache_delete( $me, 'user_meta' ); // "Stop" was pressed on another page?
				$other = bulk();
				if ( ! $other || $other['stopped'] ) {
					return;
				}
			}
		}
		is_bulk_running( $bulk ) || wp_clear_scheduled_hook( 'openplug_translations_bulk', $event );
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

/**
 * How many went well, in words.
 *
 * @param array $bulk See bulk().
 * @return string
 */
function bulk_words( array $bulk ) {
	$n     = number_format_i18n( $bulk['done'] );
	$words = array(
		/* translators: %s: number of translations. */
		'give'    => _n( '%s page is with the person you chose.', '%s pages are with the person you chose.', $bulk['done'], 'openplug-translations' ),
		/* translators: %s: number of translations. */
		'publish' => _n( '%s translation is online.', '%s translations are online.', $bulk['done'], 'openplug-translations' ),
		/* translators: %s: number of translations. */
		'update'  => _n( '%s translation is up to date for visitors.', '%s translations are up to date for visitors.', $bulk['done'], 'openplug-translations' ),
		/* translators: %s: number of translations. */
		'draft'   => _n( '%s translation is a draft now.', '%s translations are drafts now.', $bulk['done'], 'openplug-translations' ),
		/* translators: %s: number of pages. */
		'skip'    => _n( '%s page is not to translate any more: it is out of the counts.', '%s pages are not to translate any more: they are out of the counts.', $bulk['done'], 'openplug-translations' ),
		/* translators: %s: number of pages. */
		'unskip'  => _n( '%s page is to translate again.', '%s pages are to translate again.', $bulk['done'], 'openplug-translations' ),
	);
	$line  = isset( $words[ $bulk['what'] ] ) ? sprintf( $words[ $bulk['what'] ], $n ) : '';
	if ( $bulk['same'] ) {
		/* translators: %s: number of translations. */
		$line .= ' ' . sprintf( _n( 'For %s there was nothing to do.', 'For %s there was nothing to do.', $bulk['same'], 'openplug-translations' ), number_format_i18n( $bulk['same'] ) );
	}
	return $line;
}

/**
 * Prints how it is going, or how it went. What went well is said once; what did not stays until somebody closes it.
 */
function render_bulk() {
	$bulk = bulk();
	if ( ! $bulk ) {
		return;
	}
	$running = is_bulk_running( $bulk );
	echo '<div id="openplug-bulk" class="openplug-said ' . ( $running ? '' : ( $bulk['wrong'] || $bulk['stopped'] ? 'is-warning' : 'is-good' ) ) . '" data-running="' . ( $running ? 1 : 0 ) . '" role="status">';
	render_bulk_report( $bulk );
	echo '</div>';
	if ( ! $running && ! $bulk['wrong'] && ! $bulk['stopped'] ) {
		forget_bulk();
	}
}

/**
 * Prints the inside of it.
 *
 * @param array $bulk See bulk().
 */
function render_bulk_report( array $bulk ) {
	if ( is_bulk_running( $bulk ) ) {
		$kinds = bulk_kinds();
		/* translators: 1: what is being done, 2: how many are done, 3: all of them. */
		echo '<p class="openplug-job-line">' . esc_html( sprintf( __( '%1$s: %2$s of %3$s.', 'openplug-translations' ), isset( $kinds[ $bulk['what'] ] ) ? $kinds[ $bulk['what'] ][0] : '', number_format_i18n( $bulk['at'] ), number_format_i18n( $bulk['total'] ) ) ) . ' <progress max="' . (int) $bulk['total'] . '" value="' . (int) $bulk['at'] . '" aria-hidden="true"></progress></p><p class="description">' . esc_html__( 'You can close this page: it goes on by itself, more slowly.', 'openplug-translations' ) . '</p><div class="openplug-said-buttons">';
		echo '<div class="hide-if-js">';
		button_form( 'bulk_go', __( 'Go on now', 'openplug-translations' ) );
		echo '</div>';
		button_form( 'bulk_stop', __( 'Stop', 'openplug-translations' ) );
		echo '</div>';
		return;
	}
	if ( $bulk['stopped'] ) {
		/* translators: 1: how many are done, 2: all of them. */
		echo '<p>' . esc_html( sprintf( __( 'Stopped after %1$s of %2$s.', 'openplug-translations' ), number_format_i18n( $bulk['at'] ), number_format_i18n( $bulk['total'] ) ) ) . '</p>';
	}
	echo '<p>' . esc_html( bulk_words( $bulk ) ) . '</p>';
	if ( $bulk['wrong'] ) {
		/* translators: %s: number of translations. */
		echo '<details class="openplug-failed" open><summary>' . esc_html( sprintf( _n( '%s was left as it is, and this is why', '%s were left as they are, and this is why', $bulk['wrong'], 'openplug-translations' ), number_format_i18n( $bulk['wrong'] ) ) ) . '</summary><ul>';
		_prime_post_caches( wp_list_pluck( $bulk['problems'], 0 ), false, false );
		foreach ( $bulk['problems'] as $one ) {
			$post = get_post( $one[0] );
			$name = $post ? post_name( $post ) : '#' . $one[0];
			echo '<li>' . ( '' === $one[1] ? esc_html( $name ) : '<a href="' . esc_url( translate_url( $one[0], $one[1] ) ) . '">' . esc_html( $name ) . '</a> (' . esc_html( language_name( $one[1] ) ) . ')' ) . ': ' . esc_html( $one[2] ) . '</li>';
		}
		if ( $bulk['wrong'] > count( $bulk['problems'] ) ) {
			/* translators: %s: number of translations. */
			echo '<li>' . esc_html( sprintf( __( 'and %s more', 'openplug-translations' ), number_format_i18n( $bulk['wrong'] - count( $bulk['problems'] ) ) ) ) . '</li>';
		}
		echo '</ul></details>';
	}
	echo '<div class="openplug-said-buttons">';
	button_form( 'bulk_close', __( 'Close', 'openplug-translations' ) );
	echo '</div>';
}

/**
 * Prints the bar above the list: which pages, what to do with them, in which languages. The boxes of the pages are in
 * the table, and belong to this form by its name.
 *
 * @param array $filters Filters of the list, see list_filters().
 * @param int   $here    Pages on this page of the list.
 * @param int   $all     Pages in the whole list.
 */
function render_bulk_bar( array $filters, $here, $all ) {
	$kinds = bulk_kinds();
	if ( ! $kinds ) {
		return;
	}
	$codes = languages_of();
	echo '<form method="post" id="openplug-bulk-form" class="openplug-bulk-bar" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="openplug_translations_bulk"><input type="hidden" name="filters" value="' . esc_attr( http_build_query( $filters ) ) . '">';
	wp_nonce_field( 'openplug_translations_bulk' );
	echo '<div class="openplug-bulk-which"><label class="hide-if-no-js"><input type="checkbox" class="openplug-bulk-here"> ' . esc_html__( 'Choose all on this page', 'openplug-translations' ) . '</label>';
	if ( $all > $here ) {
		/* translators: %s: number of pages. */
		echo '<label><input type="checkbox" name="everything" value="1"> ' . esc_html( sprintf( __( 'All %s of this list', 'openplug-translations' ), number_format_i18n( $all ) ) ) . '</label>';
	}
	/* translators: %s: number of pages. */
	echo '<span class="openplug-bulk-count" role="status" data-words="' . esc_attr__( '%s chosen', 'openplug-translations' ) . '"></span></div>';
	echo '<div class="openplug-bulk-what"><label class="screen-reader-text" for="openplug-bulk-what">' . esc_html__( 'What to do with the chosen pages', 'openplug-translations' ) . '</label><select id="openplug-bulk-what" name="what" required><option value="">' . esc_html__( 'With the chosen pages…', 'openplug-translations' ) . '</option>';
	foreach ( $kinds as $name => $kind ) {
		echo '<option value="' . esc_attr( $name ) . '" data-ask="' . esc_attr( $kind[1] ) . '" data-languages="' . ( $kind[2] ? 1 : 0 ) . '">' . esc_html( $kind[0] ) . '</option>';
	}
	echo '</select>';
	if ( count( $codes ) > 1 ) {
		echo '<fieldset class="openplug-bulk-languages"><legend>' . esc_html__( 'In', 'openplug-translations' ) . '</legend>';
		foreach ( $codes as $code ) {
			echo '<label><input type="checkbox" name="codes[]" value="' . esc_attr( $code ) . '"' . checked( '' === $filters['into'] || $filters['into'] === $code, true, false ) . '> ' . esc_html( language_name( $code ) ) . '</label> ';
		}
		echo '</fieldset>';
	} else {
		echo '<input type="hidden" name="codes[]" value="' . esc_attr( (string) reset( $codes ) ) . '">';
	}
	echo '</div>';
	if ( isset( $kinds['give'] ) ) {
		echo '<fieldset class="openplug-bulk-more" data-for="give"><legend class="screen-reader-text">' . esc_html__( 'Give to a person', 'openplug-translations' ) . '</legend>';
		render_give_fields( people_to_give(), 'bulk' );
		echo '</fieldset>';
	}
	if ( isset( $kinds['file'] ) ) {
		echo '<p class="openplug-bulk-more" data-for="file"><label>' . esc_html__( 'Format', 'openplug-translations' ) . ' <select name="format"><option value="xliff">' . esc_html__( 'XLIFF, for translators and agencies', 'openplug-translations' ) . '</option><option value="xliff2">' . esc_html__( 'XLIFF 2.0', 'openplug-translations' ) . '</option><option value="csv">' . esc_html__( 'CSV, for Excel', 'openplug-translations' ) . '</option></select></label> <label><input type="checkbox" name="only" value="1" checked> ' . esc_html__( 'Only what is still to translate', 'openplug-translations' ) . '</label></p>';
	}
	if ( isset( $kinds['publish'] ) ) {
		echo '<p class="openplug-bulk-more" data-for="publish update"><label><input type="checkbox" name="unread" value="1"> ' . esc_html__( 'Also those translated automatically that nobody has read', 'openplug-translations' ) . '</label></p>';
	}
	if ( isset( $kinds['first'] ) ) {
		echo '<p class="openplug-bulk-more description" data-for="first">' . esc_html__( 'First we count the words and tell you what it costs. Nothing is sent before you say yes.', 'openplug-translations' ) . '</p>';
	}
	echo '<p class="openplug-bulk-go"><button type="submit" class="button">' . esc_html__( 'Do it for the chosen pages', 'openplug-translations' ) . '</button></p></form>';
}

on_form(
	'bulk',
	static function () {
		$kinds   = bulk_kinds();
		$what    = sent_text( 'what' );
		$filters = array();
		wp_parse_str( sent_text( 'filters' ), $filters );
		$filters = list_filters( $filters );
		$codes   = array_values( array_intersect( languages_of(), sent_list( 'codes' ) ) );
		$ids     = array_filter( array_map( 'absint', sent_list( 'ids' ) ) );
		if ( ! isset( $kinds[ $what ] ) ) {
			end_list_form( __( 'Choose what to do with the pages. Nothing has changed.', 'openplug-translations' ), 'error', $filters );
		}
		if ( '' !== sent_text( 'everything' ) ) {
			$ids = work_query(
				$filters['show'],
				array(
					'posts_per_page' => 10000,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				) + list_query( $filters )
			)->posts;
		}
		if ( ! $ids ) {
			end_list_form( __( 'Choose some pages first. Nothing has changed.', 'openplug-translations' ), 'error', $filters );
		}
		if ( $kinds[ $what ][2] && ! $codes ) {
			end_list_form( __( 'Choose at least one language. Nothing has changed.', 'openplug-translations' ), 'error', $filters );
		}
		$args = array( 'unread' => '' !== sent_text( 'unread' ) );
		if ( 'first' === $what ) {
			$done = bulk_first( $ids, $codes );
			/* translators: %s: number of translations. */
			end_list_form( is_wp_error( $done ) ? $done->get_error_message() : sprintf( _n( '%s translation to prepare. Above you find how many words it is and about how much it costs: nothing is sent before you say yes.', '%s translations to prepare. Above you find how many words they are and about how much they cost: nothing is sent before you say yes.', $done, 'openplug-translations' ), number_format_i18n( $done ) ), is_wp_error( $done ) ? 'error' : 'success', $filters );
		}
		if ( 'file' === $what ) {
			$format = sent_text( 'format' );
			$done   = download_for_translator( $ids, $codes, in_array( $format, array( 'xliff', 'xliff2', 'csv' ), true ) ? $format : 'xliff', '' !== sent_text( 'only' ) );
			end_list_form( $done->get_error_message(), 'error', $filters ); // With a file to send the request has already ended.
		}
		if ( 'give' === $what ) {
			$args['person'] = absint( sent_text( 'person' ) );
			$args['due']    = sent_text( 'due' );
			$args['note']   = sent_text( 'note' );
			if ( ! $args['person'] ) {
				end_list_form( __( 'Choose the person. Nothing has changed.', 'openplug-translations' ), 'error', $filters );
			}
		}
		if ( is_bulk_running( bulk() ) ) {
			end_list_form( __( 'Something else is still going on. Wait for it, or stop it, then try again.', 'openplug-translations' ), 'error', $filters );
		}
		start_bulk( $what, $ids, $codes, $args );
		/* translators: 1: what was done, 2: number of pages. */
		History::note( __( 'Many pages changed together', 'openplug-translations' ), null, array( 'detail' => sprintf( __( '%1$s · pages: %2$s', 'openplug-translations' ), $kinds[ $what ][0], number_format_i18n( count( $ids ) ) ) ) );
		run_bulk( 5 );
		end_list_form( '', 'success', $filters );
	},
	''
);
on_form(
	'bulk_go',
	static function () {
		run_bulk( 15 );
		end_list_form();
	},
	''
);
on_form(
	'bulk_stop',
	static function () {
		$bulk = bulk();
		if ( $bulk ) {
			save_bulk( array( 'stopped' => true ) + $bulk );
			wp_clear_scheduled_hook( 'openplug_translations_bulk', array( get_current_user_id() ) );
		}
		end_list_form();
	},
	''
);
on_form(
	'bulk_close',
	static function () {
		forget_bulk();
		end_list_form();
	},
	''
);

// The page that is open goes on with it.
add_action(
	'wp_ajax_openplug_translations_bulk',
	static function () {
		check_ajax_referer( 'openplug_translations_bulk_step' );
		if ( ! current_user_can( capability() ) ) {
			wp_send_json_error( null, 403 );
		}
		run_bulk( 5 );
		wp_cache_delete( get_current_user_id(), 'user_meta' );
		$bulk = bulk();
		ob_start();
		$bulk && render_bulk_report( $bulk );
		wp_send_json_success(
			array(
				'html'    => ob_get_clean(),
				'running' => is_bulk_running( $bulk ),
			)
		);
	}
);

/**
 * The action that does one thing for many pages.
 *
 * @param array $language See abilities.php.
 * @return array[]
 */
function bulk_actions( array $language ) {
	return array(
		'change-many-pages' => array(
			'label'       => __( 'Do something with many pages', 'openplug-translations' ),
			'told'        => __( 'Many pages changed together', 'openplug-translations' ),
			'description' => 'Does one thing for many translations: publishes those that are complete, updates those corrected and not online yet, makes drafts of those online, marks pages that nobody has to translate, or prepares a first version with the translation service. Those that are not ready are left as they are, and the answer says why. Use preview first, and publish only if the person said so.',
			'kind'        => 'change',
			'capability'  => capability(),
			'input'       => array(
				'do'          => array(
					'type'        => 'string',
					'enum'        => array( 'publish', 'update', 'make-drafts', 'not-to-translate', 'to-translate', 'first-version' ),
					'description' => 'publish: puts online the complete ones. update: shows to visitors the corrections that wait. make-drafts: takes them away from visitors. not-to-translate and to-translate: about the whole page, in every language; those pages leave the counts. first-version: counts the words for the translation service of the site, and waits for the person to say yes on the page of the plugin.',
				),
				'pages'       => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 200,
					'items'       => array( 'type' => 'integer' ),
					'description' => 'IDs of the originals, from list-pages.',
				),
				'languages'   => array(
					'type'        => 'array',
					'items'       => $language,
					'description' => 'Codes. Without them, every language.',
				),
				'also_unread' => array(
					'type'        => 'boolean',
					'description' => 'For publish and update, true: also those with sentences written by a machine that no person has read. Ask the person first.',
				),
				'preview'     => array(
					'type'        => 'boolean',
					'description' => 'true: says what would happen, and changes nothing.',
				),
			),
			'required'    => array( 'do', 'pages' ),
			'returns'     => 'done (page and language), nothing_to_do (how many), problems (page, language and why), not_reached (when time was over: repeat with these pages), and undo.',
			'run'         => __NAMESPACE__ . '\\act_bulk',
		),
	);
}

/**
 * Action: does one thing for many pages.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_bulk( array $input ) {
	$names = array(
		'publish'          => 'publish',
		'update'           => 'update',
		'make-drafts'      => 'draft',
		'not-to-translate' => 'skip',
		'to-translate'     => 'unskip',
		'first-version'    => 'first',
	);
	$back  = array(
		'publish'          => 'make-drafts',
		'not-to-translate' => 'to-translate',
		'to-translate'     => 'not-to-translate',
	);
	$what  = $names[ $input['do'] ];
	$kinds = bulk_kinds();
	$all   = languages_of();
	$codes = empty( $input['languages'] ) ? $all : array_values( array_intersect( $all, $input['languages'] ) );
	$ids   = array_values( array_unique( $input['pages'] ) );
	if ( ! isset( $kinds[ $what ] ) ) {
		return new \WP_Error( 'openplug_forbidden', 'The person signed in may not do this, or this site has nothing that does it. Nothing has changed.', array( 'status' => 403 ) );
	}
	if ( ! $codes || ( ! empty( $input['languages'] ) && count( $codes ) < count( array_unique( $input['languages'] ) ) ) ) {
		return new \WP_Error( 'openplug_language', 'Among these languages one is not on the site, or not among those of the person signed in. They can use: ' . implode( ', ', $all ) . '. Nothing has changed.', array( 'status' => 400 ) );
	}
	if ( 'first' === $what ) {
		if ( ! empty( $input['preview'] ) ) {
			return new \WP_Error( 'openplug_preview', 'first-version is already a preview: it only counts, and nothing is sent before the person says yes. Repeat without preview. Nothing has changed.', array( 'status' => 400 ) );
		}
		$done = bulk_first( $ids, $codes );
		return is_wp_error( $done ) ? $done : array(
			'done'          => $done,
			'what_happens'  => 'The words are being counted. The person finds how many they are and about what they cost, and says yes, at ' . settings()->url( 'pages' ),
			'nothing_to_do' => count( $ids ) * count( $codes ) - $done,
		);
	}
	$codes    = $kinds[ $what ][2] ? $codes : array( '' );
	$try      = ! empty( $input['preview'] );
	$done     = array();
	$same     = 0;
	$problems = array();
	$left     = array();
	$end      = microtime( true ) + 25;
	prime( $ids );
	foreach ( $ids as $id ) {
		if ( microtime( true ) > $end ) {
			$left[] = $id;
			continue;
		}
		foreach ( $codes as $code ) {
			$answer = bulk_one( $what, $id, $code, array( 'unread' => ! empty( $input['also_unread'] ) ), $try );
			$one    = array( 'page' => $id ) + ( '' === $code ? array() : array( 'language' => $code ) );
			if ( is_wp_error( $answer ) ) {
				$problems[] = $one + array( 'why' => $answer->get_error_message() );
			} elseif ( $answer ) {
				$done[] = $one;
			} else {
				++$same;
			}
		}
	}
	$undo = null;
	if ( $done && ! $try && isset( $back[ $input['do'] ] ) ) {
		$pages = array_values( array_unique( array_column( $done, 'page' ) ) );
		// Going back must not touch the languages that were online before.
		$exact = '' === $codes[0] || 1 === count( $codes ) || count( $done ) === count( $pages ) * count( $codes );
		$undo  = $exact ? array(
			'action' => 'openplug-translations/change-many-pages',
			'input'  => array(
				'do'    => $back[ $input['do'] ],
				'pages' => $pages,
			) + ( '' === $codes[0] ? array() : array( 'languages' => $codes ) ),
		) : null;
	}
	return array(
		'preview'       => $try,
		'done'          => $done,
		'nothing_to_do' => $same,
		'problems'      => $problems,
		'not_reached'   => $left,
		'undo'          => $undo,
	);
}

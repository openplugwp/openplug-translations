<?php
/**
 * The first version of many pages, written by a service: counted first, then done in small steps in the background. And
 * the new sentences of a page that changed, prepared by themselves when the settings say so.
 *
 * It fills only the sentences without a translation. What it writes is a draft, or waits next to the page that is
 * online: visitors see nothing of it until a person has read the page and pressed Publish. For a sentence whose original
 * changed it keeps a proposal ("q" in the sentence) next to the translation there is, and never over it.
 *
 * The pages to do are in an option written once, because on a large site the list is long. What changes at every step is
 * a small array: phase (count, ask, work, stopped, done), user, list (number of the list), at (place in the list), did
 * and total (pages), sizes (what is missing in each language, see empty_size()), codes, old and site (what the person
 * chose), built (pages left out), failed (the first that went wrong, and why), bad (how many), first (the first page to
 * read), error, tries, until (a pause).
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Name of the job in the options and among the scheduled events.
 */
const JOB = 'openplug_translations_job';

/**
 * Name of the option with the pages to do: number of the list, and the IDs of each language with commas between them.
 */
const JOB_LIST = 'openplug_translations_list';

/**
 * Name of the option with the pages that changed, to prepare: ID => user, attempts and moment.
 */
const REFRESH = 'openplug_translations_refresh';

/**
 * Name of the option that says how much was sent by itself this month: month, characters and what went wrong.
 */
const SENT = 'openplug_translations_sent';

/**
 * The job, if there is one.
 *
 * @return array|null
 */
function job() {
	$job = get_option( JOB );
	return is_array( $job ) && isset( $job['phase'], $job['list'] ) ? $job : null;
}

/**
 * Whether the job is doing something by itself.
 *
 * @param array|null $job Job.
 * @return bool
 */
function is_running( $job ) {
	return $job && in_array( $job['phase'], array( 'count', 'work' ), true );
}

/**
 * Writes the job, and asks WordPress to go on with it if it is not finished.
 *
 * @param array $job  Job.
 * @param int   $wait Seconds to wait before going on, when the service asks for a pause.
 */
function save_job( array $job, $wait = 0 ) {
	$job['until'] = $wait ? time() + $wait : 0;
	update_option( JOB, $job, false );
	if ( $wait || ! is_running( $job ) ) {
		wp_clear_scheduled_hook( JOB );
	}
	if ( is_running( $job ) || get_option( REFRESH ) ) {
		wake_job( $wait ? $wait : MINUTE_IN_SECONDS );
	}
}

/**
 * Asks WordPress to call us later, unless it already does.
 *
 * @param int $wait Seconds.
 */
function wake_job( $wait ) {
	if ( ! wp_next_scheduled( JOB ) ) {
		wp_schedule_single_event( time() + $wait, JOB );
	}
}

/**
 * Forgets the job. What it translated stays.
 */
function close_job() {
	delete_option( JOB );
	delete_option( JOB_LIST );
}

/**
 * Whether somebody pressed Stop. Asked to the database: the page that works has its own memory.
 *
 * @return bool
 */
function job_is_stopped() {
	global $wpdb;
	return (bool) $wpdb->get_var( "SELECT option_id FROM {$wpdb->options} WHERE option_name = 'openplug_translations_stop'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Begins to count what is missing, or changed. It only looks at pages that visitors can already read, and at the texts
 * that are not in a page.
 *
 * @return bool Whether there is something to look at.
 */
function start_job() {
	global $wpdb;
	$types = translatable_types();
	$list  = array();
	$table = links_table();
	foreach ( $types ? array_map( 'strval', array_keys( other_languages() ) ) : array() as $code ) {
		$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB -- Once, when somebody asks. The pieces are ours.
		$list[ $code ] = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN $table l ON l.kind = 'post' AND l.original_id = p.ID AND l.language = %s
				LEFT JOIN {$wpdb->posts} t ON t.ID = l.object_id
				WHERE p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ($in)" . language_sql( 'p.ID', main_language()['code'] ) . skip_sql( 'p.ID' ) . "
				AND ( l.id IS NULL OR t.ID IS NULL OR ( l.mode = 'follows' AND l.missing + l.changed > 0 AND t.post_status <> 'trash' ) )
				ORDER BY " . order_sql( 'p' ),
				array_merge( array( $code ), array_values( $types ) )
			)
		);
		// phpcs:enable
		$list[ $code ][] = 0; // The texts that are not in a page.
	}
	return begin_job( $list );
}

/**
 * Begins to count what is missing in some pages, chosen by the person in the list.
 *
 * @param array[] $pairs Each an original and a language: array( 12, 'en' ).
 * @return bool Whether there is something to look at.
 */
function start_job_for( array $pairs ) {
	$list = array();
	foreach ( $pairs as $pair ) {
		list( $id, $code ) = array( (int) $pair[0], (string) $pair[1] );
		$original          = check_original( $id, $code );
		if ( ! is_wp_error( $original ) && can_translate( $original, $code ) ) {
			$list[ $code ][ $original->ID ] = $original->ID;
		}
	}
	return begin_job( $list );
}

/**
 * Writes the list of a new job, once, and the job.
 *
 * @param array[] $list Language => IDs of the originals. 0 stands for the texts that are not in a page.
 * @return bool Whether there is something to look at.
 */
function begin_job( array $list ) {
	$list = array_filter( $list );
	$name = uniqid( '', true );
	delete_option( 'openplug_translations_stop' );
	update_option(
		JOB_LIST,
		array(
			'name'  => $name,
			'pages' => array_map(
				static function ( $ids ) {
					return implode( ',', $ids );
				},
				$list
			),
		),
		false
	);
	save_job(
		array(
			'phase'  => $list ? 'count' : 'ask',
			'user'   => get_current_user_id(),
			'list'   => $name,
			'at'     => 0,
			'did'    => 0,
			'total'  => array_sum( array_map( 'count', $list ) ),
			'sizes'  => array(),
			'codes'  => array_map( 'strval', array_keys( $list ) ),
			'old'    => true,
			'site'   => false,
			'built'  => 0,
			'failed' => array(),
			'bad'    => 0,
			'first'  => null,
			'error'  => '',
			'tries'  => 0,
		)
	);
	return (bool) $list;
}

/**
 * What has to be done at a place of the list.
 *
 * @param array $job Job.
 * @return array|null Original and language, or null after the last one.
 */
function job_place( array $job ) {
	static $kept = null;
	if ( null === $kept || $kept['name'] !== $job['list'] ) {
		$saved = get_option( JOB_LIST );
		if ( ! is_array( $saved ) || ! isset( $saved['name'], $saved['pages'] ) || $saved['name'] !== $job['list'] ) {
			return null;
		}
		foreach ( $saved['pages'] as $code => $ids ) {
			$saved['pages'][ $code ] = explode( ',', $ids );
		}
		$kept = $saved;
	}
	$at = $job['at'];
	foreach ( $kept['pages'] as $code => $ids ) {
		if ( $at < count( $ids ) ) {
			return array( (int) $ids[ $at ], (string) $code );
		}
		$at -= count( $ids );
	}
	return null;
}

/**
 * What there is to do in a language, before counting.
 *
 * @return int[] pages, words and characters of sentences without a translation; old_pages (where only old sentences are to do), old (sentences whose original changed), old_words, old_characters; known (sentences that have a translation on another page: they cost nothing); site, site_words, site_characters (texts that are not in a page).
 */
function empty_size() {
	return array_fill_keys( array( 'pages', 'words', 'characters', 'old_pages', 'old', 'old_words', 'old_characters', 'known', 'site', 'site_words', 'site_characters' ), 0 );
}

/**
 * How many pages a job that was counted has, with what the person chose.
 *
 * @param array $job Job.
 * @return int
 */
function job_total( array $job ) {
	$total = 0;
	foreach ( array_intersect_key( $job['sizes'], array_flip( $job['codes'] ) ) as $size ) {
		$total += $size['pages'] + ( $job['old'] ? $size['old_pages'] : 0 ) + ( $job['site'] && $size['site'] ? 1 : 0 );
	}
	return $total;
}

/**
 * How many characters a job that was counted sends, with what the person chose.
 *
 * @param array $job Job.
 * @return int
 */
function job_characters( array $job ) {
	$total = 0;
	foreach ( array_intersect_key( $job['sizes'], array_flip( $job['codes'] ) ) as $size ) {
		$total += $size['characters'] + ( $job['old'] ? $size['old_characters'] : 0 ) + ( $job['site'] ? $size['site_characters'] : 0 );
	}
	return $total;
}

/**
 * What a service can do in a page: the sentences without a translation, and those whose original changed and that have
 * no proposal yet. What the memory knows is not sent to anybody.
 *
 * @param int    $id   Original.
 * @param string $code Language.
 * @return array|null post, page (its sentences), new and old (key => text, as in the editor), known (how many the memory has). Null when the page is made elsewhere, or is on its own.
 */
function page_work( $id, $code ) {
	$post = get_post( $id );
	$link = read_link( $id, $code );
	if ( ! $post || ( $link ? 'follows' !== $link['mode'] : is_built( $id ) ) ) {
		return null;
	}
	$page = Page::of( $post );
	$list = match_sentences( $link ? $link['sentences'] : array(), $page->units(), $link ? $link['spare'] : array() )[0];
	$full = complete_from_memory( $list, $page->units(), $code );
	$work = array(
		'post'  => $post,
		'page'  => $page,
		'new'   => array(),
		'old'   => array(),
		'known' => 0,
	);
	$seen = array();
	foreach ( $page->units() as $number => $unit ) {
		if ( null !== $full[ $number ]['t'] && null === $list[ $number ]['t'] ) {
			++$work['known'];
			continue;
		}
		$kind = null === $full[ $number ]['t'] ? 'new' : ( isset( $list[ $number ]['w'] ) && ! isset( $list[ $number ]['q'] ) ? 'old' : '' );
		if ( '' !== $kind && ! isset( $seen[ $kind . $unit->print ] ) ) {
			$seen[ $kind . $unit->print ] = true; // The same words twice on a page are paid once.
			$work[ $kind ][ $unit->key ]  = to_field( $unit->text );
		}
	}
	return $work;
}

/**
 * Asks the service for the sentences of a page, and saves them as something to read.
 *
 * @param array  $work As page_work() answers.
 * @param string $code Language.
 * @param bool   $old  Whether to ask also for those whose original changed.
 * @return true|\WP_Error
 */
function write_by_service( array $work, $code, $old ) {
	$id    = $work['post']->ID;
	$texts = $work['new'] + ( $old ? $work['old'] : array() );
	$done  = $texts ? translate_fields( $texts, $code, about_page( $work['post'], $work['page'] ) ) : array();
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	$new = array_intersect_key( $done, $work['new'] );
	if ( $new || $work['known'] ) {
		$saved = save_translation(
			$id,
			$code,
			$new,
			array(
				'auto' => array_keys( $new ),
				'fill' => true,
			)
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
	}
	$new = array_diff_key( $done, $new );
	return $new ? keep_proposals( $id, $code, $new ) : true;
}

/**
 * Writes the proposals of a service next to the translations whose original changed. The translation stays as it is.
 *
 * @param int      $id    Original.
 * @param string   $code  Language.
 * @param string[] $texts Key of the sentence => proposal.
 * @return true|\WP_Error
 */
function keep_proposals( $id, $code, array $texts ) {
	return one_at_a_time(
		$id,
		$code,
		static function () use ( $id, $code, $texts ) {
			$link = read_link( $id, $code );
			$post = get_post( $id );
			if ( ! $link || ! $post || 'follows' !== $link['mode'] ) {
				return true; // Somebody put it on its own in the meantime.
			}
			$page                 = Page::of( $post );
			list( $list, $spare ) = match_sentences( $link['sentences'], $page->units(), $link['spare'] );
			$known                = array();
			foreach ( $texts as $key => $text ) {
				$known[ strtok( (string) $key, '-' ) ] = $text;
			}
			foreach ( $page->units() as $number => $unit ) {
				$text = isset( $known[ $unit->print ], $list[ $number ]['w'] ) ? from_field( $known[ $unit->print ], $unit ) : null;
				if ( null !== $text ) {
					$list[ $number ]['q'] = $text;
				}
			}
			return write_link(
				$id,
				$code,
				array(
					'sentences' => $list,
					'spare'     => $spare,
				)
			) ? true : save_failed();
		}
	);
}

/**
 * Texts that are not in a page and have no translation: name and tagline of the site, menus, categories and tags in use.
 * The words of the theme are not here: many are fine as they are.
 *
 * @param string $code Language.
 * @return array{texts:string[],lines:array} texts: number => text to translate. lines: the same numbers => place and original, or the ID of a term.
 */
function site_work( $code ) {
	$work = array(
		'texts' => array(),
		'lines' => array(),
	);
	foreach ( site_texts() as $text ) {
		if ( '' === text_in( $text['original'], $text['place'], $code ) && preg_match( '~\pL~u', $text['original'] ) ) {
			$work['texts'][] = $text['original'];
			$work['lines'][] = array( $text['place'], $text['original'] );
		}
	}
	foreach ( translatable_taxonomies() as $taxonomy ) {
		$terms = current_user_can( get_taxonomy( $taxonomy )->cap->edit_terms ) ? get_terms(
			array(
				'taxonomy' => $taxonomy,
				'number'   => 500,
				'orderby'  => 'count',
				'order'    => 'DESC',
				QUERY_VAR  => main_language()['code'],
			)
		) : array();
		$terms = is_wp_error( $terms ) ? array() : $terms;
		prime( wp_list_pluck( $terms, 'term_id' ), 'term' );
		foreach ( $terms as $term ) {
			if ( ! version_in( $term->term_id, $code, 'term' ) ) {
				$work['texts'][] = wp_specialchars_decode( $term->name, ENT_QUOTES );
				$work['lines'][] = $term->term_id;
			}
		}
	}
	return $work;
}

/**
 * Asks the service for the texts that are not in a page, and saves them. Visitors read them at once: the person chose it.
 *
 * @param string $code Language.
 * @return true|\WP_Error
 */
function write_site_by_service( $code ) {
	$work = site_work( $code );
	$done = translate_fields( $work['texts'], $code, array( 'title' => wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) ) );
	if ( is_wp_error( $done ) ) {
		return $done;
	}
	$failed = null;
	foreach ( $done as $number => $text ) {
		$line = $work['lines'][ $number ];
		if ( is_array( $line ) ) {
			save_text( $line[1], $text, $line[0], $code );
		} else {
			$saved  = save_term( $line, $code, array( 'name' => $text ) );
			$failed = is_wp_error( $saved ) ? $saved : $failed;
		}
	}
	return $failed ? $failed : true;
}

/**
 * Words and characters of some texts, without their marks.
 *
 * @param string[] $texts Texts.
 * @return int[] Words and characters.
 */
function measure( array $texts ) {
	$words      = 0;
	$characters = 0;
	foreach ( $texts as $text ) {
		$text        = preg_replace( '~</?\d+/?>~', '', $text );
		$words      += (int) preg_match_all( "~[\\pL\\pN]+(?:['’-][\\pL\\pN]+)*~u", $text );
		$characters += mb_strlen( $text );
	}
	return array( $words, $characters );
}

/**
 * Does something that must not happen twice at the same time, or nothing if somebody is on it.
 *
 * @param callable $do What to do.
 */
function alone( $do ) {
	global $wpdb;
	$name = substr( md5( $wpdb->prefix . DB_NAME ), 0, 12 ) . '_openplug_job';
	if ( '0' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $name ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return;
	}
	try {
		$do();
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

/**
 * Works for some seconds, then leaves the rest for later. One at a time.
 *
 * @param int $seconds For how long.
 */
function run_job( $seconds ) {
	alone(
		static function () use ( $seconds ) {
			$end = microtime( true ) + $seconds;
			while ( microtime( true ) < $end ) {
				wp_cache_delete( JOB, 'options' );
				$job = job();
				if ( ! is_running( $job ) || ! is_active() ) {
					return;
				}
				if ( job_is_stopped() ) { // Before the pause: Stop is answered at once.
					delete_option( 'openplug_translations_stop' );
					'count' === $job['phase'] ? close_job() : save_job(
						array(
							'phase' => 'stopped',
							'error' => '',
						) + $job
					);
					return;
				}
				if ( $job['until'] > time() || ! job_step( $job ) ) {
					return;
				}
			}
		}
	);
}

/**
 * One page: counts it, or translates it.
 *
 * @param array $job Job.
 * @return bool Whether to go on at once.
 */
function job_step( array $job ) {
	$place = job_place( $job );
	while ( $place && 'work' === $job['phase'] && ( ! in_array( $place[1], $job['codes'], true ) || ( ! $place[0] && ! $job['site'] ) ) ) {
		++$job['at']; // A language, or something else, that the person left out.
		$place = job_place( $job );
	}
	if ( ! $place ) {
		$job = array(
			'phase' => 'count' === $job['phase'] ? 'ask' : 'done',
			'at'    => 0,
			'tries' => 0,
			'total' => 'count' === $job['phase'] ? job_total( $job ) : $job['total'],
		) + $job;
		save_job( $job );
		return false;
	}
	list( $id, $code ) = $place;
	// Written before: a page that stops PHP must not stop all the others.
	++$job['tries'];
	save_job( $job );
	$failed = '';
	$worked = false;
	if ( $job['tries'] > 5 ) {
		$failed = __( 'It could not be read or saved, after some attempts.', 'openplug-translations' );
	} elseif ( ! isset( other_languages()[ $code ] ) ) {
		$worked = false; // The language is not there any more.
	} elseif ( 'count' === $job['phase'] ) {
		$job = count_place( $job, $id, $code );
	} else {
		$work = $id ? page_work( $id, $code ) : null;
		$done = true;
		if ( ! $id ) {
			$worked = true;
			$done   = write_site_by_service( $code );
		} elseif ( $work && ( $work['new'] || $work['known'] || ( $job['old'] && $work['old'] ) ) ) {
			$worked = true;
			$done   = write_by_service( $work, $code, $job['old'] );
		}
		if ( is_wp_error( $done ) ) {
			$why = $done->get_error_code();
			if ( in_array( $why, array( 'openplug_key', 'openplug_quota' ), true ) || ( 'openplug_slow' === $why && $job['tries'] >= 5 ) ) {
				save_job(
					array(
						'phase' => 'stopped',
						'error' => $done->get_error_message(),
						'tries' => 0,
					) + $job
				);
				return false;
			}
			if ( in_array( $why, array( 'openplug_slow', 'openplug_busy' ), true ) ) {
				save_job( array( 'error' => $done->get_error_message() ) + $job, 60 * $job['tries'] );
				return false;
			}
			$failed = $done->get_error_message();
		} elseif ( $worked && $id && ! $job['first'] ) {
			$job['first'] = array( $id, $code );
		}
	}
	if ( '' !== $failed ) {
		++$job['bad'];
		if ( count( $job['failed'] ) < 100 ) {
			$post            = $id ? get_post( $id ) : null;
			$job['failed'][] = array( $id, $code, $post ? post_name( $post ) : ( $id ? '#' . $id : __( 'Texts of the site', 'openplug-translations' ) ), $failed );
		}
	}
	$job['did']  += $worked || 'count' === $job['phase'] || '' !== $failed ? 1 : 0;
	$job['tries'] = 0;
	$job['error'] = '';
	++$job['at'];
	save_job( $job );
	return true;
}

/**
 * Counts what is to do in a page, or in the texts that are not in a page.
 *
 * @param array  $job  Job.
 * @param int    $id   Original, or 0.
 * @param string $code Language.
 * @return array The job, with its sizes.
 */
function count_place( array $job, $id, $code ) {
	$size = isset( $job['sizes'][ $code ] ) ? $job['sizes'][ $code ] : empty_size();
	if ( ! $id ) {
		$texts                    = site_work( $code )['texts'];
		$size['site']            += count( $texts );
		list( $words, $letters )  = measure( $texts );
		$size['site_words']      += $words;
		$size['site_characters'] += $letters;
	} else {
		$work = page_work( $id, $code );
		if ( null === $work ) {
			++$job['built'];
			return $job;
		}
		$size['known']          += $work['known'];
		$size['old']            += count( $work['old'] );
		list( $words, $letters ) = measure( $work['new'] );
		$size['words']          += $words;
		$size['characters']     += $letters;
		list( $words, $letters ) = measure( $work['old'] );
		$size['old_words']      += $words;
		$size['old_characters'] += $letters;
		if ( $work['new'] || $work['known'] ) {
			++$size['pages'];
		} elseif ( $work['old'] ) {
			++$size['old_pages'];
		}
	}
	if ( array_filter( $size ) ) {
		$job['sizes'][ $code ] = $size;
	}
	return $job;
}

/**
 * Begins to translate what was counted, or goes on after a stop. The person has seen how much it is, and said yes.
 *
 * @param string[]|null $codes Languages, or null for all of them. After a stop they stay the ones of before.
 * @param bool          $old   Whether also the sentences whose original changed.
 * @param bool          $site  Whether also the texts that are not in a page: visitors read them at once.
 * @return true|\WP_Error
 */
function go_on_with_job( $codes = null, $old = true, $site = false ) {
	$job = job();
	if ( ! $job || ! in_array( $job['phase'], array( 'ask', 'stopped' ), true ) ) {
		return new \WP_Error( 'openplug_job', __( 'There is nothing to begin: first count the words. Nothing was sent.', 'openplug-translations' ) );
	}
	if ( 'ask' === $job['phase'] ) {
		$job['codes'] = array_values( array_intersect( array_map( 'strval', array_keys( $job['sizes'] ) ), null === $codes ? $job['codes'] : $codes ) );
		$job['old']   = (bool) $old;
		$job['site']  = (bool) $site;
		$job['total'] = job_total( $job );
		$job['at']    = 0;
		$job['did']   = 0;
		if ( ! $job['codes'] ) {
			return new \WP_Error( 'openplug_job', __( 'Choose at least one language. Nothing was sent.', 'openplug-translations' ) );
		}
		if ( ! $job['total'] ) {
			return new \WP_Error( 'openplug_job', __( 'With these choices there is nothing to translate. Nothing was sent.', 'openplug-translations' ) );
		}
	}
	delete_option( 'openplug_translations_stop' );
	save_job(
		array(
			'phase' => 'work',
			'user'  => get_current_user_id(),
			'error' => '',
			'tries' => 0,
		) + $job
	);
	return true;
}

/**
 * Asks the job to stop, wherever it is running.
 */
function stop_job() {
	update_option( 'openplug_translations_stop', 1, false );
	run_job( 1 ); // If nobody is on it right now, it stops here.
}

/**
 * Goes on in the background, as the person who began: only what that person can do is done.
 */
function continue_job() {
	$job = job();
	if ( is_running( $job ) ) {
		$user = get_userdata( $job['user'] );
		if ( ! $user || ! user_can( $user, 'manage_options' ) ) {
			save_job(
				array(
					'phase' => 'stopped',
					'error' => __( 'Whoever began is not an administrator any more. Go on, and it continues in your name.', 'openplug-translations' ),
				) + $job
			);
			return;
		}
		wp_set_current_user( $user->ID );
		run_job( 20 );
	}
	if ( get_option( REFRESH ) ) {
		run_refresh( 20 );
	}
}
add_action( JOB, __NAMESPACE__ . '\\continue_job' );

/**
 * An original was saved: if its translations have something new to write, and the settings say so, it is prepared in a
 * few minutes. Not at once: who writes saves many times.
 *
 * @param int $id Post ID.
 */
function plan_refresh( $id ) {
	if ( is_saving() || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) || ! is_active() || ! settings()->get( 'refresh' ) || 'publish' !== get_post_status( $id ) ) {
		return;
	}
	$group = group_of( $id );
	$todo  = array_filter(
		$group['original'] === (int) $id ? $group['links'] : array(),
		static function ( $link ) {
			return 'follows' === $link['mode'] && $link['missing'] + $link['changed'];
		}
	);
	if ( ! $todo || ! has_service() ) {
		return;
	}
	$plan        = get_option( REFRESH, array() );
	$plan        = is_array( $plan ) ? $plan : array();
	$plan[ $id ] = array( get_current_user_id(), 0, time() );
	update_option( REFRESH, $plan, false );
	wake_job( 3 * MINUTE_IN_SECONDS );
}
add_action( 'wp_after_insert_post', __NAMESPACE__ . '\\plan_refresh', 30 );

/**
 * Prepares the new sentences of the pages that changed.
 *
 * @param int $seconds For how long.
 */
function run_refresh( $seconds ) {
	alone(
		static function () use ( $seconds ) {
			$end  = microtime( true ) + $seconds;
			$plan = get_option( REFRESH );
			$wait = 0;
			foreach ( is_array( $plan ) && is_active() && settings()->get( 'refresh' ) && has_service() ? $plan : array() as $id => $about ) {
				if ( microtime( true ) > $end ) {
					break;
				}
				// Written before: a page that stops PHP must not stop all the others.
				plan_again( $id, $about, $about[1] < 5 ? array( $about[0], $about[1] + 1, $about[2] ) : null );
				if ( $about[1] >= 5 ) {
					continue;
				}
				wp_set_current_user( $about[0] ); // Only what that person can do is done.
				$done = refresh_page( (int) $id );
				if ( is_wp_error( $done ) ) {
					if ( in_array( $done->get_error_code(), array( 'openplug_slow', 'openplug_busy' ), true ) ) {
						$wait = 5 * MINUTE_IN_SECONDS * ( $about[1] + 1 );
						break;
					}
					note_sent( 0, $done->get_error_message() );
					if ( in_array( $done->get_error_code(), array( 'openplug_key', 'openplug_quota', 'openplug_limit' ), true ) ) {
						delete_option( REFRESH ); // The others would find the same. They are still to do in the list.
						break;
					}
				}
				plan_again( $id, array( $about[0], $about[1] + 1, $about[2] ), null );
			}
			if ( ! settings()->get( 'refresh' ) || ! has_service() ) {
				delete_option( REFRESH ); // Turned off in the meantime.
			}
			wp_cache_delete( REFRESH, 'options' );
			if ( get_option( REFRESH ) ) {
				wake_job( $wait ? $wait : MINUTE_IN_SECONDS );
			}
		}
	);
}

/**
 * Changes a page of the plan, or takes it away, unless somebody saved it again in the meantime.
 *
 * @param int        $id  Original.
 * @param array      $was What the plan said.
 * @param array|null $now What it says from now on, or null to take it away.
 */
function plan_again( $id, array $was, $now ) {
	wp_cache_delete( REFRESH, 'options' );
	$plan = get_option( REFRESH );
	if ( ! is_array( $plan ) || ! isset( $plan[ $id ] ) || $plan[ $id ][2] !== $was[2] ) {
		return;
	}
	if ( null === $now ) {
		unset( $plan[ $id ] );
	} else {
		$plan[ $id ] = $now;
	}
	$plan ? update_option( REFRESH, $plan, false ) : delete_option( REFRESH );
}

/**
 * Prepares the new sentences of one page, in the languages where it is already translated.
 *
 * @param int $id Original.
 * @return true|\WP_Error
 */
function refresh_page( $id ) {
	foreach ( group_of( $id )['links'] as $code => $link ) {
		$code     = (string) $code;
		$original = check_original( $id, $code );
		if ( 'follows' !== $link['mode'] || is_wp_error( $original ) || ! can_translate( $original, $code ) || in_array( get_post_status( $link['object_id'] ), array( false, 'trash' ), true ) ) {
			continue;
		}
		$work = page_work( $id, $code );
		if ( ! $work || ( ! $work['new'] && ! $work['old'] ) ) {
			continue;
		}
		$size  = measure( $work['new'] + $work['old'] )[1];
		$limit = (int) settings()->get( 'limit' );
		if ( $limit && sent_this_month()['characters'] + $size > $limit ) {
			return new \WP_Error( 'openplug_limit', __( 'The characters you allow each month are finished. The pages you changed are in the list, and you can translate them when you want.', 'openplug-translations' ) );
		}
		$done = write_by_service( $work, $code, true );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		note_sent( $size );
	}
	return true;
}

/**
 * How much was sent by itself this month.
 *
 * @return array{characters:int,error:string}
 */
function sent_this_month() {
	$sent = get_option( SENT );
	$now  = is_array( $sent ) && isset( $sent['month'] ) && gmdate( 'Y-m' ) === $sent['month'];
	return array(
		'characters' => $now ? (int) $sent['characters'] : 0,
		'error'      => $now ? (string) $sent['error'] : '',
	);
}

/**
 * Adds to what was sent by itself this month.
 *
 * @param int    $characters How many.
 * @param string $error      What went wrong. Empty when it went well: what was wrong before is solved.
 */
function note_sent( $characters, $error = '' ) {
	update_option(
		SENT,
		array(
			'month'      => gmdate( 'Y-m' ),
			'characters' => sent_this_month()['characters'] + $characters,
			'error'      => $error,
		),
		false
	);
}

<?php
/**
 * The work to do: what comes next, saving what somebody wrote in the editor, and the summary of the week.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * On an original: nobody has to translate it. It is left out of the counts and of what comes next.
 */
const SKIP = '_openplug_translations_skip';

/**
 * States of a translation with something to write. In the others somebody reads, or presses a button.
 */
const TO_WRITE = array( 'missing', 'draft', 'changed' );

/**
 * SQL that leaves out the pages that are not to translate.
 *
 * @param string $column Column with the ID.
 * @param string $only   NOT IN, or IN to find only those.
 * @return string Starts with AND.
 */
function skip_sql( $column, $only = 'NOT IN' ) {
	global $wpdb;
	return " AND $column $only ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '" . SKIP . "' )";
}

/**
 * Whether a page is not to translate.
 *
 * @param int $id Original.
 * @return bool
 */
function is_skipped( $id ) {
	return (bool) get_post_meta( $id, SKIP, true );
}

/**
 * SQL that says how a translation is, for a query where l is the link and t the translated post.
 *
 * @param string $state ready, changed, waiting, draft or review: see link_state().
 * @return string
 */
function state_sql( $state ) {
	$online  = "t.post_status IN ('publish', 'private', 'future')";
	$offline = "t.post_status NOT IN ('publish', 'private', 'future', 'trash', 'auto-draft')";
	$whole   = "( l.mode = 'follows' AND l.total > 0 AND l.changed + l.missing = 0 )";
	$states  = array(
		'ready'   => "$online AND l.changed + l.missing + l.waiting = 0",
		'changed' => "$online AND l.changed + l.missing > 0",
		'waiting' => "$online AND l.changed + l.missing = 0 AND l.waiting > 0",
		'review'  => "$offline AND $whole",
		'draft'   => "$offline AND NOT $whole",
	);
	return $states[ $state ];
}

/**
 * SQL that gives the state of a translation, for the same query as state_sql().
 *
 * @return string
 */
function state_case() {
	$case = 'CASE WHEN t.ID IS NULL THEN \'missing\'';
	foreach ( array( 'ready', 'changed', 'waiting', 'review', 'draft' ) as $state ) {
		$case .= ' WHEN ' . state_sql( $state ) . " THEN '$state'";
	}
	return $case . ' ELSE \'missing\' END';
}

/**
 * Order in which pages are worth translating: the home, then the other pages, then the rest, patterns last.
 *
 * @param string $table Name of the posts in the query.
 * @return string
 */
function order_sql( $table ) {
	return $table . '.ID = ' . (int) front_page() . " DESC, $table.post_type = 'page' DESC, $table.post_type = 'wp_block', $table.post_type, $table.menu_order, $table.post_date, $table.ID";
}

/**
 * The next page to translate: the home first, then what has changed, what was begun, and what is missing.
 *
 * @param int    $not  A page to leave out, the one being translated.
 * @param string $code Language, or empty for the first one with something to do.
 * @param bool   $only Only pages with something to write here. Otherwise, at the end, also those to read and to put online. Who can't publish only gets the first ones.
 * @return array|null id, code, state and title.
 */
function next_to_translate( $not = 0, $code = '', $only = false ) {
	global $wpdb;
	$types = array_diff( translatable_types(), array( 'wp_block' ) );
	if ( ! is_active() || ! $types ) {
		return null;
	}
	$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$table = links_table();
	$codes = '' === $code ? languages_of() : array_intersect( languages_of(), array( $code ) );
	$only  = $only || ( is_translator() && ! person_about( get_current_user_id() )['publish'] );
	foreach ( $codes as $one ) {
		// phpcs:disable WordPress.DB -- Asked in the dashboard only. The pieces are ours.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.ID, ' . state_case() . ' AS state
				FROM ' . $wpdb->posts . " p
				LEFT JOIN $table l ON l.kind = 'post' AND l.original_id = p.ID AND l.language = %s
				LEFT JOIN {$wpdb->posts} t ON t.ID = l.object_id AND t.post_status NOT IN ('trash', 'auto-draft')
				WHERE p.post_status = 'publish' AND p.ID <> %d AND p.post_type IN ($in)" . language_sql( 'p.ID', main_language()['code'] ) . skip_sql( 'p.ID' ) . '
				AND ( t.ID IS NULL OR NOT ( ' . state_sql( 'ready' ) . ' ) )' . ( $only ? " AND ( t.ID IS NULL OR ( l.mode = 'follows' AND NOT ( " . state_sql( 'review' ) . ' ) AND NOT ( ' . state_sql( 'waiting' ) . ' ) ) )' : '' ) . '
				ORDER BY FIELD( state, \'review\', \'waiting\' ), p.ID = ' . (int) front_page() . " DESC, FIELD( state, 'changed', 'draft', 'missing' ), " . order_sql( 'p' ) . ' LIMIT 100',
				array_merge( array( $one, $not ), array_values( $types ) )
			)
		);
		// phpcs:enable
		foreach ( (array) $rows as $row ) {
			$post = get_post( (int) $row->ID );
			if ( $post && can_translate( $post, $one ) && ! ( $only && 'missing' === $row->state && is_built( $post->ID ) ) ) {
				return array(
					'id'    => $post->ID,
					'code'  => $one,
					'state' => $row->state,
					'title' => post_name( $post ),
				);
			}
		}
	}
	foreach ( $codes as $one ) {
		foreach ( patterns_to_translate( $one, $only ) as $id ) {
			if ( $id !== (int) $not ) {
				return array(
					'id'    => $id,
					'code'  => $one,
					'state' => state_in( $id, $one ),
					'title' => post_name( get_post( $id ) ),
				);
			}
		}
	}
	return null;
}

/**
 * Synced patterns that are on some page and are not translated yet: the pages can be ready, and still show these in
 * the main language.
 *
 * @param string $code Language.
 * @param bool   $only Only those with something to write, not those to read or to update.
 * @return int[]
 */
function patterns_to_translate( $code, $only = false ) {
	global $wpdb;
	if ( ! in_array( 'wp_block', translatable_types(), true ) ) {
		return array();
	}
	$found = get_posts(
		array(
			'post_type'   => 'wp_block',
			'numberposts' => 50,
			'fields'      => 'ids',
			QUERY_VAR     => main_language()['code'],
		)
	);
	prime( $found );
	return array_values(
		array_filter(
			array_map( 'intval', $found ),
			static function ( $id ) use ( $wpdb, $code, $only ) {
				$state = state_in( $id, $code );
				// phpcs:ignore WordPress.DB -- In the dashboard, for the few patterns without a translation.
				return ( $only ? in_array( $state, TO_WRITE, true ) : 'ready' !== $state ) && ! is_skipped( $id ) && can_translate( get_post( $id ), $code ) && $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type <> 'revision' AND post_content LIKE %s LIMIT 1", '%<!-- wp:block {"ref":' . $id . '%' ) );
			}
		)
	);
}

/**
 * The first pattern of a page that is not translated yet.
 *
 * @param int    $id   Original.
 * @param string $code Language.
 * @param bool   $only Only one with something to write.
 * @return array|null As next_to_translate().
 */
function pattern_of( $id, $code, $only = false ) {
	foreach ( patterns_in( get_post_field( 'post_content', $id ) ) as $pattern ) {
		$post  = get_post( $pattern );
		$state = $post ? state_in( $pattern, $code ) : 'ready';
		if ( $post && $pattern !== (int) $id && ( $only ? in_array( $state, TO_WRITE, true ) : 'ready' !== $state ) && ! is_skipped( $pattern ) && can_translate( $post, $code ) ) {
			return array(
				'id'    => $pattern,
				'code'  => $code,
				'state' => $state,
				'title' => post_name( $post ),
			);
		}
	}
	return null;
}

/**
 * Title of a post, also when it has none.
 *
 * @param \WP_Post $post Post.
 * @return string Plain text.
 */
function post_name( $post ) {
	$title = trim( wp_specialchars_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES ) );
	return '' === $title ? __( '(no title)', 'openplug-translations' ) : $title;
}

/**
 * Keeps in a list the originals that need work, in the order they are worth doing.
 *
 * @param string[]  $clauses SQL.
 * @param \WP_Query $query   Query, with "openplug_work": all, todo, write (something to write), read (complete, or written by a machine, and to read), missing, draft, review, changed, waiting, mine (given to who is looking), skip (not to translate), or offline (the original is not online and a translation is); "openplug_into", the only language to look at; and "openplug_search", words to look for in originals and translations.
 * @return string[]
 */
function work_clauses( $clauses, $query ) {
	global $wpdb;
	$work = $query->get( 'openplug_work' );
	if ( ! is_string( $work ) || '' === $work ) {
		return $clauses;
	}
	$table = links_table();
	$codes = work_codes( (string) $query->get( 'openplug_into' ) );
	$clauses['where'] .= may_see_sql() . search_sql( (string) $query->get( 'openplug_search' ) );
	if ( ! $codes ) {
		$clauses['where'] .= ' AND 1 = 0'; // A translator without a language.
		return $clauses;
	}
	if ( in_array( $work, array( 'todo', 'missing', 'changed', 'waiting', 'review', 'draft' ), true ) ) {
		$clauses['where'] .= skip_sql( $wpdb->posts . '.ID' );
	}
	$in    = "'" . implode( "', '", array_map( 'esc_sql', $codes ) ) . "'";
	$from  = "FROM $table l JOIN {$wpdb->posts} t ON t.ID = l.object_id WHERE l.kind = 'post' AND l.original_id = {$wpdb->posts}.ID AND l.language IN ( $in ) AND ";
	if ( 'todo' === $work ) {
		$clauses['where'] .= " AND {$wpdb->posts}.post_status = 'publish' AND ( SELECT COUNT(*) $from" . state_sql( 'ready' ) . ' ) < ' . count( $codes );
	} elseif ( 'write' === $work ) {
		$clauses['where'] .= " AND {$wpdb->posts}.post_status = 'publish' AND ( SELECT COUNT(*) $from( ( " . state_sql( 'ready' ) . ' ) OR ( ' . state_sql( 'waiting' ) . ' ) OR ( ' . state_sql( 'review' ) . ' ) ) ) < ' . count( $codes );
	} elseif ( 'read' === $work ) {
		$clauses['where'] .= " AND EXISTS ( SELECT 1 $from( ( " . state_sql( 'review' ) . ' ) OR ( ' . state_sql( 'waiting' ) . " ) OR ( l.unread > 0 AND t.post_status NOT IN ( 'trash', 'auto-draft' ) ) ) )";
	} elseif ( 'missing' === $work ) {
		$clauses['where'] .= " AND {$wpdb->posts}.post_status = 'publish' AND ( SELECT COUNT(*) {$from}t.post_status NOT IN ( 'trash', 'auto-draft' ) ) < " . count( $codes );
	} elseif ( in_array( $work, array( 'changed', 'waiting', 'review', 'draft' ), true ) ) {
		$clauses['where'] .= " AND EXISTS ( SELECT 1 $from" . state_sql( $work ) . ' )';
	} elseif ( 'mine' === $work ) {
		$clauses['where'] .= has_memory() ? $wpdb->prepare( ' AND EXISTS ( SELECT 1 FROM ' . table_of( 'tasks' ) . " k WHERE k.original_id = {$wpdb->posts}.ID AND k.person = %d AND k.stage <> 'done' AND k.language IN ( $in ) )", get_current_user_id() ) : ' AND 1 = 0'; // phpcs:ignore WordPress.DB.PreparedSQL -- The pieces are ours.
	} elseif ( 'skip' === $work ) {
		$clauses['where'] .= skip_sql( $wpdb->posts . '.ID', 'IN' );
	} elseif ( 'offline' === $work ) {
		$clauses['where'] .= " AND {$wpdb->posts}.post_status NOT IN ( 'publish', 'private', 'future' ) AND EXISTS ( SELECT 1 {$from}t.post_status = 'publish' )";
	}
	$clauses['orderby'] = order_sql( $wpdb->posts );
	return $clauses;
}
add_filter( 'posts_clauses', __NAMESPACE__ . '\\work_clauses', 20, 2 );

/**
 * Languages a list is about: one, or all those of who is looking.
 *
 * @param string $into Code, or empty.
 * @return string[]
 */
function work_codes( $into = '' ) {
	$codes = languages_of();
	return '' !== $into && in_array( $into, $codes, true ) ? array( $into ) : $codes;
}

/**
 * SQL that keeps the originals who is looking may translate: all of them, their own if they can only change those, or for
 * a translator what is online and what was given to them.
 *
 * WordPress has "perm" for this, but with more than one type it asks for a right that nobody has.
 *
 * @return string Starts with AND, or is empty.
 */
function may_see_sql() {
	global $wpdb;
	$me = get_current_user_id();
	if ( is_translator() ) {
		$given = has_memory() ? ' OR EXISTS ( SELECT 1 FROM ' . table_of( 'tasks' ) . " g WHERE g.original_id = {$wpdb->posts}.ID AND g.person = $me AND g.stage <> 'done' )" : '';
		return " AND ( ( {$wpdb->posts}.post_status = 'publish' AND {$wpdb->posts}.post_password = '' )$given )";
	}
	$all = array_filter(
		translatable_types(),
		static function ( $type ) {
			$about = get_post_type_object( $type );
			return $about && current_user_can( $about->cap->edit_others_posts );
		}
	);
	if ( count( $all ) === count( translatable_types() ) ) {
		return '';
	}
	return " AND ( {$wpdb->posts}.post_author = $me" . ( $all ? " OR {$wpdb->posts}.post_type IN ( '" . implode( "', '", array_map( 'esc_sql', $all ) ) . "' )" : '' ) . ' )';
}

/**
 * SQL that looks for some words in the originals and in their translations. Each word can be in one or in the other.
 *
 * @param string $search Words, or the number of a page.
 * @return string Starts with AND, or is empty.
 */
function search_sql( $search ) {
	global $wpdb;
	$table = links_table();
	$sql   = '';
	foreach ( array_slice( preg_split( '~\s+~u', trim( $search ), -1, PREG_SPLIT_NO_EMPTY ), 0, 6 ) as $word ) {
		$like = '%' . $wpdb->esc_like( $word ) . '%';
		// phpcs:ignore WordPress.DB -- The pieces are ours.
		$sql .= $wpdb->prepare( " AND ( {$wpdb->posts}.ID = %d OR {$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_excerpt LIKE %s OR {$wpdb->posts}.post_content LIKE %s OR EXISTS ( SELECT 1 FROM $table f JOIN {$wpdb->posts} o ON o.ID = f.object_id WHERE f.kind = 'post' AND f.original_id = {$wpdb->posts}.ID AND ( o.post_title LIKE %s OR o.post_excerpt LIKE %s OR o.post_content LIKE %s ) ) )", ctype_digit( $word ) ? $word : 0, $like, $like, $like, $like, $like, $like );
	}
	return $sql;
}

/**
 * The originals of the site, or those that need work.
 *
 * Only those that who is looking may see: see may_see_sql().
 *
 * @param string $work See work_clauses().
 * @param array  $more Other arguments of the query.
 * @return \WP_Query
 */
function work_query( $work, array $more = array() ) {
	return new \WP_Query(
		$more + array(
			'post_type'           => translatable_types(),
			'post_status'         => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page'      => 1,
			'ignore_sticky_posts' => true,
			'openplug_work'       => $work,
			QUERY_VAR             => main_language()['code'],
		)
	);
}

/**
 * How many originals there are in each state, all with one question to the database.
 *
 * @param array $more Arguments of the query, as for work_query().
 * @return int[] all, todo, missing, draft, review, changed, waiting, mine, offline, skip.
 */
function work_counts( array $more = array() ) {
	global $wpdb;
	$names   = array( 'all', 'todo', 'missing', 'draft', 'review', 'changed', 'waiting', 'mine', 'offline', 'skip' );
	$codes   = work_codes( isset( $more['openplug_into'] ) ? $more['openplug_into'] : '' );
	$request = '';
	if ( ! $codes ) {
		return array_fill_keys( $names, 0 );
	}
	// The same list WordPress would ask for, with every filter, to count in place of loading it.
	$catch = static function ( $posts, $query ) use ( &$request ) {
		if ( $query->get( 'openplug_count' ) ) {
			$request = $query->request;
			return array();
		}
		return $posts;
	};
	add_filter( 'posts_pre_query', $catch, 10, 2 );
	work_query(
		'all',
		array(
			'openplug_count' => 1,
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'no_found_rows'  => true,
		) + $more
	);
	remove_filter( 'posts_pre_query', $catch, 10 );
	if ( '' === $request ) {
		return array_fill_keys( $names, 0 );
	}
	$in    = "'" . implode( "', '", array_map( 'esc_sql', $codes ) ) . "'";
	$much  = count( $codes );
	$sums  = '';
	$outer = '';
	foreach ( array( 'ready', 'draft', 'review', 'changed', 'waiting' ) as $state ) {
		$sums  .= ', COALESCE( SUM( ' . state_sql( $state ) . " ), 0 ) AS is_$state";
		$outer .= 'ready' === $state ? '' : ", SUM( w.is_skip = 0 AND w.is_$state > 0 ) AS `$state`";
	}
	$mine = has_memory() ? 'EXISTS ( SELECT 1 FROM ' . table_of( 'tasks' ) . ' k WHERE k.original_id = p.ID AND k.person = ' . get_current_user_id() . " AND k.stage <> 'done' AND k.language IN ( $in ) )" : '0';
	$sql  = "SELECT COUNT(*) AS `all`, SUM( w.is_skip = 0 AND w.is_online AND w.is_ready < $much ) AS todo, SUM( w.is_skip = 0 AND w.is_online AND w.is_found < $much ) AS `missing`, SUM( w.is_mine ) AS mine, SUM( w.is_off AND w.is_live > 0 ) AS `offline`, SUM( w.is_skip ) AS `skip`$outer
		FROM ( SELECT p.ID, p.post_status = 'publish' AS is_online, p.post_status NOT IN ( 'publish', 'private', 'future' ) AS is_off, EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '" . SKIP . "' ) AS is_skip, $mine AS is_mine, COUNT( t.ID ) AS is_found, COALESCE( SUM( t.post_status = 'publish' ), 0 ) AS is_live$sums
			FROM ( $request ) i
			JOIN {$wpdb->posts} p ON p.ID = i.ID
			LEFT JOIN " . links_table() . " l ON l.kind = 'post' AND l.original_id = p.ID AND l.language IN ( $in )
			LEFT JOIN {$wpdb->posts} t ON t.ID = l.object_id AND t.post_status NOT IN ( 'trash', 'auto-draft' )
			GROUP BY p.ID, p.post_status ) w";
	$row  = $wpdb->get_row( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB -- Codes are escaped, the rest is ours or made by WordPress. In the dashboard only.
	return array_map( 'intval', array_merge( array_fill_keys( $names, 0 ), is_array( $row ) ? $row : array() ) );
}

/**
 * Saves what somebody wrote in the editor: sentences, categories, address, and the texts of every page.
 *
 * @param int    $id   Original.
 * @param string $code Language.
 * @param array  $sent texts, checked, auto, terms, site, slug, publish. As they were sent, without slashes.
 * @return array|\WP_Error As save_translation(). With an error everything that could be kept is kept.
 */
function save_work( $id, $code, array $sent ) {
	$original = check_original( $id, $code );
	if ( is_wp_error( $original ) ) {
		return $original;
	}
	if ( ! can_translate( $original, $code ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate this page. Nothing was saved.', 'openplug-translations' ) );
	}
	$failed = null;
	$list   = static function ( $name ) use ( $sent ) {
		return isset( $sent[ $name ] ) && is_array( $sent[ $name ] ) ? array_filter( $sent[ $name ], 'is_string' ) : array();
	};
	foreach ( $list( 'terms' ) as $term => $name ) {
		$own = version_in( (int) $term, $code, 'term' );
		if ( '' !== trim( $name ) && ( ! $own || wp_specialchars_decode( get_term_field( 'name', $own ), ENT_QUOTES ) !== trim( $name ) ) ) {
			$done   = save_term( (int) $term, $code, array( 'name' => $name ) );
			$failed = is_wp_error( $done ) ? $done : $failed;
		}
	}
	if ( $list( 'site' ) && current_user_can( 'manage_options' ) ) {
		save_site_texts( $list( 'site' ), $code );
	}
	$publish = ! empty( $sent['publish'] );
	$texts   = $list( 'texts' );
	$checked = array_values( $list( 'checked' ) );
	$slug    = isset( $sent['slug'] ) && is_string( $sent['slug'] ) ? $sent['slug'] : '';
	if ( ! $publish && ! $texts && ! $checked && ! $list( 'notes' ) && '' === $slug ) {
		// Only a category or the tagline: no reason to begin the page.
		return $failed ? $failed : array(
			'post'     => version_in( $original->ID, $code ),
			'state'    => state_in( $original->ID, $code ),
			'lost'     => array(),
			'unplaced' => 0,
			'left'     => array(),
			'other'    => array(),
			'unread'   => 0,
		);
	}
	$answer = save_translation(
		$id,
		$code,
		$texts,
		array(
			'publish' => $publish,
			'slug'    => $slug,
			'checked' => $checked,
			'auto'    => array_values( $list( 'auto' ) ),
			'by'      => isset( $sent['by'] ) ? $sent['by'] : 'service',
			'protect' => ! empty( $sent['protect'] ),
			'notes'   => $list( 'notes' ),
			'seen'    => $list( 'seen' ),
		)
	);
	return is_wp_error( $answer ) || ! $failed ? $answer : $failed;
}

/**
 * Saves some texts of the site.
 *
 * @param string[] $sent Place and fingerprint => translation. The others stay as they are.
 * @param string   $code Language.
 * @return int How many changed.
 */
function save_site_texts( array $sent, $code ) {
	$count = 0;
	foreach ( site_texts( $code ) as $text ) {
		$key = $text['place'] . ':' . fingerprint( $text['original'] );
		if ( isset( $sent[ $key ] ) && typed_text( $text, $code ) !== trim( $sent[ $key ] ) ) {
			$count += save_text( $text['original'], $sent[ $key ], $text['place'], $code ) ? 1 : 0;
		}
	}
	return $count;
}

/**
 * How far a language is, in a sentence.
 *
 * @param string $code Language.
 * @param array  $now  As progress() answers.
 * @return string
 */
function progress_words( $code, array $now ) {
	$language = language( $code );
	/* translators: 1: language, 2: pages ready, 3: all pages. */
	$line = sprintf( __( '%1$s: %2$s of %3$s pages ready.', 'openplug-translations' ), $language['rtl'] === is_rtl() ? $language['name'] : "\u{2068}{$language['name']}\u{2069}", number_format_i18n( $now['ready'] ), number_format_i18n( $now['total'] ) ); // Arabic would turn the rest of the line around.
	if ( $now['review'] ) {
		/* translators: %s: number of pages. */
		$line .= ' ' . sprintf( _n( '%s is to read and publish.', '%s are to read and publish.', $now['review'], 'openplug-translations' ), number_format_i18n( $now['review'] ) );
	}
	if ( $now['waiting'] ) {
		/* translators: %s: number of pages. */
		$line .= ' ' . sprintf( _n( '%s was corrected and waits for Update.', '%s were corrected and wait for Update.', $now['waiting'], 'openplug-translations' ), number_format_i18n( $now['waiting'] ) );
	}
	if ( $now['changed'] ) {
		/* translators: %s: number of pages. */
		$line .= ' ' . sprintf( _n( '%s has an original that changed since.', '%s have an original that changed since.', $now['changed'], 'openplug-translations' ), number_format_i18n( $now['changed'] ) );
	}
	return $line;
}

if ( is_active() ) {
	add_filter(
		'openplug_weekly',
		static function ( $parts ) {
			$lines = array();
			foreach ( array_keys( other_languages() ) as $code ) {
				$lines[] = progress_words( (string) $code, progress( (string) $code ) );
			}
			$parts['openplug-translations'] = array(
				'name'       => __( 'Translations', 'openplug-translations' ),
				'url'        => admin_url( 'admin.php?page=openplug-translations' ), // The page itself is not described outside the dashboard.
				'capability' => 'manage_options',
				'lines'      => $lines,
			);
			return $parts;
		}
	);
	// A tag written while editing a page in English is in English.
	add_action(
		'created_term',
		static function ( $id, $tt_id, $taxonomy ) {
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST && is_translated_visit() && in_array( $taxonomy, translatable_taxonomies(), true ) ) {
				set_language( $id, visit_language(), 'term' );
			}
		},
		10,
		3
	);
}

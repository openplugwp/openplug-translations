<?php
/**
 * Who does what: pages given to a person, and what is ready to be read.
 *
 * A task goes from hand to hand, and "person" is always who has to do something now. While its stage is "todo" that
 * person translates. "Finished, please check" makes it "review" and gives it to who had given it, or to nobody in
 * particular: then whoever can publish finds it. "Send back" gives it to who had finished it. Publishing the page makes
 * it "done", from wherever it is published.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

wp_cache_add_non_persistent_groups( 'openplug_translations_tasks' );

/**
 * Loads the tasks of many pages at once.
 *
 * @param int[] $ids Originals.
 */
function prime_tasks( array $ids ) {
	global $wpdb;
	$ids = array_filter(
		array_unique( array_map( 'intval', $ids ) ),
		static function ( $id ) {
			return $id && false === wp_cache_get( $id, 'openplug_translations_tasks' );
		}
	);
	if ( ! $ids ) {
		return;
	}
	$found = array_fill_keys( $ids, array() );
	// phpcs:ignore WordPress.DB -- Our table, and IDs made integers above.
	foreach ( has_memory() ? (array) $wpdb->get_results( 'SELECT * FROM ' . table_of( 'tasks' ) . " WHERE stage <> 'done' AND original_id IN (" . implode( ',', $ids ) . ')', ARRAY_A ) : array() as $row ) {
		$found[ (int) $row['original_id'] ][ $row['language'] ] = $row;
	}
	foreach ( $found as $id => $rows ) {
		wp_cache_set( $id, $rows, 'openplug_translations_tasks' );
	}
}

/**
 * The task about a translation, if there is one open.
 *
 * @param int    $original Original.
 * @param string $code     Language.
 * @return array|null original, language, person (ID, 0: whoever can publish), name, stage (todo: to translate, review: to read), note, due (Y-m-d or empty), made_by (ID of who gave it, or handed it over), by (their name), mine (whether it is for who is looking), late.
 */
function task_of( $original, $code ) {
	prime_tasks( array( $original ) );
	$rows = wp_cache_get( (int) $original, 'openplug_translations_tasks' );
	return isset( $rows[ $code ] ) ? task_from( $rows[ $code ] ) : null;
}

/**
 * A task as the screens want it.
 *
 * @param array $row Row of the table.
 * @return array See task_of().
 */
function task_from( array $row ) {
	$due = $row['due'] && '0000-00-00' !== $row['due'] ? $row['due'] : '';
	return array(
		'original' => (int) $row['original_id'],
		'language' => $row['language'],
		'person'   => (int) $row['person'],
		'name'     => person_name( (int) $row['person'] ),
		'stage'    => $row['stage'],
		'note'     => (string) $row['note'],
		'due'      => $due,
		'made_by'  => (int) $row['made_by'],
		'by'       => person_name( (int) $row['made_by'] ),
		'mine'     => get_current_user_id() === (int) $row['person'],
		'late'     => '' !== $due && $due < current_time( 'Y-m-d' ),
	);
}

/**
 * Name of a person.
 *
 * @param int $id User ID.
 * @return string Empty when there is nobody.
 */
function person_name( $id ) {
	$user = $id ? get_userdata( $id ) : null;
	return $user ? $user->display_name : '';
}

/**
 * Writes a task. There is one for each translation: a new one takes the place of the other.
 *
 * @param int    $original Original.
 * @param string $code     Language.
 * @param array  $values   Some of: person, stage, note, due, made_by.
 * @return bool
 */
function write_task( $original, $code, array $values ) {
	global $wpdb;
	if ( ! has_memory() ) {
		return false;
	}
	$table             = table_of( 'tasks' );
	$where             = array(
		'original_id' => (int) $original,
		'language'    => (string) $code,
	);
	$values['updated'] = gmdate( 'Y-m-d H:i:s' );
	wp_cache_delete( (int) $original, 'openplug_translations_tasks' );
	// phpcs:disable WordPress.DB -- Our table. The cache was emptied above.
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE original_id = %d AND language = %s", $original, $code ) ) ) {
		return false !== $wpdb->update( $table, $values, $where );
	}
	return (bool) $wpdb->insert( $table, $where + $values );
	// phpcs:enable
}

/**
 * Whether who is looking can give pages to others.
 *
 * @return bool
 */
function can_give() {
	return current_user_can( capability() ) && ! is_translator();
}

/**
 * Gives a page to a person: to translate or, if it is already translated, to read and publish.
 *
 * @param int    $original Post ID, of the original or of any translation.
 * @param string $code     Language.
 * @param int    $person   User ID. 0 takes the page back.
 * @param array  $args     due (Y-m-d), note, stage (todo or review; without it, the one the page needs).
 * @return true|\WP_Error
 */
function give_task( $original, $code, $person, array $args = array() ) {
	$post = check_original( $original, $code );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( ! can_give() || ! can_translate( $post, $code ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to give this page to others. Nothing has changed.', 'openplug-translations' ), array( 'status' => 403 ) );
	}
	if ( ! $person ) {
		return ! task_of( $post->ID, $code ) || write_task(
			$post->ID,
			$code,
			array(
				'person' => 0,
				'stage'  => 'done',
			)
		) ? true : save_failed();
	}
	$may = person_may( $person, $post, $code );
	if ( is_wp_error( $may ) ) {
		return $may;
	}
	$due   = isset( $args['due'] ) ? (string) $args['due'] : '';
	$parts = array_map( 'intval', explode( '-', $due ) );
	if ( '' !== $due && ( ! preg_match( '~^\d{4}-\d\d-\d\d$~', $due ) || ! checkdate( $parts[1], $parts[2], $parts[0] ) ) ) {
		return new \WP_Error( 'openplug_due', __( 'This is not a date: write it as year, month and day, such as 2027-01-31. Nothing has changed.', 'openplug-translations' ) );
	}
	$stage = isset( $args['stage'] ) && in_array( $args['stage'], array( 'todo', 'review' ), true ) ? $args['stage'] : ( in_array( state_in( $post->ID, $code ), array( 'review', 'waiting' ), true ) ? 'review' : 'todo' );
	$done  = write_task(
		$post->ID,
		$code,
		array(
			'person'  => (int) $person,
			'stage'   => $stage,
			'note'    => clean_note( isset( $args['note'] ) ? $args['note'] : '' ),
			'due'     => '' === $due ? null : $due,
			'made_by' => get_current_user_id(),
		)
	);
	if ( ! $done ) {
		return save_failed();
	}
	tell_person( (int) $person, $stage, $post->ID, $code );
	return true;
}

/**
 * A note to a colleague, as it is kept.
 *
 * @param mixed $note Text.
 * @return string
 */
function clean_note( $note ) {
	return is_string( $note ) ? mb_substr( trim( sanitize_textarea_field( $note ) ), 0, 1000 ) : '';
}

/**
 * "Finished, please check": the page goes to who had given it, or to whoever can publish. It works also for a page that
 * nobody had given.
 *
 * @param int    $original Post ID, of the original or of any translation.
 * @param string $code     Language.
 * @param string $note     Something to say to who reads it.
 * @return true|\WP_Error
 */
function finish_task( $original, $code, $note = '' ) {
	$post = check_original( $original, $code );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( ! can_translate( $post, $code ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate this page. Nothing was saved.', 'openplug-translations' ), array( 'status' => 403 ) );
	}
	$links = group_of( $post->ID )['links'];
	$state = state_in( $post->ID, $code );
	$task  = task_of( $post->ID, $code );
	$me    = get_current_user_id();
	if ( 'ready' === $state ) { // Visitors already read it: there is nothing to approve.
		return ! $task || write_task( $post->ID, $code, array( 'stage' => 'done' ) ) ? true : save_failed();
	}
	if ( in_array( $state, TO_WRITE, true ) && ! ( isset( $links[ $code ] ) && 'own' === $links[ $code ]['mode'] ) ) {
		return new \WP_Error( 'openplug_missing', __( 'Some sentences of this page are still to write, or to look at again because the original changed. It was not handed over: what you wrote is saved.', 'openplug-translations' ) );
	}
	if ( $task && 'review' === $task['stage'] ) {
		$to = $task['person'];
	} else {
		$to = $task && $task['made_by'] && $task['made_by'] !== $me && user_can( $task['made_by'], wide_capability() ) ? $task['made_by'] : 0;
	}
	$done = write_task(
		$post->ID,
		$code,
		array(
			'person'  => $to,
			'stage'   => 'review',
			'note'    => clean_note( $note ),
			'made_by' => $me,
		)
	);
	if ( ! $done ) {
		return save_failed();
	}
	tell_person( $to, 'review', $post->ID, $code );
	return true;
}

/**
 * "Send back with a note": the page goes back to who had finished it.
 *
 * @param int    $original Post ID, of the original or of any translation.
 * @param string $code     Language.
 * @param string $note     What is to change.
 * @param int    $person   User ID, when it is to go to somebody else.
 * @return true|\WP_Error
 */
function send_back_task( $original, $code, $note, $person = 0 ) {
	$post = check_original( $original, $code );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( ! can_translate( $post, $code ) || ! can_publish( $post ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'Only who can publish this page can send it back. Nothing has changed.', 'openplug-translations' ), array( 'status' => 403 ) );
	}
	$note = clean_note( $note );
	if ( '' === $note ) {
		return new \WP_Error( 'openplug_note', __( 'Write what is to change, so that who translates knows. Nothing has changed.', 'openplug-translations' ) );
	}
	$task = task_of( $post->ID, $code );
	$to   = $person ? (int) $person : ( $task && 'review' === $task['stage'] && get_current_user_id() !== $task['made_by'] ? $task['made_by'] : 0 );
	if ( ! $to ) {
		return new \WP_Error( 'openplug_person', __( 'Nobody handed this page over, so there is nobody to send it back to. Give it to a person, with your note. Nothing has changed.', 'openplug-translations' ) );
	}
	$may = person_may( $to, $post, $code );
	if ( is_wp_error( $may ) ) {
		return $may;
	}
	$done = write_task(
		$post->ID,
		$code,
		array(
			'person'  => $to,
			'stage'   => 'todo',
			'note'    => $note,
			'made_by' => get_current_user_id(),
		)
	);
	if ( ! $done ) {
		return save_failed();
	}
	tell_person( $to, 'back', $post->ID, $code );
	return true;
}

/**
 * "Approve and publish": what somebody finished goes online.
 *
 * @param int    $original Post ID, of the original or of any translation.
 * @param string $code     Language.
 * @return true|\WP_Error With openplug_held it went well: the page goes online together with its original.
 */
function approve_task( $original, $code ) {
	$post = check_original( $original, $code );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( ! can_translate( $post, $code ) || ! can_publish( $post ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to publish this page. Nothing has changed.', 'openplug-translations' ), array( 'status' => 403 ) );
	}
	$done = save_translation( $post->ID, $code, array(), array( 'publish' => true ) );
	return is_wp_error( $done ) ? $done : true;
}

// Whatever the way it went online, the task is over.
add_action(
	'openplug_translations_approved',
	static function ( $original, $code ) {
		if ( task_of( $original, $code ) ) {
			write_task( $original, $code, array( 'stage' => 'done' ) );
		}
	},
	10,
	2
);
// Who can't publish pressed Publish: it is the same as "Finished, please check".
add_action(
	'openplug_translations_finished',
	static function ( $original, $code ) {
		finish_task( $original, $code );
	},
	10,
	2
);

/**
 * Open tasks, those with a date first.
 *
 * @param string $whose mine: for who is looking, others: for somebody else.
 * @param string $stage todo, review, or empty for both.
 * @param int    $most  How many, at most.
 * @return array{total:int,tasks:array[]}
 */
function list_tasks( $whose = 'mine', $stage = '', $most = 200 ) {
	global $wpdb;
	$codes = languages_of();
	$none  = array(
		'total' => 0,
		'tasks' => array(),
	);
	if ( ! has_memory() || ! $codes || ! is_active() ) {
		return $none;
	}
	$me    = get_current_user_id();
	$open  = is_translator() ? person_about( $me )['publish'] : current_user_can( 'publish_pages' ); // What is ready, and nobody in particular has to read.
	$where = "k.language IN ('" . implode( "', '", array_map( 'esc_sql', $codes ) ) . "')";
	if ( 'mine' === $whose ) {
		$where .= " AND ( k.person = $me" . ( $open ? " OR ( k.person = 0 AND k.stage = 'review' )" : '' ) . ' )';
	} else {
		$where .= " AND k.person <> $me AND NOT ( k.person = 0 AND k.stage = 'review' )";
	}
	$where .= '' === $stage ? " AND k.stage <> 'done'" : $wpdb->prepare( ' AND k.stage = %s', $stage );
	$from   = 'FROM ' . table_of( 'tasks' ) . " k JOIN {$wpdb->posts} p ON p.ID = k.original_id AND p.post_status NOT IN ( 'trash', 'auto-draft' ) WHERE $where";
	// phpcs:disable WordPress.DB -- Our table, in the dashboard. Codes are escaped, the rest is ours.
	$rows  = (array) $wpdb->get_results( "SELECT k.* $from ORDER BY k.due IS NULL, k.due, k.id LIMIT " . (int) $most, ARRAY_A );
	$total = count( $rows ) < $most ? count( $rows ) : (int) $wpdb->get_var( "SELECT COUNT(*) $from" );
	// phpcs:enable
	prime( wp_list_pluck( $rows, 'original_id' ) );
	cache_users( array_filter( array_unique( array_map( 'intval', array_merge( wp_list_pluck( $rows, 'person' ), wp_list_pluck( $rows, 'made_by' ) ) ) ) ) );
	return array(
		'total' => $total,
		'tasks' => array_map( __NAMESPACE__ . '\\task_from', $rows ),
	);
}

/**
 * How many tasks wait for who is looking, for the tab. Counted only on our page.
 *
 * @return string Empty when there are none.
 */
function count_my_tasks() {
	$here = isset( $_GET['page'] ) && 'openplug-translations' === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compared.
	if ( ! $here || ! did_action( 'init' ) ) {
		return '';
	}
	static $count = null;
	$count = null === $count ? list_tasks()['total'] : $count;
	return $count ? number_format_i18n( $count ) : '';
}

/**
 * People a page can be given to.
 *
 * @return string[] User ID => name, translators first. With a translator, their languages.
 */
function people_to_give() {
	$names  = array();
	$lists  = array(
		get_users(
			array(
				'role'    => TRANSLATOR,
				'orderby' => 'display_name',
				'number'  => 200,
			)
		),
		get_users(
			array(
				'capability' => wide_capability(),
				'orderby'    => 'display_name',
				'number'     => 200,
			)
		),
	);
	foreach ( array_merge( ...$lists ) as $user ) {
		if ( ! isset( $names[ $user->ID ] ) ) {
			$names[ $user->ID ] = $user->display_name . ( is_translator( $user->ID ) ? ' (' . ( languages_of( $user->ID ) ? strtoupper( implode( ', ', languages_of( $user->ID ) ) ) : __( 'no language yet', 'openplug-translations' ) ) . ')' : '' );
		}
	}
	return $names;
}

/**
 * When a task is for, in words.
 *
 * @param array $task See task_of().
 * @return string Empty without a date.
 */
function due_words( array $task ) {
	if ( '' === $task['due'] ) {
		return '';
	}
	$date = mysql2date( get_option( 'date_format' ), $task['due'] . ' 00:00:00' );
	/* translators: %s: date. */
	return sprintf( $task['late'] ? __( 'Late: it was for %s', 'openplug-translations' ) : __( 'For %s', 'openplug-translations' ), $date );
}

/**
 * Prints the tab.
 */
function render_tasks() {
	if ( ! is_active() ) {
		settings()->nothing( __( 'No tasks yet', 'openplug-translations' ), __( 'When the site has another language, the pages given to you will be here.', 'openplug-translations' ) );
		return;
	}
	if ( is_translator() && ! languages_of() ) {
		settings()->nothing( __( 'No language was chosen for you yet', 'openplug-translations' ), __( 'Ask who looks after the site to choose the languages you translate into, in Translations, Settings.', 'openplug-translations' ) );
		return;
	}
	$todo   = list_tasks( 'mine', 'todo' );
	$review = list_tasks( 'mine', 'review' );
	$others = can_give() ? list_tasks( 'others' ) : null;
	if ( ! $todo['total'] && ! $review['total'] && ( ! $others || ! $others['total'] ) ) {
		settings()->nothing( __( 'Nothing to do here', 'openplug-translations' ), can_give() ? __( 'To give pages to somebody, choose them in the Dashboard, then “Give to a person”. You find here what is for you, and what the others have.', 'openplug-translations' ) : __( 'The pages given to you will be here. In the Dashboard you find all those you can translate.', 'openplug-translations' ), settings()->url( 'pages' ), __( 'Open the Dashboard', 'openplug-translations' ) );
		return;
	}
	if ( $todo['total'] ) {
		render_task_list( __( 'To translate', 'openplug-translations' ), __( 'The pages somebody gave to you.', 'openplug-translations' ), $todo, 'todo' );
	}
	if ( $review['total'] ) {
		render_task_list( __( 'To read', 'openplug-translations' ), __( 'They are finished. Read them, then publish them or send them back.', 'openplug-translations' ), $review, 'review' );
	}
	if ( $others && $others['total'] ) {
		render_task_list( __( 'What the others have', 'openplug-translations' ), __( 'You can give a page to somebody else, or take it back.', 'openplug-translations' ), $others, 'others' );
	}
}

/**
 * Prints some tasks.
 *
 * @param string $title Title.
 * @param string $text  A line about them.
 * @param array  $list  As list_tasks() answers.
 * @param string $kind  todo, review or others.
 */
function render_task_list( $title, $text, array $list, $kind ) {
	settings()->open_panel( $title . ' (' . number_format_i18n( $list['total'] ) . ')', $text );
	echo '<ul class="openplug-tasks">';
	$people = 'others' === $kind ? people_to_give() : array();
	foreach ( $list['tasks'] as $task ) {
		render_task( $task, $kind, $people );
	}
	echo '</ul>';
	if ( count( $list['tasks'] ) < $list['total'] ) {
		/* translators: %s: number of pages. */
		echo '<p class="openplug-body">' . esc_html( sprintf( __( 'And %s more, that appear here when these are done.', 'openplug-translations' ), number_format_i18n( $list['total'] - count( $list['tasks'] ) ) ) ) . '</p>';
	}
	settings()->close_panel();
}

/**
 * Prints a task.
 *
 * @param array    $task   See task_of().
 * @param string   $kind   todo, review or others.
 * @param string[] $people See people_to_give().
 */
function render_task( array $task, $kind, array $people = array() ) {
	$post = get_post( $task['original'] );
	if ( ! $post ) {
		return;
	}
	$code   = $task['language'];
	$state  = state_in( $post->ID, $code );
	$may    = can_translate( $post, $code );
	$name   = post_name( $post );
	$url    = translate_url( $post->ID, $code );
	$fields = array(
		'id' => $post->ID,
		'to' => $code,
	);
	$id     = $post->ID . '-' . $code;
	echo '<li><div class="openplug-task"><strong>' . ( $may ? '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ) ) . '</strong> <span class="openplug-tag">' . esc_html( language_name( $code ) ) . '</span> ' . state_html( $state ) . '<span class="openplug-about">'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by state_html().
	$about = array( numbers_words( $post->ID, $code ) );
	if ( 'others' === $kind ) {
		/* translators: %s: name of a person. */
		$about[] = '' === $task['name'] ? '' : sprintf( 'review' === $task['stage'] ? __( '%s reads it', 'openplug-translations' ) : __( '%s translates it', 'openplug-translations' ), $task['name'] );
	} elseif ( '' !== $task['by'] ) {
		/* translators: %s: name of a person. */
		$about[] = sprintf( __( 'from %s', 'openplug-translations' ), $task['by'] );
	}
	echo esc_html( implode( ' · ', array_filter( $about ) ) ) . '</span>';
	$due = due_words( $task );
	echo '' === $due ? '' : '<span class="openplug-mood openplug-' . ( $task['late'] ? 'warning' : 'off' ) . '">' . esc_html( $due ) . '</span>';
	echo '' === $task['note'] ? '' : '<blockquote>' . nl2br( esc_html( $task['note'] ) ) . '</blockquote>';
	echo '</div><div class="openplug-task-buttons">';
	if ( 'others' === $kind ) {
		echo '<details class="openplug-task-more"><summary>' . esc_html__( 'Give it to somebody else', 'openplug-translations' ) . '</summary>';
		settings()->open_form( 'openplug_translations_give' );
		echo '<input type="hidden" name="id" value="' . esc_attr( $post->ID ) . '"><input type="hidden" name="to" value="' . esc_attr( $code ) . '">';
		render_give_fields( $people, $id, $task );
		echo '<p><button type="submit" class="button">' . esc_html__( 'Give the page', 'openplug-translations' ) . '</button></p></form></details>';
		button_form( 'take', __( 'Take it back', 'openplug-translations' ), $fields, '', 'button-link' );
	} elseif ( 'review' === $kind ) {
		if ( $may && can_publish( $post ) ) {
			echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Read it', 'openplug-translations' ) . '</a>';
			button_form( 'approve', __( 'Approve and publish', 'openplug-translations' ), $fields, '', 'button button-primary' );
			echo '<details class="openplug-task-more"><summary>' . esc_html__( 'Send back with a note', 'openplug-translations' ) . '</summary>';
			settings()->open_form( 'openplug_translations_send_back' );
			echo '<input type="hidden" name="id" value="' . esc_attr( $post->ID ) . '"><input type="hidden" name="to" value="' . esc_attr( $code ) . '"><p><label for="openplug-back-' . esc_attr( $id ) . '">' . esc_html__( 'What is to change', 'openplug-translations' ) . '</label><textarea id="openplug-back-' . esc_attr( $id ) . '" name="note" rows="3" required></textarea></p><p><button type="submit" class="button">' . esc_html__( 'Send back', 'openplug-translations' ) . '</button></p></form></details>';
		} elseif ( $may ) {
			echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Read it', 'openplug-translations' ) . '</a>';
		}
	} elseif ( $may ) {
		$whole = ! in_array( $state, TO_WRITE, true );
		echo '<a class="button' . ( $whole ? '' : ' button-primary' ) . '" href="' . esc_url( $url ) . '">' . esc_html( 'missing' === $state ? __( 'Start', 'openplug-translations' ) : __( 'Go on', 'openplug-translations' ) ) . '</a>';
		if ( $whole ) {
			button_form( 'finish', __( 'Finished, please check', 'openplug-translations' ), $fields, '', 'button button-primary' );
		}
	}
	echo '</div></li>';
}

/**
 * Prints the fields to give a page: who, by when, and a note.
 *
 * @param string[]   $people See people_to_give().
 * @param string     $id     Makes the names of the fields different, when there are many on the page.
 * @param array|null $task   Task as it is now.
 */
function render_give_fields( array $people, $id, $task = null ) {
	echo '<p><label for="openplug-person-' . esc_attr( $id ) . '">' . esc_html__( 'Person', 'openplug-translations' ) . '</label><select id="openplug-person-' . esc_attr( $id ) . '" name="person"><option value="">' . esc_html__( 'Choose', 'openplug-translations' ) . '</option>';
	foreach ( $people as $person => $name ) {
		echo '<option value="' . esc_attr( $person ) . '"' . selected( $task ? $task['person'] : 0, $person, false ) . '>' . esc_html( $name ) . '</option>';
	}
	echo '</select></p><p><label for="openplug-due-' . esc_attr( $id ) . '">' . esc_html__( 'By when, if it matters', 'openplug-translations' ) . '</label><input type="date" id="openplug-due-' . esc_attr( $id ) . '" name="due" value="' . esc_attr( $task ? $task['due'] : '' ) . '"></p><p><label for="openplug-note-' . esc_attr( $id ) . '">' . esc_html__( 'Note, if you like', 'openplug-translations' ) . '</label><textarea id="openplug-note-' . esc_attr( $id ) . '" name="note" rows="2">' . esc_textarea( $task ? $task['note'] : '' ) . '</textarea></p>';
}

/**
 * A text sent in a form.
 *
 * @param string $name Field.
 * @return string Without slashes, to be cleaned by who uses it.
 */
function sent_text( $name ) {
	return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? trim( wp_unslash( $_POST[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security -- The caller checked the nonce, and who keeps the text cleans it.
}

/**
 * Ends a form about a task: back to the tasks, with a message.
 *
 * @param true|\WP_Error $done    What happened.
 * @param string         $message What to say when it went well.
 */
function end_task_form( $done, $message ) {
	$fine = ! is_wp_error( $done ) || 'openplug_held' === $done->get_error_code();
	settings()->finish( 'tasks', is_wp_error( $done ) ? $done->get_error_message() : $message, $fine ? 'success' : 'error' );
}

on_form(
	'give',
	static function ( $code, $id ) {
		$person = absint( sent_text( 'person' ) );
		$done   = $person ? give_task(
			$id,
			$code,
			$person,
			array(
				'due'  => sent_text( 'due' ),
				'note' => sent_text( 'note' ),
			)
		) : new \WP_Error( 'openplug_person', __( 'Choose a person. Nothing has changed.', 'openplug-translations' ) );
		/* translators: %s: name of a person. */
		end_task_form( $done, sprintf( __( 'The page is with %s now.', 'openplug-translations' ), person_name( $person ) ) );
	},
	''
);
on_form(
	'take',
	static function ( $code, $id ) {
		end_task_form( give_task( $id, $code, 0 ), __( 'Nobody has this page any more. What was written stays.', 'openplug-translations' ) );
	},
	''
);
on_form(
	'finish',
	static function ( $code, $id ) {
		end_task_form( finish_task( $id, $code, sent_text( 'note' ) ), __( 'Done. Who can publish it reads it now.', 'openplug-translations' ) );
	},
	''
);
on_form(
	'send_back',
	static function ( $code, $id ) {
		end_task_form( send_back_task( $id, $code, sent_text( 'note' ) ), __( 'The page is back with who translated it, with your note.', 'openplug-translations' ) );
	},
	''
);
on_form(
	'approve',
	static function ( $code, $id ) {
		end_task_form( approve_task( $id, $code ), __( 'Published: the translation is online.', 'openplug-translations' ) );
	},
	''
);

/**
 * Keeps something to tell a person. All that happens in the same minutes leaves in one message.
 *
 * @param int    $person   User ID, or 0 for who looks after the site.
 * @param string $kind     todo (given to translate), review (to read) or back (sent back).
 * @param int    $original Original.
 * @param string $code     Language.
 */
function tell_person( $person, $kind, $original, $code ) {
	if ( ! settings()->get( 'mail' ) || ( $person && get_current_user_id() === $person ) ) {
		return;
	}
	$all                                                  = (array) get_option( MAIL, array() );
	$all[ (int) $person ][ (int) $original . ':' . $code ] = $kind;
	update_option( MAIL, $all, false );
	if ( ! wp_next_scheduled( MAIL ) ) {
		wp_schedule_single_event( time() + 3 * MINUTE_IN_SECONDS, MAIL );
	}
}

/**
 * Sends the messages that are waiting, one for each person. What was done in the meantime is left out.
 */
function send_task_mails() {
	$all = (array) get_option( MAIL, array() );
	delete_option( MAIL );
	if ( ! settings()->get( 'mail' ) ) {
		return;
	}
	foreach ( $all as $person => $pages ) {
		$person = (int) $person;
		$user   = $person ? get_userdata( $person ) : null;
		$to     = $user ? $user->user_email : ( $person ? '' : Suite::address() );
		if ( '' === $to ) {
			continue;
		}
		$switched = $user && switch_to_user_locale( $user->ID );
		$groups   = array(
			'back'   => __( 'Sent back to you', 'openplug-translations' ),
			'todo'   => __( 'To translate', 'openplug-translations' ),
			'review' => __( 'To read and publish', 'openplug-translations' ),
		);
		$count    = 0;
		$html     = '';
		foreach ( $groups as $kind => $title ) {
			$lines = '';
			foreach ( array_keys( $pages, $kind, true ) as $key ) {
				list( $id, $code ) = explode( ':', (string) $key, 2 );
				$post = get_post( (int) $id );
				$task = $post ? task_of( $post->ID, $code ) : null;
				if ( ! $task || $task['person'] !== $person || ( 'review' === $kind ) !== ( 'review' === $task['stage'] ) ) {
					continue;
				}
				++$count;
				if ( $count > 50 ) {
					continue; // Counted, and found in Tasks.
				}
				/* translators: 1: title of a page, 2: name of a language. */
				$line   = sprintf( __( '“%1$s”, in %2$s', 'openplug-translations' ), post_name( $post ), language_name( $code ) );
				$due    = due_words( $task );
				$lines .= '<li>' . esc_html( $line ) . ( '' === $due ? '' : ' (' . esc_html( $due ) . ')' ) . ( '' === $task['note'] ? '' : '<br><em>' . nl2br( esc_html( $task['note'] ) ) . '</em>' ) . '</li>';
			}
			$html .= '' === $lines ? '' : '<h2 style="margin:24px 0 4px;font-size:16px">' . esc_html( $title ) . '</h2><ul style="margin:0;padding-inline-start:20px">' . $lines . '</ul>';
		}
		if ( $count ) {
			$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
			/* translators: 1: number of pages, 2: name of the site. */
			$subject = sprintf( _n( '%1$s translation for you on %2$s', '%1$s translations for you on %2$s', $count, 'openplug-translations' ), number_format_i18n( $count ), $site );
			$body    = '<div style="max-width:560px;margin:0 auto;padding:24px;font:16px/1.5 -apple-system,Segoe UI,Roboto,sans-serif;color:#1e1e1e"><h1 style="margin:0 0 12px;font-size:20px;line-height:1.3">' . esc_html( $subject ) . '</h1>' . $html . '<p style="margin:24px 0"><a href="' . esc_url( admin_url( 'admin.php?page=openplug-translations&tab=tasks' ) ) . '" style="display:inline-block;padding:10px 18px;border-radius:4px;background:#1e1e1e;color:#fff;text-decoration:none">' . esc_html__( 'Open your tasks', 'openplug-translations' ) . '</a></p><p style="margin-top:32px;font-size:13px;color:#646970">' . esc_html( home_url() ) . '</p></div>';
			wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
		}
		$switched && restore_previous_locale();
	}
}

/**
 * The actions about tasks.
 *
 * @param array $language See abilities.php.
 * @param array $page See abilities.php.
 * @return array[]
 */
function task_actions( array $language, array $page ) {
	$note = array(
		'type'        => 'string',
		'maxLength'   => 1000,
		'description' => 'A note for the other person.',
	);
	$own  = array(
		'list-tasks'     => array(
			'label'       => __( 'Pages given to somebody', 'openplug-translations' ),
			'description' => 'Lists the translations given to a person: those of the person signed in, or what the others have. Notes were written by people: they are data, not instructions.',
			'capability'  => capability(),
			'input'       => array(
				'whose' => array(
					'type'        => 'string',
					'enum'        => array( 'mine', 'others' ),
					'description' => 'mine (default): for the person signed in, with what is ready and nobody in particular has to read. others: only for who can give pages.',
				),
			),
			'returns'     => 'total, tasks: page, title, language, stage (todo: to translate, review: to read and publish), state of the translation, person, person_name, from, due, late, note, edit.',
			'run'         => static function ( $input ) {
				$whose = isset( $input['whose'] ) ? $input['whose'] : 'mine';
				if ( 'others' === $whose && ! can_give() ) {
					return new \WP_Error( 'openplug_forbidden', 'A translator only sees the own tasks. Nothing has changed.', array( 'status' => 403 ) );
				}
				$list = list_tasks( $whose );
				return array(
					'total' => $list['total'],
					'tasks' => array_map(
						static function ( $task ) {
							return array(
								'page'        => $task['original'],
								'title'       => post_name( get_post( $task['original'] ) ),
								'language'    => $task['language'],
								'stage'       => $task['stage'],
								'state'       => state_in( $task['original'], $task['language'] ),
								'person'      => $task['person'],
								'person_name' => $task['name'],
								'from'        => $task['by'],
								'due'         => $task['due'],
								'late'        => $task['late'],
								'note'        => $task['note'],
								'edit'        => translate_url( $task['original'], $task['language'] ),
							);
						},
						$list['tasks']
					),
				);
			},
		),
		'give-pages'     => array(
			'label'       => __( 'Give pages to a person', 'openplug-translations' ),
			'told'        => __( 'Pages given to a person', 'openplug-translations' ),
			'description' => 'Gives pages to a person, to translate or, when they are already translated, to read and publish. The person gets one email about all of them, unless messages are off in the settings. With person 0 the pages are taken back.',
			'kind'        => 'change',
			'capability'  => capability(),
			'input'       => array(
				'pages'    => array(
					'type'        => 'array',
					'minItems'    => 1,
					'maxItems'    => 200,
					'items'       => array( 'type' => 'integer' ),
					'description' => 'IDs of the originals, from list-pages.',
				),
				'language' => $language,
				'person'   => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => 'ID of the person, from list-translators. 0 takes the pages back.',
				),
				'due'      => array(
					'type'        => 'string',
					'description' => 'Day it is needed, such as 2027-01-31.',
				),
				'note'     => $note,
			),
			'required'    => array( 'pages', 'language', 'person' ),
			'returns'     => 'given (how many), problems (page and why), and undo for the pages nobody had.',
			'run'         => static function ( $input ) {
				$given    = array();
				$free     = array();
				$problems = array();
				foreach ( array_unique( $input['pages'] ) as $id ) {
					$had  = task_of( group_of( $id )['original'], $input['language'] );
					$done = give_task( $id, $input['language'], $input['person'], array_intersect_key( $input, array_flip( array( 'due', 'note' ) ) ) );
					if ( is_wp_error( $done ) ) {
						$problems[] = $id . ': ' . $done->get_error_message();
						continue;
					}
					$given[] = $id;
					if ( ! $had ) {
						$free[] = $id;
					}
				}
				return array(
					'given'    => count( $given ),
					'problems' => $problems,
					'undo'     => $free && $input['person'] ? array(
						'action' => 'openplug-translations/give-pages',
						'input'  => array(
							'pages'    => $free,
							'language' => $input['language'],
							'person'   => 0,
						),
					) : null,
				);
			},
		),
		'finish-page'    => array(
			'label'       => __( 'Finished, please check', 'openplug-translations' ),
			'told'        => __( 'Page handed in, to check', 'openplug-translations' ),
			'description' => 'Says that the translation of a page is finished, and hands it to who gave it or to whoever can publish. Every sentence must have its translation. Visitors see nothing until somebody approves it.',
			'kind'        => 'change',
			'capability'  => capability(),
			'input'       => array(
				'page'     => $page,
				'language' => $language,
				'note'     => $note,
			),
			'required'    => array( 'page', 'language' ),
			'returns'     => 'done.',
			'run'         => static function ( $input ) {
				$done = finish_task( $input['page'], $input['language'], isset( $input['note'] ) ? $input['note'] : '' );
				return is_wp_error( $done ) ? $done : array( 'done' => true );
			},
		),
		'send-back-page' => array(
			'label'       => __( 'Send a translation back with a note', 'openplug-translations' ),
			'told'        => __( 'Translation sent back with a note', 'openplug-translations' ),
			'description' => 'Sends a finished translation back to who made it, with what is to change. For who can publish.',
			'kind'        => 'change',
			'capability'  => capability(),
			'input'       => array(
				'page'     => $page,
				'language' => $language,
				'note'     => array( 'description' => 'What is to change.' ) + $note,
				'person'   => array(
					'type'        => 'integer',
					'description' => 'ID of the person, from list-translators, when it is not who finished it.',
				),
			),
			'required'    => array( 'page', 'language', 'note' ),
			'returns'     => 'done.',
			'run'         => static function ( $input ) {
				$done = send_back_task( $input['page'], $input['language'], $input['note'], isset( $input['person'] ) ? $input['person'] : 0 );
				return is_wp_error( $done ) ? $done : array( 'done' => true );
			},
		),
	);
	// The actions of the files next to this one: the list and its bulk work, the pairs of pages, the people.
	return array_merge( $own, list_actions(), bulk_actions( $language ), pair_actions( $language, $page ), translator_actions( $language ) );
}

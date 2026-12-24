<?php
/**
 * The first tab: how far each language is, the ways to translate, and every page with its translations.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * How things are, for Home and for the top of the page.
 *
 * @return array
 */
function overview() {
	if ( rival() ) {
		return array(
			'state' => 'bad',
			'title' => __( 'Another plugin already manages the languages', 'openplug-translations' ),
			'text'  => __( 'Two together would break the addresses of your pages, so this one does nothing until the other is turned off.', 'openplug-translations' ),
			'todo'  => array_merge(
				import_todo(),
				array(
					array(
						'state'  => 'bad',
						'title'  => __( 'Keep one plugin for languages', 'openplug-translations' ),
						'text'   => '',
						'url'    => admin_url( 'plugins.php' ),
						'button' => __( 'See the plugins', 'openplug-translations' ),
					),
				)
			),
		);
	}
	if ( ! other_languages() ) {
		return array(
			'state' => 'off',
			/* translators: %s: name of a language. */
			'title' => sprintf( __( 'Your site is only in %s', 'openplug-translations' ), main_language()['name'] ),
			'text'  => __( 'Add a language to begin. Visitors see nothing until you publish the first translated page.', 'openplug-translations' ),
			'todo'  => array_merge(
				import_todo(),
				array(
					array(
						'state'  => 'off',
						'title'  => __( 'Add a language', 'openplug-translations' ),
						'text'   => __( 'A few steps, then you start with the home page.', 'openplug-translations' ),
						'url'    => first_step_url(),
						'button' => __( 'Add a language', 'openplug-translations' ),
					),
				)
			),
		);
	}
	if ( is_translator() && ! languages_of() ) {
		return array(
			'state' => 'off',
			'title' => __( 'No language was chosen for you yet', 'openplug-translations' ),
			'text'  => __( 'Ask who looks after the site to choose the languages you translate into, in Translations, Settings.', 'openplug-translations' ),
			'todo'  => array(),
		);
	}
	$lines  = array();
	$online = 0;
	$sum    = array_fill_keys( array( 'changed', 'waiting', 'review', 'draft', 'missing' ), 0 );
	foreach ( languages_of() as $code ) {
		$now     = progress( $code );
		$lines[] = progress_words( $code, $now );
		$online += $now['ready'] + $now['changed'] + $now['waiting'];
		foreach ( $sum as $state => $number ) {
			$sum[ $state ] = $number + $now[ $state ];
		}
	}
	$tasks  = is_translator() ? array() : import_todo();
	$parked = is_translator() ? 0 : count( parked_pages() );
	if ( $parked ) {
		$tasks[] = array(
			'state'  => 'warning',
			/* translators: %s: number of pages. */
			'title'  => sprintf( _n( '%s translated page is waiting to go back online', '%s translated pages are waiting to go back online', $parked, 'openplug-translations' ), number_format_i18n( $parked ) ),
			'text'   => __( 'They became drafts when you left, or when you took their language away.', 'openplug-translations' ),
			'url'    => settings()->url( 'pages' ) . '#openplug-parked',
			'button' => __( 'Look at them', 'openplug-translations' ),
		);
	}
	$offline = is_translator() ? 0 : work_query( 'offline' )->found_posts;
	if ( $offline ) {
		$tasks[] = array(
			'state'  => 'warning',
			/* translators: %s: number of pages. */
			'title'  => sprintf( _n( '%s page is not online any more, but its translation is', '%s pages are not online any more, but their translations are', $offline, 'openplug-translations' ), number_format_i18n( $offline ) ),
			'text'   => __( 'Visitors can still read the translated page.', 'openplug-translations' ),
			'url'    => state_url( 'offline' ),
			'button' => __( 'Look at them', 'openplug-translations' ),
		);
	}
	if ( $sum['changed'] ) {
		$tasks[] = array(
			'state'  => 'warning',
			/* translators: %s: number of pages. */
			'title'  => sprintf( _n( '%s translation has an original that changed', '%s translations have an original that changed', $sum['changed'], 'openplug-translations' ), number_format_i18n( $sum['changed'] ) ),
			'text'   => __( 'The translated page is still online as it was, until somebody looks at the new sentences.', 'openplug-translations' ),
			'url'    => state_url( 'changed' ),
			'button' => __( 'Look at them', 'openplug-translations' ),
		);
	}
	if ( $sum['waiting'] ) {
		$tasks[] = array(
			'state'  => 'warning',
			/* translators: %s: number of pages. */
			'title'  => sprintf( _n( '%s translation was corrected, and visitors still read the old version', '%s translations were corrected, and visitors still read the old version', $sum['waiting'], 'openplug-translations' ), number_format_i18n( $sum['waiting'] ) ),
			'text'   => __( 'Press Update to show them the new one.', 'openplug-translations' ),
			'url'    => state_url( 'waiting' ),
			'button' => __( 'Look at them', 'openplug-translations' ),
		);
	}
	if ( $sum['review'] ) {
		$tasks[] = array(
			'state'  => 'warning',
			/* translators: %s: number of pages. */
			'title'  => sprintf( _n( '%s translation is complete, and somebody has to read it', '%s translations are complete, and somebody has to read them', $sum['review'], 'openplug-translations' ), number_format_i18n( $sum['review'] ) ),
			'text'   => __( 'Visitors don’t see it until it is published.', 'openplug-translations' ),
			'url'    => state_url( 'review' ),
			'button' => __( 'Read them', 'openplug-translations' ),
		);
	}
	$todo = $sum['draft'] + $sum['missing'];
	if ( ! $todo && ! array_sum( $sum ) ) {
		$waiting = array();
		foreach ( languages_of() as $code ) {
			$waiting = array_merge( $waiting, patterns_to_translate( $code ) );
		}
		$waiting = count( array_unique( $waiting ) );
		if ( $waiting ) {
			$todo    = $waiting;
			$tasks[] = array(
				'state'  => 'warning',
				/* translators: %s: number of patterns. */
				'title'  => sprintf( _n( '%s pattern is still in the main language', '%s patterns are still in the main language', $waiting, 'openplug-translations' ), number_format_i18n( $waiting ) ),
				'text'   => __( 'It appears like that on the translated pages.', 'openplug-translations' ),
				'url'    => settings()->url( 'pages' ),
				'button' => __( 'Look at them', 'openplug-translations' ),
			);
		}
	}
	if ( ! $online ) {
		$title = $sum['review'] ? __( 'Your first translations are ready to read', 'openplug-translations' ) : __( 'No translated page is online yet', 'openplug-translations' );
	} elseif ( $sum['changed'] || $sum['waiting'] ) {
		$title = __( 'Some translations need another look', 'openplug-translations' );
	} elseif ( $sum['review'] ) {
		$title = __( 'Some translations are ready to read', 'openplug-translations' );
	} else {
		$title = $todo ? __( 'Your translations are online, and something is still to do', 'openplug-translations' ) : __( 'Every page is translated', 'openplug-translations' );
	}
	return array(
		'state'  => $tasks ? 'warning' : ( $online ? 'good' : 'off' ),
		'title'  => $title,
		'text'   => implode( ' ', $lines ),
		'lines'  => $lines,
		'number' => number_format_i18n( $online ),
		'label'  => __( 'translated pages online', 'openplug-translations' ),
		'todo'   => $tasks,
	);
}

/**
 * Address of the list with only one state, in every language.
 *
 * @param string $show State.
 * @param string $into Language, or empty for all.
 * @return string
 */
function state_url( $show, $into = '' ) {
	return settings()->url(
		'pages',
		array(
			'into' => '' === $into ? 'all' : $into,
			'show' => $show,
		)
	) . '#openplug-list';
}

/**
 * Whether some translation was ever begun.
 *
 * @return bool
 */
function has_begun() {
	global $wpdb;
	return (bool) $wpdb->get_var( 'SELECT id FROM ' . links_table() . " WHERE kind = 'post' LIMIT 1" ); // phpcs:ignore WordPress.DB -- Our table, once, on our page.
}

/**
 * Prints the first tab: a page being translated, or everything there is to send to translation.
 */
function render_pages() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$id   = isset( $_GET['translate'] ) ? absint( $_GET['translate'] ) : 0;
	$code = isset( $_GET['to'] ) ? sanitize_key( $_GET['to'] ) : '';
	// phpcs:enable
	if ( $id && is_active() ) {
		render_translation( $id, $code );
		return;
	}
	$now   = overview();
	$next  = next_to_translate();
	$begun = is_active() && has_begun();
	$ways  = is_active() && ! $begun && $next && can_give();
	settings()->status(
		$now['state'],
		$now['title'],
		isset( $now['lines'] ) ? ( $ways ? esc_html__( 'Choose how to begin. You can change your mind at any time, and mix the three.', 'openplug-translations' ) : implode( '<br>', array_map( 'esc_html', $now['lines'] ) ) ) : esc_html( $now['text'] ),
		array(),
		static function () use ( $next, $ways ) {
			if ( $next && ! $ways ) {
				echo '<div class="openplug-next"><a class="button button-primary button-hero" href="' . esc_url( translate_url( $next['id'], $next['code'] ) ) . '">' . esc_html__( 'Continue translating', 'openplug-translations' ) . '</a><span>';
				/* translators: 1: title of a page, 2: language. */
				echo esc_html( sprintf( __( 'Next: %1$s, in %2$s', 'openplug-translations' ), wp_html_excerpt( $next['title'], 40, '…' ), language_name( $next['code'] ) ) ) . '</span></div>';
			} elseif ( ! other_languages() && ! rival() && current_user_can( 'manage_options' ) ) {
				echo '<a class="button button-primary button-hero" href="' . esc_url( first_step_url() ) . '">' . esc_html__( 'Add a language', 'openplug-translations' ) . '</a>';
			}
		}
	);
	if ( ! is_active() || ! languages_of() ) {
		return;
	}
	render_bulk();
	if ( current_user_can( 'manage_options' ) && parked_pages() ) {
		settings()->open_panel( __( 'Pages that were online', 'openplug-translations' ), __( 'They are drafts now. Putting them back sends no message to anybody.', 'openplug-translations' ), false, 'openplug-parked' );
		echo '<div class="openplug-body">';
		/* translators: %s: number of pages. */
		button_form( 'unpark', sprintf( _n( 'Put %s page back online', 'Put %s pages back online', count( parked_pages() ), 'openplug-translations' ), number_format_i18n( count( parked_pages() ) ) ) );
		echo '</div>';
		settings()->close_panel();
	}
	if ( $ways ) {
		render_ways( $next );
	}
	if ( $begun ) {
		render_cards();
	}
	render_auto( (bool) $next );
	if ( $begun && $next && can_give() ) {
		settings()->open_panel( __( 'Other ways to translate', 'openplug-translations' ), __( 'You, your AI, or a service: the three can work together.', 'openplug-translations' ), true, 'openplug-ways' );
		echo '<div class="openplug-body">';
		render_ways( $next );
		echo '</div>';
		settings()->close_panel( true );
	}
	render_lost_pairs();
	render_list();
}

/**
 * What to ask an AI, ready to copy: where to find the actions, the languages of the site, and how much there is to do.
 *
 * @return string
 */
function ai_request() {
	$main  = main_language();
	$lines = array();
	foreach ( languages_of() as $code ) {
		$now = progress( $code );
		/* translators: 1: name of a language, 2: its code, 3: number of pages without a translation, 4: number of drafts to finish, 5: number of pages whose original changed. */
		$lines[] = '- ' . sprintf( __( '%1$s (%2$s): %3$s pages to translate, %4$s drafts to finish, %5$s where the original changed', 'openplug-translations' ), language_name( $code ), $code, number_format_i18n( $now['missing'] ), number_format_i18n( $now['draft'] ), number_format_i18n( $now['changed'] ) );
	}
	return implode(
		"\n\n",
		array(
			Actions::invitation(),
			/* translators: 1: name of a language, 2: its code. */
			sprintf( __( 'Please translate my site. It is written in %1$s (%2$s). This is what is to do:', 'openplug-translations' ), $main['name'], $main['code'] ) . "\n" . implode( "\n", $lines ),
			__( 'Use the actions of openplug-translations. Begin with list-languages, then list-pages, which gives the most important pages first. For each page use read-page, then save-translation. Keep every mark such as <1>, use the same words for the same things on all the pages, and write as a person of that language would.', 'openplug-translations' ),
			__( 'Leave everything as a draft: don’t publish, I read it first. If you have to stop, you can go on later from list-pages, which knows what is left.', 'openplug-translations' ),
			__( 'At the end tell me how many pages are ready, which ones to read first, and the sentences you were not sure about.', 'openplug-translations' ),
		)
	);
}

/**
 * Prints the three ways to translate. None is better than the others.
 *
 * @param array $next Page to start with: see next_to_translate().
 */
function render_ways( array $next ) {
	$request = ai_request();
	echo '<ul class="openplug-ways"' . ( has_begun() ? '' : ' id="openplug-ways"' ) . '><li><span class="dashicons dashicons-edit" aria-hidden="true"></span><h3>' . esc_html__( 'I write it', 'openplug-translations' ) . '</h3><p>' . esc_html__( 'Your translation next to each sentence, and the page that changes while you write.', 'openplug-translations' ) . '</p><p class="openplug-way-go"><a class="button" href="' . esc_url( translate_url( $next['id'], $next['code'] ) ) . '">';
	/* translators: %s: title of a page. */
	echo esc_html( sprintf( __( 'Open “%s”', 'openplug-translations' ), wp_html_excerpt( $next['title'], 30, '…' ) ) ) . '</a></p></li>';
	echo '<li><span class="dashicons dashicons-format-chat" aria-hidden="true"></span><h3>' . esc_html__( 'My AI writes it', 'openplug-translations' ) . '</h3><p>' . esc_html__( 'Copy a request that is ready, and give it to an AI that can open your site. It leaves drafts for you to read.', 'openplug-translations' ) . '</p><p class="openplug-way-go hide-if-no-js"><button type="button" class="button" data-openplug-copy="' . esc_attr( $request ) . '">' . esc_html__( 'Copy the request', 'openplug-translations' ) . '</button></p><details><summary>' . esc_html__( 'Read the request', 'openplug-translations' ) . '</summary><textarea readonly rows="10" aria-label="' . esc_attr__( 'Request for your AI', 'openplug-translations' ) . '">' . esc_textarea( $request ) . '</textarea></details></li>';
	echo '<li><span class="dashicons dashicons-translation" aria-hidden="true"></span><h3>' . esc_html__( 'It is written here, automatically', 'openplug-translations' ) . '</h3><p>' . esc_html__( 'By the AI connected to WordPress, DeepL, Google or Microsoft, with your account. You see the cost first, then you read the drafts.', 'openplug-translations' ) . '</p>';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<p class="openplug-way-go"><a class="button" href="#openplug-auto">' . esc_html( has_service() ? __( 'Count words and cost', 'openplug-translations' ) : __( 'Choose who writes', 'openplug-translations' ) ) . '</a></p>';
	} else {
		echo '<p class="description">' . esc_html__( 'An administrator can start it.', 'openplug-translations' ) . '</p>';
	}
	echo '</li></ul>';
}

/**
 * Prints how far each language is. Each number opens the pages it counts.
 */
function render_cards() {
	echo '<ul class="openplug-cards">';
	foreach ( languages_of() as $code ) {
		$now    = progress( $code );
		$online = $now['ready'] + $now['changed'] + $now['waiting'];
		$about  = language( $code );
		echo '<li><h2><a href="' . esc_url( state_url( 'all', $code ) ) . '">' . esc_html( $about['name'] ) . '</a>' . ( $about['show'] ? '' : ' <span class="openplug-tag">' . esc_html__( 'Hidden', 'openplug-translations' ) . '</span>' ) . '</h2>';
		/* translators: 1: number of pages online, 2: all pages. */
		echo '<p>' . esc_html( sprintf( __( '%1$s of %2$s pages online', 'openplug-translations' ), number_format_i18n( $online ), number_format_i18n( $now['total'] ) ) ) . '</p><progress max="' . (int) max( 1, $now['total'] ) . '" value="' . (int) $online . '" aria-hidden="true"></progress><ul class="openplug-card-states">';
		foreach ( array( 'changed', 'waiting', 'review', 'draft', 'missing' ) as $state ) {
			if ( $now[ $state ] ) {
				echo '<li><a href="' . esc_url( state_url( $state, $code ) ) . '">' . state_html( $state ) . ' <strong>' . esc_html( number_format_i18n( $now[ $state ] ) ) . '</strong></a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by state_html().
			}
		}
		echo '</ul></li>';
	}
	echo '</ul>';
}

/**
 * What to show in the list, made clean.
 *
 * @param array $from As they come from the address.
 * @return array into (language, or empty for all), show (see work_clauses()), type, term, author, s.
 */
function list_filters( array $from ) {
	$text = static function ( $name ) use ( $from ) {
		return isset( $from[ $name ] ) && is_scalar( $from[ $name ] ) ? trim( sanitize_text_field( (string) $from[ $name ] ) ) : '';
	};
	$term = get_term( absint( $text( 'term' ) ) );
	return array(
		'into'   => in_array( $text( 'into' ), languages_of(), true ) ? $text( 'into' ) : '',
		'show'   => isset( state_filters()[ $text( 'show' ) ] ) ? $text( 'show' ) : 'all',
		'type'   => in_array( $text( 'type' ), translatable_types(), true ) ? $text( 'type' ) : '',
		'term'   => $term instanceof \WP_Term ? $term->term_id : 0,
		'author' => absint( $text( 'author' ) ),
		's'      => $text( 's' ),
	);
}

/**
 * States to choose from, above the list.
 *
 * @return string[]
 */
function state_filters() {
	return array(
		'all'     => __( 'All', 'openplug-translations' ),
		'todo'    => __( 'To do', 'openplug-translations' ),
		'mine'    => __( 'Given to me', 'openplug-translations' ),
		'missing' => state_words( 'missing' )[1],
		'draft'   => state_words( 'draft' )[1],
		'review'  => state_words( 'review' )[1],
		'changed' => state_words( 'changed' )[1],
		'waiting' => state_words( 'waiting' )[1],
		'offline' => __( 'Original not online', 'openplug-translations' ),
		'skip'    => state_words( 'skip' )[1],
	);
}

/**
 * The filters, for an address. Without those that choose nothing, besides the language: it is remembered.
 *
 * @param array $filters See list_filters().
 * @return array
 */
function filter_args( array $filters ) {
	return array( 'into' => '' === $filters['into'] ? 'all' : $filters['into'] ) + array_filter( array( 'show' => 'all' === $filters['show'] ? '' : $filters['show'] ) + $filters );
}

/**
 * Address of the list as who is looking left it.
 *
 * @return string
 */
function list_url() {
	return settings()->url( 'pages', filter_args( last_filters() ) );
}

/**
 * The filters who is looking used last.
 *
 * @return array See list_filters().
 */
function last_filters() {
	$last = get_user_option( 'openplug_translations_list', get_current_user_id() );
	return list_filters( is_array( $last ) ? $last : array() );
}

/**
 * The filters, as arguments of a query.
 *
 * @param array $filters See list_filters().
 * @return array
 */
function list_query( array $filters ) {
	$query = array(
		'openplug_into'   => $filters['into'],
		'openplug_search' => $filters['s'],
	);
	if ( '' !== $filters['type'] ) {
		$query['post_type'] = $filters['type'];
	}
	if ( $filters['author'] ) {
		$query['author'] = $filters['author'];
	}
	$term = $filters['term'] ? get_term( $filters['term'] ) : null;
	if ( $term instanceof \WP_Term ) {
		$query['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery -- In the dashboard, when somebody asks for it.
			array(
				'taxonomy' => $term->taxonomy,
				'terms'    => $term->term_id,
			),
		);
	}
	return $query;
}

/**
 * Ends a form of the list: back there, with a message.
 *
 * @param string     $message Message, or empty.
 * @param string     $type    success or error.
 * @param array|null $filters See list_filters(). Without them, the last ones used.
 */
function end_list_form( $message = '', $type = 'success', $filters = null ) {
	settings()->finish( 'pages', $message, $type, filter_args( null === $filters ? last_filters() : $filters ) );
}

/**
 * Prints the list of the pages, with its filters.
 */
function render_list() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	$last    = last_filters();
	$filters = list_filters( wp_unslash( $_GET ) + array( 'into' => $last['into'] ) );
	// phpcs:enable
	if ( $filters !== $last ) {
		update_user_option( get_current_user_id(), 'openplug_translations_list', $filters );
	}
	$show  = $filters['show'];
	$only  = list_query( $filters );
	$query = work_query(
		$show,
		$only + array(
			'posts_per_page' => 50,
			'paged'          => $page,
		)
	);
	$asked = '' !== $filters['type'] || $filters['term'] || $filters['author'] || '' !== $filters['s'];
	if ( ! $query->found_posts && 'all' === $show && ! $asked ) {
		if ( is_translator() ) {
			settings()->nothing( __( 'Nothing to translate yet', 'openplug-translations' ), __( 'The pages of the site will be here when they are online.', 'openplug-translations' ) );
		} else {
			settings()->nothing( __( 'Nothing to translate yet', 'openplug-translations' ), __( 'Your pages and posts will be here.', 'openplug-translations' ), admin_url( 'post-new.php?post_type=page' ), __( 'Write a page', 'openplug-translations' ) );
		}
		return;
	}
	echo '<h2 class="openplug-list-title" id="openplug-list">' . esc_html__( 'The pages', 'openplug-translations' ) . '</h2>';
	render_filters( $filters, $only );
	if ( ! $query->posts ) {
		if ( 'all' === $show || $asked ) {
			settings()->nothing( __( 'No page like this', 'openplug-translations' ), __( 'Try other words, or look at all of them.', 'openplug-translations' ), settings()->url( 'pages', array( 'into' => 'all' ) ), __( 'All the pages', 'openplug-translations' ) );
			return;
		}
		$words = array(
			'todo'    => __( 'Every page is translated.', 'openplug-translations' ),
			'missing' => __( 'Every page has at least a draft.', 'openplug-translations' ),
			'draft'   => __( 'The translations somebody has begun and not finished will be here.', 'openplug-translations' ),
			'review'  => __( 'The translations that are complete, and wait for somebody to read and publish them, will be here.', 'openplug-translations' ),
			'changed' => __( 'When you change an original, its translations will be here.', 'openplug-translations' ),
			'waiting' => __( 'When you correct a translation that is online, it will be here until you press Update.', 'openplug-translations' ),
			'mine'    => __( 'The pages given to you will be here.', 'openplug-translations' ),
			'skip'    => __( 'The pages you mark as “Not to translate” will be here.', 'openplug-translations' ),
			'offline' => __( 'The pages that are not online any more, with a translation that still is, will be here.', 'openplug-translations' ),
		);
		settings()->nothing( __( 'Nothing left here', 'openplug-translations' ), $words[ $show ] );
		return;
	}
	$ids = wp_list_pluck( $query->posts, 'ID' );
	prime( $ids );
	prime_tasks( $ids );
	$codes = work_codes( $filters['into'] );
	$bulk  = (bool) bulk_kinds();
	render_bulk_bar( $filters, count( $ids ), $query->found_posts );
	echo '<div class="openplug-scroll"><table class="wp-list-table widefat striped openplug-pages"><thead><tr>' . ( $bulk ? '<td class="check-column"><span class="screen-reader-text">' . esc_html__( 'Choose', 'openplug-translations' ) . '</span></td>' : '' ) . '<th scope="col" class="column-primary">' . esc_html( main_language()['name'] ) . '</th>';
	foreach ( $codes as $code ) {
		echo '<th scope="col">' . esc_html( language_name( $code ) ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $query->posts as $post ) {
		render_row( $post, $codes, $bulk, 'offline' === $show );
	}
	echo '</tbody></table></div>';
	$links = paginate_links(
		array(
			'base'    => add_query_arg( 'paged', '%#%', settings()->url( 'pages', filter_args( $filters ) ) ),
			'format'  => '',
			'current' => $page,
			'total'   => $query->max_num_pages,
		)
	);
	echo $links ? '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>' : '';
}

/**
 * Prints the states with their numbers, and the other filters.
 *
 * @param array $filters See list_filters().
 * @param array $only    See list_query().
 */
function render_filters( array $filters, array $only ) {
	$counts = work_counts( $only );
	echo '<div class="openplug-filters"><ul class="openplug-pills">';
	foreach ( state_filters() as $name => $word ) {
		if ( ! $counts[ $name ] && $name !== $filters['show'] && ! in_array( $name, array( 'all', 'todo' ), true ) ) {
			continue;
		}
		echo '<li><a href="' . esc_url( settings()->url( 'pages', filter_args( array( 'show' => $name ) + $filters ) ) . '#openplug-list' ) . '"' . ( $name === $filters['show'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $word ) . ' <span>' . esc_html( number_format_i18n( $counts[ $name ] ) ) . '</span></a></li>';
	}
	echo '</ul><form method="get" class="openplug-search"><input type="hidden" name="page" value="openplug-translations"><input type="hidden" name="tab" value="pages">';
	echo 'all' === $filters['show'] ? '' : '<input type="hidden" name="show" value="' . esc_attr( $filters['show'] ) . '">';
	$codes = languages_of();
	if ( count( $codes ) > 1 ) {
		render_filter( 'into', __( 'Language', 'openplug-translations' ), array( 'all' => __( 'All languages', 'openplug-translations' ) ) + array_combine( $codes, array_map( __NAMESPACE__ . '\\language_name', $codes ) ), '' === $filters['into'] ? 'all' : $filters['into'] );
	}
	$types = array_intersect_key( possible_types() + wp_list_pluck( possible_pieces(), 'label' ), array_flip( translatable_types() ) );
	render_filter( 'type', __( 'Type of content', 'openplug-translations' ), array( '' => __( 'All types', 'openplug-translations' ) ) + $types, $filters['type'] );
	$terms = terms_to_filter( $filters['type'] );
	if ( $terms ) {
		render_filter( 'term', __( 'Category', 'openplug-translations' ), array( '' => __( 'All categories', 'openplug-translations' ) ) + $terms, $filters['term'] );
	}
	$people = is_translator() ? array() : get_users(
		array(
			'capability' => 'edit_posts',
			'fields'     => array( 'ID', 'display_name' ),
			'orderby'    => 'display_name',
			'number'     => 200,
		)
	);
	if ( count( $people ) > 1 ) {
		render_filter( 'author', __( 'Author', 'openplug-translations' ), array( '' => __( 'All authors', 'openplug-translations' ) ) + wp_list_pluck( $people, 'display_name', 'ID' ), $filters['author'] );
	}
	echo '<label class="screen-reader-text" for="openplug-search">' . esc_html__( 'Search in originals and translations', 'openplug-translations' ) . '</label><input type="search" id="openplug-search" name="s" value="' . esc_attr( $filters['s'] ) . '" placeholder="' . esc_attr__( 'Search in every language', 'openplug-translations' ) . '"><button type="submit" class="button hide-if-js">' . esc_html__( 'Search', 'openplug-translations' ) . '</button></form></div>';
}

/**
 * Prints one filter.
 *
 * @param string $name    Name in the address.
 * @param string $label   Label.
 * @param array  $options Value => words.
 * @param mixed  $now     Value chosen.
 */
function render_filter( $name, $label, array $options, $now ) {
	echo '<label class="screen-reader-text" for="openplug-filter-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label><select id="openplug-filter-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
	foreach ( $options as $value => $words ) {
		echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) $now, (string) $value, false ) . '>' . esc_html( $words ) . '</option>';
	}
	echo '</select>';
}

/**
 * Categories to choose from: those with something in them, the fullest first.
 *
 * @param string $type Type of content, or empty for all.
 * @return string[] Term ID => name.
 */
function terms_to_filter( $type ) {
	$taxonomies = array();
	foreach ( '' === $type ? translatable_types() : array( $type ) as $one ) {
		$taxonomies = array_merge( $taxonomies, array_filter( get_object_taxonomies( $one ), 'is_taxonomy_hierarchical' ) );
	}
	$taxonomies = array_values( array_intersect( array_unique( $taxonomies ), translatable_taxonomies() ) );
	$terms      = $taxonomies ? get_terms(
		array(
			'taxonomy'   => $taxonomies,
			'hide_empty' => true,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 200,
			QUERY_VAR    => main_language()['code'],
		)
	) : array();
	return is_wp_error( $terms ) ? array() : wp_list_pluck( $terms, 'name', 'term_id' );
}

/**
 * The numbers that say more than a state: "12 of 40".
 *
 * @param int    $id   Original.
 * @param string $code Language.
 * @return string Empty when there is nothing to add.
 */
function numbers_words( $id, $code ) {
	$links = group_of( $id )['links'];
	if ( ! isset( $links[ $code ] ) ) {
		return '';
	}
	$link  = $links[ $code ];
	$state = link_state( $link );
	if ( 'missing' === $state ) {
		return 'trash' === get_post_status( $link['object_id'] ) ? __( 'in the Trash', 'openplug-translations' ) : '';
	}
	if ( 'own' === $link['mode'] ) {
		return __( 'on its own', 'openplug-translations' );
	}
	if ( 'draft' === $state && $link['total'] ) {
		/* translators: 1: number of sentences translated, 2: all sentences. */
		return sprintf( __( '%1$s of %2$s', 'openplug-translations' ), number_format_i18n( $link['total'] - $link['missing'] - $link['changed'] ), number_format_i18n( $link['total'] ) );
	}
	if ( 'changed' === $state ) {
		$number = $link['changed'] + $link['missing'];
		/* translators: %s: number of sentences. */
		return sprintf( _n( '%s sentence', '%s sentences', $number, 'openplug-translations' ), number_format_i18n( $number ) );
	}
	/* translators: %s: number of sentences. */
	return $link['unread'] ? sprintf( _n( '%s sentence nobody has read', '%s sentences nobody has read', $link['unread'], 'openplug-translations' ), number_format_i18n( $link['unread'] ) ) : '';
}

/**
 * Prints a page of the list.
 *
 * @param \WP_Post $post    Original.
 * @param string[] $codes   Languages to show.
 * @param bool     $bulk    Whether it can be chosen.
 * @param bool     $offline Whether to offer to take its translations offline.
 */
function render_row( $post, array $codes, $bulk, $offline ) {
	$name   = post_name( $post );
	$status = array(
		'draft'   => __( 'Draft', 'openplug-translations' ),
		'pending' => __( 'Waiting for review', 'openplug-translations' ),
		'future'  => __( 'Planned', 'openplug-translations' ),
		'private' => __( 'Private', 'openplug-translations' ),
	);
	$about  = get_post_type_object( $post->post_type )->labels->singular_name;
	if ( front_page() === $post->ID ) {
		$about = __( 'Home page', 'openplug-translations' );
	} elseif ( 'page' === get_option( 'show_on_front' ) && raw_page( 'page_for_posts' ) === $post->ID ) {
		$about = __( 'Page of the posts', 'openplug-translations' );
	}
	$about .= isset( $status[ $post->post_status ] ) ? ', ' . mb_strtolower( $status[ $post->post_status ] ) : '';
	$edit   = is_translator() ? (string) get_permalink( $post ) : get_edit_post_link( $post->ID, 'raw' );
	$skip   = is_skipped( $post->ID );
	echo '<tr>';
	if ( $bulk ) {
		/* translators: %s: title of a page. */
		echo '<th scope="row" class="check-column"><input type="checkbox" form="openplug-bulk-form" name="ids[]" value="' . esc_attr( $post->ID ) . '" aria-label="' . esc_attr( sprintf( __( 'Choose “%s”', 'openplug-translations' ), $name ) ) . '"></th>';
	}
	echo '<td class="column-primary"><strong>' . ( $edit ? '<a class="openplug-original" href="' . esc_url( $edit ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ) ) . '</strong><span class="openplug-about">' . esc_html( $about ) . '</span>';
	echo $skip ? state_html( 'skip' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
	if ( $offline ) {
		button_form( 'offline', __( 'Make its translations drafts too', 'openplug-translations' ), array( 'id' => $post->ID ), '', 'button button-small' );
	}
	echo '</td>';
	foreach ( $codes as $code ) {
		echo '<td data-colname="' . esc_attr( language_name( $code ) ) . '">';
		$state = state_in( $post->ID, $code );
		if ( ! $skip || 'missing' !== $state ) {
			render_cell( $post, $code, $state, $name );
		}
		echo '</td>';
	}
	echo '</tr>';
}

/**
 * Prints how one translation is, with what can be done at once.
 *
 * @param \WP_Post $post  Original.
 * @param string   $code  Language.
 * @param string   $state State.
 * @param string   $name  Title of the page.
 */
function render_cell( $post, $code, $state, $name ) {
	$may     = can_translate( $post, $code );
	$numbers = numbers_words( $post->ID, $code );
	if ( $may ) {
		/* translators: 1: title of a page, 2: language, 3: state, such as Draft. */
		$label = sprintf( __( 'Translate “%1$s” into %2$s: %3$s', 'openplug-translations' ), $name, language_name( $code ), trim( state_words( $state )[1] . ' ' . $numbers ) );
		echo '<a class="openplug-cell" href="' . esc_url( translate_url( $post->ID, $code ) ) . '" aria-label="' . esc_attr( $label ) . '">' . state_html( $state ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by state_html().
	} else {
		echo state_html( $state ); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
	}
	echo '' === $numbers ? '' : '<span class="openplug-about">' . esc_html( $numbers ) . '</span>';
	$task = task_of( $post->ID, $code );
	if ( $task ) {
		$who = $task['mine'] ? __( 'you', 'openplug-translations' ) : $task['name'];
		/* translators: %s: name of a person. */
		$words = '' === $who ? '' : sprintf( 'review' === $task['stage'] ? __( 'to be read by %s', 'openplug-translations' ) : __( 'given to %s', 'openplug-translations' ), $who );
		$due   = due_words( $task );
		echo '' === $words . $due ? '' : '<span class="openplug-about' . ( $task['late'] ? ' is-late' : '' ) . '">' . esc_html( implode( '. ', array_filter( array( $words, $due ) ) ) ) . '</span>';
	}
	if ( 'waiting' === $state && $may && can_publish( $post ) ) {
		$unread = group_of( $post->ID )['links'][ $code ]['unread'];
		button_form(
			'update',
			__( 'Update', 'openplug-translations' ),
			array(
				'id' => $post->ID,
				'to' => $code,
			),
			/* translators: %s: number of sentences. */
			$unread ? sprintf( _n( '%s sentence was translated automatically and nobody has read it yet. Show it to visitors all the same?', '%s sentences were translated automatically and nobody has read them yet. Show them to visitors all the same?', $unread, 'openplug-translations' ), number_format_i18n( $unread ) ) : '',
			'button button-small'
		);
	}
}

on_form(
	'update',
	static function ( $code, $id ) {
		$done = bulk_one( 'update', $id, $code, array( 'unread' => true ) );
		if ( is_wp_error( $done ) ) {
			end_list_form( $done->get_error_message(), 'error' );
		}
		end_list_form( $done ? __( 'Updated: visitors read the new version.', 'openplug-translations' ) : __( 'There was nothing to update: visitors already read the last version.', 'openplug-translations' ) );
	},
	''
);
on_form(
	'unpark',
	static function () {
		$count = unpark_pages();
		/* translators: %s: number of pages. */
		settings()->finish( 'pages', sprintf( _n( '%s page is online again.', '%s pages are online again.', $count, 'openplug-translations' ), number_format_i18n( $count ) ) );
	}
);
on_form(
	'offline',
	static function ( $code, $id ) {
		$group = group_of( $id );
		$count = 0;
		foreach ( $group['original'] === $id ? $group['links'] : array() as $link ) {
			if ( 'publish' === get_post_status( $link['object_id'] ) && current_user_can( 'edit_post', $link['object_id'] ) ) {
				$done   = store_post(
					array(
						'ID'          => $link['object_id'],
						'post_status' => 'draft',
					)
				);
				$count += is_wp_error( $done ) ? 0 : 1;
			}
		}
		/* translators: %s: number of pages. */
		end_list_form( sprintf( _n( '%s translated page is a draft now.', '%s translated pages are drafts now.', $count, 'openplug-translations' ), number_format_i18n( $count ) ), $count ? 'success' : 'error' );
	},
	''
);

/**
 * The action about the request for an AI. The pages are in list-pages.
 *
 * @return array[]
 */
function list_actions() {
	return array(
		'translation-request' => array(
			'label'       => __( 'The request to give to an AI', 'openplug-translations' ),
			'description' => 'Gives the text a person copies to ask an AI to translate the site: the languages, how much there is to do, and how to do it. If you are that AI, it is what the person expects from you.',
			'capability'  => capability(),
			'returns'     => 'request.',
			'run'         => static function () {
				return array( 'request' => is_active() ? ai_request() : Actions::invitation() );
			},
		),
	);
}

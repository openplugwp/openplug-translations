<?php
/**
 * The editor of a translation: the original on one side, the translation on the other, the page next to them.
 *
 * Without JavaScript it is a form with two columns and two buttons. With it (assets/editor.js) it saves by itself,
 * shows the page while one writes, and links and bold are words to see, not numbers.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * What the script of the editor needs.
 *
 * @return array
 */
function editor_words() {
	return array(
		'url'       => admin_url( 'admin-ajax.php' ),
		'saving'    => __( 'Saving…', 'openplug-translations' ),
		'saved'     => __( 'Saved', 'openplug-translations' ),
		'waiting'   => __( 'Saved. Visitors see it when you press Update.', 'openplug-translations' ),
		'draft'     => __( 'Saved. Visitors don’t see it yet.', 'openplug-translations' ),
		'offline'   => __( 'Not saved: the site does not answer. What you wrote is still here, and we keep trying.', 'openplug-translations' ),
		'again'     => __( 'Try now', 'openplug-translations' ),
		'out'       => __( 'Not saved: you are not logged in any more. Log in again in another tab, then come back here: nothing you wrote is lost.', 'openplug-translations' ),
		'login'     => __( 'Log in', 'openplug-translations' ),
		'loginurl'  => wp_login_url(),
		'address'   => __( 'The new address works after you press Update.', 'openplug-translations' ),
		'update'    => __( 'Update', 'openplug-translations' ),
		/* translators: 1: sentences translated, 2: all sentences. */
		'count'     => __( '%1$s of %2$s sentences', 'openplug-translations' ),
		'first'     => __( 'Go to the first one', 'openplug-translations' ),
		'copyall'   => __( 'They are the same in both languages: copy the original', 'openplug-translations' ),
		'see'       => __( 'See it on the site', 'openplug-translations' ),
		'home'      => __( 'Now the home page', 'openplug-translations' ),
		/* translators: %s: title of a page. */
		'next'      => __( 'Next: %s', 'openplug-translations' ),
		'list'      => __( 'Back to the list', 'openplug-translations' ),
		/* translators: 1: sentences translated, 2: all sentences, 3: sentences a machine translated, that nobody has read. */
		'countRead' => __( '%1$s of %2$s sentences, %3$s to read', 'openplug-translations' ),
		'hint'      => __( 'Enter goes to the next one. It saves by itself.', 'openplug-translations' ),
		'whole'     => __( 'Every sentence is translated. Read the page, then publish it.', 'openplug-translations' ),
		'nothing'   => __( 'Nothing left to do on this page.', 'openplug-translations' ),
		'leave'     => __( 'Every page shows this text: it is saved when you leave the field.', 'openplug-translations' ),
		'partly'    => __( 'Some texts did not arrive. They are still here, and we keep trying.', 'openplug-translations' ),
		'unreadOne' => __( 'A sentence was translated automatically, and nobody has read it yet.', 'openplug-translations' ),
		/* translators: %s: number of sentences. */
		'unreadMany' => __( '%s sentences were translated automatically, and nobody has read them yet.', 'openplug-translations' ),
		'publishAnyway' => __( 'Publish all the same', 'openplug-translations' ),
		'updateAnyway' => __( 'Update all the same', 'openplug-translations' ),
		// Tools of a sentence.
		'right'     => __( 'It is right', 'openplug-translations' ),
		'copy'      => __( 'Copy the original', 'openplug-translations' ),
		'translate' => __( 'Translate', 'openplug-translations' ),
		'similar'   => __( 'Similar sentences', 'openplug-translations' ),
		'versions'  => __( 'Earlier versions', 'openplug-translations' ),
		'note'      => __( 'Note', 'openplug-translations' ),
		'noteFor'   => __( 'Note for who translates. Visitors don’t see it.', 'openplug-translations' ),
		/* translators: %s: what somebody wrote. */
		'noteIs'    => __( 'Note: %s', 'openplug-translations' ),
		'replaced'  => __( 'Replaced.', 'openplug-translations' ),
		'undo'      => __( 'Undo', 'openplug-translations' ),
		'use'       => __( 'Use it', 'openplug-translations' ),
		'visitors'  => __( 'What visitors read now', 'openplug-translations' ),
		'nothingThere' => __( 'No translation: the original', 'openplug-translations' ),
		'noVersions' => __( 'There is no earlier version of this sentence.', 'openplug-translations' ),
		'noSimilar' => __( 'No sentence like this one has been translated yet.', 'openplug-translations' ),
		'noAnswer'  => __( 'The site does not answer. Try again in a moment.', 'openplug-translations' ),
		/* translators: %s: a percentage, such as 80%. */
		'alike'     => __( '%s alike', 'openplug-translations' ),
		'byService' => auto_words( 'service' ),
		/* translators: %s: one or more words. */
		'forgotten' => __( 'The glossary asks for %s. If another form of the word is right here, leave it.', 'openplug-translations' ),
		/* translators: %s: one or more numbers or emails. */
		'figures'   => __( 'In the original there is %s. If it is another one here, leave it.', 'openplug-translations' ),
		/* translators: 1: number of characters, 2: how many search engines show. */
		'long'      => __( '%1$s characters. Search engines show about %2$s.', 'openplug-translations' ),
		/* translators: 1: number of characters, 2: how many search engines show. */
		'tooLong'   => __( '%1$s characters: search engines cut it after about %2$s.', 'openplug-translations' ),
		// Two people on the same page.
		/* translators: %s: one or more names. */
		'here'      => __( 'Also on this page now: %s', 'openplug-translations' ),
		'clash'     => __( 'Somebody else has changed this sentence while you were here. Now it is:', 'openplug-translations' ),
		/* translators: %s: name of a person. */
		'clashOf'   => __( '%s has changed this sentence while you were here. Now it is:', 'openplug-translations' ),
		'theirs'    => __( 'Keep this one', 'openplug-translations' ),
		'mine'      => __( 'Keep mine', 'openplug-translations' ),
		'choose'    => __( 'Another person has written the same sentence: choose which one stays.', 'openplug-translations' ),
		'preview'   => __( 'See the page', 'openplug-translations' ),
		'texts'     => __( 'Back to the texts', 'openplug-translations' ),
		/* translators: %s: text. */
		'other'     => __( '“%s” is not of this page: it comes from a menu, from the theme or from a plugin. It is translated once, for the whole site.', 'openplug-translations' ),
		'find'      => __( 'Find it among the texts of the site', 'openplug-translations' ),
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the address of a page.
		'otherUrl'  => current_user_can( 'manage_options' ) ? settings()->url( 'texts', array( 'to' => isset( $_GET['to'] ) && is_string( $_GET['to'] ) ? sanitize_key( $_GET['to'] ) : '' ) ) . '&find=' : '',
		/* translators: %s: number of sentences. */
		'fill'      => __( 'Translate the empty ones automatically (%s)', 'openplug-translations' ),
		'noPreview' => __( 'The page can’t be shown here. You can translate all the same, and look at it in a new tab.', 'openplug-translations' ),
		'file'      => __( 'Choose a file', 'openplug-translations' ),
	);
}

/**
 * Loads the scripts and the styles of the editor, of the glossary and of "Improve translations".
 */
function editor_assets() {
	$tab    = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to load.
	$screen = is_editing() ? 'editor' : ( in_array( $tab, array( 'words', 'improve' ), true ) ? $tab : '' );
	if ( '' === $screen ) {
		return;
	}
	$name = 'openplug-translations-' . $screen;
	wp_enqueue_script( 'openplug-translations-sentence', plugins_url( 'assets/sentence.js', __DIR__ ), array(), VERSION, true );
	wp_localize_script( 'openplug-translations-sentence', 'openplugMarks', mark_words() );
	'editor' === $screen && wp_enqueue_script( 'openplug-translations-on-page', plugins_url( 'assets/on-page.js', __DIR__ ), array(), VERSION, true );
	wp_enqueue_style( $name, plugins_url( 'assets/' . $screen . '.css', __DIR__ ), array( 'openplug-translations-admin' ), VERSION );
	wp_enqueue_script( $name, plugins_url( 'assets/' . $screen . '.js', __DIR__ ), array( 'openplug-translations-admin', 'openplug-translations-sentence' ), VERSION, true );
	if ( 'editor' === $screen ) {
		wp_localize_script( $name, 'openplugEditor', editor_words() );
		current_user_can( 'upload_files' ) && wp_enqueue_media();
	} elseif ( 'improve' === $screen ) {
		wp_localize_script( $name, 'openplugImprove', improve_words() );
	}
}

/**
 * A sentence as people read it: links and bold as such, in place of the numbers.
 *
 * @param string  $text  Sentence, as in a field.
 * @param array[] $marks Its marks.
 * @return string HTML.
 */
function show_sentence( $text, array $marks ) {
	return (string) preg_replace_callback(
		'~&lt;(/?)(\d+)(/?)&gt;~',
		static function ( $match ) use ( $marks ) {
			$n = (int) $match[2];
			if ( ! isset( $marks[ $n ] ) ) {
				return $match[0];
			}
			if ( ! $marks[ $n ]['pair'] ) {
				return '<span class="openplug-thing">' . esc_html( mark_name( $marks[ $n ] ) ) . '</span>';
			}
			return '/' === $match[1] ? '</span>' : '<span class="openplug-mark is-' . esc_attr( mark_kind( $marks[ $n ] ) ) . '" title="' . esc_attr( mark_name( $marks[ $n ] ) ) . '">';
		},
		esc_html( $text )
	);
}

/**
 * The same, in words.
 *
 * @param array $mark Mark.
 * @return string
 */
function mark_name( array $mark ) {
	return mark_words()[ mark_kind( $mark ) ];
}

/**
 * What is different between two versions of a sentence, word by word.
 *
 * @param string $was Before.
 * @param string $now Now.
 * @return string HTML, or empty when they are too different to compare.
 */
function word_changes( $was, $now ) {
	$cut = static function ( $text ) {
		return preg_split( '~(\s+|</?\d+/?>)~u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
	};
	$a   = $cut( $was );
	$b   = $cut( $now );
	$x   = count( $a );
	$y   = count( $b );
	if ( $x * $y > 250000 ) {
		return '';
	}
	$long = array_fill( 0, $x + 1, array_fill( 0, $y + 1, 0 ) );
	for ( $i = $x - 1; $i >= 0; $i-- ) {
		for ( $j = $y - 1; $j >= 0; $j-- ) {
			$long[ $i ][ $j ] = $a[ $i ] === $b[ $j ] ? $long[ $i + 1 ][ $j + 1 ] + 1 : max( $long[ $i + 1 ][ $j ], $long[ $i ][ $j + 1 ] );
		}
	}
	$parts = array();
	$add   = static function ( $kind, $text ) use ( &$parts ) {
		$text = preg_replace( '~^</?\d+/?>$~', '', $text );
		$last = count( $parts ) - 1;
		if ( $last >= 0 && $parts[ $last ][0] === $kind ) {
			$parts[ $last ][1] .= $text;
		} else {
			$parts[] = array( $kind, $text );
		}
	};
	$i     = 0;
	$j     = 0;
	while ( $i < $x || $j < $y ) {
		if ( $i < $x && $j < $y && $a[ $i ] === $b[ $j ] ) {
			$add( '', $a[ $i ] );
			++$i;
			++$j;
		} elseif ( $j >= $y || ( $i < $x && $long[ $i + 1 ][ $j ] >= $long[ $i ][ $j + 1 ] ) ) {
			$add( 'del', $a[ $i ] );
			++$i;
		} else {
			$add( 'ins', $b[ $j ] );
			++$j;
		}
	}
	$html = '';
	foreach ( $parts as $part ) {
		$word  = 'del' === $part[0] ? __( 'taken away:', 'openplug-translations' ) : __( 'added:', 'openplug-translations' );
		$html .= '' === $part[0] || '' === trim( $part[1] ) ? esc_html( $part[1] ) : '<' . $part[0] . '><span class="screen-reader-text"> ' . esc_html( $word ) . ' </span>' . esc_html( $part[1] ) . '</' . $part[0] . '>';
	}
	return $html;
}

/**
 * Prints the editor of a translation, or what to do when a page is on its own.
 *
 * @param int    $id   Original.
 * @param string $code Language.
 */
function render_translation( $id, $code ) {
	$page = open_translation( $id, $code );
	if ( ! is_wp_error( $page ) && ! can_translate( $page['original'], $code ) ) {
		$page = new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate this page.', 'openplug-translations' ) );
	}
	if ( is_wp_error( $page ) ) {
		settings()->nothing( __( 'This can’t be translated', 'openplug-translations' ), $page->get_error_message(), settings()->url( 'pages' ), __( 'Back to the list', 'openplug-translations' ) );
		return;
	}
	$follows = 'own' !== $page['mode'];
	echo '<div class="openplug-editor' . ( $follows ? '' : ' is-own' ) . '">';
	render_editor_top( $page, $code );
	if ( ! $follows ) {
		render_own( $page, $code );
	} else {
		render_sentences( $page, $code );
	}
	echo '</div>';
}

/**
 * Prints the top of the editor: where one is, the other languages, and the main button.
 *
 * @param array  $page As open_translation() answers.
 * @param string $code Language.
 */
function render_editor_top( array $page, $code ) {
	$original = $page['original'];
	$online   = $page['post'] && in_array( $page['post']->post_status, array( 'publish', 'private', 'future' ), true );
	echo '<header class="openplug-work-top"><a class="openplug-back" href="' . esc_url( list_url() ) . '"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><span>' . esc_html__( 'All the pages', 'openplug-translations' ) . '</span></a><div class="openplug-what"><h1>' . esc_html( post_name( $original ) ) . '</h1>';
	$others = array_diff( array_map( 'strval', array_keys( other_languages() ) ), array( post_language( $original->ID ) ) );
	if ( count( $others ) > 1 ) {
		echo '<nav aria-label="' . esc_attr__( 'Translate into', 'openplug-translations' ) . '">';
		foreach ( $others as $other ) {
			list( , $word, $icon ) = state_words( state_in( $original->ID, $other ) );
			echo '<a class="openplug-pill" href="' . esc_url( translate_url( $original->ID, $other ) ) . '"' . ( $other === $code ? ' aria-current="page"' : '' ) . '><span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( language_name( $other ) ) . '<span class="screen-reader-text">: ' . esc_html( $word ) . '</span></a> ';
		}
		echo '</nav>';
	} else {
		/* translators: %s: name of a language. */
		echo '<span class="openplug-into">' . esc_html( sprintf( __( 'into %s', 'openplug-translations' ), language_name( $code ) ) ) . '</span>';
	}
	echo '</div><div class="openplug-work-buttons">';
	if ( 'own' !== $page['mode'] ) {
		$held = $page['post'] && ! $online && get_post_meta( $page['post']->ID, HELD, true );
		$now  = $page['waiting'] ? editor_words()['waiting'] : ( $held ? __( 'It goes online by itself, together with the original.', 'openplug-translations' ) : '' );
		echo '<span class="openplug-saved" role="status">' . esc_html( $now ) . '</span><button type="button" class="button openplug-look hide-if-no-js" aria-pressed="false">' . esc_html__( 'See the page', 'openplug-translations' ) . '</button>';
		echo '<button type="submit" form="openplug-work" class="button hide-if-js">' . esc_html__( 'Save for later', 'openplug-translations' ) . '</button><button type="submit" form="openplug-work" class="button button-primary" name="publish" value="1"' . ( can_publish( $original ) ? '' : ' data-hand-over="1"' ) . '>' . esc_html( can_publish( $original ) ? ( $online ? __( 'Update', 'openplug-translations' ) : __( 'Publish', 'openplug-translations' ) ) : __( 'Finished, please check', 'openplug-translations' ) ) . '</button>';
	}
	echo '</div></header>';
	if ( 'own' !== $page['mode'] ) {
		$here = who_else( $original->ID, $code );
		/* translators: %s: one or more names. */
		echo '<p class="openplug-here" role="status">' . esc_html( $here ? sprintf( __( 'Also on this page now: %s', 'openplug-translations' ), implode( ', ', $here ) ) : '' ) . '</p>';
	}
}

/**
 * Prints a page on its own: it is changed in the editor of WordPress.
 *
 * @param array  $page As open_translation() answers.
 * @param string $code Language.
 */
function render_own( array $page, $code ) {
	$fields = array(
		'id' => $page['original']->ID,
		'to' => $code,
	);
	if ( ! $page['post'] ) {
		settings()->open_panel( __( 'This page is made with a page builder', 'openplug-translations' ), esc_html__( 'We copy it whole, as a draft, and you translate it there. Visitors don’t see it until you publish it.', 'openplug-translations' ) );
		echo '<div class="openplug-body">';
		button_form( 'own', __( 'Copy the page and open it', 'openplug-translations' ), $fields, '', 'button button-primary' );
		echo '</div>';
		settings()->close_panel();
		render_connect( $page, $code );
		return;
	}
	$changed = 'changed' === $page['state'];
	settings()->status(
		$changed ? 'warning' : 'good',
		$changed ? __( 'The original has changed since you last looked', 'openplug-translations' ) : __( 'This page is on its own', 'openplug-translations' ),
		esc_html__( 'You change it in the editor of WordPress, and the original does not touch it.', 'openplug-translations' ),
		array(),
		static function () use ( $page, $changed, $fields ) {
			echo '<a class="button button-primary" href="' . esc_url( (string) get_edit_post_link( $page['post']->ID, 'raw' ) ) . '">' . esc_html__( 'Open it in the editor', 'openplug-translations' ) . '</a>';
			if ( $changed ) {
				echo '<a class="button" href="' . esc_url( (string) get_permalink( $page['original'] ) ) . '" target="_blank">' . esc_html__( 'See the original', 'openplug-translations' ) . '</a>';
				button_form( 'seen', __( 'It is up to date', 'openplug-translations' ), $fields );
			}
		}
	);
	$look = $page['built'] ? new \WP_Error( 'openplug_built' ) : look_before_attach( $page['post']->ID );
	render_separate( $page['post']->ID );
	if ( is_wp_error( $look ) ) {
		return;
	}
	if ( $look['same'] ) {
		$text = __( 'Layout and pictures will come from the original. Nothing you wrote is lost.', 'openplug-translations' );
	} else {
		/* translators: %s: number of texts. */
		$text = sprintf( _n( 'Layout and pictures will come from the original again. %s text you wrote here goes away: it stays only among the revisions of the page.', 'Layout and pictures will come from the original again. %s texts you wrote here go away: they stay only among the revisions of the page.', count( $look['texts'] ), 'openplug-translations' ), number_format_i18n( count( $look['texts'] ) ) );
	}
	settings()->open_panel( __( 'Follow the original again', 'openplug-translations' ), $text, true );
	echo '<div class="openplug-body">';
	foreach ( array_slice( $look['texts'], 0, 10 ) as $lost ) {
		echo '<p>“' . esc_html( wp_html_excerpt( preg_replace( '~</?\d+/?>~', '', $lost ), 120, '…' ) ) . '”</p>';
	}
	button_form( 'attach', __( 'Follow the original', 'openplug-translations' ), $fields, __( 'Follow the original again? The page goes back to its layout.', 'openplug-translations' ) );
	echo '</div>';
	settings()->close_panel( true );
}

/**
 * Offers to say that a page written before is this translation.
 *
 * @param array  $page As open_translation() answers.
 * @param string $code Language.
 */
function render_connect( array $page, $code ) {
	$original = $page['original'];
	if ( $page['post'] || 'wp_block' === $original->post_type ) {
		return;
	}
	$found = array();
	foreach ( array( $code, main_language()['code'] ) as $written ) { // First those already in this language, then those nobody has given one.
		$found = array_merge(
			$found,
			get_posts(
				array(
					'post_type'   => $original->post_type,
					'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ),
					'numberposts' => 300,
					'orderby'     => 'title',
					'order'       => 'ASC',
					'exclude'     => array( $original->ID ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams -- One.
					QUERY_VAR     => $written,
				)
			)
		);
	}
	prime( wp_list_pluck( $found, 'ID' ) );
	$found = array_filter(
		$found,
		static function ( $post ) {
			return ! group_of( $post->ID )['links'] && current_user_can( 'edit_post', $post->ID );
		}
	);
	if ( ! $found ) {
		return;
	}
	/* translators: %s: name of a language. */
	settings()->open_panel( sprintf( __( 'Do you already have this page in %s?', 'openplug-translations' ), language_name( $code ) ), __( 'Choose it, in place of writing it again.', 'openplug-translations' ), true );
	echo '<div class="openplug-body"><p>' . esc_html__( 'The page you choose keeps its texts and its layout. Its address gets the short name of the language in front, and the old one leads there.', 'openplug-translations' ) . '</p>';
	settings()->open_form( 'openplug_translations_connect' );
	echo '<input type="hidden" name="id" value="' . esc_attr( $original->ID ) . '"><input type="hidden" name="to" value="' . esc_attr( $code ) . '"><p><label class="screen-reader-text" for="openplug-object">' . esc_html__( 'Page', 'openplug-translations' ) . '</label><select id="openplug-object" name="object">';
	foreach ( $found as $post ) {
		echo '<option value="' . esc_attr( $post->ID ) . '">' . esc_html( post_name( $post ) ) . '</option>';
	}
	echo '</select> <button type="submit" class="button">' . esc_html__( 'This is the translation', 'openplug-translations' ) . '</button></p></form></div>';
	settings()->close_panel( true );
}

/**
 * Prints the sentences and the page next to them.
 *
 * @param array  $page As open_translation() answers.
 * @param string $code Language.
 */
function render_sentences( array $page, $code ) {
	$original = $page['original'];
	$front    = front_page() === $original->ID && current_user_can( 'manage_options' );
	$groups   = array(
		'changed' => array(),
		'page'    => array(),
		'quiet'   => array(),
	);
	foreach ( $page['sentences'] as $sentence ) {
		$groups[ 'changed' === $sentence['state'] ? 'changed' : ( $sentence['quiet'] ? 'quiet' : 'page' ) ][] = $sentence;
	}
	$online = $page['post'] && in_array( $page['post']->post_status, array( 'publish', 'private', 'future' ), true );
	$teach  = current_user_can( 'manage_options' ) && has_action( 'admin_post_openplug_translations_teach' );
	$main   = main_language();
	echo '<div class="openplug-work"><div class="openplug-texts"><div class="openplug-said" tabindex="-1" hidden></div>';
	$task = function_exists( __NAMESPACE__ . '\\task_of' ) ? task_of( $original->ID, $code ) : null;
	if ( $task && '' !== $task['note'] ) {
		/* translators: %s: name of a person. */
		echo '<div class="openplug-task-note"><strong>' . esc_html( '' === $task['by'] ? __( 'Note about this page', 'openplug-translations' ) : sprintf( __( 'Note from %s', 'openplug-translations' ), $task['by'] ) ) . '</strong><p>' . nl2br( esc_html( $task['note'] ) ) . '</p></div>';
	}
	foreach ( $page['unread'] as $unread ) {
		echo '<div class="notice notice-warning inline openplug-unread"><p>';
		if ( '' === $unread['text'] ) {
			esc_html_e( 'This page has signs that are not valid, so we can’t read its texts. Open the original, save it again, then come back.', 'openplug-translations' );
		} else {
			/* translators: 1: name of a block, 2: text. */
			echo esc_html( sprintf( __( 'The block %1$s has a text we can’t translate: “%2$s”. It stays as in the original.', 'openplug-translations' ), $unread['block'], wp_html_excerpt( $unread['text'], 80, '…' ) ) );
		}
		echo '</p>';
		if ( $teach && '' !== $unread['text'] ) {
			echo '<div class="openplug-teach" data-openplug-after-saving>';
			foreach ( array(
				1 => __( 'It is a text: translate it', 'openplug-translations' ),
				0 => __( 'Leave it as it is', 'openplug-translations' ),
			) as $is_text => $button ) {
				button_form(
					'teach',
					$button,
					array(
						'block'   => $unread['block'],
						'path'    => $unread['name'],
						'is_text' => $is_text,
						'id'      => $original->ID,
						'to'      => $code,
					),
					'',
					'button button-small'
				);
			}
			echo '</div>';
		}
		echo '</div>';
	}
	if ( $online ) {
		echo '<div class="openplug-not-online"' . ( $page['waiting'] ? '' : ' hidden' ) . '><span>' . esc_html__( 'Visitors still read this page as it was before the last corrections.', 'openplug-translations' ) . '</span> ';
		button_form(
			'give_up',
			__( 'Go back to what is online', 'openplug-translations' ),
			array(
				'id' => $original->ID,
				'to' => $code,
			),
			__( 'Give up the corrections that are not online yet? The translation goes back to what visitors read. What you give up stays among the earlier versions of each sentence.', 'openplug-translations' ),
			'button-link'
		);
		echo '</div>';
	}
	// It has a name: its buttons are at the top of the page.
	echo '<form method="post" id="openplug-work" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-lang="' . esc_attr( hreflang( $main['code'] ) ) . '" data-dir="' . ( $main['rtl'] ? 'rtl' : 'ltr' ) . '"><input type="hidden" name="action" value="openplug_translations_save">';
	wp_nonce_field( 'openplug_translations_save' );
	echo '<input type="hidden" name="id" value="' . esc_attr( $original->ID ) . '"><input type="hidden" name="to" value="' . esc_attr( $code ) . '"><input type="hidden" class="openplug-data" data-online="' . ( $online ? 1 : 0 ) . '">';
	// Without JavaScript every field is sent: this says which ones were changed. "last", at the end, says that all of them have arrived.
	echo '<noscript><input type="hidden" name="before" value="' . esc_attr( (string) wp_json_encode( array_column( $page['sentences'], 'translation', 'key' ) ) ) . '"></noscript>';
	if ( ! $page['sentences'] ) {
		settings()->nothing( __( 'This page has no texts', 'openplug-translations' ), __( 'Write something in the original, then come back.', 'openplug-translations' ), (string) get_edit_post_link( $original->ID, 'raw' ), __( 'Open the original', 'openplug-translations' ) );
	} else {
		echo '<p class="openplug-count-line"><progress max="' . (int) count( $page['sentences'] ) . '" value="0" aria-hidden="true" class="hide-if-no-js"></progress><span class="openplug-done-count"></span><button type="button" class="button button-small openplug-next-to-do hide-if-no-js">' . esc_html__( 'Next to do', 'openplug-translations' ) . '</button>' . ( has_service() ? '<button type="button" class="button button-small openplug-fill hide-if-no-js" hidden></button>' : '' ) . '<span class="openplug-hint hide-if-no-js">' . esc_html( editor_words()['hint'] ) . '</span><span class="hide-if-js">' . esc_html__( 'Numbers such as <1> hold links, bold and small pictures: keep them around the right words.', 'openplug-translations' ) . '</span></p>';
		render_editor_bar();
	}
	$unread = count( wp_list_filter( $page['sentences'], array( 'auto' => true ) ) );
	if ( $unread ) {
		/* translators: %s: number of sentences. */
		echo '<p class="openplug-about openplug-to-read">' . esc_html( sprintf( _n( '%s sentence was translated automatically. Read it, correct what is not right, then publish.', '%s sentences were translated automatically. Read them, correct what is not right, then publish.', $unread, 'openplug-translations' ), number_format_i18n( $unread ) ) ) . '</p>';
	}
	if ( $groups['changed'] ) {
		echo '<section class="openplug-group is-changed"><h2>' . esc_html( _n( 'This sentence has changed since you translated it', 'These sentences have changed since you translated them', count( $groups['changed'] ), 'openplug-translations' ) ) . '</h2>';
		array_map( static function ( $sentence ) use ( $code ) {
			render_sentence( $sentence, $code );
		}, $groups['changed'] );
		echo '</section>';
	}
	if ( $groups['page'] ) {
		echo '<section class="openplug-group">' . ( $groups['changed'] ? '<h2>' . esc_html__( 'The rest of the page', 'openplug-translations' ) . '</h2>' : '<h2 class="screen-reader-text">' . esc_html__( 'The page', 'openplug-translations' ) . '</h2>' );
		foreach ( $groups['page'] as $sentence ) {
			render_sentence( $sentence, $code );
		}
		echo '</section>';
	}
	if ( $groups['quiet'] ) {
		$new = count( wp_list_filter( $groups['quiet'], array( 'state' => 'new' ) ) );
		echo '<details class="openplug-group openplug-fold"' . ( $new ? ' open' : '' ) . '><summary><h2>' . esc_html__( 'Not in sight: search engines, descriptions of pictures, screen readers', 'openplug-translations' ) . '</h2></summary>';
		foreach ( $groups['quiet'] as $sentence ) {
			render_sentence( $sentence, $code );
		}
		echo '</details>';
	}
	if ( $page['terms'] ) {
		echo '<section class="openplug-group"><h2>' . esc_html__( 'Categories and tags', 'openplug-translations' ) . '</h2><p class="openplug-about">' . esc_html__( 'Translated once, for every page that has them, and seen at once. Without a translation they don’t appear on this page.', 'openplug-translations' ) . '</p>';
		foreach ( $page['terms'] as $term ) {
			render_line( 'terms[' . $term['id'] . ']', $term['label'], $term['name'], $term['translation'], $code );
		}
		echo '</section>';
	}
	if ( $front ) {
		echo '<section class="openplug-group"><h2>' . esc_html__( 'On every page', 'openplug-translations' ) . '</h2><p class="openplug-about">' . esc_html__( 'Name of the site, tagline and menu. Visitors see them at once, without waiting for the page. Empty: they read the original. Labels that are the title of a page follow the page.', 'openplug-translations' ) . '</p>';
		foreach ( site_texts() as $text ) {
			render_line( 'site[' . $text['place'] . ':' . fingerprint( $text['original'] ) . ']', $text['label'], $text['original'], wp_specialchars_decode( text_in( $text['original'], $text['place'], $code ), ENT_QUOTES ), $code );
		}
		echo '</section>';
	}
	if ( 'wp_block' !== $original->post_type && ! is_piece( $original->post_type ) && $page['sentences'] && $original->ID !== front_page() && uses_folders() ) {
		$parent = $original->post_parent ? version_in( $original->post_parent, $code ) : 0;
		$base   = $parent && 'publish' === get_post_status( $parent ) ? get_permalink( $parent ) : home_of( $code );
		echo '<details class="openplug-group openplug-fold"><summary><h2>' . esc_html__( 'Address of the page', 'openplug-translations' ) . '</h2></summary><p><label for="openplug-slug">' . esc_html( ( 'page' === $original->post_type ? $base : home_of( $code ) . '…/' ) ) . '</label> <input type="text" class="regular-text" id="openplug-slug" name="slug" value="' . esc_attr( rawurldecode( $page['slug'] ) ) . '" aria-describedby="openplug-slug-help"></p><p class="description" id="openplug-slug-help">' . esc_html__( 'Empty: it is made from the title. It can be the same word as in another language.', 'openplug-translations' ) . '</p></details>';
	}
	echo '<noscript><input type="hidden" name="last" value="1"></noscript></form>';
	render_pieces( $original, $code );
	render_task_buttons( $original, $code );
	if ( $page['patterns'] ) {
		echo '<section class="openplug-group"><h2>' . esc_html__( 'Patterns on this page', 'openplug-translations' ) . '</h2><p class="openplug-about">' . esc_html__( 'They appear on more than one page, and are translated once.', 'openplug-translations' ) . '</p><ul class="openplug-patterns">';
		foreach ( $page['patterns'] as $pattern ) {
			echo '<li><a href="' . esc_url( translate_url( $pattern['id'], $code ) ) . '">' . esc_html( $pattern['title'] ) . '</a> ' . state_html( $pattern['state'] ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped by state_html().
		}
		echo '</ul></section>';
	}
	render_connect( $page, $code );
	if ( $page['post'] && ! is_translator() ) {
		settings()->open_panel( __( 'Change the layout of this translation', 'openplug-translations' ), __( 'Only if it has to be different from the original.', 'openplug-translations' ), true );
		echo '<div class="openplug-body"><p>' . esc_html__( 'The page goes on its own: you change it in the editor of WordPress, and later changes of the original don’t arrive here. You can come back.', 'openplug-translations' ) . '</p>';
		button_form(
			'detach',
			__( 'Put it on its own', 'openplug-translations' ),
			array(
				'id' => $original->ID,
				'to' => $code,
			)
		);
		echo '</div>';
		settings()->close_panel( true );
		render_separate( $page['post']->ID );
	}
	echo '</div>';
	$url = preview_url( $original, $code );
	echo '<aside class="openplug-page hide-if-no-js" aria-label="' . esc_attr__( 'The page', 'openplug-translations' ) . '"><p class="openplug-page-top"><span>' . esc_html__( 'Press a sentence to translate it', 'openplug-translations' ) . '</span><a href="' . esc_url( page_on_site( $original, $code ) ) . '" target="_blank">' . esc_html__( 'Translate on the site', 'openplug-translations' ) . '</a></p><iframe src="about:blank" data-src="' . esc_url( $url ) . '" title="' . esc_attr__( 'The translated page, as it will be', 'openplug-translations' ) . '"></iframe></aside></div>';
}

/**
 * Prints a sentence with its translation.
 *
 * @param array  $sentence As in open_translation().
 * @param string $code     Language.
 */
function render_sentence( array $sentence, $code ) {
	$field = 'openplug-' . $sentence['key'];
	$main  = main_language();
	$marks = array();
	foreach ( $sentence['marks'] as $n => $mark ) {
		$marks[ $n ] = array(
			'kind' => mark_kind( $mark ),
			'pair' => $mark['pair'],
			'raw'  => $mark['raw'],
		);
	}
	$limit   = search_limit( $sentence['part'], $code );
	$terms   = words_in( $sentence['original'], $code );
	$fine    = $sentence['forgotten'] && is_fine( $code, $sentence['original'], $sentence['translation'], $sentence['forgotten'] );
	$figures = figures_of( $sentence['original'] );
	$same    = $sentence['figures'] && is_fine( $code, $sentence['original'], $sentence['translation'], $sentence['figures'] );
	$wants   = array();
	foreach ( $terms as $term ) {
		$wants[] = '' === $term['translation'] ? $term['word'] : $term['translation'];
	}
	$from = ' lang="' . esc_attr( hreflang( $main['code'] ) ) . '" dir="' . ( $main['rtl'] ? 'rtl' : 'ltr' ) . '"';
	echo '<div class="openplug-pair' . ( 'done' === $sentence['state'] && $sentence['auto'] ? '' : ' is-' . esc_attr( $sentence['state'] ) ) . ( $sentence['auto'] ? ' is-auto' : '' ) . '" data-number="' . (int) $sentence['number'] . '" data-key="' . esc_attr( $sentence['key'] ) . '"' . ( $marks ? ' data-marks="' . esc_attr( wp_json_encode( $marks ) ) . '"' : '' ) . ( $wants ? ' data-words="' . esc_attr( wp_json_encode( $wants ) ) . '"' : '' ) . ( $fine ? ' data-fine="1"' : '' ) . ( $figures ? ' data-figures="' . esc_attr( wp_json_encode( $figures ) ) . '"' : '' ) . ( $same ? ' data-same="1"' : '' ) . ( $limit ? ' data-limit="' . (int) $limit . '"' : '' ) . '><div class="openplug-from"><label for="' . esc_attr( $field ) . '" id="' . esc_attr( $field ) . '-label"><small>' . esc_html( $sentence['label'] ) . '</small>';
	// phpcs:disable WordPress.Security.EscapeOutput -- Escaped by show_sentence() and word_changes(), and above.
	if ( $marks ) {
		echo '<span class="openplug-original-text hide-if-no-js"' . $from . '>' . show_sentence( $sentence['original'], $sentence['marks'] ) . '</span><span class="hide-if-js"' . $from . '>' . esc_html( $sentence['original'] ) . '</span>';
	} else {
		echo '<span class="openplug-original-text"' . $from . '>' . esc_html( $sentence['original'] ) . '</span>';
	}
	echo '</label>';
	if ( 'changed' === $sentence['state'] ) {
		$changes = word_changes( $sentence['was'], $sentence['original'] );
		echo '<p class="openplug-changes"><strong>' . esc_html( '' === $changes ? __( 'It was:', 'openplug-translations' ) : __( 'What is different:', 'openplug-translations' ) ) . '</strong> <span' . $from . '>' . ( '' === $changes ? esc_html( preg_replace( '~</?\d+/?>~', '', $sentence['was'] ) ) : $changes ) . '</span></p>';
	}
	// phpcs:enable
	echo '</div><div class="openplug-to"><textarea rows="' . (int) min( 12, 1 + ceil( mb_strlen( $sentence['original'] ) / 50 ) ) . '" id="' . esc_attr( $field ) . '" name="texts[' . esc_attr( $sentence['key'] ) . ']" lang="' . esc_attr( hreflang( $code ) ) . '" dir="' . ( language( $code )['rtl'] ? 'rtl' : 'ltr' ) . '" enterkeyhint="next" data-original="' . esc_attr( $sentence['original'] ) . '">' . "\n" . esc_textarea( $sentence['translation'] ) . '</textarea><p class="openplug-auto-note">' . esc_html( auto_words( $sentence['by'] ) ) . '</p>';
	if ( $terms ) {
		$forgotten = $fine ? array() : $sentence['forgotten'];
		echo '<p class="openplug-forgotten">' . esc_html( $forgotten ? sprintf( editor_words()['forgotten'], '“' . implode( '”, “', $forgotten ) . '”' ) : '' ) . '</p>';
	}
	if ( $figures ) {
		echo '<p class="openplug-forgotten openplug-figures">' . esc_html( $sentence['figures'] && ! $same ? sprintf( editor_words()['figures'], '“' . implode( '”, “', $sentence['figures'] ) . '”' ) : '' ) . '</p>';
	}
	/* translators: %s: what somebody wrote. */
	echo '<p class="openplug-note" data-note="' . esc_attr( $sentence['note'] ) . '">' . esc_html( '' === $sentence['note'] ? '' : sprintf( __( 'Note: %s', 'openplug-translations' ), $sentence['note'] ) ) . '</p><div class="openplug-aids">';
	if ( $limit ) {
		echo '<p class="openplug-long"></p>';
	}
	if ( $terms ) {
		echo '<p class="openplug-terms"><span>' . esc_html__( 'Glossary:', 'openplug-translations' ) . '</span>';
		foreach ( $terms as $term ) {
			echo ' <span class="openplug-term">';
			if ( '' === $term['translation'] ) {
				/* translators: %s: a word. */
				echo esc_html( sprintf( __( '“%s” is never translated', 'openplug-translations' ), $term['word'] ) );
			} else {
				echo esc_html( $term['word'] ) . ' <span aria-hidden="true">→</span> <strong lang="' . esc_attr( hreflang( $code ) ) . '">' . esc_html( $term['translation'] ) . '</strong>';
			}
			echo ( '' === $term['note'] ? '' : ' <small>' . esc_html( $term['note'] ) . '</small>' ) . '</span>';
		}
		echo '</p>';
	}
	if ( $sentence['hint'] ) {
		$plain = static function ( $text ) {
			return preg_replace( '~</?\d+/?>~', '', $text );
		};
		/* translators: 1: text of the original, 2: its translation. */
		echo '<p class="openplug-was-here">' . esc_html( sprintf( __( 'Another text was here before: “%1$s”. Its translation was: “%2$s”.', 'openplug-translations' ), $plain( $sentence['hint']['o'] ), $plain( $sentence['hint']['t'] ) ) ) . ' <button type="button" class="button button-small openplug-use-hint hide-if-no-js" data-text="' . esc_attr( $sentence['hint']['t'] ) . '">' . esc_html__( 'Use it', 'openplug-translations' ) . '</button></p>';
	}
	echo '</div>';
	if ( 'changed' === $sentence['state'] && '' !== $sentence['proposal'] ) {
		/* translators: %s: a translation. */
		echo '<p class="openplug-was-here">' . esc_html( sprintf( __( 'Proposed for the new text: “%s”.', 'openplug-translations' ), preg_replace( '~</?\d+/?>~', '', $sentence['proposal'] ) ) ) . ' <button type="button" class="button button-small openplug-use-hint hide-if-no-js" data-text="' . esc_attr( $sentence['proposal'] ) . '">' . esc_html__( 'Use it', 'openplug-translations' ) . '</button></p>';
	}
	if ( 'changed' === $sentence['state'] ) {
		echo '<label class="openplug-right"><input type="checkbox" name="checked[]" value="' . esc_attr( $sentence['key'] ) . '"> ' . esc_html__( 'The translation is still right', 'openplug-translations' ) . '</label>';
	}
	echo '</div></div>';
}

/**
 * Prints what helps to find one's way in a long page: search, only what is to do, and the keys.
 */
function render_editor_bar() {
	$keys = array(
		'Enter'         => __( 'Next sentence. One to read is right as it is.', 'openplug-translations' ),
		'Shift + Enter' => __( 'New line', 'openplug-translations' ),
		'Alt + ↓'       => __( 'Next to do', 'openplug-translations' ),
		'Alt + ↑'       => __( 'The one before', 'openplug-translations' ),
		'Alt + Shift + C' => __( 'Copy the original', 'openplug-translations' ),
	) + ( has_service() ? array( 'Alt + Shift + T' => __( 'Translate this sentence', 'openplug-translations' ) ) : array() ) + array(
		'Ctrl + Enter'  => __( 'Publish, or update', 'openplug-translations' ),
	);
	echo '<div class="openplug-find-bar hide-if-no-js"><label class="screen-reader-text" for="openplug-find-sentence">' . esc_html__( 'Find in this page', 'openplug-translations' ) . '</label><input type="search" id="openplug-find-sentence" class="openplug-find" placeholder="' . esc_attr__( 'Find in this page', 'openplug-translations' ) . '"><button type="button" class="openplug-pill openplug-only" aria-pressed="false">' . esc_html__( 'Only what is to do', 'openplug-translations' ) . '</button><details class="openplug-keys"><summary>' . esc_html__( 'Keys', 'openplug-translations' ) . '</summary><dl>';
	foreach ( $keys as $key => $what ) {
		echo '<div><dt><kbd>' . esc_html( $key ) . '</kbd></dt><dd>' . esc_html( $what ) . '</dd></div>';
	}
	echo '</dl></details></div><p class="openplug-none-found" role="status" hidden>' . esc_html__( 'No sentence like this on the page.', 'openplug-translations' ) . '</p>';
}

/**
 * How many characters of a text search engines show, about.
 *
 * @param string $part Where the sentence comes from.
 * @param string $code Language.
 * @return int 0 when it is not a text for them.
 */
function search_limit( $part, $code ) {
	$key = 0 === strpos( $part, 'field:' ) ? substr( $part, 6 ) : '';
	if ( '' === $key || ! is_search_text( $key ) || ! preg_match( '~(title)|desc~i', $key, $match ) ) {
		return 0;
	}
	$most = isset( $match[1] ) ? 60 : 155;
	return in_array( strtok( $code, '-' ), array( 'ja', 'ko', 'zh' ), true ) ? (int) ( $most / 2 ) : $most; // Their letters are twice as wide.
}

/**
 * Prints the files, the pictures and the links that can be others in this language.
 *
 * @param \WP_Post $original Original.
 * @param string   $code     Language.
 */
function render_pieces( $original, $code ) {
	$pieces = swaps_of( $original->ID, $code );
	if ( ! $pieces || is_wp_error( $pieces ) ) {
		return;
	}
	$own = count( array_filter( array_column( $pieces, 'current' ) ) );
	settings()->open_panel( __( 'Another file, picture or link for this language', 'openplug-translations' ), __( 'Such as the price list in this language, or a picture without words. Empty: the one of the original.', 'openplug-translations' ), ! $own, 'openplug-pieces' );
	echo '<div class="openplug-body" data-openplug-after-saving><p>' . esc_html__( 'If the translation is online and nothing on it is waiting, visitors see the change at once.', 'openplug-translations' ) . '</p>';
	settings()->open_form( 'openplug_translations_swaps' );
	echo '<input type="hidden" name="id" value="' . esc_attr( $original->ID ) . '"><input type="hidden" name="to" value="' . esc_attr( $code ) . '">';
	foreach ( $pieces as $number => $piece ) {
		$field = 'openplug-piece-' . $number;
		$now   = $piece['current'];
		$shown = $now ? $now : $piece['original'];
		echo '<div class="openplug-piece"><label for="' . esc_attr( $field ) . '">' . esc_html( $piece['label'] ) . '</label>';
		if ( '' !== $shown['picture'] ) {
			echo '<img src="' . esc_url( $shown['picture'] ) . '" alt="" loading="lazy">';
		}
		echo '<small dir="ltr">' . esc_html( $piece['original']['name'] ) . '</small>';
		if ( $piece['by_itself'] ) {
			echo '<small>' . esc_html__( 'It leads to the translated page by itself.', 'openplug-translations' ) . '</small>';
		}
		// A file is known by its number, a link by its address.
		echo '<span class="openplug-piece-field"><input type="' . ( 'picture' === $piece['kind'] ? 'number" min="1' : 'text' ) . '" dir="ltr" id="' . esc_attr( $field ) . '" name="swaps[' . esc_attr( $piece['key'] ) . ']" value="' . esc_attr( $now ? ( $now['file'] ? $now['file'] : $now['url'] ) : '' ) . '" placeholder="' . ( 'picture' === $piece['kind'] ? esc_attr__( 'Number of the picture in the Media Library', 'openplug-translations' ) : esc_attr__( 'As in the original', 'openplug-translations' ) ) . '"><button type="button" class="button openplug-choose-file hide-if-no-js" data-kind="' . esc_attr( $piece['kind'] ) . '" hidden>' . esc_html__( 'Choose a file', 'openplug-translations' ) . '</button> <small class="openplug-piece-name">' . esc_html( $now ? $now['name'] : '' ) . '</small></span></div>';
	}
	echo '<p><button type="submit" class="button">' . esc_html__( 'Save', 'openplug-translations' ) . '</button></p></form></div>';
	settings()->close_panel( ! $own );
}

/**
 * Prints how to hand the page over: to who reads it, or back to who translated it.
 *
 * @param \WP_Post $original Original.
 * @param string   $code     Language.
 */
function render_task_buttons( $original, $code ) {
	if ( ! function_exists( __NAMESPACE__ . '\\task_of' ) ) {
		return;
	}
	$task    = task_of( $original->ID, $code );
	$publish = can_publish( $original );
	$review  = $task && 'review' === $task['stage'];
	if ( $review && $publish ) {
		$action = 'send_back';
		$label  = __( 'What is to change', 'openplug-translations' );
		$button = __( 'Send back with a note', 'openplug-translations' );
	} elseif ( ! $review && ( ! $publish || ( $task && $task['mine'] ) ) ) {
		$action = 'finish';
		$label  = __( 'Something to say to who reads it, if you like', 'openplug-translations' );
		$button = __( 'Finished, please check', 'openplug-translations' );
	} else {
		return;
	}
	echo '<section class="openplug-group openplug-hand-over" data-openplug-after-saving>';
	settings()->open_form( 'openplug_translations_' . $action );
	echo '<input type="hidden" name="id" value="' . esc_attr( $original->ID ) . '"><input type="hidden" name="to" value="' . esc_attr( $code ) . '"><label for="openplug-task-words">' . esc_html( $label ) . '</label><textarea id="openplug-task-words" name="note" rows="2" maxlength="1000"' . ( 'send_back' === $action ? ' required' : '' ) . '></textarea><button type="submit" class="button">' . esc_html( $button ) . '</button></form></section>';
}

/**
 * Prints a short text with its translation, such as a category or a label of the menu.
 *
 * @param string $name        Name of the field.
 * @param string $label       What it is.
 * @param string $original    Text.
 * @param string $translation Translation.
 * @param string $code        Language.
 */
function render_line( $name, $label, $original, $translation, $code ) {
	$id   = 'openplug-' . trim( preg_replace( '~[^a-z0-9]+~i', '-', $name . '-' . $code ), '-' );
	$main = main_language();
	echo '<div class="openplug-pair is-line' . ( '' === $translation ? ' is-new' : ' is-done' ) . '"><div class="openplug-from"><label for="' . esc_attr( $id ) . '"><small>' . esc_html( $label ) . '</small><span class="openplug-original-text" lang="' . esc_attr( hreflang( $main['code'] ) ) . '" dir="' . ( $main['rtl'] ? 'rtl' : 'ltr' ) . '">' . esc_html( $original ) . '</span></label></div><div class="openplug-to"><input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $translation ) . '" lang="' . esc_attr( hreflang( $code ) ) . '" dir="' . ( language( $code )['rtl'] ? 'rtl' : 'ltr' ) . '" enterkeyhint="next"></div></div>';
}

/**
 * What was sent by the editor, by the form or by the script.
 *
 * @return array For save_work().
 */
function sent_work() {
	// phpcs:disable WordPress.Security -- The callers checked the nonce, save_work() checks the person and cleans each text.
	$sent = isset( $_POST['sent'] ) && is_string( $_POST['sent'] ) ? json_decode( wp_unslash( $_POST['sent'] ), true ) : null; // One field: PHP drops those after the first thousand.
	$work = array();
	foreach ( array( 'texts', 'terms', 'site', 'notes', 'seen', 'auto', 'checked' ) as $name ) {
		$list          = is_array( $sent ) ? ( isset( $sent[ $name ] ) ? $sent[ $name ] : array() ) : sent_list( $name );
		$work[ $name ] = is_array( $list ) ? array_filter( $list, 'is_string' ) : array();
	}
	if ( is_array( $sent ) ) {
		$work['publish'] = ! empty( $sent['publish'] );
		$work['slug']    = isset( $sent['slug'] ) && is_string( $sent['slug'] ) ? $sent['slug'] : '';
		return $work;
	}
	$work['publish'] = ! empty( $_POST['publish'] );
	$work['slug']    = isset( $_POST['slug'] ) && is_string( $_POST['slug'] ) ? wp_unslash( $_POST['slug'] ) : '';
	// The form sends every field. Only what was changed counts: the rest may be newer on the site.
	$before = isset( $_POST['before'] ) && is_string( $_POST['before'] ) ? json_decode( wp_unslash( $_POST['before'] ), true ) : null;
	foreach ( is_array( $before ) ? $before : array() as $key => $text ) {
		if ( isset( $work['texts'][ $key ] ) && is_string( $text ) ) {
			if ( trim( str_replace( "\r\n", "\n", $work['texts'][ $key ] ) ) === trim( $text ) ) {
				unset( $work['texts'][ $key ] );
			} else {
				$work['seen'][ $key ] = $text;
			}
		}
	}
	return $work;
	// phpcs:enable
}

/**
 * Who else is on the same page right now.
 *
 * @param int    $id    Original.
 * @param string $code  Language.
 * @param bool   $leave Whether the person who asks is going away.
 * @return string[] Names.
 */
function who_else( $id, $code, $leave = false ) {
	$name = 'openplug_translations_here_' . $id . '_' . $code;
	$all  = get_transient( $name );
	$all  = array_filter(
		is_array( $all ) ? $all : array(),
		static function ( $when ) {
			return $when > time() - 100;
		}
	);
	$me   = get_current_user_id();
	unset( $all[ $me ] );
	$names = array();
	foreach ( array_keys( $all ) as $person ) {
		$user    = get_userdata( $person );
		$names[] = $user ? $user->display_name : __( 'Somebody', 'openplug-translations' );
	}
	if ( ! $leave ) {
		$all[ $me ] = time();
	}
	$all ? set_transient( $name, $all, 5 * MINUTE_IN_SECONDS ) : delete_transient( $name );
	return $names;
}

/**
 * What to tell after saving.
 *
 * @param array  $answer  As save_translation() answers.
 * @param int    $id      Original.
 * @param string $code    Language.
 * @param bool   $publish Whether it was published.
 * @param bool   $first   Whether nothing in this language was online before.
 * @return string
 */
function work_message( array $answer, $id, $code, $publish, $first ) {
	$name = language_name( $code );
	if ( ! $publish ) {
		$message = in_array( $answer['state'], array( 'changed', 'waiting', 'ready' ), true ) ? editor_words()['waiting'] : editor_words()['draft'];
	} elseif ( ! language( $code )['show'] ) {
		/* translators: %s: name of a language. */
		$message = sprintf( __( 'Published. Visitors will see it when you show %s, in Settings.', 'openplug-translations' ), $name );
	} elseif ( $first ) {
		$front = front_page();
		/* translators: 1: name of a language, 2: address such as /en/. */
		$message = sprintf( __( '%1$s is now online, at %2$s', 'openplug-translations' ), $name, wp_make_link_relative( home_of( $code ) ) );
		if ( $front && $front !== $id && 'publish' !== get_post_status( version_in( $front, $code ) ) ) {
			/* translators: 1: address such as /en/, 2: name of a language. */
			$message = sprintf( __( '%2$s is now online. The home page is still to translate: until then %1$s leads to your main home.', 'openplug-translations' ), wp_make_link_relative( home_of( $code ) ), $name );
		}
	} else {
		/* translators: 1: title of a page, 2: name of a language. */
		$message = sprintf( __( 'Published: “%1$s” is online in %2$s.', 'openplug-translations' ), post_name( get_post( $id ) ), $name );
	}
	if ( $answer['lost'] ) {
		/* translators: %s: number of sentences. */
		$message .= ' ' . sprintf( _n( 'In %s sentence a link, a style or a small picture of the original is not there any more.', 'In %s sentences a link, a style or a small picture of the original is not there any more.', count( $answer['lost'] ), 'openplug-translations' ), number_format_i18n( count( $answer['lost'] ) ) );
	}
	if ( $answer['unplaced'] ) {
		$message .= ' ' . __( 'The original changed while you were writing: load the page again. What you wrote is kept.', 'openplug-translations' );
	}
	return $message;
}

/**
 * Whether an error only says why a page is not online: everything typed is saved.
 *
 * @param \WP_Error $error Error.
 * @return bool
 */
function is_kept( $error ) {
	return in_array( $error->get_error_code(), array( 'openplug_missing', 'openplug_pending', 'openplug_held' ), true );
}

/**
 * Goes back to the page being translated, with a message.
 *
 * @param int             $id      Original.
 * @param string          $code    Language.
 * @param mixed|\WP_Error $answer  What happened.
 * @param string          $message What to say when it went well.
 */
function back_to_translation( $id, $code, $answer, $message ) {
	settings()->finish(
		'pages',
		is_wp_error( $answer ) ? $answer->get_error_message() : $message,
		is_wp_error( $answer ) ? ( is_kept( $answer ) ? 'warning' : 'error' ) : 'success',
		array(
			'translate' => $id,
			'to'        => $code,
		)
	);
}

on_form(
	'save',
	static function ( $code, $id ) {
		$sent   = sent_work();
		$first  = isset( other_languages()[ $code ] ) && ! other_languages()[ $code ]['live'];
		$whole  = ! isset( $_POST['before'] ) || isset( $_POST['last'] ); // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		$was    = translation_now( $id, $code );
		$answer = save_work( $id, $code, array( 'publish' => $sent['publish'] && $whole ) + $sent );
		note_sentences( $id, $code, $was, $sent['publish'] && $whole );
		$about  = is_wp_error( $answer ) ? (array) $answer->get_error_data() : $answer;
		if ( ! $whole ) {
			$answer = new \WP_Error( 'openplug_pending', __( 'This page has more texts than your server accepts together: only the first ones were saved, and nothing was published. Turn on JavaScript, which sends them in pieces, or ask your hosting provider to raise max_input_vars.', 'openplug-translations' ) );
		} elseif ( ! empty( $about['other'] ) ) {
			/* translators: %s: number of sentences. */
			$answer = new \WP_Error( 'openplug_pending', sprintf( _n( 'Saved, except %s sentence that somebody else changed while you were writing: theirs is here now, and yours is among its earlier versions.', 'Saved, except %s sentences that somebody else changed while you were writing: theirs are here now, and yours are among their earlier versions.', count( $about['other'] ), 'openplug-translations' ), number_format_i18n( count( $about['other'] ) ) ) );
		}
		back_to_translation( $id, $code, $answer, is_wp_error( $answer ) ? '' : work_message( $answer, $id, $code, $sent['publish'], $first ) );
	},
	''
);

// Logged out while writing: WordPress would answer only "0".
foreach ( array( 'save', 'ask' ) as $openplug_translations_action ) {
	add_action(
		'wp_ajax_nopriv_openplug_translations_' . $openplug_translations_action,
		static function () {
			wp_send_json_error( array( 'nonce' => '' ), 403 );
		}
	);
}

/**
 * Checks who asks from the editor. After logging in again the old key is no good: only a page of this site can read the
 * new one.
 */
function check_editor() {
	if ( ! check_ajax_referer( 'openplug_translations_save', '_wpnonce', false ) || ! current_user_can( capability() ) ) {
		wp_send_json_error( array( 'nonce' => current_user_can( capability() ) ? wp_create_nonce( 'openplug_translations_save' ) : '' ), 403 );
	}
}

add_action(
	'wp_ajax_openplug_translations_save',
	static function () {
		check_editor();
		// phpcs:disable WordPress.Security.NonceVerification -- Checked above.
		$id    = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$code  = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_key( $_POST['to'] ) : '';
		// phpcs:enable
		$sent  = sent_work();
		$first = isset( other_languages()[ $code ] ) && ! other_languages()[ $code ]['live'];
		$was   = translation_now( $id, $code );
		$done  = save_work( $id, $code, $sent );
		note_sentences( $id, $code, $was, $sent['publish'] );
		$known = ! is_wp_error( check_original( $id, $code ) );
		$post  = $known ? get_post( version_in( $id, $code ) ) : null;
		$group = $known ? group_of( $id ) : array( 'links' => array() );
		$about = is_wp_error( $done ) ? (array) $done->get_error_data() : $done;
		$kept  = ! is_wp_error( $done ) || is_kept( $done );
		$other = isset( $about['other'] ) ? $about['other'] : array();
		$data  = array(
			'online'  => $post && in_array( $post->post_status, ONLINE, true ),
			'slug'    => $post ? rawurldecode( $post->post_name ) : '',
			'waiting' => ! empty( $group['links'][ $code ]['waiting'] ),
			'other'   => (object) $other,
			'saved'   => array(),
			'here'    => $known && can_translate( get_post( $group['original'] ), $code ) ? who_else( $group['original'], $code ) : array(),
		);
		if ( $kept ) {
			// The names of the fields whose text is on the site now: the script waits for each of them.
			foreach ( array( 'texts', 'terms', 'site', 'notes' ) as $name ) {
				foreach ( array_keys( 'texts' === $name ? array_diff_key( $sent['texts'], $other ) : $sent[ $name ] ) as $key ) {
					$data['saved'][] = $name . '[' . $key . ']';
				}
			}
			foreach ( $sent['checked'] as $key ) {
				$data['saved'][] = 'checked[' . $key . ']';
			}
			$data['saved'][] = 'slug';
		}
		if ( $sent['terms'] || $sent['site'] ) {
			$language = language( $code );
			/* translators: %s: name of a language. */
			$data['everywhere'] = $language && $language['live'] && $language['show'] ? __( 'Saved. Visitors see this one now, on every page.', 'openplug-translations' ) : sprintf( __( 'Saved, for every page. Visitors see it when %s is online.', 'openplug-translations' ), language_name( $code ) );
		}
		if ( $sent['publish'] && $kept && ( ! is_wp_error( $done ) || 'openplug_missing' !== $done->get_error_code() ) ) {
			$pattern      = pattern_of( $id, $code );
			$next         = $pattern ? $pattern : next_to_translate( $id, $code );
			$data['view'] = $post && ! is_wp_error( $done ) && is_post_type_viewable( $post->post_type ) ? get_permalink( $post ) : '';
			$data['next'] = $next ? array(
				'title' => $next['title'],
				'url'   => translate_url( $next['id'], $next['code'] ),
			) : null;
		}
		if ( is_wp_error( $done ) ) {
			wp_send_json_error(
				$data + array(
					'code'    => $done->get_error_code(),
					'message' => $done->get_error_message(),
					'kept'    => $kept,
				)
			);
		}
		$data['state']   = $done['state'];
		$data['message'] = work_message( $done, $id, $code, $sent['publish'], $first );
		$data['stale']   = $done['unplaced'] > 0;
		if ( ! empty( $pattern ) ) {
			/* translators: %s: name of a pattern. */
			$data['message'] .= ' ' . sprintf( __( 'The pattern “%s” on this page is still to translate.', 'openplug-translations' ), $pattern['title'] );
		}
		wp_send_json_success( $data );
	}
);

// What the editor asks while one writes: who is here, earlier versions, sentences like this one.
add_action(
	'wp_ajax_openplug_translations_ask',
	static function () {
		check_editor();
		// phpcs:disable WordPress.Security -- The nonce is checked above. The text is only looked for.
		$code     = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_key( $_POST['to'] ) : '';
		$original = check_original( isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( $_POST['id'] ) : 0, $code );
		$what     = isset( $_POST['what'] ) && is_string( $_POST['what'] ) ? $_POST['what'] : '';
		$key      = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_key( $_POST['key'] ) : '';
		$text     = isset( $_POST['text'] ) && is_string( $_POST['text'] ) ? wp_check_invalid_utf8( wp_unslash( $_POST['text'] ) ) : '';
		// phpcs:enable
		if ( is_wp_error( $original ) || ! can_translate( $original, $code ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to translate this page.', 'openplug-translations' ) ), 400 );
		}
		if ( 'versions' === $what ) {
			$answer = earlier_versions( $original->ID, $code, $key );
			foreach ( $answer['versions'] as $number => $version ) {
				/* translators: %s: how long ago, such as 2 hours. */
				$when = sprintf( __( '%s ago', 'openplug-translations' ), human_time_diff( $version['when'] ) );
				$answer['versions'][ $number ]['about'] = '' === $version['who'] ? $when : $version['who'] . ', ' . $when;
			}
			wp_send_json_success( $answer );
		}
		if ( 'similar' === $what ) {
			wp_send_json_success( array( 'similar' => similar_sentences( $text, $code ) ) );
		}
		wp_send_json_success( array( 'here' => who_else( $original->ID, $code, 'gone' === $what ) ) );
	}
);

/**
 * Earlier versions of a sentence, and what visitors read while a newer one waits.
 *
 * @param int    $id   Original.
 * @param string $code Language.
 * @param string $key  Key of the sentence.
 * @return array versions, as versions_of_sentence(), and online: a text, empty when visitors read the original, or null when it is the same as here.
 */
function earlier_versions( $id, $code, $key ) {
	$link   = read_link( $id, $code );
	$online = null;
	foreach ( $link ? sentence_keys( $link['sentences'] ) : array() as $number => $own ) {
		if ( $own === $key && array_key_exists( 'p', $link['sentences'][ $number ] ) ) {
			$online = to_field( $link['sentences'][ $number ]['p'] );
		}
	}
	return array(
		'versions' => versions_of_sentence( $id, $code, (string) strtok( $key, '-' ) ),
		'online'   => $online,
	);
}

on_form(
	'give_up',
	static function ( $code, $id ) {
		back_to_translation( $id, $code, give_up_waiting( $id, $code ), __( 'The translation is again what visitors read. What you gave up is among the earlier versions of each sentence.', 'openplug-translations' ) );
	},
	''
);
on_form(
	'own',
	static function ( $code, $id ) {
		$copy = start_on_its_own( $id, $code );
		if ( is_wp_error( $copy ) ) {
			back_to_translation( $id, $code, $copy, '' );
		}
		wp_safe_redirect( get_edit_post_link( $copy, 'raw' ) );
		exit;
	},
	''
);
on_form(
	'connect',
	static function ( $code, $id ) {
		$object = isset( $_POST['object'] ) && is_scalar( $_POST['object'] ) ? absint( $_POST['object'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		$done   = connect_page( $id, $object, $code );
		is_wp_error( $done ) || way_back( 'separate-pages', array( 'translation' => $object ), array(), array( 'page-' . $object => get_the_title( $object ) ) );
		back_to_translation( $id, $code, $done, __( 'Done: the two pages are the same page in two languages.', 'openplug-translations' ) );
	},
	''
);
foreach ( array(
	'detach' => 'detach_translation',
	'attach' => 'attach_translation',
	'seen'   => 'mark_as_seen',
) as $openplug_translations_action => $openplug_translations_do ) {
	on_form(
		$openplug_translations_action,
		static function ( $code, $id ) use ( $openplug_translations_action, $openplug_translations_do ) {
			$original = check_original( $id, $code );
			$object   = is_wp_error( $original ) ? 0 : version_in( $original->ID, $code );
			$words    = array(
				'detach' => __( 'The page is on its own. Open it in the editor of WordPress to change it.', 'openplug-translations' ),
				'attach' => __( 'The page follows the original again.', 'openplug-translations' ),
				'seen'   => __( 'Noted: this page is up to date.', 'openplug-translations' ),
			);
			$done     = $object && ! is_translator() && can_translate( $original, $code ) ? call_user_func( __NAMESPACE__ . '\\' . $openplug_translations_do, $object ) : new \WP_Error( 'openplug_forbidden', __( 'This page can’t be changed. Nothing was saved.', 'openplug-translations' ) );
			back_to_translation( $id, $code, false === $done ? save_failed() : $done, $words[ $openplug_translations_action ] );
		},
		''
	);
}
unset( $openplug_translations_action, $openplug_translations_do );

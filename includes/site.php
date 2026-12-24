<?php
/**
 * The tab "Texts of the site": what is not a page. One part at a time, 50 lines at a time, one language at a time.
 *
 * What the lines are is in lines.php.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Texts to translate, in groups by where they appear, in the shape that who gives us texts uses too.
 *
 * @param string $code Language.
 * @return array[] Each with title, text and lines: name of the field, label, original, translation.
 */
function text_groups( $code ) {
	$groups = array();
	foreach ( array( 'site', 'terms', 'strings' ) as $part ) {
		$about = text_parts()[ $part ];
		foreach ( text_lines( $part, $code, array( 'limit' => 1000 ) )['lines'] as $line ) {
			$name    = $part . '-' . $line['group'];
			$groups += array(
				$name => array(
					'title' => $line['where'],
					'text'  => $about[1],
					'lines' => array(),
				),
			);
			foreach ( $line['fields'] as $field ) {
				$groups[ $name ]['lines'][] = array( preg_replace( '~^(\w+):(.*)$~s', '$1[$2]', $field['key'] ), $field['label'], $field['original'], $field['value'] );
			}
		}
	}
	return $groups;
}

/**
 * What the address of the page asks to see.
 *
 * @param array $from What was sent, not cleaned.
 * @return array to, part, show, find, group, paged, less.
 */
function texts_asked( array $from ) {
	$text  = static function ( $name ) use ( $from ) {
		return isset( $from[ $name ] ) && is_scalar( $from[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $from[ $name ] ) ) : '';
	};
	$codes = array_map( 'strval', array_keys( other_languages() ) );
	$part  = $text( 'part' );
	$show  = $text( 'show' );
	$to    = in_array( $text( 'to' ), $codes, true ) ? $text( 'to' ) : (string) reset( $codes );
	if ( '' === $part && '' !== $text( 'find' ) && $codes ) {
		$part = part_with( $text( 'find' ), $to );
	}
	return array(
		'to'    => $to,
		'part'  => isset( text_parts()[ $part ] ) ? $part : 'site',
		'show'  => states_shown( $show ) || ( 'noalt' === $show && 'media' === $part ) ? $show : 'all',
		'find'  => $text( 'find' ),
		'group' => $text( 'group' ),
		'paged' => max( 1, (int) $text( 'paged' ) ),
		'less'  => max( 0, (int) $text( 'less' ) ), // Lines saved in the meantime, that this filter does not show any more.
	);
}

/**
 * The part where some words are, for who arrives from the editor and does not know it.
 *
 * @param string $words Words to find.
 * @param string $code  Language.
 * @return string Empty when they are in none.
 */
function part_with( $words, $code ) {
	static $kept = array();
	if ( ! isset( $kept[ $code . $words ] ) ) {
		$kept[ $code . $words ] = '';
		foreach ( array_keys( text_parts() ) as $part ) {
			$here = text_lines(
				$part,
				$code,
				array(
					'show'   => 'all',
					'search' => $words,
					'group'  => '',
					'limit'  => 1,
				)
			);
			if ( $here['found'] ) {
				$kept[ $code . $words ] = $part;
				break;
			}
		}
	}
	return $kept[ $code . $words ];
}

/**
 * Address of the tab.
 *
 * @param array $asked As texts_asked().
 * @param array $more  What changes.
 * @return string
 */
function texts_url( array $asked, array $more = array() ) {
	$args = $more + $asked;
	foreach ( array(
		'part'  => 'site',
		'show'  => 'all',
		'find'  => '',
		'group' => '',
		'paged' => 1,
		'less'  => 0,
	) as $name => $usual ) {
		if ( $usual === $args[ $name ] ) {
			unset( $args[ $name ] );
		}
	}
	return settings()->url( 'texts', array_map( 'rawurlencode', array_map( 'strval', $args ) ) );
}

/**
 * Scripts and styles of the tab.
 */
function load_texts() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to load.
	if ( ! isset( $_GET['tab'] ) || 'texts' !== $_GET['tab'] || ! is_active() ) {
		return;
	}
	$asked = texts_asked( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The same.
	'media' === $asked['part'] && wp_enqueue_media();
	wp_enqueue_style( 'openplug-translations-texts', plugins_url( 'assets/texts.css', __DIR__ ), array( 'openplug-translations-admin' ), VERSION );
	wp_enqueue_script( 'openplug-translations-texts', plugins_url( 'assets/texts.js', __DIR__ ), array( 'openplug-translations-admin' ), VERSION, true );
	wp_localize_script(
		'openplug-translations-texts',
		'openplugTexts',
		array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'openplug_translations_lines' ),
			'code'  => $asked['to'],
			'user'  => get_current_user_id(),
			'state' => array(
				'ready'   => state_html( 'ready' ),
				'review'  => state_html( 'review' ),
				'missing' => state_html( 'missing' ),
			),
			'say'   => array(
				/* translators: %s: number. */
				'one'     => __( '%s change to save.', 'openplug-translations' ),
				/* translators: %s: number. */
				'many'    => __( '%s changes to save.', 'openplug-translations' ),
				/* translators: %s: number. */
				'others'  => __( '%s are on other pages: Save saves them too.', 'openplug-translations' ),
				'saving'  => __( 'Saving…', 'openplug-translations' ),
				'saved'   => __( 'Saved.', 'openplug-translations' ),
				/* translators: %s: number. */
				'wrong'   => __( 'Not saved: %s. See why, and correct them.', 'openplug-translations' ),
				'back'    => __( 'As before.', 'openplug-translations' ),
				'fail'    => __( 'The site does not answer. Nothing was saved, and what you wrote is still here: try again.', 'openplug-translations' ),
				'none'    => __( 'On this page there is nothing empty to translate.', 'openplug-translations' ),
				'filled'  => __( 'Done. Read them, correct what is not right, then press Save. Those you don’t touch stay marked “To read”.', 'openplug-translations' ),
				'choose'  => __( 'Choose the file for this language', 'openplug-translations' ),
				'use'     => __( 'Use this file', 'openplug-translations' ),
				'discard' => __( 'Discard every change that is not saved, also on the other pages?', 'openplug-translations' ),
				'yes'     => __( 'Discard', 'openplug-translations' ),
			),
		)
	);
}

/**
 * Prints the tab.
 */
function render_texts() {
	if ( ! is_active() ) {
		settings()->nothing( __( 'Add a language first', 'openplug-translations' ), __( 'Then the name of the site, its tagline, the labels of the menus and your categories will be here to translate.', 'openplug-translations' ), rival() ? '' : first_step_url(), __( 'Add a language', 'openplug-translations' ) );
		return;
	}
	$asked = texts_asked( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$code  = $asked['to'];
	$parts = text_parts();
	$start = max( 0, ( $asked['paged'] - 1 ) * LINES - $asked['less'] );
	$list  = text_lines(
		$asked['part'],
		$code,
		array(
			'show'   => $asked['show'],
			'search' => $asked['find'],
			'group'  => $asked['group'],
			'offset' => $start,
		)
	);
	render_texts_top( $asked );
	echo '<h2 class="openplug-part-title">' . esc_html( $parts[ $asked['part'] ][0] ) . '</h2><p class="openplug-part-text">' . esc_html( $parts[ $asked['part'] ][1] ) . '</p>';
	if ( 'strings' === $asked['part'] ) {
		render_reading( $code );
	}
	$all = '' === $asked['find'] . $asked['group'] && 'all' === $asked['show'];
	if ( $list['total'] || ! $all ) {
		render_texts_filters( $asked, $list );
	}
	if ( ! $list['lines'] ) {
		if ( $all && $list['total'] ) {
			$text = __( 'There is nothing on this page of the list. Go back to the first one.', 'openplug-translations' );
		} elseif ( $all ) {
			$text = 'strings' === $asked['part'] ? __( 'Search the words of the theme and of plugins above, or press the words on the site.', 'openplug-translations' ) : __( 'When there is something to translate it will be here.', 'openplug-translations' );
		} else {
			$text = 'todo' === $asked['show'] && '' === $asked['find'] ? __( 'There is nothing to do here.', 'openplug-translations' ) : __( 'Try other words, or show all the texts.', 'openplug-translations' );
		}
		settings()->nothing( __( 'No texts to show', 'openplug-translations' ), $text, $all && ! $list['total'] ? '' : texts_url( array( 'part' => $asked['part'], 'to' => $code ) + texts_asked( array() ) ), __( 'Show all', 'openplug-translations' ) );
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="openplug-texts" data-show="' . esc_attr( $asked['show'] ) . '"><input type="hidden" name="action" value="openplug_translations_texts">';
	wp_nonce_field( 'openplug_translations_texts' );
	foreach ( $asked as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}
	echo '<input type="hidden" name="found" value="' . (int) $list['found'] . '">';
	$where = null;
	foreach ( $list['lines'] as $line ) {
		if ( $where !== $line['where'] ) {
			if ( null !== $where ) {
				echo '</div>';
				settings()->close_panel();
			}
			$where = $line['where'];
			settings()->open_panel( $where );
			echo '<div class="openplug-body openplug-lines">';
		}
		render_text_line( $line, $code );
	}
	if ( null !== $where ) {
		echo '</div>';
		settings()->close_panel();
	}
	$links = paginate_links(
		array(
			'base'    => add_query_arg( 'paged', '%#%', texts_url( $asked, array( 'paged' => 1 ) ) ),
			'format'  => '',
			'current' => $asked['paged'],
			'total'   => (int) ceil( ( $list['found'] + $asked['less'] ) / LINES ),
		)
	);
	echo $links ? '<div class="tablenav openplug-more"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>' : '';
	if ( $list['lines'] && has_service() ) {
		echo '<p class="hide-if-no-js"><button type="button" class="button openplug-fill">' . esc_html__( 'Translate the empty ones on this page automatically', 'openplug-translations' ) . '</button> <span class="openplug-fill-said" role="status"></span></p>';
	}
	if ( 'strings' === $asked['part'] ) {
		render_own_text( $code, $list['lines'] ? '' : $asked['find'] );
	}
	if ( $list['lines'] || 'strings' === $asked['part'] ) {
		$next = $start + LINES < $list['found'];
		echo '<div class="openplug-save"><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'openplug-translations' ) . '</button>' . ( $next ? '<button type="submit" name="go" value="next" class="button hide-if-js">' . esc_html__( 'Save, and go to the next page', 'openplug-translations' ) . '</button>' : '' ) . '<button type="button" class="button hide-if-no-js openplug-discard">' . esc_html__( 'Discard', 'openplug-translations' ) . '</button><span class="openplug-unsaved" role="status"></span></div>';
	}
	echo '</form>';
}

/**
 * Prints the languages, and the parts with what is to do in each.
 *
 * @param array $asked As texts_asked().
 */
function render_texts_top( array $asked ) {
	$code = $asked['to'];
	$done = texts_done( $code );
	echo '<div class="openplug-filters openplug-texts-top"><nav aria-label="' . esc_attr__( 'Language', 'openplug-translations' ) . '"><ul class="openplug-pills">';
	foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $one ) {
		echo '<li><a href="' . esc_url( texts_url( $asked, array( 'to' => $one, 'paged' => 1, 'less' => 0 ) ) ) . '"' . ( $one === $code ? ' aria-current="true"' : '' ) . '>' . esc_html( language_name( $one ) ) . '</a></li>';
	}
	echo '</ul></nav><p><a class="button" href="' . esc_url( picking_url( $code ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Translate on the site', 'openplug-translations' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'openplug-translations' ) . '</span></a></p></div>';
	echo '<nav class="openplug-parts" aria-label="' . esc_attr__( 'Parts', 'openplug-translations' ) . '"><ul>';
	foreach ( text_parts() as $part => $about ) {
		$now = isset( $done[ $part ] ) ? $done[ $part ] : part_done( $part, array() );
		if ( $now['todo'] ) {
			/* translators: %s: number of texts. */
			$said = sprintf( _n( '%s to do', '%s to do', $now['todo'], 'openplug-translations' ), number_format_i18n( $now['todo'] ) );
		} elseif ( 'strings' === $part ) {
			/* translators: %s: number of texts. */
			$said = sprintf( _n( '%s translated', '%s translated', $now['ready'], 'openplug-translations' ), number_format_i18n( $now['ready'] ) );
		} else {
			$said = $now['total'] ? __( 'Ready', 'openplug-translations' ) : __( 'Nothing here', 'openplug-translations' );
		}
		/* translators: 1: texts translated, 2: all texts. */
		$full = sprintf( __( '%1$s of %2$s translated', 'openplug-translations' ), number_format_i18n( $now['ready'] ), number_format_i18n( $now['total'] ) );
		echo '<li><a href="' . esc_url( texts_url( array( 'to' => $code, 'part' => $part ) + texts_asked( array() ) ) ) . '"' . ( $part === $asked['part'] ? ' aria-current="page"' : '' ) . ' title="' . esc_attr( $full ) . '"><strong>' . esc_html( $about[0] ) . '</strong><span>' . esc_html( $said ) . '</span>';
		if ( $now['total'] && 'strings' !== $part ) {
			echo '<progress value="' . (int) $now['ready'] . '" max="' . (int) $now['total'] . '" aria-label="' . esc_attr( $full ) . '"></progress>';
		}
		echo '</a></li>';
	}
	echo '</ul></nav>';
}

/**
 * Prints the filters.
 *
 * @param array $asked As texts_asked().
 * @param array $list  As text_lines().
 */
function render_texts_filters( array $asked, array $list ) {
	$counts = $list['counts'] + array_fill_keys( array( 'missing', 'changed', 'unread', 'ready', 'filed' ), 0 );
	$shown  = array(
		'all'     => array( __( 'All', 'openplug-translations' ), $list['total'] ),
		'todo'    => array( __( 'To do', 'openplug-translations' ), $counts['missing'] + $counts['changed'] + $counts['unread'] ),
		'missing' => array( __( 'Missing', 'openplug-translations' ), $counts['missing'] ),
		'unread'  => array( __( 'To read', 'openplug-translations' ), $counts['unread'] ),
		'changed' => array( __( 'Original changed', 'openplug-translations' ), $counts['changed'] ),
		'ready'   => array( __( 'Ready', 'openplug-translations' ), $counts['ready'] + $counts['filed'] ),
	);
	if ( 'media' === $asked['part'] ) {
		$shown['noalt'] = array( __( 'Used on pages, without alternative text', 'openplug-translations' ), isset( $counts['noalt'] ) ? $counts['noalt'] : null );
	}
	echo '<div class="openplug-filters"><ul class="openplug-pills">';
	foreach ( $shown as $show => $about ) {
		if ( 0 === $about[1] && $show !== $asked['show'] && 'all' !== $show ) {
			continue;
		}
		echo '<li><a href="' . esc_url( texts_url( $asked, array( 'show' => $show, 'paged' => 1, 'less' => 0 ) ) ) . '"' . ( $show === $asked['show'] ? ' aria-current="true"' : '' ) . '>' . esc_html( $about[0] ) . ( null === $about[1] ? '' : ' <span>' . esc_html( number_format_i18n( $about[1] ) ) . '</span>' ) . '</a></li>';
	}
	echo '</ul><form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="openplug-search" role="search"><input type="hidden" name="page" value="openplug-translations"><input type="hidden" name="tab" value="texts">';
	foreach ( array( 'to', 'part', 'show' ) as $name ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $asked[ $name ] ) . '">';
	}
	if ( count( $list['groups'] ) > 1 || '' !== $asked['group'] ) {
		echo '<label class="screen-reader-text" for="openplug-group">' . esc_html__( 'Where', 'openplug-translations' ) . '</label><select id="openplug-group" name="group"><option value="">' . esc_html__( 'Everywhere', 'openplug-translations' ) . '</option>';
		foreach ( $list['groups'] as $name => $title ) {
			echo '<option value="' . esc_attr( $name ) . '"' . selected( $asked['group'], (string) $name, false ) . '>' . esc_html( $title ) . '</option>';
		}
		echo '</select>';
	}
	echo '<label class="screen-reader-text" for="openplug-find-text">' . esc_html__( 'Find in originals and translations', 'openplug-translations' ) . '</label><input type="search" id="openplug-find-text" name="find" value="' . esc_attr( $asked['find'] ) . '" placeholder="' . esc_attr__( 'Original or translation', 'openplug-translations' ) . '"><button type="submit" class="button hide-if-js">' . esc_html__( 'Find', 'openplug-translations' ) . '</button></form></div>';
}

/**
 * Prints a line: what it is, its state, and a field for each of its texts.
 *
 * @param array  $line One of text_lines().
 * @param string $code Language.
 */
function render_text_line( array $line, $code ) {
	$state = 'unread' === $line['state'] ? 'review' : $line['state'];
	$one   = 1 === count( $line['fields'] );
	echo '<div class="openplug-text' . ( isset( $line['media'] ) ? ' has-picture' : '' ) . '" data-key="' . esc_attr( $line['key'] ) . '"><div class="openplug-text-head">';
	if ( isset( $line['media'] ) ) {
		echo wp_get_attachment_image( $line['media'], array( 60, 60 ), true, array( 'alt' => '' ) );
	}
	echo '<strong>' . esc_html( $line['label'] ) . '</strong>';
	if ( ! empty( $line['hint'] ) ) {
		echo '<span class="openplug-about">' . esc_html( $line['hint'] ) . '</span>';
	}
	if ( ! empty( $line['file'] ) ) {
		echo '<code class="openplug-file">' . esc_html( preg_replace( '~^(?:theme|plugin)/~', '', $line['file'] ) ) . '</code>';
	}
	echo '<span class="openplug-text-state">';
	if ( ! empty( $line['said'] ) || in_array( $state, array( 'none', 'filed' ), true ) ) {
		echo '<span class="openplug-state">' . esc_html( empty( $line['said'] ) ? __( 'No text', 'openplug-translations' ) : $line['said'] ) . '</span>';
	} else {
		echo state_html( $state ); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
	}
	echo '</span>';
	if ( '' !== $line['link'] ) {
		/* translators: %s: name of a text. */
		echo '<a class="openplug-text-link" href="' . esc_url( $line['link'] ) . '" aria-label="' . esc_attr( sprintf( __( 'Change the original: %s', 'openplug-translations' ), $line['label'] ) ) . '">' . esc_html__( 'Original', 'openplug-translations' ) . '</a>';
	}
	echo '</div>';
	foreach ( $line['fields'] as $field ) {
		render_text_field( $field, $code, $one && $field['label'] === $line['label'] );
	}
	if ( isset( $line['media'] ) ) {
		render_other_file( $line, $code );
	}
	if ( in_array( $state, array( 'review', 'changed' ), true ) ) {
		echo '<label class="openplug-right"><input type="checkbox" name="right[]" value="' . esc_attr( $line['key'] ) . '"> ' . esc_html( 'changed' === $state ? __( 'The translation is still right', 'openplug-translations' ) : __( 'I have read it: it is right', 'openplug-translations' ) ) . '</label>';
	}
	echo '</div>';
}

/**
 * Prints a text and the field of its translation.
 *
 * @param array  $field See text_lines().
 * @param string $code  Language.
 * @param bool   $alone Whether its name is already above it.
 */
function render_text_field( array $field, $code, $alone ) {
	$main = main_language();
	$id   = 'openplug-' . substr( md5( $field['key'] ), 0, 12 );
	$from = ' lang="' . esc_attr( hreflang( $main['code'] ) ) . '" dir="' . ( $main['rtl'] ? 'rtl' : 'ltr' ) . '"';
	$to   = ' lang="' . esc_attr( hreflang( $code ) ) . '" dir="' . ( language( $code )['rtl'] ? 'rtl' : 'ltr' ) . '"';
	$name = ' id="' . esc_attr( $id ) . '" name="lines[' . esc_attr( $field['key'] ) . ']" data-key="' . esc_attr( $field['key'] ) . '" data-original="' . esc_attr( $field['original'] ) . '"' . ( empty( $field['quiet'] ) ? '' : ' data-quiet="1"' ) . ' aria-describedby="' . esc_attr( $id ) . '-wrong" placeholder="' . esc_attr( empty( $field['holder'] ) ? '' : $field['holder'] ) . '" enterkeyhint="next"' . $to;
	// phpcs:disable WordPress.Security.EscapeOutput -- Escaped above, and by word_changes().
	echo '<div class="openplug-pair is-line"><div class="openplug-from"><label for="' . esc_attr( $id ) . '"><small' . ( $alone ? ' class="screen-reader-text"' : '' ) . '>' . esc_html( $field['label'] ) . '</small><span class="openplug-original-text"' . $from . '>' . esc_html( $field['original'] ) . '</span></label>';
	if ( ! empty( $field['main'] ) ) {
		/* translators: %s: name of the main language. */
		echo '<input type="text" id="' . esc_attr( $id ) . '-main" name="lines[' . esc_attr( $field['main'] ) . ']" data-key="' . esc_attr( $field['main'] ) . '" data-quiet="1" value=""' . $from . ' aria-label="' . esc_attr( sprintf( __( 'Alternative text in %s', 'openplug-translations' ), $main['name'] ) ) . '" placeholder="' . esc_attr( sprintf( __( 'Alternative text in %s', 'openplug-translations' ), $main['name'] ) ) . '">';
	}
	if ( ! empty( $field['was'] ) ) {
		$changes = word_changes( $field['was'], $field['original'] );
		echo '<p class="openplug-changes"><strong>' . esc_html( '' === $changes ? __( 'It was:', 'openplug-translations' ) : __( 'What is different:', 'openplug-translations' ) ) . '</strong> <span' . $from . '>' . ( '' === $changes ? esc_html( $field['was'] ) : $changes ) . '</span></p>';
	}
	echo '</div><div class="openplug-to">';
	if ( mb_strlen( $field['original'] . $field['value'] ) > 70 || false !== strpos( $field['original'] . $field['value'], "\n" ) ) {
		echo '<textarea rows="' . (int) min( 10, 1 + ceil( mb_strlen( $field['original'] ) / 50 ) ) . '"' . $name . '>' . "\n" . esc_textarea( $field['value'] ) . '</textarea>';
	} else {
		echo '<input type="text" value="' . esc_attr( $field['value'] ) . '"' . $name . '>';
	}
	if ( ! empty( $field['offer'] ) ) {
		/* translators: %s: a translation used in a page. */
		echo '<button type="button" class="button-link openplug-offer hide-if-no-js" data-text="' . esc_attr( $field['offer'] ) . '">' . esc_html( sprintf( __( 'Use “%s”, as on your pages', 'openplug-translations' ), $field['offer'] ) ) . '</button>';
	}
	echo '<p class="openplug-wrong" id="' . esc_attr( $id ) . '-wrong" hidden></p></div></div>';
	// phpcs:enable
}

/**
 * Prints the choice of another file for one language.
 *
 * @param array  $line Line of a picture or of a file.
 * @param string $code Language.
 */
function render_other_file( array $line, $code ) {
	$key  = 'media:' . $line['media'] . ':file';
	$id   = 'openplug-file-' . (int) $line['media'];
	$name = $line['other'] ? wp_basename( (string) get_attached_file( $line['other'] ) ) : '';
	/* translators: %s: name of a language. */
	$label = sprintf( __( 'Another file in %s', 'openplug-translations' ), language_name( $code ) );
	echo '<div class="openplug-other-file" data-type="' . esc_attr( strtok( (string) get_post_mime_type( $line['media'] ), '/' ) ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input type="number" min="0" id="' . esc_attr( $id ) . '" class="small-text hide-if-js" name="lines[' . esc_attr( $key ) . ']" data-key="' . esc_attr( $key ) . '" data-quiet="1" value="' . esc_attr( $line['other'] ? $line['other'] : '' ) . '"><span class="hide-if-js"> ' . esc_html__( 'Number of the file in the Media Library, written in the address of its page.', 'openplug-translations' ) . '</span><span class="openplug-file-name">' . esc_html( $name ) . '</span><button type="button" class="button hide-if-no-js openplug-choose-file" aria-label="' . esc_attr( $label . ': ' . $line['label'] ) . '">' . esc_html__( 'Choose', 'openplug-translations' ) . '</button><button type="button" class="button-link hide-if-no-js openplug-no-file"' . ( $line['other'] ? '' : ' hidden' ) . '>' . esc_html__( 'Use the original', 'openplug-translations' ) . '</button><p class="openplug-wrong" hidden></p></div>';
}

/**
 * Prints two empty fields, for a text that is not in the list.
 *
 * @param string $code Language.
 * @param string $text Words that were looked for and not found.
 */
function render_own_text( $code, $text = '' ) {
	$main = main_language();
	settings()->open_panel( __( 'A text is not in the list?', 'openplug-translations' ), __( 'Press it on the site, or write it here whole, as you read it there. Not with parts that change, such as a name or a number.', 'openplug-translations' ), false, 'openplug-own-text' );
	echo '<div class="openplug-body openplug-own-fields"><p><label for="openplug-own-original">' . esc_html__( 'On the site', 'openplug-translations' ) . '</label><input type="text" id="openplug-own-original" name="own_original" value="' . esc_attr( $text ) . '" lang="' . esc_attr( hreflang( $main['code'] ) ) . '" dir="' . ( $main['rtl'] ? 'rtl' : 'ltr' ) . '"></p><p><label for="openplug-own-translation">' . esc_html( language_name( $code ) ) . '</label><input type="text" id="openplug-own-translation" name="own_translation" lang="' . esc_attr( hreflang( $code ) ) . '" dir="' . ( language( $code )['rtl'] ? 'rtl' : 'ltr' ) . '"></p></div>';
	settings()->close_panel( false );
}

/**
 * Prints the search in the code of the theme and of plugins: what is chosen, or how far it is.
 *
 * @param string $code Language.
 */
function render_reading( $code ) {
	$now     = reading();
	$sources = code_sources();
	if ( $now['queue'] ) {
		$name = $now['queue'][0];
		settings()->open_panel( __( 'Searching the words of the theme and of plugins', 'openplug-translations' ), __( 'It goes on while this page is open. What you translated is not touched.', 'openplug-translations' ), false, 'openplug-reading' );
		echo '<div class="openplug-body openplug-reading"><p role="status" class="openplug-reading-said">' . esc_html( reading_words( $now, isset( $sources[ $name ] ) ? $sources[ $name ]['title'] : '' ) ) . '</p><progress aria-label="' . esc_attr__( 'Search', 'openplug-translations' ) . '" value="' . (int) $now['place'] . '" max="' . (int) max( 1, $now['total'] ) . '"></progress><div class="openplug-reading-buttons"><span class="hide-if-js">';
		button_form( 'read', __( 'Go on', 'openplug-translations' ), array( 'to' => $code, 'go' => 'on' ), '', 'button button-primary' );
		echo '</span>';
		button_form( 'read', __( 'Stop', 'openplug-translations' ), array( 'to' => $code, 'go' => 'stop' ) );
		echo '</div></div>';
		settings()->close_panel();
		return;
	}
	$old = array();
	foreach ( $sources as $name => $source ) {
		if ( isset( $now['done'][ $name ] ) && $now['done'][ $name ]['version'] !== $source['version'] ) {
			$old[] = $name;
		}
	}
	$first = ! $now['done'];
	$text  = $old ? __( 'Something was updated since the last search: search again to find its new words.', 'openplug-translations' ) : __( 'Finds every word they can write, also in e-mails and on pages you never opened. It takes a minute and changes nothing on the site.', 'openplug-translations' );
	settings()->open_panel( __( 'Search the texts of the theme and plugins', 'openplug-translations' ), $text, ! $first && ! $old, 'openplug-reading' );
	echo '<div class="openplug-body">';
	settings()->open_form( 'openplug_translations_read' );
	echo '<input type="hidden" name="to" value="' . esc_attr( $code ) . '"><fieldset class="openplug-sources"><legend class="screen-reader-text">' . esc_html__( 'Where to search', 'openplug-translations' ) . '</legend>';
	foreach ( $sources as $name => $source ) {
		$done = isset( $now['done'][ $name ] ) ? $now['done'][ $name ] : null;
		$said = '';
		if ( in_array( $name, $old, true ) ) {
			$said = __( 'updated since the last search', 'openplug-translations' );
		} elseif ( $done ) {
			/* translators: 1: number of texts, 2: date. */
			$said = sprintf( __( '%1$s texts, searched on %2$s', 'openplug-translations' ), number_format_i18n( $done['texts'] ), wp_date( get_option( 'date_format' ), $done['date'] ) );
		}
		echo '<label><input type="checkbox" name="sources[]" value="' . esc_attr( $name ) . '"' . checked( $old ? in_array( $name, $old, true ) : ( ! $done && 0 === strpos( $name, 'theme/' ) ), true, false ) . '> ' . esc_html( $source['title'] ) . ( '' === $said ? '' : ' <span class="openplug-about">' . esc_html( $said ) . '</span>' ) . '</label>';
	}
	echo '</fieldset><p><button type="submit" class="button">' . esc_html__( 'Search', 'openplug-translations' ) . '</button></p></form></div>';
	settings()->close_panel( ! $first && ! $old );
}

/**
 * How far the search in the code is, in a sentence.
 *
 * @param array  $now   As reading().
 * @param string $title Name of the theme or plugin.
 * @return string
 */
function reading_words( array $now, $title ) {
	if ( 'languages' === $now['stage'] ) {
		/* translators: %s: name of a theme or plugin. */
		return sprintf( __( '%s: looking at which words its language files already translate.', 'openplug-translations' ), $title );
	}
	/* translators: 1: name of a theme or plugin, 2: files read, 3: all files. */
	return sprintf( __( '%1$s: file %2$s of %3$s.', 'openplug-translations' ), $title, number_format_i18n( $now['place'] ), number_format_i18n( $now['total'] ) );
}

on_form(
	'read',
	static function ( $code ) {
		// phpcs:disable WordPress.Security.NonceVerification -- Checked by on_form().
		$go = isset( $_POST['go'] ) && is_string( $_POST['go'] ) ? sanitize_key( $_POST['go'] ) : '';
		// phpcs:enable
		$back = array(
			'to'   => $code,
			'part' => 'strings',
		);
		if ( 'stop' === $go ) {
			start_reading( array() );
			settings()->finish( 'texts', __( 'Stopped. The words found until now are in the list.', 'openplug-translations' ), 'success', $back );
		}
		if ( 'on' !== $go && ! start_reading( sent_list( 'sources' ) ) ) {
			settings()->finish( 'texts', __( 'Choose the theme or a plugin to search in.', 'openplug-translations' ), 'warning', $back );
		}
		$now = read_code( 'on' === $go ? 10 : 2 );
		settings()->finish( 'texts', $now['queue'] ? '' : __( 'Done. The words found are in the list.', 'openplug-translations' ), 'success', $back );
	}
);

on_form(
	'texts',
	static function ( $code ) {
		// phpcs:disable WordPress.Security -- Checked by on_form(). Each text is cleaned by who saves it.
		$asked  = array( 'to' => $code ) + texts_asked( $_POST );
		$own    = array();
		$right  = sent_list( 'right' );
		$saving = save_lines( sent_list( 'lines' ), $code, '', $right );
		way_back_of_lines( $saving, $code );
		foreach ( array( 'own_original', 'own_translation' ) as $name ) {
			$own[] = isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? trim( wp_unslash( $_POST[ $name ] ) ) : '';
		}
		$next = isset( $_POST['go'] ) && 'next' === $_POST['go'];
		// phpcs:enable
		$failed = '' === $own[1] ? null : add_text( $own[0], $own[1], $code );
		$wrong  = array_unique( array_values( $saving->problems ) );
		if ( is_wp_error( $failed ) ) {
			$wrong[] = $failed->get_error_message();
		}
		if ( $next && ! $wrong ) {
			// Lines that this filter does not show any more make the next ones come nearer.
			$left           = text_lines( $asked['part'], $code, array( 'show' => $asked['show'], 'search' => $asked['find'], 'group' => $asked['group'], 'limit' => 0 ) )['found'];
			$asked['less'] += max( 0, absint( isset( $_POST['found'] ) ? $_POST['found'] : 0 ) - $left ); // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
			++$asked['paged'];
		}
		settings()->finish( 'texts', $wrong ? __( 'The rest is saved.', 'openplug-translations' ) . ' ' . implode( ' ', array_slice( $wrong, 0, 5 ) ) : __( 'Saved.', 'openplug-translations' ), $wrong ? 'warning' : 'success', array_map( 'rawurlencode', array_map( 'strval', array_filter( $asked ) ) ) );
	}
);

add_action(
	'wp_ajax_openplug_translations_lines',
	static function () {
		check_ajax_referer( 'openplug_translations_lines' );
		$code = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_key( $_POST['to'] ) : '';
		if ( ! can_translate_texts() || ! isset( other_languages()[ $code ] ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'openplug-translations' ) ), 403 );
		}
		$sent = array();
		foreach ( array( 'lines', 'auto', 'right' ) as $name ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- JSON. Each text is cleaned by who saves it.
			$list          = isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? json_decode( wp_unslash( $_POST[ $name ] ), true ) : array();
			$sent[ $name ] = array_filter( is_array( $list ) ? $list : array(), 'is_string' );
		}
		$auto   = array_intersect_key( $sent['lines'], array_flip( $sent['auto'] ) );
		$saving = save_lines( array_diff_key( $sent['lines'], $auto ), $code, '', $sent['right'] );
		if ( $auto ) {
			$more              = save_lines( $auto, $code, 'service' );
			$saving->before   += $more->before;
			$saving->problems += $more->problems;
		}
		way_back_of_lines( $saving, $code );
		if ( $saving->before ) {
			History::note( __( 'Texts of the site translated', 'openplug-translations' ), null, array( 'url' => settings()->url( 'texts', array( 'to' => $code ) ), 'together' => true ) );
		}
		wp_send_json_success(
			array(
				'before'   => (object) $saving->before,
				'problems' => (object) $saving->problems,
			)
		);
	}
);

add_action(
	'wp_ajax_openplug_translations_read',
	static function () {
		check_ajax_referer( 'openplug_translations_lines' );
		if ( ! can_translate_texts() ) {
			wp_send_json_error( null, 403 );
		}
		$now     = read_code( 4 );
		$sources = code_sources();
		$title   = $now['queue'] && isset( $sources[ $now['queue'][0] ] ) ? $sources[ $now['queue'][0] ]['title'] : '';
		wp_send_json_success(
			array(
				'done'  => ! $now['queue'],
				'said'  => $now['queue'] ? reading_words( $now, $title ) : __( 'Done.', 'openplug-translations' ),
				'place' => $now['place'],
				'total' => max( 1, $now['total'] ),
			)
		);
	}
);

/**
 * The actions about the texts of the site.
 *
 * @param array $language See abilities.php.
 * @return array[]
 */
function text_actions( array $language ) {
	$keys = array(
		'type'  => 'array',
		'items' => array( 'type' => 'string' ),
	);
	return array(
		'read-site-texts' => array(
			'label'       => __( 'Texts that are not in a page', 'openplug-translations' ),
			'description' => 'Gives the texts that are not in a page: name of the site, menus, words in the addresses, texts of other plugins (part: site), categories and tags (terms), words of the theme and of plugins (strings), pictures and files (media, only when asked by name), options. If a word of the theme is not there, use find-site-texts, or give it to save-site-texts by its original.',
			'capability'  => texts_capability(),
			'input'       => array(
				'language' => $language,
				'part'     => array(
					'type'        => 'string',
					'enum'        => array( 'site', 'terms', 'strings', 'media', 'options' ),
					'description' => 'Only this part. Without it: all but the pictures.',
				),
				'show'     => array(
					'type'        => 'string',
					'enum'        => array( 'all', 'todo', 'missing', 'unread', 'changed', 'ready', 'noalt' ),
					'description' => 'all (default). todo: missing, unread and changed. unread: written by a machine, and nobody has read it. changed: the original changed after it was translated. noalt, for media: pictures used on pages without an alternative text in the main language.',
				),
				'search'   => array(
					'type'        => 'string',
					'description' => 'Words of the original or of the translation.',
				),
				'group'    => array(
					'type'        => 'string',
					'description' => 'Only one of the groups of the answer. It needs part.',
				),
				'page'     => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Page of the list. 200 lines each.',
				),
			),
			'required'    => array( 'language' ),
			'returns'     => 'texts: key, where, what, original, translation (empty: visitors read the original, or what the language file of the theme says), state (missing, unread, changed, ready, filed: already translated by a language file, none: nothing to do), was (the original it was translated from, when it changed), note; found (lines), page, pages, groups (name: title, with part).',
			'example'     => array(
				'language' => 'en',
				'show'     => 'todo',
			),
			'run'         => __NAMESPACE__ . '\\act_read_texts',
		),
		'save-site-texts' => array(
			'label'       => __( 'Translate texts that are not in a page', 'openplug-translations' ),
			'told'        => __( 'Texts of the site translated', 'openplug-translations' ),
			'description' => 'Writes the translation of the texts given by read-site-texts, or of a word of the theme that is not in the list, by its original. Visitors see them at once, on the pages of that language; what you write is marked "to read" for a person. Keep signs such as %s, %1$d and <1>: a name, a number or a link takes their place. A text that ends with #0, #1 has one form for each kind of number. An empty translation brings back the original.',
			'kind'        => 'change',
			'capability'  => texts_capability(),
			'input'       => array(
				'language'       => $language,
				'texts'          => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => 500,
					'items'    => array(
						'type'                 => 'object',
						'properties'           => array(
							'key'         => array(
								'type'        => 'string',
								'description' => 'From read-site-texts. For a picture without an alternative text, media:ID:main writes the one of the main language.',
							),
							'original'    => array(
								'type'        => 'string',
								'description' => 'In place of the key: the whole text, exactly as it is read on the site in the main language.',
							),
							'domain'      => array(
								'type'        => 'string',
								'description' => 'With original: text domain of the theme or plugin, if you know that the text goes through the translation functions of WordPress. Then original is as in the code, with %s.',
							),
							'context'     => array( 'type' => 'string' ),
							'translation' => array( 'type' => 'string' ),
						),
						'required'             => array( 'translation' ),
						'additionalProperties' => false,
					),
				),
				'still_right'    => $keys + array( 'description' => 'Keys of texts whose translation is right as it is, though the original changed or nobody had read it.' ),
				'read_by_person' => array(
					'type'        => 'boolean',
					'description' => 'true only when a person has read these translations: they are not marked "to read".',
				),
			),
			'required'    => array( 'language' ),
			'returns'     => 'changed (how many), confirmed, problems, and undo.',
			'example'     => array(
				'language' => 'en',
				'texts'    => array(
					array(
						'original'    => 'Leggi tutto',
						'translation' => 'Read more',
					),
				),
			),
			'run'         => __NAMESPACE__ . '\\act_save_texts',
		),
		'find-site-texts' => array(
			'silent'      => true, // It changes nothing of the site: not in the history.
			'label'       => __( 'Search the texts of the theme and plugins', 'openplug-translations' ),
			'description' => 'Reads the code of the theme and of plugins and puts every text they can write in the list of read-site-texts, part strings. The texts that are only in the dashboard are told apart, in the group "dashboard": visitors never read them, so leave them unless the person asks. Those met on a page of the site are in the group "page": start from them. It works in steps of some seconds: call it again without "sources" until done is true. Without "sources", and when nothing is being read, it only says what can be read. Translations are never touched.',
			'kind'        => 'change',
			'capability'  => texts_capability(),
			'input'       => array(
				'sources' => $keys + array( 'description' => 'Names from the answer, such as theme/my-theme or plugin/shop. An empty list stops.' ),
			),
			'returns'     => 'done, going (what is being read), sources: name, title, read (date, or empty), texts, updated_since (true: read it again to find its new words); undo is null: there is nothing to put back.',
			'example'     => array( 'sources' => array( 'theme/twentytwentyfive' ) ),
			'run'         => __NAMESPACE__ . '\\act_find_texts',
		),
	);
}

/**
 * Action: the texts that are not in a page.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_read_texts( array $input ) {
	$code  = $input['language'];
	$known = known_code( $code );
	if ( is_wp_error( $known ) ) {
		return $known;
	}
	$all   = text_parts();
	$parts = isset( $input['part'] ) ? array( $input['part'] ) : array_values( array_diff( array_keys( $all ), array( 'media' ) ) );
	$args  = array(
		'show'   => isset( $input['show'] ) ? $input['show'] : 'all',
		'search' => isset( $input['search'] ) ? trim( $input['search'] ) : '',
		'group'  => isset( $input['part'], $input['group'] ) ? $input['group'] : '',
	);
	$page  = isset( $input['page'] ) ? $input['page'] : 1;
	$from  = ( $page - 1 ) * 200;
	$room  = 200;
	$found = 0;
	$list  = array();
	$names = array();
	foreach ( $parts as $part ) {
		// The parts are one list, one after the other.
		$lines  = text_lines(
			$part,
			$code,
			$args + array(
				'offset' => max( 0, $from - $found ),
				'limit'  => $room,
			)
		);
		$found += $lines['found'];
		$names  = $lines['groups'];
		$room  -= count( $lines['lines'] );
		foreach ( $lines['lines'] as $line ) {
			foreach ( $line['fields'] as $field ) {
				$item = array(
					'key'         => $field['key'],
					'where'       => $line['where'],
					'what'        => 1 === count( $line['fields'] ) || $field['label'] === $line['label'] ? $line['label'] : $line['label'] . ': ' . $field['label'],
					'original'    => $field['original'],
					'translation' => $field['value'],
					'state'       => $line['state'],
				);
				if ( ! empty( $field['was'] ) ) {
					$item['was'] = $field['was'];
				}
				$note = trim( ( empty( $line['hint'] ) ? '' : $line['hint'] ) . ( empty( $field['holder'] ) || 'filed' !== $line['state'] ? '' : ' The language file says: ' . $field['holder'] ) );
				if ( '' !== $note ) {
					$item['note'] = $note;
				}
				$list[] = $item;
			}
		}
	}
	return array(
		'texts' => $list,
		'found' => $found,
		'page'  => $page,
		'pages' => (int) ceil( $found / 200 ),
	) + ( isset( $input['part'] ) ? array( 'groups' => (object) $names ) : array() );
}

/**
 * Action: translates texts that are not in a page.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_save_texts( array $input ) {
	$code  = $input['language'];
	$known = known_code( $code );
	if ( is_wp_error( $known ) ) {
		return $known;
	}
	$by       = empty( $input['read_by_person'] ) ? 'ai' : '';
	$sent     = array();
	$problems = array();
	$undo     = array();
	$added    = 0;
	foreach ( isset( $input['texts'] ) ? $input['texts'] : array() as $text ) {
		if ( isset( $text['key'] ) ) {
			$sent[ $text['key'] ] = $text['translation'];
			continue;
		}
		if ( ! isset( $text['original'] ) || '' === trim( $text['original'] ) ) {
			$problems[] = 'A text needs its key, or its original.';
			continue;
		}
		$keys = keys_of_text( $text['original'], isset( $text['domain'] ) ? $text['domain'] : '', isset( $text['context'] ) ? $text['context'] : '' );
		foreach ( $keys as $key ) {
			$sent[ $key ] = $text['translation'];
		}
		if ( ! $keys ) {
			$key = 'texts:page:' . fingerprint( Reader::escape( trim( preg_replace( '~\s+~u', ' ', $text['original'] ) ) ) );
			$old = text_in( Reader::escape( trim( preg_replace( '~\s+~u', ' ', $text['original'] ) ) ), 'page', $code );
			$new = add_text( $text['original'], $text['translation'], $code, $by );
			if ( is_wp_error( $new ) ) {
				$problems[] = $text['original'] . ': ' . $new->get_error_message();
			} else {
				++$added;
				$undo[] = array(
					'key'         => $key,
					'translation' => $old,
				);
			}
		}
	}
	$saving = save_lines( $sent, $code, $by, isset( $input['still_right'] ) ? $input['still_right'] : array() );
	foreach ( $saving->problems as $key => $problem ) {
		$problems[] = $key . ': ' . $problem;
	}
	foreach ( $saving->before as $key => $old ) {
		if ( '' === $old && preg_match( '~^terms:\d+(?::slug)?$~', $key ) ) {
			continue; // A category that was not translated can't lose its name again.
		}
		$undo[] = array(
			'key'         => $key,
			'translation' => $old,
		);
	}
	return array(
		'changed'   => count( $saving->before ) + $added,
		'confirmed' => $saving->right,
		'problems'  => $problems,
		'undo'      => $undo ? array(
			'action' => 'openplug-translations/save-site-texts',
			'input'  => array(
				'language'       => $code,
				'texts'          => $undo,
				'read_by_person' => true,
			),
		) : null,
	);
}

/**
 * Where a text is, among those we know: in a menu, in the code. With a domain, it is added to those of the code.
 *
 * @param string $text    Text.
 * @param string $domain  Domain, or empty.
 * @param string $context Context.
 * @return string[] Keys. Empty when nobody knows it.
 */
function keys_of_text( $text, $domain = '', $context = '' ) {
	global $wpdb;
	$keys = array();
	if ( '' !== $domain ) {
		keep_strings(
			array(
				array(
					'domain'  => $domain,
					'text'    => $text,
					'context' => $context,
					'plural'  => '',
					'source'  => '',
					'traits'  => 0,
				),
			)
		);
		return array( 'texts:code:' . string_print( mb_substr( $domain, 0, 100 ), $text, $context ) );
	}
	foreach ( site_texts() as $one ) {
		if ( fingerprint( $one['original'] ) === fingerprint( $text ) ) {
			$keys[] = 'texts:' . $one['place'] . ':' . fingerprint( $text );
		}
	}
	$table = texts_table();
	// phpcs:ignore WordPress.DB -- Our table, when an AI gives a text by its words.
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT( place, ':', print ) FROM $table WHERE language = '' AND place IN ('code', 'own') AND seen IS NOT NULL AND NOT " . dashboard_sql() . " AND COALESCE( plural, '' ) = '' AND BINARY original = %s LIMIT 20", $text ) ) as $key ) {
		$keys[] = 'texts:' . $key;
	}
	return $keys;
}

/**
 * Action: reads the code of the theme and of plugins.
 *
 * @param array $input Input.
 * @return array
 */
function act_find_texts( array $input ) {
	if ( isset( $input['sources'] ) ) {
		start_reading( $input['sources'] );
	}
	$now     = read_code( 15 );
	$sources = array();
	foreach ( code_sources() as $name => $source ) {
		$done      = isset( $now['done'][ $name ] ) ? $now['done'][ $name ] : null;
		$sources[] = array(
			'name'          => $name,
			'title'         => $source['title'],
			'read'          => $done ? wp_date( 'Y-m-d H:i', $done['date'] ) : '',
			'texts'         => $done ? $done['texts'] : 0,
			'updated_since' => $done && $done['version'] !== $source['version'],
		);
	}
	return array(
		'done'    => ! $now['queue'],
		'going'   => $now['queue'],
		'sources' => $sources,
		'undo'    => null,
	);
}

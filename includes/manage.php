<?php
/**
 * The languages in Settings: adding, putting in order, showing to visitors, taking away. And leaving the plugin.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Languages one can still add, those people ask for most first.
 *
 * @return array[] As known_languages().
 */
function free_languages() {
	$there = array_merge( array( main_language()['locale'] ), array_values( wp_list_pluck( other_languages(), 'locale' ) ) );
	$first = array_flip( array( 'en_US', 'es_ES', 'fr_FR', 'de_DE', 'it_IT', 'pt_PT', 'nl_NL', 'pl_PL', 'ru_RU', 'zh_CN', 'ja', 'ar' ) );
	return array_diff_key( array_replace( array_intersect_key( $first, known_languages() ), known_languages() ), array_flip( $there ) );
}

/**
 * Prints the languages to choose from, with a search.
 *
 * @param string[] $chosen Locales already chosen.
 */
function render_picker( array $chosen = array() ) {
	echo '<div class="openplug-picker"><p class="hide-if-no-js"><label class="screen-reader-text" for="openplug-find-language">' . esc_html__( 'Find a language', 'openplug-translations' ) . '</label><input type="search" id="openplug-find-language" placeholder="' . esc_attr__( 'Find a language', 'openplug-translations' ) . '" autocomplete="off"></p><fieldset><legend class="screen-reader-text">' . esc_html__( 'Languages', 'openplug-translations' ) . '</legend>';
	foreach ( free_languages() as $locale => $language ) {
		echo '<label><input type="checkbox" name="locales[]" value="' . esc_attr( $locale ) . '"' . checked( in_array( (string) $locale, $chosen, true ), true, false ) . '> <strong lang="' . esc_attr( $language['code'] ) . '">' . esc_html( $language['name'] ) . '</strong>' . ( $language['english'] === $language['name'] ? '' : ' <span>' . esc_html( $language['english'] ) . '</span>' ) . '</label>';
	}
	echo '</fieldset><p class="openplug-none-found" hidden>' . esc_html__( 'No language with this name. Try its name in English.', 'openplug-translations' ) . '</p></div>';
}

/**
 * Languages chosen in a form.
 *
 * @return string[] Locales.
 */
function sent_locales() {
	return array_values( array_intersect( array_map( 'strval', array_keys( free_languages() ) ), sent_list( 'locales' ) ) );
}

/**
 * Adds some languages.
 *
 * @param string[] $locales Locales.
 * @return array{0:string[],1:\WP_Error|null} Codes added, and what went wrong.
 */
function add_languages( array $locales ) {
	maybe_install();
	if ( rival() ) {
		return array( array(), new \WP_Error( 'openplug_rival', overview()['title'] ) );
	}
	$codes  = array();
	$failed = null;
	foreach ( $locales as $locale ) {
		$code = add_language( $locale );
		if ( is_wp_error( $code ) ) {
			$failed = $code;
		} else {
			$codes[] = $code;
		}
	}
	return array( $codes, $failed );
}

/**
 * What WordPress.org receives when it gives the files of a language.
 *
 * @return string
 */
function files_words() {
	return __( 'Dates and words such as “Search” come from there. WordPress.org receives the language, the version of your WordPress and the address of the site, as when you change the language in Settings, General. Without the files, those few words stay as they are.', 'openplug-translations' );
}

/**
 * Prints the languages, above the settings.
 */
function render_languages() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	if ( isset( $_GET['leave'] ) ) {
		render_leave();
	}
	if ( rival() ) {
		$now = overview();
		settings()->status( $now['state'], $now['title'], esc_html( $now['text'] ) );
		render_more_ways();
		return;
	}
	settings()->open_panel(
		__( 'Languages', 'openplug-translations' ),
		/* translators: %s: name of a language. */
		sprintf( __( 'Your pages are written in %s, and their addresses never change. Each other language has its own folder in the address, or a domain if you give it one.', 'openplug-translations' ), '<strong>' . esc_html( main_language()['name'] ) . '</strong>' )
	);
	$others = other_languages();
	if ( $others ) {
		echo '<ul class="openplug-tongues">';
		$codes = array_map( 'strval', array_keys( $others ) );
		foreach ( $codes as $place => $code ) {
			render_language( $code, $place, count( $codes ) );
		}
		echo '</ul>';
	}
	echo '<div class="openplug-body"><details class="openplug-add"' . ( $others ? '' : ' open' ) . '><summary>' . esc_html( $others ? __( 'Add another language', 'openplug-translations' ) : __( 'Add a language', 'openplug-translations' ) ) . '</summary>';
	settings()->open_form( 'openplug_translations_add' );
	render_picker();
	echo '<p><label><input type="checkbox" name="files" value="1"> ' . esc_html__( 'Download the language files from WordPress.org', 'openplug-translations' ) . '</label></p><p class="description">' . esc_html( files_words() ) . '</p><p><button type="submit" class="button' . ( $others ? '' : ' button-primary' ) . '">' . esc_html__( 'Add', 'openplug-translations' ) . '</button></p></form></details></div>';
	settings()->close_panel();
	render_more_ways();
}

/**
 * Prints a language of the site.
 *
 * @param string $code  Language.
 * @param int    $place Its place in the list.
 * @param int    $count How many there are.
 */
function render_language( $code, $place, $count ) {
	$language = language( $code );
	$online   = count( online_pages( $code ) );
	if ( ! $language['show'] ) {
		$mood = array( 'warning', __( 'Hidden', 'openplug-translations' ), __( 'Only who writes on the site can see it.', 'openplug-translations' ) );
	} elseif ( $language['live'] ) {
		/* translators: %s: number of pages. */
		$mood = array( 'good', __( 'Online', 'openplug-translations' ), sprintf( _n( 'Visitors see it: %s page.', 'Visitors see it: %s pages.', $online, 'openplug-translations' ), number_format_i18n( $online ) ) );
	} else {
		$mood = array( 'off', __( 'Not online yet', 'openplug-translations' ), __( 'It appears when you publish its first page.', 'openplug-translations' ) );
	}
	echo '<li><div class="openplug-tongue"><strong>' . esc_html( $language['name'] ) . '</strong> <code>' . esc_html( '' === domain_of( $code ) ? '/' . $code . '/' : domain_of( $code ) ) . '</code> <span class="openplug-mood openplug-' . esc_attr( $mood[0] ) . '">' . esc_html( $mood[1] ) . '</span><p>' . esc_html( $mood[2] ) . '</p>';
	if ( ! has_files( $code ) ) {
		button_form( 'files', __( 'Download the words of WordPress in this language', 'openplug-translations' ), array( 'to' => $code ), files_words(), 'button-link' );
	}
	echo '</div><div class="openplug-tongue-buttons">';
	button_form(
		'show',
		$language['show'] ? __( 'Hide it from visitors', 'openplug-translations' ) : __( 'Show it to visitors', 'openplug-translations' ),
		array(
			'to'   => $code,
			'show' => $language['show'] ? 0 : 1,
		),
		'',
		$language['show'] ? 'button' : 'button button-primary'
	);
	if ( $count > 1 ) {
		foreach ( array(
			'up'   => array( $place > 0, 'arrow-up-alt2', /* translators: %s: name of a language. */ __( 'Put %s before', 'openplug-translations' ) ),
			'down' => array( $place < $count - 1, 'arrow-down-alt2', /* translators: %s: name of a language. */ __( 'Put %s after', 'openplug-translations' ) ),
		) as $way => $move ) {
			settings()->open_form( 'openplug_translations_order' );
			echo '<input type="hidden" name="to" value="' . esc_attr( $code ) . '"><input type="hidden" name="way" value="' . esc_attr( $way ) . '"><button type="submit" class="button openplug-move"' . disabled( $move[0], false, false ) . ' aria-label="' . esc_attr( sprintf( $move[2], $language['name'] ) ) . '"><span class="dashicons dashicons-' . esc_attr( $move[1] ) . '" aria-hidden="true"></span></button></form>';
		}
	}
	/* translators: 1: language, 2: number of pages. */
	button_form( 'remove', __( 'Take it away', 'openplug-translations' ), array( 'to' => $code ), sprintf( _n( 'Take %1$s away from the site? %2$s page that is online becomes a draft. Nothing is deleted: add the language again and everything is back.', 'Take %1$s away from the site? %2$s pages that are online become drafts. Nothing is deleted: add the language again and everything is back.', $online, 'openplug-translations' ), $language['name'], number_format_i18n( $online ) ), 'button-link button-link-delete' );
	echo '</div></li>';
}

/**
 * Prints what to do with the translated pages before turning the plugin off.
 */
function render_leave() {
	$count = count( online_pages() );
	/* translators: %s: number of pages. */
	settings()->open_panel( __( 'Before you turn OPTranslations off', 'openplug-translations' ), sprintf( _n( '%s translated page is online. Without this plugin it appears among the pages of your main language.', '%s translated pages are online. Without this plugin they appear among the pages of your main language.', $count, 'openplug-translations' ), number_format_i18n( $count ) ) );
	echo '<div class="openplug-body openplug-columns"><div><h3>' . esc_html__( 'Only for a moment', 'openplug-translations' ) . '</h3><p>' . esc_html__( 'Nothing changes. The languages may appear mixed until you turn it on again.', 'openplug-translations' ) . '</p><p><a class="button" href="' . esc_url( deactivate_url() ) . '">' . esc_html__( 'Turn it off, change nothing', 'openplug-translations' ) . '</a></p></div>';
	echo '<div><h3>' . esc_html__( 'I am leaving', 'openplug-translations' ) . '</h3><p>' . esc_html__( 'Translated pages become drafts, and visitors see only your main language. If you come back, one button puts them online again.', 'openplug-translations' ) . '</p>';
	button_form( 'leave', __( 'Make them drafts and turn it off', 'openplug-translations' ) );
	echo '</div></div>';
	settings()->close_panel();
}

/**
 * Prints the home of the site with the switcher as it is being chosen. assets/admin.js keeps it up to date.
 *
 * @param array $values place, look and location. Without them, those of the settings.
 */
function render_site_preview( array $values = array() ) {
	$url = home_base() . '/';
	foreach ( array( 'place', 'look', 'location' ) as $key ) {
		$url = add_query_arg( 'openplug_' . $key, isset( $values[ $key ] ) ? $values[ $key ] : settings()->get( $key ), $url );
	}
	$url = add_query_arg( 'openplug_bare', 1, $url );
	echo '<div class="openplug-site-preview hide-if-no-js"><p class="openplug-page-top"><span>' . esc_html__( 'Your home page with the languages. Visitors see only those that are online.', 'openplug-translations' ) . '</span><a href="' . esc_url( $url ) . '" target="_blank">' . esc_html__( 'Open in a new tab', 'openplug-translations' ) . '</a></p><div class="openplug-screen"><iframe src="' . esc_url( $url ) . '" title="' . esc_attr__( 'Preview of your site', 'openplug-translations' ) . '" loading="lazy"></iframe></div></div>';
}

on_form(
	'add',
	static function () {
		$locales = sent_locales();
		if ( ! $locales ) {
			settings()->finish( 'settings', __( 'Choose a language from the list. Nothing was added.', 'openplug-translations' ), 'error' );
		}
		list( $codes, $failed ) = add_languages( $locales );
		$words                  = array();
		if ( $codes ) {
			settings()->update( array( '_setup' => 'done' ) ); // Who begins from here needs no first steps.
			/* translators: %s: names of languages. */
			$words[] = sprintf( _n( '%s is added. Visitors see nothing until you publish its first page.', '%s are added. Visitors see nothing until you publish their first page.', count( $codes ), 'openplug-translations' ), wp_sprintf_l( '%l', array_map( __NAMESPACE__ . '\\language_name', $codes ) ) );
		}
		if ( $failed ) {
			$words[] = $failed->get_error_message();
		}
		foreach ( empty( $_POST['files'] ) ? array() : $codes as $code ) { // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
			$files = download_files( $code );
			if ( is_wp_error( $files ) ) {
				$failed  = $files;
				$words[] = $files->get_error_message();
			}
		}
		settings()->finish( $codes ? 'pages' : 'settings', implode( ' ', $words ), $failed ? ( $codes ? 'warning' : 'error' ) : 'success' );
	}
);
on_form(
	'files',
	static function ( $code ) {
		$done = download_files( $code );
		/* translators: %s: name of a language. */
		settings()->finish( 'settings', is_wp_error( $done ) ? $done->get_error_message() : sprintf( __( 'The files for %s are here.', 'openplug-translations' ), language_name( $code ) ), is_wp_error( $done ) ? 'error' : 'success' );
	}
);
on_form(
	'show',
	static function ( $code ) {
		$show = ! empty( $_POST['show'] ); // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		$known = language( $code );
		show_language( $code, $show );
		if ( $known && (bool) $known['show'] !== $show ) {
			way_back(
				'show-language',
				array(
					'language' => $code,
					'show'     => ! $show,
				),
				array(),
				array( 'language-' . $code => language_name( $code ) )
			);
		}
		if ( $show && language( $code ) && ! language( $code )['live'] ) {
			/* translators: %s: name of a language. */
			settings()->finish( 'settings', sprintf( __( 'Visitors will see %s when you publish its first page.', 'openplug-translations' ), language_name( $code ) ) );
		}
		/* translators: %s: name of a language. */
		settings()->finish( 'settings', sprintf( $show ? __( 'Visitors can see %s.', 'openplug-translations' ) : __( 'Visitors don’t see %s any more. Its pages are all there.', 'openplug-translations' ), language_name( $code ) ) );
	}
);
on_form(
	'order',
	static function ( $code ) {
		$codes = array_map( 'strval', array_keys( other_languages() ) );
		$place = array_search( $code, $codes, true );
		$to    = false === $place ? -1 : $place + ( isset( $_POST['way'] ) && 'up' === $_POST['way'] ? -1 : 1 ); // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		if ( isset( $codes[ $to ] ) ) {
			$codes[ $place ] = $codes[ $to ];
			$codes[ $to ]    = $code;
			$was = array_map( 'strval', array_keys( other_languages() ) );
			order_languages( $codes );
			way_back( 'order-languages', array( 'languages' => $was ), array(), array( 'languages' => implode( ', ', array_map( __NAMESPACE__ . '\\language_name', $codes ) ) ) );
		}
		settings()->finish( 'settings', __( 'Visitors see the languages in this order.', 'openplug-translations' ) );
	}
);
on_form(
	'remove',
	static function ( $code ) {
		$name  = language_name( $code );
		$count = remove_language( $code );
		/* translators: 1: name of a language, 2: number of pages. */
		settings()->finish( 'settings', sprintf( _n( '%1$s is not on the site any more. %2$s page became a draft.', '%1$s is not on the site any more. %2$s pages became drafts.', $count, 'openplug-translations' ), $name, number_format_i18n( $count ) ) );
	}
);
on_form(
	'leave',
	static function () {
		park_pages();
		wp_safe_redirect( html_entity_decode( deactivate_url() ) );
		exit;
	}
);

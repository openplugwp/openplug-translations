<?php
/**
 * Words written by the theme and by other plugins, such as "Read more": no page has them, so they are replaced in the
 * finished page, before it leaves.
 *
 * We meet them while somebody translates: the preview of a page has the sentences of the page between their signs, and
 * what is left is of the theme or of a plugin. Nothing is looked for on the pages of visitors.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * How many texts without a translation are kept for each language.
 */
const FOUND = 600;

/**
 * Starts listening to the page, when there is something to replace or to find.
 */
function start_page_texts() {
	if ( ! is_translated_visit() || is_feed() || is_robots() || is_trackback() || is_embed() || get_query_var( 'sitemap' ) ) {
		return;
	}
	if ( previewed() || picking() ) {
		listen_to_known();
	} elseif ( ! page_texts( visit_language() ) ) {
		return;
	}
	$cut = false;
	ob_start(
		static function ( $html, $phase ) use ( &$cut ) {
			if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
				return $cut ? $html : write_page_texts( $html );
			}
			$cut = $cut || ( ! ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) && '' !== $html );
			return $html; // A page sent in pieces is not whole: better as it is.
		}
	);
}

/**
 * Translations of these texts, by the fingerprint of the original as it is, and in small letters: a style can write in
 * capital letters what is not.
 *
 * @param string $code Language.
 * @return string[]
 */
function page_texts( $code ) {
	$texts = array();
	foreach ( texts_in( $code ) as $key => $text ) {
		if ( 0 === strpos( $key, 'page:' ) || 0 === strpos( $key, 'small:' ) ) {
			$texts[ substr( $key, strpos( $key, ':' ) + 1 ) ] = $text;
		}
	}
	return $texts;
}

/**
 * Fingerprint of a text in small letters.
 *
 * @param string $text Text.
 * @return string
 */
function small_print( $text ) {
	return fingerprint( function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text ) );
}

/**
 * Replaces the texts of a whole page.
 *
 * What is inside an element with data-openplug-own is of a plugin that already speaks this language: the Reader leaves
 * it alone, so it is neither listed nor replaced.
 *
 * @param string $html Page.
 * @return string
 */
function write_page_texts( $html ) {
	$body = stripos( $html, '<body' );
	if ( false === $body || ! preg_match( '~^\s*(?:<!--.*?-->\s*)*<(?:!doctype|html)~is', substr( $html, 0, 2000 ) ) ) {
		return $html; // Not a page: a file, or an answer for a script.
	}
	$known   = page_texts( visit_language() );
	$reader  = new Reader( substr( $html, $body ), 'html' );
	$new     = array();
	$found   = array();
	$strings = array();
	$words   = array();
	$look    = previewed() || picking();
	foreach ( $reader->units() as $number => $unit ) {
		if ( preg_match( '~[\x{E0F0}-\x{E0F2}]~u', $unit->text ) ) {
			continue; // Of the page being translated.
		}
		$print = fingerprint( $unit->text );
		$small = small_print( $unit->text );
		$text  = isset( $known[ $print ] ) ? $known[ $print ] : ( isset( $known[ $small ] ) ? $known[ $small ] : null );
		if ( null !== $text ) {
			$new[ $number ] = from_field( $text, $unit );
		}
		if ( ! $look || mb_strlen( $unit->text ) > 500 ) {
			continue;
		}
		$menu   = picking() && null === $text ? menu_word( $unit->text ) : null;
		if ( $menu ) {
			$words[] = $menu;
			continue;
		}
		$is     = known_text( $unit->text );
		$string = null === $text && 'page' !== $is ? string_behind( $unit->text ) : null;
		if ( $string && ( '' === $is || picking() ) ) {
			$strings[] = $string;
		} elseif ( '' === $is ) {
			$found[ $print ] = $unit->text;
		}
		if ( picking() && ( $string || null !== $text || '' === $is ) ) {
			$words[] = $string ? array(
				'shown'    => plain_words( $unit->text ),
				'key'      => 'texts:code:' . string_print( $string['domain'], $string['text'], $string['context'] ) . ( '' === $string['plural'] ? '' : '#' . $string['form'] ),
				'original' => $string['form'] && '' !== $string['plural'] ? $string['plural'] : $string['text'],
				'value'    => $string['value'],
				'isNew'    => '' === $is,
			) : array(
				'shown'    => plain_words( isset( $new[ $number ] ) ? $new[ $number ] : $unit->text ),
				'key'      => 'texts:page:' . $print,
				'original' => to_field( $unit->text ),
				'value'    => (string) $text,
				'isNew'    => null === $text,
			);
		}
	}
	found_texts( array( $found, $strings ) );
	$page = $new ? substr( $html, 0, $body ) . $reader->build( $new ) : $html;
	if ( picking() && ! can_translate_texts() ) {
		$words = array(); // Of every page at once: not for who translates one.
	}
	if ( picking() ) {
		$end  = strripos( $page, '</body' );
		$end  = false === $end ? strlen( $page ) : $end;
		$page = substr( $page, 0, $end ) . '<script type="application/json" id="openplug-words">' . wp_json_encode( $words, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>' . substr( $page, $end );
	}
	return $page;
}

/**
 * A text as a browser reads it out of the page: without its marks.
 *
 * @param string $text Text, as the Reader writes it.
 * @return string
 */
function plain_words( $text ) {
	return trim( preg_replace( '~[\s\x{00A0}]+~u', ' ', html_entity_decode( preg_replace( '~</?\d+/?>~', '', $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
}

/**
 * Texts found on this visit, kept until the page has left.
 *
 * @param array|null $set Two lists: fingerprint => text, and texts of the code as met_strings() gives them.
 * @return array
 */
function found_texts( $set = null ) {
	static $found = array( array(), array() );
	$found = null === $set ? $found : $set;
	return $found;
}

/**
 * Remembers a text that is translated somewhere else, or tells whether one is.
 *
 * @param string $text Sentence, as the Reader writes it.
 * @param string $add  Where it is, to remember it: page (a page, a menu, a list) or words (already in this language).
 * @return string Where it is, or empty.
 */
function known_text( $text, $add = '' ) {
	static $known = array();
	$print = fingerprint( $text );
	if ( '' !== $add && ( 'page' === $add || ! isset( $known[ $print ] ) ) ) {
		$known[ $print ] = $add;
	}
	return isset( $known[ $print ] ) ? $known[ $print ] : '';
}

/**
 * Remembers a text that the translation system of WordPress gave to this page, or gives them all.
 *
 * @param string|null $shown What it answered.
 * @param array       $about domain, text, context, plural, form, value (our translation, if there is one).
 * @return array[] Whole texts by fingerprint, and those where a name or a number goes in the middle.
 */
function met_strings( $shown = null, array $about = array() ) {
	static $met = array(
		'whole' => array(),
		'parts' => array(),
	);
	if ( is_string( $shown ) && '' !== trim( $shown ) && strlen( $shown ) < 1000 ) {
		if ( preg_match( '~%(?:\d+\$)?[-+.\d]*[a-zA-Z]~', $shown ) ) {
			$met['parts'][ $shown ] = $about;
		} else {
			$met['whole'][ small_print( plain_words( wp_strip_all_tags( $shown ) ) ) ] = $about;
		}
	}
	return $met;
}

/**
 * The text of the code behind what is written on the page: for "Posted by Anna", it is "Posted by %s".
 *
 * @param string $text Text, as the Reader writes it.
 * @return array|null As met_strings().
 */
function string_behind( $text ) {
	static $patterns = null;
	$met   = met_strings();
	$plain = plain_words( $text );
	$print = small_print( $plain );
	if ( isset( $met['whole'][ $print ] ) ) {
		return $met['whole'][ $print ];
	}
	if ( null === $patterns ) {
		$patterns = array();
		foreach ( $met['parts'] as $shown => $about ) {
			$pieces = preg_split( '~%(?:\d+\$)?[-+.\d]*[a-zA-Z]~', wp_strip_all_tags( str_replace( '%%', '%', (string) $shown ) ) );
			if ( preg_match_all( '~\pL~u', implode( '', $pieces ) ) >= 3 ) { // "%s: %s" would be everything.
				$quoted = array_map(
					static function ( $piece ) {
						return preg_quote( preg_replace( '~[\s\x{00A0}]+~u', ' ', html_entity_decode( $piece, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), '~' );
					},
					$pieces
				);
				$patterns[ '~^\s*' . trim( implode( '.*?', $quoted ) ) . '\s*$~iu' ] = $about;
			}
		}
	}
	foreach ( $patterns as $pattern => $about ) {
		if ( preg_match( $pattern, $plain ) ) {
			return $about;
		}
	}
	return null;
}

/**
 * While the preview is made, remembers what is not of the theme nor of a plugin: menus, titles and texts of other
 * pages, names, dates, and the words WordPress has already translated.
 */
function listen_to_known() {
	$html  = static function ( $text ) {
		if ( is_string( $text ) && '' !== $text && strlen( $text ) < 200000 ) {
			foreach ( ( new Reader( $text, 'html' ) )->units() as $unit ) {
				known_text( $unit->text, 'page' );
			}
		}
		return $text;
	};
	$other = static function ( $text ) use ( $html ) {
		return previewed() && (int) get_the_ID() === previewed() ? $text : $html( $text );
	};
	foreach ( array( 'the_title', 'wp_nav_menu', 'get_the_date', 'get_the_modified_date', 'get_the_time', 'the_author', 'get_comment_author', 'comment_text', 'get_comment_date', 'single_term_title', 'wp_list_categories', 'wp_list_pages', 'wp_tag_cloud', 'the_category', 'the_tags', 'get_custom_logo' ) as $hook ) {
		add_filter( $hook, $html, PHP_INT_MAX );
	}
	foreach ( array( 'the_content', 'get_the_excerpt', 'the_excerpt' ) as $hook ) {
		add_filter( $hook, $other, PHP_INT_MAX );
	}
	foreach ( array( 'navigation', 'page-list', 'categories', 'tag-cloud', 'archives', 'site-title', 'site-tagline', 'post-title', 'post-date', 'post-author', 'post-author-name', 'post-author-biography', 'post-terms', 'latest-posts', 'latest-comments', 'comments', 'rss' ) as $name ) {
		add_filter( 'render_block_core/' . $name, $html, PHP_INT_MAX );
	}
	listen_to_strings();
	foreach ( array( get_option( 'blogname' ), get_option( 'blogdescription' ) ) as $text ) {
		known_text( Reader::escape( wp_specialchars_decode( (string) $text, ENT_QUOTES ) ), 'page' );
	}
	// Where a theme writes the title in a way of its own, such as a path at the top.
	$post = get_post( previewed() );
	if ( $post && previewed() ) {
		$link = read_link( $post->ID, visit_language() );
		foreach ( Page::of( $post )->units() as $unit ) {
			known_text( $unit->text, 'page' );
		}
		foreach ( $link ? $link['sentences'] : array() as $sentence ) {
			null === $sentence['t'] || known_text( $sentence['t'], 'page' );
		}
	}
	foreach ( array_merge( array( main_language()['code'] ), array_keys( other_languages() ) ) as $code ) {
		known_text( Reader::escape( language( (string) $code )['name'] ), 'page' ); // The switcher.
	}
	add_action( 'shutdown', __NAMESPACE__ . '\\keep_found', 20 ); // At 1 WordPress sends the page.
}

/**
 * Listens to the translation system of WordPress: which words it gives to this page, and which are not translated.
 */
function listen_to_strings() {
	static $on = false;
	if ( $on ) {
		return;
	}
	$on      = true;
	$english = 0 === strpos( language( visit_language() )['locale'], 'en_' );
	$hear    = static function ( $new, $single, $plural, $number, $context, $domain ) use ( $english ) {
		if ( ! is_string( $new ) || strlen( $new ) >= 1000 ) {
			return $new;
		}
		$form = '' === $plural ? 0 : plural_form( language( visit_language() )['locale'], $number );
		$own  = own_string( $domain, '' === $context ? $single : $context . "\4" . $single );
		$own  = null === $own ? array() : explode( BETWEEN_FORMS, $own );
		$old  = '' === $plural || 1 === (int) $number ? $single : $plural;
		// The words of WordPress are born in English. Those of a theme can be born in any language.
		if ( $new !== $old || ( $english && 'default' === $domain ) ) {
			known_text( Reader::escape( trim( wp_strip_all_tags( $new ) ) ), 'words' );
		}
		met_strings(
			$new,
			array(
				'domain'  => (string) $domain,
				'text'    => (string) $single,
				'context' => (string) $context,
				'plural'  => (string) $plural,
				'form'    => $form,
				'value'   => isset( $own[ $form ] ) ? $own[ $form ] : '',
			)
		);
		return $new;
	};
	add_filter(
		'gettext',
		static function ( $new, $text, $domain ) use ( $hear ) {
			return own_string( $domain, $text ) ? $new : $hear( $new, $text, '', 1, '', $domain );
		},
		PHP_INT_MAX,
		3
	);
	add_filter(
		'gettext_with_context',
		static function ( $new, $text, $context, $domain ) use ( $hear ) {
			return own_string( $domain, $context . "\4" . $text ) ? $new : $hear( $new, $text, '', 1, $context, $domain );
		},
		PHP_INT_MAX,
		4
	);
	add_filter(
		'ngettext',
		static function ( $new, $single, $plural, $number, $domain ) use ( $hear ) {
			return own_string( $domain, $single ) ? $new : $hear( $new, $single, $plural, $number, '', $domain );
		},
		PHP_INT_MAX,
		5
	);
	add_filter(
		'ngettext_with_context',
		static function ( $new, $single, $plural, $number, $context, $domain ) use ( $hear ) {
			return own_string( $domain, $context . "\4" . $single ) ? $new : $hear( $new, $single, $plural, $number, $context, $domain );
		},
		PHP_INT_MAX,
		6
	);
	// Ours come after, in the filters of each domain.
	foreach ( string_domains( visit_language() ) as $domain ) {
		add_filter(
			'gettext_' . $domain,
			static function ( $new, $text, $domain ) use ( $hear ) {
				return own_string( $domain, $text ) ? $hear( $new, $text, '', 1, '', $domain ) : $new;
			},
			PHP_INT_MAX,
			3
		);
		add_filter(
			'gettext_with_context_' . $domain,
			static function ( $new, $text, $context, $domain ) use ( $hear ) {
				return own_string( $domain, $context . "\4" . $text ) ? $hear( $new, $text, '', 1, $context, $domain ) : $new;
			},
			PHP_INT_MAX,
			4
		);
		add_filter(
			'ngettext_' . $domain,
			static function ( $new, $single, $plural, $number, $domain ) use ( $hear ) {
				return own_string( $domain, $single ) ? $hear( $new, $single, $plural, $number, '', $domain ) : $new;
			},
			PHP_INT_MAX,
			5
		);
		add_filter(
			'ngettext_with_context_' . $domain,
			static function ( $new, $single, $plural, $number, $context, $domain ) use ( $hear ) {
				return own_string( $domain, $context . "\4" . $single ) ? $hear( $new, $single, $plural, $number, $context, $domain ) : $new;
			},
			PHP_INT_MAX,
			6
		);
	}
}

/**
 * Writes down the texts that were found, so that they can be translated in "Texts of the site".
 */
function keep_found() {
	global $wpdb;
	$code  = visit_language();
	$table = texts_table();
	if ( ! has_strings() ) {
		return;
	}
	list( $found, $strings ) = found_texts();
	$strings && keep_strings(
		array_map(
			static function ( $string ) {
				return array(
					'source' => '',
					'traits' => ON_SITE,
				) + $string;
			},
			array_slice( $strings, 0, 1000 )
		)
	);
	$found = array_slice( $found, 0, 300, true );
	if ( ! $found ) {
		return;
	}
	$today = gmdate( 'Y-m-d' );
	$rows  = array();
	foreach ( $found as $print => $text ) {
		$rows[] = $wpdb->prepare( '(%s, %s, %s, %s, %s, %s)', $code, 'page', (string) $print, $text, '', $today );
	}
	// phpcs:disable WordPress.DB -- Our table, prepared above. Only while somebody translates.
	$wpdb->query( "INSERT INTO $table (language, place, print, original, translation, seen) VALUES " . implode( ', ', $rows ) . ' ON DUPLICATE KEY UPDATE seen = VALUES(seen)' );
	// Those that nobody translated, and that no page has any more.
	$last = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE language = %s AND place = 'page' AND translation = '' ORDER BY seen DESC, id DESC LIMIT %d, 1", $code, FOUND ) );
	if ( $last ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE language = %s AND place = 'page' AND translation = '' AND seen < %s ORDER BY seen, id LIMIT 300", $code, $today ) );
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE language = %s AND place = 'page' AND translation = '' AND seen < %s", $code, gmdate( 'Y-m-d', time() - 90 * DAY_IN_SECONDS ) ) );
	// phpcs:enable
}

/**
 * The texts of theme and plugins we know, for the screen that translates them.
 *
 * @param string $code Language.
 * @return array[] As site_texts().
 */
function found_lines( $code ) {
	global $wpdb;
	$table = texts_table();
	$lines = array();
	// phpcs:ignore WordPress.DB -- Our table, in the dashboard.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT original FROM $table WHERE language = %s AND place = 'page' ORDER BY translation = '', seen DESC, id LIMIT 1000", $code ) );
	foreach ( (array) $rows as $row ) {
		$lines[] = array(
			'place'    => 'page',
			'original' => $row->original,
			'label'    => preg_match( '~<\d+/?>~', $row->original ) ? __( 'Text with a link or a style: keep the numbers around the right words', 'openplug-translations' ) : __( 'Text', 'openplug-translations' ),
		);
	}
	return $lines;
}

/**
 * Whether this is the site on which one presses a word to translate it.
 *
 * @param bool|null $set Used at the start of the visit.
 * @return bool
 */
function picking( $set = null ) {
	static $on = false;
	$on = null === $set ? $on : $set;
	return $on;
}

/**
 * Who can translate the texts that are not in a page: they are on every page at once.
 *
 * @return string Capability.
 */
function texts_capability() {
	/**
	 * Filters the capability needed to translate the texts of the site.
	 *
	 * @param string $capability Capability of WordPress.
	 */
	return (string) apply_filters( 'openplug_translations_texts_capability', 'manage_options' );
}

/**
 * Whether who is looking can translate them.
 *
 * @return bool
 */
function can_translate_texts() {
	return current_user_can( texts_capability() );
}

if ( is_active() ) {
	add_action( 'template_redirect', __NAMESPACE__ . '\\start_page_texts', -1 );
}

<?php
/**
 * Texts that are not pages: title and tagline of the site, labels of the menus, words of the theme and of plugins.
 *
 * Each is known by its original text: "Contact" in the menu on top and in the one at the bottom is translated once.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Translations of one language, loaded once for each visit in that language.
 *
 * @param string $code Code.
 * @return string[] Place and fingerprint => translation.
 */
function texts_in( $code ) {
	global $wpdb;
	$texts = wp_cache_get( 'texts-' . $code, 'openplug_translations' );
	if ( ! is_array( $texts ) ) {
		$table = texts_table();
		$texts = array();
		// phpcs:ignore WordPress.DB -- Our table, kept in the cache.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT place, print, translation, IF( place = 'page', original, '' ) AS original FROM $table WHERE language = %s AND place IN ('site', 'menu', 'page') AND translation <> ''", $code ) ) as $row ) {
			$texts[ $row->place . ':' . $row->print ] = $row->translation;
			if ( 'page' === $row->place ) {
				$texts[ 'small:' . small_print( $row->original ) ] = $row->translation;
			}
		}
		wp_cache_set( 'texts-' . $code, $texts, 'openplug_translations' );
	}
	return $texts;
}

/**
 * A text in a language.
 *
 * @param string $original Text.
 * @param string $place    site, menu or page.
 * @param string $code     Code, or empty for the language of the visit.
 * @return string Empty when it has no translation.
 */
function text_in( $original, $place, $code = '' ) {
	$code = '' === $code ? visit_language() : $code;
	if ( '' === $code || '' === trim( (string) $original ) || main_language()['code'] === $code ) {
		return '';
	}
	$texts = texts_in( $code );
	$key   = $place . ':' . fingerprint( $original );
	return isset( $texts[ $key ] ) ? $texts[ $key ] : '';
}

/**
 * A translation as it is typed.
 *
 * @param array  $text One of site_texts().
 * @param string $code Language.
 * @return string
 */
function typed_text( array $text, $code ) {
	$own = text_in( $text['original'], $text['place'], $code );
	return 'page' === $text['place'] ? $own : wp_specialchars_decode( $own, ENT_QUOTES );
}

/**
 * Saves the translation of a text. An empty one takes it away.
 *
 * @param string $original    Text. Of a page, as the Reader writes it.
 * @param string $translation Translation.
 * @param string $place       site, menu, or page: the words of the theme and of plugins, with marks as in the editor.
 * @param string $code        Code.
 * @param string $by          Who wrote it: empty for a person, service or ai.
 * @return bool
 */
function save_text( $original, $translation, $place, $code, $by = '' ) {
	global $wpdb;
	$translation = wp_check_invalid_utf8( (string) $translation );
	$translation = trim( 'page' === $place ? $translation : wp_kses( $translation, 'data' ) ); // Those of a page become HTML in from_field(), when they are written.
	$key         = array(
		'language' => $code,
		'place'    => $place,
		'print'    => fingerprint( $original ),
	);
	if ( '' === trim( (string) $original ) || ! isset( other_languages()[ $code ] ) ) {
		return false;
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Our table. The cache is emptied below.
	if ( '' === $translation && 'page' === $place ) {
		$done = $wpdb->update( texts_table(), array( 'translation' => '' ), $key ); // It stays in the list.
	} elseif ( '' === $translation ) {
		$done = $wpdb->delete( texts_table(), $key );
	} else {
		$done = $wpdb->replace(
			texts_table(),
			$key + array(
				'original'    => $original,
				'translation' => $translation,
				'seen'        => 'page' === $place ? gmdate( 'Y-m-d' ) : null,
			) + ( has_strings() ? array( 'made_by' => $by ) : array() )
		);
	}
	// phpcs:enable
	wp_cache_delete( 'texts-' . $code, 'openplug_translations' );
	texts_changed( $code );
	return false !== $done;
}

/**
 * Takes note that a text every page can show has changed. Copies of the pages are made again once, when everything is
 * saved, and only if visitors can see that language.
 *
 * @param string|null $code Code, or null to have those that changed until now.
 * @return string[] Codes.
 */
function texts_changed( $code = null ) {
	static $codes = array();
	if ( null !== $code ) {
		$codes || add_action( 'shutdown', __NAMESPACE__ . '\\tell_texts_changed', 1 );
		$codes[ $code ] = (string) $code;
		delete_transient( 'openplug_translations_done_' . $code );
	}
	return $codes;
}

/**
 * Tells it, when the visit ends.
 */
function tell_texts_changed() {
	foreach ( array_filter( texts_changed(), __NAMESPACE__ . '\\is_public' ) as $code ) {
		/**
		 * Fires when a text that every page shows has changed: pages kept in a cache are old.
		 *
		 * @param string $code Code.
		 */
		do_action( 'openplug_translations_visibility', $code );
	}
}

/**
 * An original has changed: its translations stay online, and ask to be read again. They keep the text they were made for.
 *
 * @param string $old   Text before.
 * @param string $new   Text now.
 * @param string $place site or menu.
 */
function carry_text( $old, $new, $place ) {
	global $wpdb;
	if ( '' === trim( (string) $old ) || '' === trim( (string) $new ) || fingerprint( $old ) === fingerprint( $new ) || ! has_strings() ) {
		return;
	}
	$table = texts_table();
	// phpcs:ignore WordPress.DB -- Our table, when an original is saved. The cache is emptied below.
	$count = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $table (language, place, print, original, translation, made_by) SELECT language, place, %s, original, translation, made_by FROM $table WHERE place = %s AND print = %s AND translation <> ''", fingerprint( $new ), $place, fingerprint( $old ) ) );
	foreach ( $count ? array_map( 'strval', array_keys( other_languages() ) ) : array() as $code ) {
		wp_cache_delete( 'texts-' . $code, 'openplug_translations' );
		texts_changed( $code );
	}
}

/**
 * Sign of what a translation of a term was made from: its name and its description. The same as in term_lines().
 *
 * @param \WP_Term $term Original.
 * @return string
 */
function term_print( $term ) {
	return md5( $term->name . '|' . $term->description );
}

/**
 * Texts of the site to translate, grouped by where they appear.
 *
 * @param string $code Language, to have also the words of the theme and of plugins found for it.
 * @return array[] Each with: place, original, label (what it is).
 */
function site_texts( $code = '' ) {
	$all = array();
	foreach ( array(
		'blogname'        => __( 'Name of the site', 'openplug-translations' ),
		'blogdescription' => __( 'Tagline', 'openplug-translations' ),
	) as $option => $label ) {
		$text = wp_specialchars_decode( (string) get_option( $option ), ENT_QUOTES );
		if ( '' !== trim( $text ) ) {
			$all[ 'site:' . fingerprint( $text ) ] = array(
				'place'    => 'site',
				'original' => $text,
				'label'    => $label,
			);
		}
	}
	foreach ( menu_labels() as $text => $title ) {
		$all[ 'menu:' . fingerprint( (string) $text ) ] = array(
			'place'    => 'menu',
			'original' => (string) $text,
			/* translators: %s: name of a menu. */
			'label'    => sprintf( __( 'Menu: %s', 'openplug-translations' ), $title ),
		);
	}
	return array_merge( array_values( $all ), '' === $code ? array() : found_lines( $code ) );
}

/**
 * Labels of the menus that somebody wrote. Those that are only the title of a page follow the page.
 *
 * @return string[] Label => name of the menu.
 */
function menu_labels() {
	$labels = array();
	foreach ( wp_get_nav_menus() as $menu ) {
		foreach ( (array) wp_get_nav_menu_items( $menu ) as $item ) {
			if ( '#openplug-languages' === $item->url ) {
				continue;
			}
			$raw = get_post_field( 'post_title', $item->ID, 'raw' );
			if ( '' !== $raw && ( 'post_type' !== $item->type || get_post_field( 'post_title', (int) $item->object_id, 'raw' ) !== $raw ) ) {
				$labels[ $raw ] = $menu->name;
			}
			foreach ( array( $item->attr_title, $item->description ) as $more ) {
				if ( '' !== trim( (string) $more ) ) {
					$labels[ $more ] = $menu->name;
				}
			}
		}
	}
	$menus = get_posts(
		array(
			'post_type'   => 'wp_navigation',
			'numberposts' => 50,
		)
	);
	foreach ( $menus as $menu ) {
		$labels += array_fill_keys( array_filter( navigation_labels( $menu->post_content ), 'strlen' ), $menu->post_title );
	}
	return $labels;
}

/**
 * Labels somebody wrote in a Navigation block.
 *
 * @param string $content Content of the menu.
 * @return string[] One for each place, in order. Empty where the label is the title of a page.
 */
function navigation_labels( $content ) {
	$labels = array();
	$blocks = parse_blocks( $content );
	while ( $blocks ) {
		$block  = array_shift( $blocks );
		$blocks = array_merge( $blocks, $block['innerBlocks'] );
		if ( ! in_array( $block['blockName'], array( 'core/navigation-link', 'core/navigation-submenu', 'core/home-link' ), true ) ) {
			continue;
		}
		$to = is_page_item( $block['attrs'] ) ? get_post_field( 'post_title', (int) $block['attrs']['id'], 'raw' ) : null;
		foreach ( array( 'label', 'title', 'description' ) as $name ) {
			$text     = isset( $block['attrs'][ $name ] ) ? (string) $block['attrs'][ $name ] : '';
			$labels[] = '' !== trim( $text ) && ! ( 'label' === $name && null !== $to && fingerprint( $text ) === fingerprint( $to ) ) ? $text : '';
		}
	}
	return $labels;
}

/**
 * Whether an item of the Navigation block leads to a post.
 *
 * @param array $attrs Its settings.
 * @return bool
 */
function is_page_item( array $attrs ) {
	return isset( $attrs['id'] ) && is_numeric( $attrs['id'] ) && ( isset( $attrs['kind'] ) ? 'post-type' === $attrs['kind'] : isset( $attrs['type'] ) && in_array( $attrs['type'], array( 'post', 'page' ), true ) );
}

/**
 * Name and tagline of the site in the language of the visit.
 *
 * @param string $text Text.
 * @return string
 */
function visit_site_text( $text ) {
	if ( ! is_translated_visit() || ! is_string( $text ) || '' === $text ) {
		return $text;
	}
	$own = text_in( wp_specialchars_decode( $text, ENT_QUOTES ), 'site' );
	return '' === $own ? $text : esc_html( $own ); // WordPress keeps them this way.
}

if ( is_active() ) {
	add_filter( 'option_blogname', __NAMESPACE__ . '\\visit_site_text' );
	add_filter( 'option_blogdescription', __NAMESPACE__ . '\\visit_site_text' );
	foreach ( array( 'blogname', 'blogdescription' ) as $openplug_translations_hook ) {
		add_action(
			'update_option_' . $openplug_translations_hook,
			static function ( $old, $new ) {
				carry_text( wp_specialchars_decode( (string) $old, ENT_QUOTES ), wp_specialchars_decode( (string) $new, ENT_QUOTES ), 'site' );
			},
			10,
			2
		);
	}
	unset( $openplug_translations_hook );
	add_action(
		'post_updated',
		static function ( $id, $now, $was ) {
			if ( 'nav_menu_item' === $now->post_type ) {
				foreach ( array( 'post_title', 'post_excerpt', 'post_content' ) as $name ) {
					carry_text( $was->$name, $now->$name, 'menu' );
				}
			} elseif ( 'wp_navigation' === $now->post_type && $now->post_content !== $was->post_content ) {
				$old = navigation_labels( $was->post_content );
				$new = navigation_labels( $now->post_content );
				foreach ( count( $old ) === count( $new ) ? $old : array() as $place => $label ) { // With an item more or less, nobody can say which is which.
					carry_text( $label, $new[ $place ], 'menu' );
				}
			}
		},
		10,
		3
	);
}

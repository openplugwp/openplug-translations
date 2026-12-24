<?php
/**
 * Answers to the other plugins of OpenPlugWP, and to whoever asks: which languages there are, in which one something is.
 *
 * The questions are in sdk/ui/language.php. Without us, nobody answers and the site has one language.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

if ( is_active() ) {
	add_filter(
		'openplug_languages',
		static function () {
			$names = array();
			foreach ( '' === visit_language() ? array_merge( array( main_language()['code'] ), array_keys( other_languages() ) ) : visible_languages() as $code ) {
				$names[ $code ] = language_name( (string) $code );
			}
			return $names;
		}
	);
	add_filter(
		'openplug_current_language',
		static function () {
			return visit_language();
		}
	);
	add_filter(
		'openplug_language_of',
		static function ( $language, $id, $kind = 'post' ) {
			if ( ! has_language( (int) $id, $kind ) ) {
				return '';
			}
			return language_of_object( (int) $id, 'term' === $kind ? 'term' : 'post' );
		},
		10,
		3
	);
	add_filter(
		'openplug_translations_of',
		static function ( $all, $id, $kind = 'post' ) {
			return has_language( (int) $id, $kind ) ? versions_of( (int) $id, 'term' === $kind ? 'term' : 'post' ) : array();
		},
		10,
		3
	);
	// A page kept ready for visitors has the links to its other versions, and the home of each language lists the posts.
	add_filter(
		'openplug_cache_related_urls',
		static function ( $urls, $post ) {
			if ( ! $post instanceof \WP_Post || ! has_language( $post->ID ) ) {
				return $urls;
			}
			$urls   = (array) $urls;
			$urls[] = home_of( post_language( $post->ID ) );
			foreach ( versions_of( $post->ID ) as $id ) {
				if ( 'publish' === get_post_status( $id ) ) {
					$urls[] = get_permalink( $id );
				}
			}
			return $urls;
		},
		10,
		2
	);
}

/**
 * Notes that the copies of pages kept by a cache are old. They are told once, at the end, whatever the number of changes.
 *
 * @param int|null $post Post whose other versions name it in the switcher and for search engines. 0: every page. Null: only to ask.
 * @return array{all:bool,posts:int[]}
 */
function old_copies( $post = null ) {
	static $old = array(
		'all'   => false,
		'posts' => array(),
	);
	if ( null !== $post ) {
		if ( ! $old['all'] && ! $old['posts'] ) {
			add_action( 'shutdown', __NAMESPACE__ . '\\clear_copies', 5 );
		}
		if ( $post ) {
			$old['posts'][ $post ] = $post;
		} else {
			$old['all'] = true;
		}
	}
	return $old;
}

/**
 * Tells the caches of the site what is old. Whatever cache there is: they listen to WordPress, or can be asked to
 * empty themselves.
 */
function clear_copies() {
	$old = old_copies();

	/**
	 * Filters whether we tell the caches of the site that pages have changed.
	 *
	 * @param bool $tell Whether to do it.
	 */
	if ( ! apply_filters( 'openplug_translations_clear_caches', true ) ) {
		return;
	}
	if ( ! $old['all'] ) {
		$done = array();
		foreach ( $old['posts'] as $id ) {
			foreach ( versions_of( $id ) as $version ) {
				$post = get_post( $version );
				if ( ! $post || $version === $id || isset( $done[ $version ] ) || 'publish' !== $post->post_status ) {
					continue; // The one that was saved has already told everybody.
				}
				$done[ $version ] = true;
				clean_post_cache( $post );
				/** This action is documented in wp-includes/post.php */
				do_action( 'transition_post_status', 'publish', 'publish', $post ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Of WordPress: the page changed and is still online.
			}
		}
		return;
	}
	if ( function_exists( 'OpenPlug\\Cache\\clear_soon' ) ) {
		\OpenPlug\Cache\clear_soon();
	}
	// Ways to say "everything is old", each checked before it is used.
	foreach ( array( 'rocket_clean_domain', 'w3tc_flush_posts', 'wp_cache_clear_cache', 'wpfc_clear_all_cache', 'wpo_cache_flush', 'sg_cachepress_purge_cache' ) as $function ) {
		if ( function_exists( $function ) ) {
			$function();
		}
	}
	foreach ( array( 'litespeed_purge_all', 'cache_enabler_clear_complete_cache', 'breeze_clear_all_cache', 'wphb_clear_page_cache', 'rt_nginx_helper_purge_all' ) as $hook ) {
		if ( has_action( $hook ) ) {
			do_action( $hook ); // phpcs:ignore WordPress.NamingConventions -- The name each of them listens to.
		}
	}

	/**
	 * Fires when something that every page shows has changed: a language, the switcher, or the label of a menu. For the
	 * caches we don't know, such as one of the server.
	 */
	do_action( 'openplug_translations_every_page_changed' );
}

// A language that appears or disappears, and the settings, change every page.
foreach ( array( 'update_option_openplug_translations', 'update_option_' . LANGUAGES ) as $openplug_translations_hook ) {
	add_action(
		$openplug_translations_hook,
		static function () {
			old_copies( 0 );
		},
		10,
		0
	);
}
unset( $openplug_translations_hook );
// So do the texts of the site: but nobody sees those of a language that is not online.
add_action(
	'openplug_translations_visibility',
	static function ( $code = '' ) {
		if ( '' === $code || is_public( (string) $code ) ) {
			old_copies( 0 );
		}
	}
);
add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		if ( $new !== $old && ( 'publish' === $new || 'publish' === $old ) && is_active() && has_language( $post->ID ) ) {
			$front = front_page();
			// Without its home, the switcher of a language leads somewhere else on every page.
			old_copies( $front && group_of( $post->ID )['original'] === $front ? 0 : (int) $post->ID );
		}
	},
	30,
	3
);
add_action(
	'post_updated',
	static function ( $id, $after, $before ) {
		if ( 'publish' === $after->post_status && ( $after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent ) && is_active() && has_language( $id ) ) {
			old_copies( (int) $id ); // Its address is written in the other versions.
		}
	},
	30,
	3
);

/**
 * Whether a post or a term is of a type that has a language.
 *
 * @param int    $id   ID.
 * @param string $kind post or term.
 * @return bool
 */
function has_language( $id, $kind = 'post' ) {
	if ( 'term' === $kind ) {
		$term = get_term( $id );
		return $term instanceof \WP_Term && in_array( $term->taxonomy, translatable_taxonomies(), true );
	}
	return in_array( get_post_type( $id ), translatable_types(), true );
}

/**
 * Texts that visitors read and that another plugin keeps, such as the message of a form or of a banner. They are
 * translated in "Texts of the site", with all the others, and stay where they are: each plugin keeps its own.
 *
 * A plugin of the suite has nothing to do for its settings with 'translate': they are read and written with its actions
 * get-settings and change-settings. For anything else it answers this filter. What it prints in the language of the
 * visit goes inside an element with data-openplug-own: we neither list it nor replace it.
 *
 * @param string $code Language to translate into.
 * @return array[] Slug of the plugin => name, url, texts and save, as in the filter.
 */
function texts_of_others( $code ) {
	/**
	 * Filters the texts that other plugins keep in more than one language.
	 *
	 * @param array[] $all  Slug of the plugin => name; url (where they are); capability (who can change them); texts: ID =>
	 *                      label, text (in the main language), translation, standard (true when an empty one is not to do,
	 *                      because the plugin has its own words in that language); save: gets ID => translation and the
	 *                      code, and answers true or a WP_Error.
	 * @param string  $code Language to translate into.
	 */
	$all = (array) apply_filters( 'openplug_texts', array(), $code );
	foreach ( (array) apply_filters( 'openplug_actions', array() ) as $slug => $plugin ) {
		if ( isset( $all[ $slug ] ) || ! isset( $plugin['actions']['get-settings'], $plugin['actions']['change-settings'] ) ) {
			continue;
		}
		$now   = Actions::run( $slug . '/get-settings', array() );
		$texts = array();
		foreach ( is_array( $now ) && isset( $now['settings'] ) ? $now['settings'] : array() as $item ) {
			if ( isset( $item['in_other_languages'][ $code ] ) && is_string( $item['value'] ) && is_string( $item['in_other_languages'][ $code ] ) ) {
				$texts[ $item['name'] ] = array(
					'label'       => '' === $item['group'] || $item['group'] === $item['title'] ? $item['title'] : $item['group'] . ': ' . $item['title'],
					'text'        => $item['value'],
					'translation' => $item['in_other_languages'][ $code ],
					'standard'    => $item['value'] === $item['default'],
				);
			}
		}
		if ( $texts ) {
			$all[ $slug ] = array(
				'name'  => $plugin['name'],
				'url'   => $plugin['url'],
				'texts' => $texts,
				'save'  => static function ( array $sent, $code ) use ( $slug ) {
					$done = Actions::run(
						$slug . '/change-settings',
						array(
							'language' => $code,
							'changes'  => $sent,
						)
					);
					return is_wp_error( $done ) ? $done : true;
				},
			);
		}
	}
	return array_filter(
		$all,
		static function ( $plugin ) {
			return is_array( $plugin ) && ! empty( $plugin['texts'] ) && isset( $plugin['save'] ) && is_callable( $plugin['save'] ) && ( empty( $plugin['capability'] ) || current_user_can( $plugin['capability'] ) );
		}
	);
}

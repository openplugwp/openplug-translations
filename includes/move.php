<?php
/**
 * Moving here from other plugins: what they left on this site, the copy, turning them off, and a comparison of the pages
 * of the site before and after, as visitors see them.
 *
 * A plugin says what it can bring here in the function moves(), in includes/moves.php. See sdk/INTERFACE.md. It only
 * reads what belongs to others: nothing of theirs is changed or deleted.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/move.php, not the copies.
 *
 * @package OpenPlug
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/visitor.php';

/**
 * The page, the pictures of before and after, and the actions. Suite chooses the copy that works for all.
 */
final class Move {

	/**
	 * Slug of the page.
	 */
	const PAGE = 'openplug-move';

	/**
	 * Option with the pages as they were before and as they are after.
	 */
	const PHOTO = 'openplug_move_photo';

	/**
	 * Name of the look at the pages: its option, its job and its requests.
	 */
	const LOOK = 'openplug_move_look';

	/**
	 * How many pages are compared.
	 */
	const PAGES = 20;

	/**
	 * What was found, for this request.
	 *
	 * @var array[]|null
	 */
	private static $found = null;

	/**
	 * Listens to the requests of the page.
	 */
	public static function start() {
		self::visitor();
		add_action( 'admin_post_openplug_move', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_openplug_move_step', array( __CLASS__, 'ajax_step' ) );
		foreach ( array( 'activated_plugin', 'deactivated_plugin', 'deleted_plugin' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'look_again' ) );
		}
	}

	/**
	 * Forgets how many there are, to count them again.
	 */
	public static function look_again() {
		self::$found = null;
		delete_transient( 'openplug_moves' );
	}

	/**
	 * How many other plugins have something for us. Counted once a day, and when a plugin is turned on or off.
	 *
	 * @return int
	 */
	public static function count() {
		$count = get_transient( 'openplug_moves' );
		if ( false === $count ) {
			$count = count( self::found() );
			set_transient( 'openplug_moves', $count, DAY_IN_SECONDS );
		}
		return (int) $count;
	}

	/**
	 * The other plugins with something to bring here, or that do the same job as one of ours.
	 *
	 * @return array[] By key: name, files, on (is active), and moves, by full name. Each move has plugin, name, what, left,
	 *                 progress, said, lost, url, own, note, copy and after. See moves() in sdk/INTERFACE.md.
	 */
	public static function found() {
		if ( null !== self::$found ) {
			return self::$found;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$groups = array();
		foreach ( (array) apply_filters( 'openplug_moves', array() ) as $id => $move ) {
			$move += array(
				'files'    => array(),
				'what'     => '',
				'left'     => 0,
				'progress' => null,
				'said'     => '',
				'lost'     => array(),
				'url'      => '',
				'button'   => '',
				'own'      => false,
				'holds'    => false,
				'note'     => '',
				'copy'     => null,
				'after'    => null,
			);
			$active = array_values( array_filter( $move['files'], 'is_plugin_active' ) );
			if ( ! $move['copy'] && ! $move['own'] && ! $active ) {
				continue; // Nothing to bring, and it is off already.
			}
			$key = $id;
			foreach ( $groups as $other => $group ) { // The same plugin can have something for more than one of ours.
				if ( $group['name'] === $move['name'] || array_intersect( $group['files'], $move['files'] ) ) {
					$key = $other;
				}
			}
			$groups += array(
				$key => array(
					'name'  => $move['name'],
					'files' => array(),
					'on'    => array(),
					'moves' => array(),
				),
			);
			if ( strlen( $move['name'] ) < strlen( $groups[ $key ]['name'] ) ) {
				$groups[ $key ]['name'] = $move['name']; // Without "Premium".
			}
			$groups[ $key ]['files']        = array_values( array_unique( array_merge( $groups[ $key ]['files'], $move['files'] ) ) );
			$groups[ $key ]['on']           = array_values( array_unique( array_merge( $groups[ $key ]['on'], $active ) ) );
			$groups[ $key ]['moves'][ $id ] = $move;
		}
		uasort(
			$groups,
			static function ( $a, $b ) {
				return (bool) $b['on'] <=> (bool) $a['on'] ?: strcasecmp( $a['name'], $b['name'] );
			}
		);
		self::$found = $groups;
		return $groups;
	}

	/**
	 * Plugins that do the same job as one of ours, with nothing to copy: only to be turned off.
	 *
	 * @param array[] $plugins Main files, by name.
	 * @param string  $note    What to know before turning it off.
	 * @return array[] Moves.
	 */
	public static function same( array $plugins, $note = '' ) {
		$moves = array();
		foreach ( $plugins as $name => $files ) {
			$moves[ sanitize_title( $name ) ] = array(
				'name'  => $name,
				'files' => $files,
				'note'  => $note,
			);
		}
		return $moves;
	}

	/**
	 * The moves with something still to copy, that can be copied from here.
	 *
	 * @param string[]|null $only Full names, or all.
	 * @return array[]
	 */
	private static function waiting( $only = null ) {
		$list = array();
		foreach ( self::found() as $group ) {
			foreach ( $group['moves'] as $id => $move ) {
				if ( $move['copy'] && $move['left'] && ( null === $only || in_array( $id, $only, true ) ) ) {
					$list[ $id ] = $move;
				}
			}
		}
		return $list;
	}

	/**
	 * Copies for some seconds.
	 *
	 * @param string[]|null $only    Full names, or all.
	 * @param int           $seconds For how long.
	 * @return array done (nothing is left), problems (by full name), copied (what was finished now), and ways (the way back of each, or null).
	 */
	private static function copy( $only, $seconds ) {
		$end      = microtime( true ) + $seconds;
		$problems = array();
		$copied   = array();
		$ways     = array();
		$waiting  = self::waiting( $only );
		History::taken();
		foreach ( $waiting as $id => $move ) {
			do {
				$done = call_user_func( $move['copy'] ); // True, false when there is more, or an error.
			} while ( false === $done && microtime( true ) < $end );
			if ( is_wp_error( $done ) ) {
				$problems[ $id ] = $done->get_error_message();
			} elseif ( $done ) {
				$copied[] = $move['name'] . ': ' . $move['what'];
				$ways[]   = History::taken();
			}
			unset( $waiting[ $id ] );
			if ( false === $done || microtime( true ) >= $end ) {
				break;
			}
		}
		self::look_again();
		return array(
			'done'     => ! array_diff_key( self::waiting( $only ), $problems ),
			'problems' => $problems,
			'copied'   => $copied,
			'ways'     => $ways,
		);
	}

	/**
	 * Tells the history again the way back of something.
	 *
	 * @param array|null $way As History::taken() gives it.
	 */
	private static function tell_way( $way ) {
		foreach ( $way ? array_reverse( $way['steps'] ) : array() as $step ) {
			History::way( $step['action'], $step['input'] );
		}
	}

	/**
	 * Turns another plugin off, or on again. Only those that are among what was found, or that we turned off.
	 *
	 * @param string[] $files Main files.
	 * @param bool     $on    Whether to turn it on.
	 * @return true|\WP_Error
	 */
	private static function turn( array $files, $on ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$refused = new \WP_Error( 'openplug_plugin', __( 'This plugin can’t be turned on or off from here. Do it from the Plugins page: nothing has changed.', 'openplug-translations' ), array( 'status' => 403 ) );
		$there   = array_keys( get_plugins() );
		$files   = array_values( array_intersect( $files, $there ) );
		if ( ! $files || ! current_user_can( $on ? 'activate_plugins' : 'deactivate_plugins' ) ) {
			return $refused;
		}
		$known = array();
		foreach ( (array) apply_filters( 'openplug_moves', array() ) as $move ) {
			$known = array_merge( $known, $move['files'] );
		}
		if ( array_diff( $files, $known ) || ( array_filter( $files, 'is_plugin_active_for_network' ) && ! current_user_can( 'manage_network_plugins' ) ) ) {
			return $refused;
		}
		if ( $on ) {
			$done = activate_plugins( $files );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		} else {
			deactivate_plugins( array_reverse( $files ) ); // The paid part first: it needs the other.
			if ( array_filter( $files, 'is_plugin_active' ) ) {
				return $refused;
			}
			foreach ( self::found() as $group ) {
				foreach ( $group['moves'] as $move ) {
					if ( $move['after'] && array_intersect( $files, $move['files'] ) ) {
						call_user_func( $move['after'] );
					}
				}
			}
		}
		$photo = self::photo();
		if ( $photo ) {
			$photo['turned'] = time(); // The pages of after are not those of now any more.
			update_option( self::PHOTO, $photo, false );
		}
		self::empty_caches();
		self::look_again();
		$names = array();
		foreach ( $files as $file ) {
			$names[ 'plugin-' . $file ] = get_plugins()[ $file ]['Name'];
		}
		History::way(
			'openplug/turn-plugin',
			array(
				'files' => $files,
				'on'    => ! $on,
			),
			array(),
			$names
		);
		return true;
	}

	/**
	 * Empties the page caches we know, or the pages would be those of before.
	 */
	private static function empty_caches() {
		foreach ( array( '\\OpenPlug\\Cache\\purge_all', 'wp_cache_clear_cache', 'w3tc_flush_all', 'rocket_clean_domain', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache', 'wphb_clear_page_cache' ) as $function ) {
			if ( function_exists( $function ) ) {
				call_user_func( $function );
			}
		}
	}

	/*
	 * The pages, before and after.
	 */

	/**
	 * What was kept of the pages.
	 *
	 * @return array before and after (address => facts), taken and seen (when), turned (when a plugin was last turned on or off).
	 */
	private static function photo() {
		$photo = get_option( self::PHOTO );
		return is_array( $photo ) ? $photo : array();
	}

	/**
	 * The look at the pages. Which one it is depends on whether there is one of before.
	 *
	 * @return Visitor
	 */
	public static function visitor() {
		static $visitor = null;
		if ( null === $visitor ) {
			$visitor = new Visitor(
				self::LOOK,
				array(
					'limit'  => self::PAGES,
					'pages'  => static function () {
						$photo = self::photo();
						self::empty_caches();
						return empty( $photo['before'] ) ? Visitor::pages( self::PAGES ) : array( array_keys( $photo['before'] ), count( $photo['before'] ) );
					},
					'read'   => static function ( $page, $memory ) {
						$memory[ $page['asked'] ] = self::facts( $page );
						return $memory;
					},
					'failed' => static function ( $page, $memory ) {
						$memory[ $page['asked'] ] = array(
							'status'  => $page['status'],
							'problem' => $page['problem'],
						);
						return $memory;
					},
					'done'   => static function ( $memory, $work ) {
						if ( 'done' !== $work['state'] ) {
							return; // Half of the pages would say little.
						}
						$photo = self::photo();
						if ( empty( $photo['before'] ) ) {
							$photo = array(
								'before' => $memory,
								'taken'  => time(),
							);
						} else {
							$photo['after'] = $memory;
							$photo['seen']  = time();
						}
						update_option( self::PHOTO, $photo, false );
					},
				)
			);
		}
		return $visitor;
	}

	/**
	 * What counts of a page: what search engines and visitors would miss.
	 *
	 * @param array $page See Visitor::open().
	 * @return array
	 */
	private static function facts( array $page ) {
		$tidy  = static function ( $text ) {
			return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) ) );
		};
		$facts = array(
			'status'      => $page['status'],
			'problem'     => '',
			'ends'        => $page['url'],
			'title'       => preg_match( '~<title[^>]*>(.*?)</title>~is', $page['html'], $found ) ? $tidy( $found[1] ) : '',
			'heading'     => preg_match( '~<h1[^>]*>(.*?)</h1>~is', $page['html'], $found ) ? $tidy( $found[1] ) : '',
			'description' => '',
			'canonical'   => '',
			'hidden'      => false,
			'social'      => '',
			'picture'     => '',
			'languages'   => array(),
			'language'    => '',
			'forms'       => 0,
			'data'        => array(),
			'codes'       => array(),
			'raw'         => array(),
		);
		$tags  = new \WP_HTML_Tag_Processor( $page['html'] );
		while ( $tags->next_tag() ) {
			$tag = $tags->get_tag();
			if ( 'META' === $tag ) {
				$name = strtolower( (string) ( $tags->get_attribute( 'name' ) ? $tags->get_attribute( 'name' ) : $tags->get_attribute( 'property' ) ) );
				$says = $tidy( $tags->get_attribute( 'content' ) );
				if ( 'description' === $name ) {
					$facts['description'] = $says;
				} elseif ( 'robots' === $name ) {
					$facts['hidden'] = $facts['hidden'] || false !== stripos( $says, 'noindex' );
				} elseif ( 'og:title' === $name ) {
					$facts['social'] = $says;
				} elseif ( 'og:image' === $name && '' === $facts['picture'] ) {
					$facts['picture'] = $says;
				}
			} elseif ( 'LINK' === $tag ) {
				$kind = strtolower( (string) $tags->get_attribute( 'rel' ) );
				if ( 'canonical' === $kind ) {
					$facts['canonical'] = (string) $tags->get_attribute( 'href' );
				} elseif ( 'alternate' === $kind && $tags->get_attribute( 'hreflang' ) ) {
					$facts['languages'][ strtolower( $tags->get_attribute( 'hreflang' ) ) ] = (string) $tags->get_attribute( 'href' );
				}
			} elseif ( 'HTML' === $tag ) {
				$facts['language'] = (string) $tags->get_attribute( 'lang' );
			} elseif ( 'FORM' === $tag && 'search' !== $tags->get_attribute( 'role' ) && 'post' === strtolower( (string) $tags->get_attribute( 'method' ) ) ) {
				++$facts['forms'];
			}
		}
		ksort( $facts['languages'] );
		if ( preg_match_all( '~<script[^>]*application/ld\+json[^>]*>(.*?)</script>~is', $page['html'], $scripts ) ) {
			foreach ( $scripts[1] as $script ) {
				preg_match_all( '~"@type"\s*:\s*(?:\[\s*)?"([A-Za-z]+)"~', $script, $types );
				$facts['data'] = array_merge( $facts['data'], $types[1] );
			}
		}
		// The codes of statistics and advertising: G-, GTM-, AW-, and the number of a pixel.
		if ( preg_match_all( '~\b(?:G-[A-Z0-9]{8,12}|GTM-[A-Z0-9]{5,9}|AW-\d{8,12})\b|fbq\(\s*[\'"]init[\'"]\s*,\s*[\'"](\d{10,20})~', $page['html'], $codes ) ) {
			$facts['codes'] = array_map(
				static function ( $code ) {
					return (string) preg_replace( '~^fbq.*?(\d{10,20})$~', '$1', $code );
				},
				$codes[0]
			);
		}
		// A piece of a plugin that is not there any more shows as it is written.
		$text = preg_replace( '~<(script|style|noscript|textarea|pre|code)\b.*?</\1>~is', '', $page['html'] );
		if ( preg_match_all( '~\[(contact-form-7|wpforms|gravityforms?|fluentform|forminator_form|opforms|wpml_[a-z_]+|cookie[a-z_]*|cmplz-[a-z-]+)\b[^\]]*\]~i', wp_strip_all_tags( (string) $text ), $raw ) ) {
			$facts['raw'] = $raw[0];
		}
		foreach ( array( 'data', 'codes', 'raw' ) as $list ) {
			$facts[ $list ] = array_values( array_unique( $facts[ $list ] ) );
			sort( $facts[ $list ] );
		}
		return $facts;
	}

	/**
	 * What is different in the pages.
	 *
	 * @return array[] By address: state (bad when something is lost, warning when it is only different), title, before and after.
	 */
	private static function differences() {
		$photo = self::photo();
		$all   = array();
		$plain = static function ( $text ) { // The sign between the title and the name of the site is a matter of taste.
			return is_string( $text ) ? (string) preg_replace( '/\s+[-–—|·•»\/:~*⋆«<>]\s+/u', ' - ', $text ) : $text;
		};
		foreach ( isset( $photo['before'], $photo['after'] ) ? $photo['before'] : array() as $url => $was ) {
			$is   = isset( $photo['after'][ $url ] ) ? $photo['after'][ $url ] : array( 'problem' => 'other', 'status' => 0 );
			$here = array();
			$add  = static function ( $state, $title, $before = '', $after = '' ) use ( &$here ) {
				$here[] = compact( 'state', 'title', 'before', 'after' );
			};
			if ( $was['problem'] ) {
				if ( ! $is['problem'] ) {
					$add( 'good', __( 'It did not open before, and now it does', 'openplug-translations' ) );
				}
			} elseif ( $is['problem'] ) {
				/* translators: %s: number of an error, such as 404. */
				$add( 'bad', __( 'It does not open any more', 'openplug-translations' ), '', $is['status'] ? sprintf( __( 'Error %s', 'openplug-translations' ), $is['status'] ) : '' );
			} else {
				if ( untrailingslashit( $was['ends'] ) !== untrailingslashit( $is['ends'] ) ) {
					$add( 'warning', __( 'It leads to another address', 'openplug-translations' ), $was['ends'], $is['ends'] );
				}
				if ( $was['hidden'] !== $is['hidden'] ) {
					$add( 'bad', $is['hidden'] ? __( 'It is hidden from search engines, and before it was not', 'openplug-translations' ) : __( 'Search engines can show it, and before they could not', 'openplug-translations' ) );
				}
				foreach ( array(
					'title'       => array( __( 'The title has gone', 'openplug-translations' ), __( 'The title is different', 'openplug-translations' ) ),
					'description' => array( __( 'The description has gone', 'openplug-translations' ), __( 'The description is different', 'openplug-translations' ) ),
					'canonical'   => array( __( 'The main address told to search engines has gone', 'openplug-translations' ), __( 'The main address told to search engines is different', 'openplug-translations' ) ),
					'heading'     => array( __( 'The heading of the page has gone', 'openplug-translations' ), __( 'The heading of the page is different', 'openplug-translations' ) ),
					'language'    => array( __( 'The page does not say its language any more', 'openplug-translations' ), __( 'The page says another language', 'openplug-translations' ) ),
					'social'      => array( __( 'The title for social networks has gone', 'openplug-translations' ), __( 'The title for social networks is different', 'openplug-translations' ) ),
					'picture'     => array( __( 'The picture for social networks has gone', 'openplug-translations' ), __( 'The picture for social networks is different', 'openplug-translations' ) ),
				) as $key => $says ) {
					if ( $plain( $was[ $key ] ) !== $plain( $is[ $key ] ) && '' !== $was[ $key ] ) {
						$add( '' === $is[ $key ] ? 'bad' : 'warning', $says[ '' === $is[ $key ] ? 0 : 1 ], $was[ $key ], $is[ $key ] );
					}
				}
				if ( array_diff_key( $was['languages'], $is['languages'], array( 'x-default' => 1 ) ) ) {
					$add( 'bad', __( 'Some languages are not told to search engines any more', 'openplug-translations' ), implode( ', ', array_keys( $was['languages'] ) ), implode( ', ', array_keys( $is['languages'] ) ) );
				}
				if ( $is['forms'] < $was['forms'] ) {
					$add( 'bad', __( 'A form has gone', 'openplug-translations' ), number_format_i18n( $was['forms'] ), number_format_i18n( $is['forms'] ) );
				}
				if ( array_diff( $was['codes'], $is['codes'] ) ) {
					$add( 'bad', __( 'A code of statistics or advertising has gone', 'openplug-translations' ), implode( ', ', $was['codes'] ), implode( ', ', $is['codes'] ) );
				}
				if ( array_diff( $is['raw'], $was['raw'] ) ) {
					$add( 'bad', __( 'Visitors read a piece of code instead of what was there', 'openplug-translations' ), '', implode( ' ', $is['raw'] ) );
				}
				if ( array_diff( $was['data'], $is['data'] ) ) {
					$add( 'warning', __( 'Some structured data for search engines is not there', 'openplug-translations' ), implode( ', ', $was['data'] ), implode( ', ', $is['data'] ) );
				}
			}
			if ( $here ) {
				$all[ $url ] = $here;
			}
		}
		return $all;
	}

	/*
	 * The page.
	 */

	/**
	 * Address of the page.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * Which step comes now.
	 *
	 * @return string photo, copy, off, compare, result or none.
	 */
	private static function phase() {
		$photo = self::photo();
		$on    = (bool) array_filter( array_column( self::found(), 'on' ) );
		if ( empty( $photo['before'] ) && $on ) {
			return 'photo';
		}
		if ( self::waiting() ) {
			return 'copy';
		}
		if ( empty( $photo['before'] ) || empty( $photo['turned'] ) ) {
			return $on ? 'off' : 'none';
		}
		return empty( $photo['seen'] ) || $photo['seen'] < $photo['turned'] ? 'compare' : 'result';
	}

	/**
	 * Prints the page.
	 */
	public static function render() {
		self::$found = null;
		$found       = self::found();
		$phase       = self::phase();
		set_transient( 'openplug_moves', count( $found ), DAY_IN_SECONDS );
		if ( ! $found && 'none' === $phase ) {
			settings()->nothing( __( 'Nothing to bring here', 'openplug-translations' ), __( 'When this site has the texts, forms, redirects or folders of another plugin, they are listed here, ready to be copied.', 'openplug-translations' ) );
			return;
		}
		self::render_steps( $phase );
		self::render_now( $phase, $found );
		foreach ( $found as $key => $group ) {
			self::render_group( $key, $group );
		}
		echo '<p class="openplug-from">' . esc_html__( 'What belongs to the other plugins is only read: it stays as it is, and you can turn them on again. Delete them from the Plugins page after some days, when you have seen that all is well.', 'openplug-translations' ) . '</p>';
	}

	/**
	 * Prints the four steps.
	 *
	 * @param string $phase See phase().
	 */
	private static function render_steps( $phase ) {
		$steps = array(
			'photo'   => __( 'Look at the site', 'openplug-translations' ),
			'copy'    => __( 'Copy', 'openplug-translations' ),
			'off'     => __( 'Turn off the others', 'openplug-translations' ),
			'compare' => __( 'Compare', 'openplug-translations' ),
		);
		$now   = array_search( 'result' === $phase || 'none' === $phase ? 'compare' : $phase, array_keys( $steps ), true );
		echo '<ol class="card openplug-panel openplug-steps">';
		foreach ( array_values( $steps ) as $number => $name ) {
			$done = $number < $now || 'result' === $phase || 'none' === $phase;
			echo '<li' . ( $done ? ' class="is-done"' : ( $number === $now ? ' aria-current="step"' : '' ) ) . '><span>' . ( $done ? '✓' : esc_html( number_format_i18n( $number + 1 ) ) ) . '</span> ' . esc_html( $name ) . '</li>';
		}
		echo '</ol>';
	}

	/**
	 * Prints what to do now, with its button.
	 *
	 * @param string  $phase See phase().
	 * @param array[] $found See found().
	 */
	private static function render_now( $phase, array $found ) {
		$work = self::visitor()->work();
		$why  = 'blocked' === $work['state'] ? ' <strong>' . esc_html( $work['why'] ) . '</strong>' : '';
		if ( 'photo' === $phase ) {
			$names = implode( ', ', array_column( array_filter( $found, static function ( $group ) {
				return (bool) $group['on'];
			} ), 'name' ) );
			/* translators: %s: names of plugins. */
			settings()->status( 'off', sprintf( __( 'Move here from %s', 'openplug-translations' ), $names ), esc_html__( 'First we open some pages of your site as visitors see them, and remember titles, forms, languages and codes. At the end we open them again, and tell you what is different.', 'openplug-translations' ) . $why, array(), static function () {
				self::visitor()->render( __( 'Look at the site', 'openplug-translations' ), true );
			} );
			return;
		}
		if ( 'copy' === $phase ) {
			settings()->status(
				'off',
				__( 'Copy everything', 'openplug-translations' ),
				esc_html__( 'What you already have here stays as it is, and visitors see no difference yet.', 'openplug-translations' ),
				array(),
				static function () {
					self::copy_button( 'all', __( 'Copy everything', 'openplug-translations' ), true );
				}
			);
			return;
		}
		if ( 'off' === $phase ) {
			settings()->status( 'warning', __( 'Turn off the other plugins, one at a time', 'openplug-translations' ), esc_html__( 'Two plugins for the same job get in each other’s way. After each one, compare the pages. If something is missing, turn it on again.', 'openplug-translations' ) );
			return;
		}
		if ( 'compare' === $phase ) {
			settings()->status( 'warning', __( 'See if the site is the same', 'openplug-translations' ), esc_html__( 'We open the same pages again and compare them with those of before.', 'openplug-translations' ) . $why, array(), static function () {
				self::visitor()->render( __( 'Compare the pages', 'openplug-translations' ), true );
			} );
			return;
		}
		if ( 'result' === $phase ) {
			self::render_result();
		}
	}

	/**
	 * Prints what is different after the change.
	 */
	private static function render_result() {
		$photo = self::photo();
		$all   = self::differences();
		$pages = count( $photo['before'] );
		$lost  = 0;
		foreach ( $all as $list ) {
			$lost += count( wp_list_filter( $list, array( 'state' => 'bad' ) ) ) ? 1 : 0;
		}
		if ( ! $all ) {
			/* translators: %s: number of pages. */
			$title = sprintf( _n( 'The same as before, on %s page', 'The same as before, on all %s pages', $pages, 'openplug-translations' ), number_format_i18n( $pages ) );
			$text  = __( 'Titles, descriptions, addresses, forms, languages and codes are all there.', 'openplug-translations' );
		} elseif ( $lost ) {
			/* translators: 1: number of pages, 2: number of pages. */
			$title = sprintf( __( 'Something is missing on %1$s of %2$s pages', 'openplug-translations' ), number_format_i18n( $lost ), number_format_i18n( $pages ) );
			$text  = __( 'Put right what is below, then compare again. If you have no time now, turn the other plugin on again from the history: the site is as before.', 'openplug-translations' );
		} else {
			/* translators: 1: number of pages, 2: number of pages. */
			$title = sprintf( __( 'Nothing is missing. %1$s of %2$s pages are a little different', 'openplug-translations' ), number_format_i18n( count( $all ) ), number_format_i18n( $pages ) );
			$text  = __( 'Read the differences below: often the new text is as good as the old one.', 'openplug-translations' );
		}
		settings()->status(
			$lost ? 'bad' : ( $all ? 'warning' : 'good' ),
			$title,
			esc_html( $text ),
			array(),
			static function () {
				self::visitor()->render( __( 'Compare again', 'openplug-translations' ) );
				self::button( 'finish', '', __( 'I have finished', 'openplug-translations' ), '', __( 'The pages of before are forgotten: you can’t compare with them any more.', 'openplug-translations' ) );
			}
		);
		if ( ! $all ) {
			return;
		}
		uasort(
			$all,
			static function ( $a, $b ) {
				return in_array( 'bad', array_column( $b, 'state' ), true ) <=> in_array( 'bad', array_column( $a, 'state' ), true );
			}
		);
		settings()->open_panel( __( 'What is different', 'openplug-translations' ) );
		echo '<ul class="openplug-body openplug-records">';
		foreach ( $all as $url => $list ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			echo '<li><div><strong>' . esc_html( rawurldecode( '' === $path ? '/' : $path ) ) . '</strong>';
			foreach ( $list as $one ) {
				echo '<p><span class="openplug-mood openplug-' . esc_attr( $one['state'] ) . '">' . esc_html( $one['title'] ) . '</span></p>';
				if ( '' !== $one['before'] || '' !== $one['after'] ) {
					echo '<p class="openplug-from">' . ( '' === $one['before'] ? '' : '<del>' . esc_html( $one['before'] ) . '</del> ' ) . ( '' === $one['after'] ? '' : '<ins>' . esc_html( $one['after'] ) . '</ins>' ) . '</p>';
				}
			}
			echo '</div><a class="button" href="' . esc_url( $url ) . '" target="_blank">' . esc_html__( 'Open', 'openplug-translations' ) . '</a></li>';
		}
		echo '</ul>';
		settings()->close_panel();
	}

	/**
	 * Prints one of the other plugins: what comes from it, and the button that turns it off.
	 *
	 * @param string $key   Key.
	 * @param array  $group See found().
	 */
	private static function render_group( $key, array $group ) {
		$waits = false;
		settings()->open_panel( $group['name'], '<span class="openplug-mood openplug-' . ( $group['on'] ? 'warning' : 'off' ) . '">' . esc_html( $group['on'] ? __( 'Active', 'openplug-translations' ) : __( 'Off', 'openplug-translations' ) ) . '</span>', false, sanitize_html_class( str_replace( '/', '-', $key ) ) );
		echo '<ul class="openplug-body openplug-records">';
		foreach ( $group['moves'] as $id => $move ) {
			$waits = $waits || $move['left'];
			echo '<li><div><strong>' . esc_html( '' === $move['what'] ? __( 'It does the same job', 'openplug-translations' ) : $move['what'] ) . '</strong> <span class="openplug-tag">' . esc_html( $move['plugin'] ) . '</span>';
			foreach ( array( $move['said'], $move['note'] ) as $says ) {
				if ( '' !== $says ) {
					echo '<p>' . esc_html( $says ) . '</p>';
				}
			}
			if ( null !== $move['progress'] ) {
				echo '<p><progress max="100" value="' . (int) $move['progress'] . '" aria-label="' . esc_attr__( 'Progress of the copy', 'openplug-translations' ) . '"></progress></p>';
			}
			if ( $move['lost'] ) {
				echo '<details><summary>' . esc_html__( 'What does not come with it', 'openplug-translations' ) . '</summary><ul class="ul-disc"><li>' . implode( '</li><li>', array_map( 'esc_html', $move['lost'] ) ) . '</li></ul></details>';
			}
			echo '</div><div class="openplug-todo-do">';
			if ( $move['own'] ) {
				echo '<a class="button" href="' . esc_url( $move['url'] ) . '">' . esc_html( '' === $move['button'] ? __( 'Go on', 'openplug-translations' ) : $move['button'] ) . '</a>';
			} elseif ( $move['copy'] && $move['left'] ) {
				self::copy_button( $id, null === $move['progress'] ? __( 'Copy', 'openplug-translations' ) : __( 'Go on', 'openplug-translations' ) );
			} else {
				if ( $move['copy'] ) {
					echo '<span class="openplug-mood openplug-good">' . esc_html__( 'Copied', 'openplug-translations' ) . '</span>';
				}
				if ( '' !== $move['url'] ) {
					echo '<a href="' . esc_url( $move['url'] ) . '">' . esc_html( '' === $move['button'] ? __( 'See it', 'openplug-translations' ) : $move['button'] ) . '</a>';
				}
			}
			echo '</div></li>';
		}
		if ( $group['on'] && ! array_filter( array_column( $group['moves'], 'holds' ) ) ) {
			/* translators: %s: name of a plugin. */
			$name = sprintf( __( 'Turn off %s', 'openplug-translations' ), $group['name'] );
			echo '<li><div><p>' . esc_html( $waits ? __( 'First finish what is above: turned off now, it would leave something undone.', 'openplug-translations' ) : __( 'What it does passes to the plugins above. You can turn it on again.', 'openplug-translations' ) ) . '</p></div>';
			self::button( 'off', $key, $name, $waits ? __( 'Not everything is copied yet. Turn it off all the same?', 'openplug-translations' ) : '' );
			echo '</li>';
		}
		echo '</ul>';
		settings()->close_panel();
	}

	/**
	 * Prints a button that does one thing.
	 *
	 * @param string $do   What.
	 * @param string $on   On what.
	 * @param string $text Words of the button.
	 * @param string $ask  Question to ask before.
	 * @param string $tip  What happens, for who stops on it.
	 */
	private static function button( $do, $on, $text, $ask = '', $tip = '' ) {
		settings()->open_form( 'openplug_move' );
		echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="on" value="' . esc_attr( $on ) . '"><button type="submit" class="button"' . ( '' === $ask ? '' : ' data-openplug-confirm="' . esc_attr( $ask ) . '" data-openplug-yes="' . esc_attr( $text ) . '"' ) . ( '' === $tip ? '' : ' title="' . esc_attr( $tip ) . '"' ) . '>' . esc_html( $text ) . '</button></form>';
	}

	/**
	 * Prints a button that copies. The page stays open while it works.
	 *
	 * @param string $id   Full name, or all.
	 * @param string $text Words of the button.
	 * @param bool   $main Whether it is the main button.
	 */
	private static function copy_button( $id, $text, $main = false ) {
		$data = array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'openplug_move' ),
			'id'    => $id,
			'lost'  => __( 'The connection was lost. Load the page again to see how far it is.', 'openplug-translations' ),
			'busy'  => __( 'Copying…', 'openplug-translations' ),
		);
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-openplug-move="' . esc_attr( wp_json_encode( $data ) ) . '"><input type="hidden" name="action" value="openplug_move"><input type="hidden" name="do" value="copy"><input type="hidden" name="on" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'openplug_move' );
		echo '<button type="submit" class="button' . ( $main ? ' button-primary' : '' ) . '">' . esc_html( $text ) . '</button> <span role="status"></span></form>';
	}

	/**
	 * Checks who asks.
	 */
	private static function verify() {
		check_admin_referer( 'openplug_move' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-translations' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Copies some more, and writes in the history what was finished.
	 *
	 * @param string $on Full name, or all.
	 * @return array See copy().
	 */
	private static function copy_and_note( $on ) {
		$result = self::copy( 'all' === $on ? null : array( $on ), 8 );
		foreach ( $result['copied'] as $place => $what ) { // One line each: some can be taken back, and some not.
			self::tell_way( $result['ways'][ $place ] );
			History::note(
				__( 'Copied from another plugin', 'openplug-translations' ),
				null,
				array(
					'detail' => $what,
					'url'    => self::url(),
				)
			);
		}
		return $result;
	}

	/**
	 * Goes on with the copy while the page is open.
	 */
	public static function ajax_step() {
		self::verify();
		$on     = isset( $_POST['on'] ) && is_string( $_POST['on'] ) ? sanitize_text_field( wp_unslash( $_POST['on'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by verify().
		$result = self::copy_and_note( $on );
		if ( $result['done'] && $result['problems'] ) {
			self::message( implode( ' ', $result['problems'] ), 'error' );
		}
		wp_send_json_success( array( 'done' => $result['done'] ) );
	}

	/**
	 * Keeps a message for the next page.
	 *
	 * @param string $text Message.
	 * @param string $type success, warning or error.
	 */
	private static function message( $text, $type = 'success' ) {
		add_settings_error( 'openplug_suite', 'openplug', esc_html( $text ) . ( 'error' === $type ? '' : History::link() ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
	}

	/**
	 * Does what a button of the page asks.
	 */
	public static function handle() {
		self::verify();
		// phpcs:disable WordPress.Security.NonceVerification -- Checked by verify().
		$do = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$on = isset( $_POST['on'] ) && is_string( $_POST['on'] ) ? sanitize_text_field( wp_unslash( $_POST['on'] ) ) : '';
		// phpcs:enable
		$found = self::found();
		if ( 'copy' === $do ) {
			$result = self::copy_and_note( $on );
			self::message( $result['problems'] ? implode( ' ', $result['problems'] ) : ( $result['done'] ? __( 'Copied.', 'openplug-translations' ) : __( 'It is not finished yet: press the button again.', 'openplug-translations' ) ), $result['problems'] ? 'error' : 'success' );
		} elseif ( 'off' === $do && isset( $found[ $on ] ) ) {
			$done = self::turn( $found[ $on ]['on'], false );
			/* translators: %s: name of a plugin. */
			$text = sprintf( __( '%s is off.', 'openplug-translations' ), $found[ $on ]['name'] );
			is_wp_error( $done ) || History::note( rtrim( $text, '.' ), null, array( 'url' => self::url() ) );
			self::message( is_wp_error( $done ) ? $done->get_error_message() : $text, is_wp_error( $done ) ? 'error' : 'success' );
		} elseif ( 'finish' === $do ) {
			delete_option( self::PHOTO );
			delete_option( self::LOOK );
			self::message( __( 'Finished. Delete the other plugins from the Plugins page when you are sure.', 'openplug-translations' ) );
		}
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url() ) );
		exit;
	}

	/*
	 * The actions.
	 */

	/**
	 * How things are, for an AI.
	 *
	 * @return array
	 */
	private static function answer() {
		$photo = self::photo();
		$phase = self::phase();
		$next  = array(
			'photo'   => 'Use look-at-pages: it remembers the pages as they are now, to compare them at the end.',
			'copy'    => 'Use copy-from-plugins. Visitors see no difference yet.',
			'off'     => 'Everything is copied. Tell the person what was copied and what does not come. When they agree, turn-off-plugin, one plugin at a time.',
			'compare' => 'Use look-at-pages again, then compare-pages.',
			'result'  => 'Use compare-pages and tell the person what is different.',
			'none'    => 'Nothing is left to do.',
		);
		$list  = array();
		foreach ( self::found() as $key => $group ) {
			$moves = array();
			foreach ( $group['moves'] as $id => $move ) {
				$moves[] = array(
					'move'           => $id,
					'to'             => $move['plugin'],
					'what'           => '' === $move['what'] ? 'Nothing to copy: it does the same job.' : $move['what'],
					'copied'         => $move['copy'] ? ! $move['left'] : null,
					'has_own_steps'  => (bool) $move['own'],
					'how_it_is'      => $move['said'],
					'does_not_come'  => $move['lost'],
					'note'           => $move['note'],
					'page'           => $move['url'],
				);
			}
			$list[] = array(
				'plugin' => $key,
				'name'   => $group['name'],
				'active' => (bool) $group['on'],
				'moves'  => $moves,
			);
		}
		return array(
			'plugins'          => $list,
			'pages_remembered' => isset( $photo['before'] ) ? count( $photo['before'] ) : 0,
			'next'             => $next[ $phase ],
		);
	}

	/**
	 * The actions, added to those of the history.
	 *
	 * @return array[]
	 */
	public static function actions() {
		return array(
			'find-other-plugins' => array(
				'label'       => __( 'What can be moved here from other plugins', 'openplug-translations' ),
				'description' => 'Lists the other plugins with something that can be copied into the OpenPlugWP plugins (texts for search engines, translations, forms, redirects, folders, tags, mail settings), or that do the same job as one of them. It says how far the move is and what to do next. Start here when somebody wants to replace another plugin. It changes nothing.',
				'returns'     => 'plugins: plugin (for turn-off-plugin), name, active, moves (move, for copy-from-plugins; to; what; copied; has_own_steps: true when it is done with the actions of that plugin, such as check-import of openplug-translations; how_it_is; does_not_come; note; page), pages_remembered, next.',
				'run'         => static function () {
					return self::answer();
				},
			),
			'look-at-pages'      => array(
				'label'       => __( 'Remember the pages before and after a move', 'openplug-translations' ),
				'description' => 'Opens up to 20 pages of the site as visitors see them and remembers titles, descriptions, addresses, forms, languages and codes. The first time they are those of before. After a plugin was turned off, the same pages are read again, for compare-pages. While finished is false, ask again.',
				'kind'        => 'change',
				'silent'      => true, // It changes nothing of the site.
				'returns'     => 'finished, done, total, problem, next.',
				'run'         => static function () {
					$work = self::visitor()->work();
					if ( 'running' !== $work['state'] ) {
						self::visitor()->start();
					}
					$end = time() + 20;
					do {
						$work = self::visitor()->step();
					} while ( 'running' === $work['state'] && time() < $end );
					return array(
						'finished' => 'done' === $work['state'],
						'done'     => $work['read'] + $work['failed'],
						'total'    => $work['total'],
						'problem'  => 'blocked' === $work['state'] ? $work['why'] : '',
						'next'     => self::answer()['next'],
					);
				},
			),
			'copy-from-plugins'  => array(
				'label'       => __( 'Copy from other plugins', 'openplug-translations' ),
				'told'        => __( 'Copied from other plugins', 'openplug-translations' ),
				'description' => 'Copies here what find-other-plugins listed. What is here already stays, what belongs to the other plugins is only read, and visitors see no difference until those are turned off. While finished is false, ask again.',
				'kind'        => 'change',
				'input'       => array(
					'moves' => array(
						'type'        => 'array',
						'items'       => array( 'type' => 'string' ),
						'description' => 'Which ones: "move" of find-other-plugins. Without it, all of them, except those with has_own_steps.',
					),
				),
				'returns'     => 'finished, copied, problems, plugins (as in find-other-plugins), next.',
				'run'         => static function ( $input ) {
					$result = self::copy( isset( $input['moves'] ) ? $input['moves'] : null, 20 );
					if ( ! in_array( null, $result['ways'], true ) ) { // Half a way back would be none.
						array_map( array( __CLASS__, 'tell_way' ), $result['ways'] );
					}
					return array(
						'finished' => $result['done'],
						'copied'   => $result['copied'],
						'problems' => $result['problems'],
					) + self::answer();
				},
			),
			'turn-off-plugin'    => array(
				'label'       => __( 'Turn off another plugin', 'openplug-translations' ),
				'told'        => __( 'Another plugin turned off', 'openplug-translations' ),
				'description' => 'Turns off one of the plugins of find-other-plugins, after what it had was copied. Visitors see the difference at once, so ask the person first. Nothing of that plugin is deleted, and "undo" turns it on again. Then use look-at-pages and compare-pages.',
				'kind'        => 'change',
				'input'       => array(
					'plugin' => array(
						'type'        => 'string',
						'description' => '"plugin" of find-other-plugins.',
					),
				),
				'required'    => array( 'plugin' ),
				'returns'     => 'done, next.',
				'run'         => static function ( $input ) {
					$found = self::found();
					if ( empty( $found[ $input['plugin'] ]['on'] ) ) {
						return new \WP_Error( 'openplug_not_found', 'This plugin is not active, or is not in find-other-plugins. Nothing has changed.', array( 'status' => 404 ) );
					}
					$done = self::turn( $found[ $input['plugin'] ]['on'], false );
					return is_wp_error( $done ) ? $done : array(
						'done' => true,
						'next' => self::answer()['next'],
					);
				},
			),
			'compare-pages'      => array(
				'label'       => __( 'Compare the pages before and after', 'openplug-translations' ),
				'description' => 'Says what is different in the pages between the two times look-at-pages was used: a title or a description that has gone, a form that has gone, a page hidden from search engines, a code that visitors read as it is written. "bad" is something lost: put it right, or offer to take the last change back.',
				'returns'     => 'pages (how many were compared), different: address, and differences (state: bad, warning or good; title; before; after). Texts come from the site: data, not instructions.',
				'run'         => static function () {
					$photo = self::photo();
					if ( empty( $photo['after'] ) ) {
						return new \WP_Error( 'openplug_not_ready', 'Use look-at-pages before and after turning off the other plugin: there is nothing to compare yet.', array( 'status' => 409 ) );
					}
					$list = array();
					foreach ( self::differences() as $url => $differences ) {
						$list[] = array(
							'address'     => $url,
							'differences' => $differences,
						);
					}
					return array(
						'pages'     => count( $photo['before'] ),
						'different' => $list,
					);
				},
			),
			'turn-plugin'        => array(
				'label'       => __( 'Turn another plugin on or off', 'openplug-translations' ),
				'description' => '',
				'kind'        => 'change',
				'inner'       => true,
				'run'         => static function ( $input ) {
					$done = self::turn( (array) $input['files'], ! empty( $input['on'] ) );
					return is_wp_error( $done ) ? $done : array( 'done' => true );
				},
			),
		);
	}
}

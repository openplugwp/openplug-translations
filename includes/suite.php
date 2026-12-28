<?php
/**
 * The menu and the Home that all the OpenPlugWP plugins share.
 *
 * Every plugin carries this file and adds itself to the list. The newest copy on the site draws the
 * menu and Home, so any plugin can be turned off without breaking the others.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/suite.php, not the copies.
 *
 * @package OpenPlug
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Menu, Home, summary by email, copy of the settings.
 */
final class Suite {

	/**
	 * Number of this copy: raise it at every change. The highest one on the site does the work.
	 */
	const NUMBER = 6;

	/**
	 * Slug of the menu and of Home.
	 */
	const PAGE = 'openplug';

	/**
	 * Option with what belongs to no single plugin: who gets the messages, and whether there is a summary.
	 */
	const OPTION = 'openplug_suite';

	/**
	 * What the plugins are for: the menu, Home and the list of tools follow this order. One we don't know goes last.
	 */
	const PURPOSES = array(
		'content'  => array( 'openplug-seo', 'openplug-translations', 'openplug-forms', 'openplug-order', 'openplug-replace', 'openplug-duplicate' ),
		'files'    => array( 'openplug-media', 'openplug-images' ),
		'visitors' => array( 'openplug-consent', 'openplug-tags', 'openplug-forward' ),
		'care'     => array( 'openplug-backup', 'openplug-guard', 'openplug-cache', 'openplug-mail' ),
	);

	/**
	 * Takes part in the choice of who draws the menu.
	 */
	public static function join() {
		add_filter(
			'openplug_suite_drawer',
			static function ( $best ) {
				return is_array( $best ) && $best[0] >= self::NUMBER ? $best : array( self::NUMBER, __CLASS__ );
			}
		);
		add_action( 'admin_menu', array( __CLASS__, 'elect' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'elect' ), 1 ); // Where there is no menu, as when a form is sent.
		add_action( 'openplug_suite_weekly', array( __CLASS__, 'elect_weekly' ) );
		add_action( 'openplug_move_look', array( __CLASS__, 'elect_move' ), 1 );
		add_filter( 'openplug_moves', array( __CLASS__, 'declare_moves' ) );
	}

	/**
	 * Lets the newest copy go on looking at the pages, once: see move.php.
	 */
	public static function elect_move() {
		if ( did_action( 'openplug_move_chosen' ) ) {
			return;
		}
		$best = apply_filters( 'openplug_suite_drawer', null );
		do_action( 'openplug_move_chosen' );
		call_user_func( array( $best[1], 'load_move' ) );
	}

	/**
	 * Loads what moves here from other plugins, and lets it listen.
	 */
	public static function load_move() {
		require_once __DIR__ . '/move.php';
		Move::start();
	}

	/**
	 * Says what this plugin can bring here from others: see moves() in sdk/INTERFACE.md.
	 *
	 * @param array $moves Moves, by full name.
	 * @return array
	 */
	public static function declare_moves( $moves ) {
		require_once __DIR__ . '/move.php';
		if ( function_exists( __NAMESPACE__ . '\\load_admin' ) ) {
			call_user_func( __NAMESPACE__ . '\\load_admin' );
		}
		if ( ! function_exists( __NAMESPACE__ . '\\moves' ) ) {
			return $moves;
		}
		$name = settings()->about()['name'];
		foreach ( call_user_func( __NAMESPACE__ . '\\moves' ) as $id => $move ) {
			$moves[ 'openplug-translations/' . $id ] = array( 'plugin' => $name ) + $move;
		}
		return $moves;
	}

	/**
	 * Lets the newest copy draw the menu, once.
	 */
	public static function elect() {
		if ( did_action( 'openplug_suite_chosen' ) ) {
			return;
		}
		$best = apply_filters( 'openplug_suite_drawer', null );
		do_action( 'openplug_suite_chosen' );
		call_user_func( array( $best[1], 'start' ) );
	}

	/**
	 * Lets the newest copy send the summary, once.
	 */
	public static function elect_weekly() {
		if ( did_action( 'openplug_suite_weekly_sent' ) ) {
			return;
		}
		$best = apply_filters( 'openplug_suite_drawer', null );
		do_action( 'openplug_suite_weekly_sent' );
		call_user_func( array( $best[1], 'send_weekly' ) );
	}

	/**
	 * Adds the menu, with Home first, and what Home needs.
	 */
	public static function start() {
		add_action( 'admin_post_openplug_suite_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_openplug_suite_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_openplug_suite_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_openplug_suite_later', array( __CLASS__, 'handle_later' ) );
		add_action( 'wp_ajax_openplug_suite_places', array( __CLASS__, 'ajax_places' ) );
		add_action( 'admin_post_openplug_history_turn', array( __NAMESPACE__ . '\History', 'handle_turn' ) );
		add_action( 'admin_init', array( __CLASS__, 'plan' ) );
		self::load_move();
		if ( ! doing_action( 'admin_menu' ) ) {
			return;
		}
		add_menu_page( 'OpenPlugWP', 'OpenPlugWP', 'manage_options', self::PAGE, array( __CLASS__, 'render' ), self::mark(), 80 );
		add_submenu_page( self::PAGE, __( 'Home', 'openplug-translations' ), __( 'Home', 'openplug-translations' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ), 0 );
		add_submenu_page( self::PAGE, __( 'History', 'openplug-translations' ), __( 'History', 'openplug-translations' ), 'manage_options', History::PAGE, array( __CLASS__, 'render_history' ), 1 );
		// phpcs:ignore WordPress.Security.NonceVerification -- Only looks at which page it is.
		if ( current_user_can( 'manage_options' ) && ( Move::count() || ( isset( $_GET['page'] ) && Move::PAGE === $_GET['page'] ) ) ) {
			add_submenu_page( self::PAGE, __( 'Move here', 'openplug-translations' ), __( 'Move here', 'openplug-translations' ), 'manage_options', Move::PAGE, array( __CLASS__, 'render_move' ), 2 );
		}
		add_action( 'admin_menu', array( __CLASS__, 'order' ), 9999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'teach_palette' ), 99 );
		add_action( 'admin_notices', array( __CLASS__, 'invite' ) );
	}

	/**
	 * Icon of a menu: WordPress gives it the color of the others.
	 *
	 * @param string $path Shape, in a square of 20. Empty for ours.
	 * @return string
	 */
	public static function mark( $path = '' ) {
		$path = '' === $path ? 'M6 1.500a1 1 0 0 1 2 0V5h4V1.500a1 1 0 0 1 2 0V5h1a1 1 0 0 1 1 1v3.500a6 6 0 0 1-5 5.910V18.500a1 1 0 0 1-2 0v-3.090A6 6 0 0 1 4 9.500V6a1 1 0 0 1 1-1h1z' : $path;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- The way WordPress takes an SVG for the menu.
		return 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" fill-rule="evenodd" d="' . $path . '"/></svg>' );
	}

	/**
	 * Puts the plugins after Home, those for the same purpose together, with a line between one purpose and the next.
	 * A plugin that is alone gives its own name to the menu: who installed one tool must not look for it inside another.
	 */
	public static function order() {
		global $submenu, $menu;
		if ( empty( $submenu[ self::PAGE ] ) ) {
			return;
		}
		// phpcs:disable WordPress.WP.GlobalVariablesOverride -- Only the order, and the name, of our own items.
		$items = array_values( $submenu[ self::PAGE ] );
		$ours  = (int) apply_filters( 'openplug_suite_count', 0 );
		$items = array_combine( array_column( $items, 2 ), $items );
		$own   = array_diff_key( $items, array_flip( array( self::PAGE, History::PAGE, Move::PAGE ) ) );
		if ( 1 === $ours && 1 === count( $own ) ) {
			$alone = current( $own );
			foreach ( (array) $menu as $place => $item ) {
				if ( self::PAGE === $item[2] ) {
					$menu[ $place ][0] = $alone[0];
				}
			}
			$submenu[ self::PAGE ] = array_merge( array( $alone ), array_values( array_intersect_key( $items, array_flip( array( History::PAGE, Move::PAGE ) ) ) ) );
			return;
		}
		$items = array_values( $items );
		$rank = static function ( $item ) {
			$first = array_search( $item[2], array( self::PAGE, History::PAGE, Move::PAGE ), true );
			return false === $first ? self::place_of( $item[2] ) : $first - 100;
		};
		usort(
			$items,
			static function ( $a, $b ) use ( $rank ) {
				return $rank( $a ) <=> $rank( $b ) ?: strcasecmp( $a[0], $b[0] );
			}
		);
		$before = -1; // The purpose of Home and History.
		foreach ( $items as $place => $item ) {
			$purpose = (int) floor( $rank( $item ) / 100 );
			if ( $purpose !== $before ) {
				$items[ $place ][4] = trim( ( isset( $item[4] ) ? $item[4] : '' ) . ' openplug-apart' );
			}
			$before = $purpose;
		}
		$submenu[ self::PAGE ] = $items;
		// phpcs:enable
		add_action(
			'admin_head',
			static function () {
				echo '<style>#adminmenu .wp-submenu li.openplug-apart{margin-top:6px;border-top:1px solid rgba(128,128,128,.35);padding-top:6px}</style>';
			}
		);
	}

	/**
	 * Where a plugin goes among the others: a hundred for each purpose, then its place there.
	 *
	 * @param string $slug Plugin.
	 * @return int
	 */
	private static function place_of( $slug ) {
		foreach ( array_values( self::PURPOSES ) as $number => $slugs ) {
			$place = array_search( $slug, $slugs, true );
			if ( false !== $place ) {
				return $number * 100 + $place;
			}
		}
		return count( self::PURPOSES ) * 100;
	}

	/**
	 * Names of the purposes.
	 *
	 * @return string[]
	 */
	private static function purposes() {
		return array(
			'content'  => __( 'Content', 'openplug-translations' ),
			'files'    => __( 'Pictures and files', 'openplug-translations' ),
			'visitors' => __( 'Visitors', 'openplug-translations' ),
			'care'     => __( 'Care of the site', 'openplug-translations' ),
			'other'    => __( 'Others', 'openplug-translations' ),
		);
	}

	/**
	 * Prints the way from a plugin to all the others, for the top of each page.
	 *
	 * @param string $current Plugin of this page, or empty on Home.
	 */
	public static function switcher( $current ) {
		$members = self::members();
		if ( count( $members ) < 2 ) {
			return;
		}
		$groups = array();
		foreach ( $members as $slug => $member ) {
			$place = (int) floor( self::place_of( $slug ) / 100 );
			$names = array_keys( self::PURPOSES );
			$groups[ isset( $names[ $place ] ) ? $names[ $place ] : 'other' ][ $slug ] = $member;
		}
		echo '<details class="openplug-tools openplug-menu"><summary class="button"><span class="dashicons dashicons-screenoptions" aria-hidden="true"></span> ' . esc_html__( 'All tools', 'openplug-translations' ) . '</summary><nav class="openplug-menu-list openplug-tools-list" aria-label="' . esc_attr__( 'All tools', 'openplug-translations' ) . '">';
		foreach ( array_intersect_key( self::purposes(), $groups ) as $purpose => $title ) {
			echo '<div><h2>' . esc_html( $title ) . '</h2><ul>';
			foreach ( $groups[ $purpose ] as $slug => $member ) {
				echo '<li><a href="' . esc_url( $member['url'] ) . '"' . ( $slug === $current ? ' aria-current="page"' : '' ) . '><span class="openplug-icon" aria-hidden="true">' . ( isset( $member['icon'] ) ? self::svg( $member['icon'] ) : '' ) . '</span>' . esc_html( $member['name'] ) . '</a></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Cleaned by svg().
			}
			echo '</ul></div>';
		}
		if ( current_user_can( 'manage_options' ) ) {
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '"' . ( '' === $current ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'How the whole site is doing', 'openplug-translations' ) . '</a></p>';
		}
		echo '</nav></details>';
	}

	/**
	 * Teaches the command palette of WordPress (Ctrl K) every group of settings of our plugins. The pages are there
	 * already, taken from the menu. The list is asked only when somebody opens the palette.
	 */
	public static function teach_palette() {
		if ( ! wp_script_is( 'wp-core-commands', 'enqueued' ) ) {
			return; // Before WordPress 6.9 it is only in the editor.
		}
		$ask = add_query_arg(
			array(
				'action'      => 'openplug_suite_places',
				'_ajax_nonce' => wp_create_nonce( 'openplug_suite_places' ),
			),
			admin_url( 'admin-ajax.php' )
		);
		wp_add_inline_script(
			'wp-core-commands',
			'(()=>{const d=window.wp?.data,s=d?.select("core/commands");if(!s?.isOpen)return;const stop=d.subscribe(async()=>{if(!s.isOpen())return;stop();try{const r=await fetch(' . wp_json_encode( $ask, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ',{credentials:"same-origin"});for(const p of (await r.json()).data)d.dispatch("core/commands").registerCommand({name:p.name,label:p.label,searchLabel:p.words,callback:({close})=>{close();location.href=p.url}})}catch{}},"core/commands")})();'
		);
	}

	/**
	 * Answers with the groups of settings of every plugin that the person may open.
	 */
	public static function ajax_places() {
		check_ajax_referer( 'openplug_suite_places' );
		$places = array();
		foreach ( self::members() as $slug => $member ) {
			foreach ( isset( $member['places'] ) && is_callable( $member['places'] ) ? (array) call_user_func( $member['places'] ) : array() as $number => $place ) {
				$places[] = array(
					'name'  => $slug . '/' . $number,
					'label' => $member['name'] . ': ' . $place['label'],
					'words' => $member['name'] . ' ' . $place['label'] . ' ' . $place['words'],
					'url'   => $place['url'],
				);
			}
		}
		wp_send_json_success( $places );
	}

	/**
	 * The plugins on this site that the person may use, by name.
	 *
	 * Each one is an array: name, text, icon (SVG), url, capability, and the functions overview, export
	 * and import. New keys can be added; those here never change meaning.
	 *
	 * @return array[]
	 */
	private static function members() {
		$all = array_filter(
			(array) apply_filters( 'openplug_suite', array() ),
			static function ( $member ) {
				return is_array( $member ) && isset( $member['name'], $member['url'], $member['capability'] ) && current_user_can( $member['capability'] );
			}
		);
		uksort(
			$all,
			static function ( $a, $b ) {
				return self::place_of( $a ) <=> self::place_of( $b ) ?: strcmp( $a, $b );
			}
		);
		return $all;
	}

	/**
	 * Settings of the suite.
	 *
	 * @return array{email:string,weekly:int}
	 */
	public static function options() {
		return array_merge(
			array(
				'email'  => '',
				'weekly' => 0,
				'later'  => array(), // Things of Home put off: what => until when.
			),
			(array) get_option( self::OPTION, array() )
		);
	}

	/**
	 * Who gets the messages of our plugins.
	 *
	 * @return string
	 */
	public static function address() {
		$email = self::options()['email'];
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Loads the style and the script of Home.
	 *
	 * @param string $hook Current page.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::PAGE === $hook || substr( $hook, -strlen( History::PAGE ) ) === History::PAGE || substr( $hook, -strlen( Move::PAGE ) ) === Move::PAGE ) {
			settings()->assets();
		}
	}

	/**
	 * How each plugin is, asked once.
	 *
	 * @return array[] Members, with "now" added.
	 */
	private static function look() {
		$members = self::members();
		foreach ( $members as $slug => $member ) {
			$now                     = isset( $member['overview'] ) && is_callable( $member['overview'] ) ? call_user_func( $member['overview'] ) : array();
			$members[ $slug ]['now'] = array_merge(
				array(
					'state'  => 'off',
					'title'  => '',
					'text'   => '',
					'number' => '',
					'label'  => '',
					'todo'   => array(),
				),
				(array) $now
			);
		}
		return $members;
	}

	/**
	 * Prints Home.
	 */
	public static function render() {
		$members = self::look();
		$todo    = array();
		$weight  = array(
			'bad'     => 0,
			'warning' => 1,
			'off'     => 2,
			'good'    => 3,
		);
		$later   = self::options()['later'];
		$put_off = 0;
		foreach ( $members as $slug => $member ) {
			foreach ( $member['now']['todo'] as $item ) {
				$item['from']  = $member['name'];
				$item['later'] = self::later_key( $slug, $item );
				// What is serious always shows.
				if ( 'bad' !== $item['state'] && isset( $later[ $item['later'] ] ) && $later[ $item['later'] ] > time() ) {
					++$put_off;
					continue;
				}
				$todo[] = $item;
			}
		}
		if ( Move::count() ) {
			$item          = array(
				'state'  => 'off',
				/* translators: %s: number of plugins. */
				'title'  => sprintf( _n( 'What you have in %s other plugin can come here', 'What you have in %s other plugins can come here', Move::count(), 'openplug-translations' ), number_format_i18n( Move::count() ) ),
				'text'   => __( 'Texts, forms, redirects, folders: copied in one go, and the pages compared before and after.', 'openplug-translations' ),
				'url'    => Move::url(),
				'button' => __( 'Move here', 'openplug-translations' ),
				'from'   => 'OpenPlugWP',
			);
			$item['later'] = self::later_key( 'openplug', $item );
			if ( isset( $later[ $item['later'] ] ) && $later[ $item['later'] ] > time() ) {
				++$put_off;
			} else {
				$todo[] = $item;
			}
		}
		usort(
			$todo,
			static function ( $a, $b ) use ( $weight ) {
				return $weight[ $a['state'] ] <=> $weight[ $b['state'] ];
			}
		);
		$urgent = count( wp_list_filter( $todo, array( 'state' => 'bad' ) ) );
		$needed = count( $todo ) - count( wp_list_filter( $todo, array( 'state' => 'off' ) ) );

		echo '<div class="wrap openplug openplug-home"><header class="openplug-top"><div class="openplug-name"><div><h1>' . esc_html( get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : 'OpenPlugWP' ) . '</h1>';
		echo '<p class="openplug-intro">' . esc_html__( 'How your site is doing, and what needs your attention.', 'openplug-translations' ) . '</p></div>';
		self::switcher( '' );
		echo '</div></header><hr class="wp-header-end">';
		settings_errors( 'openplug_suite' );

		if ( $urgent ) {
			/* translators: %s: number of things. */
			$title = sprintf( _n( '%s thing needs you now', '%s things need you now', $urgent, 'openplug-translations' ), number_format_i18n( $urgent ) );
			$state = 'bad';
		} elseif ( $needed ) {
			/* translators: %s: number of things. */
			$title = sprintf( _n( '%s thing can be better', '%s things can be better', $needed, 'openplug-translations' ), number_format_i18n( $needed ) );
			$state = 'warning';
		} else {
			$title = __( 'Everything is fine', 'openplug-translations' );
			$state = 'good';
		}
		settings()->status( $state, $title, $todo ? '' : esc_html__( 'Nothing needs you today.', 'openplug-translations' ) );
		// First what matters: the rest waits, closed, so that a long list does not frighten who came for one thing.
		$first = array_filter(
			$todo,
			static function ( $item ) {
				return 'off' !== $item['state'];
			}
		);
		$first = array_slice( $first ? $first : $todo, 0, max( 5, $urgent ) );
		$rest  = array_slice( $todo, count( $first ) );
		settings()->todo( $first );
		if ( $rest ) {
			/* translators: %s: number of things. */
			echo '<details class="openplug-more"><summary>' . esc_html( sprintf( _n( '%s more, when you have time', '%s more, when you have time', count( $rest ), 'openplug-translations' ), number_format_i18n( count( $rest ) ) ) ) . '</summary>';
			settings()->todo( $rest );
			echo '</details>';
		}
		if ( $put_off ) {
			settings()->open_form( 'openplug_suite_later' );
			/* translators: %s: number of things. */
			echo '<p class="openplug-put-off">' . esc_html( sprintf( _n( '%s thing is put off for a month.', '%s things are put off for a month.', $put_off, 'openplug-translations' ), number_format_i18n( $put_off ) ) ) . ' <button type="submit" class="button-link" name="again" value="1">' . esc_html__( 'Show them again', 'openplug-translations' ) . '</button></p></form>';
		}

		History::latest( $members );
		echo '<h2 class="openplug-list-title">' . esc_html__( 'Your plugins', 'openplug-translations' ) . '</h2><ul class="openplug-members">';
		foreach ( $members as $member ) {
			$now = $member['now'];
			echo '<li class="openplug-member"><a href="' . esc_url( $member['url'] ) . '">';
			echo '<span class="openplug-icon" aria-hidden="true">' . ( isset( $member['icon'] ) ? self::svg( $member['icon'] ) : '' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Cleaned by svg().
			echo '<strong>' . esc_html( $member['name'] ) . '</strong>';
			if ( '' !== (string) $now['title'] ) {
				echo '<span class="openplug-mood openplug-' . esc_attr( $now['state'] ) . '">' . esc_html( $now['title'] ) . '</span>';
			}
			if ( '' !== (string) $now['number'] ) {
				echo '<span class="openplug-number"><b>' . esc_html( $now['number'] ) . '</b> ' . esc_html( $now['label'] ) . '</span>';
			}
			echo '</a></li>';
		}
		echo '</ul>';
		self::render_ai();
		self::render_weekly();
		self::render_copy();
		Actions::signpost();
		echo '</div>';
	}

	/**
	 * Prints the page that moves here from other plugins.
	 */
	public static function render_move() {
		echo '<div class="wrap openplug"><header class="openplug-top"><div class="openplug-name"><div><h1>' . esc_html__( 'Move here', 'openplug-translations' ) . '</h1>';
		echo '<p class="openplug-intro">' . esc_html__( 'What other plugins have on this site: copied, and checked on the pages.', 'openplug-translations' ) . '</p></div>';
		self::switcher( '' );
		echo '</div></header><hr class="wp-header-end">';
		settings_errors( 'openplug_suite' );
		Move::render();
		Actions::signpost();
		echo '</div>';
	}

	/**
	 * Prints the history of every plugin.
	 */
	public static function render_history() {
		echo '<div class="wrap openplug"><header class="openplug-top"><div class="openplug-name"><div><h1>' . esc_html__( 'History', 'openplug-translations' ) . '</h1>';
		echo '<p class="openplug-intro">' . esc_html__( 'What was changed with these tools, by whom, and the way back.', 'openplug-translations' ) . '</p></div>';
		self::switcher( '' );
		echo '</div></header><hr class="wp-header-end">';
		settings_errors( 'openplug_suite' );
		History::render( self::members() );
		Actions::signpost();
		echo '</div>';
	}

	/**
	 * Name of a thing to do, the same when only a number in it changes.
	 *
	 * @param string $slug Plugin.
	 * @param array  $item From its overview.
	 * @return string
	 */
	private static function later_key( $slug, array $item ) {
		return substr( md5( $slug . preg_replace( '/[\d.,\s]+/u', '', (string) $item['title'] ) ), 0, 12 );
	}

	/**
	 * Puts off a thing of Home for a month, or shows them all again.
	 */
	public static function handle_later() {
		self::verify( 'openplug_suite_later' );
		$options = self::options();
		// phpcs:disable WordPress.Security.NonceVerification -- Checked by verify().
		$what = isset( $_POST['what'] ) && is_string( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '';
		$all  = isset( $_POST['again'] );
		// phpcs:enable
		$options['later'] = $all ? array() : array_filter(
			(array) $options['later'],
			static function ( $until ) {
				return $until > time();
			}
		);
		if ( ! $all && '' !== $what ) {
			$options['later'][ $what ] = time() + MONTH_IN_SECONDS;
		}
		update_option( self::OPTION, $options );
		self::finish( $all ? __( 'Everything is on the list again.', 'openplug-translations' ) : __( 'Put off for a month.', 'openplug-translations' ) );
	}

	/**
	 * Lets through only drawings: other plugins could add themselves to the list.
	 *
	 * @param string $svg Drawing.
	 * @return string
	 */
	public static function svg( $svg ) {
		$shape = array_fill_keys( array( 'd', 'cx', 'cy', 'r', 'x', 'y', 'rx', 'ry', 'width', 'height', 'points', 'x1', 'x2', 'y1', 'y2', 'fill', 'fill-rule', 'clip-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'transform', 'opacity' ), true );
		return wp_kses(
			$svg,
			array(
				'svg'      => array(
					'xmlns'   => true,
					'viewbox' => true,
					'fill'    => true,
				),
				'g'        => $shape,
				'path'     => $shape,
				'circle'   => $shape,
				'ellipse'  => $shape,
				'rect'     => $shape,
				'line'     => $shape,
				'polyline' => $shape,
				'polygon'  => $shape,
			)
		);
	}

	/**
	 * Prints what to tell one's own AI, so that it can work with these plugins.
	 */
	private static function render_ai() {
		settings()->open_panel( __( 'Use these plugins with your AI', 'openplug-translations' ), __( 'The one you already have. No key to buy, nothing to connect here.', 'openplug-translations' ), true, 'openplug-group-ai' );
		echo '<div class="openplug-body"><p>' . esc_html__( 'Every plugin describes what it can do in a way an AI can read. Give this to yours once, then ask in your own words: "write the descriptions that are missing", "who wrote to us this week?".', 'openplug-translations' ) . '</p><p>';
		settings()->copy( Actions::invitation(), __( 'Copy what to tell your AI', 'openplug-translations' ) );
		echo '</p><p>' . esc_html__( 'It must be an AI that can open your browser or work on your computer. It can do only what you can do here, and before deleting anything it is told to ask you.', 'openplug-translations' ) . '</p>';
		if ( wp_is_application_passwords_available_for_user( get_current_user_id() ) ) {
			echo '<p>' . esc_html__( 'If it asks for a password, never give it yours: make one only for it, that you can take back whenever you like.', 'openplug-translations' ) . ' <a href="' . esc_url( admin_url( 'profile.php#application-passwords-section' ) ) . '">' . esc_html__( 'Make a password for it', 'openplug-translations' ) . '</a></p>';
		}
		echo '</div>';
		settings()->close_panel( true );
	}

	/**
	 * Prints who gets the messages.
	 */
	private static function render_weekly() {
		$options = self::options();
		settings()->open_panel( __( 'Weekly summary', 'openplug-translations' ), $options['weekly'] ? __( 'By email every Monday, when there is something to say.', 'openplug-translations' ) : __( 'What your plugins did, by email every Monday. It is off.', 'openplug-translations' ), true );
		echo '<div class="openplug-body">';
		settings()->open_form( 'openplug_suite_save' );
		echo '<p><label for="openplug-suite-email"><strong>' . esc_html__( 'Send the summary to', 'openplug-translations' ) . '</strong></label><br><input type="email" class="regular-text" id="openplug-suite-email" name="email" value="' . esc_attr( $options['email'] ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"></p>';
		echo '<p class="description">' . esc_html__( 'Empty means the administration email address, in Settings, General.', 'openplug-translations' ) . '</p>';
		echo '<p><label><input type="checkbox" name="weekly" value="1"' . checked( (bool) $options['weekly'], true, false ) . '> ' . esc_html__( 'Send a summary every Monday', 'openplug-translations' ) . '</label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save', 'openplug-translations' ) . '</button></p></form></div>';
		settings()->close_panel( true );
	}

	/**
	 * Prints the copy of the settings from one site to another.
	 */
	private static function render_copy() {
		settings()->open_panel( __( 'Copy the settings to another site', 'openplug-translations' ), __( 'One file with the choices you made in all these plugins, to start the next site from here.', 'openplug-translations' ), true );
		echo '<div class="openplug-body openplug-columns"><div><h3>' . esc_html__( 'Download from this site', 'openplug-translations' ) . '</h3><p>' . esc_html__( 'Passwords, keys, pages and pictures stay out of the file, because they belong to this site.', 'openplug-translations' ) . '</p>';
		settings()->open_form( 'openplug_suite_export' );
		echo '<button type="submit" class="button">' . esc_html__( 'Download the settings', 'openplug-translations' ) . '</button></form></div>';
		echo '<div><h3>' . esc_html__( 'Upload to this site', 'openplug-translations' ) . '</h3><p>' . esc_html__( 'They replace the settings of the plugins that are active on this site.', 'openplug-translations' ) . '</p>';
		settings()->open_form( 'openplug_suite_import' );
		echo '<p><label class="screen-reader-text" for="openplug-suite-file">' . esc_html__( 'File with the settings', 'openplug-translations' ) . '</label><input type="file" id="openplug-suite-file" name="file" accept=".json,application/json" required></p>';
		echo '<button type="submit" class="button" data-openplug-confirm="' . esc_attr__( 'Replace the settings of these plugins with those of the file? The ones you have now are lost.', 'openplug-translations' ) . '" data-openplug-yes="' . esc_attr__( 'Replace them', 'openplug-translations' ) . '">' . esc_html__( 'Upload the settings', 'openplug-translations' ) . '</button></form></div></div>';
		settings()->close_panel( true );
	}

	/**
	 * Checks a request to Home.
	 *
	 * @param string $action Action name.
	 */
	private static function verify( $action ) {
		check_admin_referer( $action );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-translations' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Goes back to Home with a message.
	 *
	 * @param string $message Message.
	 * @param string $type    success, warning or error.
	 */
	private static function finish( $message, $type = 'success' ) {
		add_settings_error( 'openplug_suite', 'openplug', $message, $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&settings-updated=true' ) );
		exit;
	}

	/**
	 * Saves who gets the messages.
	 */
	public static function handle_save() {
		self::verify( 'openplug_suite_save' );
		// phpcs:disable WordPress.Security.NonceVerification -- Checked by verify().
		$typed = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['email'] ) ) ) : '';
		$week  = empty( $_POST['weekly'] ) ? 0 : 1;
		// phpcs:enable
		if ( '' !== $typed && ! is_email( $typed ) ) {
			self::finish( __( 'This is not a valid address. Nothing was saved.', 'openplug-translations' ), 'error' );
		}
		update_option(
			self::OPTION,
			array(
				'email'  => $typed,
				'weekly' => $week,
			) + self::options()
		);
		self::plan();
		self::finish( __( 'Saved.', 'openplug-translations' ) );
	}

	/**
	 * Keeps the summary planned while it is on.
	 */
	public static function plan() {
		$planned = wp_next_scheduled( 'openplug_suite_weekly' );
		if ( ! self::options()['weekly'] ) {
			$planned && wp_clear_scheduled_hook( 'openplug_suite_weekly' );
		} elseif ( ! $planned ) {
			$monday = new \DateTimeImmutable( 'next monday 08:00', wp_timezone() );
			wp_schedule_event( $monday->getTimestamp(), 'weekly', 'openplug_suite_weekly' );
		}
	}

	/**
	 * Sends the summary, when there is something to say.
	 */
	public static function send_weekly() {
		if ( ! self::options()['weekly'] ) {
			return;
		}

		/**
		 * Filters the summary of the week. Each plugin adds itself: slug => name, url, capability, lines (plain sentences).
		 *
		 * @param array[] $parts Parts of the summary.
		 */
		$parts = array_filter( (array) apply_filters( 'openplug_weekly', array() ), static function ( $part ) {
			return ! empty( $part['lines'] );
		} );
		if ( is_multisite() ) {
			// Who runs one site of a network reads only what they could open.
			$parts = array_filter( $parts, static function ( $part ) {
				return isset( $part['capability'] ) && 'manage_options' === $part['capability'];
			} );
		}
		if ( ! $parts ) {
			return;
		}
		$html = '';
		foreach ( $parts as $part ) {
			$html .= '<h2 style="margin:24px 0 4px;font-size:16px"><a style="color:#1e1e1e" href="' . esc_url( $part['url'] ) . '">' . esc_html( $part['name'] ) . '</a></h2><ul style="margin:0;padding-left:20px"><li>' . implode( '</li><li>', array_map( 'esc_html', $part['lines'] ) ) . '</li></ul>';
		}
		/* translators: %s: name of the site. */
		self::tell( sprintf( __( 'The week of %s', 'openplug-translations' ), wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) ), $html, admin_url( 'admin.php?page=' . self::PAGE ), __( 'See the site', 'openplug-translations' ) );
	}

	/**
	 * Writes to who looks after the site.
	 *
	 * @param string $subject Subject.
	 * @param string $html    Text, already escaped.
	 * @param string $url     Where the button leads.
	 * @param string $button  Text of the button.
	 * @return bool
	 */
	public static function tell( $subject, $html, $url = '', $button = '' ) {
		$body = '<div style="max-width:560px;margin:0 auto;padding:24px;font:16px/1.5 -apple-system,Segoe UI,Roboto,sans-serif;color:#1e1e1e"><h1 style="margin:0 0 12px;font-size:20px;line-height:1.3">' . esc_html( $subject ) . '</h1>' . $html;
		if ( '' !== $url ) {
			$body .= '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:10px 18px;border-radius:4px;background:#1e1e1e;color:#fff;text-decoration:none">' . esc_html( $button ) . '</a></p>';
		}
		$body .= '<p style="margin-top:32px;font-size:13px;color:#646970">' . esc_html( home_url() ) . '</p></div>';
		return wp_mail( self::address(), $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Sends the file with the settings.
	 */
	public static function handle_export() {
		self::verify( 'openplug_suite_export' );
		$file = array(
			'openplug' => 1,
			'plugins'  => array(),
		);
		foreach ( self::members() as $slug => $member ) {
			if ( isset( $member['export'] ) && is_callable( $member['export'] ) ) {
				$file['plugins'][ $slug ] = call_user_func( $member['export'] );
			}
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="openplug-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $file, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Takes the settings from a file.
	 */
	public static function handle_import() {
		self::verify( 'openplug_suite_import' );
		// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked by verify(); a path made by PHP.
		$path = isset( $_FILES['file']['tmp_name'] ) && is_string( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : '';
		$text = $path && is_uploaded_file( $path ) && filesize( $path ) < MB_IN_BYTES ? file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions -- A local file.
		$file = json_decode( (string) $text, true );
		if ( ! is_array( $file ) || empty( $file['openplug'] ) || ! isset( $file['plugins'] ) || ! is_array( $file['plugins'] ) ) {
			self::finish( __( 'This is not a file with settings made here. Nothing has changed.', 'openplug-translations' ), 'error' );
		}
		$done = array();
		foreach ( self::members() as $slug => $member ) {
			if ( isset( $file['plugins'][ $slug ], $member['import'] ) && is_array( $file['plugins'][ $slug ] ) && is_callable( $member['import'] ) ) {
				call_user_func( $member['import'], $file['plugins'][ $slug ] );
				$done[] = $member['name'];
			}
		}
		if ( ! $done ) {
			self::finish( __( 'The file is about plugins that are not active here. Nothing has changed.', 'openplug-translations' ), 'warning' );
		}
		/* translators: %s: names of plugins. */
		self::finish( sprintf( __( 'Settings copied: %s. Passwords and pages are not in the file: look at them once.', 'openplug-translations' ), implode( ', ', $done ) ) );
	}

	/**
	 * After activation, one line on the Plugins page that leads to the first steps.
	 */
	public static function invite() {
		$screen = get_current_screen();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses whether to show a line.
		if ( ! $screen || 'plugins' !== $screen->id || ! ( isset( $_GET['activate'] ) || isset( $_GET['activate-multi'] ) ) ) {
			return;
		}
		foreach ( self::members() as $member ) {
			if ( ! empty( $member['setup'] ) ) {
				/* translators: %s: name of a plugin. */
				echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( sprintf( __( '%s is active.', 'openplug-translations' ), $member['title'] ) ) . ' <a href="' . esc_url( $member['url'] ) . '">' . esc_html__( 'Set it up', 'openplug-translations' ) . '</a></p></div>';
			}
		}
	}
}

Suite::join();

// The copies from WordPress.org don't have it: their updates come from there.
if ( is_file( __DIR__ . '/versions.php' ) ) {
	require_once __DIR__ . '/versions.php';
}

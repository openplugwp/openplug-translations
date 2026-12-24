<?php
/**
 * What was changed on the site with our plugins, by whom, and the way back.
 *
 * One history for all of them. Each change is a line in one table: what was done in plain words, who did it,
 * and the action that takes it back, one of those of actions.php. So going back does what a person or an AI
 * could do by hand, with the same checks and the permissions of who asks.
 *
 * How a plugin adds a line is in sdk/INTERFACE.md.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/history.php, not the copies.
 *
 * @package OpenPlug
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Our own table: its name is never from outside, nor are the conditions, prepared before.

/**
 * The history.
 */
final class History {

	/**
	 * Number of this copy: raise it at every change. The highest one on the site draws the page.
	 */
	const NUMBER = 4;

	/**
	 * Slug of the page.
	 */
	const PAGE = 'openplug-history';

	/**
	 * Form of the table, kept in the option openplug_history.
	 */
	const FORM = 1;

	/**
	 * How long a line stays, in days, and how many there can be.
	 */
	const DAYS = 90;
	const MOST = 5000;

	/**
	 * Lines in a page of the list.
	 */
	const SHOWN = 40;

	/**
	 * How much a way back can weigh, in bytes.
	 */
	const HEAVY = 2000000;

	/**
	 * Takes part in the choice of who offers the actions.
	 */
	public static function join() {
		add_filter(
			'openplug_history_keeper',
			static function ( $best ) {
				return is_array( $best ) && $best[0] >= self::NUMBER ? $best : array( self::NUMBER, __CLASS__ );
			}
		);
		add_filter( 'openplug_actions', array( __CLASS__, 'declare_actions' ), 99 );
		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'drop_with_site' ), 10, 2 );
	}

	/**
	 * Name of the table.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'openplug_history';
	}

	/**
	 * Goes away with a site of a network.
	 *
	 * @param string[] $tables Tables.
	 * @param int      $site   Site.
	 * @return string[]
	 */
	public static function drop_with_site( $tables, $site ) {
		global $wpdb;
		$tables['openplug_history'] = $wpdb->get_blog_prefix( $site ) . 'openplug_history';
		return $tables;
	}

	/**
	 * Makes the table, the first time.
	 */
	private static function prepare() {
		global $wpdb;
		if ( (int) get_option( 'openplug_history' ) >= self::FORM ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE $table (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				made datetime NOT NULL,
				user bigint(20) unsigned NOT NULL,
				via varchar(80) NOT NULL,
				plugin varchar(40) NOT NULL,
				text text NOT NULL,
				detail text NOT NULL,
				url text NOT NULL,
				lines_json longtext NOT NULL,
				way_back longtext NOT NULL,
				touches text NOT NULL,
				undone tinyint(1) NOT NULL,
				undone_by bigint(20) unsigned NOT NULL,
				undone_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY plugin (plugin,id),
				KEY made (made)
			) {$wpdb->get_charset_collate()};"
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			update_option( 'openplug_history', self::FORM );
		}
	}

	/**
	 * Keeps the inner steps of a change out: while it is above zero nothing is written. It is shared by every copy.
	 *
	 * @param int $step 1 to go in, -1 to go out, 0 to ask.
	 * @return bool Whether it is quiet.
	 */
	public static function quiet( $step = 0 ) {
		$GLOBALS['openplug_history_quiet'] = max( 0, ( isset( $GLOBALS['openplug_history_quiet'] ) ? $GLOBALS['openplug_history_quiet'] : 0 ) + $step ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Ours.
		return $GLOBALS['openplug_history_quiet'] > 0;
	}

	/**
	 * Says how to take back what is being done, from the function that does it. The line is then written by who asked
	 * for it: finish() of the settings, an action, or note(). What is said more than once goes in one line.
	 *
	 * @param string $action Full name of the action that goes back. It can be an inner one: see actions.php. Empty: it was done, and there is no way back.
	 * @param array  $input  What it needs, all inside, so that it still works when other things were done later. When it
	 *                       is only "rows", those of the same action are put together, the last one at the end.
	 * @param array  $lines  Name, before and after of each thing, and what it is of, said when there is more than one.
	 * @param array  $about  Names of what it is about, each under a key that says it without doubt, such as post-12.
	 */
	public static function way( $action = '', array $input = array(), array $lines = array(), array $about = array() ) {
		$kept = isset( $GLOBALS['openplug_history_way'] ) ? $GLOBALS['openplug_history_way'] : array(
			'steps' => array(),
			'lines' => array(),
			'about' => array(),
		);
		$last = count( $kept['steps'] ) - 1;
		if ( '' === $action ) {
			$kept['done'] = true;
		} elseif ( $last >= 0 && array( 'rows' ) === array_keys( $input ) && $kept['steps'][ $last ]['action'] === $action ) {
			$kept['steps'][ $last ]['input']['rows'] = array_merge( $kept['steps'][ $last ]['input']['rows'], $input['rows'] );
		} else {
			$kept['steps'][] = compact( 'action', 'input' );
		}
		$kept['lines'] = array_slice( array_merge( $kept['lines'], $lines ), 0, 50 );
		$kept['about'] = $about + $kept['about'];

		$GLOBALS['openplug_history_way'] = $kept; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Ours.
	}

	/**
	 * What way() was told until now, which is then forgotten.
	 *
	 * @return array|null steps, the last thing done first, lines and about.
	 */
	public static function taken() {
		$kept = isset( $GLOBALS['openplug_history_way'] ) ? $GLOBALS['openplug_history_way'] : null;
		unset( $GLOBALS['openplug_history_way'] );
		if ( $kept ) {
			$kept['steps'] = array_reverse( $kept['steps'] );
		}
		return $kept;
	}

	/**
	 * Writes the line of what a handler did, from the message it is about to show. Nothing when no way() was told.
	 *
	 * @param string $message Message.
	 * @param string $url     Where to see it.
	 */
	public static function note_message( $message, $url ) {
		if ( ! empty( $GLOBALS['openplug_history_way'] ) ) {
			$says = preg_split( '/(?<=[.:!])\\s+/u', Settings::plain( $message ), 2 );
			self::note( rtrim( $says[0], '.:' ), null, array( 'url' => $url ) );
		}
	}

	/**
	 * Writes a line. What a person does on a page of ours calls this; what goes through an action is written by itself.
	 *
	 * @param string     $text Short, in plain words: "Redirect added".
	 * @param array|null $undo The action that takes it back, with its input, as actions give it, or a list of them. With "page", an address: it is not done with one click, but asked on that page. Null when way() was told, or when there is none.
	 * @param array      $more detail: what it was done on. url: where to see it. lines: name, before, after of each thing. via: who, when it is not a person.  plugin: when it is another. on: names of what it writes on, when the way back does not say it. together: adds to the last line, if it is the same thing done  by the same person a moment ago. once: nothing, if there is already a line on the same thing. own: leaves what way() was told for the next line. now: values that are there now, to forget the last line when they are those of before.
	 * @return int Its number, or 0.
	 */
	public static function note( $text, $undo = null, array $more = array() ) {
		global $wpdb;
		if ( self::quiet() || ( ! get_current_user_id() && empty( $more['via'] ) ) ) {
			return 0;
		}
		self::prepare();
		$way = empty( $more['own'] ) ? self::taken() : null;
		if ( $way ) {
			$undo  = $way['steps'] ? $way['steps'] : $undo;
			$more += array( 'lines' => $way['lines'] ) + ( $way['about'] ? array(
				'detail' => self::first_of( $way['about'] ),
				'on'     => array_slice( array_keys( $way['about'] ), 0, 200 ),
			) : array() );
			if ( ! $more['lines'] ) {
				$more['lines'] = $way['lines'];
			}
		}
		$app = function_exists( 'rest_get_authenticated_app_password' ) ? rest_get_authenticated_app_password() : null;
		if ( $app ) { // An AI, or a program, with a password of its own.
			$item        = \WP_Application_Passwords::get_user_application_password( get_current_user_id(), $app );
			$more['via'] = 'ai:' . ( isset( $item['name'] ) ? $item['name'] : '' );
		}
		$undo   = $undo ? ( isset( $undo['action'] ) ? array( $undo ) : array_values( $undo ) ) : array();
		$touches = implode( ' ', isset( $more['on'] ) ? str_replace( ' ', '_', (array) $more['on'] ) : self::touches( $undo ) );
		if ( ! empty( $more['once'] ) && $touches && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE touches = %s AND undone = 0 LIMIT 1', $touches ) ) ) {
			return 0;
		}
		$last    = $undo && empty( $more['via'] ) && ( ! empty( $more['together'] ) || isset( $more['now'] ) ) ? self::fresh() : null;
		if ( $last && $last->touches === $touches && $last->text === Settings::plain( $text ) ) {
			$old = json_decode( $last->way_back, true );
			// Turned on and off again: nothing has changed, and there is nothing to tell.
			if ( isset( $more['now'] ) ) {
				if ( 1 === count( $old ) && isset( $old[0]['input']['changes'] ) && $old[0]['input']['changes'] == $more['now'] ) { // phpcs:ignore Universal.Operators.StrictComparisons -- In any order.
					$wpdb->delete( self::table(), array( 'id' => $last->id ) );
					return 0;
				}
				$old = null;
			}
			if ( $old ) {
				$packed = (string) wp_json_encode( array_merge( $undo, $old ) );
				if ( strlen( $packed ) <= self::HEAVY ) {
					$wpdb->update(
						self::table(),
						array(
							'way_back' => $packed,
							'made' => gmdate( 'Y-m-d H:i:s' ),
						),
						array( 'id' => $last->id )
					);
					$GLOBALS['openplug_history_last'] = (int) $last->id; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Ours.
					return (int) $last->id;
				}
			}
		}
		$packed = $undo ? (string) wp_json_encode( $undo ) : '';
		if ( strlen( $packed ) > self::HEAVY ) {
			$packed = '';
		}
		$lines = array();
		foreach ( array_slice( isset( $more['lines'] ) ? $more['lines'] : array(), 0, 50 ) as $line ) {
			if ( isset( $line[3] ) ) {
				$line[0] = $way && count( $way['about'] ) > 1 ? $line[3] . ' · ' . $line[0] : $line[0];
				unset( $line[3] );
			}
			$lines[] = array_map( array( __CLASS__, 'short' ), array_values( $line ) );
		}
		$written = $wpdb->insert(
			self::table(),
			array(
				'made'       => gmdate( 'Y-m-d H:i:s' ),
				'user'       => get_current_user_id(),
				'via'        => substr( isset( $more['via'] ) ? $more['via'] : '', 0, 80 ),
				'plugin'     => isset( $more['plugin'] ) ? $more['plugin'] : 'openplug-translations',
				'text'       => Settings::plain( $text ),
				'detail'     => isset( $more['detail'] ) ? self::short( $more['detail'] ) : '',
				'url'        => isset( $more['url'] ) ? esc_url_raw( $more['url'] ) : '',
				'lines_json' => $lines ? (string) wp_json_encode( $lines ) : '',
				'way_back'   => $packed,
				'touches'    => $touches,
				'undone'     => 0,
				'undone_by'  => 0,
				'undone_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$id = $written ? (int) $wpdb->insert_id : 0;
		if ( $id && 0 === $id % 50 ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE made < %s OR id <= %d', gmdate( 'Y-m-d H:i:s', time() - self::DAYS * DAY_IN_SECONDS ), $id - self::MOST ) );
		}
		$GLOBALS['openplug_history_last'] = $packed && ! self::page( $packed ) ? $id : 0; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Ours.
		return $id;
	}

	/**
	 * The last line, if this person wrote it a moment ago, by hand, and it still stands.
	 *
	 * @return object|null
	 */
	private static function fresh() {
		global $wpdb;
		$last = $wpdb->get_row( 'SELECT * FROM ' . self::table() . ' ORDER BY id DESC LIMIT 1' );
		return $last && ! $last->undone && '' === $last->via && '' !== $last->way_back && (int) $last->user === get_current_user_id() && time() - strtotime( $last->made . ' UTC' ) < 10 * MINUTE_IN_SECONDS ? $last : null;
	}

	/**
	 * Forgets the last step written, when the plugin itself has just taken it back. A line without steps goes.
	 */
	public static function forget_step() {
		global $wpdb;
		self::prepare();
		$last = self::fresh();
		if ( ! $last || 'openplug-translations' !== $last->plugin ) {
			return;
		}
		$steps = array_slice( (array) json_decode( $last->way_back, true ), 1 );
		if ( $steps ) {
			$wpdb->update( self::table(), array( 'way_back' => wp_json_encode( $steps ) ), array( 'id' => $last->id ) );
		} else {
			$wpdb->delete( self::table(), array( 'id' => $last->id ) );
		}
	}

	/**
	 * Says that something was taken back from another place, so that its line does not offer it any more.
	 *
	 * @param string $on Name of what it wrote on, as in way().
	 */
	public static function settle( $on ) {
		global $wpdb;
		self::prepare();
		$wpdb->update(
			self::table(),
			array(
				'undone'    => 1,
				'undone_by' => get_current_user_id(),
				'undone_at' => gmdate( 'Y-m-d H:i:s' ),
				'way_back'  => '',
			),
			array(
				'plugin'  => 'openplug-translations',
				'touches' => $on,
				'undone'  => 0,
			)
		);
	}

	/**
	 * A text that fits in a line.
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	private static function short( $text ) {
		$text = Settings::plain( is_scalar( $text ) ? (string) $text : wp_json_encode( $text ) );
		return wp_html_excerpt( $text, 300, '…' );
	}

	/**
	 * What a way back writes on, to know whether somebody changed it again later.
	 *
	 * @param array[] $undo Steps.
	 * @return string[]
	 */
	private static function touches( array $undo ) {
		$found = array();
		foreach ( $undo as $step ) {
			$input = isset( $step['input'] ) ? (array) $step['input'] : array();
			$place = strtok( (string) $step['action'], '/' );
			if ( isset( $input['changes'] ) && is_array( $input['changes'] ) ) {
				foreach ( array_keys( $input['changes'] ) as $key ) {
					$found[] = $place . '/' . $key . ( isset( $input['language'] ) && is_string( $input['language'] ) ? '/' . $input['language'] : '' );
				}
				continue;
			}
			$visit = static function ( $value, $name ) use ( &$visit, &$found, $place ) {
				if ( is_array( $value ) ) {
					foreach ( $value as $key => $inner ) {
						$visit( $inner, is_int( $key ) ? $name : (string) $key );
					}
				} elseif ( is_int( $value ) && $value && preg_match( '/^(?:id|ids|page|pages|post|form|forms|file|files|translation|rule|term|picture|tag)$/', $name ) ) {
					$found[] = $place . '#' . $value;
				}
			};
			$visit( $input, '' );
		}
		return array_slice( array_unique( $found ), 0, 200 );
	}

	/**
	 * Writes the line of something done through an action: by an AI, or by who works from outside.
	 *
	 * @param string $name   Full name of the action.
	 * @param array  $action The action.
	 * @param array  $input  What was asked.
	 * @param mixed  $result What it answered.
	 */
	public static function note_action( $name, array $action, array $input, $result ) {
		if ( self::quiet() ) {
			return; // What was told stays, for who is taking something back.
		}
		if ( 'read' === $action['kind'] || ! empty( $input['preview'] ) || ! empty( $action['silent'] ) || is_wp_error( $result ) || ! is_array( $result ) || self::going_on( $result ) || ( isset( $result['done'] ) && ! $result['done'] && empty( $result['undo'] ) ) ) {
			self::taken();
			return;
		}
		$told = isset( $result['history'] ) ? $result['history'] : array();
		$more = $told + array(
			'via'    => 'ai',
			'plugin' => $action['plugin'],
		) + ( empty( $GLOBALS['openplug_history_way']['about'] ) ? array( 'detail' => self::about( $input ) ) : array() );
		if ( empty( $told['lines'] ) && empty( $GLOBALS['openplug_history_way']['lines'] ) && isset( $result['changed'] ) && is_array( $result['changed'] ) ) {
			foreach ( $result['changed'] as $change ) {
				if ( is_array( $change ) && isset( $change['name'], $change['after'] ) && array_key_exists( 'before', $change ) ) {
					$more['lines'][] = array( $change['name'], $change['before'], $change['after'] );
				}
			}
		}
		self::note( isset( $told['text'] ) ? $told['text'] : ( ! empty( $action['told'] ) ? $action['told'] : $action['label'] ), isset( $result['undo'] ) ? $result['undo'] : null, $more );
	}

	/**
	 * Whether some work has to be asked for again to go on.
	 *
	 * @param mixed $result Answer of an action.
	 * @return bool
	 */
	private static function going_on( $result ) {
		return is_array( $result ) && isset( $result['state'] ) && in_array( $result['state'], array( 'searching', 'replacing', 'undoing', 'running', 'more' ), true ) || is_array( $result ) && isset( $result['finished'] ) && ! $result['finished'];
	}

	/**
	 * Names of the pages an input speaks of.
	 *
	 * @param array $input Input.
	 * @return string
	 */
	public static function about( array $input ) {
		$ids   = array();
		$visit = static function ( $value, $name ) use ( &$visit, &$ids ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $key => $inner ) {
					$visit( $inner, is_int( $key ) ? $name : (string) $key );
				}
			} elseif ( is_numeric( $value ) && in_array( $name, array( 'page', 'pages', 'post', 'form', 'file', 'files', 'translation' ), true ) ) {
				$ids[] = (int) $value;
			}
		};
		$visit( $input, '' );
		return self::names( $ids );
	}

	/**
	 * Names of some posts, the first three and how many more.
	 *
	 * @param int[] $ids IDs.
	 * @return string
	 */
	public static function names( array $ids ) {
		$names = array();
		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			$names[] = get_post( $id ) ? get_the_title( $id ) : '';
		}
		return self::first_of( $names );
	}

	/**
	 * The first three names, and how many more there are.
	 *
	 * @param string[] $names Names.
	 * @return string
	 */
	public static function first_of( array $names ) {
		$names = array_values( array_unique( array_filter( array_map( array( __NAMESPACE__ . '\\Settings', 'plain' ), $names ), 'strlen' ) ) );
		$first = implode( ', ', array_slice( $names, 0, 3 ) );
		/* translators: 1: names of things, 2: number of the others. */
		return count( $names ) > 3 ? sprintf( __( '%1$s and %2$s more', 'openplug-translations' ), $first, number_format_i18n( count( $names ) - 3 ) ) : $first;
	}

	/**
	 * One line.
	 *
	 * @param int $id Number.
	 * @return object|null
	 */
	private static function line( $id ) {
		global $wpdb;
		self::prepare();
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
	}

	/**
	 * Whether the person may take a line back. What the action itself allows is checked when it runs.
	 *
	 * @param object $line Line.
	 * @return bool
	 */
	private static function mine( $line ) {
		return current_user_can( 'manage_options' ) || ( get_current_user_id() && (int) $line->user === get_current_user_id() );
	}

	/**
	 * Takes a change back, or does it again when it was taken back.
	 *
	 * @param int $id Number of the line.
	 * @return object|\WP_Error The line, as it is now.
	 */
	public static function turn( $id ) {
		global $wpdb;
		$line = self::line( $id );
		if ( ! $line || ! self::mine( $line ) ) {
			return new \WP_Error( 'openplug_not_found', __( 'This change is no longer in the history. Nothing has changed.', 'openplug-translations' ), array( 'status' => 404 ) );
		}
		$steps = '' === $line->way_back ? array() : json_decode( $line->way_back, true );
		if ( ! $steps ) {
			return new \WP_Error( 'openplug_no_way_back', __( 'There is no way back from this. Nothing has changed.', 'openplug-translations' ), array( 'status' => 409 ) );
		}
		$page = self::page( $line->way_back );
		if ( $page ) {
			/* translators: %s: address of a page. */
			return new \WP_Error( 'openplug_asks', sprintf( __( 'This is not taken back with one click, because something would be lost. The page that says what, and does it: %s Nothing has changed.', 'openplug-translations' ), $page ), array( 'status' => 409 ) );
		}
		$back  = array();
		$wrong = null;
		self::taken();
		self::quiet( 1 );
		foreach ( $steps as $number => $step ) {
			$until = time() + 20;
			do { // Some work goes on for more than one request.
				$result = Actions::run( $step['action'], isset( $step['input'] ) ? $step['input'] : array(), true );
			} while ( self::going_on( $result ) && time() < $until );
			$way = self::taken();
			if ( is_wp_error( $result ) ) {
				$wrong = $result;
				$steps = array_slice( $steps, $number );
				break;
			}
			if ( $way ) {
				$back = array_merge( $way['steps'], $back );
			} elseif ( ! empty( $result['undo'] ) ) {
				$back = array_merge( isset( $result['undo']['action'] ) ? array( $result['undo'] ) : $result['undo'], $back );
			}
		}
		self::quiet( -1 );
		if ( $wrong ) {
			if ( $number ) { // Some of it is done: what is left stays, to try again.
				$wpdb->update( self::table(), array( 'way_back' => wp_json_encode( $steps ) ), array( 'id' => $id ) );
			}
			return $wrong;
		}
		$packed = $back ? (string) wp_json_encode( $back ) : '';
		$wpdb->update(
			self::table(),
			array(
				'way_back'  => strlen( $packed ) > self::HEAVY ? '' : $packed,
				'undone'    => $line->undone ? 0 : 1,
				'undone_by' => get_current_user_id(),
				'undone_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id )
		);
		return self::line( $id );
	}

	/**
	 * The page where taking something back is asked, when it is not done with one click.
	 *
	 * @param string $way As written in the line.
	 * @return string Empty when there is none.
	 */
	private static function page( $way ) {
		$steps = '' === $way ? array() : json_decode( $way, true );
		return isset( $steps[0]['page'] ) ? $steps[0]['page'] : '';
	}

	/**
	 * Address that takes a line back, or does it again.
	 *
	 * @param int  $id     Number.
	 * @param bool $undone Whether it is taken back now: then the address does it again. An address works one way only, so a
	 *                     double click does not turn it twice.
	 * @return string
	 */
	public static function address( $id, $undone = false ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=openplug_history_turn&id=' . (int) $id . ( $undone ? '&again=1' : '' ) ), 'openplug_history_turn_' . (int) $id );
	}

	/**
	 * A link to take back what was just done, to put after a message. Empty when there is no way back.
	 *
	 * @return string HTML.
	 */
	public static function link() {
		$id = isset( $GLOBALS['openplug_history_last'] ) ? (int) $GLOBALS['openplug_history_last'] : 0;
		return $id ? ' <a class="openplug-undo" href="' . esc_url( self::address( $id ) ) . '">' . esc_html__( 'Undo', 'openplug-translations' ) . '</a>' : '';
	}

	/**
	 * Answers to the address above.
	 */
	public static function handle_turn() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'openplug_history_turn_' . $id );
		global $wpdb;
		$name = 'openplug_turn_' . md5( DB_NAME . $wpdb->prefix . $id );
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 25)', $name ) ); // phpcs:ignore WordPress.DB -- Two clicks: the second waits for the first.
		$line = self::line( $id );
		$line = $line && (bool) $line->undone !== ! empty( $_GET['again'] ) ? new \WP_Error( 'openplug_already', __( 'It was already done. Nothing has changed.', 'openplug-translations' ) ) : self::turn( $id );
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB
		$back = wp_get_referer();
		$back = $back ? $back : admin_url( 'admin.php?page=' . self::PAGE );
		if ( is_wp_error( $line ) ) {
			$message = esc_html( $line->get_error_message() );
			$type    = 'error';
		} else {
			$again   = '' === $line->way_back ? '' : ' <a class="openplug-undo" href="' . esc_url( self::address( $id, (bool) $line->undone ) ) . '">' . esc_html( $line->undone ? __( 'Do it again', 'openplug-translations' ) : __( 'Undo', 'openplug-translations' ) ) . '</a>';
			$message = esc_html( $line->undone ? __( 'Taken back: it is as it was before.', 'openplug-translations' ) : __( 'Done again.', 'openplug-translations' ) ) . $again;
			$type    = 'success';
		}
		add_settings_error( 'openplug_suite', 'openplug_history', $message, $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', $back ) );
		exit;
	}

	/**
	 * Lines for a page, the newest first.
	 *
	 * @param array $ask who (people, ai), undone, plugin, search, page, size.
	 * @return array{0:object[],1:int} Lines, and how many there are in all.
	 */
	private static function find( array $ask ) {
		global $wpdb;
		self::prepare();
		$where = array( '1=1' );
		if ( ! empty( $ask['who'] ) ) {
			$where[] = array(
				'people' => "via = ''",
				'ai'     => "via <> ''",
				'undone' => 'undone = 1',
			)[ $ask['who'] ];
		}
		if ( ! empty( $ask['plugin'] ) ) {
			$where[] = $wpdb->prepare( 'plugin = %s', $ask['plugin'] );
		}
		if ( ! empty( $ask['search'] ) ) {
			$like    = '%' . $wpdb->esc_like( $ask['search'] ) . '%';
			$where[] = $wpdb->prepare( '(text LIKE %s OR detail LIKE %s OR lines_json LIKE %s)', $like, $like, $like );
		}
		$where = implode( ' AND ', $where );
		$size  = isset( $ask['size'] ) ? (int) $ask['size'] : self::SHOWN;
		$page  = max( 1, isset( $ask['page'] ) ? (int) $ask['page'] : 1 );
		$lines = $wpdb->get_results( 'SELECT * FROM ' . self::table() . " WHERE $where ORDER BY id DESC LIMIT " . ( $page - 1 ) * $size . ", $size" );
		$total = count( $lines ) < $size && 1 === $page ? count( $lines ) : (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() . " WHERE $where" );
		return array( self::mark_changed( $lines ), $total );
	}

	/**
	 * Marks the lines on something that was changed again later: going back takes that away too.
	 * An older change taken back in the meantime counts: going back would bring its text here again.
	 *
	 * @param object[] $lines Lines, the newest first.
	 * @return object[]
	 */
	private static function mark_changed( array $lines ) {
		global $wpdb;
		if ( ! $lines ) {
			return $lines;
		}
		$oldest = (int) end( $lines )->id;
		$later  = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT id, touches FROM ' . self::table() . " WHERE id >= %d AND undone = 0 AND touches <> '' ORDER BY id DESC LIMIT 1000", $oldest ) ) as $other ) {
			foreach ( explode( ' ', $other->touches ) as $touch ) {
				$later[ $touch ] = max( isset( $later[ $touch ] ) ? $later[ $touch ] : 0, (int) $other->id );
			}
		}
		$back = $wpdb->get_results( $wpdb->prepare( 'SELECT id, touches, undone_at FROM ' . self::table() . " WHERE undone = 1 AND touches <> '' AND undone_at > %s ORDER BY id DESC LIMIT 1000", end( $lines )->made ) );
		foreach ( $lines as $line ) {
			$line->again = false;
			$touches     = '' === $line->touches ? array() : explode( ' ', $line->touches );
			foreach ( $touches as $touch ) {
				$line->again = $line->again || ( isset( $later[ $touch ] ) && $later[ $touch ] > (int) $line->id );
			}
			foreach ( $touches && ! $line->again ? $back : array() as $other ) {
				$line->again = $line->again || ( (int) $other->id < (int) $line->id && $other->undone_at > $line->made && array_intersect( $touches, explode( ' ', $other->touches ) ) );
			}
		}
		return $lines;
	}

	/**
	 * Who did it, in words.
	 *
	 * @param object $line Line.
	 * @return string
	 */
	private static function who( $line ) {
		$user = $line->user ? get_userdata( (int) $line->user ) : false;
		$name = $user ? $user->display_name : ( $line->user ? __( 'Somebody who is no longer here', 'openplug-translations' ) : '' );
		if ( '' === $line->via ) {
			return $name;
		}
		$with = 0 === strpos( $line->via, 'ai:' ) ? substr( $line->via, 3 ) : '';
		if ( '' !== $with ) {
			/* translators: 1: name of a person, 2: name of an AI or of a program. */
			return sprintf( __( '%1$s, with %2$s', 'openplug-translations' ), $name, $with );
		}
		/* translators: %s: name of a person. */
		return 'ai' === $line->via ? sprintf( __( '%s, with AI', 'openplug-translations' ), $name ) : $line->via;
	}

	/**
	 * Prints some lines.
	 *
	 * @param object[] $lines   Lines.
	 * @param array[]  $members Plugins, from the suite, for name and icon.
	 * @param bool     $day     Whether the day is written too.
	 */
	private static function show( array $lines, array $members, $day = false ) {
		echo '<ul class="openplug-changes">';
		foreach ( $lines as $line ) {
			$member = isset( $members[ $line->plugin ] ) ? $members[ $line->plugin ] : array();
			$time   = strtotime( $line->made . ' UTC' );
			echo '<li' . ( $line->undone ? ' class="is-undone"' : '' ) . '><span class="openplug-icon" aria-hidden="true">' . ( isset( $member['icon'] ) ? Suite::svg( $member['icon'] ) : '' ) . '</span><div><strong>' . esc_html( $line->text ) . '</strong>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Cleaned by svg().
			if ( '' !== $line->detail ) {
				echo ' ' . ( '' !== $line->url ? '<a href="' . esc_url( $line->url ) . '">' . esc_html( $line->detail ) . '</a>' : '<span>' . esc_html( $line->detail ) . '</span>' );
			}
			if ( $line->undone ) {
				echo ' <span class="openplug-tag">' . esc_html__( 'Taken back', 'openplug-translations' ) . '</span>';
			}
			$told = array_filter(
				array(
					$day ? wp_date( get_option( 'date_format' ), $time ) : '',
					wp_date( get_option( 'time_format' ), $time ),
					self::who( $line ),
					isset( $member['name'] ) ? $member['name'] : '',
				)
			);
			echo '<p class="openplug-from">' . esc_html( implode( ' · ', $told ) ) . '</p>';
			self::show_lines( $line );
			echo '</div>' . self::button( $line ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped there.
		}
		echo '</ul>';
	}

	/**
	 * Prints what each thing was and is, closed.
	 *
	 * @param object $line Line.
	 */
	private static function show_lines( $line ) {
		$lines = '' === $line->lines_json ? array() : (array) json_decode( $line->lines_json, true );
		if ( ! $lines ) {
			return;
		}
		$none = '<i>' . esc_html__( 'empty', 'openplug-translations' ) . '</i>';
		echo '<details><summary>' . esc_html__( 'What changed', 'openplug-translations' ) . '</summary><table><thead><tr><td></td><th scope="col">' . esc_html__( 'Before', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'After', 'openplug-translations' ) . '</th></tr></thead><tbody>';
		foreach ( $lines as $one ) {
			$one = array_pad( $one, 3, '' );
			echo '<tr><th scope="row">' . esc_html( $one[0] ) . '</th><td data-name="' . esc_attr__( 'Before', 'openplug-translations' ) . '">' . ( '' === $one[1] ? $none : esc_html( $one[1] ) ) . '</td><td data-name="' . esc_attr__( 'After', 'openplug-translations' ) . '">' . ( '' === $one[2] ? $none : esc_html( $one[2] ) ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		}
		echo '</tbody></table></details>';
	}

	/**
	 * The button that goes back, or the reason why there is none.
	 *
	 * @param object $line Line.
	 * @return string HTML.
	 */
	private static function button( $line ) {
		if ( '' === $line->way_back ) {
			return '<span class="openplug-from">' . esc_html( $line->undone ? '' : __( 'No way back', 'openplug-translations' ) ) . '</span>';
		}
		$page = self::page( $line->way_back );
		if ( $page ) {
			return '<a class="button" href="' . esc_url( $page ) . '">' . esc_html__( 'Go back…', 'openplug-translations' ) . '<span class="screen-reader-text">: ' . esc_html( $line->text ) . '</span></a>';
		}
		$ask = $line->again && ! $line->undone ? ' data-openplug-confirm="' . esc_attr__( 'The same thing was changed again after this. Undo puts back what there was before this change, and the later one is lost too. You can do it again from here.', 'openplug-translations' ) . '" data-openplug-yes="' . esc_attr__( 'Undo', 'openplug-translations' ) . '"' : '';
		return '<a class="button" href="' . esc_url( self::address( (int) $line->id, (bool) $line->undone ) ) . '"' . $ask . '>' . esc_html( $line->undone ? __( 'Do it again', 'openplug-translations' ) : __( 'Undo', 'openplug-translations' ) ) . '<span class="screen-reader-text">: ' . esc_html( $line->text ) . '</span></a>';
	}

	/**
	 * Prints the last changes, for Home. Nothing when there are none.
	 *
	 * @param array[] $members Plugins.
	 */
	public static function latest( array $members ) {
		list( $lines, $total ) = self::find( array( 'size' => 4 ) );
		if ( ! $lines ) {
			return;
		}
		echo '<div class="openplug-bar"><h2 class="openplug-list-title">' . esc_html__( 'Last changes', 'openplug-translations' ) . '</h2>';
		if ( $total > count( $lines ) ) {
			echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'The whole history', 'openplug-translations' ) . '</a>';
		}
		echo '</div><div class="card openplug-panel">';
		self::show( $lines, $members, true );
		echo '</div>';
	}

	/**
	 * Prints the page, under its top.
	 *
	 * @param array[] $members Plugins.
	 */
	public static function render( array $members ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		$who    = isset( $_GET['who'] ) ? sanitize_key( $_GET['who'] ) : '';
		$who    = in_array( $who, array( 'people', 'ai', 'undone' ), true ) ? $who : '';
		$plugin = isset( $_GET['plugin'] ) ? sanitize_key( $_GET['plugin'] ) : '';
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$here = admin_url( 'admin.php?page=' . self::PAGE );
		$kept = array_filter(
			array(
				'plugin' => $plugin,
				's'      => $search,
			)
		);
		list( $lines, $total ) = self::find( compact( 'who', 'plugin', 'search', 'page' ) );
		if ( ! $lines && ! $who && ! $kept ) {
			settings()->nothing( __( 'Nothing changed yet', 'openplug-translations' ), __( 'From now on, what you, others or an AI change with these tools is written here, with a button to go back.', 'openplug-translations' ) );
			return;
		}
		$names = array(
			''       => __( 'Everything', 'openplug-translations' ),
			'people' => __( 'By people', 'openplug-translations' ),
			'ai'     => __( 'With AI', 'openplug-translations' ),
			'undone' => __( 'Taken back', 'openplug-translations' ),
		);
		echo '<div class="openplug-filters"><ul class="openplug-pills" aria-label="' . esc_attr__( 'What to show', 'openplug-translations' ) . '">';
		foreach ( $names as $name => $label ) {
			echo '<li><a href="' . esc_url( add_query_arg( rawurlencode_deep( $kept ) + ( $name ? array( 'who' => $name ) : array() ), $here ) ) . '"' . ( $name === $who ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul><form method="get" class="openplug-search"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">' . ( $who ? '<input type="hidden" name="who" value="' . esc_attr( $who ) . '">' : '' );
		echo '<label class="screen-reader-text" for="openplug-history-plugin">' . esc_html__( 'Tool', 'openplug-translations' ) . '</label><select id="openplug-history-plugin" name="plugin"><option value="">' . esc_html__( 'Every tool', 'openplug-translations' ) . '</option>';
		foreach ( $members as $slug => $member ) {
			echo '<option value="' . esc_attr( $slug ) . '"' . selected( $slug, $plugin, false ) . '>' . esc_html( $member['name'] ) . '</option>';
		}
		echo '</select><label class="screen-reader-text" for="openplug-history-search">' . esc_html__( 'Search', 'openplug-translations' ) . '</label><input type="search" id="openplug-history-search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search', 'openplug-translations' ) . '"><button type="submit" class="button hide-if-js">' . esc_html__( 'Search', 'openplug-translations' ) . '</button></form></div>';
		if ( ! $lines ) {
			settings()->nothing( __( 'Nothing found', 'openplug-translations' ), __( 'No change is like this. Try with fewer words.', 'openplug-translations' ), $here, __( 'Show everything', 'openplug-translations' ) );
			return;
		}
		$days = array();
		foreach ( $lines as $line ) {
			$days[ wp_date( 'Y-m-d', strtotime( $line->made . ' UTC' ) ) ][] = $line;
		}
		foreach ( $days as $day => $some ) {
			$name = array(
				wp_date( 'Y-m-d' )                          => __( 'Today', 'openplug-translations' ),
				wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) => __( 'Yesterday', 'openplug-translations' ),
			);
			echo '<h2 class="openplug-list-title">' . esc_html( isset( $name[ $day ] ) ? $name[ $day ] : wp_date( get_option( 'date_format' ), strtotime( $some[0]->made . ' UTC' ) ) ) . '</h2><div class="card openplug-panel">';
			self::show( $some, $members );
			echo '</div>';
		}
		$pages = (int) ceil( $total / self::SHOWN );
		if ( $pages > 1 ) {
			$links = paginate_links(
				array(
					'base'    => add_query_arg( 'paged', '%#%' ),
					'format'  => '',
					'current' => $page,
					'total'   => $pages,
				)
			);
			echo '<nav class="openplug-pages-of" aria-label="' . esc_attr__( 'Pages', 'openplug-translations' ) . '">' . wp_kses_post( $links ) . '</nav>';
		}
		/* translators: %s: number of days. */
		echo '<p class="openplug-from">' . esc_html( sprintf( __( 'Changes stay here for %s days. Passwords and keys are never written.', 'openplug-translations' ), number_format_i18n( self::DAYS ) ) ) . '</p>';
	}

	/**
	 * Lets an AI read the history and go back.
	 *
	 * @param array $plugins Plugins, by slug.
	 * @return array
	 */
	public static function declare_actions( $plugins ) {
		$best = apply_filters( 'openplug_history_keeper', null );
		if ( __CLASS__ !== $best[1] ) {
			return $plugins;
		}
		require_once __DIR__ . '/move.php';
		$plugins['openplug'] = array(
			'name'       => __( 'The whole site', 'openplug-translations' ),
			'version'    => VERSION,
			'text'       => 'What was changed on the site with every OpenPlugWP plugin, by whom, and the way back. And the move here from other plugins.',
			'url'        => admin_url( 'admin.php?page=' . self::PAGE ),
			'capability' => 'manage_options',
			'actions'    => array(
				'list-changes' => array(
					'label'       => __( 'Last changes', 'openplug-translations' ),
					'description' => 'Lists what was changed with all the OpenPlugWP plugins, the newest first: what, by whom, when, and whether it can be taken back. Use it when somebody asks what happened, or to find the change to take back.',
					'input'       => array(
						'who'    => array(
							'type'        => 'string',
							'enum'        => array( 'people', 'ai', 'undone' ),
							'description' => 'Only what people did by hand, only what was done with an AI, or only what was taken back.',
						),
						'plugin' => array(
							'type'        => 'string',
							'description' => 'Only one plugin, such as openplug-seo.',
						),
						'search' => array(
							'type'        => 'string',
							'description' => 'Words of the change, of the page, or of the values.',
						),
						'page'   => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
					),
					'returns'     => 'total, more, and changes: id (for undo-change), when, by, plugin, what, about, values (name, before, after), state (done, or taken_back), can_undo, undo_with (an action and its input, when taking it back loses something: ask the person first), changed_again (true when the same thing was changed later: undo loses that too).',
					'example'     => array( 'who' => 'ai' ),
					'run'         => array( __CLASS__, 'act_list' ),
				),
				'undo-change'  => array(
					'label'       => __( 'Undo a change', 'openplug-translations' ),
					'description' => 'Takes back one change of list-changes: puts there what there was before. On one that was taken back, does it again. If changed_again is true, tell the person first that the later change is lost too.',
					'kind'        => 'change',
					'silent'      => true, // It turns the line it is about.
					'input'       => array(
						'id' => array(
							'type'        => 'integer',
							'description' => 'Number of the change, from list-changes.',
						),
					),
					'required'    => array( 'id' ),
					'returns'     => 'done, and the change as it is now.',
					'example'     => array( 'id' => 12 ),
					'run'         => array( __CLASS__, 'act_undo' ),
				),
			) + Move::actions(),
		);
		return $plugins;
	}

	/**
	 * A line as an AI reads it.
	 *
	 * @param object $line Line.
	 * @return array
	 */
	private static function outward( $line ) {
		$page = self::page( $line->way_back );
		$way  = $page ? json_decode( $line->way_back, true )[0] : array();
		return ( $page ? array( 'undo_with' => array_diff_key( $way, array( 'page' => 1 ) ) ) : array() ) + array(
			'id'            => (int) $line->id,
			'when'          => wp_date( 'Y-m-d H:i', strtotime( $line->made . ' UTC' ) ),
			'by'            => self::who( $line ),
			'plugin'        => $line->plugin,
			'what'          => $line->text,
			'about'         => $line->detail,
			'values'        => '' === $line->lines_json ? array() : json_decode( $line->lines_json, true ),
			'state'         => $line->undone ? 'taken_back' : 'done',
			'can_undo'      => '' !== $line->way_back && ! $line->undone && ! $page,
			'changed_again' => ! empty( $line->again ),
		);
	}

	/**
	 * Action: the last changes.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function act_list( array $input ) {
		$page                  = isset( $input['page'] ) ? $input['page'] : 1;
		list( $lines, $total ) = self::find( $input );
		return array(
			'total'   => $total,
			'more'    => $page * self::SHOWN < $total,
			'changes' => array_map( array( __CLASS__, 'outward' ), $lines ),
		);
	}

	/**
	 * Action: takes a change back.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function act_undo( array $input ) {
		$line = self::turn( $input['id'] );
		return is_wp_error( $line ) ? $line : array(
			'done'   => true,
			'change' => self::outward( $line ),
		);
	}
}

History::join();

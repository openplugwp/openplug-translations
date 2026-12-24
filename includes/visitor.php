<?php
/**
 * Reads the pages of this site as somebody who is not logged in sees them: one at a time, with a
 * pause between them. It opens only addresses of this same site.
 *
 * A plugin says what to do with each page and with the end; here are the choice of the pages, the
 * progress, the button that stops it, and what to say when the hosting does not let it work.
 * It goes on by itself if who started it closes the page.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/visitor.php, not the copies.
 *
 * @package OpenPlug
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * One long look at the site, in small steps.
 */
final class Visitor {

	/**
	 * Name of the option with the work, of its job and of its requests.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * What the plugin gives: read, done and, if it needs them, pages, limit and capability.
	 *
	 * @var array
	 */
	private $plugin;

	/**
	 * Constructor. To be called on every request, because the work also goes on without who started it.
	 *
	 * @param string $name   Name, such as openplug_consent_look. uninstall.php deletes the option, and deactivation the job.
	 * @param array  $plugin read: function( array $page, array $memory ), returns the memory. See open() for the page.
	 *                       failed: function( array $page, array $memory ), the same for a page that did not answer as it should.
	 *                       done: function( array $memory, array $work ), called once at the end. See work().
	 *                       pages: function(), returns the addresses. limit: how many pages at most, 40 if not said.
	 *                       capability: who can start it.
	 */
	public function __construct( $name, array $plugin ) {
		$this->name   = $name;
		$this->plugin = $plugin + array(
			'limit'      => 40,
			'capability' => 'manage_options',
		);
		add_action( $name, array( $this, 'go_on' ) );
		add_action( 'wp_ajax_' . $name, array( $this, 'answer' ) );
		add_action( 'admin_post_' . $name, array( $this, 'answer' ) );
	}

	/**
	 * Whether an address belongs to this site: same name, same door.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function is_ours( $url ) {
		// Browsers, PHP and the library that opens the address may not read these in the same way.
		if ( ! is_string( $url ) || preg_match( '/[\s\\\\\x00-\x1f\x7f]/', $url ) || ! preg_match( '~^https?://[^/?#@]+(?:[/?#]|$)~i', $url ) ) {
			return false;
		}
		$home = wp_parse_url( home_url() );
		$that = wp_parse_url( $url );
		if ( ! $that || empty( $that['host'] ) || strtolower( $that['host'] ) !== strtolower( $home['host'] ) ) {
			return false;
		}
		$door = static function ( $parts ) {
			return isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
		};
		return $door( $that ) === $door( $home ) || ( ! isset( $that['port'] ) && ! isset( $home['port'] ) );
	}

	/**
	 * Opens one page of this site, without cookies and without login.
	 *
	 * @param string $url     Address.
	 * @param int    $seconds How long to wait.
	 * @return array url (where it ended), status, html, headers (name => value), cookies (name => days, 0 until the
	 *               browser closes), problem (empty, or: elsewhere, password, refused, closed, slow, broken, other) and detail.
	 */
	public static function open( $url, $seconds = 15 ) {
		$page = array(
			'url'     => $url,
			'status'  => 0,
			'html'    => '',
			'headers' => array(),
			'cookies' => array(),
			'problem' => '',
			'detail'  => '',
		);
		for ( $jump = 0; $jump < 4; $jump++ ) {
			if ( ! self::is_ours( $page['url'] ) ) {
				$page['problem'] = 'elsewhere';
				return $page;
			}
			$arguments = array(
				'timeout'             => $seconds,
				'redirection'         => 0, // Each one is looked at before going there.
				'limit_response_size' => 4 * MB_IN_BYTES,
				'user-agent'          => 'Mozilla/5.0 (compatible; OpenPlugWP; ' . home_url( '/' ) . ')',
				'headers'             => array( 'Accept' => 'text/html,application/xhtml+xml' ),
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions -- WordPress filter for requests to the same site.
			);
			// The password of the web server, on a site not public yet. WordPress does the same when it checks itself.
			if ( isset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.PHP.DiscouragedPHPFunctions -- Goes back as it came, to the same site.
				$arguments['headers']['Authorization'] = 'Basic ' . base64_encode( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) . ':' . wp_unslash( $_SERVER['PHP_AUTH_PW'] ) );
			}
			$response = wp_safe_remote_get( $page['url'], $arguments );
			if ( is_wp_error( $response ) ) {
				$page['detail']  = $response->get_error_message();
				$page['problem'] = preg_match( '/timed? ?out|cURL error 28/i', $page['detail'] ) ? 'slow' : 'closed';
				return $page;
			}
			$page['status']  = (int) wp_remote_retrieve_response_code( $response );
			$headers         = wp_remote_retrieve_headers( $response );
			$page['headers'] = array_change_key_case( is_object( $headers ) ? $headers->getAll() : (array) $headers );
			foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
				$expires = $cookie->expires ? (int) $cookie->expires : 0;
				if ( ! $expires || $expires > time() ) {
					$page['cookies'][ $cookie->name ] = $expires ? (int) ceil( ( $expires - time() ) / DAY_IN_SECONDS ) : 0;
				}
			}
			$to = wp_remote_retrieve_header( $response, 'location' );
			$to = is_array( $to ) ? reset( $to ) : $to;
			if ( $page['status'] < 300 || $page['status'] > 399 || ! $to ) {
				break;
			}
			$page['url'] = \WP_Http::make_absolute_url( $to, $page['url'] );
		}
		$type = isset( $page['headers']['content-type'] ) ? (string) ( is_array( $page['headers']['content-type'] ) ? reset( $page['headers']['content-type'] ) : $page['headers']['content-type'] ) : 'text/html';
		if ( 401 === $page['status'] ) {
			$page['problem'] = 'password';
		} elseif ( in_array( $page['status'], array( 403, 406, 429 ), true ) ) {
			$page['problem'] = 'refused';
		} elseif ( $page['status'] >= 500 ) {
			$page['problem'] = 'broken';
		} elseif ( $page['status'] >= 300 || ! preg_match( '~text/html|application/xhtml~i', $type ) ) {
			$page['problem'] = 'other';
		} else {
			$page['html'] = (string) wp_remote_retrieve_body( $response );
		}
		$page['detail'] = $page['problem'] ? (string) $page['status'] : '';
		return $page;
	}

	/**
	 * What to tell who looks after the site when its pages can't be read.
	 *
	 * @param array $page See open().
	 * @return string What happened and what to do.
	 */
	public static function explain( array $page ) {
		switch ( $page['problem'] ) {
			case 'password':
				return __( 'The site asks for a password before showing its pages. Try again when it is public, or take the password away for a few minutes.', 'openplug-translations' );
			case 'refused':
				/* translators: %s: number of an error, such as 403. */
				return sprintf( __( 'Your server, or a security service in front of it, refused to show the page (error %s). Ask your hosting to accept the requests that the site makes to itself, then try again.', 'openplug-translations' ), $page['detail'] );
			case 'slow':
				return __( 'Your server did not answer in time. It may be busy, or your hosting may not let a site open its own pages. Try again later. If it happens again, ask your hosting to allow "loopback requests".', 'openplug-translations' );
			case 'closed':
				/* translators: %s: message of the server. */
				return sprintf( __( 'Your hosting does not let the site open its own pages. Ask them to allow "loopback requests", then try again. The server said: %s', 'openplug-translations' ), $page['detail'] );
			case 'broken':
				/* translators: %s: number of an error, such as 500. */
				return sprintf( __( 'The page answered with an error (%s). Open your site: if you see it too, that comes first.', 'openplug-translations' ), $page['detail'] );
			case 'elsewhere':
				return __( 'The page leads to another address, which is not of this site. Look at the address of the site in Settings, General.', 'openplug-translations' );
			case '':
				return '';
		}
		return __( 'The address did not answer with a page.', 'openplug-translations' );
	}

	/**
	 * Chooses the pages that say the most about a site: the home, the pages, and the newest of everything else.
	 *
	 * @param int $limit How many.
	 * @return array{0:string[],1:int} Addresses, and how many the site has in all.
	 */
	public static function pages( $limit ) {
		$lists = array();
		$more  = 0; // Pages of the lists that are longer than the limit.
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' === $type || ! is_post_type_viewable( $type ) ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'has_password' => false,
					'numberposts'  => $limit,
					'orderby'      => 'modified',
					'fields'       => 'ids',
					'lang'         => '', // Every language.
				)
			);
			if ( $ids ) {
				$lists[ $type ] = array_map( 'get_permalink', $ids );
			}
			if ( count( $ids ) >= $limit ) { // Those with a password are counted too: here it is enough to know how far we are.
				$counts = wp_count_posts( $type );
				$more  += max( 0, ( isset( $counts->publish ) ? (int) $counts->publish : 0 ) - count( $ids ) );
			}
		}
		if ( isset( $lists['page'] ) ) { // Two pages for each of the others: they differ more.
			$half              = (int) ceil( count( $lists['page'] ) / 2 );
			$lists['page-two'] = array_slice( $lists['page'], $half );
			$lists['page']     = array_slice( $lists['page'], 0, $half );
		}
		$urls = array( home_url( '/' ) );
		for ( $place = 0; $place < $limit; $place++ ) {
			foreach ( $lists as $list ) {
				if ( isset( $list[ $place ] ) && self::is_ours( $list[ $place ] ) ) {
					$urls[] = $list[ $place ];
				}
			}
		}
		$urls = array_values( array_unique( $urls ) );
		return array( array_slice( $urls, 0, $limit ), count( $urls ) + $more );
	}

	/**
	 * The work as it is now, read again from the database: another request may be doing it.
	 *
	 * @return array state (none, running, done, stopped, blocked), left (addresses), read, failed, total, all (pages
	 *               of the site), by (person or week), why (when blocked), started, touched and memory.
	 */
	public function work() {
		wp_cache_delete( $this->name, 'options' );
		$work = get_option( $this->name );
		return ( is_array( $work ) ? $work : array() ) + array(
			'id'      => '',
			'state'   => 'none',
			'left'    => array(),
			'read'    => 0,
			'failed'  => 0,
			'in_row'  => 0,
			'total'   => 0,
			'all'     => 0,
			'by'      => 'person',
			'why'     => '',
			'started' => 0,
			'touched' => 0,
			'memory'  => array(),
		);
	}

	/**
	 * Starts from the first page.
	 *
	 * @param string $by person, or week when nobody is looking.
	 */
	public function start( $by = 'person' ) {
		list( $urls, $all ) = isset( $this->plugin['pages'] ) ? call_user_func( $this->plugin['pages'] ) : self::pages( $this->plugin['limit'] );
		update_option(
			$this->name,
			array(
				'id'      => wp_generate_password( 12, false ),
				'state'   => 'running',
				'left'    => $urls,
				'total'   => count( $urls ),
				'all'     => $all,
				'by'      => $by,
				'started' => time(),
			) + $this->work_empty(),
			false
		);
		$this->plan( 60 );
	}

	/**
	 * What a new work forgets of the one before.
	 *
	 * @return array
	 */
	private function work_empty() {
		return array(
			'read'    => 0,
			'failed'  => 0,
			'in_row'  => 0,
			'why'     => '',
			'touched' => 0,
			'memory'  => array(),
		);
	}

	/**
	 * Stops. What was read so far is kept.
	 */
	public function stop() {
		$work = $this->work();
		if ( 'running' === $work['state'] ) {
			$this->end( $work, 'stopped' );
		}
	}

	/**
	 * Plans to go on without who started it.
	 *
	 * @param int $seconds In how many seconds.
	 */
	private function plan( $seconds ) {
		$planned = wp_next_scheduled( $this->name );
		if ( $planned && $planned > time() + 20 ) {
			return;
		}
		wp_clear_scheduled_hook( $this->name );
		wp_schedule_single_event( time() + $seconds, $this->name );
	}

	/**
	 * Ends, and hands over what was found.
	 *
	 * @param array  $work  Work.
	 * @param string $state done, stopped or blocked.
	 */
	private function end( array $work, $state ) {
		$work['state'] = $state;
		$memory        = $work['memory'];
		update_option( $this->name, array( 'memory' => array(), 'left' => array() ) + $work, false );
		wp_clear_scheduled_hook( $this->name );
		call_user_func( $this->plugin['done'], $memory, $work );
	}

	/**
	 * Reads the next page. Only one request at a time does.
	 *
	 * @return array Work.
	 */
	public function step() {
		global $wpdb;
		$lock  = md5( DB_NAME . $wpdb->prefix . $this->name ); // Many sites can share one server of databases.
		$quiet = $wpdb->suppress_errors();
		$turn  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $quiet );
		if ( '0' === $turn ) {
			return $this->work();
		}
		$work = $this->work();
		if ( 'running' === $work['state'] && $work['left'] ) {
			$page = self::open( $work['left'][0] ) + array( 'asked' => $work['left'][0] );
			$now  = $this->work();
			// Stopped, or started again, while the page was coming.
			if ( $now['id'] !== $work['id'] || 'running' !== $now['state'] ) {
				$work = $now;
			} else {
				array_shift( $work['left'] );
				$work['touched'] = time();
				if ( '' === $page['problem'] ) {
					$work['memory'] = call_user_func( $this->plugin['read'], $page, $work['memory'] );
					$work['in_row'] = 0;
					++$work['read'];
				} else {
					++$work['failed'];
					if ( isset( $this->plugin['failed'] ) ) {
						$work['memory'] = call_user_func( $this->plugin['failed'], $page, $work['memory'] );
					}
					// A page that leads elsewhere, or is not there any more, says nothing about the hosting.
					if ( in_array( $page['problem'], array( 'password', 'refused', 'closed', 'slow', 'broken' ), true ) ) {
						++$work['in_row'];
						$work['why'] = self::explain( $page );
					}
				}
				if ( $work['in_row'] >= ( $work['read'] ? 3 : 2 ) || ( ! $work['left'] && ! $work['read'] ) ) {
					$work['why'] = $work['why'] ? $work['why'] : self::explain( $page );
					$this->end( $work, 'blocked' );
					$work['state'] = 'blocked';
				} elseif ( ! $work['left'] ) {
					$this->end( $work, 'done' );
					$work['state'] = 'done';
				} else {
					update_option( $this->name, $work, false );
					$this->plan( 60 );
				}
			}
		}
		if ( '1' === $turn ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB
		}
		return $work;
	}

	/**
	 * Goes on when nobody is looking: some pages each time, slowly.
	 */
	public function go_on() {
		$work = $this->work();
		if ( 'running' !== $work['state'] ) {
			return;
		}
		if ( $work['touched'] > time() - 15 ) {
			$this->plan( 60 ); // Somebody has the page open, and goes on from there.
			return;
		}
		$end = time() + 20;
		do {
			$work = $this->step();
			if ( 'running' !== $work['state'] ) {
				return;
			}
			sleep( $this->pause( true ) );
		} while ( time() < $end );
		$this->plan( 30 );
	}

	/**
	 * Seconds to wait between two pages, not to weigh on the site.
	 *
	 * @param bool $alone Whether nobody is waiting.
	 * @return int
	 */
	private function pause( $alone ) {
		/**
		 * Filters the seconds between two pages.
		 *
		 * @param int    $seconds Seconds.
		 * @param string $name    Name of the work, such as openplug_consent_look.
		 */
		return max( 0, (int) apply_filters( 'openplug_visitor_pause', $alone ? 3 : 1, $this->name ) );
	}

	/**
	 * Says how far the work is, in words.
	 *
	 * @param array $work Work.
	 * @return string
	 */
	private function tell( array $work ) {
		$seen = $work['read'] + $work['failed'];
		if ( 'running' === $work['state'] ) {
			$next = isset( $work['left'][0] ) ? (string) wp_parse_url( $work['left'][0], PHP_URL_PATH ) : '';
			/* translators: 1: number of a page, 2: number of pages, 3: address. */
			return sprintf( __( 'Page %1$s of %2$s: %3$s', 'openplug-translations' ), number_format_i18n( min( $work['total'], $seen + 1 ) ), number_format_i18n( $work['total'] ), rawurldecode( $next ? $next : '/' ) );
		}
		return 'blocked' === $work['state'] ? $work['why'] : __( 'Done.', 'openplug-translations' );
	}

	/**
	 * Answers to the page: start, one more step, stop.
	 */
	public function answer() {
		check_ajax_referer( $this->name );
		if ( ! current_user_can( $this->plugin['capability'] ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'openplug-translations' ), '', array( 'response' => 403 ) );
		}
		$what = isset( $_POST['what'] ) ? sanitize_key( $_POST['what'] ) : '';
		if ( 'start' === $what ) {
			$this->start();
		} elseif ( 'stop' === $what ) {
			$this->stop();
		} elseif ( 'step' === $what ) {
			$this->step();
		}
		if ( ! wp_doing_ajax() ) {
			$back = wp_get_referer();
			wp_safe_redirect( $back ? $back : admin_url() );
			exit;
		}
		$work = $this->work();
		wp_send_json_success(
			array(
				'state'   => $work['state'],
				'done'    => $work['read'] + $work['failed'],
				'total'   => $work['total'],
				'message' => $this->tell( $work ),
				'pause'   => $this->pause( false ) * 1000,
			)
		);
	}

	/**
	 * Prints the button and, while it works, how far it is and the button that stops it.
	 * The page is loaded again at the end, to show what was found.
	 *
	 * @param string $button Text of the button, or empty when something else starts it: see visitor.js.
	 * @param bool   $main   Whether it is the main button of the page.
	 * @param bool   $inside Whether it is printed inside a form, where another can't be.
	 */
	public function render( $button, $main = false, $inside = false ) {
		wp_enqueue_script( 'openplug-translations-visitor', plugins_url( 'visitor.js', __FILE__ ), array(), VERSION, true );
		$work = $this->work();
		$runs = 'running' === $work['state'];
		$data = array(
			'url'    => admin_url( 'admin-ajax.php' ),
			'action' => $this->name,
			'nonce'  => wp_create_nonce( $this->name ),
			'state'  => $work['state'],
			'lost'   => __( 'The connection was lost. The work goes on by itself on your site: come back in a few minutes.', 'openplug-translations' ),
		);
		echo $inside ? '<div' : '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
		echo ' class="openplug-visitor" data-openplug-visitor="' . esc_attr( wp_json_encode( $data ) ) . '">';
		if ( ! $inside ) {
			echo '<input type="hidden" name="action" value="' . esc_attr( $this->name ) . '">';
			wp_nonce_field( $this->name );
		}
		if ( '' !== $button ) {
			echo '<button type="' . ( $inside ? 'button' : 'submit' ) . '" name="what" value="start" class="button' . ( $main ? ' button-primary' : '' ) . '"' . ( $runs ? ' hidden' : '' ) . '>' . esc_html( $button ) . '</button>';
		}
		echo '<div class="openplug-visitor-progress"' . ( $runs ? '' : ' hidden' ) . '><progress max="' . (int) max( 1, $work['total'] ) . '" value="' . (int) ( $work['read'] + $work['failed'] ) . '" aria-label="' . esc_attr__( 'Pages read', 'openplug-translations' ) . '"></progress><p role="status">' . esc_html( $runs ? $this->tell( $work ) : '' ) . '</p>';
		echo '<p><button type="' . ( $inside ? 'button' : 'submit' ) . '" name="what" value="stop" class="button">' . esc_html__( 'Stop', 'openplug-translations' ) . '</button> <span class="description">' . esc_html__( 'You can close this page: it goes on by itself.', 'openplug-translations' ) . '</span></p></div>';
		echo $inside ? '</div>' : '</form>';
	}
}

<?php
/**
 * New versions, for the copies that come from openplugwp.com.
 *
 * WordPress asks this file when it looks for updates, and shows the answer like any other. A version is offered only if
 * its signature is ours, and its package is checked again, before it is opened, when it is installed. The keys that
 * sign are not on the server of the site: who gets into it can send nothing to the sites of others.
 *
 * The copies from WordPress.org don't have this file: their updates come from there.
 *
 * Shared by the OpenPlugWP plugins: edit sdk/ui/versions.php, not the copies.
 *
 * @package OpenPlug
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Looks for new versions, and lets in only those with our signature.
 */
final class Versions {

	/**
	 * Number of this copy: raise it at every change. The highest one on the site does the work.
	 */
	const NUMBER = 1;

	/**
	 * The list of the versions, the same for everybody.
	 */
	const FEED = 'https://openplugwp.com/updates.json';

	/**
	 * Where the packages are.
	 */
	const DOWNLOADS = 'https://openplugwp.com/downloads/';

	/**
	 * Public keys: the one in use, and one kept aside for the day the first has to be changed.
	 */
	const KEYS = array( 'a2vhRUqL5B9UDoAq8p7cSRLUnQYFTKgqbWlMp18pTMw=', '6RZHgLbunQ3Wb9waEUrR6CsOaaa3gixwV0fkzfiGvxM=' );

	/**
	 * What was read in this request, false if nothing came.
	 *
	 * @var array|false|null
	 */
	private static $feed = null;

	/**
	 * Takes part in the choice of who looks for updates, also for our plugins that are turned off.
	 */
	public static function join() {
		add_filter(
			'openplug_updates_reader',
			static function ( $best ) {
				return is_array( $best ) && $best[0] >= self::NUMBER ? $best : array( self::NUMBER, __CLASS__ );
			}
		);
		add_filter( 'update_plugins_openplugwp.com', array( __CLASS__, 'offer' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'fetch' ), 10, 4 );
		add_filter( 'plugins_api', array( __CLASS__, 'describe' ), 10, 3 );
	}

	/**
	 * Whether this is the newest copy on the site.
	 *
	 * @return bool
	 */
	private static function is_chosen() {
		$best = apply_filters( 'openplug_updates_reader', null );
		return is_array( $best ) && __CLASS__ === $best[1];
	}

	/**
	 * Tells WordPress the version there is of a plugin of ours.
	 *
	 * @param array|false $update What others answered.
	 * @param array       $data   Headers of the plugin.
	 * @param string      $file   Its main file, from the folder of the plugins.
	 * @return array|false
	 */
	public static function offer( $update, $data, $file ) {
		$slug = dirname( $file );
		if ( $update || ! self::is_chosen() || "$slug/$slug.php" !== $file ) {
			return $update;
		}
		$new = self::version( $slug );
		if ( ! $new ) {
			return $update;
		}
		return array(
			'slug'         => $slug,
			'version'      => $new['version'],
			'url'          => "https://openplugwp.com/plugins/$slug/",
			// Not an address: if none of our plugins is on when it is installed, nobody could check it, and WordPress stops.
			'package'      => "openplug:$slug:{$new['version']}",
			'requires'     => $new['requires'],
			'requires_php' => $new['requires_php'],
			'tested'       => $new['tested'],
			'openplug'     => array(
				'sha256'    => $new['sha256'],
				'signature' => $new['signature'],
			),
		);
	}

	/**
	 * Downloads a package of ours, and gives it to WordPress only if it is the signed one.
	 *
	 * @param bool|string|\WP_Error $reply    What others answered.
	 * @param string                $package  What to download.
	 * @param \WP_Upgrader          $upgrader Who installs.
	 * @param array                 $extra    What is being installed.
	 * @return bool|string|\WP_Error Path of the file.
	 */
	public static function fetch( $reply, $package, $upgrader, $extra = array() ) {
		if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, 'openplug:' ) || ! self::is_chosen() ) {
			return $reply;
		}
		$file  = is_array( $extra ) && isset( $extra['plugin'] ) ? (string) $extra['plugin'] : '';
		$slug  = dirname( $file );
		$list  = get_site_transient( 'update_plugins' );
		$offer = isset( $list->response[ $file ]->openplug ) ? (array) $list->response[ $file ]->openplug : array();
		$parts = explode( ':', $package );
		$new   = array(
			'version'   => isset( $parts[2] ) ? $parts[2] : '',
			'sha256'    => isset( $offer['sha256'] ) ? $offer['sha256'] : '',
			'signature' => isset( $offer['signature'] ) ? $offer['signature'] : '',
		);
		// Everything again: what is kept in the database may have been changed since it was offered.
		if ( "$slug/$slug.php" !== $file || count( $parts ) !== 3 || $slug !== $parts[1] || ! self::is_signed( $slug, $new ) ) {
			return self::refuse();
		}
		$data = get_file_data( WP_PLUGIN_DIR . '/' . $file, array( 'version' => 'Version' ) );
		if ( ! version_compare( $new['version'], $data['version'], '>' ) ) {
			return new \WP_Error( 'openplug_old', __( 'This version is not newer than the one you have. Nothing was changed.', 'openplug-translations' ) );
		}
		$upgrader->skin->feedback( 'downloading_package', self::DOWNLOADS . "$slug-{$new['version']}.zip" );
		$path = wp_tempnam( "$slug.zip" );
		if ( ! $path ) {
			return new \WP_Error( 'http_no_file', __( 'The server has no place for the new version. Nothing was changed.', 'openplug-translations' ) );
		}
		$options = self::options( 300 ) + array(
			'stream'   => true,
			'filename' => $path,
		);
		$answer  = wp_safe_remote_get( self::DOWNLOADS . "$slug-{$new['version']}.zip", $options );
		$code    = wp_remote_retrieve_response_code( $answer );
		if ( is_wp_error( $answer ) || 200 !== $code ) {
			wp_delete_file( $path );
			/* translators: %s: reason. */
			return new \WP_Error( 'download_failed', sprintf( __( 'The new version could not be downloaded (%s). Nothing was changed: try again later.', 'openplug-translations' ), is_wp_error( $answer ) ? $answer->get_error_message() : $code ) );
		}
		if ( ! hash_equals( $new['sha256'], (string) hash_file( 'sha256', $path ) ) ) {
			wp_delete_file( $path );
			return self::refuse();
		}
		return $path;
	}

	/**
	 * The answer to a package that is not ours.
	 *
	 * @return \WP_Error
	 */
	private static function refuse() {
		return new \WP_Error( 'openplug_signature', __( 'This package is not the one that OpenPlugWP signed, so it was not opened. Nothing was changed. Look for updates again: if it goes on, tell us on GitHub.', 'openplug-translations' ) );
	}

	/**
	 * What a new version brings, in the window that WordPress opens.
	 *
	 * @param false|object|array $result What others answered.
	 * @param string             $action What is asked.
	 * @param object             $args   About which plugin.
	 * @return false|object|array
	 */
	public static function describe( $result, $action, $args ) {
		$slug = 'plugin_information' === $action && isset( $args->slug ) ? (string) $args->slug : '';
		if ( $result || 0 !== strpos( $slug, 'openplug-' ) || ! self::is_chosen() ) {
			return $result;
		}
		// One of ours that comes from WordPress.org is described there.
		$path = WP_PLUGIN_DIR . "/$slug/$slug.php";
		$data = is_file( $path ) ? get_file_data( $path, array( 'uri' => 'Update URI' ) ) : array( 'uri' => '' );
		$new  = 'openplugwp.com' === wp_parse_url( $data['uri'], PHP_URL_HOST ) ? self::version( $slug ) : null;
		if ( ! $new ) {
			return $result;
		}
		$changes = '';
		foreach ( $new['changes'] as $number => $lines ) {
			$changes .= '<h4>' . esc_html( $number ) . '</h4><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></ul>';
		}
		return (object) array(
			'name'          => $new['name'],
			'slug'          => $slug,
			'version'       => $new['version'],
			'author'        => '<a href="https://openplugwp.com/">OpenPlugWP</a>',
			'homepage'      => "https://openplugwp.com/plugins/$slug/",
			'requires'      => $new['requires'],
			'requires_php'  => $new['requires_php'],
			'tested'        => $new['tested'],
			'download_link' => "openplug:$slug:{$new['version']}",
			'sections'      => array( 'changelog' => $changes ),
		);
	}

	/**
	 * The version there is of a plugin, if its signature is ours.
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	private static function version( $slug ) {
		if ( null === self::$feed ) {
			self::$feed = self::read();
		}
		$one = is_array( self::$feed ) && isset( self::$feed[ $slug ] ) && is_array( self::$feed[ $slug ] ) ? self::$feed[ $slug ] : array();
		$new = array( 'changes' => array() );
		foreach ( array( 'name', 'version', 'sha256', 'signature', 'requires', 'requires_php', 'tested' ) as $name ) {
			$new[ $name ] = isset( $one[ $name ] ) && is_string( $one[ $name ] ) ? sanitize_text_field( substr( $one[ $name ], 0, 200 ) ) : '';
		}
		foreach ( isset( $one['changes'] ) && is_array( $one['changes'] ) ? array_slice( $one['changes'], 0, 10 ) : array() as $number => $lines ) {
			$new['changes'][ (string) $number ] = array_filter( (array) $lines, 'is_string' );
		}
		return self::is_signed( $slug, $new ) ? $new : null;
	}

	/**
	 * Reads the list. It does not say which site asks, nor which plugins it has.
	 *
	 * @return array|false By slug.
	 */
	private static function read() {
		/**
		 * Whether to look for new versions on openplugwp.com.
		 *
		 * @param bool $look True.
		 */
		if ( ! apply_filters( 'openplug_updates', true ) ) {
			return false;
		}
		$answer = wp_safe_remote_get( self::FEED, self::options( 10 ) + array( 'limit_response_size' => MB_IN_BYTES ) );
		$list   = 200 === wp_remote_retrieve_response_code( $answer ) ? json_decode( wp_remote_retrieve_body( $answer ), true ) : null;
		return isset( $list['plugins'] ) && is_array( $list['plugins'] ) ? $list['plugins'] : false;
	}

	/**
	 * How our server is asked. WordPress would write the address of the site in the name of the browser.
	 *
	 * @param int $seconds How long to wait.
	 * @return array
	 */
	private static function options( $seconds ) {
		return array(
			'timeout'    => $seconds,
			'user-agent' => 'OpenPlugWP',
		);
	}

	/**
	 * Whether a version was signed by us: the signature is for one plugin, one number and one package.
	 *
	 * @param string $slug Slug.
	 * @param array  $new  version, sha256 and signature.
	 * @return bool
	 */
	private static function is_signed( $slug, array $new ) {
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) || ! preg_match( '/^openplug-[a-z]+$/D', $slug ) || ! preg_match( '/^\d+\.\d+\.\d+$/D', $new['version'] ) || ! preg_match( '/^[0-9a-f]{64}$/D', $new['sha256'] ) ) {
			return false;
		}
		$signature = base64_decode( $new['signature'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- How a signature is written.
		if ( ! is_string( $signature ) || 64 !== strlen( $signature ) ) {
			return false;
		}
		foreach ( self::KEYS as $key ) {
			try {
				if ( sodium_crypto_sign_verify_detached( $signature, "openplug\n$slug\n{$new['version']}\n{$new['sha256']}", base64_decode( $key, true ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
					return true;
				}
			} catch ( \Exception $error ) { // SodiumException, for a key that is not one.
				unset( $error );
			}
		}
		return false;
	}
}
Versions::join();

<?php
/**
 * The first steps: the languages, the words of WordPress, where visitors change language, and who writes the first version.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Address of the first step.
 *
 * @return string
 */
function first_step_url() {
	return current_user_can( 'manage_options' ) ? settings()->url( '', array( 'setup' => 'languages' ) ) : '';
}

/**
 * The steps.
 *
 * @return array[]
 */
function setup_steps() {
	return array(
		'languages' => array(
			'short'  => __( 'Languages', 'openplug-translations' ),
			'title'  => __( 'Which languages do you want to add?', 'openplug-translations' ),
			/* translators: %s: name of a language. */
			'text'   => sprintf( __( 'Your site is in %s, and it stays as it is. Nothing appears on the site yet.', 'openplug-translations' ), '<strong>' . esc_html( main_language()['name'] ) . '</strong>' ),
			'render' => __NAMESPACE__ . '\\step_languages',
			'save'   => __NAMESPACE__ . '\\save_step_languages',
		),
		'words'     => array(
			'short'  => __( 'Words of WordPress', 'openplug-translations' ),
			'title'  => __( 'Shall we download the words of WordPress?', 'openplug-translations' ),
			'text'   => esc_html__( 'WordPress writes some words by itself, such as dates, “Search” and “Leave a comment”.', 'openplug-translations' ),
			'render' => __NAMESPACE__ . '\\step_words',
			'save'   => __NAMESPACE__ . '\\save_step_words',
		),
		'switcher'  => array(
			'short'  => __( 'Changing language', 'openplug-translations' ),
			'title'  => __( 'Where do visitors change language?', 'openplug-translations' ),
			'text'   => esc_html__( 'Below is your home page as it will be. Visitors see it when the first translated page is online.', 'openplug-translations' ),
			'fields' => array_keys( switcher_fields() ),
			'render' => static function () {
				if ( is_active() ) {
					render_site_preview();
				}
			},
		),
		'home'      => array(
			'short'  => __( 'First version', 'openplug-translations' ),
			'title'  => __( 'Who writes the first version?', 'openplug-translations' ),
			'text'   => esc_html__( 'You can change your mind at any time, and mix the three. Visitors see nothing until you publish.', 'openplug-translations' ),
			'render' => __NAMESPACE__ . '\\step_home',
			'button' => __( 'Begin', 'openplug-translations' ),
			'skip'   => __( 'I start later', 'openplug-translations' ),
			'save'   => __NAMESPACE__ . '\\save_step_home',
		),
	);
}

/**
 * The page to start with: the home, or the first one there is.
 *
 * @return \WP_Post|null
 */
function page_to_start() {
	$front = front_page() ? get_post( front_page() ) : null;
	if ( $front && 'publish' === $front->post_status ) {
		return $front;
	}
	$found = get_posts(
		array(
			'post_type'   => array_values( array_intersect( array( 'page', 'post' ), translatable_types() ) ),
			'numberposts' => 1,
			'orderby'     => 'type date',
			'order'       => 'ASC',
			QUERY_VAR     => main_language()['code'],
		)
	);
	return $found ? $found[0] : null;
}

/**
 * Step one: the languages.
 */
function step_languages() {
	foreach ( import_todo() as $offer ) {
		echo '<div class="openplug-found"><p>' . esc_html( $offer['title'] . '.' ) . ' <a href="' . esc_url( $offer['url'] ) . '">' . esc_html( $offer['button'] ) . '</a></p></div>';
	}
	if ( other_languages() ) {
		/* translators: %s: names of languages. */
		echo '<div class="openplug-found"><p>' . esc_html( sprintf( __( 'Already there: %s.', 'openplug-translations' ), implode( ', ', wp_list_pluck( other_languages(), 'name' ) ) ) ) . '</p></div>';
	}
	render_picker();
	/* translators: %s: name of a language. */
	echo '<p class="description">' . esc_html( sprintf( __( 'Are your pages not written in %s?', 'openplug-translations' ), main_language()['name'] ) ) . ' <a href="' . esc_url( admin_url( 'options-general.php#WPLANG' ) ) . '">' . esc_html__( 'Say so in Settings, General, then come back', 'openplug-translations' ) . '</a>.</p>';
}

/**
 * Adds the languages chosen.
 *
 * @return true|\WP_Error
 */
function save_step_languages() {
	$locales = sent_locales();
	if ( ! $locales && ! other_languages() ) {
		return new \WP_Error( 'openplug_language', __( 'Choose at least one language, then go on.', 'openplug-translations' ) );
	}
	list( , $failed ) = add_languages( $locales );
	if ( $failed ) {
		return $failed;
	}
	if ( ! without_files() ) {
		// English and the languages already used by WordPress have nothing to download.
		settings()->update( array( '_setup' => 'switcher' ) );
		settings()->finish( '', '', 'success', array( 'setup' => 'switcher' ) );
	}
	return true;
}

/**
 * Languages of the site whose files are not there.
 *
 * @return string[] Codes.
 */
function without_files() {
	return array_values(
		array_filter(
			array_map( 'strval', array_keys( other_languages() ) ),
			static function ( $code ) {
				return ! has_files( $code );
			}
		)
	);
}

/**
 * Step two: the files of WordPress.
 */
function step_words() {
	$missing = without_files();
	if ( ! $missing ) {
		echo '<div class="openplug-found"><p>' . esc_html__( 'They are already here: there is nothing to download.', 'openplug-translations' ) . '</p></div>';
		return;
	}
	$names = implode( ', ', array_map( __NAMESPACE__ . '\\language_name', $missing ) );
	echo '<fieldset class="openplug-choices openplug-two"><legend class="screen-reader-text">' . esc_html__( 'Words of WordPress', 'openplug-translations' ) . '</legend><label class="openplug-choice"><input type="radio" name="files" value="yes" required><span class="openplug-choice-name">' . esc_html__( 'Download them', 'openplug-translations' ) . ' <span class="openplug-tag">' . esc_html__( 'Recommended', 'openplug-translations' ) . '</span></span><span class="description">';
	/* translators: %s: names of languages. */
	echo esc_html( sprintf( __( 'From WordPress.org, for: %s.', 'openplug-translations' ), $names ) ) . '</span></label><label class="openplug-choice"><input type="radio" name="files" value="no"><span class="openplug-choice-name">' . esc_html__( 'Not now', 'openplug-translations' ) . '</span><span class="description">' . esc_html__( 'Those few words stay as they are. You can do it later in Settings.', 'openplug-translations' ) . '</span></label></fieldset><p class="description">' . esc_html__( 'WordPress.org receives the language, the version of your WordPress and the address of the site, as when you change the language in Settings, General.', 'openplug-translations' ) . '</p>';
}

/**
 * Downloads the files, if they were asked for.
 *
 * @return true|\WP_Error
 */
function save_step_words() {
	$wanted = isset( $_POST['files'] ) && 'yes' === $_POST['files']; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by the page.
	foreach ( $wanted ? without_files() : array() as $code ) {
		$done = download_files( $code );
		if ( is_wp_error( $done ) ) {
			// Not a reason to stop: the language works all the same.
			settings()->update( array( '_setup' => 'switcher' ) );
			settings()->finish( '', $done->get_error_message(), 'warning', array( 'setup' => 'switcher' ) );
		}
	}
	return true;
}

/**
 * Last step: the three ways to translate, none better than the others.
 */
function step_home() {
	$start = page_to_start();
	if ( ! $start || ! other_languages() ) {
		echo '<p>' . esc_html__( 'There is no page on the site yet: when you write one, you find it in Translations.', 'openplug-translations' ) . '</p>';
		return;
	}
	$ways = array(
		'me'      => array(
			__( 'I write it', 'openplug-translations' ),
			/* translators: %s: title of a page. */
			sprintf( __( 'We open “%s”. You write next to each sentence, and the page changes while you write. It saves by itself.', 'openplug-translations' ), post_name( $start ) ),
		),
		'ai'      => array( __( 'My AI writes it', 'openplug-translations' ), __( 'You copy a request that is ready, and give it to an AI that can open your site. It leaves drafts for you to read.', 'openplug-translations' ) ),
		'service' => array( __( 'DeepL or Google writes it', 'openplug-translations' ), __( 'With a key of yours. You see the cost before anything is sent, then you read the drafts.', 'openplug-translations' ) ),
	);
	echo '<fieldset class="openplug-choices openplug-two"><legend class="screen-reader-text">' . esc_html__( 'Who writes the first version', 'openplug-translations' ) . '</legend>';
	foreach ( $ways as $name => $way ) {
		echo '<label class="openplug-choice"><input type="radio" name="way" value="' . esc_attr( $name ) . '" required><span class="openplug-choice-name">' . esc_html( $way[0] ) . '</span><span class="description">' . esc_html( $way[1] ) . '</span></label>';
	}
	echo '</fieldset>';
}

/**
 * Opens what was chosen in the last step.
 *
 * @return true|\WP_Error
 */
function save_step_home() {
	$start = page_to_start();
	$codes = array_map( 'strval', array_keys( other_languages() ) );
	$way   = isset( $_POST['way'] ) && is_string( $_POST['way'] ) ? sanitize_key( $_POST['way'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by the page.
	if ( ! $start || ! $codes ) {
		return true;
	}
	if ( ! in_array( $way, array( 'me', 'ai', 'service' ), true ) ) {
		return new \WP_Error( 'openplug_way', __( 'Choose who writes the first version, or press “I start later”.', 'openplug-translations' ) );
	}
	settings()->update( array( '_setup' => 'done' ) );
	$urls = array(
		'me'      => translate_url( $start->ID, $codes[0] ),
		'ai'      => settings()->url( 'pages' ) . '#openplug-ways',
		'service' => settings()->url( 'pages' ) . '#openplug-auto',
	);
	wp_safe_redirect( $urls[ $way ] );
	exit;
}

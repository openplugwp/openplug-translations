<?php
/**
 * The screens of the first version written by a service: which one, what it costs, how far it is. All in one panel above
 * the list of the pages. And the buttons "Translate" of the editor and of the texts of the site.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the panel, for who runs the site.
 *
 * @param bool $missing Whether some page has no translation yet.
 */
function render_auto( $missing ) {
	$job = job();
	if ( ! current_user_can( 'manage_options' ) || ( ! $job && ! $missing && '' === service_key() ) ) {
		return;
	}
	$sent = sent_this_month();
	$open = $job || '' !== $sent['error'];
	settings()->open_panel( __( 'A first version, automatically', 'openplug-translations' ), __( 'Your AI or a translation service writes what is missing, with your own account. You read it, correct it, then publish it.', 'openplug-translations' ), ! $open, 'openplug-auto' );
	echo '<div class="openplug-body">';
	if ( ! has_service() ) {
		render_key_form();
	} else {
		render_refresh( $sent );
		echo '<div id="openplug-job" aria-live="polite" data-running="' . ( is_running( $job ) ? 1 : 0 ) . '">';
		render_job( $job );
		echo '</div>';
		if ( ! has_own_service() ) {
			echo '<div class="openplug-key">';
			if ( ! in_array( service_of( service_key() ), array( 'google', 'microsoft', 'deepl' ), true ) ) {
				echo '<p class="description">' . esc_html__( 'With the AI connected to your site, in Settings, Connectors.', 'openplug-translations' ) . '</p>';
				if ( ! defined( 'OPENPLUG_TRANSLATIONS_KEY' ) ) {
					button_form( 'forget', __( 'Use another service', 'openplug-translations' ), array(), '', 'button-link' );
				}
			} elseif ( defined( 'OPENPLUG_TRANSLATIONS_KEY' ) ) {
				/* translators: %s: name of a translation service. */
				echo '<p class="description">' . esc_html( sprintf( __( 'The key of %s is in wp-config.php.', 'openplug-translations' ), service_name() ) ) . '</p>';
			} else {
				/* translators: 1: name of a translation service, 2: last letters of the key. */
				echo '<p class="description">' . esc_html( sprintf( __( 'With your key of %1$s, that ends in %2$s.', 'openplug-translations' ), service_name(), substr( service_key(), -4 ) ) ) . '</p>';
				button_form( 'forget', __( 'Forget the key', 'openplug-translations' ), array(), __( 'Forget the key? Your translations stay. To translate automatically again you will have to enter a key.', 'openplug-translations' ), 'button-link' );
			}
			echo '</div>';
		}
	}
	echo '</div>';
	settings()->close_panel( ! $open );
}

/**
 * Prints what was sent by itself this month, when the settings ask for it.
 *
 * @param array $sent As sent_this_month() answers.
 */
function render_refresh( array $sent ) {
	if ( '' !== $sent['error'] ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The new sentences of the pages you changed were not all prepared.', 'openplug-translations' ) . ' ' . esc_html( $sent['error'] ) . '</p></div>';
	}
	if ( ! settings()->get( 'refresh' ) ) {
		return;
	}
	$limit = (int) settings()->get( 'limit' );
	$line  = $limit
		/* translators: 1: characters sent, 2: characters allowed. */
		? sprintf( __( 'When an original changes, its new sentences are prepared by themselves. This month: %1$s of %2$s characters.', 'openplug-translations' ), number_format_i18n( $sent['characters'] ), number_format_i18n( $limit ) )
		/* translators: %s: characters sent. */
		: sprintf( __( 'When an original changes, its new sentences are prepared by themselves. This month: %s characters.', 'openplug-translations' ), number_format_i18n( $sent['characters'] ) );
	echo '<p class="description">' . esc_html( $line ) . ' <a href="' . esc_url( settings()->url( 'settings' ) ) . '">' . esc_html__( 'Change it in Settings', 'openplug-translations' ) . '</a></p>';
}

/**
 * Prints the ways to have a service: the AI that WordPress already has, or a key.
 */
function render_key_form() {
	if ( has_connected_ai() ) {
		echo '<p><strong>' . esc_html__( 'Your site already has an AI connected: it can write the first version, and there is no key to paste.', 'openplug-translations' ) . '</strong></p><p>' . esc_html__( 'It follows the tone and the glossary you choose. You pay your provider. Nothing leaves before you have seen how much it is and said yes.', 'openplug-translations' ) . '</p>';
		button_form( 'ai', __( 'Use the AI connected to this site', 'openplug-translations' ) );
	} else {
		echo '<p><strong>' . esc_html__( 'With your AI', 'openplug-translations' ) . '</strong><br>' . esc_html__( 'Connect Claude, ChatGPT or Gemini to WordPress once, with a key of theirs. It follows the tone and the glossary you choose, and it understands the whole page.', 'openplug-translations' ) . '</p><p>';
		echo function_exists( 'wp_ai_client_prompt' ) ? '<a class="button" href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">' . esc_html__( 'Connect an AI', 'openplug-translations' ) . '</a>' : '<span class="description">' . esc_html__( 'It needs WordPress 7.0 or later.', 'openplug-translations' ) . '</span>';
		echo '</p>';
	}
	echo '<details class="openplug-other-service"' . ( has_connected_ai() || function_exists( 'wp_ai_client_prompt' ) ? '' : ' open' ) . '><summary>' . esc_html__( 'Or with DeepL, Google or Microsoft', 'openplug-translations' ) . '</summary>';
	echo '<p>' . wp_kses(
		sprintf(
			/* translators: 1: address of DeepL, 2: address of Google, 3: address of Microsoft. */
			__( 'You need a key of <a href="%1$s" target="_blank" rel="noopener">DeepL</a>, of <a href="%2$s" target="_blank" rel="noopener">Google Cloud Translation</a> or of <a href="%3$s" target="_blank" rel="noopener">Microsoft Azure Translator</a>: one is enough, and you find it in your account with them. You pay them, if there is something to pay, and never us.', 'openplug-translations' ),
			'https://www.deepl.com/your-account/keys',
			'https://console.cloud.google.com/apis/library/translate.googleapis.com',
			'https://portal.azure.com/#create/Microsoft.CognitiveServicesTextTranslation'
		),
		array(
			'a' => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
		)
	) . '</p>';
	settings()->open_form( 'openplug_translations_key' );
	echo '<p><label for="openplug-key"><strong>' . esc_html__( 'Key', 'openplug-translations' ) . '</strong></label><br><input type="password" id="openplug-key" name="key" class="regular-text" autocomplete="new-password" required aria-describedby="openplug-key-help"></p><p><label for="openplug-region"><strong>' . esc_html__( 'Region, only for Microsoft', 'openplug-translations' ) . '</strong></label><br><input type="text" id="openplug-region" name="region" class="regular-text" autocomplete="off" spellcheck="false" aria-describedby="openplug-region-help"><br><span class="description" id="openplug-region-help">' . esc_html__( 'It is written next to the key, such as westeurope. Empty for the others, and for a global one.', 'openplug-translations' ) . '</span></p><p><button type="submit" class="button">' . esc_html__( 'Check the key', 'openplug-translations' ) . '</button></p><p class="description" id="openplug-key-help">' . esc_html__( 'We keep it encrypted. The service receives the texts you ask to translate and the two languages. DeepL also receives the title and a piece of the page around them, what you wrote about the site and your glossary, to choose the right words. Nobody receives the address of the site. Nothing leaves before you have seen how much it is and said yes.', 'openplug-translations' ) . '</p></form></details>';
}

/**
 * Prints how the job stands, with the button for what comes next.
 *
 * @param array|null $job Job.
 */
function render_job( $job ) {
	if ( ! $job ) {
		echo '<p>' . esc_html__( 'First we count the words that are missing, or that changed, and tell you about how much it costs. Nothing is sent yet.', 'openplug-translations' ) . '</p>';
		button_form( 'count', __( 'Count words and cost', 'openplug-translations' ), array(), '', 'button' );
		return;
	}
	$total = $job['total'];
	if ( is_running( $job ) ) {
		/* translators: 1: pages done, 2: all pages. */
		$line = sprintf( 'count' === $job['phase'] ? __( 'Counting: %1$s of %2$s pages.', 'openplug-translations' ) : __( 'Translating: %1$s of %2$s pages.', 'openplug-translations' ), number_format_i18n( $job['did'] ), number_format_i18n( $total ) );
		echo '<p class="openplug-job-line"><strong>' . esc_html( $line ) . '</strong> <progress max="' . (int) max( 1, $total ) . '" value="' . (int) $job['did'] . '" aria-hidden="true"></progress></p>';
		echo '' === $job['error'] ? '' : '<p>' . esc_html( $job['error'] ) . ' ' . esc_html__( 'We try again by ourselves.', 'openplug-translations' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'You can close this page: it goes on by itself, more slowly.', 'openplug-translations' ) . ' <a class="hide-if-js" href="' . esc_url( settings()->url( 'pages' ) ) . '">' . esc_html__( 'See how far it is', 'openplug-translations' ) . '</a></p>';
		button_form( 'stop', __( 'Stop', 'openplug-translations' ) );
		return;
	}
	if ( 'ask' === $job['phase'] ) {
		render_question( $job );
		return;
	}
	if ( 'stopped' === $job['phase'] ) {
		/* translators: 1: pages done, 2: all pages. */
		echo '<p><strong>' . esc_html( sprintf( __( 'Stopped after %1$s of %2$s pages. What is translated stays.', 'openplug-translations' ), number_format_i18n( $job['did'] ), number_format_i18n( $total ) ) ) . '</strong></p>' . ( '' === $job['error'] ? '' : '<p>' . esc_html( $job['error'] ) . '</p>' ) . '<div class="openplug-said-buttons">';
		button_form( 'go', __( 'Go on', 'openplug-translations' ), array(), '', 'button' );
		button_form( 'close', __( 'Leave it like this', 'openplug-translations' ) );
		echo '</div>';
		render_failed( $job );
		return;
	}
	$good = max( 0, $job['did'] - $job['bad'] );
	/* translators: %s: number of pages. */
	echo '<p><strong>' . esc_html( sprintf( _n( '%s page has a first version, ready to read.', '%s pages have a first version, ready to read.', $good, 'openplug-translations' ), number_format_i18n( $good ) ) ) . '</strong></p><p>' . esc_html__( 'Visitors don’t see it yet. Open each page, correct what is not right, then press Publish.', 'openplug-translations' ) . '</p>';
	render_failed( $job );
	echo '<div class="openplug-said-buttons">';
	if ( $job['first'] ) {
		echo '<a class="button" href="' . esc_url( translate_url( $job['first'][0], $job['first'][1] ) ) . '">' . esc_html__( 'Read the first one', 'openplug-translations' ) . '</a>';
	}
	button_form( 'close', __( 'Close', 'openplug-translations' ) );
	echo '</div>';
}

/**
 * Prints words, cost and languages, before anything is sent.
 *
 * @param array $job Job.
 */
function render_question( array $job ) {
	$sizes = array_intersect_key( $job['sizes'], other_languages() );
	if ( ! $sizes ) {
		echo '<p><strong>' . esc_html__( 'There is nothing to translate automatically.', 'openplug-translations' ) . '</strong></p>';
		render_built( $job );
		button_form( 'close', __( 'Close', 'openplug-translations' ) );
		return;
	}
	$sum = array();
	foreach ( array_keys( empty_size() ) as $name ) {
		$sum[ $name ] = array_sum( array_column( $sizes, $name ) );
	}
	settings()->open_form( 'openplug_translations_go' );
	echo '<fieldset class="openplug-sizes"><legend><strong>' . esc_html__( 'This is what is missing:', 'openplug-translations' ) . '</strong></legend>';
	foreach ( $sizes as $code => $size ) {
		echo '<p><label><input type="checkbox" name="codes[]" value="' . esc_attr( $code ) . '" checked> <strong>' . esc_html( language_name( (string) $code ) ) . '</strong> ';
		/* translators: 1: "3 pages", 2: number of words, 3: number of characters. */
		echo esc_html( sprintf( __( '%1$s, %2$s words, %3$s characters', 'openplug-translations' ), sprintf( /* translators: %s: number of pages. */ _n( '%s page', '%s pages', $size['pages'], 'openplug-translations' ), number_format_i18n( $size['pages'] ) ), number_format_i18n( $size['words'] ), number_format_i18n( $size['characters'] ) ) ) . '</label></p>';
	}
	echo '</fieldset>';
	if ( $sum['old'] ) {
		/* translators: 1: "3 sentences", 2: number of characters. */
		echo '<p><label><input type="checkbox" name="old" value="1" checked> ' . esc_html( sprintf( __( 'Also %1$s whose original changed: %2$s characters', 'openplug-translations' ), sprintf( /* translators: %s: number of sentences. */ _n( '%s sentence', '%s sentences', $sum['old'], 'openplug-translations' ), number_format_i18n( $sum['old'] ) ), number_format_i18n( $sum['old_characters'] ) ) ) . '</label><br><span class="description">' . esc_html__( 'The proposal stays next to the translation you have, which is not touched.', 'openplug-translations' ) . '</span></p>';
	}
	if ( $sum['site'] ) {
		/* translators: 1: number of texts, 2: number of characters. */
		echo '<p><label><input type="checkbox" name="site" value="1"> ' . esc_html( sprintf( __( 'Also the menus, the categories and the name of the site: %1$s texts, %2$s characters', 'openplug-translations' ), number_format_i18n( $sum['site'] ), number_format_i18n( $sum['site_characters'] ) ) ) . '</label><br><span class="description">' . esc_html__( 'They have no drafts: in a language that is online, visitors read them at once. You can correct them in Texts of the site.', 'openplug-translations' ) . '</span></p>';
	}
	if ( $sum['known'] ) {
		/* translators: %s: number of sentences. */
		echo '<p>' . esc_html( sprintf( _n( '%s sentence is already translated on another page: it is used here too, and costs nothing.', '%s sentences are already translated on other pages: they are used here too, and cost nothing.', $sum['known'], 'openplug-translations' ), number_format_i18n( $sum['known'] ) ) ) . '</p>';
	}
	$all = $sum['characters'] + $sum['old_characters'] + $sum['site_characters'];
	/* translators: %s: number of characters. */
	echo '<p>' . esc_html( sprintf( __( 'All together, at most %s characters.', 'openplug-translations' ), number_format_i18n( $all ) ) ) . ' <strong>' . esc_html( cost_words( $all ) ) . '</strong></p>';
	/* translators: %s: name of a translation service. */
	echo '<p>' . esc_html( sprintf( __( 'The texts go to %s.', 'openplug-translations' ), service_name() ) . ' ' . received_words() . ' ' . __( 'The translated pages arrive as drafts: visitors see nothing of them until you have read and published them. What you have already written is not touched.', 'openplug-translations' ) ) . '</p>';
	render_built( $job );
	echo '<p><button type="submit" class="button">' . esc_html__( 'Translate', 'openplug-translations' ) . '</button></p></form>';
	button_form( 'close', __( 'Not now', 'openplug-translations' ) );
}

/**
 * Says how many pages were left out.
 *
 * @param array $job Job.
 */
function render_built( array $job ) {
	if ( $job['built'] ) {
		/* translators: %s: number of pages. */
		echo '<p class="description">' . esc_html( sprintf( _n( '%s page is left out: it is made with a page builder, and is translated there.', '%s pages are left out: they are made with a page builder, and are translated there.', $job['built'], 'openplug-translations' ), number_format_i18n( $job['built'] ) ) ) . '</p>';
	}
}

/**
 * Prints the pages that did not go well, and why.
 *
 * @param array $job Job.
 */
function render_failed( array $job ) {
	if ( ! $job['failed'] ) {
		return;
	}
	/* translators: %s: number of pages. */
	echo '<details class="openplug-failed"><summary>' . esc_html( sprintf( _n( '%s page did not go well', '%s pages did not go well', $job['bad'], 'openplug-translations' ), number_format_i18n( $job['bad'] ) ) ) . '</summary><ul>';
	foreach ( $job['failed'] as $one ) {
		echo '<li><a href="' . esc_url( $one[0] ? translate_url( $one[0], $one[1] ) : settings()->url( 'texts', array( 'to' => $one[1] ) ) ) . '">' . esc_html( $one[2] ) . '</a> (' . esc_html( language_name( $one[1] ) ) . '): ' . esc_html( $one[3] ) . '</li>';
	}
	echo '</ul></details>';
}

on_form(
	'key',
	static function () {
		$key    = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['key'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		$region = isset( $_POST['region'] ) && is_string( $_POST['region'] ) ? strtolower( preg_replace( '~\s+~', '', sanitize_text_field( wp_unslash( $_POST['region'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		if ( ! preg_match( '~^[\w.:-]{20,200}$~', $key ) ) {
			settings()->finish( 'pages', __( 'This is not a key: it is a long code of letters and numbers. Copy it whole from your account with the service.', 'openplug-translations' ), 'error' );
		}
		if ( '' !== $region ) {
			if ( ! preg_match( '~^[a-z0-9]{3,40}$~', $region ) || preg_match( '~[:.-]~', $key ) ) {
				settings()->finish( 'pages', __( 'The region is only for a key of Microsoft, and is a word such as westeurope. Leave it empty for the others. The key was not saved.', 'openplug-translations' ), 'error' );
			}
			$key = 'microsoft:' . $region . ':' . $key;
		}
		$done = check_key( $key );
		if ( is_wp_error( $done ) ) {
			settings()->finish( 'pages', $done->get_error_message() . ' ' . __( 'The key was not saved.', 'openplug-translations' ), 'error' );
		}
		keep_key( $key );
		start_job();
		run_job( 10 );
		/* translators: %s: name of a translation service. */
		settings()->finish( 'pages', sprintf( __( 'The key of %s works. Below you find what is missing, and about how much it costs.', 'openplug-translations' ), service_name() ) );
	}
);
on_form(
	'ai',
	static function () {
		if ( ! has_connected_ai() ) {
			settings()->finish( 'pages', __( 'There is no AI connected to this site. Connect one in Settings, Connectors.', 'openplug-translations' ), 'error' );
		}
		keep_key( 'wordpress' ); // phpcs:ignore WordPress.WP.CapitalPDangit -- See service_of().
		start_job();
		run_job( 10 );
		settings()->finish( 'pages', __( 'The AI of your site is ready. Below you find what is missing.', 'openplug-translations' ) );
	}
);
on_form(
	'forget',
	static function () {
		is_running( job() ) && stop_job();
		forget_glossaries();
		keep_key( '' );
		note_sent( 0 );
		settings()->finish( 'pages', __( 'The key is forgotten.', 'openplug-translations' ) );
	}
);
on_form(
	'count',
	static function () {
		start_job();
		run_job( 10 );
	}
);
on_form(
	'go',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		$done = go_on_with_job( sent_list( 'codes' ), ! empty( $_POST['old'] ), ! empty( $_POST['site'] ) );
		if ( is_wp_error( $done ) ) {
			settings()->finish( 'pages', $done->get_error_message(), 'error' );
		}
		run_job( 5 );
	}
);
on_form(
	'stop',
	static function () {
		stop_job();
	}
);
on_form(
	'close',
	static function () {
		if ( ! is_running( job() ) ) {
			close_job();
		}
	}
);

// The page that is open goes on with the job, faster than the background.
add_action(
	'wp_ajax_openplug_translations_job',
	static function () {
		check_ajax_referer( 'openplug_translations_job' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		run_job( 5 );
		wp_cache_delete( JOB, 'options' );
		$job = job();
		ob_start();
		render_job( $job );
		wp_send_json_success(
			array(
				'html'    => ob_get_clean(),
				'running' => is_running( $job ),
				'wait'    => $job && $job['until'] > time() ? 15000 : 500,
			)
		);
	}
);

/**
 * What the buttons "Translate" need, for the scripts.
 *
 * @return array|null Null when there is no service.
 */
function suggest_words() {
	if ( ! has_service() ) {
		return null;
	}
	return array(
		'url'   => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'openplug_translations_suggest' ),
		/* translators: 1: number of texts, 2: number of characters, 3: name of a translation service, 4: what it receives. */
		'ask'   => str_replace( array( '%3$s', '%4$s' ), array( service_name(), received_words() ), __( 'Translate %1$s texts, %2$s characters, with %3$s? %4$s You read them here before they are online.', 'openplug-translations' ) ),
		'yes'   => __( 'Translate', 'openplug-translations' ),
		'busy'  => __( 'Translating…', 'openplug-translations' ),
		'fail'  => __( 'The site does not answer. Nothing was translated: try again.', 'openplug-translations' ),
	);
}

add_action(
	'wp_ajax_openplug_translations_suggest',
	static function () {
		check_ajax_referer( 'openplug_translations_suggest' );
		$id       = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$code     = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_key( $_POST['to'] ) : '';
		$original = $id ? check_original( $id, $code ) : null;
		$may      = $id ? ! is_wp_error( $original ) && can_translate( $original, $code ) : current_user_can( 'manage_options' );
		if ( ! $may || ! current_user_can( capability() ) || ! isset( other_languages()[ $code ] ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to translate this page.', 'openplug-translations' ) ), 403 );
		}
		$texts = array_map( 'wp_check_invalid_utf8', array_slice( array_values( sent_list( 'texts' ) ), 0, 50 ) );
		if ( mb_strlen( implode( '', $texts ) ) > 50000 ) {
			wp_send_json_error( array( 'message' => __( 'These texts are too long to translate together. Try one at a time.', 'openplug-translations' ) ) );
		}
		// Where these texts are, so that the service does not guess: they come from the browser without their keys.
		$about = $id ? about_page( $original ) : array( 'title' => wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ) );
		$first = $texts && $id ? array_search( $texts[0], $about['texts'], true ) : false;
		$keys  = array();
		foreach ( array_keys( $texts ) as $number ) {
			$keys[] = 0 === $number && false !== $first ? $first : 'text-' . $number;
		}
		$done = $texts ? translate_fields( array_combine( $keys, $texts ), $code, $about ) : array();
		if ( is_wp_error( $done ) ) {
			wp_send_json_error( array( 'message' => $done->get_error_message() ) );
		}
		$back = array();
		foreach ( $keys as $number => $key ) {
			$back += isset( $done[ $key ] ) ? array( $number => $done[ $key ] ) : array();
		}
		wp_send_json_success( array( 'texts' => (object) $back ) );
	}
);

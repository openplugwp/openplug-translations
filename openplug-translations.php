<?php
/**
 * Plugin Name:       OPTranslations
 * Description:       Puts your site in other languages: the original on one side, your translation on the other.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            OpenPlugWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       openplug-translations
 * Update URI:        https://openplugwp.com/plugins/openplug-translations/
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.1.0';

require_once __DIR__ . '/includes/suite.php';
require_once __DIR__ . '/includes/actions.php';
// The page opens to translators too. An action that does not say who may do it is for administrators, whoever asks.
add_filter(
	'openplug_actions',
	static function ( $plugins ) {
		if ( isset( $plugins['openplug-translations'] ) ) {
			$plugins['openplug-translations']['capability'] = 'manage_options';
		}
		return $plugins;
	},
	20
);
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/languages.php';
require_once __DIR__ . '/includes/store.php';

/**
 * Settings of the plugin. The languages have an option of their own: see languages.php.
 *
 * @return Settings
 */
function settings() {
	static $settings = null;
	if ( null === $settings ) {
		$settings = new Settings(
			'openplug_translations',
			array(
				'place'        => 'menu',
				'look'         => 'names',
				'location'     => '',
				'untranslated' => 'hide',
				'single'       => array(),
				'fields'       => array(), // Custom fields that are texts, besides those of ACF.
				'on_delete'    => 'draft',
				// Addresses.
				'missing'      => 'original', // What an address without a translation does: original, or none (not found).
				'suggest'      => 0, // A line that offers the language of the browser.
				'domains'      => array(), // Code => host, for the languages with a domain of their own.
				'domains_home' => '', // Domain of the site when they were chosen: a copy of the site does not use them.
				'x_default'    => '', // Code of the version for who speaks none of the languages. Empty: the main one.
				// Switcher.
				'flags'        => 0,
				'post_links'   => 'none', // Links to the other languages around the text: none, before or after.
				// Content.
				'pieces'       => array(), // Types and taxonomies that are not pages, such as forms and popups, and have a language.
				'field_rules'  => array(), // Name or key of a field => translate, same or alone.
				// What a translation keeps equal to its original.
				'sync'         => array( 'order', 'parent', 'template', 'picture', 'format', 'comments', 'sticky', 'terms' ),
				'on_trash'     => 'ask', // When an original goes to the Trash: ask, or together.
				// People.
				'mail'         => 1,
				// Automatic translation.
				'refresh'      => 0, // Prepares the new sentences when an original changes.
				'limit'        => 0, // Characters a month sent to the service. 0: no limit.
				// Shop.
				'shop'         => 0,
				'key'          => '', // Of the translation service, encrypted.
			),
			__NAMESPACE__ . '\\settings_page'
		);
	}
	return $settings;
}
settings();

/**
 * Who can open the page of the plugin and translate: who can change pages, and translators, each in their languages.
 * Languages and settings are for administrators only. See people.php.
 *
 * @return string
 */
function capability() {
	return TRANSLATE;
}

// These look at the address of the visit, so they come after the settings.
require_once __DIR__ . '/includes/people.php';
require_once __DIR__ . '/includes/types.php';
require_once __DIR__ . '/includes/told.php';
require_once __DIR__ . '/includes/domains.php';
require_once __DIR__ . '/includes/query.php';
require_once __DIR__ . '/includes/address.php';
require_once __DIR__ . '/includes/light.php';
require_once __DIR__ . '/includes/slugs.php';
require_once __DIR__ . '/includes/texts.php';
require_once __DIR__ . '/includes/strings.php';
require_once __DIR__ . '/includes/words-in-addresses.php';
require_once __DIR__ . '/includes/page-texts.php';
require_once __DIR__ . '/includes/menus.php';
require_once __DIR__ . '/includes/head.php';
require_once __DIR__ . '/includes/switcher.php';
require_once __DIR__ . '/includes/contract.php';
require_once __DIR__ . '/includes/acf.php';
require_once __DIR__ . '/includes/compat.php';
require_once __DIR__ . '/includes/media.php';
require_once __DIR__ . '/includes/suggest.php';
require_once __DIR__ . '/includes/shop.php';
prepare_work();

/**
 * Loads what only the dashboard needs, and who asks for it from outside: see actions.php.
 */
function load_admin() {
	load_work();
	require_once __DIR__ . '/includes/who-reads.php';
	require_once __DIR__ . '/includes/files.php';
	require_once __DIR__ . '/includes/admin.php';
	require_once __DIR__ . '/includes/list.php';
	require_once __DIR__ . '/includes/bulk.php';
	require_once __DIR__ . '/includes/pairs.php';
	require_once __DIR__ . '/includes/editor.php';
	require_once __DIR__ . '/includes/lines.php';
	require_once __DIR__ . '/includes/site.php';
	require_once __DIR__ . '/includes/manage.php';
	require_once __DIR__ . '/includes/translators.php';
	require_once __DIR__ . '/includes/setup.php';
	require_once __DIR__ . '/includes/panel.php';
	require_once __DIR__ . '/includes/auto.php';
	require_once __DIR__ . '/includes/tasks.php';
	require_once __DIR__ . '/includes/words.php';
	require_once __DIR__ . '/includes/improve.php';
	require_once __DIR__ . '/includes/import.php';
	require_once __DIR__ . '/includes/exchange.php';
	require_once __DIR__ . '/includes/rules.php';
	require_once __DIR__ . '/includes/shop-admin.php';
	require_once __DIR__ . '/includes/abilities.php';
	require_once __DIR__ . '/includes/moves.php';
	require_once __DIR__ . '/includes/way-back.php';
}
if ( is_admin() ) {
	load_admin();
}
add_action(
	'openplug_translations_import',
	static function () {
		load_admin();
		continue_import();
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		maybe_install();
		if ( ! other_languages() ) {
			settings()->begin();
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function ( $network ) {
		foreach ( $network && is_multisite() ? get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) : array( 0 ) as $site ) {
			$site && switch_to_blog( $site );
			wp_clear_scheduled_hook( JOB );
			wp_clear_scheduled_hook( 'openplug_translations_mail' );
			wp_unschedule_hook( 'openplug_translations_bulk' );
			wp_clear_scheduled_hook( 'openplug_translations_import' );
			$site && restore_current_blog();
		}
	}
);

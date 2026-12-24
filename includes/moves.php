<?php
/**
 * What comes here from other plugins. The page that does it is in move.php.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * The languages of a site made with another plugin. The steps are on a page of their own.
 *
 * @return array[] See sdk/INTERFACE.md.
 */
function moves() {
	$id = foreign_name();
	if ( '' === $id ) {
		return array();
	}
	$state = import_state();
	$phase = $state ? $state['phase'] : '';
	$says  = array(
		'looked'   => __( 'The look is finished: read what comes and what does not.', 'openplug-translations' ),
		'imported' => __( 'Everything is copied. Now compare the addresses.', 'openplug-translations' ),
		'checked'  => __( 'The addresses are compared. Show the languages to visitors.', 'openplug-translations' ),
		'done'     => __( 'Finished: visitors see the languages.', 'openplug-translations' ),
		'undone'   => __( 'The import was taken back. You can start again.', 'openplug-translations' ),
	);
	return array(
		$id => array(
			'name'   => FOREIGN[ $id ],
			'files'  => foreign_plugins(),
			'what'   => __( 'Languages, translated pages, menus and texts', 'openplug-translations' ),
			'left'   => 'done' === $phase ? 0 : 1,
			'own'    => true,
			'holds'  => true, // It is turned off in the middle of the import, at the right moment.
			'said'   => is_importing( $state ) ? import_progress( $state )[0] : ( isset( $says[ $phase ] ) ? $says[ $phase ] : __( 'It has steps of its own: a look that changes nothing, the copy, the check of every address. Do it last.', 'openplug-translations' ) ),
			'url'    => import_url(),
			'button' => 'done' === $phase ? __( 'See it', 'openplug-translations' ) : ( '' === $phase ? __( 'Look', 'openplug-translations' ) : __( 'Go on', 'openplug-translations' ) ),
		),
	);
}

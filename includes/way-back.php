<?php
/**
 * Tells the history how to go back from what is done on our pages: the same way the actions give.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Tells how to go back, as an action with its input.
 *
 * @param string $action Name, without ours.
 * @param array  $input  Input.
 * @param array  $lines  Name, before and after.
 * @param array  $about  Names of what it is about.
 */
function way_back( $action, array $input, array $lines = array(), array $about = array() ) {
	History::way( 'openplug-translations/' . $action, $input, $lines, $about );
}

/**
 * What a translation says now, to compare it afterwards.
 *
 * @param int    $id   Original.
 * @param string $code Language.
 * @return array|null
 */
function translation_now( $id, $code ) {
	$open = open_translation( $id, $code );
	return is_wp_error( $open ) ? null : $open;
}

/**
 * Writes in the history the sentences changed in the editor. Those saved in a row are one line.
 *
 * @param int        $id      Original.
 * @param string     $code    Language.
 * @param array|null $open    What it was: translation_now().
 * @param bool       $publish Whether it was put online too.
 */
function note_sentences( $id, $code, $open, $publish ) {
	$now = $open ? translation_now( $id, $code ) : null;
	if ( ! $now ) {
		return;
	}
	$old   = array_column( $open['sentences'], null, 'key' );
	$done  = array(
		'was'       => array(),
		'published' => $publish,
		'online'    => in_array( $open['state'], array( 'ready', 'changed' ), true ) && ! $open['waiting'],
	);
	$lines = array();
	foreach ( $now['sentences'] as $row ) {
		$was = isset( $old[ $row['key'] ] ) ? $old[ $row['key'] ] : null;
		if ( ! $was || $was['translation'] === $row['translation'] ) {
			continue;
		}
		$lines[] = array( wp_html_excerpt( $row['original'], 60, '…' ), $was['translation'], $row['translation'] );
		if ( '' !== $was['translation'] ) { // What was empty has nothing to go back to.
			$done['was'][ $row['key'] ] = array( $was['translation'], ! $was['auto'] && 'done' === $was['state'] );
		}
	}
	if ( ! $lines ) {
		return;
	}
	$undo = undo_of( array( array( $id, array( $code => $done ) ) ) );
	History::note(
		__( 'Translation changed', 'openplug-translations' ),
		$undo,
		array(
			'detail'   => $open['original']->post_title . ' · ' . language_name( $code ),
			'lines'    => $lines,
			'url'      => translate_url( $id, $code ),
			'on'       => 'page-' . $id . '-' . $code,
			'together' => true,
		)
	);
}

/**
 * Tells what changed in the glossary since before.
 *
 * @param array[] $old Its rows before.
 */
function way_back_of_words( array $old ) {
	$by  = static function ( array $rows ) {
		$named = array();
		foreach ( $rows as $row ) {
			unset( $row['id'] );
			$named[ $row['language'] . ' ' . $row['word'] ] = $row;
		}
		return $named;
	};
	$old   = $by( $old );
	$now   = $by( glossary() );
	$undo  = array();
	$lines = array();
	$about = array();
	foreach ( $old + $now as $name => $row ) {
		$was = isset( $old[ $name ] ) ? $old[ $name ] : null;
		$is  = isset( $now[ $name ] ) ? $now[ $name ] : null;
		if ( $was === $is ) {
			continue;
		}
		if ( $was ) {
			$undo['words'][] = $was;
		} else {
			$undo['remove'][] = array_intersect_key( $is, array_flip( array( 'word', 'language' ) ) );
		}
		$say     = static function ( $one ) {
			return $one ? ( '' === $one['translation'] ? $one['word'] : $one['translation'] ) : '';
		};
		$lines[] = array( $row['word'] . ( '' === $row['language'] ? '' : ' (' . language_name( $row['language'] ) . ')' ), $say( $was ), $say( $is ) );

		$about[ 'word-' . md5( $row['word'] ) ] = $row['word'];
	}
	if ( $undo ) {
		way_back( 'change-glossary', $undo, $lines, $about );
	}
}

/**
 * Tells what the texts outside the pages were.
 *
 * @param object $saving What save_lines() answers.
 * @param string $code   Language.
 */
function way_back_of_lines( $saving, $code ) {
	$undo = array();
	foreach ( $saving->before as $key => $old ) {
		if ( '' === $old && preg_match( '~^terms:\d+(?::slug)?$~', $key ) ) {
			continue; // A category that was not translated can't lose its name again.
		}
		$undo[] = array(
			'key'         => (string) $key,
			'translation' => $old,
		);
	}
	if ( $undo ) {
		way_back(
			'save-site-texts',
			array(
				'language'       => $code,
				'texts'          => $undo,
				'read_by_person' => true,
			),
			array(),
			array( 'texts-' . $code => language_name( $code ) )
		);
	}
}

/**
 * Writes in the history a find and replace. Its groups are one line.
 *
 * @param string $token Which one.
 * @param string $code  Language.
 * @param array  $about find and with.
 */
function note_replacement( $token, $code, array $about ) {
	way_back( 'undo-replacement', array( 'token' => $token ), array( array( language_name( $code ), $about['find'], $about['with'] ) ), array( 'replacement-' . $token => $about['find'] . ' → ' . $about['with'] ) );
	History::note( __( 'Words replaced in the translations', 'openplug-translations' ), null, array( 'once' => true ) );
}

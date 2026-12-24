<?php
/**
 * The glossary and the tone: how the site speaks in each language.
 *
 * Who translates sees them under each sentence, an AI reads them before it writes, and "Improve translations" finds what
 * does not follow them.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Words taken from one file at most.
 */
const MOST_WORDS = 5000;

/**
 * The actions about the glossary and the tone.
 *
 * @param array $language See abilities.php.
 * @return array[]
 */
function word_actions( array $language ) {
	$word = array(
		'type'        => 'string',
		'description' => 'Word or name, as it is in the main language.',
	);
	$into = array(
		'type'        => 'string',
		'description' => 'Code of a language of the site, as given by list-languages. Empty or left out: all of them, only for a word that is never translated.',
	);
	return array(
		'read-glossary'   => array(
			'label'       => __( 'Glossary, and how the site speaks', 'openplug-translations' ),
			'description' => 'Gives what the site is about, whether it is formal or informal with the reader in each language, and the words that are always translated in the same way or never. Read it before translating, and follow it.',
			'capability'  => capability(),
			'input'       => array( 'language' => $language ),
			'returns'     => 'about; tones: by code, formal, informal or none (nobody chose); words: word, language (empty: all), translation (empty: the word is never translated), note (when to use it).',
			'run'         => static function ( $input ) {
				$code  = isset( $input['language'] ) ? $input['language'] : '';
				$known = '' === $code ? null : known_code( $code );
				if ( is_wp_error( $known ) ) {
					return $known;
				}
				$tones = array();
				foreach ( '' === $code ? array_map( 'strval', array_keys( other_languages() ) ) : array( $code ) as $one ) {
					$tones[ $one ] = '' === style_of( $one )['tone'] ? 'none' : style_of( $one )['tone'];
				}
				return array(
					'about' => style_of( '' )['about'],
					'tones' => $tones,
					'words' => array_map(
						static function ( $row ) {
							return array_diff_key( $row, array( 'id' => 1 ) );
						},
						glossary( $code )
					),
				);
			},
		),
		'change-glossary' => array(
			'label'       => __( 'Change the glossary, and how the site speaks', 'openplug-translations' ),
			'told'        => __( 'Glossary changed', 'openplug-translations' ),
			'description' => 'Adds or corrects words of the glossary, takes some away, and says how to address the reader. The same word in the same language is there once: writing it again changes it. The translations already written stay as they are: afterwards, find-ignored-words lists those that do not follow.',
			'kind'        => 'change',
			'input'       => array(
				'words'  => array(
					'type'     => 'array',
					'maxItems' => 1000,
					'items'    => array(
						'type'                 => 'object',
						'properties'           => array(
							'word'        => $word,
							'language'    => $into,
							'translation' => array(
								'type'        => 'string',
								'description' => 'How it is always translated. Empty or left out: it is never translated.',
							),
							'note'        => array(
								'type'        => 'string',
								'description' => 'When to use it, for who translates.',
							),
						),
						'required'             => array( 'word' ),
						'additionalProperties' => false,
					),
				),
				'remove' => array(
					'type'        => 'array',
					'maxItems'    => 1000,
					'items'       => array(
						'type'                 => 'object',
						'properties'           => array(
							'word'     => $word,
							'language' => $into,
						),
						'required'             => array( 'word' ),
						'additionalProperties' => false,
					),
					'description' => 'Words to take out of the glossary, with their language as given by read-glossary.',
				),
				'about'  => array(
					'type'        => 'string',
					'maxLength'   => 1000,
					'description' => 'What the site is about and for whom, in one or two sentences.',
				),
				'tones'  => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'language' => $language,
							'tone'     => array(
								'type' => 'string',
								'enum' => array( 'formal', 'informal', 'none' ),
							),
						),
						'required'             => array( 'language', 'tone' ),
						'additionalProperties' => false,
					),
				),
			),
			'returns'     => 'saved and removed (how many words), problems, and undo.',
			'example'     => array(
				'words' => array(
					array( 'word' => 'Aurora' ),
					array(
						'word'        => 'preventivo',
						'language'    => 'en',
						'translation' => 'quote',
						'note'        => 'Not estimate.',
					),
				),
			),
			'run'         => __NAMESPACE__ . '\\act_change_glossary',
		),
	);
}

/**
 * Action: changes the glossary and the tone.
 *
 * @param array $input Input.
 * @return array
 */
function act_change_glossary( array $input ) {
	$have = array();
	foreach ( glossary() as $row ) {
		$have[ $row['language'] . ' ' . $row['word'] ] = $row;
	}
	$undo     = array(
		'words'  => array(),
		'remove' => array(),
	);
	$problems = array();
	$saved    = 0;
	$removed  = 0;
	$words    = isset( $input['words'] ) ? $input['words'] : array();
	foreach ( save_words( $words ) as $key => $done ) {
		if ( is_wp_error( $done ) ) {
			$problems[] = $words[ $key ]['word'] . ': ' . $done->get_error_message();
			continue;
		}
		++$saved;
		$row  = clean_word( $words[ $key ] );
		$name = $row['language'] . ' ' . $row['word'];
		if ( isset( $have[ $name ] ) ) {
			$undo['words'][ $name ] = array_diff_key( $have[ $name ], array( 'id' => 1 ) );
		} else {
			$undo['remove'][ $name ] = array_intersect_key( $row, array_flip( array( 'word', 'language' ) ) );
		}
	}
	foreach ( isset( $input['remove'] ) ? $input['remove'] : array() as $one ) {
		$name = ( isset( $one['language'] ) ? $one['language'] : '' ) . ' ' . trim( $one['word'] );
		if ( isset( $have[ $name ] ) && delete_word( $have[ $name ]['id'] ) ) {
			++$removed;
			$undo['words'][ $name ] = array_diff_key( $have[ $name ], array( 'id' => 1 ) );
		} else {
			$problems[] = $one['word'] . ': it is not in the glossary with this language.';
		}
	}
	$tones = array();
	foreach ( isset( $input['tones'] ) ? $input['tones'] : array() as $one ) {
		if ( ! isset( other_languages()[ $one['language'] ] ) ) {
			$problems[] = $one['language'] . ': this language is not on the site.';
			continue;
		}
		$was                       = style_of( $one['language'] )['tone'];
		$undo['tones'][]           = array(
			'language' => $one['language'],
			'tone'     => '' === $was ? 'none' : $was,
		);
		$tones[ $one['language'] ] = 'none' === $one['tone'] ? '' : $one['tone'];
	}
	if ( $tones || isset( $input['about'] ) ) {
		if ( isset( $input['about'] ) ) {
			$undo['about'] = style_of( '' )['about'];
		}
		save_style( $tones, isset( $input['about'] ) ? $input['about'] : null );
	}
	$undo['words']  = array_values( $undo['words'] );
	$undo['remove'] = array_values( $undo['remove'] );
	$undo           = array_filter(
		$undo,
		static function ( $value ) {
			return array() !== $value;
		}
	);
	return array(
		'saved'    => $saved,
		'removed'  => $removed,
		'problems' => $problems,
		'undo'     => $undo ? array(
			'action' => 'openplug-translations/change-glossary',
			'input'  => $undo,
		) : null,
	);
}

/**
 * The same sentence said to a person one does not know, and to a friend.
 *
 * @param string $code Language.
 * @return string[] Formal and informal, in that language. Empty when we have no example.
 */
function tone_examples( $code ) {
	$all = array(
		'bg' => array( 'Открийте нашите предложения', 'Открий нашите предложения' ),
		'ca' => array( 'Descobreixi les nostres ofertes', 'Descobreix les nostres ofertes' ),
		'cs' => array( 'Objevte naše nabídky', 'Objev naše nabídky' ),
		'de' => array( 'Entdecken Sie unsere Angebote', 'Entdecke unsere Angebote' ),
		'el' => array( 'Ανακαλύψτε τις προσφορές μας', 'Ανακάλυψε τις προσφορές μας' ),
		'en' => array( 'Please contact us for further information', 'Get in touch to find out more' ),
		'es' => array( 'Descubra nuestras ofertas', 'Descubre nuestras ofertas' ),
		'fr' => array( 'Découvrez nos offres', 'Découvre nos offres' ),
		'hr' => array( 'Otkrijte naše ponude', 'Otkrij naše ponude' ),
		'hu' => array( 'Fedezze fel ajánlatainkat', 'Fedezd fel ajánlatainkat' ),
		'it' => array( 'Scopra le nostre offerte', 'Scopri le nostre offerte' ),
		'nl' => array( 'Ontdek uw voordelen', 'Ontdek je voordelen' ),
		'pt' => array( 'Descubra as nossas ofertas', 'Descobre as nossas ofertas' ),
		'ro' => array( 'Descoperiți ofertele noastre', 'Descoperă ofertele noastre' ),
		'ru' => array( 'Откройте для себя наши предложения', 'Открой для себя наши предложения' ),
		'sk' => array( 'Objavte naše ponuky', 'Objav naše ponuky' ),
		'sl' => array( 'Odkrijte naše ponudbe', 'Odkrij naše ponudbe' ),
		'tr' => array( 'Tekliflerimizi keşfedin', 'Tekliflerimizi keşfet' ),
		'uk' => array( 'Відкрийте для себе наші пропозиції', 'Відкрий для себе наші пропозиції' ),
	);
	$locale = language( $code )['locale'];
	$short  = strtok( $code, '-' );
	return isset( $all[ $short ] ) && 'pt_BR' !== $locale ? $all[ $short ] : array(); // In Brazil the verb is the same.
}

/**
 * Whether somebody said that a translation is right, although a word of the glossary is not in it.
 *
 * @param string   $code        Language.
 * @param string   $original    Sentence.
 * @param string   $translation Translation.
 * @param string[] $forgotten   Words expected: another word in the glossary asks again.
 * @param bool     $set         Whether to write it down.
 * @return bool
 */
function is_fine( $code, $original, $translation, array $forgotten, $set = false ) {
	$list = get_option( 'openplug_translations_fine', array() );
	$list = is_array( $list ) ? $list : array();
	$mark = substr( md5( implode( "\n", array_merge( array( $code, $original, $translation ), $forgotten ) ) ), 0, 12 );
	if ( $set && ! in_array( $mark, $list, true ) ) {
		$list[] = $mark;
		update_option( 'openplug_translations_fine', array_slice( $list, -3000 ), false );
	}
	return in_array( $mark, $list, true );
}

/**
 * The glossary, one row for each word.
 *
 * @return array[] Word => id (of one of its rows), never (never translated, in any language), in (code => translation, or empty when it stays as it is there) and note.
 */
function glossary_by_word() {
	$all = array();
	foreach ( glossary() as $row ) {
		$word = $row['word'];
		if ( ! isset( $all[ $word ] ) ) {
			$all[ $word ] = array(
				'id'    => $row['id'],
				'never' => false,
				'in'    => array(),
				'note'  => '',
			);
		}
		if ( '' === $row['language'] ) {
			$all[ $word ]['never'] = true;
		} else {
			$all[ $word ]['in'][ $row['language'] ] = $row['translation'];
		}
		$all[ $word ]['note'] = '' === $all[ $word ]['note'] ? $row['note'] : $all[ $word ]['note'];
	}
	uksort( $all, 'strnatcasecmp' );
	return $all;
}

/**
 * Prints the tab.
 */
function render_words() {
	if ( ! is_active() ) {
		settings()->nothing( __( 'Add a language first', 'openplug-translations' ), __( 'Then you can say here which words are never translated, and which are always translated in the same way.', 'openplug-translations' ), rival() ? '' : first_step_url(), __( 'Add a language', 'openplug-translations' ) );
		return;
	}
	render_word_followed();
	render_word_file();
	render_tone();
	render_word_form();
	render_word_list();
	render_word_exchange();
}

/**
 * Prints how the site speaks.
 */
function render_tone() {
	settings()->open_panel( __( 'How the site speaks', 'openplug-translations' ), __( 'Who translates reads it, and so does an AI before it writes.', 'openplug-translations' ) );
	echo '<div class="openplug-body">';
	settings()->open_form( 'openplug_translations_style' );
	echo '<p><label for="openplug-about">' . esc_html__( 'What the site is about, and for whom', 'openplug-translations' ) . '</label><textarea id="openplug-about" class="large-text" name="about" rows="2" maxlength="1000" placeholder="' . esc_attr__( 'Such as: we make olive oil in Liguria, and sell it to restaurants.', 'openplug-translations' ) . '">' . esc_textarea( style_of( '' )['about'] ) . '</textarea></p><div class="openplug-tones">';
	foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $code ) {
		$now      = style_of( $code )['tone'];
		$examples = tone_examples( $code );
		$choices  = array(
			'formal'   => array( __( 'Formal', 'openplug-translations' ), $examples ? $examples[0] : '' ),
			'informal' => array( __( 'Informal', 'openplug-translations' ), $examples ? $examples[1] : '' ),
			''         => array( __( 'As it comes', 'openplug-translations' ), '' ),
		);
		echo '<fieldset><legend>' . esc_html( language_name( $code ) ) . '</legend>';
		foreach ( $choices as $tone => $choice ) {
			echo '<label><input type="radio" name="tones[' . esc_attr( $code ) . ']" value="' . esc_attr( $tone ) . '"' . checked( $now, $tone, false ) . '> ' . esc_html( $choice[0] );
			echo '' === $choice[1] ? '' : ' <span class="openplug-soft" lang="' . esc_attr( hreflang( $code ) ) . '">“' . esc_html( $choice[1] ) . '”</span>';
			echo '</label>';
		}
		echo '</fieldset>';
	}
	echo '</div><p><button type="submit" class="button">' . esc_html__( 'Save', 'openplug-translations' ) . '</button></p></form></div>';
	settings()->close_panel();
}

/**
 * Prints the form for a word, new or not.
 */
function render_word_form() {
	$all  = glossary_by_word();
	$edit = isset( $_GET['edit'] ) && is_string( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$word = '';
	foreach ( $all as $name => $row ) {
		$word = $edit && $row['id'] === $edit ? (string) $name : $word;
	}
	$row   = '' === $word ? array(
		'never' => true,
		'in'    => array(),
		'note'  => '',
	) : $all[ $word ];
	$never = $row['never'] && ! $row['in'];
	settings()->open_panel( '' === $word ? __( 'Add a word', 'openplug-translations' ) : __( 'Change a word', 'openplug-translations' ), __( 'Names, products and terms that must be the same on every page, whoever translates.', 'openplug-translations' ), false, 'openplug-word' );
	echo '<div class="openplug-body">';
	settings()->open_form( 'openplug_translations_word' );
	echo '<input type="hidden" name="was" value="' . esc_attr( $word ) . '"><div class="openplug-word-fields"><p><label for="openplug-word-text">' . esc_html__( 'Word or name, as it is in the original', 'openplug-translations' ) . '</label><input type="text" id="openplug-word-text" name="word" value="' . esc_attr( $word ) . '" maxlength="190" lang="' . esc_attr( hreflang( main_language()['code'] ) ) . '" required></p><p><label for="openplug-word-note">' . esc_html__( 'Note, if it helps', 'openplug-translations' ) . '</label><input type="text" id="openplug-word-note" name="note" value="' . esc_attr( $row['note'] ) . '" maxlength="250" placeholder="' . esc_attr__( 'Such as: not “estimate”', 'openplug-translations' ) . '"></p></div>';
	echo '<fieldset class="openplug-word-how"><legend class="screen-reader-text">' . esc_html__( 'How it is translated', 'openplug-translations' ) . '</legend><label><input type="radio" name="how" value="never"' . checked( $never, true, false ) . '> ' . esc_html__( 'Never translate it', 'openplug-translations' ) . '</label><label><input type="radio" name="how" value="always"' . checked( $never, false, false ) . '> ' . esc_html__( 'Always translate it as:', 'openplug-translations' ) . '</label><div class="openplug-word-fields openplug-word-in">';
	foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $code ) {
		$field = 'openplug-word-' . $code;
		$value = isset( $row['in'][ $code ] ) ? ( '' === $row['in'][ $code ] ? $word : $row['in'][ $code ] ) : '';
		echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html( language_name( $code ) ) . '</label><input type="text" id="' . esc_attr( $field ) . '" name="in[' . esc_attr( $code ) . ']" value="' . esc_attr( $value ) . '" maxlength="190" lang="' . esc_attr( hreflang( $code ) ) . '" dir="' . ( language( $code )['rtl'] ? 'rtl' : 'ltr' ) . '"></p>';
	}
	echo '</div></fieldset><p><button type="submit" class="button button-primary">' . esc_html( '' === $word ? __( 'Add', 'openplug-translations' ) : __( 'Save', 'openplug-translations' ) ) . '</button>';
	echo '' === $word ? '' : ' <a class="button" href="' . esc_url( settings()->url( 'words' ) ) . '">' . esc_html__( 'Cancel', 'openplug-translations' ) . '</a>';
	echo '</p></form></div>';
	settings()->close_panel();
}

/**
 * Prints the words there are.
 */
function render_word_list() {
	$all = glossary_by_word();
	if ( ! $all ) {
		settings()->nothing( __( 'No words yet', 'openplug-translations' ), __( 'Begin with the name of your company and of your products: they are the ones that machines translate by mistake.', 'openplug-translations' ) );
		return;
	}
	echo '<div class="openplug-filters"><h2 class="openplug-list-title">' . esc_html__( 'Your words', 'openplug-translations' ) . '</h2><p class="openplug-search hide-if-no-js"><label class="screen-reader-text" for="openplug-find-word">' . esc_html__( 'Find a word', 'openplug-translations' ) . '</label><input type="search" id="openplug-find-word" placeholder="' . esc_attr__( 'Find a word', 'openplug-translations' ) . '"></p></div><table class="wp-list-table widefat striped openplug-words"><thead><tr><th scope="col" class="column-primary">' . esc_html__( 'Word', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'Translation', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'Note', 'openplug-translations' ) . '</th></tr></thead><tbody>';
	foreach ( $all as $word => $row ) {
		$word = (string) $word;
		echo '<tr><td class="column-primary"><strong>' . esc_html( $word ) . '</strong><div class="openplug-word-actions"><a href="' . esc_url( settings()->url( 'words', array( 'edit' => $row['id'] ) ) . '#openplug-word' ) . '" aria-label="' . esc_attr( $word . ': ' . __( 'Change', 'openplug-translations' ) ) . '">' . esc_html__( 'Change', 'openplug-translations' ) . '</a>';
		/* translators: %s: a word. */
		button_form( 'word_delete', __( 'Delete', 'openplug-translations' ), array( 'word' => $word ), sprintf( __( 'Delete “%s” from the glossary? The translations written with it stay as they are.', 'openplug-translations' ), $word ), 'button-link button-link-delete' );
		echo '</div></td><td data-colname="' . esc_attr__( 'Translation', 'openplug-translations' ) . '">';
		if ( $row['never'] ) {
			echo '<span class="openplug-soft">' . esc_html__( 'Never translated', 'openplug-translations' ) . '</span> ';
		}
		foreach ( $row['in'] as $code => $translation ) {
			echo '<span class="openplug-word-one"><small>' . esc_html( language_name( (string) $code ) ) . '</small> ' . ( '' === $translation ? '<span class="openplug-soft">' . esc_html__( 'Never translated', 'openplug-translations' ) . '</span>' : '<span lang="' . esc_attr( hreflang( (string) $code ) ) . '">' . esc_html( $translation ) . '</span>' ) . '</span> ';
		}
		echo '</td><td data-colname="' . esc_attr__( 'Note', 'openplug-translations' ) . '">' . esc_html( $row['note'] ) . '</td></tr>';
	}
	echo '</tbody></table><p class="openplug-none-found" role="status" hidden>' . esc_html__( 'No word like this in the glossary.', 'openplug-translations' ) . '</p>';
}

/**
 * Prints how to take the glossary out, and in.
 */
function render_word_exchange() {
	settings()->open_panel( __( 'Many words together', 'openplug-translations' ), __( 'Take the glossary to a spreadsheet, and bring it back.', 'openplug-translations' ), true );
	echo '<div class="openplug-body">';
	button_form( 'words_out', __( 'Download the glossary (CSV)', 'openplug-translations' ) );
	settings()->open_form( 'openplug_translations_words_in' );
	/* translators: %s: codes such as en, de. */
	echo '<p><label for="openplug-words-file">' . esc_html__( 'File to bring in', 'openplug-translations' ) . '</label><br><input type="file" id="openplug-words-file" name="file" accept=".csv,.txt,.tsv,text/csv" aria-describedby="openplug-words-help" required></p><p class="description" id="openplug-words-help">' . esc_html( sprintf( __( 'CSV with four columns: word, language, translation, note. Language: %s, or empty for all. Without a translation, the word is never translated.', 'openplug-translations' ), implode( ', ', array_map( 'strval', array_keys( other_languages() ) ) ) ) ) . '</p><p><button type="submit" class="button">' . esc_html__( 'See what changes', 'openplug-translations' ) . '</button></p></form></div>';
	settings()->close_panel( true );
}

/**
 * After a word has changed: offers to look for the translations that don't follow it.
 */
function render_word_followed() {
	$name    = 'openplug_translations_word_' . get_current_user_id();
	$changed = isset( $_GET['changed'] ) ? get_transient( $name ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	if ( ! is_array( $changed ) || ! $changed ) {
		return;
	}
	/* translators: %s: a word. */
	settings()->open_panel( sprintf( __( 'Do your translations follow “%s” now?', 'openplug-translations' ), $changed[0]['word'] ), __( 'Those already written stay as they are, until you look at them.', 'openplug-translations' ) );
	echo '<div class="openplug-body openplug-follow">';
	$many = count( other_languages() ) > 1;
	foreach ( $changed as $one ) {
		foreach ( '' === $one['language'] ? array_map( 'strval', array_keys( other_languages() ) ) : array( $one['language'] ) as $code ) {
			$args = array(
				'to'   => $code,
				'job'  => 'words',
				'word' => $one['id'],
			);
			/* translators: %s: name of a language. */
			echo '<p><a class="button" href="' . esc_url( settings()->url( 'improve', $args ) ) . '">' . esc_html( $many ? sprintf( __( 'Find those that don’t, in %s', 'openplug-translations' ), language_name( $code ) ) : __( 'Find those that don’t', 'openplug-translations' ) ) . '</a>';
			if ( '' !== $one['was'] && $one['was'] !== $one['now'] ) {
				$args = array(
					'to'    => $code,
					'job'   => 'replace',
					'find'  => rawurlencode( mb_strtolower( $one['was'] ) ),
					'with'  => rawurlencode( $one['now'] ),
					'whole' => 1,
				);
				/* translators: 1: a word, 2: the word in its place. */
				echo ' <a class="button" href="' . esc_url( settings()->url( 'improve', $args ) ) . '">' . esc_html( sprintf( __( 'Replace “%1$s” with “%2$s”', 'openplug-translations' ), $one['was'], $one['now'] ) ) . '</a>';
			}
			echo '</p>';
		}
	}
	echo '</div>';
	settings()->close_panel();
}

/**
 * Prints what a file would change, before anything is saved.
 */
function render_word_file() {
	$rows = isset( $_GET['file'] ) ? get_transient( 'openplug_translations_file_' . get_current_user_id() ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	if ( ! is_array( $rows ) ) {
		return;
	}
	$count = array_count_values( array_column( $rows, 'state' ) ) + array_fill_keys( array( 'new', 'changed', 'same', 'wrong' ), 0 );
	$words = array(
		'new'     => __( 'New', 'openplug-translations' ),
		'changed' => __( 'Changes', 'openplug-translations' ),
		'wrong'   => __( 'Left out', 'openplug-translations' ),
	);
	$moods = array(
		'new'     => 'good',
		'changed' => 'warning',
		'wrong'   => 'bad',
	);
	/* translators: 1: new words, 2: words that change, 3: words that are already the same, 4: lines left out. */
	settings()->open_panel( __( 'What this file changes', 'openplug-translations' ), esc_html( sprintf( __( 'New: %1$s. Changed: %2$s. Already the same: %3$s. Left out: %4$s. No word is deleted.', 'openplug-translations' ), number_format_i18n( $count['new'] ), number_format_i18n( $count['changed'] ), number_format_i18n( $count['same'] ), number_format_i18n( $count['wrong'] ) ) ) );
	echo '<div class="openplug-body">';
	$shown = array_filter(
		$rows,
		static function ( $row ) {
			return 'same' !== $row['state'];
		}
	);
	if ( $shown ) {
		echo '<div class="openplug-scroll openplug-file"><table class="widefat striped"><thead><tr><th scope="col"></th><th scope="col">' . esc_html__( 'Word', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'Language', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'Now', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'In the file', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'Note', 'openplug-translations' ) . '</th></tr></thead><tbody>';
		$said = static function ( $translation ) {
			return '' === $translation ? __( 'Never translated', 'openplug-translations' ) : $translation;
		};
		foreach ( array_slice( $shown, 0, 500 ) as $row ) {
			echo '<tr><td><span class="openplug-mood openplug-' . esc_attr( $moods[ $row['state'] ] ) . '">' . esc_html( $words[ $row['state'] ] ) . '</span></td><td>' . esc_html( $row['word'] ) . '</td><td>' . esc_html( '' === $row['language'] ? __( 'All', 'openplug-translations' ) : language_name( $row['language'] ) ) . '</td><td>' . esc_html( null === $row['was'] ? '' : $said( $row['was'] ) ) . '</td><td>' . esc_html( $said( $row['translation'] ) ) . '</td><td>' . esc_html( 'wrong' === $row['state'] ? $row['why'] : $row['note'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( count( $shown ) > 500 ) {
			/* translators: %s: number of words. */
			echo '<p>' . esc_html( sprintf( __( 'And %s more.', 'openplug-translations' ), number_format_i18n( count( $shown ) - 500 ) ) ) . '</p>';
		}
	}
	echo '<div class="openplug-buttons">';
	if ( $count['new'] + $count['changed'] ) {
		button_form( 'words_apply', __( 'Bring them in', 'openplug-translations' ), array(), '', 'button button-primary' );
	}
	echo '<a class="button" href="' . esc_url( settings()->url( 'words' ) ) . '">' . esc_html__( 'Leave the glossary as it is', 'openplug-translations' ) . '</a></div></div>';
	settings()->close_panel();
}

/**
 * Reads the words of a file.
 *
 * @param string $path File.
 * @return array[]|\WP_Error Rows with word, language, translation, note, state (new, changed, same or wrong), was (the translation there is, or null) and why.
 */
function read_word_file( $path ) {
	$text = is_readable( $path ) && filesize( $path ) < 2 * MB_IN_BYTES ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions -- A file that was just uploaded.
	if ( '' === trim( $text ) ) {
		return new \WP_Error( 'openplug_file', __( 'This file is empty, or bigger than 2 MB. Nothing was changed.', 'openplug-translations' ) );
	}
	$text = preg_replace( '~^\xEF\xBB\xBF~', '', $text );
	if ( ! preg_match( '~~u', $text ) ) {
		$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' ); // As some spreadsheets save it.
	}
	if ( false !== strpos( $text, "\0" ) ) {
		return new \WP_Error( 'openplug_file', __( 'This is not a CSV file. In your spreadsheet choose “Save as” and CSV UTF-8. Nothing was changed.', 'openplug-translations' ) );
	}
	$first = strtok( $text, "\r\n" );
	$sign  = ',';
	foreach ( array( ';', "\t" ) as $other ) {
		$sign = substr_count( $first, $other ) > substr_count( $first, $sign ) ? $other : $sign;
	}
	$file = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- In memory.
	fwrite( $file, $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $file );
	$columns = array( 'word', 'language', 'translation', 'note' );
	$have    = array();
	foreach ( glossary() as $row ) {
		$have[ $row['language'] . ' ' . $row['word'] ] = $row;
	}
	$rows = array();
	$line = 0;
	while ( true ) {
		$cells = fgetcsv( $file, 0, $sign, '"', '' );
		if ( false === $cells || count( $rows ) >= MOST_WORDS ) {
			break;
		}
		$cells = array_map(
			static function ( $cell ) {
				return trim( preg_replace( '~^\'(?=[=+\-@])~', '', (string) $cell ) ); // The sign we put in front: see word_cell().
			},
			$cells
		);
		if ( 1 === ++$line ) {
			$names = array_map( 'strtolower', $cells );
			if ( in_array( 'word', $names, true ) ) {
				$columns = $names;
				continue;
			}
		}
		if ( '' === implode( '', $cells ) ) {
			continue;
		}
		$row = array();
		foreach ( $columns as $place => $name ) {
			$row[ $name ] = isset( $cells[ $place ] ) ? $cells[ $place ] : '';
		}
		$row   = array_intersect_key( $row, array_flip( array( 'word', 'language', 'translation', 'note' ) ) );
		$code  = isset( $row['language'] ) ? strtolower( str_replace( '_', '-', $row['language'] ) ) : '';
		$clean = clean_word( array( 'language' => $code ) + $row );
		if ( is_wp_error( $clean ) ) {
			$rows[] = array_map( 'wp_strip_all_tags', array( 'language' => '' ) + $row ) + array(
				'translation' => '',
				'note'        => '',
				'word'        => '',
				'state'       => 'wrong',
				'was'         => null,
				/* translators: %s: number of a line in a file. */
				'why'         => sprintf( __( 'Line %s:', 'openplug-translations' ), number_format_i18n( $line ) ) . ' ' . str_replace( ' ' . __( 'Nothing was saved.', 'openplug-translations' ), '', $clean->get_error_message() ),
			);
			continue;
		}
		$name   = $clean['language'] . ' ' . $clean['word'];
		$old    = isset( $have[ $name ] ) ? $have[ $name ] : null;
		$rows[] = $clean + array(
			'state' => ! $old ? 'new' : ( $old['translation'] === $clean['translation'] && $old['note'] === $clean['note'] ? 'same' : 'changed' ),
			'was'   => $old ? $old['translation'] : null,
			'why'   => '',
		);
	}
	fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $rows ? $rows : new \WP_Error( 'openplug_file', __( 'No words were found in this file. Nothing was changed.', 'openplug-translations' ) );
}

/**
 * A cell for a spreadsheet: a text that begins like a formula must stay a text.
 *
 * @param string $text Text.
 * @return string
 */
function word_cell( $text ) {
	return preg_match( '~^[=+\-@]~', $text ) ? "'" . $text : $text;
}

on_form(
	'style',
	static function () {
		$about = isset( $_POST['about'] ) && is_string( $_POST['about'] ) ? sanitize_textarea_field( wp_unslash( $_POST['about'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
		save_style( sent_list( 'tones' ), $about );
		settings()->finish( 'words', __( 'Saved.', 'openplug-translations' ) );
	}
);
on_form(
	'word',
	static function () {
		// phpcs:disable WordPress.Security -- Checked by on_form(), and cleaned by clean_word().
		$text = static function ( $name ) {
			return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? trim( wp_unslash( $_POST[ $name ] ) ) : '';
		};
		// phpcs:enable
		$note  = $text( 'note' );
		$was   = $text( 'was' );
		$clean = clean_word( array( 'word' => $text( 'word' ) ) );
		if ( is_wp_error( $clean ) ) {
			settings()->finish( 'words', $clean->get_error_message(), 'error' );
		}
		$word = $clean['word'];
		$rows = array();
		if ( 'always' === $text( 'how' ) ) {
			foreach ( array_filter( array_map( 'trim', sent_list( 'in' ) ), 'strlen' ) as $code => $translation ) {
				$rows[ $code ] = compact( 'word', 'note' ) + array(
					'language'    => (string) $code,
					'translation' => $translation === $word ? '' : $translation,
				);
			}
			if ( ! $rows ) {
				settings()->finish( 'words', __( 'Write its translation in at least one language, or choose “Never translate it”. Nothing was saved.', 'openplug-translations' ), 'error' );
			}
		} else {
			$rows[''] = compact( 'word', 'note' ) + array(
				'language'    => '',
				'translation' => '',
			);
		}
		$before = array();
		foreach ( glossary() as $row ) {
			if ( $row['word'] === $word || ( '' !== $was && $row['word'] === $was ) ) {
				$before[] = $row;
			}
		}
		$all     = glossary();
		$changed = array();
		foreach ( save_words( $rows ) as $code => $done ) {
			if ( is_wp_error( $done ) ) {
				settings()->finish( 'words', $done->get_error_message(), 'error' );
			}
			$now = '' === $rows[ $code ]['translation'] ? $word : $rows[ $code ]['translation'];
			$old = '';
			foreach ( $before as $row ) {
				if ( $row['language'] === (string) $code ) {
					$old = '' === $row['translation'] ? $row['word'] : $row['translation'];
				}
			}
			if ( $old !== $now ) {
				$changed[] = array(
					'id'       => $done,
					'word'     => $word,
					'language' => (string) $code,
					'now'      => $now,
					'was'      => $old,
				);
			}
		}
		foreach ( $before as $row ) {
			// What the person took away. A word added again keeps the languages that are not named.
			$kept = $row['word'] === $word && isset( $rows[ $row['language'] ] );
			if ( ! $kept && ( '' !== $was || isset( $rows[''] ) || '' === $row['language'] ) ) {
				delete_word( $row['id'] );
			}
		}
		way_back_of_words( $all );
		set_transient( 'openplug_translations_word_' . get_current_user_id(), $changed, HOUR_IN_SECONDS );
		/* translators: %s: a word. */
		settings()->finish( 'words', sprintf( __( 'Saved: “%s” is in the glossary.', 'openplug-translations' ), $word ), 'success', $changed ? array( 'changed' => 1 ) : array() );
	}
);
on_form(
	'word_delete',
	static function () {
		$word = isset( $_POST['word'] ) && is_string( $_POST['word'] ) ? wp_unslash( $_POST['word'] ) : ''; // phpcs:ignore WordPress.Security -- Checked by on_form(). Only compared.
		$gone = false;
		$all  = glossary();
		foreach ( $all as $row ) {
			$gone = ( $row['word'] === $word && delete_word( $row['id'] ) ) || $gone;
		}
		way_back_of_words( $all );
		/* translators: %s: a word. */
		settings()->finish( 'words', $gone ? sprintf( __( '“%s” is not in the glossary any more.', 'openplug-translations' ), $word ) : __( 'This word was not in the glossary. Nothing was changed.', 'openplug-translations' ), $gone ? 'success' : 'warning' );
	}
);
on_form(
	'words_out',
	static function () {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="glossary-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$file = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- The answer itself.
		fwrite( $file, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- So that spreadsheets read the accents.
		fputcsv( $file, array( 'word', 'language', 'translation', 'note' ), ',', '"', '' );
		foreach ( array_reverse( glossary() ) as $row ) {
			fputcsv( $file, array_map( __NAMESPACE__ . '\\word_cell', array( $row['word'], $row['language'], $row['translation'], $row['note'] ) ), ',', '"', '' );
		}
		exit;
	}
);
on_form(
	'words_in',
	static function () {
		$path = isset( $_FILES['file']['tmp_name'], $_FILES['file']['error'] ) && UPLOAD_ERR_OK === $_FILES['file']['error'] && is_string( $_FILES['file']['tmp_name'] ) ? $_FILES['file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security -- Checked by on_form(). PHP chose this name.
		$rows = '' !== $path && is_uploaded_file( $path ) ? read_word_file( $path ) : new \WP_Error( 'openplug_file', __( 'The file did not arrive. Choose it again: it can be 2 MB at most. Nothing was changed.', 'openplug-translations' ) );
		if ( is_wp_error( $rows ) ) {
			settings()->finish( 'words', $rows->get_error_message(), 'error' );
		}
		set_transient( 'openplug_translations_file_' . get_current_user_id(), $rows, HOUR_IN_SECONDS );
		settings()->finish( 'words', '', 'success', array( 'file' => 1 ) );
	}
);
on_form(
	'words_apply',
	static function () {
		$name = 'openplug_translations_file_' . get_current_user_id();
		$rows = get_transient( $name );
		if ( ! is_array( $rows ) ) {
			settings()->finish( 'words', __( 'Too much time has passed since you chose the file: choose it again. Nothing was changed.', 'openplug-translations' ), 'error' );
		}
		$rows = array_filter(
			$rows,
			static function ( $row ) {
				return in_array( $row['state'], array( 'new', 'changed' ), true );
			}
		);
		$all  = glossary();
		$done = count(
			array_filter(
				save_words( $rows ),
				static function ( $id ) {
					return ! is_wp_error( $id );
				}
			)
		);
		delete_transient( $name );
		way_back_of_words( $all );
		/* translators: %s: number of words. */
		settings()->finish( 'words', sprintf( _n( '%s word is saved. To find the translations that don’t follow it, open “Improve translations”.', '%s words are saved. To find the translations that don’t follow them, open “Improve translations”.', $done, 'openplug-translations' ), number_format_i18n( $done ) ) );
	}
);

<?php
/**
 * Field by field: which fields are translated, which are the same in every language, and which each language has for
 * itself. The page to choose it, what was said about the blocks, the forms of the editor for them, and the actions for an AI.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * How many fields are shown at once.
 */
const FIELDS_SHOWN = 200;

/**
 * Every field of the site, in groups, with what happens to it in the other languages.
 *
 * @return array[] Group => title, and fields: key (for the choice), label, name, type, rule, by. See field_rule().
 */
function field_groups() {
	$groups = array();
	$pages  = array();
	foreach ( option_pages() as $slug => $page ) {
		$pages[] = array(
			'key'   => 'page:' . $slug,
			'label' => $page['title'],
			'name'  => $slug,
			'type'  => 'page',
			'rule'  => $page['rule'],
			'by'    => $page['by'],
		);
	}
	if ( $pages ) {
		$groups['pages'] = array(
			'title'  => __( 'Pages of options', 'openplug-translations' ),
			'fields' => $pages,
		);
	}
	foreach ( function_exists( 'acf_get_field_groups' ) ? (array) acf_get_field_groups() : array() as $group ) {
		$rows = array();
		$seen = array();
		$add  = static function ( array $fields, $before = '' ) use ( &$add, &$rows, &$seen ) {
			foreach ( $fields as $field ) {
				if ( empty( $field['key'] ) || isset( $seen[ $field['key'] ] ) || in_array( $field['type'], array( 'tab', 'accordion', 'message' ), true ) ) {
					continue;
				}
				$seen[ $field['key'] ] = 1;
				$label                 = '' !== (string) $field['label'] ? wp_strip_all_tags( $field['label'] ) : $field['name'];
				list( $rule, $by )     = field_rule( '', $field );
				$rows[]                = array(
					'key'   => $field['key'],
					'label' => $before . $label,
					'name'  => $field['name'],
					'type'  => $field['type'],
					'rule'  => $rule,
					'by'    => $by,
				);
				if ( ! empty( $field['sub_fields'] ) ) {
					$add( $field['sub_fields'], $before . $label . ' › ' );
				}
				foreach ( ! empty( $field['layouts'] ) ? (array) $field['layouts'] : array() as $layout ) {
					empty( $layout['sub_fields'] ) || $add( $layout['sub_fields'], $before . $label . ' › ' . wp_strip_all_tags( $layout['label'] ) . ' › ' );
				}
			}
		};
		$add( (array) acf_get_fields( $group ) );
		if ( $rows ) {
			$groups[ $group['key'] ] = array(
				'title'  => wp_strip_all_tags( $group['title'] ),
				'fields' => $rows,
			);
		}
	}
	$plain = array_merge( array_keys( possible_fields() ), array_keys( told_by_files()['fields'] ) );
	foreach ( array_keys( (array) settings()->get( 'field_rules' ) ) as $key ) {
		if ( ! preg_match( '~^(?:page:|field_)~', $key ) ) {
			$plain[] = $key;
		}
	}
	$rows = array();
	foreach ( array_unique( array_map( 'strval', $plain ) ) as $key ) {
		if ( ! is_protected_field( $key ) ) {
			list( $rule, $by ) = field_rule( $key );
			$rows[]            = array(
				'key'   => $key,
				'label' => field_label( $key ),
				'name'  => $key,
				'type'  => 'custom',
				'rule'  => $rule,
				'by'    => $by,
			);
		}
	}
	if ( $rows ) {
		$groups['other'] = array(
			'title'  => __( 'Other custom fields', 'openplug-translations' ),
			'fields' => $rows,
		);
	}
	return $groups;
}

/**
 * Whether a field is worth a look: somebody chose for it, or we think that its text is not for visitors.
 *
 * @param array $field One of field_groups().
 * @return bool
 */
function is_unusual( array $field ) {
	return 'guess' !== $field['by'] || ( 'follow' === $field['rule'] && in_array( $field['type'], array( 'text', 'textarea' ), true ) );
}

/**
 * A rule in words.
 *
 * @param string $rule Rule.
 * @return string
 */
function rule_words( $rule ) {
	$words = array(
		'translate' => __( 'Translate', 'openplug-translations' ),
		'same'      => __( 'Same in every language', 'openplug-translations' ),
		'alone'     => __( 'Each language its own', 'openplug-translations' ),
		'follow'    => __( 'As the original, until you change it', 'openplug-translations' ),
	);
	return isset( $words[ $rule ] ) ? $words[ $rule ] : $rule;
}

/**
 * Keeps some choices.
 *
 * @param string[] $sent Key of the field => translate, same, alone, or empty to let us choose.
 * @return array Key => choice there was before, only for those that changed.
 */
function save_field_rules( array $sent ) {
	$rules  = (array) settings()->get( 'field_rules' );
	$before = array();
	foreach ( $sent as $key => $rule ) {
		$key = (string) $key;
		if ( '' === $key || strlen( $key ) > 250 || preg_match( '~[\x00-\x1F<>]~', $key ) || ! in_array( $rule, array( '', 'translate', 'same', 'alone' ), true ) || ( 'alone' === $rule && 0 === strpos( $key, 'page:' ) ) ) {
			continue;
		}
		$was = isset( $rules[ $key ] ) ? $rules[ $key ] : '';
		if ( $was === $rule ) {
			continue;
		}
		$before[ $key ] = $was;
		if ( '' === $rule ) {
			unset( $rules[ $key ] );
		} else {
			$rules[ $key ] = $rule;
		}
	}
	if ( $before ) {
		settings()->update( array( 'field_rules' => $rules ) );
	}
	return $before;
}

/**
 * Prints one field, with its choice.
 *
 * @param array $field One of field_groups().
 */
function render_rule( array $field ) {
	$id      = 'openplug-rule-' . substr( md5( $field['key'] ), 0, 12 );
	$rules   = (array) settings()->get( 'field_rules' );
	$chosen  = isset( $rules[ $field['key'] ] ) ? $rules[ $field['key'] ] : '';
	$options = array( 'translate', 'same', 'alone' );
	if ( 'page' === $field['type'] ) {
		$options = array( 'translate', 'same' );
	} elseif ( in_array( $field['type'], array( 'repeater', 'flexible_content', 'group', 'clone', 'image', 'file', 'gallery', 'true_false', 'number', 'range', 'post_object', 'relationship', 'page_link', 'taxonomy', 'user' ), true ) ) {
		$options = array( 'same', 'alone' );
	}
	$by = array(
		'field' => __( 'chosen in ACF', 'openplug-translations' ),
		'file'  => __( 'from the theme or a plugin', 'openplug-translations' ),
	);
	/* translators: %s: what happens to a field, such as Translate. */
	$automatic = '' === $chosen ? sprintf( __( 'Automatic: %s', 'openplug-translations' ), rule_words( $field['rule'] ) ) . ( isset( $by[ $field['by'] ] ) ? ' (' . $by[ $field['by'] ] . ')' : '' ) : __( 'Automatic', 'openplug-translations' );
	echo '<div class="openplug-pair is-line"><div class="openplug-from"><label for="' . esc_attr( $id ) . '"><small><code>' . esc_html( $field['name'] ) . '</code></small><span class="openplug-original-text">' . esc_html( $field['label'] ) . '</span></label></div><div class="openplug-to"><select id="' . esc_attr( $id ) . '" name="rules[' . esc_attr( $field['key'] ) . ']"><option value="">' . esc_html( $automatic ) . '</option>';
	foreach ( $options as $option ) {
		echo '<option value="' . esc_attr( $option ) . '"' . selected( $option, $chosen, false ) . '>' . esc_html( rule_words( $option ) ) . '</option>';
	}
	echo '</select></div></div>';
}

/**
 * Prints the page to choose field by field.
 */
function render_field_rules() {
	if ( ! is_active() ) {
		settings()->nothing( __( 'Add a language first', 'openplug-translations' ), __( 'Then the fields of your site will be here.', 'openplug-translations' ), settings()->url( 'settings' ), __( 'Settings', 'openplug-translations' ) );
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
	$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
	$only   = isset( $_GET['group'] ) && is_string( $_GET['group'] ) ? sanitize_text_field( wp_unslash( $_GET['group'] ) ) : '';
	// phpcs:enable
	$groups = field_groups();
	$here   = array( 'fields' => 1 );
	$shown  = array();
	$count  = 0;
	$more   = false;
	foreach ( $groups as $key => $group ) {
		foreach ( '' !== $only && $only !== (string) $key ? array() : $group['fields'] as $field ) {
			$right = '' !== $search ? false !== mb_stripos( $group['title'] . ' ' . $field['label'] . ' ' . $field['name'], $search ) : ( '' !== $only || is_unusual( $field ) );
			if ( ! $right ) {
				continue;
			}
			if ( ++$count > FIELDS_SHOWN ) {
				$more = true;
				break;
			}
			$shown[ $key ][] = $field;
		}
	}
	echo '<p><a href="' . esc_url( settings()->url( 'settings' ) ) . '#openplug-group-content">' . esc_html__( 'Back to the settings', 'openplug-translations' ) . '</a></p><div class="openplug-filters"><p class="openplug-about">' . esc_html__( 'Texts are translated, and pictures, choices and codes are as in the original until you change them. Here you decide otherwise.', 'openplug-translations' ) . '</p><form method="get" class="openplug-search"><input type="hidden" name="page" value="openplug-translations"><input type="hidden" name="tab" value="settings"><input type="hidden" name="fields" value="1"><label class="screen-reader-text" for="openplug-find-field">' . esc_html__( 'Search a field', 'openplug-translations' ) . '</label><input type="search" id="openplug-find-field" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search a field', 'openplug-translations' ) . '"><button type="submit" class="button">' . esc_html__( 'Search', 'openplug-translations' ) . '</button></form></div>';
	if ( $shown ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="openplug-settings" data-unsaved="' . esc_attr__( 'You have changes that are not saved.', 'openplug-translations' ) . '"><input type="hidden" name="action" value="openplug_translations_fields"><input type="hidden" name="find" value="' . esc_attr( $search ) . '"><input type="hidden" name="group" value="' . esc_attr( $only ) . '">';
		wp_nonce_field( 'openplug_translations_fields' );
		foreach ( $shown as $key => $fields ) {
			settings()->open_panel( $groups[ $key ]['title'], '' === $search . $only ? __( 'The unusual ones: somebody chose for them, or their text does not look like one for visitors.', 'openplug-translations' ) : '' );
			echo '<div class="openplug-body openplug-lines">';
			array_map( __NAMESPACE__ . '\\render_rule', $fields );
			echo '</div>';
			settings()->close_panel();
		}
		if ( $more ) {
			/* translators: %s: number. */
			echo '<p class="openplug-about">' . esc_html( sprintf( __( 'Only the first %s are here. Search to find the others.', 'openplug-translations' ), number_format_i18n( FIELDS_SHOWN ) ) ) . '</p>';
		}
		echo '<div class="openplug-save"><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'openplug-translations' ) . '</button><button type="reset" class="button hide-if-no-js">' . esc_html__( 'Discard', 'openplug-translations' ) . '</button><span class="openplug-unsaved" role="status"></span></div></form>';
	} elseif ( '' !== $search . $only ) {
		settings()->nothing( __( 'No field like this', 'openplug-translations' ), __( 'Try other words, or look at all of them.', 'openplug-translations' ), settings()->url( 'settings', $here ), __( 'All the groups', 'openplug-translations' ) );
	}
	if ( '' !== $search . $only ) {
		echo '<p><a href="' . esc_url( settings()->url( 'settings', $here ) ) . '">' . esc_html__( 'All the groups', 'openplug-translations' ) . '</a></p>';
		return;
	}
	settings()->open_panel( __( 'All the fields', 'openplug-translations' ), __( 'Open a group to choose for its fields.', 'openplug-translations' ) );
	echo '<div class="openplug-body"><ul>';
	foreach ( $groups as $key => $group ) {
		/* translators: %s: number of fields. */
		echo '<li><a href="' . esc_url( settings()->url( 'settings', $here + array( 'group' => $key ) ) ) . '">' . esc_html( $group['title'] ) . '</a> <span class="count">' . esc_html( sprintf( _n( '%s field', '%s fields', count( $group['fields'] ), 'openplug-translations' ), number_format_i18n( count( $group['fields'] ) ) ) ) . '</span></li>';
	}
	echo '</ul></div>';
	settings()->close_panel();
	render_taught();
}

/**
 * Prints what people said about the texts of the blocks, to change their mind.
 */
function render_taught() {
	$taught = get_option( TAUGHT );
	if ( ! is_array( $taught ) || ! $taught ) {
		return;
	}
	settings()->open_panel( __( 'Texts of the blocks', 'openplug-translations' ), __( 'What you answered in the editor. It counts for every page.', 'openplug-translations' ) );
	echo '<div class="openplug-body openplug-scroll"><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Block', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'Setting', 'openplug-translations' ) . '</th><th scope="col">' . esc_html__( 'Answer', 'openplug-translations' ) . '</th><td></td></tr></thead><tbody>';
	foreach ( $taught as $block => $paths ) {
		foreach ( (array) $paths as $path => $is_text ) {
			echo '<tr><td><code>' . esc_html( $block ) . '</code></td><td><code>' . esc_html( $path ) . '</code></td><td>' . esc_html( $is_text ? __( 'Translate', 'openplug-translations' ) : __( 'Not a text', 'openplug-translations' ) ) . '</td><td>';
			button_form(
				'teach',
				__( 'Forget', 'openplug-translations' ),
				array(
					'block'   => $block,
					'path'    => $path,
					'is_text' => '',
				)
			);
			echo '</td></tr>';
		}
	}
	echo '</tbody></table></div>';
	settings()->close_panel();
}

/**
 * One text sent by a form.
 *
 * @param string $name Field.
 * @return string
 */
function sent_word( $name ) {
	// phpcs:ignore WordPress.Security.NonceVerification -- Checked by on_form().
	return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
}

on_form(
	'fields',
	static function () {
		$changed = save_field_rules( sent_list( 'rules' ) );
		if ( $changed ) {
			$undo = array();
			foreach ( $changed as $key => $rule ) {
				$undo[] = array(
					'key'  => (string) $key,
					'rule' => $rule,
				);
			}
			way_back( 'change-field-rules', array( 'fields' => $undo ), array(), array( 'fields' => History::first_of( array_map( 'strval', array_keys( $changed ) ) ) ) );
		}
		settings()->finish(
			'settings',
			$changed ? __( 'Saved. A page takes the new choice the next time it is saved.', 'openplug-translations' ) : __( 'Nothing has changed.', 'openplug-translations' ),
			$changed ? 'success' : 'info',
			array_filter(
				array(
					'fields' => 1,
					's'      => sent_word( 'find' ),
					'group'  => sent_word( 'group' ),
				)
			)
		);
	}
);

on_form(
	'teach',
	static function ( $code, $id ) {
		$answer = sent_word( 'is_text' );
		$done   = teach_block_text( sent_word( 'block' ), sent_word( 'path' ), '' === $answer ? null : '1' === $answer );
		$said   = is_wp_error( $done ) ? $done->get_error_message() : ( '1' === $answer ? __( 'Now it is among the sentences to translate, on every page that has this block.', 'openplug-translations' ) : ( '' === $answer ? __( 'Forgotten.', 'openplug-translations' ) : __( 'It stays as in the original, and we won’t say it again.', 'openplug-translations' ) ) );
		settings()->finish(
			$id ? 'pages' : 'settings',
			$said,
			is_wp_error( $done ) ? 'error' : 'success',
			$id ? array(
				'translate' => $id,
				'to'        => $code,
			) : array( 'fields' => 1 )
		);
	},
	''
);

on_form(
	'swaps',
	static function ( $code, $id ) {
		$done = save_swaps( $id, $code, sent_list( 'swaps' ) );
		settings()->finish(
			'pages',
			is_wp_error( $done ) ? $done->get_error_message() : ( ! $done['changed'] ? __( 'Nothing has changed.', 'openplug-translations' ) : ( $done['online'] ? __( 'Saved. Visitors see it now.', 'openplug-translations' ) : __( 'Saved. Visitors see it when the translation goes online.', 'openplug-translations' ) ) ),
			is_wp_error( $done ) ? 'error' : 'success',
			array(
				'translate' => $id,
				'to'        => $code,
			)
		);
	},
	''
);

/**
 * A list of keys and texts, for the actions.
 *
 * @param string $about What it is.
 * @param string $value Name of the second field.
 * @return array
 */
function keyed_list( $about, $value = 'translation' ) {
	return array(
		'type'        => 'array',
		'minItems'    => 1,
		'maxItems'    => 500,
		'items'       => array(
			'type'                 => 'object',
			'properties'           => array(
				'key'  => array( 'type' => 'string' ),
				$value => array( 'type' => 'string' ),
			),
			'required'             => array( 'key', $value ),
			'additionalProperties' => false,
		),
		'description' => $about,
	);
}

/**
 * The actions for fields, blocks, pages of options, categories, and other pictures, files and links.
 *
 * @param array $language Describes a field with a language.
 * @param array $page     Describes a field with a page.
 * @return array[]
 */
function content_actions( array $language, array $page ) {
	$category = array(
		'type'        => 'integer',
		'minimum'     => 1,
		'description' => 'ID of the category, tag or other term, in the main language.',
	);
	return array(
		'read-field-rules'      => array(
			'label'       => __( 'Which fields are translated', 'openplug-translations' ),
			'description' => 'Lists the custom fields and the pages of options, with what happens to each in the other languages. Without a search it gives only the unusual ones: those somebody chose, and the texts that look like codes.',
			'input'       => array(
				'search' => array(
					'type'        => 'string',
					'description' => 'Words of the field, of its group, or its name.',
				),
			),
			'returns'     => 'fields: key, group, label, name, type, rule (translate; same: always as the original; alone: each language its own; follow: as the original until somebody changes it), by (you, field, file or guess); more (true when there are others: search with other words).',
			'run'         => static function ( $input ) {
				$search = isset( $input['search'] ) ? trim( $input['search'] ) : '';
				$list   = array();
				foreach ( field_groups() as $group ) {
					foreach ( $group['fields'] as $field ) {
						if ( '' === $search ? is_unusual( $field ) : false !== mb_stripos( $group['title'] . ' ' . $field['label'] . ' ' . $field['name'], $search ) ) {
							$list[] = array( 'group' => $group['title'] ) + $field;
						}
					}
				}
				return array(
					'fields' => array_slice( $list, 0, FIELDS_SHOWN ),
					'more'   => count( $list ) > FIELDS_SHOWN,
				);
			},
		),
		'change-field-rules'    => array(
			'label'       => __( 'Choose which fields are translated', 'openplug-translations' ),
			'told'        => __( 'Fields to translate changed', 'openplug-translations' ),
			'description' => 'Says what happens to some fields in the other languages. A page takes the new choice the next time it is saved.',
			'kind'        => 'change',
			'input'       => array( 'fields' => keyed_list( 'Key of the field, as given by read-field-rules, and its rule: translate, same (always as the original), alone (each language its own, copied once), or empty to let the plugin choose. A page of options takes only translate, same or empty.', 'rule' ) ),
			'required'    => array( 'fields' ),
			'returns'     => 'changed (how many), and undo.',
			'run'         => static function ( $input ) {
				$before = save_field_rules( array_column( $input['fields'], 'rule', 'key' ) );
				$undo   = array();
				foreach ( $before as $key => $rule ) {
					$undo[] = array(
						'key'  => (string) $key,
						'rule' => $rule,
					);
				}
				return array(
					'changed' => count( $before ),
					'undo'    => $undo ? array(
						'action' => 'openplug-translations/change-field-rules',
						'input'  => array( 'fields' => $undo ),
					) : null,
				);
			},
		),
		'mark-as-text'          => array(
			'label'       => __( 'Say whether a setting of a block is a text', 'openplug-translations' ),
			'told'        => __( 'Text of a block decided', 'openplug-translations' ),
			'description' => 'read-page gives in not_read the texts of blocks it does not know. Say here if one is for visitors (yes): then it is among the sentences of every page with that block. Or that it is a code (no), and it is not mentioned any more.',
			'kind'        => 'change',
			'capability'  => wide_capability(), // It counts for every page of the site.
			'input'       => array(
				'block'   => array(
					'type'        => 'string',
					'description' => 'As in not_read, such as acme/hero.',
				),
				'setting' => array(
					'type'        => 'string',
					'description' => 'The name in not_read, such as title or items.0.label: it counts for every item of the list.',
				),
				'text'    => array(
					'type' => 'string',
					'enum' => array( 'yes', 'no', 'forget' ),
				),
			),
			'required'    => array( 'block', 'setting', 'text' ),
			'returns'     => 'done, and undo.',
			'run'         => static function ( $input ) {
				$done = teach_block_text( $input['block'], $input['setting'], 'forget' === $input['text'] ? null : 'yes' === $input['text'] );
				return is_wp_error( $done ) ? $done : array(
					'done' => true,
					'undo' => array(
						'action' => 'openplug-translations/mark-as-text',
						'input'  => array( 'text' => null === $done['before'] ? 'forget' : ( $done['before'] ? 'yes' : 'no' ) ) + $input,
					),
				);
			},
		),
		'read-category-texts'   => array(
			'label'       => __( 'Texts of a category', 'openplug-translations' ),
			'description' => 'Gives the name, the description and the texts in the fields of a category, a tag or another term, with their translation.',
			'capability'  => capability(),
			'input'       => array(
				'category' => $category,
				'language' => $language,
			),
			'required'    => array( 'category', 'language' ),
			'returns'     => 'name: original and translation; texts: key, label, original, translation.',
			'run'         => __NAMESPACE__ . '\\act_category_texts',
		),
		'save-category-texts'   => array(
			'label'       => __( 'Translate a category', 'openplug-translations' ),
			'told'        => __( 'Category translated', 'openplug-translations' ),
			'description' => 'Writes the name, the description and the texts of a category given by read-category-texts. The first time the name is needed. An empty text goes back to the original.',
			'kind'        => 'change',
			'capability'  => capability(),
			'input'       => array(
				'category' => $category,
				'language' => $language,
				'name'     => array( 'type' => 'string' ),
				'texts'    => keyed_list( 'Key of the text and its translation.' ),
			),
			'required'    => array( 'category', 'language' ),
			'returns'     => 'translation (its ID), problems, and undo.',
			'run'         => static function ( $input ) {
				$read = act_category_texts( $input );
				if ( is_wp_error( $read ) ) {
					return $read;
				}
				list( $sent, $undo, $problems ) = compare_texts( isset( $input['texts'] ) ? $input['texts'] : array(), $read['texts'], 'read-category-texts' );
				$name = isset( $input['name'] ) ? array( 'name' => $input['name'] ) : array();
				$done = save_term( $input['category'], $input['language'], $name + array( 'texts' => $sent ) );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				$back = '' === $read['name']['translation'] ? array() : array( 'name' => $read['name']['translation'] ); // A category that was not translated can't lose its name again.
				return array(
					'translation' => $done,
					'problems'    => $problems,
					'undo'        => $back || $undo ? array(
						'action' => 'openplug-translations/save-category-texts',
						'input'  => array(
							'category' => $input['category'],
							'language' => $input['language'],
						) + $back + ( $undo ? array( 'texts' => $undo ) : array() ),
					) : null,
				);
			},
		),
		'read-files-and-links'  => array(
			'label'       => __( 'Pictures, files and links of a page', 'openplug-translations' ),
			'description' => 'Lists the pictures, the files and the links of a page, and which other ones a language has in their place: such as a brochure in German.',
			'capability'  => capability(),
			'input'       => array(
				'page'     => $page,
				'language' => $language,
			),
			'required'    => array( 'page', 'language' ),
			'returns'     => 'items: key, kind (picture, file or link), label, original and current: file (its number in the media library, or 0), url, name; current is null when it is the one of the original; by_itself: a link to a page of the site that visitors already get in their language.',
			'run'         => static function ( $input ) {
				$rows = swaps_of( $input['page'], $input['language'] );
				return is_wp_error( $rows ) ? $rows : array( 'items' => $rows );
			},
		),
		'change-files-and-links' => array(
			'label'       => __( 'Another picture, file or link for one language', 'openplug-translations' ),
			'told'        => __( 'Files or links of a language changed', 'openplug-translations' ),
			'description' => 'Puts another picture, file or link in one language, while the translation goes on following the original. If the translation is online and has nothing waiting, visitors see it at once.',
			'kind'        => 'change',
			'capability'  => capability(),
			'input'       => array(
				'page'     => $page,
				'language' => $language,
				'items'    => keyed_list( 'Key given by read-files-and-links, and what to put there: the number of a file of the media library, or for files and links a whole address. Empty: the one of the original.', 'value' ),
			),
			'required'    => array( 'page', 'language', 'items' ),
			'returns'     => 'changed (how many), online (whether visitors see them now), and undo.',
			'run'         => static function ( $input ) {
				$done = save_swaps( $input['page'], $input['language'], array_column( $input['items'], 'value', 'key' ) );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
				$undo = array();
				foreach ( $done['before'] as $key => $value ) {
					$undo[] = array(
						'key'   => (string) $key,
						'value' => (string) $value,
					);
				}
				return array(
					'changed' => $done['changed'],
					'online'  => $done['online'],
					'undo'    => $undo ? array(
						'action' => 'openplug-translations/change-files-and-links',
						'input'  => array( 'items' => $undo ) + $input,
					) : null,
				);
			},
		),
	);
}

/**
 * Compares what was sent with what there is.
 *
 * @param array[] $sent Each with key and translation.
 * @param array[] $have Each with key and translation.
 * @param string  $read Action that gives the keys.
 * @return array[] What to save (key => text), what brings it back, and what is wrong.
 */
function compare_texts( array $sent, array $have, $read ) {
	$before   = array_column( $have, 'translation', 'key' );
	$texts    = array();
	$undo     = array();
	$problems = array();
	foreach ( $sent as $text ) {
		if ( ! isset( $before[ $text['key'] ] ) ) {
			$problems[] = $text['key'] . ': there is no text with this key. Read them again with ' . $read . '.';
			continue;
		}
		if ( $before[ $text['key'] ] !== $text['translation'] ) {
			$texts[ $text['key'] ] = $text['translation'];
			$undo[]                = array(
				'key'         => $text['key'],
				'translation' => $before[ $text['key'] ],
			);
		}
	}
	return array( $texts, $undo, $problems );
}

/**
 * Action: the texts of a category.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_category_texts( array $input ) {
	$known = known_code( $input['language'] );
	if ( is_wp_error( $known ) ) {
		return $known;
	}
	$term = get_term( $input['category'] );
	if ( ! $term instanceof \WP_Term || ! in_array( $term->taxonomy, translatable_taxonomies(), true ) || language_of_object( $term->term_id, 'term' ) === $input['language'] ) {
		return new \WP_Error( 'openplug_term', 'There is no category with this ID that can be translated in this language. Nothing has changed.', array( 'status' => 404 ) );
	}
	if ( ! current_user_can( get_taxonomy( $term->taxonomy )->cap->edit_terms ) ) {
		return new \WP_Error( 'openplug_forbidden', __( 'You are not allowed to translate categories and tags. Nothing was saved.', 'openplug-translations' ), array( 'status' => 403 ) );
	}
	$own = get_term( version_in( $term->term_id, $input['language'], 'term' ) );
	return array(
		'name'  => array(
			'original'    => wp_specialchars_decode( $term->name, ENT_QUOTES ),
			'translation' => $own instanceof \WP_Term ? wp_specialchars_decode( $own->name, ENT_QUOTES ) : '',
		),
		'texts' => term_texts( $term->term_id, $input['language'] ),
	);
}

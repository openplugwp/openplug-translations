<?php
/**
 * Who reads a text of the code: visitors, or only who works in the dashboard.
 *
 * The code says it in many ways: the folder, what a function does, the moment of WordPress it is called at, and who calls
 * it. A function is of the dashboard when it plainly is, or when only functions of the dashboard call it. When in doubt it
 * is of the site: nothing visitors read is hidden. And what somebody has met on a page of the site stays of the site.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Option with the parts of the dashboard in the code being read. Deleted when the reading ends.
 */
const INSIDE = 'openplug_translations_inside';

/**
 * Condition for the texts that are only in the dashboard.
 *
 * @param string $column Column with the traits.
 * @return string SQL.
 */
function dashboard_sql( $column = 'traits' ) {
	return "( $column & " . ( IN_DASHBOARD | ON_SITE ) . ' ) = ' . IN_DASHBOARD;
}

/**
 * Whether a file is of the dashboard, from its name and folder.
 *
 * @param string $file Path inside the theme or the plugin.
 * @return bool
 */
function is_dashboard_file( $file ) {
	return (bool) preg_match( '~(?:^|/)(?:[\w-]*admin[\w-]*|dashboard|settings|options?|editor|block-editor|gutenberg|customizer|elementor|wizard|onboarding|setup|suite|abilities|(?:class-)?[\w-]*(?:list-table|meta-?box(?:es)?|importer|exporter)|class-[\w-]*privacy[\w-]*|[\w-]*rest[\w-]*-controller|\w*RestController|uninstall|installer|install|upgrades?|updater?s?|migrations?|cli)(?:/|[._-][\w.-]*$)~i', $file );
}

/**
 * Whether a script is of the dashboard: it uses the pieces of the editor or of its screens.
 *
 * @param string $code JavaScript.
 * @return bool
 */
function is_dashboard_script( $code ) {
	return (bool) preg_match( '~wp\.(?:blockEditor|editor|editPost|components|customize)\b|@wordpress/(?:block-editor|editor|edit-post|components)\b|\bregisterBlockType\s*\(~', $code );
}

/**
 * Whether what is hooked there happens in the dashboard.
 *
 * @param string $hook Name of an action or of a filter.
 * @return bool
 */
function is_dashboard_hook( $hook ) {
	return (bool) preg_match( '~^(?:admin_(?!bar)|load-|network_admin|user_admin|wp_dashboard|manage_|bulk_actions|handle_bulk|views_|plugin_action_links|plugin_row_meta|after_plugin_row|(?:post|page|user|tag|media|comment)_row_actions|enqueue_block_editor|block_editor_|block_categories|customize_|add_meta_boxes|do_meta_boxes|edit_form_|post_submitbox|show_user_profile|edit_user_profile|personal_options|quick_edit|restrict_manage|site_status_tests|debug_information|wp_privacy_personal_data|(?:edited|created)_|\w+_(?:add|edit)_form(?:_fields)?$|current_screen|in_admin_|woocommerce_(?:settings|admin|product_data|product_options|process_product)|openplug_(?:suite|weekly|abilities|history))~', $hook );
}

/**
 * Splits a file in its functions. What is outside of them is the piece without a name.
 *
 * @param string $code PHP.
 * @return array[] Each with name, start, end, inside (is of the dashboard by itself), calls (names it mentions) and site (names it hands to a moment of the site).
 */
function pieces_of_code( $code ) {
	$pieces = array( array( 'name' => '', 'start' => 0, 'end' => strlen( $code ), 'text' => '', 'calls' => array() ) );
	$open   = array( array( 0, -1 ) ); // Piece, and how deep its braces are.
	$deep   = 0;
	$at     = 0;
	$wait   = 0; // Place of the word "function", until its name comes.
	$next   = null; // A function that has its name, and not yet its first brace.
	$word   = '';
	foreach ( token_get_all( $code ) as $token ) {
		$kind = is_array( $token ) ? $token[0] : 0;
		$text = is_array( $token ) ? $token[1] : $token;
		$now  = end( $open )[0];
		if ( T_COMMENT !== $kind && T_DOC_COMMENT !== $kind && T_INLINE_HTML !== $kind || strlen( $text ) < 2000 ) {
			$pieces[ $now ]['text'] .= T_COMMENT === $kind || T_DOC_COMMENT === $kind ? '' : $text;
		}
		if ( T_FUNCTION === $kind ) {
			$wait = $at + 1;
		} elseif ( $wait && T_STRING === $kind ) {
			$next = array( $text, $wait - 1 );
			$wait = 0;
		} elseif ( $wait && '(' === $text ) {
			$wait = 0; // Without a name: it is of the function around it.
		} elseif ( '{' === $text || T_CURLY_OPEN === $kind || T_DOLLAR_OPEN_CURLY_BRACES === $kind ) {
			if ( $next && '{' === $text ) {
				$pieces[] = array( 'name' => $next[0], 'start' => $next[1], 'end' => strlen( $code ), 'text' => '', 'calls' => array() );
				$open[]   = array( count( $pieces ) - 1, $deep );
				$next     = null;
			}
			++$deep;
		} elseif ( '}' === $text ) {
			--$deep;
			if ( count( $open ) > 1 && end( $open )[1] === $deep ) {
				$pieces[ array_pop( $open )[0] ]['end'] = $at + 1;
			}
		} elseif ( ';' === $text ) {
			$next = null; // Only announced, as in an interface.
		} elseif ( '(' === $text && '' !== $word ) {
			$pieces[ $now ]['calls'][ $word ] = true;
		} elseif ( T_CONSTANT_ENCAPSED_STRING === $kind && preg_match( '~^.[\w\\\\:]{3,80}.$~', $text ) ) {
			$name = (string) preg_replace( '~^.*[\\\\:]~', '', substr( $text, 1, -1 ) );
			$pieces[ $now ]['calls'][ $name ] = true;
		}
		if ( T_WHITESPACE !== $kind ) {
			$word = T_STRING === $kind || ( $text && preg_match( '~^\\\\?\w[\w\\\\]*$~', $text ) ) ? (string) preg_replace( '~^.*\\\\~', '', $text ) : '';
		}
		$at += strlen( $text );
	}
	$whole = (bool) preg_match( '~^\s*namespace\s+[\w\\\\]*\\\\Admin\b|\bextends\s+\\\\?(?:WP_List_Table|WP_Customize_\w+|WP_CLI_Command)\b|if\s*\(\s*!\s*is_admin\(\)\s*\)\s*\{?\s*(?:return|exit)~m', $code );
	foreach ( $pieces as $number => $piece ) {
		$text   = $piece['text'];
		$inside = $whole || preg_match( '~(?:^|_)(?:admin|dashboard|notices?|meta_?box(?:es)?|wizard|onboarding|list_table|init_form_fields|get_item_schema|get_collection_params|get_endpoint_args\w*|privacy_policy_content|settings_(?:page|fields|sections|tab)|(?:row|bulk)_actions|cli)(?:_|$)~i', $piece['name'] );
		$inside = $inside || preg_match( '~\b(?:submit_button|settings_fields|do_settings_sections|add_settings_\w+|add_(?:menu|submenu|options|theme|management|dashboard)_page|add_meta_box|check_admin_referer|get_current_screen|get_edit_post_link|register_setting|wp_add_privacy_policy_content)\s*\(|\badmin_url\s*\((?!\s*[\'"]admin-(?:ajax|post)\.php[\'"]\s*\))|current_user_can\s*\(\s*[\'"](?:manage_|activate_|install_|edit_others|edit_theme|list_users)|\bWP_CLI::|class=\\\\?["\'][^"\']*(?:button-primary|button-secondary|notice notice-|form-table|widefat|wp-list-table|postbox|hide-if-(?:no-)?js|dashicons)|class=\\\\?["\'](?:button|description|wrap)["\' ]|[\'"]type[\'"]\s*=>\s*[\'"](?:string|integer|object|boolean)[\'"]~', $text );
		$site   = array();
		$to     = array();
		if ( preg_match_all( '~\badd_(?:action|filter)\s*\(\s*([\'"])(.+?)\1\s*(?:\.[^,]*)?,\s*(?:(?:array\s*\(|\[)[^,()\[\]]*,\s*|__NAMESPACE__\s*\.\s*)?[\'"]([\w\\\\:]+)[\'"]~', $text, $hooks, PREG_SET_ORDER ) ) {
			foreach ( $hooks as $hook ) {
				$name  = (string) preg_replace( '~^.*[\\\\:]~', '', $hook[3] );
				$quiet = is_dashboard_hook( $hook[2] ) || ( 0 === strpos( $hook[2], 'wp_ajax_' ) && 0 !== strpos( $hook[2], 'wp_ajax_nopriv_' ) );
				if ( $quiet ) {
					$to[ $name ] = true;
				} else {
					$site[ $name ] = true;
				}
			}
		}
		$pieces[ $number ] = array(
			'name'   => $piece['name'],
			'start'  => $piece['start'],
			'end'    => $piece['end'],
			'inside' => (bool) $inside,
			'calls'  => array_diff_key( $piece['calls'], $to ), // Handed over to the dashboard: that is not a call from here.
			'site'   => $site,
			'desk'   => $to,
		);
	}
	return $pieces;
}

/**
 * Looks for the parts of the dashboard in a theme or in a plugin.
 *
 * @param string   $folder Folder, or the only file of a plugin.
 * @param string[] $files  Its files.
 * @param float    $until  When to give up: then only the names of the files count.
 * @return array[] File => places, each with start and end.
 */
function dashboard_parts( $folder, array $files, $until ) {
	if ( ! function_exists( 'token_get_all' ) ) {
		return array();
	}
	$all     = array();
	$callers = array();
	$site    = array();
	$desk    = array();
	foreach ( $files as $file ) {
		if ( ! preg_match( '~(?:^|\.)php$~i', '' === $file ? 'php' : $file ) ) {
			continue;
		}
		if ( microtime( true ) > $until ) {
			return array();
		}
		$code = @file_get_contents( $folder . ( '' === $file ? '' : '/' . $file ) ); // phpcs:ignore WordPress -- A file of the site. If it can't be read, it has nothing for us.
		if ( ! is_string( $code ) || '' === $code ) {
			continue;
		}
		$aside = is_dashboard_file( $file );
		foreach ( pieces_of_code( $code ) as $piece ) {
			$number         = count( $all );
			$all[ $number ] = array( $file, $piece['start'], $piece['end'], $piece['inside'] || $aside, $piece['name'] );
			$site          += $piece['site'];
			$desk          += $piece['desk'];
			foreach ( $piece['calls'] as $name => $yes ) {
				$callers[ $name ][] = $number;
			}
		}
	}
	do {
		$more = false;
		foreach ( $all as $number => $piece ) {
			$name = $piece[4];
			if ( $piece[3] || '' === $name || isset( $site[ $name ] ) || ( ! isset( $callers[ $name ] ) && ! isset( $desk[ $name ] ) ) ) {
				continue;
			}
			$only = true;
			foreach ( isset( $callers[ $name ] ) ? $callers[ $name ] : array() as $from ) {
				if ( ! $all[ $from ][3] && $from !== $number ) {
					$only = false;
					break;
				}
			}
			if ( $only ) {
				$all[ $number ][3] = true;
				$more              = true;
			}
		}
	} while ( $more );
	$parts = array();
	foreach ( $all as $piece ) {
		$parts[ $piece[0] ][] = array( $piece[1], $piece[2], (int) $piece[3] );
	}
	foreach ( $parts as $file => $places ) {
		if ( ! array_filter( array_column( $places, 2 ) ) ) {
			unset( $parts[ $file ] ); // All of the site.
		}
	}
	return $parts;
}

/**
 * Whether a place in a file is of the dashboard: the smallest function around it says so.
 *
 * @param array[] $places Of dashboard_parts(), for that file.
 * @param int     $at     Place.
 * @return bool
 */
function is_inside( array $places, $at ) {
	$small  = PHP_INT_MAX;
	$inside = false;
	foreach ( $places as $place ) {
		if ( $at >= $place[0] && $at < $place[1] && $place[1] - $place[0] < $small ) {
			$small  = $place[1] - $place[0];
			$inside = (bool) $place[2];
		}
	}
	return $inside;
}

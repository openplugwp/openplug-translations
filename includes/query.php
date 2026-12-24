<?php
/**
 * Lists in one language: posts, terms, search, archives, feeds, comments, REST. The sitemap keeps them all. What is
 * in one language only is found in each of them.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * What to put in a query to choose the language by hand: a code, or "all".
 *
 *     get_posts( array( 'openplug_lang' => 'en' ) );
 */
const QUERY_VAR = 'openplug_lang';

/**
 * Hidden terms of the languages that are not the main one, also of those taken away: their content is still theirs.
 *
 * @param string   $kind term for posts, kind for categories and other terms.
 * @param string[] $skip Codes to leave out.
 * @return int[] term_taxonomy_id.
 */
function language_terms( $kind = 'term', array $skip = array() ) {
	$saved = saved_languages();
	$all   = array_diff_key( $saved['others'] + ( isset( $saved['gone'] ) ? $saved['gone'] : array() ), array_flip( $skip ) );
	return array_values( array_map( 'intval', wp_list_pluck( $all, $kind ) ) );
}

/**
 * The condition that keeps one language.
 *
 * @param string $code Code, "all", "visible" for the languages visitors can see, or "sitemap" for those of them on the main domain.
 * @param string $kind term for posts, kind for categories and other terms.
 * @return array{0:string,1:int[]}|null IN or NOT IN, and which terms. Null when there is nothing to leave out.
 */
function language_condition( $code, $kind = 'term' ) {
	$saved = saved_languages();
	if ( 'all' === $code ) {
		return null;
	}
	if ( isset( $saved['others'][ $code ] ) ) {
		return array( 'IN', array( (int) $saved['others'][ $code ][ $kind ] ) );
	}
	$many = in_array( $code, array( 'visible', 'sitemap' ), true );
	$seen = $many ? array_filter( array_map( 'strval', array_keys( $saved['others'] ) ), __NAMESPACE__ . '\\is_public' ) : array();
	if ( 'sitemap' === $code ) {
		$seen = array_diff( $seen, array_map( 'strval', array_keys( language_domains() ) ) );
	}
	$not = language_terms( $kind, $seen );
	if ( ! $many && $saved['main']['code'] !== $code ) {
		return array( 'IN', array( 0 ) ); // A language that is not there.
	}
	return $not ? array( 'NOT IN', $not ) : null;
}

/**
 * The same condition as SQL, for the queries that WordPress writes by hand.
 *
 * @param string $column Column with the ID.
 * @param string $code   Code.
 * @param string $kind   term for posts, kind for categories and other terms.
 * @return string Starts with AND, or is empty.
 */
function language_sql( $column, $code, $kind = 'term' ) {
	global $wpdb;
	$condition = language_condition( $code, $kind );
	return $condition ? " AND $column {$condition[0]} ( SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN (" . implode( ',', $condition[1] ) . ') )' : '';
}

/**
 * Types a query is about.
 *
 * @param \WP_Query $query Query.
 * @return string[]|null Null when it is about any type.
 */
function queried_types( $query ) {
	$types = $query->get( 'post_type' );
	if ( 'any' === $types || ( ! $types && ( $query->is_search || $query->is_tax || $query->is_category || $query->is_tag ) ) ) {
		return null;
	}
	return $types ? array_map( 'strval', (array) $types ) : array( 'post' );
}

/**
 * Types with pages that are in one language only, and appear in every language as they are.
 *
 * @return string[]
 */
function shared_types() {
	static $kept = array();
	$own = translatable_types();
	$key = implode( ',', $own );
	if ( isset( $kept[ $key ] ) ) {
		return $kept[ $key ];
	}
	$all = array();
	foreach ( get_post_types( array(), 'objects' ) as $type ) {
		if ( is_post_type_viewable( $type ) && 'attachment' !== $type->name && ! in_array( $type->name, $own, true ) ) {
			$all[] = (string) $type->name;
		}
	}
	if ( did_action( 'wp_loaded' ) ) {
		$kept[ $key ] = $all;
	}
	return $all;
}

/**
 * The same for categories and other terms.
 *
 * @return string[]
 */
function shared_taxonomies() {
	static $kept = array();
	$own = translatable_taxonomies();
	$key = implode( ',', $own );
	if ( isset( $kept[ $key ] ) ) {
		return $kept[ $key ];
	}
	$all = array();
	foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
		if ( is_taxonomy_viewable( $taxonomy ) && 'post_format' !== $taxonomy->name && ! in_array( $taxonomy->name, $own, true ) ) {
			$all[] = (string) $taxonomy->name;
		}
	}
	if ( did_action( 'wp_loaded' ) ) {
		$kept[ $key ] = $all;
	}
	return $all;
}

/**
 * Whether a query can find, among the posts of a language, also some of a type that has none.
 *
 * @param \WP_Query     $query Query.
 * @param string[]|null $types As queried_types().
 * @return bool
 */
function mixes_shared( $query, $types ) {
	if ( null === $types && ! $query->is_search && 'any' !== $query->get( 'post_type' ) ) {
		// The archive of a category: WordPress looks in the types that have it.
		$types = array();
		foreach ( isset( $query->tax_query->queried_terms ) ? array_keys( (array) $query->tax_query->queried_terms ) : array() as $taxonomy ) {
			$about = get_taxonomy( $taxonomy );
			$types = array_merge( $types, $about ? $about->object_type : array() );
		}
	}
	$types = null === $types ? array_diff( get_post_types( array( 'exclude_from_search' => false ) ), array( 'attachment' ) ) : $types;
	return (bool) array_diff( $types, translatable_types() );
}

/**
 * Keeps, in a query, the posts of one language and those of the types that have none.
 *
 * @param string    $where SQL.
 * @param \WP_Query $query Query.
 * @return string
 */
function where_shared( $where, $query ) {
	global $wpdb;
	$code = $query->get( 'openplug_mixed' );
	if ( ! is_string( $code ) || ! isset( other_languages()[ $code ] ) ) {
		return $where;
	}
	$types = translatable_types();
	$names = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	// phpcs:ignore WordPress.DB -- As many signs as types.
	return $where . $wpdb->prepare( " AND ( {$wpdb->posts}.post_type NOT IN ($names)", $types ) . ' OR' . substr( language_sql( $wpdb->posts . '.ID', $code ), 4 ) . ' )';
}

/**
 * Keeps the posts of one language in a query.
 *
 * @param \WP_Query $query Query.
 */
function filter_posts( $query ) {
	$asked = $query->get( QUERY_VAR );
	$code  = is_string( $asked ) && '' !== $asked ? $asked : visit_language();
	if ( '' === $code || 'all' === $code ) {
		return;
	}
	$types = queried_types( $query );
	if ( null !== $types && ! array_intersect( $types, translatable_types() ) ) {
		return;
	}
	if ( ! $asked ) {
		if ( $query->is_singular || $query->is_404 ) {
			return; // One page, asked by name or by number: send_to_address() looks at its language.
		}
		$main = main_language()['code'] === $code;
		if ( $query->get( 'post__in' ) ) {
			// Chosen one by one.
			$main || $query->set( 'post__in', chosen_posts( (array) $query->get( 'post__in' ), $code ) );
			return;
		}
		if ( ! $main && $types && $types === array_filter( $types, __NAMESPACE__ . '\\is_piece' ) ) {
			$code = main_language()['code']; // Popups, forms: the originals, and visit_pieces() gives the translation of each that has one.
			$main = true;
			$query->set( 'openplug_pieces', 1 );
		}
		if ( ! $main && ! $query->is_main_query() ) {
			translate_query_terms( $query, $code );
			$parent = $query->get( 'post_parent' );
			if ( is_numeric( $parent ) && $parent && version_in( (int) $parent, $code ) ) {
				$query->set( 'post_parent', version_in( (int) $parent, $code ) );
			}
		}
	}
	$condition = language_condition( $code );
	if ( ! $condition ) {
		return;
	}
	if ( 'IN' === $condition[0] && isset( other_languages()[ $code ] ) && mixes_shared( $query, $types ) ) {
		// Slower, so only when it is needed: see where_shared().
		$query->set( 'openplug_mixed', $code );
		$query->set( 'openplug_listed', $code );
		$query->set( 'suppress_filters', false );
		return;
	}
	$own  = array(
		'taxonomy'         => TAXONOMY,
		'field'            => 'term_taxonomy_id',
		'terms'            => $condition[1],
		'operator'         => $condition[0],
		'include_children' => false,
	);
	$also = $query->get( 'tax_query' );
	$query->set( 'openplug_listed', $code );
	$query->set( 'tax_query', is_array( $also ) && $also ? array( 'relation' => 'AND', $also, $own ) : array( $own ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- It reads the primary key of the table.
}

/**
 * Posts chosen by number, in a language. Those that are not translated go away; types without a language stay.
 *
 * @param array  $ids  Post IDs.
 * @param string $code Code.
 * @return int[]
 */
function chosen_posts( array $ids, $code ) {
	$ids = array_map( 'intval', $ids );
	_prime_post_caches( $ids, false, false );
	prime( $ids );
	$kept = array();
	foreach ( $ids as $id ) {
		$own = in_array( get_post_type( $id ), translatable_types(), true ) ? version_in( $id, $code ) : $id;
		if ( ! $own && ( post_language( $id ) === $code || is_piece( (string) get_post_type( $id ) ) ) ) { // A form is better in another language than not there.
			$own = $id;
		}
		if ( $own ) {
			$kept[] = $own;
		}
	}
	return $kept ? array_values( array_unique( $kept ) ) : array( 0 );
}

/**
 * Terms chosen by number, in a language. Without a translation they stay as they are.
 *
 * @param array  $ids  Term IDs. A negative one is to leave out.
 * @param string $code Code.
 * @return int[]
 */
function chosen_terms( array $ids, $code ) {
	$ids = array_map( 'intval', $ids );
	prime( array_map( 'abs', $ids ), 'term' );
	return array_map(
		static function ( $id ) use ( $code ) {
			$own = version_in( abs( $id ), $code, 'term' );
			return $own ? ( $id < 0 ? -$own : $own ) : $id;
		},
		$ids
	);
}

/**
 * Changes the categories and tags a list was made for with their translations: "the last three news" too is in English.
 *
 * @param \WP_Query $query Query.
 * @param string    $code  Code.
 */
function translate_query_terms( $query, $code ) {
	foreach ( array( 'category__in', 'category__not_in', 'category__and', 'tag__in', 'tag__not_in', 'tag__and' ) as $name ) {
		if ( $query->get( $name ) ) {
			$query->set( $name, chosen_terms( (array) $query->get( $name ), $code ) );
		}
	}
	if ( $query->get( 'cat' ) ) {
		$query->set( 'cat', implode( ',', chosen_terms( preg_split( '~[,\s]+~', (string) $query->get( 'cat' ), -1, PREG_SPLIT_NO_EMPTY ), $code ) ) );
	}
	if ( $query->get( 'tag_id' ) ) {
		$query->set( 'tag_id', chosen_terms( array( $query->get( 'tag_id' ) ), $code )[0] );
	}
	foreach ( array(
		'category_name' => 'category',
		'tag'           => 'post_tag',
	) as $name => $taxonomy ) {
		$slug = $query->get( $name );
		if ( is_string( $slug ) && '' !== $slug ) {
			$query->set( $name, implode( ',', translate_slugs( explode( ',', $slug ), $taxonomy, $code ) ) );
		}
	}
	if ( is_array( $query->get( 'tax_query' ) ) ) {
		$query->set( 'tax_query', translate_tax_query( $query->get( 'tax_query' ), $code ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- It was there.
	}
}

/**
 * Slugs of terms, in a language.
 *
 * @param string[] $slugs    Slugs.
 * @param string   $taxonomy Taxonomy.
 * @param string   $code     Code.
 * @return string[]
 */
function translate_slugs( array $slugs, $taxonomy, $code ) {
	return array_map(
		static function ( $slug ) use ( $taxonomy, $code ) {
			$term = get_term_by( 'slug', basename( trim( (string) $slug ) ), $taxonomy );
			$own  = $term ? get_term( version_in( $term->term_id, $code, 'term' ) ) : null;
			return $own instanceof \WP_Term ? $own->slug : $slug;
		},
		$slugs
	);
}

/**
 * Terms of a tax_query, in a language, at any depth.
 *
 * @param array  $clauses Clauses.
 * @param string $code    Code.
 * @return array
 */
function translate_tax_query( array $clauses, $code ) {
	foreach ( $clauses as $key => $clause ) {
		if ( ! is_array( $clause ) ) {
			continue;
		}
		if ( ! isset( $clause['taxonomy'] ) ) {
			$clauses[ $key ] = translate_tax_query( $clause, $code );
		} elseif ( in_array( $clause['taxonomy'], translatable_taxonomies(), true ) && ! empty( $clause['terms'] ) ) {
			$field = isset( $clause['field'] ) ? $clause['field'] : 'term_id';
			if ( in_array( $field, array( 'term_id', 'id' ), true ) ) {
				$clauses[ $key ]['terms'] = chosen_terms( (array) $clause['terms'], $code );
			} elseif ( 'slug' === $field ) {
				$clauses[ $key ]['terms'] = translate_slugs( (array) $clause['terms'], $clause['taxonomy'], $code );
			}
		}
	}
	return $clauses;
}

/**
 * The page of a category is about the category, not about the language we added to the query.
 *
 * @param string[]  $clauses SQL.
 * @param \WP_Query $query   Query.
 * @return string[]
 */
function clean_query( $clauses, $query ) {
	if ( isset( $query->tax_query->queried_terms[ TAXONOMY ] ) ) {
		unset( $query->tax_query->queried_terms[ TAXONOMY ] );
	}
	return $clauses;
}

/**
 * Categories and tags chosen by number, in the language of the visit.
 *
 * @param array    $args       Arguments of get_terms().
 * @param string[] $taxonomies Taxonomies.
 * @return array
 */
function filter_terms_args( $args, $taxonomies ) {
	if ( ! is_translated_visit() || ! empty( $args[ QUERY_VAR ] ) || ! $taxonomies || ! array_intersect( (array) $taxonomies, translatable_taxonomies() ) ) {
		return $args;
	}
	if ( isset( $args['get'], $args['orderby'] ) && 'all' === $args['get'] && 'none' === $args['orderby'] ) {
		return $args; // A list of posts that turns its categories into numbers: their language is already chosen.
	}
	$code = visit_language();
	foreach ( array( 'include', 'exclude', 'exclude_tree' ) as $name ) {
		if ( ! empty( $args[ $name ] ) ) {
			$args[ $name ] = chosen_terms( wp_parse_id_list( $args[ $name ] ), $code );
		}
	}
	foreach ( array( 'child_of', 'parent' ) as $name ) {
		if ( ! empty( $args[ $name ] ) ) {
			$args[ $name ] = chosen_terms( array( $args[ $name ] ), $code )[0];
		}
	}
	return $args;
}

/**
 * Keeps the terms of one language.
 *
 * @param string[]      $clauses    SQL.
 * @param string[]|null $taxonomies Taxonomies.
 * @param array         $args       Arguments of get_terms().
 * @return string[]
 */
function filter_terms( $clauses, $taxonomies, $args ) {
	$asked = isset( $args[ QUERY_VAR ] ) && is_string( $args[ QUERY_VAR ] ) ? $args[ QUERY_VAR ] : '';
	$code  = '' !== $asked ? $asked : visit_language();
	$own   = $taxonomies ? array_intersect( (array) $taxonomies, translatable_taxonomies() ) : array();
	if ( '' === $code || 'all' === $code || ! $own ) {
		return $clauses;
	}
	if ( '' === $asked ) {
		foreach ( array( 'include', 'slug', 'name', 'term_taxonomy_id', 'object_ids' ) as $name ) {
			if ( ! empty( $args[ $name ] ) ) {
				return $clauses; // Asked one by one.
			}
		}
	}
	$sql = language_sql( 't.term_id', $code, 'kind' );
	if ( '' !== $sql && count( $own ) < count( (array) $taxonomies ) ) {
		// Some have no language, and are there in all of them.
		$sql = " AND ( tt.taxonomy NOT IN ('" . implode( "','", array_map( 'esc_sql', $own ) ) . "') OR" . substr( $sql, 4 ) . ' )';
	}
	$clauses['where'] .= $sql;
	return $clauses;
}

/**
 * Categories and tags shown under a post, in the language of the visit.
 *
 * @param \WP_Term[]|\WP_Error $terms    Terms.
 * @param int                  $id       Post ID.
 * @param string               $taxonomy Taxonomy.
 * @return \WP_Term[]|\WP_Error|false
 */
function filter_post_terms( $terms, $id, $taxonomy ) {
	if ( ! is_translated_visit() || ! is_array( $terms ) || ! $terms || ! in_array( $taxonomy, translatable_taxonomies(), true ) ) {
		return $terms;
	}
	$code = visit_language();
	$kept = array();
	prime( wp_list_pluck( $terms, 'term_id' ), 'term' );
	foreach ( $terms as $term ) {
		$own = version_in( $term->term_id, $code, 'term' );
		$own = $own ? get_term( $own ) : ( language_of_object( $term->term_id, 'term' ) === $code ? $term : null );
		if ( $own instanceof \WP_Term ) {
			$kept[ $own->term_id ] = $own;
		}
	}
	return $kept ? array_values( $kept ) : false;
}

/**
 * Loads in one go the languages of a list of posts and of their categories: each address asks for them.
 *
 * @param \WP_Post[]     $posts Posts.
 * @param \WP_Query|null $query Query they come from.
 * @return \WP_Post[]
 */
function prime_list( $posts, $query = null ) {
	if ( ! is_array( $posts ) || ! $posts || ! reset( $posts ) instanceof \WP_Post || '' === visit_language() ) {
		return $posts;
	}
	$types = translatable_types();
	$ids   = array();
	$terms = array();
	if ( $query instanceof \WP_Query && $query->is_main_query() && $query->is_singular() && $query->get( 'update_post_term_cache', true ) && array_intersect( get_object_taxonomies( reset( $posts )->post_type ), translatable_taxonomies() ) ) {
		// WordPress does it right after this: now, the languages of all its categories are asked together.
		update_object_term_cache( wp_list_pluck( $posts, 'ID' ), reset( $posts )->post_type );
	}
	$main  = $query instanceof \WP_Query && main_language()['code'] === $query->get( 'openplug_listed' );
	foreach ( $posts as $post ) {
		if ( in_array( $post->post_type, $types, true ) ) {
			if ( $main ) {
				wp_cache_add( $post->ID, array(), TAXONOMY . '_relationships' ); // The list has only those without a language.
			}
			$ids[] = $post->ID;
			foreach ( array_intersect( get_object_taxonomies( $post->post_type ), translatable_taxonomies() ) as $taxonomy ) {
				$terms = array_merge( $terms, (array) wp_cache_get( $post->ID, $taxonomy . '_relationships' ) );
			}
		}
	}
	if ( $query instanceof \WP_Query && $query->is_main_query() && $query->is_singular() ) {
		// The switcher asks for the other versions of the page, and each address for those of home and posts page.
		prime( array_merge( $ids, array( raw_page( 'page_on_front' ), raw_page( 'page_for_posts' ) ) ) );
	}
	prime( $ids, 'post', false );
	prime( $terms, 'term', is_translated_visit() );
	return $posts;
}

/**
 * The same for a list of terms.
 *
 * @param array         $terms      Terms, or something else that was asked.
 * @param string[]|null $taxonomies Taxonomies.
 * @return array
 */
function prime_terms( $terms, $taxonomies ) {
	if ( is_array( $terms ) && $terms && reset( $terms ) instanceof \WP_Term && '' !== visit_language() && ! array_diff( (array) $taxonomies, translatable_taxonomies() ) ) {
		prime( wp_list_pluck( $terms, 'term_id' ), 'term', false );
	}
	return $terms;
}

/**
 * Comments of the posts of one language, when no post is asked.
 *
 * @param \WP_Comment_Query $query Query.
 */
function separate_comments( $query ) {
	if ( visit_language() && comments_of_all( $query->query_vars ) ) {
		$query->query_vars['cache_domain'] .= '-openplug-' . visit_language();
	}
}

/**
 * Whether a query for comments is about the whole site.
 *
 * @param array $args Arguments.
 * @return bool
 */
function comments_of_all( array $args ) {
	foreach ( array( 'post_id', 'post__in', 'comment__in', 'parent', 'parent__in', 'user_id', 'author_email', 'post_type' ) as $name ) {
		if ( ! empty( $args[ $name ] ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Settings of REST: a "lang" for each list, and the language of each item.
 */
function register_rest() {
	$lang = array(
		'lang' => array(
			'description'       => __( 'Language of the items: its code, or "all".', 'openplug-translations' ),
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_key',
		),
	);
	foreach ( translatable_types() as $type ) {
		add_filter( "rest_{$type}_query", __NAMESPACE__ . '\\rest_language', 10, 2 );
		add_filter( "rest_prepare_{$type}", __NAMESPACE__ . '\\rest_hidden', 10, 2 );
		add_filter(
			"rest_{$type}_collection_params",
			static function ( $params ) use ( $lang ) {
				return $params + $lang;
			}
		);
		register_rest_field(
			$type,
			'openplug_language',
			array(
				'get_callback' => static function ( $item ) {
					return isset( $item['id'] ) ? post_language( (int) $item['id'] ) : '';
				},
				'schema'       => array(
					'description' => __( 'Code of the language.', 'openplug-translations' ),
					'type'        => 'string',
					'readonly'    => true,
				),
			)
		);
	}
	foreach ( translatable_taxonomies() as $taxonomy ) {
		add_filter( "rest_{$taxonomy}_query", __NAMESPACE__ . '\\rest_language', 10, 2 );
		add_filter(
			"rest_{$taxonomy}_collection_params",
			static function ( $params ) use ( $lang ) {
				return $params + $lang;
			}
		);
	}
	add_filter( 'rest_post_search_query', __NAMESPACE__ . '\\rest_language', 10, 2 );
	add_filter( 'rest_term_search_query', __NAMESPACE__ . '\\rest_language', 10, 2 );
}

/**
 * Language of a list asked by REST. Who writes on the site gets them all, unless they choose; visitors get the main
 * one, or the one of the page they are on.
 *
 * @param array            $args    Arguments of the query.
 * @param \WP_REST_Request $request Request.
 * @return array
 */
function rest_language( $args, $request ) {
	$code = (string) $request['lang'];
	if ( '' === $code ) {
		$code = visit_language();
		$code = '' === $code ? ( current_user_can( 'edit_posts' ) ? 'all' : main_language()['code'] ) : $code;
		if ( ( ! empty( $args['post__in'] ) || ! empty( $args['include'] ) || ! empty( $args['slug'] ) || ! empty( $args['post_name__in'] ) ) && '' === visit_language() ) {
			$code = 'all'; // Asked one by one.
		}
	}
	if ( 'all' === $code ) {
		$code = current_user_can( 'edit_posts' ) ? 'all' : 'visible';
	} elseif ( ! in_array( $code, visible_languages(), true ) ) {
		$code = 'none';
	}
	$args[ QUERY_VAR ] = $code;
	return $args;
}

/**
 * A page of a language that visitors can't see does not answer to them by REST either.
 *
 * @param \WP_REST_Response $response Response.
 * @param \WP_Post          $post     Post.
 * @return \WP_REST_Response
 */
function rest_hidden( $response, $post ) {
	if ( is_public( post_language( $post->ID ) ) || current_user_can( 'edit_post', $post->ID ) ) {
		return $response;
	}
	// Not a WP_Error: WordPress adds links to what it gets here. These are its own words for a page that is not there.
	return new \WP_REST_Response(
		array(
			'code'    => 'rest_post_invalid_id',
			'message' => __( 'Invalid post ID.' ), // phpcs:ignore WordPress.WP.I18n
			'data'    => array( 'status' => 404 ),
		),
		404
	);
}

/**
 * The sitemap has the pages of every language visitors can see. A language with a domain has them in its own.
 *
 * @param array $args Arguments of the query.
 * @return array
 */
function sitemap_languages( $args ) {
	$args[ QUERY_VAR ] = on_domain() ? visit_language() : 'sitemap';
	return $args;
}

if ( is_active() ) {
	add_action( 'pre_get_posts', __NAMESPACE__ . '\\filter_posts', 99 );
	add_filter( 'posts_where', __NAMESPACE__ . '\\where_shared', 20, 2 );
	add_filter( 'posts_clauses', __NAMESPACE__ . '\\clean_query', 1, 2 );
	add_filter( 'get_terms_args', __NAMESPACE__ . '\\filter_terms_args', 10, 2 );
	add_filter( 'terms_clauses', __NAMESPACE__ . '\\filter_terms', 10, 3 );
	add_filter( 'get_the_terms', __NAMESPACE__ . '\\filter_post_terms', 10, 3 );
	add_filter( 'the_posts', __NAMESPACE__ . '\\prime_list', 10, 2 );
	add_filter( 'get_pages', __NAMESPACE__ . '\\prime_list' );
	add_filter( 'get_terms', __NAMESPACE__ . '\\prime_terms', 10, 2 );
	foreach ( array( 'previous', 'next' ) as $openplug_translations_hook ) {
		add_filter(
			"get_{$openplug_translations_hook}_post_where",
			static function ( $where, $same, $excluded, $taxonomy, $post ) {
				return in_array( $post->post_type, translatable_types(), true ) ? $where . language_sql( 'p.ID', post_language( $post->ID ) ) : $where;
			},
			10,
			5
		);
	}
	unset( $openplug_translations_hook );
	add_filter(
		'getarchives_where',
		static function ( $where, $args ) {
			global $wpdb;
			$type = isset( $args['post_type'] ) ? $args['post_type'] : 'post';
			return visit_language() && in_array( $type, translatable_types(), true ) ? $where . language_sql( $wpdb->posts . '.ID', visit_language() ) : $where;
		},
		10,
		2
	);
	add_filter(
		'option_sticky_posts',
		static function ( $ids ) {
			// A post kept at the top is there in each language with its own translation, or each language has its own.
			return is_array( $ids ) && $ids && did_action( 'init' ) && '' !== visit_language() ? array_values( array_filter( keeps_equal( 'sticky' ) ? chosen_posts( $ids, visit_language() ) : sticky_in( $ids, visit_language() ) ) ) : $ids;
		}
	);
	add_action( 'pre_get_comments', __NAMESPACE__ . '\\separate_comments' );
	add_filter(
		'comments_clauses',
		static function ( $clauses, $query ) {
			global $wpdb;
			if ( visit_language() && comments_of_all( $query->query_vars ) ) {
				$clauses['where'] .= language_sql( $wpdb->comments . '.comment_post_ID', visit_language() );
			}
			return $clauses;
		},
		10,
		2
	);
	add_action( 'rest_api_init', __NAMESPACE__ . '\\register_rest' );
	add_filter( 'wp_sitemaps_posts_query_args', __NAMESPACE__ . '\\sitemap_languages' );
	add_filter( 'wp_sitemaps_taxonomies_query_args', __NAMESPACE__ . '\\sitemap_languages' );
}

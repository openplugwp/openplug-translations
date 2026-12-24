<?php
/**
 * The shop on a visit: which product is meant, its words in the language of who looks, lists, cart, pages, orders and
 * emails. Loaded only when the shop is on. See shop.php for how it works.
 *
 * In these comments the original is the product of the main language, the one that is sold. A translation is its page in
 * another language: words only.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * On an order: language of who bought.
 */
const ORDER_LANGUAGE = '_openplug_translations_language';

/**
 * On a translation: start of the names of the texts that the shop keeps inside the original, such as the names of
 * attributes made by hand. What follows is the fingerprint of the original text.
 */
const SHOP_TEXT = '_openplug_shop_text_';

/**
 * Who has the texts of the shop, in Texts of the site. See register_text().
 */
const SHOP_DOMAIN = 'shop';

/**
 * What the shop keeps in the custom fields of a product. A translation has none of these: they are read from the original.
 */
const SHOP_FIELDS = array( '_price', '_regular_price', '_sale_price', '_sale_price_dates_from', '_sale_price_dates_to', '_sku', '_global_unique_id', '_stock', '_stock_status', '_manage_stock', '_backorders', '_low_stock_amount', '_sold_individually', '_tax_status', '_tax_class', '_weight', '_length', '_width', '_height', '_virtual', '_downloadable', '_downloadable_files', '_download_limit', '_download_expiry', '_product_attributes', '_default_attributes', '_product_image_gallery', '_product_url', '_product_version', '_upsell_ids', '_crosssell_ids', '_children', 'total_sales', '_wc_average_rating', '_wc_rating_count', '_wc_review_count', '_cogs_total_value' );

/*
 * Which product.
 */

/**
 * The product that is sold behind a page of a product.
 *
 * @param int $id Post ID of a product, original or translation.
 * @return int Post ID of the original. The same number for an original, for a variation and for what is not a product.
 */
function sold_product( $id ) {
	$id = (int) $id;
	if ( $id < 1 || 'product' !== get_post_type( $id ) || language_of_object( $id ) === main_language()['code'] ) {
		return $id;
	}
	return (int) group_of( $id )['original'];
}

/**
 * Whether a post is the translation of a product.
 *
 * @param int $id Post ID.
 * @return bool
 */
function is_translated_product( $id ) {
	return sold_product( $id ) !== (int) $id;
}

/**
 * Whether the shop is about to write in the database: then every word is the original one. The shop looks at the names of
 * variations each time it reads them, and saves them again when they are not what it expects.
 *
 * @param bool|null $set True when it begins, false when it ends, null to ask. One can be inside another.
 * @return bool
 */
function shop_writes( $set = null ) {
	static $deep = 0;
	$deep = null === $set ? $deep : max( 0, $deep + ( $set ? 1 : -1 ) );
	return $deep > 0;
}
add_filter(
	'woocommerce_product_variation_title_attributes_separator', // The first thing it does when it makes the name of a variation.
	static function ( $sign, $product = null ) {
		if ( $product instanceof \WC_Product_Variation && ! $product->get_object_read() ) {
			shop_writes( true );
		}
		return $sign;
	},
	PHP_INT_MAX,
	2
);
add_filter(
	'woocommerce_product_variation_title', // And the last one.
	static function ( $title, $product = null ) {
		if ( $product instanceof \WC_Product_Variation && ! $product->get_object_read() ) {
			shop_writes( false );
		}
		return $title;
	},
	-PHP_INT_MAX,
	2
);
add_action(
	'woocommerce_before_product_object_save',
	static function () {
		shop_writes( true );
	},
	PHP_INT_MAX
);
add_action(
	'woocommerce_after_product_object_save',
	static function () {
		shop_writes( false );
	},
	-PHP_INT_MAX
);

/**
 * The translation of a product that who is looking reads: online, in the language of the visit or of the email.
 *
 * @param int $id Post ID of the original.
 * @return \WP_Post|null
 */
function read_product( $id ) {
	$id = (int) $id;
	if ( $id < 1 || ! is_translated_visit() || shop_writes() || previewed() === $id || 'product' !== get_post_type( $id ) ) {
		return null;
	}
	$own  = version_in( $id, visit_language() );
	$post = $own && $own !== $id ? get_post( $own ) : null;
	return $post && 'publish' === $post->post_status ? $post : null;
}

/**
 * Makes the shop build the original when it is given a translation, on visits. In the dashboard a translation stays
 * what it is, a page without a price, so that nothing changes or deletes the original by mistake.
 */
function replace_factory() {
	if ( ! isset( WC()->product_factory ) || 'WC_Product_Factory' !== get_class( WC()->product_factory ) ) {
		return; // Somebody else has their own. A translation can't be bought anyway: see refuse_purchase().
	}
	WC()->product_factory = new class() extends \WC_Product_Factory {
		/**
		 * Product.
		 *
		 * @param mixed $product    Number, post, product, or false for the one being shown.
		 * @param array $deprecated Not used any more by the shop.
		 * @return \WC_Product|false
		 */
		public function get_product( $product = false, $deprecated = array() ) {
			$store = is_callable( array( WC(), 'is_store_api_request' ) ) && WC()->is_store_api_request(); // It answers to visitors, also when they do not say their language.
			if ( '' === visit_language() && ! $store ) {
				return parent::get_product( $product, $deprecated );
			}
			$id = is_numeric( $product ) ? (int) $product : ( $product instanceof \WC_Product ? $product->get_id() : ( is_object( $product ) && ! empty( $product->ID ) ? (int) $product->ID : 0 ) );
			if ( false === $product && isset( $GLOBALS['post']->ID ) ) {
				$id = (int) $GLOBALS['post']->ID;
			}
			$sold = sold_product( $id );
			return parent::get_product( $sold !== $id ? $sold : $product, $deprecated );
		}
	};
}
add_action( 'woocommerce_init', __NAMESPACE__ . '\\replace_factory', 1 );

/**
 * A translation can't be bought, nor can the variations that another plugin left under it. The last lock: whatever goes
 * wrong before this, the stock and the price are those of the original or there is no sale.
 *
 * @param bool        $may     Whether it can be bought.
 * @param \WC_Product $product Product.
 * @return bool
 */
function refuse_purchase( $may, $product ) {
	return $may && ! is_translated_product( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id() );
}
add_filter( 'woocommerce_is_purchasable', __NAMESPACE__ . '\\refuse_purchase', PHP_INT_MAX, 2 );
add_filter( 'woocommerce_variation_is_purchasable', __NAMESPACE__ . '\\refuse_purchase', PHP_INT_MAX, 2 );

/**
 * Price, stock and the rest are never written on a translation, whoever tries.
 *
 * @param null|bool $done Whether somebody has already answered.
 * @param int       $id   Post ID.
 * @param string    $key  Name.
 * @return null|bool
 */
function refuse_shop_field( $done, $id, $key ) {
	static $names = null;
	$names = null === $names ? array_flip( SHOP_FIELDS ) : $names;
	return null === $done && isset( $names[ $key ] ) && is_translated_product( $id ) ? false : $done;
}
add_filter( 'add_post_metadata', __NAMESPACE__ . '\\refuse_shop_field', 10, 3 );
add_filter( 'update_post_metadata', __NAMESPACE__ . '\\refuse_shop_field', 10, 3 );

/**
 * A theme that asks for the price or the SKU of the page being shown gets those of the original.
 *
 * @param mixed  $value Null, unless somebody has already answered.
 * @param int    $id    Post ID.
 * @param string $key   Name.
 * @return mixed
 */
function read_shop_field( $value, $id, $key ) {
	static $names = null;
	$names = null === $names ? array_flip( SHOP_FIELDS ) : $names;
	if ( null !== $value || ! isset( $names[ $key ] ) || ! is_translated_visit() || ! is_translated_product( $id ) ) {
		return $value;
	}
	$all = get_post_meta( sold_product( $id ), $key, false );
	return is_array( $all ) && $all ? $all : $value;
}
add_filter( 'get_post_metadata', __NAMESPACE__ . '\\read_shop_field', 10, 3 );

/**
 * The application interface of the shop does not write on a translation: it says where to go.
 *
 * @param \WC_Product|\WP_Error $product Product about to be saved.
 * @return \WC_Product|\WP_Error
 */
function refuse_rest_product( $product ) {
	if ( ! $product instanceof \WC_Product || ! $product->get_id() || ! is_translated_product( $product->get_id() ) ) {
		return $product;
	}
	return new \WP_Error(
		'openplug_translated_product',
		/* translators: %d: number of a product. */
		sprintf( __( 'This is the translation of a product: it holds words only. Price, stock and the rest belong to product %d. Nothing has changed.', 'openplug-translations' ), sold_product( $product->get_id() ) ),
		array( 'status' => 409 )
	);
}
add_filter( 'woocommerce_rest_pre_insert_product_object', __NAMESPACE__ . '\\refuse_rest_product' );

/*
 * What has a language.
 */

add_filter(
	'openplug_translations_types',
	static function ( $types ) {
		return post_type_exists( 'product' ) ? array_values( array_unique( array_merge( $types, array( 'product' ) ) ) ) : $types;
	}
);
add_filter(
	'openplug_translations_taxonomies',
	static function ( $taxonomies ) {
		// The values of attributes are the same term in every language, or variations and filters would not find each other: only their names change.
		return array_values(
			array_filter(
				$taxonomies,
				static function ( $name ) {
					return 0 !== strpos( (string) $name, 'pa_' );
				}
			)
		);
	}
);
add_filter(
	'openplug_translations_skip_fields',
	static function ( $skip, $from ) {
		return 'product' === get_post_type( $from ) ? array_merge( $skip, SHOP_FIELDS, array( '_purchase_note', '_button_text' ) ) : $skip;
	},
	10,
	2
);

/**
 * Keeps on a translation only what lists need to know of its original: whether it is hidden from them. Its type,
 * attributes and shipping class would count twice.
 *
 * @param int    $id       Post ID.
 * @param array  $terms    Terms.
 * @param int[]  $rows     term_taxonomy_id.
 * @param string $taxonomy Taxonomy.
 */
function settle_shop_terms( $id, $terms, $rows, $taxonomy ) {
	$own = 'product_visibility' === $taxonomy;
	if ( ! $own && ! in_array( $taxonomy, array( 'product_type', 'product_shipping_class' ), true ) && 0 !== strpos( $taxonomy, 'pa_' ) ) {
		return;
	}
	if ( 'product' !== get_post_type( $id ) ) {
		return;
	}
	if ( is_translated_product( $id ) ) {
		if ( ! $own && $rows ) {
			wp_delete_object_term_relationships( $id, $taxonomy );
		}
		return;
	}
	if ( $own ) {
		$now = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
		foreach ( is_wp_error( $now ) ? array() : group_of( $id )['links'] as $link ) {
			wp_set_object_terms( $link['object_id'], array_map( 'intval', $now ), $taxonomy );
		}
	}
}
add_action( 'set_object_terms', __NAMESPACE__ . '\\settle_shop_terms', 10, 4 );
add_action(
	'openplug_translations_saved', // A new translation gets its terms before it is tied to its original.
	static function ( $id ) {
		if ( 'product' !== get_post_type( $id ) || ! is_translated_product( $id ) ) {
			return;
		}
		foreach ( get_object_taxonomies( 'product' ) as $taxonomy ) {
			if ( in_array( $taxonomy, array( 'product_type', 'product_shipping_class' ), true ) || 0 === strpos( $taxonomy, 'pa_' ) ) {
				wp_delete_object_term_relationships( $id, $taxonomy );
			}
		}
	}
);

/*
 * Words that are inside the original.
 */

/**
 * The texts that the shop keeps inside a product, and that a visitor reads.
 *
 * @param int $id Post ID of the original.
 * @return array[] Name of the field on the translation => text, label.
 */
function texts_inside_product( $id ) {
	$product = did_action( 'woocommerce_init' ) ? wc_get_product( $id ) : null;
	$texts   = array();
	if ( ! $product instanceof \WC_Product || $product->get_id() !== (int) $id ) {
		return $texts;
	}
	$add = static function ( $text, $label, $key = '' ) use ( &$texts ) {
		$text = (string) $text;
		// Sizes such as XL and 42 are the same everywhere.
		if ( preg_match( '~\pL~u', $text ) && ! preg_match( '~^[\p{Lu}\d.,/ -]{1,4}$~u', $text ) ) {
			$texts[ '' === $key ? SHOP_TEXT . md5( $text ) : $key ] = array( $text, $label );
		}
	};
	$files = static function ( $list, $label ) use ( $add ) {
		foreach ( is_array( $list ) ? $list : array() as $file ) {
			$add( is_object( $file ) ? $file->get_name( 'edit' ) : ( isset( $file['name'] ) ? $file['name'] : '' ), $label );
		}
	};
	$add( $product->get_purchase_note( 'edit' ), __( 'Note after the purchase', 'openplug-translations' ), '_purchase_note' );
	if ( is_callable( array( $product, 'get_button_text' ) ) ) {
		$add( $product->get_button_text( 'edit' ), __( 'Text of the button', 'openplug-translations' ), '_button_text' );
	}
	foreach ( $product->get_attributes( 'edit' ) as $attribute ) {
		if ( ! $attribute instanceof \WC_Product_Attribute || $attribute->is_taxonomy() ) {
			continue;
		}
		$add( $attribute->get_name(), __( 'Name of an attribute', 'openplug-translations' ) );
		foreach ( $attribute->get_options() as $option ) {
			/* translators: %s: name of an attribute, such as Color. */
			$add( $option, sprintf( __( 'Choice of “%s”', 'openplug-translations' ), $attribute->get_name() ) );
		}
	}
	$files( $product->get_downloads( 'edit' ), __( 'Name of a file to download', 'openplug-translations' ) );
	if ( $product->is_type( 'variable' ) ) {
		$children = array_map( 'intval', $product->get_children() );
		_prime_post_caches( $children, false, true );
		foreach ( $children as $child ) {
			$add( get_post_meta( $child, '_variation_description', true ), __( 'Description of a variation', 'openplug-translations' ) );
			$files( get_post_meta( $child, '_downloadable_files', true ), __( 'Name of a file to download', 'openplug-translations' ) );
		}
	}
	return $texts;
}

/**
 * Adds those texts to the ones of the page, in the editor.
 *
 * @param array[] $texts See field_texts().
 * @param int     $id    Post ID, of the original or of a translation.
 * @return array[]
 */
function add_texts_of_product( $texts, $id ) {
	if ( 'product' !== get_post_type( $id ) ) {
		return $texts;
	}
	$sold = sold_product( $id );
	unset( $texts['_purchase_note'], $texts['_button_text'] );
	foreach ( texts_inside_product( $sold ) as $key => $one ) {
		$text = $one[0];
		if ( $sold !== (int) $id ) {
			$text = get_post_meta( $id, $key, true );
			if ( ! is_string( $text ) || '' === $text ) {
				continue; // Never translated.
			}
		}
		$texts[ $key ] = array(
			'value' => $text,
			'text'  => $text,
			'kind'  => preg_match( '~\R\s*\R|<[a-zA-Z/!]~', $one[0] ) ? 'page' : 'plain',
			'names' => array( '*.content' ),
			'label' => $one[1],
			'quiet' => false,
		);
	}
	return $texts;
}
add_filter( 'openplug_translations_texts_of', __NAMESPACE__ . '\\add_texts_of_product', 10, 2 );

/**
 * A text that is inside a product, in the language of who reads.
 *
 * @param int    $id   Post ID of the original.
 * @param string $text Text.
 * @param string $key  Name of the field, when it has one of its own.
 * @return string The text itself when it has no translation.
 */
function text_inside( $id, $text, $key = '' ) {
	$own = is_string( $text ) && '' !== $text ? read_product( $id ) : null;
	$all = $own ? get_post_meta( $own->ID ) : array();
	$key = '' === $key ? SHOP_TEXT . md5( (string) $text ) : $key;
	return isset( $all[ $key ][0] ) && '' !== $all[ $key ][0] ? $all[ $key ][0] : $text;
}

/**
 * Attributes and variations are saved after the page of the product, and also without it: looks again at what the
 * translations are missing.
 *
 * @param int $id Post ID of a product or of a variation.
 */
function look_at_product( $id ) {
	static $ids = array();
	if ( '' !== visit_language() ) {
		return; // The stock goes down when somebody buys: no text has changed.
	}
	$id = 'product_variation' === get_post_type( $id ) ? (int) wp_get_post_parent_id( $id ) : (int) $id;
	if ( ! $id || isset( $ids[ $id ] ) || is_translated_product( $id ) || ! group_of( $id )['links'] ) {
		return;
	}
	$ids[ $id ] = true;
	add_action(
		'shutdown',
		static function () use ( $id ) {
			$post = get_post( $id );
			if ( $post ) {
				load_work();
				on_saved( $id, $post );
			}
		},
		1
	);
}
foreach ( array( 'woocommerce_update_product', 'woocommerce_new_product_variation', 'woocommerce_update_product_variation' ) as $openplug_translations_hook ) {
	add_action( $openplug_translations_hook, __NAMESPACE__ . '\\look_at_product' );
}
unset( $openplug_translations_hook );

/*
 * Words on the way out. The product itself never changes: what is saved is always the original.
 */

/**
 * Name of a product.
 *
 * @param string      $name    Name.
 * @param \WC_Product $product Product.
 * @return string
 */
function read_name( $name, $product ) {
	$own = is_translated_visit() ? read_product( $product->get_id() ) : null;
	return $own ? $own->post_title : $name;
}
add_filter( 'woocommerce_product_get_name', __NAMESPACE__ . '\\read_name', 10, 2 );

/**
 * Name of a variation: the one of the product, then its choices.
 *
 * @param string                $name    Name.
 * @param \WC_Product_Variation $product Variation.
 * @return string
 */
function read_variation_name( $name, $product ) {
	$parent = (int) $product->get_parent_id();
	$own    = is_translated_visit() ? read_product( $parent ) : null;
	if ( ! $own ) {
		return $name;
	}
	$first = (string) get_post_field( 'post_title', $parent, 'raw' );
	if ( '' === $first || 0 !== strpos( (string) $name, $first ) ) {
		return $name; // Somebody wrote it by hand.
	}
	if ( $first === (string) $name ) {
		return $own->post_title;
	}
	$parts = array();
	foreach ( $product->get_attributes( 'edit' ) as $attribute => $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			continue;
		}
		$term    = taxonomy_exists( $attribute ) ? get_term_by( 'slug', $value, $attribute ) : null;
		$parts[] = $term instanceof \WP_Term ? $term->name : text_inside( $parent, rawurldecode( $value ) );
	}
	return $own->post_title . ( $parts ? ' - ' . implode( ', ', $parts ) : '' );
}
add_filter( 'woocommerce_product_variation_get_name', __NAMESPACE__ . '\\read_variation_name', 10, 2 );

add_filter(
	'woocommerce_product_title', // For a variation, the shop gives here the name of its product, without asking anybody.
	static function ( $title, $product ) {
		$own = is_translated_visit() && $product->is_type( 'variation' ) ? read_product( $product->get_parent_id() ) : null;
		return $own ? $own->post_title : $title;
	},
	10,
	2
);
add_filter(
	'woocommerce_product_get_description',
	static function ( $text, $product ) {
		$own = is_translated_visit() ? read_product( $product->get_id() ) : null;
		return $own ? $own->post_content : $text;
	},
	10,
	2
);
add_filter(
	'woocommerce_product_get_short_description',
	static function ( $text, $product ) {
		$own = is_translated_visit() ? read_product( $product->get_id() ) : null;
		return $own && '' !== $own->post_excerpt ? $own->post_excerpt : $text;
	},
	10,
	2
);
add_filter(
	'woocommerce_product_variation_get_description',
	static function ( $text, $product ) {
		return is_translated_visit() ? text_inside( $product->get_parent_id(), $text ) : $text;
	},
	10,
	2
);
foreach ( array( 'purchase_note', 'button_text' ) as $openplug_translations_hook ) {
	add_filter(
		'woocommerce_product_get_' . $openplug_translations_hook,
		static function ( $text, $product ) use ( $openplug_translations_hook ) {
			return is_translated_visit() ? text_inside( $product->get_id(), $text, '_' . $openplug_translations_hook ) : $text;
		},
		10,
		2
	);
}
add_filter(
	'woocommerce_product_variation_get_purchase_note', // It is the one of its product.
	static function ( $text, $product ) {
		return is_translated_visit() ? text_inside( $product->get_parent_id(), $text, '_purchase_note' ) : $text;
	},
	10,
	2
);
foreach ( array( 'product', 'product_variation' ) as $openplug_translations_hook ) {
	add_filter(
		'woocommerce_' . $openplug_translations_hook . '_get_downloads',
		static function ( $files, $product ) {
			if ( ! is_translated_visit() || ! is_array( $files ) ) {
				return $files;
			}
			$id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
			foreach ( $files as $key => $file ) {
				if ( $file instanceof \WC_Product_Download ) {
					$files[ $key ] = clone $file;
					$files[ $key ]->set_name( text_inside( $id, $file->get_name( 'edit' ) ) );
				}
			}
			return $files;
		},
		10,
		2
	);
}
unset( $openplug_translations_hook );

add_filter(
	'the_title', // Some lists of the shop show the original by its number.
	static function ( $title, $id = 0 ) {
		$own = is_translated_visit() && $id ? read_product( (int) $id ) : null;
		return $own ? $own->post_title : $title;
	},
	5,
	2
);

/**
 * Name of an attribute.
 *
 * @param string            $label   Name.
 * @param string            $name    Its name in the code.
 * @param \WC_Product|mixed $product Product, if the shop knows it.
 * @return string
 */
function read_attribute_label( $label, $name, $product = '' ) {
	if ( shop_writes() ) {
		return $label;
	}
	if ( taxonomy_is_product_attribute( $name ) ) {
		return translate_text( $label, SHOP_DOMAIN, 'attribute ' . $name );
	}
	return is_translated_visit() && $product instanceof \WC_Product ? text_inside( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id(), $label ) : $label;
}
add_filter( 'woocommerce_attribute_label', __NAMESPACE__ . '\\read_attribute_label', 10, 3 );

add_filter(
	'woocommerce_variation_option_name',
	static function ( $value, $term = null, $attribute = '', $product = null ) {
		if ( ! is_translated_visit() || $term || ! $product instanceof \WC_Product ) {
			return $value;
		}
		return text_inside( $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id(), $value );
	},
	10,
	4
);

/**
 * The table of the attributes of a product: the shop does not say whose they are while it writes those made by hand.
 *
 * @param array[]     $rows    Name => label, value.
 * @param \WC_Product $product Product.
 * @return array[]
 */
function read_attribute_table( $rows, $product ) {
	if ( ! is_translated_visit() || ! read_product( $product->get_id() ) ) {
		return $rows;
	}
	foreach ( $product->get_attributes() as $attribute ) {
		$key = $attribute instanceof \WC_Product_Attribute ? 'attribute_' . sanitize_title_with_dashes( $attribute->get_name() ) : '';
		if ( '' === $key || ! isset( $rows[ $key ] ) || $attribute->is_taxonomy() ) {
			continue;
		}
		$values = array();
		foreach ( $attribute->get_options() as $option ) {
			$values[] = make_clickable( esc_html( text_inside( $product->get_id(), $option ) ) );
		}
		$rows[ $key ] = array(
			'label' => text_inside( $product->get_id(), $attribute->get_name() ),
			'value' => apply_filters( 'woocommerce_attribute', wpautop( wptexturize( implode( ', ', $values ) ) ), $attribute, $values ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Of the shop, asked as it asks it.
		);
	}
	return $rows;
}
add_filter( 'woocommerce_display_product_attributes', __NAMESPACE__ . '\\read_attribute_table', 5, 2 );

add_filter(
	'woocommerce_order_item_display_meta_value', // In an order the choice is kept as it is in the original.
	static function ( $value, $meta, $item ) {
		if ( ! is_translated_visit() || ! $item instanceof \WC_Order_Item_Product || taxonomy_exists( str_replace( 'attribute_', '', (string) $meta->key ) ) ) {
			return $value;
		}
		return text_inside( $item->get_product_id(), $value );
	},
	10,
	3
);

/**
 * Values of attributes and shipping classes: one term for every language, with its name translated on the way out.
 *
 * @param \WP_Term|mixed $term Term.
 * @return \WP_Term|mixed
 */
function read_shop_term( $term ) {
	if ( '' === words_language() || shop_writes() || ! $term instanceof \WP_Term ) {
		return $term;
	}
	$name = translate_text( $term->name, SHOP_DOMAIN, $term->taxonomy . ' ' . $term->term_id );
	if ( $name !== $term->name ) {
		$term       = clone $term; // The one in the cache stays as it is.
		$term->name = $name;
	}
	return $term;
}
add_action(
	'woocommerce_after_register_taxonomy',
	static function () {
		foreach ( array_merge( wc_get_attribute_taxonomy_names(), array( 'product_shipping_class' ) ) as $taxonomy ) {
			add_filter( 'get_' . $taxonomy, __NAMESPACE__ . '\\read_shop_term' );
		}
	}
);

/*
 * Categories.
 */

/**
 * The categories of an original, on a translated visit: their translation, and the original of those that have none. The
 * general rule leaves these out, and a coupon that does not count for a category would not see it.
 *
 * @param \WP_Term[]|false|\WP_Error $terms    Terms.
 * @param int                        $id       Post ID.
 * @param string                     $taxonomy Taxonomy.
 * @return \WP_Term[]|false|\WP_Error
 */
function all_product_terms( $terms, $id, $taxonomy ) {
	if ( ! is_translated_visit() || is_wp_error( $terms ) || ! in_array( $taxonomy, translatable_taxonomies(), true ) || 'product' !== get_post_type( $id ) || is_translated_product( $id ) ) {
		return $terms;
	}
	$raw  = get_object_term_cache( $id, $taxonomy );
	$kept = array();
	foreach ( is_array( $raw ) ? $raw : array() as $term ) {
		$own = get_term( version_in( $term->term_id, visit_language(), 'term' ) );
		$own = $own instanceof \WP_Term ? $own : $term;

		$kept[ $own->term_id ] = $own;
	}
	return $kept ? array_values( $kept ) : $terms;
}
add_filter( 'get_the_terms', __NAMESPACE__ . '\\all_product_terms', 11, 3 );

/**
 * Categories a coupon counts for: with all those under them, in every language.
 *
 * @param int[] $ids Term IDs.
 * @return int[]
 */
function coupon_categories( $ids ) {
	if ( ! is_translated_visit() || ! is_array( $ids ) || ! $ids ) {
		return $ids;
	}
	static $kept = array();
	$key = implode( ',', $ids );
	if ( ! isset( $kept[ $key ] ) ) {
		$all = array();
		foreach ( $ids as $id ) {
			$first = (int) group_of( (int) $id, 'term' )['original'];
			$below = get_term_children( $first, 'product_cat' );
			foreach ( array_merge( array( (int) $id, $first ), is_wp_error( $below ) ? array() : array_map( 'intval', $below ) ) as $one ) {
				$all = array_merge( $all, array( $one ), array_values( versions_of( $one, 'term' ) ) );
			}
		}
		$kept[ $key ] = array_values( array_unique( array_map( 'intval', $all ) ) );
	}
	return $kept[ $key ];
}
add_filter( 'woocommerce_coupon_get_product_categories', __NAMESPACE__ . '\\coupon_categories' );
add_filter( 'woocommerce_coupon_get_excluded_product_categories', __NAMESPACE__ . '\\coupon_categories' );

/**
 * Terms of the main language, for what the shop keeps for every visit: related products.
 *
 * @param int[] $ids Term IDs.
 * @return int[]
 */
function original_terms( $ids ) {
	return is_translated_visit() && is_array( $ids ) ? array_map(
		static function ( $id ) {
			return (int) group_of( (int) $id, 'term' )['original'];
		},
		$ids
	) : $ids;
}
add_filter( 'woocommerce_get_related_product_cat_terms', __NAMESPACE__ . '\\original_terms' );
add_filter( 'woocommerce_get_related_product_tag_terms', __NAMESPACE__ . '\\original_terms' );

add_filter(
	'get_term_metadata', // How many products a category has: those that are sold, not those that are translated.
	static function ( $value, $id, $key ) {
		if ( null !== $value || 0 !== strpos( (string) $key, 'product_count_' ) || ( '' !== visit_language() && ! is_translated_visit() ) ) {
			return $value;
		}
		$first = (int) group_of( (int) $id, 'term' )['original'];
		return $first === (int) $id ? $value : array( get_term_meta( $first, $key, true ) );
	},
	10,
	3
);
add_action(
	'woocommerce_after_set_term_order',
	static function ( $term, $index ) {
		$id = is_object( $term ) ? (int) $term->term_id : (int) $term;
		foreach ( group_of( $id, 'term' )['links'] as $link ) {
			update_term_meta( $link['object_id'], 'order', (int) $index );
		}
	},
	10,
	2
);
add_filter(
	'wc_product_post_type_link_product_cat', // The category in the address of a product is the one of its own language.
	static function ( $term, $terms, $post ) {
		$code = post_language( $post->ID );
		$own  = $term instanceof \WP_Term && language_of_object( $term->term_id, 'term' ) !== $code ? get_term( version_in( $term->term_id, $code, 'term' ) ) : null;
		return $own instanceof \WP_Term ? $own : $term;
	},
	20,
	3
);

/*
 * Lists of products.
 */

/**
 * Whether a query is about products only.
 *
 * @param \WP_Query $query Query.
 * @return bool
 */
function is_about_products( $query ) {
	$types = array_filter( (array) $query->get( 'post_type' ) );
	if ( $types ) {
		return in_array( 'product', $types, true ) && ! array_diff( $types, array( 'product', 'product_variation' ) );
	}
	return $query->is_tax() && $query->is_tax( get_object_taxonomies( 'product' ) );
}

/**
 * Asks the lists of products in the main language, where prices, stock and choices are. swap_products() puts the
 * translations in their place.
 *
 * @param \WP_Query $query Query.
 */
function list_products( $query ) {
	if ( '' !== (string) $query->get( QUERY_VAR ) || ! is_about_products( $query ) ) {
		return;
	}
	$main = main_language()['code'];
	$code = visit_language();
	$one  = $query->is_singular || $query->is_404;
	if ( '' === $code ) {
		// Nobody is visiting: feeds, exports, other plugins. Each product is there once. The lists of the dashboard choose for themselves.
		if ( ! $one && ! $query->get( 'post__in' ) && ! $query->get( 'name' ) && ! $query->get( 'post_name__in' ) && ! ( is_admin() && $query->is_main_query() ) ) {
			$query->set( QUERY_VAR, $main );
		}
		return;
	}
	if ( ! is_translated_visit() || previewed() ) {
		return;
	}
	if ( $one ) {
		$query->is_main_query() || $query->set( 'openplug_shop', $code ); // One product inside a page.
		return;
	}
	if ( $query->is_main_query() && $query->is_tax() ) {
		$query->get_queried_object(); // The page is about the category of this language: the query remembers it from here on.
	}
	$query->set( QUERY_VAR, $main );
	$query->set( 'openplug_shop', $code );
	$query->set( 'suppress_filters', false );
	if ( $query->get( 'post__in' ) ) {
		$query->set( 'post__in', array_values( array_unique( array_map( __NAMESPACE__ . '\\sold_product', (array) $query->get( 'post__in' ) ) ) ) );
	}
	if ( $query->get( 'post__not_in' ) ) {
		$query->set( 'post__not_in', array_values( array_unique( array_map( __NAMESPACE__ . '\\sold_product', (array) $query->get( 'post__not_in' ) ) ) ) );
	}
	foreach ( array_intersect( get_object_taxonomies( 'product' ), translatable_taxonomies() ) as $taxonomy ) {
		$var  = get_taxonomy( $taxonomy )->query_var;
		$slug = $var ? $query->get( $var ) : '';
		if ( is_string( $slug ) && '' !== $slug && false === strpos( $slug, '+' ) ) {
			$query->set( $var, implode( ',', translate_slugs( explode( ',', $slug ), $taxonomy, $main ) ) );
		}
	}
	if ( is_array( $query->get( 'tax_query' ) ) ) {
		$query->set( 'tax_query', translate_tax_query( $query->get( 'tax_query' ), $main ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- It was there.
	}
}
add_action( 'pre_get_posts', __NAMESPACE__ . '\\list_products', 50 );

/**
 * The products translated in a language, as the start of a question.
 *
 * @param string $code Language.
 * @return string SQL: the numbers of the originals.
 */
function translated_products_sql( $code ) {
	global $wpdb;
	$table = links_table();
	// phpcs:ignore WordPress.DB.PreparedSQL -- The name of our table.
	return $wpdb->prepare( "SELECT l.original_id FROM $table l JOIN {$wpdb->posts} t ON t.ID = l.object_id WHERE l.kind = 'post' AND l.language = %s AND t.post_status = 'publish' AND t.post_type = 'product'", $code );
}

add_filter(
	'posts_search', // Who searches writes in their language, and the list is of the originals.
	static function ( $search, $query ) {
		global $wpdb;
		$code  = (string) $query->get( 'openplug_shop' );
		$words = $query->get( 'search_terms' );
		if ( '' === $code || '' === trim( (string) $search ) || ! is_array( $words ) || ! $words ) {
			return $search;
		}
		$own = translated_products_sql( $code );
		foreach ( $words as $word ) {
			$like = '%' . $wpdb->esc_like( $word ) . '%';
			$own .= $wpdb->prepare( ' AND ( t.post_title LIKE %s OR t.post_excerpt LIKE %s OR t.post_content LIKE %s )', $like, $like, $like );
		}
		return " AND ( ( 1 = 1 $search ) OR {$wpdb->posts}.ID IN ( $own ) )";
	},
	20,
	2
);
add_filter(
	'posts_where', // When pages without a translation are not shown, so it is for products.
	static function ( $where, $query ) {
		global $wpdb;
		$code = (string) $query->get( 'openplug_shop' );
		if ( '' === $code || $query->is_singular || 'none' !== settings()->get( 'missing' ) ) {
			return $where;
		}
		return $where . " AND ( {$wpdb->posts}.post_type <> 'product' OR {$wpdb->posts}.ID IN ( " . translated_products_sql( $code ) . ' ) )';
	},
	20,
	2
);

/**
 * Puts the translations in the place of the originals, in a list. Those without a translation stay, and lead to the
 * page in the main language.
 *
 * @param \WP_Post[] $posts Posts.
 * @param \WP_Query  $query Query.
 * @return \WP_Post[]
 */
function swap_products( $posts, $query ) {
	if ( ! $posts || ! is_array( $posts ) || ! $query instanceof \WP_Query || ! reset( $posts ) instanceof \WP_Post || ! is_translated_visit() || (string) $query->get( 'openplug_shop' ) !== visit_language() ) {
		return $posts;
	}
	$ids = wp_list_pluck( $posts, 'ID' );
	prime( $ids );
	$own = array();
	foreach ( $ids as $id ) {
		$own[] = version_in( $id, visit_language() );
	}
	$own = array_values( array_filter( $own ) );
	_prime_post_caches( $own, true, true );
	prime( $own );
	foreach ( $posts as $number => $post ) {
		$read = read_product( $post->ID );
		if ( $read ) {
			$posts[ $number ] = $read;
		}
	}
	return $posts;
}
add_filter( 'the_posts', __NAMESPACE__ . '\\swap_products', 20, 2 );

add_filter(
	'woocommerce_redirect_single_search_result', // One product found: the shop would go to its page in the main language.
	static function ( $go ) {
		global $wp_query;
		if ( $go && is_translated_visit() && 1 === (int) $wp_query->found_posts && $wp_query->post instanceof \WP_Post ) {
			$own = version_in( sold_product( $wp_query->post->ID ), visit_language() );
			if ( $own && 'publish' === get_post_status( $own ) && wc_get_product( $wp_query->post )->is_visible() ) {
				wp_safe_redirect( get_permalink( $own ), 302 );
				exit;
			}
		}
		return $go;
	}
);
add_filter(
	'woocommerce_shortcode_products_query', // The shop keeps the answer: one for each language.
	static function ( $args ) {
		return is_translated_visit() ? $args + array( 'openplug_for' => visit_language() ) : $args;
	}
);
add_filter(
	'woocommerce_json_search_found_products', // Choosing a product in the dashboard: each one is there once.
	static function ( $found ) {
		return is_array( $found ) ? array_filter(
			$found,
			static function ( $id ) {
				return ! is_translated_product( (int) $id );
			},
			ARRAY_FILTER_USE_KEY
		) : $found;
	}
);

/*
 * The page of a product, and its reviews.
 */

add_action(
	'template_redirect',
	static function () {
		$id   = is_singular( 'product' ) ? (int) get_queried_object_id() : 0;
		$sold = $id ? sold_product( $id ) : 0;
		if ( $sold !== $id && 'publish' !== get_post_status( $sold ) && ! current_user_can( 'edit_post', $sold ) ) {
			not_found(); // The product is not on sale any more.
		}
	},
	4
);
add_filter(
	'post_password_required',
	static function ( $needed, $post ) {
		$id   = $post instanceof \WP_Post && 'product' === $post->post_type ? $post->ID : 0;
		$sold = $id ? sold_product( $id ) : 0;
		return $sold !== $id ? $needed || post_password_required( $sold ) : $needed;
	},
	10,
	2
);
add_action(
	'pre_get_comments',
	static function ( $query ) {
		if ( ! empty( $query->query_vars['post_id'] ) && '' !== visit_language() ) {
			$query->query_vars['post_id'] = sold_product( $query->query_vars['post_id'] );
		}
	}
);
add_filter(
	'get_comments_number',
	static function ( $number, $id ) {
		$sold = is_translated_visit() ? sold_product( $id ) : (int) $id;
		return $sold !== (int) $id ? get_comments_number( $sold ) : $number;
	},
	10,
	2
);
add_filter(
	'comments_open',
	static function ( $open, $id ) {
		$sold = is_translated_visit() ? sold_product( $id ) : (int) $id;
		return $sold !== (int) $id ? comments_open( $sold ) : $open;
	},
	10,
	2
);
add_action(
	'init', // A review is of the original, whatever page it was written on. Rating, stars and "verified owner" follow.
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The form of WordPress for comments has no nonce. Only a number changes.
		if ( isset( $GLOBALS['pagenow'], $_POST['comment_post_ID'] ) && 'wp-comments-post.php' === $GLOBALS['pagenow'] && is_scalar( $_POST['comment_post_ID'] ) ) {
			$_POST['comment_post_ID'] = (string) sold_product( absint( $_POST['comment_post_ID'] ) );
		}
		// phpcs:enable
	},
	99
);
add_filter(
	'preprocess_comment',
	static function ( $data ) {
		if ( ! empty( $data['comment_post_ID'] ) ) {
			$data['comment_post_ID'] = sold_product( $data['comment_post_ID'] );
		}
		return $data;
	},
	0
);
add_filter(
	'comment_post_redirect',
	static function ( $url, $comment ) {
		$own  = uses_folders() ? read_product( (int) $comment->comment_post_ID ) : null;
		$home = $own ? (string) get_permalink( (int) $comment->comment_post_ID ) : '';
		return $own && '' !== $home && 0 === strpos( $url, $home ) ? get_permalink( $own ) . substr( $url, strlen( $home ) ) : $url;
	},
	10,
	2
);

/**
 * Changes the addresses inside an answer of the shop, at any depth.
 *
 * @param mixed    $data  Answer.
 * @param string[] $names Names of what holds an address.
 * @return mixed
 */
function answer_addresses( $data, array $names ) {
	$urls = array();
	$new  = null; // First it collects them, then it writes them.
	$walk = static function ( $value ) use ( &$walk, $names, &$urls, &$new ) {
		if ( ! is_array( $value ) && ! $value instanceof \stdClass ) {
			return $value;
		}
		$copy = is_object( $value ) ? clone $value : $value;
		foreach ( $value as $key => $one ) {
			if ( is_string( $one ) ) {
				if ( '' === $one || ! in_array( $key, $names, true ) ) {
					continue;
				}
				$urls[] = $one;
				$one    = isset( $new[ $one ] ) ? $new[ $one ] : $one;
			} else {
				$one = $walk( $one );
			}
			if ( is_object( $copy ) ) {
				$copy->$key = $one;
			} else {
				$copy[ $key ] = $one;
			}
		}
		return $copy;
	};
	$walk( $data );
	$new = $urls ? translated_addresses( $urls ) : array();
	return $new ? $walk( $data ) : $data;
}

add_filter(
	'woocommerce_structured_data_product',
	static function ( $markup ) {
		return is_translated_visit() ? answer_addresses( $markup, array( 'url' ) ) : $markup;
	}
);

/*
 * Cart.
 */

/**
 * Whatever page it is bought from, what goes in the cart is the original.
 *
 * @param int $id Post ID.
 * @return int
 */
function bought_product( $id ) {
	return sold_product( $id );
}
add_filter( 'woocommerce_add_to_cart_product_id', __NAMESPACE__ . '\\bought_product' );

add_filter(
	'woocommerce_cart_id', // The same product from two languages is one line, so stock and coupons count it together.
	static function ( $key, $id, $variation_id = 0, $variation = array(), $data = array() ) {
		$sold = sold_product( $id );
		return $sold !== (int) $id && WC()->cart ? WC()->cart->generate_cart_id( $sold, $variation_id, $variation, $data ) : $key;
	},
	10,
	5
);
add_filter(
	'woocommerce_add_cart_item',
	static function ( $item ) {
		if ( isset( $item['product_id'] ) ) {
			$item['product_id'] = sold_product( $item['product_id'] );
		}
		return $item;
	},
	1
);

/**
 * One address of the shop, in the language of the visit. The links of a whole page are changed all together: this is for
 * the answers that are not a page.
 *
 * @param string $url Address.
 * @return string
 */
function shop_address( $url ) {
	$new = is_translated_visit() && is_string( $url ) && '' !== $url ? translated_addresses( array( $url ) ) : array();
	return $new ? reset( $new ) : $url;
}
add_filter( 'woocommerce_cart_item_permalink', __NAMESPACE__ . '\\shop_address', 20 );
add_filter( 'woocommerce_order_item_permalink', __NAMESPACE__ . '\\shop_address', 20 );

foreach ( array( 'woocommerce_add_to_cart_fragments', 'woocommerce_update_order_review_fragments' ) as $openplug_translations_hook ) {
	add_filter(
		$openplug_translations_hook,
		static function ( $parts ) {
			return is_translated_visit() && is_array( $parts ) ? array_map( __NAMESPACE__ . '\\translate_links', $parts ) : $parts;
		},
		99
	);
}
foreach ( array( 'woocommerce_cart_hash_key', 'woocommerce_cart_fragment_name' ) as $openplug_translations_hook ) {
	add_filter(
		$openplug_translations_hook, // The browser keeps the small cart: one for each language, or it would show the words of the page before.
		static function ( $name ) {
			return is_translated_visit() ? $name . '_' . visit_language() : $name;
		}
	);
}
unset( $openplug_translations_hook );

add_filter(
	'woocommerce_ajax_get_endpoint',
	static function ( $url ) {
		if ( ! is_translated_visit() || on_domain() ) {
			return $url;
		}
		if ( ! uses_folders() ) {
			return add_query_arg( 'lang', visit_language(), $url );
		}
		$path = (string) wp_parse_url( home_of( visit_language() ), PHP_URL_PATH );
		return '' === $path ? $url : trailingslashit( $path ) . strstr( $url, '?' );
	},
	20
);

/**
 * The answers for the blocks of cart, checkout and products.
 *
 * @param mixed            $response Answer.
 * @param array            $handler  Not used.
 * @param \WP_REST_Request $request  Request.
 * @return mixed
 */
function answer_blocks( $response, $handler, $request ) {
	if ( is_translated_visit() && $response instanceof \WP_REST_Response && 0 === strpos( (string) $request->get_route(), '/wc/store' ) ) {
		$response->set_data( answer_addresses( $response->get_data(), array( 'permalink' ) ) );
	}
	return $response;
}
add_filter( 'rest_request_after_callbacks', __NAMESPACE__ . '\\answer_blocks', 20, 3 );
add_filter( 'woocommerce_hydration_request_after_callbacks', __NAMESPACE__ . '\\answer_blocks', 20, 3 );

/*
 * Pages of the shop.
 */

/**
 * A page of the shop in the language of the visit. Without a translation online it is the one of the main language.
 *
 * @param int|string $id Page chosen in the settings of the shop.
 * @return int|string
 */
function read_shop_page( $id ) {
	if ( (int) $id < 1 || ! is_translated_visit() || ! did_action( 'wp_loaded' ) ) {
		return $id; // Before that moment the shop writes its addresses, that are the same for every visit.
	}
	static $read = false;
	if ( ! $read ) { // One question for all of them: a shop asks for each one on every page.
		$read = true;
		prime( array_map( 'get_option', array( 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id', 'woocommerce_terms_page_id' ) ) );
	}
	$own = version_in( (int) $id, visit_language() );
	return $own && 'publish' === get_post_status( $own ) ? $own : $id;
}
foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $openplug_translations_hook ) {
	add_filter( 'woocommerce_get_' . $openplug_translations_hook . '_page_id', __NAMESPACE__ . '\\read_shop_page' );
}
unset( $openplug_translations_hook );

/**
 * The translated page of the shop, when there is one.
 *
 * @return int Page ID, or 0.
 */
function translated_shop_page() {
	$id  = is_translated_visit() ? (int) get_option( 'woocommerce_shop_page_id' ) : 0;
	$own = $id > 0 ? (int) read_shop_page( $id ) : 0;
	return $own !== $id ? $own : 0;
}

add_filter(
	'request', // The page of the shop is the list of the products. The shop knows it by the address of the original only.
	static function ( $vars ) {
		$own  = is_array( $vars ) ? translated_shop_page() : 0;
		$type = $own ? get_post_type_object( 'product' ) : null;
		if ( ! $type || ! $type->has_archive ) {
			return $vars;
		}
		$path = isset( $vars['pagename'] ) ? $vars['pagename'] : ( isset( $vars['name'] ) && ! isset( $vars['post_type'] ) ? $vars['name'] : '' );
		$here = isset( $vars['page_id'] ) && (int) $vars['page_id'] === $own;
		if ( ! $here && ( ! is_string( $path ) || '' === $path || trim( rawurldecode( $path ), '/' ) !== rawurldecode( (string) get_page_uri( $own ) ) ) ) {
			return $vars;
		}
		unset( $vars['pagename'], $vars['name'], $vars['page_id'], $vars['page'] );
		$vars['post_type'] = 'product';
		return $vars;
	},
	6
);
add_filter(
	'post_type_archive_link',
	static function ( $url, $type ) {
		$own = 'product' === $type ? translated_shop_page() : 0;
		return $own ? get_permalink( $own ) : $url;
	},
	25,
	2
);
add_action(
	'template_redirect', // The same list also answers at the address of the original, inside the folder of the language: one address is enough.
	static function () {
		$own  = is_post_type_archive( 'product' ) && ! is_search() && ! is_feed() && uses_folders() ? translated_shop_page() : 0;
		$path = $own ? trim( (string) $GLOBALS['wp']->request, '/' ) : '';
		$old  = $own ? (string) get_page_uri( (int) get_option( 'woocommerce_shop_page_id' ) ) : '';
		if ( '' === $old || get_page_uri( $own ) === $old || rawurldecode( $path ) !== rawurldecode( $old ) ) {
			return;
		}
		$query = isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Filters, as they are written in the address. wp_safe_redirect() cleans it.
		wp_safe_redirect( get_permalink( $own ) . ( '' === $query ? '' : '?' . $query ), 302, 'OpenPlugWP' );
		exit;
	},
	4
);

/*
 * Texts written in the settings of the shop. They are translated in Texts of the site: shop-admin.php puts them there.
 */

foreach ( array( 'woocommerce_checkout_privacy_policy_text', 'woocommerce_registration_privacy_policy_text', 'woocommerce_checkout_terms_and_conditions_checkbox_text', 'woocommerce_demo_store_notice', 'woocommerce_price_display_suffix', 'woocommerce_email_footer_text' ) as $openplug_translations_hook ) {
	add_filter(
		'option_' . $openplug_translations_hook,
		static function ( $text ) use ( $openplug_translations_hook ) {
			return is_string( $text ) && '' !== $text ? translate_text( $text, SHOP_DOMAIN, 'text ' . $openplug_translations_hook ) : $text;
		}
	);
}
foreach ( array( 'bacs', 'cheque', 'cod' ) as $openplug_translations_hook ) {
	add_filter(
		'option_woocommerce_' . $openplug_translations_hook . '_settings', // The block of the checkout reads them from here. Only of the ways to pay that never write their settings during a visit.
		static function ( $values ) use ( $openplug_translations_hook ) {
			foreach ( is_array( $values ) && '' !== words_language() && ! is_admin() ? array( 'title', 'description', 'instructions' ) : array() as $name ) {
				if ( ! empty( $values[ $name ] ) && is_string( $values[ $name ] ) ) {
					$values[ $name ] = translate_text( $values[ $name ], SHOP_DOMAIN, "payment $openplug_translations_hook $name" );
				}
			}
			return $values;
		}
	);
	add_action(
		'woocommerce_thankyou_' . $openplug_translations_hook,
		static function () {
			read_instructions();
		},
		1
	);
}
unset( $openplug_translations_hook );

add_filter(
	'woocommerce_gateway_title',
	static function ( $text, $id ) {
		return translate_text( $text, SHOP_DOMAIN, "payment $id title" );
	},
	10,
	2
);
add_filter(
	'woocommerce_gateway_description',
	static function ( $text, $id ) {
		return translate_text( $text, SHOP_DOMAIN, "payment $id description" );
	},
	10,
	2
);

/**
 * What to do to pay, written by the shop after the order and in the emails: each way to pay keeps it for itself.
 */
function read_instructions() {
	$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
	foreach ( $gateways as $gateway ) {
		if ( in_array( $gateway->id, array( 'bacs', 'cheque', 'cod' ), true ) && isset( $gateway->instructions, $gateway->settings['instructions'] ) ) {
			$gateway->instructions = translate_text( $gateway->settings['instructions'], SHOP_DOMAIN, "payment {$gateway->id} instructions" );
		}
	}
}
add_action( 'woocommerce_email_before_order_table', __NAMESPACE__ . '\\read_instructions', 1, 0 );

add_filter(
	'woocommerce_shipping_rate_label',
	static function ( $label, $rate ) {
		$name = $rate->get_method_id() . ':' . $rate->get_instance_id();
		// Of the ways to ship of the shop itself, that have one name each. Those of others can write anything here.
		return in_array( $rate->get_method_id(), array( 'flat_rate', 'free_shipping', 'local_pickup' ), true ) && $rate->get_id() === $name ? translate_text( $label, SHOP_DOMAIN, "shipping $name" ) : $label;
	},
	10,
	2
);
add_filter(
	'woocommerce_rate_label',
	static function ( $name ) {
		return is_string( $name ) ? translate_text( $name, SHOP_DOMAIN, 'tax ' . $name ) : $name;
	}
);

/*
 * Orders, and the emails about them.
 */

/**
 * Remembers in which language somebody buys.
 *
 * @param \WC_Order $order Order, about to be saved.
 */
function note_order_language( $order ) {
	if ( '' !== visit_language() && $order instanceof \WC_Order ) {
		$order->update_meta_data( ORDER_LANGUAGE, visit_language() );
	}
}
add_action( 'woocommerce_checkout_create_order', __NAMESPACE__ . '\\note_order_language' );
add_action( 'woocommerce_store_api_checkout_update_order_from_request', __NAMESPACE__ . '\\note_order_language' );

/**
 * Language of who made an order.
 *
 * @param mixed $order Order, its number, or something else.
 * @return string Code. Empty when it is not known.
 */
function language_of_order( $order ) {
	$order = is_numeric( $order ) ? wc_get_order( (int) $order ) : $order;
	$order = $order instanceof \WC_Order_Refund ? wc_get_order( $order->get_parent_id() ) : $order;
	$code  = $order instanceof \WC_Order ? (string) $order->get_meta( ORDER_LANGUAGE ) : '';
	return main_language()['code'] === $code || isset( other_languages()[ $code ] ) ? $code : '';
}

/**
 * The order the shop is about to write to somebody for.
 *
 * @param mixed $set Order or its number; false when it is done; null to ask.
 * @return mixed
 */
function order_at_hand( $set = null ) {
	static $order = false;
	$order = null === $set ? $order : $set;
	return $order;
}
add_filter(
	'woocommerce_email_actions',
	static function ( $actions ) {
		foreach ( (array) $actions as $action ) {
			if ( ! preg_match( '~^woocommerce_(?:order_|new_customer_note|send_review_request)~', (string) $action ) ) {
				continue; // The others are about products and people: their number is not the one of an order.
			}
			add_action(
				$action . '_notification',
				static function ( $about = 0 ) {
					order_at_hand( is_array( $about ) ? ( isset( $about['order_id'] ) ? $about['order_id'] : false ) : $about );
				},
				-9999
			);
			add_action(
				$action . '_notification',
				__NAMESPACE__ . '\\end_emails',
				9999
			);
		}
		return $actions;
	},
	9999
);
add_action( 'woocommerce_before_resend_order_emails', __NAMESPACE__ . '\\order_at_hand', 1 );
add_action( 'woocommerce_after_resend_order_email', __NAMESPACE__ . '\\end_emails', 9999 );

/**
 * The emails being written, the last one at the end: each can be in its language.
 *
 * @param array|null|false $change One to add; false to take the last away; null to ask.
 * @return array email, code, before, words, switched. Empty when there is none.
 */
function email_at_hand( $change = null ) {
	static $all = array();
	if ( is_array( $change ) ) {
		$all[] = $change;
	} elseif ( false === $change ) {
		return $all ? array_pop( $all ) : array();
	}
	return $all ? end( $all ) : array();
}

/**
 * Speaks a language until stop_speaking(): words of the shop, addresses and names of products.
 *
 * @param string    $code  Language. Empty: the main one.
 * @param \WC_Email $email Email.
 */
function start_speaking( $code, $email ) {
	$main     = main_language()['code'];
	$code     = isset( other_languages()[ $code ] ) ? $code : $main;
	$language = language( $code );
	$before   = visit_language();
	$words    = words_language();
	// WordPress first: it compares with the language there is now, that is also the one of the visit.
	$switched = $language ? switch_to_locale( $language['locale'] ) : false;
	visit_language( $code );
	start_strings( $main === $code ? '' : $code );
	$switched && WC()->load_plugin_textdomain();
	email_at_hand( compact( 'email', 'code', 'before', 'words', 'switched' ) );
}

/**
 * Goes back to the language there was.
 */
function stop_speaking() {
	$last = email_at_hand( false );
	if ( ! $last ) {
		return;
	}
	visit_language( $last['before'] );
	if ( $last['switched'] ) {
		restore_previous_locale();
		WC()->load_plugin_textdomain();
	}
	start_strings( $last['words'] );
}

/**
 * The emails about an order are done: whatever one of them left open is closed.
 */
function end_emails() {
	while ( email_at_hand() ) {
		stop_speaking();
	}
	order_at_hand( false );
}

add_filter(
	'woocommerce_allow_switching_email_locale',
	static function ( $allow, $email ) {
		if ( ! $allow || ! $email instanceof \WC_Email ) {
			return $allow;
		}
		// A customer reads their language, the shop its own. Without an order, as for a new account, it is the one of the visit.
		$order = order_at_hand();
		start_speaking( $email->is_customer_email() ? ( $order ? language_of_order( $order ) : visit_language() ) : '', $email );
		return false; // The shop would go back to the language of the site.
	},
	PHP_INT_MAX,
	2
);
add_filter(
	'woocommerce_allow_restoring_email_locale',
	static function ( $allow, $email ) {
		$last = email_at_hand();
		if ( ! $last || $last['email'] !== $email ) {
			return $allow;
		}
		stop_speaking();
		return false;
	},
	PHP_INT_MAX,
	2
);
add_action(
	'woocommerce_email',
	static function ( $mailer ) {
		foreach ( $mailer->get_emails() as $email ) {
			add_filter(
				'woocommerce_email_recipient_' . $email->id,
				static function ( $to, $about = null, $email = null ) {
					// Sent by somebody who did not say for which order: now we see it, before anything is written.
					$last = email_at_hand();
					if ( $last && $last['email'] === $email && $email->is_customer_email() ) {
						$code = language_of_order( $about );
						if ( '' !== $code && $code !== $last['code'] ) {
							stop_speaking();
							start_speaking( $code, $email );
						}
					}
					return $to;
				},
				1,
				3
			);
		}
	},
	9999
);
add_filter(
	'woocommerce_email_get_option',
	static function ( $value, $email, $same = '', $key = '' ) {
		if ( ! email_at_hand() || ! preg_match( '~^(?:subject|heading|additional_content|preheader)~', (string) $key ) ) {
			return $value;
		}
		$saved = get_option( $email->get_option_key() );
		if ( is_array( $saved ) && isset( $saved[ $key ] ) && '' !== $saved[ $key ] ) {
			return translate_text( $value, SHOP_DOMAIN, "email {$email->id} $key" );
		}
		// Nobody wrote it: the words of the shop, in this language and not in the one there was when the email was prepared.
		return 'additional_content' === $key && ! isset( $saved[ $key ] ) ? $email->get_default_additional_content() : $value;
	},
	10,
	4
);
add_filter(
	'woocommerce_mail_content',
	static function ( $html ) {
		return email_at_hand() ? translate_links( $html ) : $html;
	},
	20
);

/**
 * Name of a product of an order as the shop knows it, when who bought read another one.
 *
 * @param mixed $item Line of an order.
 * @return string Empty when it is the same, or it is not known.
 */
function name_for_shop( $item ) {
	if ( ! $item instanceof \WC_Order_Item_Product || in_array( language_of_order( $item->get_order_id() ), array( '', main_language()['code'] ), true ) ) {
		return '';
	}
	$product = $item->get_product();
	$name    = $product instanceof \WC_Product ? (string) $product->get_name( 'edit' ) : '';
	return $name === $item->get_name() ? '' : $name;
}
add_filter(
	'woocommerce_order_item_name',
	static function ( $name, $item ) {
		$last = email_at_hand();
		$own  = $last && ! $last['email']->is_customer_email() ? name_for_shop( $item ) : '';
		return '' === $own ? $name : esc_html( $own );
	},
	20,
	2
);

<?php
/**
 * The shop in the dashboard: its setting, what is ready and what is missing, the texts of its settings, the screens of a
 * translated product and of an order, and the actions for an AI. See shop.php for how it works.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Translated products we turned into drafts because the shop was turned off here, and what they were.
 */
const SHOP_PARKED = 'openplug_translations_shop_parked';

/**
 * On a translation: price, stock and SKU that it had by itself, put aside.
 */
const SHOP_WAS = '_openplug_translations_shop_was';

/**
 * Settings of the shop.
 *
 * @return array[]
 */
function sections_of_shop() {
	return array(
		array(
			'title'  => __( 'Shop', 'openplug-translations' ),
			'closed' => true,
			'text'   => __( 'Products, cart, checkout and emails in every language. Experimental: try it on a copy of the site first.', 'openplug-translations' ),
			'id'     => 'shop',
			'fields' => array(
				'shop' => array(
					'type'  => 'checkbox',
					'label' => __( 'Products', 'openplug-translations' ),
					'text'  => __( 'Translate the shop', 'openplug-translations' ),
					'help'  => __( 'Each product stays one: price, stock and SKU are always those of the original, whatever language it is bought in. For who visits the main language nothing changes. If you turn it off, the translated products become drafts, and come back when you turn it on again.', 'openplug-translations' ) . ' ' . __( 'It has not been tried on real shops yet: buy something yourself in each language before you let customers do it.', 'openplug-translations' ),
				),
			),
		),
	);
}

/*
 * On and off.
 */

/**
 * The setting of the shop has changed.
 *
 * @param bool $on Whether it is on now.
 */
function shop_switched( $on ) {
	$on ? unpark_products() : park_products();
	array_map( __NAMESPACE__ . '\\refresh_live', array_map( 'strval', array_keys( other_languages() ) ) );
	delete_option( 'rewrite_rules' ); // The addresses of products get their words in each language, or lose them: WordPress makes the rules again.
	old_copies( 0 );
}

/**
 * Turns the translated products that are online into drafts, and remembers which. Without the rest of the shop they would
 * be products without a price among the others.
 *
 * @return int How many.
 */
function park_products() {
	global $wpdb;
	$terms = language_terms();
	if ( ! $terms ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB -- Once, when the setting changes. The list is made of integers.
	$rows  = $wpdb->get_results( "SELECT p.ID, p.post_status FROM {$wpdb->posts} p JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID WHERE r.term_taxonomy_id IN (" . implode( ',', $terms ) . ") AND p.post_status IN ('publish', 'future') AND p.post_type = 'product'" );
	$pages = array_column( (array) $rows, 'post_status', 'ID' );
	if ( $pages ) {
		// First the list, then the change: if it stops half way, every product can still go back.
		update_option( SHOP_PARKED, $pages + (array) get_option( SHOP_PARKED, array() ), false );
		foreach ( array_chunk( array_keys( $pages ), 200 ) as $ids ) {
			change_status( $ids, 'draft' );
		}
	}
	return count( $pages );
}

/**
 * Puts back online the translated products that we had turned into drafts, and only those.
 *
 * @return int How many.
 */
function unpark_products() {
	$pages = array_map( 'strval', (array) get_option( SHOP_PARKED, array() ) );
	$back  = 0;
	foreach ( array( 'publish', 'future' ) as $status ) {
		foreach ( array_chunk( array_keys( $pages, $status, true ), 200 ) as $ids ) {
			_prime_post_caches( $ids, false, false );
			$ids = array_filter(
				$ids,
				static function ( $id ) {
					return 'draft' === get_post_status( $id );
				}
			);
			if ( ! $ids ) {
				continue;
			}
			change_status( $ids, $status );
			$back += count( $ids );
			foreach ( 'future' === $status ? $ids : array() as $id ) {
				// One whose time has come in the meantime is published at once.
				wp_schedule_single_event( max( time(), (int) get_post_time( 'U', true, $id ) ), 'publish_future_post', array( $id ) );
			}
		}
	}
	delete_option( SHOP_PARKED );
	return $back;
}

/*
 * Texts typed in the settings of the shop, names of attributes and of their values.
 */

/**
 * The texts of the shop that are not in a page.
 *
 * @return string[] Name => text. The first word of the name says what it is: email, payment, shipping, tax, text,
 *                  attribute, or the name of an attribute for its values.
 */
function texts_of_shop() {
	global $wpdb;
	$texts = array();
	$add   = static function ( $name, $text ) use ( &$texts ) {
		// Sizes such as XL and 42 are the same everywhere.
		if ( is_string( $text ) && preg_match( '~\pL~u', $text ) && ! preg_match( '~^[\p{Lu}\d.,/ -]{1,4}$~u', $text ) ) {
			$texts[ $name ] = $text;
		}
	};
	foreach ( wc_get_attribute_taxonomies() as $attribute ) {
		$taxonomy = wc_attribute_taxonomy_name( $attribute->attribute_name );
		$add( 'attribute ' . $taxonomy, $attribute->attribute_label );
	}
	foreach ( array_merge( wc_get_attribute_taxonomy_names(), array( 'product_shipping_class' ) ) as $taxonomy ) {
		$terms = taxonomy_exists( $taxonomy ) ? get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		) : array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$add( $taxonomy . ' ' . $term->term_id, $term->name );
		}
	}
	foreach ( WC()->mailer()->get_emails() as $email ) {
		$saved = get_option( $email->get_option_key() );
		foreach ( is_array( $saved ) ? $saved : array() as $key => $text ) {
			if ( preg_match( '~^(?:subject|heading|additional_content|preheader)~', (string) $key ) ) {
				$add( "email {$email->id} $key", $text );
			}
		}
	}
	foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
		$names = in_array( $gateway->id, array( 'bacs', 'cheque', 'cod' ), true ) ? array( 'title', 'description', 'instructions' ) : array( 'title', 'description' );
		foreach ( 'yes' === $gateway->enabled ? $names : array() as $name ) {
			$add( "payment {$gateway->id} $name", isset( $gateway->settings[ $name ] ) ? $gateway->settings[ $name ] : '' );
		}
	}
	$zones = array( new \WC_Shipping_Zone( 0 ) );
	foreach ( \WC_Shipping_Zones::get_zones() as $zone ) {
		$zones[] = new \WC_Shipping_Zone( $zone['zone_id'] );
	}
	foreach ( $zones as $zone ) {
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( in_array( $method->id, array( 'flat_rate', 'free_shipping', 'local_pickup' ), true ) ) {
				$add( "shipping {$method->id}:{$method->instance_id}", $method->title );
			}
		}
	}
	// phpcs:ignore WordPress.DB -- A small table of the shop, in the dashboard only.
	foreach ( (array) $wpdb->get_col( "SELECT DISTINCT tax_rate_name FROM {$wpdb->prefix}woocommerce_tax_rates WHERE tax_rate_name <> ''" ) as $name ) {
		$add( 'tax ' . $name, $name );
	}
	foreach ( array( 'woocommerce_checkout_privacy_policy_text', 'woocommerce_registration_privacy_policy_text', 'woocommerce_checkout_terms_and_conditions_checkbox_text', 'woocommerce_demo_store_notice', 'woocommerce_price_display_suffix', 'woocommerce_email_footer_text' ) as $name ) {
		$add( 'text ' . $name, get_option( $name, '' ) );
	}
	return $texts;
}

/**
 * Puts those texts in Texts of the site, when they are new or have changed.
 *
 * @return string[] The texts, as texts_of_shop() gives them.
 */
function tell_shop_texts() {
	$words = words_language();
	words_language( '' ); // The originals, also when it is asked from a page in another language.
	$texts = texts_of_shop();
	words_language( $words );
	$print = md5( (string) wp_json_encode( $texts ) );
	if ( has_strings() && get_option( 'openplug_translations_shop_texts' ) !== $print ) {
		foreach ( $texts as $name => $text ) {
			told_texts( SHOP_DOMAIN, $name, $text );
		}
		keep_told();
		update_option( 'openplug_translations_shop_texts', $print, false );
	}
	return $texts;
}

/**
 * Translations of those texts in a language.
 *
 * @param string $code Language.
 * @return string[] Name => translation.
 */
function shop_texts_in( $code ) {
	$all = strings_in( $code )['own'];
	return isset( $all[ SHOP_DOMAIN ] ) ? $all[ SHOP_DOMAIN ] : array();
}

add_action(
	'admin_init',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which page is open.
		if ( isset( $_GET['page'], $_GET['tab'] ) && 'openplug-translations' === $_GET['page'] && 'texts' === $_GET['tab'] && is_shop_on() && current_user_can( texts_capability() ) ) {
			tell_shop_texts();
		}
	},
	20
);

/*
 * What is ready, and what is missing.
 */

/**
 * The pages of the shop.
 *
 * @return array[] Name => label, id (page of the main language, or 0).
 */
function pages_of_shop() {
	$pages = array();
	foreach ( array(
		'shop'      => __( 'Shop', 'openplug-translations' ),
		'cart'      => __( 'Cart', 'openplug-translations' ),
		'checkout'  => __( 'Checkout', 'openplug-translations' ),
		'myaccount' => __( 'Account', 'openplug-translations' ),
		'terms'     => __( 'Terms and conditions', 'openplug-translations' ),
	) as $name => $label ) {
		$id             = (int) get_option( 'woocommerce_' . $name . '_page_id' );
		$pages[ $name ] = array(
			'label' => $label,
			'id'    => $id > 0 && 'publish' === get_post_status( $id ) ? $id : 0,
		);
	}
	return $pages;
}

/**
 * How many translated products still have a price, a stock or a SKU of their own: from another plugin, before this one.
 *
 * @param int $limit How many to give, or 0 for the number only.
 * @return int|int[]
 */
function products_with_price( $limit = 0 ) {
	global $wpdb;
	$table = links_table();
	$from  = "FROM {$wpdb->postmeta} m JOIN $table l ON l.kind = 'post' AND l.object_id = m.post_id JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'product' WHERE m.meta_key IN ('_price', '_regular_price', '_sku', '_stock') AND m.meta_value <> ''";
	// phpcs:disable WordPress.DB -- In the dashboard only. Nothing in it comes from outside.
	return $limit ? array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT m.post_id $from LIMIT " . (int) $limit ) ) : (int) $wpdb->get_var( "SELECT COUNT(DISTINCT m.post_id) $from" );
	// phpcs:enable
}

/**
 * How the shop is in each language.
 *
 * @return array products (in the main language), prices (translations with a price of their own), languages: code => pages
 *               (name => online, draft, missing or unused), products (online), texts (total, done), attributes (total, done).
 */
function state_of_shop() {
	global $wpdb;
	$texts = tell_shop_texts();
	$pages = pages_of_shop();
	$group = static function ( $name ) {
		return preg_match( '~^(?:attribute |pa_|product_shipping_class )~', $name ) ? 'attributes' : 'texts';
	};
	$main  = main_language()['code'];
	$state = array(
		// phpcs:ignore WordPress.DB -- In the dashboard only.
		'products'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'" . language_sql( $wpdb->posts . '.ID', $main ) ),
		'prices'    => products_with_price(),
		'languages' => array(),
	);
	foreach ( array_map( 'strval', array_keys( other_languages() ) ) as $code ) {
		$row = array(
			'pages'      => array(),
			'products'   => (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT n.original_id) FROM ( ' . translated_products_sql( $code ) . " ) n JOIN {$wpdb->posts} o ON o.ID = n.original_id AND o.post_status = 'publish'" ), // phpcs:ignore WordPress.DB -- Prepared there.
			'texts'      => array(
				'total' => 0,
				'done'  => 0,
			),
			'attributes' => array(
				'total' => 0,
				'done'  => 0,
			),
		);
		foreach ( $pages as $name => $page ) {
			$own                   = $page['id'] ? version_in( $page['id'], $code ) : 0;
			$row['pages'][ $name ] = ! $page['id'] ? 'unused' : ( ! $own ? 'missing' : ( 'publish' === get_post_status( $own ) ? 'online' : 'draft' ) );
		}
		$done = shop_texts_in( $code );
		foreach ( array_keys( $texts ) as $name ) {
			$which = $group( (string) $name );
			++$row[ $which ]['total'];
			$row[ $which ]['done'] += isset( $done[ $name ] ) ? 1 : 0;
		}
		$state['languages'][ $code ] = $row;
	}
	return $state;
}

/**
 * What the shop in more languages does not do, said plainly.
 *
 * @return string[]
 */
function limits_of_shop() {
	return array(
		__( 'One currency for every language. Prices in more than one are not here: we could not make sure that every total is right, and a wrong price is worse than none.', 'openplug-translations' ),
		__( 'Subscriptions, bookings, bundles, options added to a product and other extensions keep their own texts, and nobody has tried them here. Their products can be sold as before; their words may stay in the main language.', 'openplug-translations' ),
		__( 'The last words in the addresses of the checkout and of the account, such as order-received, are the same in every language.', 'openplug-translations' ),
		__( 'With a domain for each language, the cart does not go from one domain to the other.', 'openplug-translations' ),
		__( 'If the site keeps ready-made copies of its pages, cart, checkout and account must be left out in every language, not only in the main one. The other pages can be kept: each language has its own address.', 'openplug-translations' ),
		__( 'Emails without an order, such as a new password, are in the language of the page they were asked from.', 'openplug-translations' ),
		__( 'Names of the ways to ship made by other plugins are not translated, nor are those of the places where customers collect an order.', 'openplug-translations' ),
	);
}

/**
 * Prints how the shop is, under the languages.
 */
function render_shop() {
	if ( ! is_shop_on() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_enqueue_style( 'openplug-translations-shop', plugins_url( 'assets/shop.css', __DIR__ ), array( 'openplug-translations-admin' ), VERSION );
	$state = state_of_shop();
	$pages = pages_of_shop();
	$words = array(
		'online'  => __( 'Ready', 'openplug-translations' ),
		'draft'   => __( 'Draft', 'openplug-translations' ),
		'missing' => __( 'Missing', 'openplug-translations' ),
	);
	$cell  = static function ( $done, $total, $url ) {
		/* translators: 1: number, 2: number. */
		$text = $total ? sprintf( __( '%1$s of %2$s', 'openplug-translations' ), number_format_i18n( $done ), number_format_i18n( $total ) ) : __( 'None', 'openplug-translations' );
		return $total ? '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>' . ( $done < $total ? '' : ' <span class="openplug-shop-done">' . esc_html__( 'Ready', 'openplug-translations' ) . '</span>' ) : esc_html( $text );
	};
	settings()->open_panel( __( 'The shop, step by step', 'openplug-translations' ), __( 'Experimental. Start from the pages: without them, cart and checkout stay in the main language. Then attributes and texts, then the products.', 'openplug-translations' ), ! $state['prices'], 'openplug-shop-steps' );
	echo '<div class="openplug-body">';
	if ( $state['prices'] ) {
		/* translators: %s: number of products. */
		echo '<p><strong>' . esc_html( sprintf( _n( '%s translated product still has a price, a stock or a SKU of its own, from before.', '%s translated products still have a price, a stock or a SKU of their own, from before.', $state['prices'], 'openplug-translations' ), number_format_i18n( $state['prices'] ) ) ) . '</strong> ' . esc_html__( 'Nobody can buy them: what is sold is the original. But they can appear twice in lists and reports. Put aside, those values are kept and not used.', 'openplug-translations' ) . '</p>';
		button_form( 'shop_aside', __( 'Put them aside', 'openplug-translations' ) );
	}
	echo '<table class="openplug-shop"><thead><tr><th scope="col">' . esc_html__( 'Step', 'openplug-translations' ) . '</th>';
	foreach ( array_keys( $state['languages'] ) as $code ) {
		echo '<th scope="col">' . esc_html( language_name( (string) $code ) ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $pages as $name => $page ) {
		if ( ! $page['id'] ) {
			continue;
		}
		/* translators: %s: name of a page, such as Cart. */
		echo '<tr><th scope="row">' . esc_html( sprintf( __( 'Page: %s', 'openplug-translations' ), $page['label'] ) ) . '</th>';
		foreach ( $state['languages'] as $code => $row ) {
			echo '<td data-language="' . esc_attr( language_name( (string) $code ) ) . '"><a href="' . esc_url( translate_url( $page['id'], (string) $code ) ) . '">' . esc_html( $words[ $row['pages'][ $name ] ] ) . '</a></td>';
		}
		echo '</tr>';
	}
	foreach ( array(
		'attributes' => __( 'Attributes, their values, shipping classes', 'openplug-translations' ),
		'texts'      => __( 'Texts of emails, payments, shipping and checkout', 'openplug-translations' ),
		'products'   => __( 'Products', 'openplug-translations' ),
	) as $which => $label ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th>';
		foreach ( $state['languages'] as $code => $row ) {
			$html = 'products' === $which ? $cell( $row['products'], $state['products'], settings()->url( 'pages', array( 'type' => 'product' ) ) ) : $cell( $row[ $which ]['done'], $row[ $which ]['total'], settings()->url( 'texts', array( 'to' => $code ) ) );
			echo '<td data-language="' . esc_attr( language_name( (string) $code ) ) . '">' . $html . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		}
		echo '</tr>';
	}
	echo '</tbody></table><p>' . esc_html__( 'In the emails, only what you typed in the settings of the shop is here. If you typed nothing, the shop uses its own words, that arrive with its language files. A product without a translation stays in the lists, and leads to its page in the main language.', 'openplug-translations' ) . '</p>';
	echo '<details><summary>' . esc_html__( 'What it does not do', 'openplug-translations' ) . '</summary><ul class="ul-disc">';
	foreach ( limits_of_shop() as $limit ) {
		echo '<li>' . esc_html( $limit ) . '</li>';
	}
	echo '</ul></details></div>';
	settings()->close_panel( ! $state['prices'] );
}

/*
 * Old prices on translations.
 */

/**
 * Puts aside price, stock and SKU that translations had by themselves. They are kept.
 *
 * @return array{products:int,left:int} How many products, and how many are still to do.
 */
function set_aside() {
	global $wpdb;
	$done = 0;
	$end  = microtime( true ) + 15;
	foreach ( products_with_price( 500 ) as $id ) {
		if ( microtime( true ) > $end ) {
			break;
		}
		$all  = (array) get_post_meta( $id );
		$move = array_intersect_key( $all, array_flip( SHOP_FIELDS ) );
		$was  = get_post_meta( $id, SHOP_WAS, true );
		$move = array_map(
			static function ( $values ) {
				return array_map( 'maybe_unserialize', $values );
			},
			$move
		);
		if ( ! update_post_meta( $id, SHOP_WAS, wp_slash( $move + ( is_array( $was ) ? $was : array() ) ) ) ) {
			continue; // First they are kept, then they go.
		}
		foreach ( array_keys( $move ) as $key ) {
			delete_post_meta( $id, $key );
		}
		$wpdb->delete( $wpdb->prefix . 'wc_product_meta_lookup', array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- The list of prices of the shop: only the originals are in it.
		clean_post_cache( $id );
		++$done;
	}
	if ( $done && class_exists( 'WC_Cache_Helper' ) ) {
		\WC_Cache_Helper::get_transient_version( 'product', true );
	}
	return array(
		'products' => $done,
		'left'     => products_with_price(),
	);
}

/**
 * Gives back to translations what was put aside.
 *
 * @return int How many products.
 */
function give_back() {
	global $wpdb;
	// phpcs:ignore WordPress.DB -- When somebody asks to go back.
	$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 500", SHOP_WAS ) ) );
	remove_filter( 'add_post_metadata', __NAMESPACE__ . '\\refuse_shop_field', 10 );
	foreach ( $ids as $id ) {
		$was = get_post_meta( $id, SHOP_WAS, true );
		foreach ( is_array( $was ) ? $was : array() as $key => $values ) {
			foreach ( metadata_exists( 'post', $id, $key ) ? array() : (array) $values as $value ) {
				add_post_meta( $id, $key, wp_slash( $value ) );
			}
		}
		delete_post_meta( $id, SHOP_WAS );
	}
	add_filter( 'add_post_metadata', __NAMESPACE__ . '\\refuse_shop_field', 10, 3 );
	if ( $ids && function_exists( 'wc_update_product_lookup_tables' ) ) {
		wc_update_product_lookup_tables(); // The list of prices is made again by the shop, a little at a time.
	}
	return count( $ids );
}

on_form(
	'shop_aside',
	static function () {
		if ( ! is_shop_on() ) {
			return;
		}
		$done = set_aside();
		/* translators: %s: number of products. */
		$text = sprintf( _n( 'The old values of %s translated product are put aside.', 'The old values of %s translated products are put aside.', $done['products'], 'openplug-translations' ), number_format_i18n( $done['products'] ) );
		settings()->finish( 'settings', $text . ( $done['left'] ? ' ' . __( 'There are more: press the button again.', 'openplug-translations' ) : '' ), $done['left'] ? 'warning' : 'success' );
	}
);

/*
 * Screens of the shop.
 */

add_action(
	'add_meta_boxes_product',
	static function ( $post ) {
		if ( ! is_shop_on() || ! is_translated_product( $post->ID ) ) {
			return;
		}
		foreach ( array(
			'woocommerce-product-data'   => 'normal',
			'woocommerce-product-images' => 'side',
			'postimagediv'               => 'side',
		) as $box => $place ) {
			remove_meta_box( $box, 'product', $place );
		}
	},
	99
);
add_action(
	'edit_form_after_title',
	static function ( $post ) {
		if ( 'product' !== $post->post_type || ! is_shop_on() || ! is_translated_product( $post->ID ) ) {
			return;
		}
		$link = get_edit_post_link( sold_product( $post->ID ) );
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'This is the translation of a product: here there are only its words. Price, stock, SKU, pictures and variations are those of the original.', 'openplug-translations' ) . ( $link ? ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Change them there', 'openplug-translations' ) . '</a>' : '' ) . '</p></div>';
	}
);
add_action(
	'woocommerce_admin_order_data_after_order_details',
	static function ( $order ) {
		$code = is_shop_on() ? language_of_order( $order ) : '';
		if ( '' !== $code ) {
			/* translators: %s: name of a language. */
			echo '<p class="form-field form-field-wide">' . esc_html( sprintf( __( 'Bought in %s. The emails to the customer are in this language.', 'openplug-translations' ), language_name( $code ) ) ) . '</p>';
		}
	}
);
add_action(
	'woocommerce_before_order_itemmeta',
	static function ( $id, $item ) {
		$name = is_shop_on() && $item instanceof \WC_Order_Item_Product ? name_for_shop( $item ) : '';
		if ( '' !== $name ) {
			/* translators: %s: name of a product. */
			echo '<div>' . esc_html( sprintf( __( 'In your language: %s', 'openplug-translations' ), $name ) ) . '</div>';
		}
	},
	10,
	2
);

/*
 * Actions.
 */

/**
 * The actions of the shop, for an AI.
 *
 * @param array $language Describes a field with a language.
 * @return array[]
 */
function actions_of_shop( array $language ) {
	$state = array(
		'shop-state' => array(
			'label'       => __( 'Shop: what is ready in each language', 'openplug-translations' ),
			'description' => 'Start here for a shop. Says whether its translation is on, which pages of the shop, products, attributes and texts are missing in each language, and what it does not do. Products and pages of the shop are translated with read-pages and write-pages, like every other page; price, stock and SKU always belong to the original. To turn it on or off use change-settings with "shop". It is experimental: tell the person to buy something themselves in each language first.',
			'kind'        => 'read',
			'returns'     => 'on; products (in the main language); own_prices (translated products with old values of their own: see shop-old-prices); languages: by code, pages (name: online, draft, missing, unused), products, texts and attributes (total, done); page_ids; limits.',
			'run'         => __NAMESPACE__ . '\\act_shop_state',
		),
	);
	if ( ! is_shop_on() ) {
		return $state;
	}
	return $state + array(
		'read-shop-texts'      => array(
			'label'       => __( 'Shop: attributes and texts of its settings', 'openplug-translations' ),
			'description' => 'Names of attributes, of their values and of shipping classes, and what the person typed in the settings of the shop: emails, ways to pay and to ship, taxes, checkout. Attributes made by hand for one product are in the texts of that product instead.',
			'kind'        => 'read',
			'capability'  => texts_capability(),
			'input'       => array(
				'language' => $language,
				'show'     => array(
					'type'        => 'string',
					'enum'        => array( 'all', 'missing' ),
					'description' => 'Default: missing.',
				),
				'part'     => array(
					'type'        => 'string',
					'enum'        => array( 'attributes', 'settings' ),
					'description' => 'Without it: both.',
				),
				'page'     => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
			'required'    => array( 'language' ),
			'returns'     => 'texts: key, original, translation; found, page, pages (200 texts each).',
			'run'         => __NAMESPACE__ . '\\act_read_shop_texts',
		),
		'translate-shop-texts' => array(
			'label'       => __( 'Shop: translate attributes and texts', 'openplug-translations' ),
			'told'        => __( 'Texts of the shop translated', 'openplug-translations' ),
			'description' => 'Writes translations of what read-shop-texts gives. Visitors read them at once. Keep signs such as {order_number} and [terms] as they are. An empty translation takes it away.',
			'kind'        => 'change',
			'capability'  => texts_capability(),
			'input'       => array(
				'language'       => $language,
				'texts'          => array(
					'type'     => 'array',
					'minItems' => 1,
					'maxItems' => 500,
					'items'    => array(
						'type'                 => 'object',
						'properties'           => array(
							'key'         => array( 'type' => 'string' ),
							'translation' => array( 'type' => 'string' ),
						),
						'required'             => array( 'key', 'translation' ),
						'additionalProperties' => false,
					),
				),
				'read_by_person' => array(
					'type'        => 'boolean',
					'description' => 'true only when a person has read these translations.',
				),
			),
			'required'    => array( 'language', 'texts' ),
			'returns'     => 'changed (how many), problems, and undo.',
			'run'         => __NAMESPACE__ . '\\act_translate_shop_texts',
		),
		'shop-old-prices'      => array(
			'label'       => __( 'Shop: old prices on translations', 'openplug-translations' ),
			'told'        => __( 'Old prices of the shop corrected', 'openplug-translations' ),
			'description' => 'Translated products that still have a price, a stock or a SKU of their own, from another plugin. They can’t be bought, but can appear twice in lists. "look" only counts them; "put_aside" keeps those values where nothing uses them, "give_back" puts them back. Both do some hundreds at a time: call it again until left is 0.',
			'kind'        => 'change',
			'input'       => array(
				'do' => array(
					'type'        => 'string',
					'enum'        => array( 'look', 'put_aside', 'give_back' ),
					'description' => 'Default: look.',
				),
			),
			'returns'     => 'products (how many were changed), left (how many are still to do), undo.',
			'run'         => __NAMESPACE__ . '\\act_shop_prices',
		),
	);
}

/**
 * Action: how the shop is.
 *
 * @return array
 */
function act_shop_state() {
	$about = array(
		'on'     => is_shop_on(),
		'limits' => limits_of_shop(),
	);
	if ( ! $about['on'] ) {
		return $about;
	}
	$state = state_of_shop();
	return $about + array(
		'products'   => $state['products'],
		'own_prices' => $state['prices'],
		'languages'  => (object) $state['languages'],
		'page_ids'   => array_filter( wp_list_pluck( pages_of_shop(), 'id' ) ),
	);
}

/**
 * Action: attributes and texts of the shop.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_read_shop_texts( array $input ) {
	$code  = $input['language'];
	$known = known_code( $code );
	if ( is_wp_error( $known ) ) {
		return $known;
	}
	$own  = shop_texts_in( $code );
	$list = array();
	foreach ( tell_shop_texts() as $name => $text ) {
		$part = preg_match( '~^(?:attribute |pa_|product_shipping_class )~', $name ) ? 'attributes' : 'settings';
		if ( ( isset( $input['part'] ) && $part !== $input['part'] ) || ( isset( $own[ $name ] ) && ( ! isset( $input['show'] ) || 'all' !== $input['show'] ) ) ) {
			continue;
		}
		$list[] = array(
			'key'         => $name,
			'original'    => $text,
			'translation' => isset( $own[ $name ] ) ? $own[ $name ] : '',
		);
	}
	$page = isset( $input['page'] ) ? (int) $input['page'] : 1;
	return array(
		'texts' => array_slice( $list, 200 * ( $page - 1 ), 200 ),
		'found' => count( $list ),
		'page'  => $page,
		'pages' => (int) ceil( count( $list ) / 200 ),
	);
}

/**
 * Action: writes translations of attributes and texts of the shop.
 *
 * @param array $input Input.
 * @return array|\WP_Error
 */
function act_translate_shop_texts( array $input ) {
	$code  = $input['language'];
	$known = known_code( $code );
	if ( is_wp_error( $known ) ) {
		return $known;
	}
	$texts    = tell_shop_texts();
	$own      = shop_texts_in( $code );
	$undo     = array();
	$problems = array();
	foreach ( $input['texts'] as $one ) {
		$name = $one['key'];
		$was  = isset( $own[ $name ] ) ? $own[ $name ] : '';
		if ( ! isset( $texts[ $name ] ) ) {
			$problems[] = $name . ': there is no such text. Read them again with read-shop-texts.';
			continue;
		}
		if ( $was === $one['translation'] ) {
			continue;
		}
		$row  = (object) array(
			'place'    => 'own',
			'print'    => told_print( SHOP_DOMAIN, $name ),
			'original' => $texts[ $name ],
			'plural'   => '',
		);
		$done = save_string( $row, array( $one['translation'] ), $code, empty( $input['read_by_person'] ) ? 'ai' : '' );
		if ( is_wp_error( $done ) ) {
			$problems[] = $name . ': ' . $done->get_error_message();
			continue;
		}
		$undo[] = array(
			'key'         => $name,
			'translation' => $was,
		);
	}
	if ( $undo ) {
		refresh_string_domains( $code );
		old_copies( 0 );
	}
	return array(
		'changed'  => count( $undo ),
		'problems' => $problems,
		'undo'     => $undo ? array(
			'action' => 'openplug-translations/translate-shop-texts',
			'input'  => array(
				'language'       => $code,
				'texts'          => $undo,
				'read_by_person' => true,
			),
		) : null,
	);
}

/**
 * Action: old prices on translations.
 *
 * @param array $input Input.
 * @return array
 */
function act_shop_prices( array $input ) {
	$do = isset( $input['do'] ) ? $input['do'] : 'look';
	if ( 'look' === $do ) {
		return array(
			'products' => 0,
			'left'     => products_with_price(),
			'undo'     => null,
		);
	}
	$aside = 'put_aside' === $do;
	$done  = $aside ? set_aside() : array(
		'products' => give_back(),
		'left'     => (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->postmeta} WHERE meta_key = %s", SHOP_WAS ) ), // phpcs:ignore WordPress.DB -- When somebody asks to go back.
	);
	return $done + array(
		'undo' => $done['products'] ? array(
			'action' => 'openplug-translations/shop-old-prices',
			'input'  => array( 'do' => $aside ? 'give_back' : 'put_aside' ),
		) : null,
	);
}

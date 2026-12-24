<?php
/**
 * The shop in more languages: one product, one stock, one price.
 *
 * How it works, and why. The translation of a product is a page that holds words only: name, texts, address, categories.
 * It has no price, no stock, no SKU and no variations of its own. Whatever the shop does (cart, stock, coupons, orders,
 * reports), it does with the original product; on a visit in another language we only change the words on the way out.
 *
 * The other way is a whole copy of each product, kept equal to the original. We looked at it and left it out:
 * - two orders in the same second lower two different stocks before the copies meet again, and the last piece is sold twice;
 * - a price written in the database by an import or by another plugin reaches one copy only;
 * - the same SKU can't be on two products, and searches by SKU, price filters, feeds and reports count each copy;
 * - if this plugin stops, the copies go on selling by themselves.
 * With one product none of this can happen. If this plugin stops, a translation has no price, so nobody can buy it.
 *
 * What it costs: on translated visits, lists of products are asked in the main language and their words are changed right
 * after, all together. Visits in the main language do what they did before.
 *
 * This file is loaded at every visit, so it only starts the others: shop-visits.php when there is a shop and the setting
 * is on, shop-admin.php for the dashboard.
 *
 * @package OpenPlug\Translations
 */

namespace OpenPlug\Translations;

defined( 'ABSPATH' ) || exit;

/**
 * Whether the site has a shop.
 *
 * @return bool
 */
function has_shop() {
	return class_exists( 'WooCommerce', false );
}

/**
 * Whether the shop is translated on this visit: there is one, and somebody said so in Settings. When the setting has just
 * changed, it counts from the next request.
 *
 * @return bool
 */
function is_shop_on() {
	return (int) settings()->get( 'shop' ) && function_exists( __NAMESPACE__ . '\\sold_product' ) && is_active();
}

/**
 * The page of the shop, when the list of all the products is being shown. It has a version for each language as the
 * other pages have, and head.php asks for it.
 *
 * @return int Its number in the main language, or 0.
 */
function shown_shop_page() {
	return is_post_type_archive( 'product' ) && ! is_search() && is_shop_on() ? max( 0, (int) get_option( 'woocommerce_shop_page_id' ) ) : 0;
}

/**
 * Settings of the shop.
 *
 * @return array[]
 */
function shop_sections() {
	return has_shop() ? sections_of_shop() : array();
}

/**
 * The actions of the shop.
 *
 * @param array $language See abilities.php.
 * @return array[]
 */
function shop_actions( array $language ) {
	return has_shop() && is_active() ? actions_of_shop( $language ) : array();
}

add_action(
	'before_woocommerce_init',
	static function () {
		$class = 'Automattic\WooCommerce\Utilities\FeaturesUtil';
		if ( class_exists( $class ) ) {
			$file = dirname( __DIR__ ) . '/openplug-translations.php';
			$class::declare_compatibility( 'custom_order_tables', $file, true );
			$class::declare_compatibility( 'cart_checkout_blocks', $file, true );
		}
	}
);
add_action(
	'plugins_loaded', // The shop is loaded after us.
	static function () {
		if ( (int) settings()->get( 'shop' ) && has_shop() && is_active() ) {
			require_once __DIR__ . '/shop-visits.php';
		}
	},
	5
);
add_action(
	'update_option_openplug_translations',
	static function ( $old, $new ) {
		if ( empty( $old['shop'] ) !== empty( $new['shop'] ) ) {
			load_admin(); // Whoever changes it, also without the dashboard.
			shop_switched( ! empty( $new['shop'] ) );
		}
	},
	10,
	2
);

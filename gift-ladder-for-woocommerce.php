<?php
/**
 * Plugin Name: Gift Ladder for WooCommerce
 * Description: Show customers a live cart progress bar that automatically unlocks free gifts as their order total climbs through one or more spending tiers.
 * Version: 1.0.13
 * Author: Vancouver Built with Love
 * Author URI: https://vancouverbuilt.onrender.com/
 * Text Domain: gift-ladder-for-woocommerce
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 6.0
 * WC tested up to: 9.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package GiftLadderForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FGBFW_VERSION', '1.0.13' );
define( 'FGBFW_PLUGIN_FILE', __FILE__ );
define( 'FGBFW_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FGBFW_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declares WooCommerce feature compatibility.
 */
function fgbfw_declare_woocommerce_compatibility() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'fgbfw_declare_woocommerce_compatibility' );

/**
 * Shows an admin notice when WooCommerce is not active.
 */
function fgbfw_woocommerce_missing_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Gift Ladder for WooCommerce requires WooCommerce to be installed and active.', 'gift-ladder-for-woocommerce' );
	echo '</p></div>';
}

/**
 * Gets a readable product name, including variation attributes when applicable.
 *
 * @param WC_Product $product Product object.
 * @return string
 */
function fgbfw_get_product_display_name( $product ) {
	if ( ! $product ) {
		return '';
	}

	$name = $product->get_name();

	if ( $product->is_type( 'variation' ) ) {
		$variation = wc_get_formatted_variation( $product, true, false, true );

		if ( $variation ) {
			$name = sprintf(
				/* translators: 1: product name, 2: variation attributes */
				__( '%1$s - %2$s', 'gift-ladder-for-woocommerce' ),
				$name,
				$variation
			);
		}
	}

	return wp_strip_all_tags( $name );
}

/**
 * Checks if the configured free gift is already in the cart.
 *
 * @param int $gift_id Product or variation ID.
 * @return bool
 */
function fgbfw_cart_has_free_gift( $gift_id = 0 ) {
	if ( ! WC()->cart ) {
		return false;
	}

	foreach ( WC()->cart->get_cart() as $cart_item ) {
		if ( empty( $cart_item['fgbfw_free_gift'] ) ) {
			continue;
		}

		if ( ! $gift_id ) {
			return true;
		}

		$item_gift_id = isset( $cart_item['fgbfw_gift_id'] ) ? (int) $cart_item['fgbfw_gift_id'] : 0;
		$variation_id = isset( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0;
		$product_id = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;

		if ( $item_gift_id === $gift_id || $variation_id === $gift_id || $product_id === $gift_id ) {
			return true;
		}
	}

	return false;
}

/**
 * Boots the plugin after all plugins have loaded.
 */
function fgbfw_boot() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'fgbfw_woocommerce_missing_notice' );
		return;
	}

	require_once FGBFW_PLUGIN_DIR . 'includes/class-admin.php';
	require_once FGBFW_PLUGIN_DIR . 'includes/class-cart.php';
	require_once FGBFW_PLUGIN_DIR . 'includes/class-bar.php';

	new FGBFW_Admin();
	new FGBFW_Cart();
	new FGBFW_Bar();
}
add_action( 'plugins_loaded', 'fgbfw_boot' );

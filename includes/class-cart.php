<?php
/**
 * Cart gift automation.
 *
 * @package FreeGiftBarForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds, removes, and prices the free gift cart item.
 */
class FGBFW_Cart {
	const GIFT_CART_ITEM_KEY = 'fgbfw_free_gift';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'sync_free_gift' ), 20, 0 );
		add_action( 'wp_loaded', array( $this, 'sync_free_gift' ), 20, 0 );
		add_action( 'woocommerce_before_cart', array( $this, 'sync_free_gift' ), 1, 0 );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'sync_free_gift' ), 1, 0 );
		add_action( 'woocommerce_before_mini_cart', array( $this, 'sync_free_gift' ), 1, 0 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'sync_free_gift' ), 1, 0 );
		add_action( 'woocommerce_add_to_cart', array( $this, 'sync_free_gift' ), 20, 0 );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( $this, 'sync_free_gift' ), 20, 0 );
		add_action( 'woocommerce_cart_item_removed', array( $this, 'sync_free_gift' ), 20, 0 );
		add_action( 'woocommerce_cart_item_restored', array( $this, 'sync_free_gift' ), 20, 0 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'sync_free_gift' ), 5 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'force_gift_price' ), 30 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'allow_gift_add_to_cart' ), 999, 6 );
		add_filter( 'woocommerce_add_cart_item', array( $this, 'prepare_gift_cart_item' ), 20, 2 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'prepare_gift_cart_item_from_session' ), 20, 3 );
		add_filter( 'woocommerce_cart_item_quantity', array( $this, 'lock_gift_quantity_display' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_remove_link', array( $this, 'hide_gift_remove_link' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_class', array( $this, 'add_gift_cart_item_class' ), 10, 3 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'show_gift_cart_item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'add_order_item_meta' ), 10, 4 );
		add_filter( 'woocommerce_product_is_in_stock', array( $this, 'force_gift_in_stock' ), 999, 2 );
		add_filter( 'woocommerce_product_backorders_allowed', array( $this, 'allow_gift_backorders' ), 999, 3 );
		add_filter( 'woocommerce_product_has_enough_stock', array( $this, 'gift_has_enough_stock' ), 999, 3 );
		add_filter( 'woocommerce_product_get_stock_status', array( $this, 'force_gift_stock_status' ), 999, 2 );
		add_filter( 'woocommerce_product_variation_get_stock_status', array( $this, 'force_gift_stock_status' ), 999, 2 );
		add_filter( 'woocommerce_product_get_manage_stock', array( $this, 'disable_gift_stock_management' ), 999, 2 );
		add_filter( 'woocommerce_product_variation_get_manage_stock', array( $this, 'disable_gift_stock_management' ), 999, 2 );
	}

	/**
	 * Gets plugin settings.
	 *
	 * @return array
	 */
	private function get_settings() {
		return FGBFW_Admin::get_settings();
	}

	/**
	 * Determines if the cart automation can run.
	 *
	 * @param array $settings Plugin settings.
	 * @return bool
	 */
	private function can_run( $settings ) {
		return 'yes' === $settings['enabled']
			&& WC()->cart
			&& ! empty( FGBFW_Admin::get_tiers() );
	}

	/**
	 * Keeps the gifts in sync with the current cart subtotal across all tiers.
	 */
	public function sync_free_gift() {
		static $syncing = false;

		if ( $syncing ) {
			return;
		}

		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		$syncing  = true;
		$settings = $this->get_settings();

		if ( ! $this->can_run( $settings ) ) {
			$changed = $this->remove_existing_gifts();
			$this->refresh_cart_after_change( $changed );
			$syncing = false;
			return;
		}

		$desired = $this->get_desired_gift_ids();
		$changed = $this->reconcile_gifts( $desired );

		$this->refresh_cart_after_change( $changed );
		$syncing = false;
	}

	/**
	 * Builds the set of gift product IDs that should currently be in the cart.
	 *
	 * @return int[] Unique gift product/variation IDs.
	 */
	private function get_desired_gift_ids() {
		$tiers    = FGBFW_Admin::get_tiers();
		$stacking = FGBFW_Admin::get_stacking();
		$subtotal = $this->get_qualifying_subtotal();
		$qualified = array();

		foreach ( $tiers as $tier ) {
			if ( $subtotal >= (float) $tier['threshold'] ) {
				$qualified[] = absint( $tier['gift_product_id'] );
			}
		}

		if ( empty( $qualified ) ) {
			return array();
		}

		// Tiers are sorted ascending, so the last qualified entry is the highest tier.
		if ( 'highest' === $stacking ) {
			return array( (int) end( $qualified ) );
		}

		return array_values( array_unique( $qualified ) );
	}

	/**
	 * Adds missing gifts and removes gifts that are no longer desired.
	 *
	 * @param int[] $desired_ids Gift product/variation IDs that should be present.
	 * @return bool Whether the cart changed.
	 */
	private function reconcile_gifts( $desired_ids ) {
		$changed = false;

		// Remove plugin gifts that are no longer in the desired set.
		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( ! $this->is_gift_cart_item( $cart_item ) ) {
				continue;
			}

			$item_gift_id = isset( $cart_item['fgbfw_gift_id'] ) ? (int) $cart_item['fgbfw_gift_id'] : 0;

			if ( ! in_array( $item_gift_id, $desired_ids, true ) ) {
				WC()->cart->remove_cart_item( $cart_item_key );
				$changed = true;
			}
		}

		// Add desired gifts that are not yet present.
		foreach ( $desired_ids as $gift_id ) {
			if ( $this->find_gift_cart_key( $gift_id ) || ! $this->is_valid_gift_product( $gift_id ) ) {
				continue;
			}

			$cart_args = $this->get_add_to_cart_args( $gift_id );
			$added_key = $this->add_gift_to_cart( $gift_id, $cart_args );
			$changed   = $changed || (bool) $added_key;
		}

		return $changed;
	}

	/**
	 * Forces the gift line price to zero.
	 */
	public function force_gift_price() {
		if ( ! WC()->cart ) {
			return;
		}

		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( $this->is_gift_cart_item( $cart_item ) && isset( $cart_item['data'] ) ) {
				$cart_item = $this->prepare_gift_cart_item( $cart_item, $cart_item_key );
				WC()->cart->cart_contents[ $cart_item_key ] = $cart_item;
			}
		}
	}

	/**
	 * Allows the configured gift product to be added by this plugin.
	 *
	 * @param bool  $passed Whether add-to-cart validation passed.
	 * @param int   $product_id Product ID.
	 * @param int   $quantity Quantity.
	 * @param int   $variation_id Variation ID.
	 * @param array $variation Variation data.
	 * @param array $cart_item_data Cart item data.
	 * @return bool
	 */
	public function allow_gift_add_to_cart( $passed, $product_id, $quantity, $variation_id = 0, $variation = array(), $cart_item_data = array() ) {
		if ( ! empty( $cart_item_data[ self::GIFT_CART_ITEM_KEY ] ) && $this->product_matches_configured_gift( $variation_id ? $variation_id : $product_id ) ) {
			return true;
		}

		return $passed;
	}

	/**
	 * Prepares a plugin-added gift cart item for pricing and checkout validation.
	 *
	 * @param array  $cart_item Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return array
	 */
	public function prepare_gift_cart_item( $cart_item, $cart_item_key = '' ) {
		if ( ! $this->is_gift_cart_item( $cart_item ) || empty( $cart_item['data'] ) ) {
			return $cart_item;
		}

		$cart_item['quantity'] = 1;
		$cart_item['data'] = $this->prepare_gift_product_object( $cart_item['data'] );

		return $cart_item;
	}

	/**
	 * Prepares a plugin-added gift cart item after WooCommerce loads it from session.
	 *
	 * @param array  $cart_item Session cart item.
	 * @param array  $values Raw session values.
	 * @param string $cart_item_key Cart item key.
	 * @return array
	 */
	public function prepare_gift_cart_item_from_session( $cart_item, $values, $cart_item_key ) {
		return $this->prepare_gift_cart_item( $cart_item, $cart_item_key );
	}

	/**
	 * Replaces quantity controls with a fixed quantity for the gift.
	 *
	 * @param string $product_quantity Quantity markup.
	 * @param string $cart_item_key Cart item key.
	 * @param array  $cart_item Cart item data.
	 * @return string
	 */
	public function lock_gift_quantity_display( $product_quantity, $cart_item_key, $cart_item ) {
		if ( $this->is_gift_cart_item( $cart_item ) ) {
			return '<span class="fgbfw-gift-quantity">1</span>';
		}

		return $product_quantity;
	}

	/**
	 * Prevents customers from removing the automatic gift while qualified.
	 *
	 * @param string $remove_link Remove link markup.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public function hide_gift_remove_link( $remove_link, $cart_item_key ) {
		$cart_item = WC()->cart ? WC()->cart->get_cart_item( $cart_item_key ) : null;

		if ( $cart_item && $this->is_gift_cart_item( $cart_item ) ) {
			return '';
		}

		return $remove_link;
	}

	/**
	 * Adds a CSS class to the gift cart row for themes and block/cart styling.
	 *
	 * @param string $class Existing cart item class.
	 * @param array  $cart_item Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public function add_gift_cart_item_class( $class, $cart_item, $cart_item_key ) {
		if ( $this->is_gift_cart_item( $cart_item ) ) {
			$class .= ' fgbfw-free-gift-cart-item';
		}

		return $class;
	}

	/**
	 * Adds a visible gift note below the cart item name.
	 *
	 * @param array $item_data Existing cart item data.
	 * @param array $cart_item Cart item data.
	 * @return array
	 */
	public function show_gift_cart_item_data( $item_data, $cart_item ) {
		if ( $this->is_gift_cart_item( $cart_item ) ) {
			$item_data[] = array(
				'key'   => __( 'Free gift', 'free-gift-bar-for-woocommerce' ),
				'value' => __( 'Yes', 'free-gift-bar-for-woocommerce' ),
			);
		}

		return $item_data;
	}

	/**
	 * Adds gift metadata to the WooCommerce order line item.
	 *
	 * @param WC_Order_Item_Product $item Order item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values Cart item values.
	 * @param WC_Order              $order Order object.
	 */
	public function add_order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( ! $this->is_gift_cart_item( $values ) ) {
			return;
		}

		$item->set_subtotal( 0 );
		$item->set_total( 0 );
		$item->add_meta_data( '_fgbfw_free_gift', 'yes', true );
		$item->add_meta_data( __( 'Free gift', 'free-gift-bar-for-woocommerce' ), __( 'Yes', 'free-gift-bar-for-woocommerce' ), true );
	}

	/**
	 * Forces the configured gift to be treated as in stock.
	 *
	 * @param bool       $is_in_stock Stock state.
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	public function force_gift_in_stock( $is_in_stock, $product ) {
		return $this->is_configured_gift_product( $product ) ? true : $is_in_stock;
	}

	/**
	 * Allows backorders for the configured gift during validation.
	 *
	 * @param bool       $allowed Whether backorders are allowed.
	 * @param int        $product_id Product ID.
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	public function allow_gift_backorders( $allowed, $product_id, $product ) {
		return $this->is_configured_gift_product( $product ) ? true : $allowed;
	}

	/**
	 * Forces the configured gift to pass enough-stock checks.
	 *
	 * @param bool       $has_enough_stock Whether enough stock exists.
	 * @param WC_Product $product Product object.
	 * @param int        $quantity Requested quantity.
	 * @return bool
	 */
	public function gift_has_enough_stock( $has_enough_stock, $product, $quantity ) {
		return $this->is_configured_gift_product( $product ) ? true : $has_enough_stock;
	}

	/**
	 * Forces the configured gift stock status to instock.
	 *
	 * @param string     $stock_status Stock status.
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	public function force_gift_stock_status( $stock_status, $product ) {
		return $this->is_configured_gift_product( $product ) ? 'instock' : $stock_status;
	}

	/**
	 * Disables stock management for the configured gift in cart validation.
	 *
	 * @param bool       $manage_stock Whether stock is managed.
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	public function disable_gift_stock_management( $manage_stock, $product ) {
		return $this->is_configured_gift_product( $product ) ? false : $manage_stock;
	}

	/**
	 * Gets the subtotal used for threshold checks, excluding the free gift.
	 *
	 * @return float
	 */
	public function get_qualifying_subtotal() {
		if ( ! WC()->cart ) {
			return 0;
		}

		$subtotal = 0;

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( $this->is_gift_cart_item( $cart_item ) || empty( $cart_item['data'] ) ) {
				continue;
			}

			$quantity = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
			$subtotal += (float) $cart_item['data']->get_price() * $quantity;
		}

		return $subtotal;
	}

	/**
	 * Checks whether a cart item is this plugin's free gift.
	 *
	 * @param array $cart_item Cart item data.
	 * @return bool
	 */
	private function is_gift_cart_item( $cart_item ) {
		return ! empty( $cart_item[ self::GIFT_CART_ITEM_KEY ] );
	}

	/**
	 * Finds the current free gift cart key.
	 *
	 * @param int $gift_id Product or variation ID.
	 * @return string
	 */
	private function find_gift_cart_key( $gift_id ) {
		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( $this->is_gift_cart_item( $cart_item ) && $this->cart_item_matches_gift( $cart_item, $gift_id ) ) {
				return $cart_item_key;
			}
		}

		return '';
	}

	/**
	 * Removes all plugin-added gifts.
	 */
	private function remove_existing_gifts() {
		if ( ! WC()->cart ) {
			return false;
		}

		$removed = false;

		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( $this->is_gift_cart_item( $cart_item ) ) {
				WC()->cart->remove_cart_item( $cart_item_key );
				$removed = true;
			}
		}

		return $removed;
	}

	/**
	 * Checks whether a cart item matches the configured gift ID.
	 *
	 * @param array $cart_item Cart item data.
	 * @param int   $gift_id Product or variation ID.
	 * @return bool
	 */
	private function cart_item_matches_gift( $cart_item, $gift_id ) {
		if ( isset( $cart_item['fgbfw_gift_id'] ) && (int) $cart_item['fgbfw_gift_id'] === $gift_id ) {
			return true;
		}

		$variation_id = isset( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0;
		$product_id   = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;

		return $variation_id > 0 ? $variation_id === $gift_id : $product_id === $gift_id;
	}

	/**
	 * Gets the correct WooCommerce add-to-cart arguments for products or variations.
	 *
	 * @param int $gift_id Product or variation ID.
	 * @return array
	 */
	private function get_add_to_cart_args( $gift_id ) {
		$product = wc_get_product( $gift_id );

		if ( $product && $product->is_type( 'variation' ) ) {
			return array(
				'product_id'   => $product->get_parent_id(),
				'variation_id' => $product->get_id(),
				'variation'    => $product->get_variation_attributes(),
			);
		}

		return array(
			'product_id'   => $gift_id,
			'variation_id' => 0,
			'variation'    => array(),
		);
	}

	/**
	 * Adds the configured gift to the cart.
	 *
	 * @param int   $gift_id Product or variation ID.
	 * @param array $cart_args Add-to-cart arguments.
	 * @return string|false
	 */
	private function add_gift_to_cart( $gift_id, $cart_args ) {
		$cart_item_data = array(
			self::GIFT_CART_ITEM_KEY => true,
			'fgbfw_gift_id'          => $gift_id,
		);

		return $this->insert_gift_cart_item( $cart_args, $cart_item_data );
	}

	/**
	 * Directly inserts the gift line when validation hooks block add_to_cart().
	 *
	 * @param array $cart_args Add-to-cart arguments.
	 * @param array $cart_item_data Cart item data.
	 * @return string|false
	 */
	private function insert_gift_cart_item( $cart_args, $cart_item_data ) {
		$product_id   = absint( $cart_args['product_id'] );
		$variation_id = absint( $cart_args['variation_id'] );
		$product      = wc_get_product( $variation_id ? $variation_id : $product_id );

		if ( ! $product || ! WC()->cart ) {
			return false;
		}

		$product = $this->prepare_gift_product_object( $product );

		$cart_id       = WC()->cart->generate_cart_id( $product_id, $variation_id, $cart_args['variation'], $cart_item_data );
		$cart_item_key = WC()->cart->find_product_in_cart( $cart_id );

		if ( $cart_item_key ) {
			WC()->cart->set_quantity( $cart_item_key, 1, false );
			return $cart_item_key;
		}

		$cart_item_key = $cart_id;
		$cart_item = array_merge(
			$cart_item_data,
			array(
				'key'          => $cart_item_key,
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'variation'    => $cart_args['variation'],
				'quantity'     => 1,
				'data'         => $product,
				'data_hash'    => wc_get_cart_item_data_hash( $product ),
			)
		);

		// Intentionally fire WooCommerce's own cart-item filter so the manually
		// inserted gift line is processed exactly like a normal add-to-cart by
		// WooCommerce and other extensions.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Re-using WooCommerce core filter by design.
		WC()->cart->cart_contents[ $cart_item_key ] = apply_filters( 'woocommerce_add_cart_item', $cart_item, $cart_item_key );

		return $cart_item_key;
	}

	/**
	 * Prepares the gift product object for the cart without saving product changes.
	 *
	 * @param WC_Product $product Product object.
	 * @return WC_Product
	 */
	private function prepare_gift_product_object( $product ) {
		$product->set_price( 0 );

		if ( method_exists( $product, 'set_stock_status' ) ) {
			$product->set_stock_status( 'instock' );
		}

		if ( method_exists( $product, 'set_manage_stock' ) ) {
			$product->set_manage_stock( false );
		}

		if ( method_exists( $product, 'set_backorders' ) ) {
			$product->set_backorders( 'yes' );
		}

		if ( method_exists( $product, 'set_sold_individually' ) ) {
			$product->set_sold_individually( false );
		}

		return $product;
	}

	/**
	 * Checks if the configured product can be added.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return bool
	 */
	private function is_valid_gift_product( $product_id ) {
		$product = wc_get_product( $product_id );

		return $product && 'trash' !== $product->get_status();
	}

	/**
	 * Checks if a product object is the configured gift.
	 *
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	private function is_configured_gift_product( $product ) {
		if ( ! $product ) {
			return false;
		}

		return $this->product_matches_configured_gift( $product->get_id() );
	}

	/**
	 * Checks if a product or variation ID matches any configured tier gift.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return bool
	 */
	private function product_matches_configured_gift( $product_id ) {
		$product_id = absint( $product_id );

		if ( ! $product_id ) {
			return false;
		}

		$gift_ids = array();

		foreach ( FGBFW_Admin::get_tiers() as $tier ) {
			$gift_ids[] = absint( $tier['gift_product_id'] );
		}

		if ( empty( $gift_ids ) ) {
			return false;
		}

		if ( in_array( $product_id, $gift_ids, true ) ) {
			return true;
		}

		// Allow the parent variable product to match its configured variation gift.
		$product = wc_get_product( $product_id );

		return $product && $product->is_type( 'variation' ) && in_array( (int) $product->get_parent_id(), $gift_ids, true );
	}

	/**
	 * Persists and recalculates the cart after adding or removing the gift.
	 *
	 * @param bool $changed Whether the cart changed.
	 */
	private function refresh_cart_after_change( $changed ) {
		if ( ! $changed || ! WC()->cart ) {
			return;
		}

		if ( ! doing_action( 'woocommerce_before_calculate_totals' ) ) {
			WC()->cart->calculate_totals();
		}

		WC()->cart->set_session();
	}
}

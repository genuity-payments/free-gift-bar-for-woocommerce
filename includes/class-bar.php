<?php
/**
 * Frontend progress bar.
 *
 * @package FreeGiftBarForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Displays the gift progress bar.
 */
class FGBFW_Bar {
	/**
	 * Whether the automatic bar has already been printed.
	 *
	 * @var bool
	 */
	private $rendered_automatically = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'woocommerce_before_cart', array( $this, 'display_on_cart' ) );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'display_on_checkout' ) );
		add_action( 'wp_footer', array( $this, 'display_sitewide' ), 5 );
		add_shortcode( 'free_gift_bar', array( $this, 'render_shortcode' ) );
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'cart_fragment' ) );
	}

	/**
	 * Enqueues frontend assets.
	 */
	public function enqueue_assets() {
		if ( ! $this->should_enqueue() ) {
			return;
		}

		wp_enqueue_style(
			'fgbfw-frontend',
			FGBFW_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			FGBFW_VERSION
		);

		wp_enqueue_script(
			'fgbfw-frontend',
			FGBFW_PLUGIN_URL . 'assets/js/frontend.js',
			array( 'jquery' ),
			FGBFW_VERSION,
			true
		);

		wp_localize_script(
			'fgbfw-frontend',
			'FGBFW_PLACEMENT',
			array(
				/**
				 * Optional CSS selector to anchor the sitewide bar to. When empty,
				 * the bar is placed immediately below the theme header.
				 *
				 * @param string $selector CSS selector.
				 */
				'anchorSelector' => (string) apply_filters( 'fgbfw_bar_anchor_selector', '' ),
				/**
				 * How to place the bar relative to the anchor selector:
				 * 'after' (default), 'before', 'prepend', or 'append'.
				 *
				 * @param string $position Placement position.
				 */
				'position'       => (string) apply_filters( 'fgbfw_bar_anchor_position', 'after' ),
			)
		);
	}

	/**
	 * Displays the bar on the cart page.
	 */
	public function display_on_cart() {
		$settings = FGBFW_Admin::get_settings();

		if ( 'yes' === $settings['display_cart'] ) {
			$this->display_automatic_bar( 'cart' );
		}
	}

	/**
	 * Displays the bar on the checkout page.
	 */
	public function display_on_checkout() {
		$settings = FGBFW_Admin::get_settings();

		if ( 'yes' === $settings['display_checkout'] ) {
			$this->display_automatic_bar( 'checkout' );
		}
	}

	/**
	 * Shortcode callback.
	 *
	 * @return string
	 */
	public function render_shortcode() {
		return $this->get_bar_html();
	}

	/**
	 * Provides the bar markup as a WooCommerce cart fragment so it refreshes
	 * live on add-to-cart and cart updates, and recovers from page caching.
	 *
	 * @param array $fragments Existing fragments.
	 * @return array
	 */
	public function cart_fragment( $fragments ) {
		$fragments['div.fgbfw-bar-fragment'] = '<div class="fgbfw-bar-fragment">' . $this->get_bar_inner_html() . '</div>';

		return $fragments;
	}

	/**
	 * Decides whether assets are useful on this request.
	 *
	 * @return bool
	 */
	private function should_enqueue() {
		$settings = FGBFW_Admin::get_settings();

		return 'yes' === $settings['enabled'] && ! empty( FGBFW_Admin::get_tiers() );
	}

	/**
	 * Displays the bar sitewide near the top of the page.
	 */
	public function display_sitewide() {
		$this->display_automatic_bar( 'sitewide fgbfw-bar--pending' );
	}

	/**
	 * Displays the automatic bar once per request.
	 *
	 * @param string $context Optional context class.
	 */
	private function display_automatic_bar( $context = '' ) {
		if ( $this->rendered_automatically ) {
			return;
		}

		$html = $this->get_bar_html( $context );

		if ( ! $html ) {
			return;
		}

		$this->rendered_automatically = true;
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Wraps the bar in a placement root and a refreshable fragment node.
	 *
	 * @param string $context Optional context class for the placement root.
	 * @return string
	 */
	private function get_bar_html( $context = '' ) {
		$inner = $this->get_bar_inner_html();

		if ( '' === $inner ) {
			return '';
		}

		return sprintf(
			'<div class="fgbfw-bar-root %s"><div class="fgbfw-bar-fragment">%s</div></div>',
			esc_attr( $context ),
			$inner // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts below.
		);
	}

	/**
	 * Builds the inner progress bar markup (the part refreshed as a fragment).
	 *
	 * @return string
	 */
	private function get_bar_inner_html() {
		$settings = FGBFW_Admin::get_settings();
		$tiers    = FGBFW_Admin::get_tiers();

		if ( 'yes' !== $settings['enabled'] || empty( $tiers ) ) {
			return '';
		}

		$subtotal       = $this->get_qualifying_subtotal();
		$total_tiers    = count( $tiers );
		$top_threshold  = (float) $tiers[ $total_tiers - 1 ]['threshold'];
		$unlocked_count = 0;
		$next_tier      = null;

		foreach ( $tiers as $tier ) {
			if ( $subtotal >= (float) $tier['threshold'] ) {
				$unlocked_count++;
				continue;
			}

			if ( null === $next_tier ) {
				$next_tier = $tier;
			}
		}

		$all_unlocked = ( $unlocked_count === $total_tiers );
		$overall      = $top_threshold > 0 ? min( 100, max( 0, ( $subtotal / $top_threshold ) * 100 ) ) : 0;
		$bar_color    = $all_unlocked ? $settings['success_bar_color'] : $settings['bar_color'];

		$message = $this->build_message( $tiers, $next_tier, $unlocked_count, $total_tiers, $subtotal );

		if ( '' === $message ) {
			return '';
		}

		$markers = '';

		foreach ( $tiers as $tier ) {
			$threshold   = (float) $tier['threshold'];
			$position    = $top_threshold > 0 ? min( 100, ( $threshold / $top_threshold ) * 100 ) : 100;
			$is_unlocked = $subtotal >= $threshold;

			$markers .= sprintf(
				'<span class="fgbfw-bar__marker%1$s" style="left:%2$s%%;"><span class="fgbfw-bar__marker-dot"></span><span class="fgbfw-bar__marker-label">%3$s</span></span>',
				$is_unlocked ? ' is-unlocked' : '',
				esc_attr( $position ),
				wp_kses_post( wc_price( $threshold ) )
			);
		}

		ob_start();
		?>
		<div class="fgbfw-bar <?php echo $all_unlocked ? 'fgbfw-bar--unlocked' : ''; ?>" role="status" aria-live="polite">
			<div class="fgbfw-bar__content">
				<img class="fgbfw-bar__icon" src="<?php echo esc_url( FGBFW_PLUGIN_URL . 'assets/img/gift-box.svg' ); ?>" alt="" aria-hidden="true">
				<div class="fgbfw-bar__body">
					<div class="fgbfw-bar__message"><?php echo wp_kses_post( $message ); ?></div>
					<div class="fgbfw-bar__progress">
						<div class="fgbfw-bar__track">
							<div class="fgbfw-bar__fill" style="width: <?php echo esc_attr( $overall ); ?>%; background-color: <?php echo esc_attr( $bar_color ); ?>;"></div>
						</div>
						<div class="fgbfw-bar__markers"><?php echo $markers; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></div>
					</div>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Builds the contextual progress message.
	 *
	 * @param array      $tiers          All configured tiers.
	 * @param array|null $next_tier      The next tier to unlock, or null when all are unlocked.
	 * @param int        $unlocked_count Number of unlocked tiers.
	 * @param int        $total_tiers    Total tier count.
	 * @param float      $subtotal       Qualifying subtotal.
	 * @return string
	 */
	private function build_message( $tiers, $next_tier, $unlocked_count, $total_tiers, $subtotal ) {
		if ( $next_tier ) {
			$next_product = wc_get_product( absint( $next_tier['gift_product_id'] ) );

			if ( ! $next_product ) {
				return '';
			}

			$remaining = max( 0, (float) $next_tier['threshold'] - $subtotal );
			$gift_link = $this->gift_link( $next_product );

			if ( $unlocked_count > 0 ) {
				return sprintf(
					/* translators: 1: unlocked count, 2: total tiers, 3: remaining amount, 4: linked gift product name */
					__( '%1$d of %2$d gifts unlocked — spend %3$s more to unlock: %4$s', 'free-gift-bar-for-woocommerce' ),
					$unlocked_count,
					$total_tiers,
					wc_price( $remaining ),
					$gift_link
				);
			}

			return sprintf(
				/* translators: 1: remaining amount, 2: linked gift product name */
				__( 'Spend %1$s more to unlock your free gift: %2$s', 'free-gift-bar-for-woocommerce' ),
				wc_price( $remaining ),
				$gift_link
			);
		}

		if ( $total_tiers > 1 ) {
			return sprintf(
				/* translators: %d: total number of gifts unlocked */
				__( 'Congrats — you have unlocked all %d free gifts!', 'free-gift-bar-for-woocommerce' ),
				$total_tiers
			);
		}

		$top_product = wc_get_product( absint( $tiers[0]['gift_product_id'] ) );

		return sprintf(
			/* translators: %s: linked gift product name */
			__( 'Congrats — your free gift has been added: %s', 'free-gift-bar-for-woocommerce' ),
			$top_product ? $this->gift_link( $top_product ) : ''
		);
	}

	/**
	 * Builds a linked gift product name.
	 *
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	private function gift_link( $product ) {
		return sprintf(
			'<a class="fgbfw-bar__gift-link" href="%1$s">%2$s</a>',
			esc_url( $product->get_permalink() ),
			esc_html( fgbfw_get_product_display_name( $product ) )
		);
	}

	/**
	 * Gets qualifying subtotal using the cart helper when available.
	 *
	 * @return float
	 */
	private function get_qualifying_subtotal() {
		if ( ! WC()->cart ) {
			return 0;
		}

		$subtotal = 0;

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( ! empty( $cart_item[ FGBFW_Cart::GIFT_CART_ITEM_KEY ] ) || empty( $cart_item['data'] ) ) {
				continue;
			}

			$quantity  = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
			$subtotal += (float) $cart_item['data']->get_price() * $quantity;
		}

		return $subtotal;
	}
}

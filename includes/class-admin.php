<?php
/**
 * Admin settings page.
 *
 * @package FreeGiftBarForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the WooCommerce admin settings page.
 */
class FGBFW_Admin {
	const OPTION_KEY = 'fgbfw_settings';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FGBFW_PLUGIN_FILE ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'           => 'no',
			'tiers'             => array(),
			'gift_stacking'     => 'cumulative',
			'threshold'         => '', // Legacy single-gift threshold, kept for migration.
			'gift_product_id'   => '', // Legacy single-gift product, kept for migration.
			'bar_color'         => '#2271b1',
			'success_bar_color' => '#00a32a',
			'display_cart'      => 'yes',
			'display_checkout'  => 'yes',
		);
	}

	/**
	 * Gets merged settings.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$settings = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, self::defaults() );
	}

	/**
	 * Gets the configured gift tiers, normalized and sorted by threshold ascending.
	 *
	 * Falls back to the legacy single threshold/gift settings when no tiers are
	 * configured yet, so existing installs keep working without reconfiguration.
	 *
	 * @return array List of array( 'threshold' => float, 'gift_product_id' => int ).
	 */
	public static function get_tiers() {
		$settings = self::get_settings();
		$raw      = isset( $settings['tiers'] ) && is_array( $settings['tiers'] ) ? $settings['tiers'] : array();
		$tiers    = array();

		foreach ( $raw as $tier ) {
			$threshold = isset( $tier['threshold'] ) ? (float) $tier['threshold'] : 0;
			$gift_id   = isset( $tier['gift_product_id'] ) ? absint( $tier['gift_product_id'] ) : 0;

			if ( $threshold > 0 && $gift_id ) {
				$tiers[] = array(
					'threshold'       => $threshold,
					'gift_product_id' => $gift_id,
				);
			}
		}

		// Legacy fallback: fold the old single gift into a single tier.
		if ( empty( $tiers ) && ! empty( $settings['gift_product_id'] ) && (float) $settings['threshold'] > 0 ) {
			$tiers[] = array(
				'threshold'       => (float) $settings['threshold'],
				'gift_product_id' => absint( $settings['gift_product_id'] ),
			);
		}

		usort(
			$tiers,
			function ( $a, $b ) {
				if ( $a['threshold'] === $b['threshold'] ) {
					return 0;
				}

				return ( $a['threshold'] < $b['threshold'] ) ? -1 : 1;
			}
		);

		return $tiers;
	}

	/**
	 * Gets the gift stacking mode: 'cumulative' (default) or 'highest'.
	 *
	 * @return string
	 */
	public static function get_stacking() {
		$settings = self::get_settings();

		return 'highest' === $settings['gift_stacking'] ? 'highest' : 'cumulative';
	}

	/**
	 * Adds settings link on the plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function add_settings_link( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=free-gift-bar-for-woocommerce' ) ),
			esc_html__( 'Settings', 'free-gift-bar-for-woocommerce' )
		);

		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Adds submenu page under WooCommerce.
	 */
	public function add_menu_page() {
		add_submenu_page(
			'woocommerce',
			__( 'Free Gift Bar', 'free-gift-bar-for-woocommerce' ),
			__( 'Free Gift Bar', 'free-gift-bar-for-woocommerce' ),
			'manage_woocommerce',
			'free-gift-bar-for-woocommerce',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Registers settings with the Settings API.
	 */
	public function register_settings() {
		register_setting(
			'fgbfw_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Loads WooCommerce's searchable product selector on this settings page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'woocommerce_page_free-gift-bar-for-woocommerce' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'wc-enhanced-select' );

		wp_enqueue_style(
			'fgbfw-admin',
			FGBFW_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			FGBFW_VERSION
		);

		wp_enqueue_script(
			'fgbfw-admin',
			FGBFW_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'wc-enhanced-select' ),
			FGBFW_VERSION,
			true
		);
	}

	/**
	 * Sanitizes submitted settings.
	 *
	 * @param array $input Raw settings.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$input             = is_array( $input ) ? $input : array();
		$bar_color         = isset( $input['bar_color'] ) ? sanitize_hex_color( wp_unslash( $input['bar_color'] ) ) : '';
		$success_bar_color = isset( $input['success_bar_color'] ) ? sanitize_hex_color( wp_unslash( $input['success_bar_color'] ) ) : '';

		$tiers = array();

		if ( isset( $input['tiers'] ) && is_array( $input['tiers'] ) ) {
			foreach ( $input['tiers'] as $tier ) {
				$threshold = isset( $tier['threshold'] ) ? wc_format_decimal( wp_unslash( $tier['threshold'] ) ) : '';
				$gift_id   = isset( $tier['gift_product_id'] ) ? absint( $tier['gift_product_id'] ) : 0;

				// Skip blank rows.
				if ( '' === $threshold && ! $gift_id ) {
					continue;
				}

				$tiers[] = array(
					'threshold'       => $threshold,
					'gift_product_id' => $gift_id,
				);
			}
		}

		$gift_stacking = ( isset( $input['gift_stacking'] ) && 'highest' === $input['gift_stacking'] ) ? 'highest' : 'cumulative';

		return array(
			'enabled'           => isset( $input['enabled'] ) ? 'yes' : 'no',
			'tiers'             => $tiers,
			'gift_stacking'     => $gift_stacking,
			// Clear legacy keys now that tiers are the source of truth.
			'threshold'         => '',
			'gift_product_id'   => '',
			'bar_color'         => $bar_color ? $bar_color : '#2271b1',
			'success_bar_color' => $success_bar_color ? $success_bar_color : '#00a32a',
			'display_cart'      => isset( $input['display_cart'] ) ? 'yes' : 'no',
			'display_checkout'  => isset( $input['display_checkout'] ) ? 'yes' : 'no',
		);
	}

	/**
	 * Renders a single gift tier row.
	 *
	 * @param int   $index Row index (use '__INDEX__' for the JS template).
	 * @param array $tier  Tier data with 'threshold' and 'gift_product_id'.
	 */
	private function render_tier_row( $index, $tier = array() ) {
		$threshold = isset( $tier['threshold'] ) ? $tier['threshold'] : '';
		$gift_id   = isset( $tier['gift_product_id'] ) ? absint( $tier['gift_product_id'] ) : 0;
		$product   = $gift_id ? wc_get_product( $gift_id ) : false;
		$name      = sprintf( '%s[tiers][%s]', self::OPTION_KEY, $index );
		?>
		<div class="fgbfw-tier-row">
			<span class="fgbfw-tier-row__handle" aria-hidden="true">&#9776;</span>
			<label class="fgbfw-tier-row__threshold">
				<span class="screen-reader-text"><?php esc_html_e( 'Cart threshold amount', 'free-gift-bar-for-woocommerce' ); ?></span>
				<input
					type="number"
					step="0.01"
					min="0"
					name="<?php echo esc_attr( $name ); ?>[threshold]"
					value="<?php echo esc_attr( $threshold ); ?>"
					placeholder="<?php esc_attr_e( 'Threshold', 'free-gift-bar-for-woocommerce' ); ?>"
					class="fgbfw-tier-row__threshold-input">
			</label>
			<select
				name="<?php echo esc_attr( $name ); ?>[gift_product_id]"
				class="wc-product-search fgbfw-tier-row__gift"
				data-placeholder="<?php esc_attr_e( 'Search for a product or variation...', 'free-gift-bar-for-woocommerce' ); ?>"
				data-action="woocommerce_json_search_products_and_variations"
				data-allow_clear="true">
				<?php if ( $product ) : ?>
					<option value="<?php echo esc_attr( $product->get_id() ); ?>" selected="selected">
						<?php echo esc_html( fgbfw_get_product_display_name( $product ) ); ?>
					</option>
				<?php endif; ?>
			</select>
			<button type="button" class="button fgbfw-remove-tier" aria-label="<?php esc_attr_e( 'Remove tier', 'free-gift-bar-for-woocommerce' ); ?>">
				<?php esc_html_e( 'Remove', 'free-gift-bar-for-woocommerce' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Renders settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings = self::get_settings();
		$tiers    = self::get_tiers();
		$stacking = self::get_stacking();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Free Gift Bar for WooCommerce', 'free-gift-bar-for-woocommerce' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'fgbfw_settings_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable', 'free-gift-bar-for-woocommerce' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[enabled]" value="1" <?php checked( 'yes', $settings['enabled'] ); ?>>
								<?php esc_html_e( 'Enable free gift bar', 'free-gift-bar-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Gift tiers', 'free-gift-bar-for-woocommerce' ); ?></th>
						<td>
							<div id="fgbfw-tiers" class="fgbfw-tiers">
								<div class="fgbfw-tier-row fgbfw-tier-row--head">
									<span class="fgbfw-tier-row__handle" aria-hidden="true"></span>
									<span class="fgbfw-tier-row__threshold"><?php esc_html_e( 'Cart threshold', 'free-gift-bar-for-woocommerce' ); ?></span>
									<span class="fgbfw-tier-row__gift"><?php esc_html_e( 'Free gift product', 'free-gift-bar-for-woocommerce' ); ?></span>
									<span class="fgbfw-tier-row__actions"></span>
								</div>
								<?php
								if ( empty( $tiers ) ) {
									$this->render_tier_row( 0 );
								} else {
									foreach ( $tiers as $i => $tier ) {
										$this->render_tier_row( $i, $tier );
									}
								}
								?>
							</div>
							<p>
								<button type="button" class="button" id="fgbfw-add-tier"><?php esc_html_e( '+ Add tier', 'free-gift-bar-for-woocommerce' ); ?></button>
							</p>
							<p class="description">
								<?php esc_html_e( 'Add one row per spending tier. Each tier gives away the exact product or variation you select once the cart subtotal reaches its threshold. Tiers are ordered by threshold automatically.', 'free-gift-bar-for-woocommerce' ); ?>
							</p>

							<script type="text/html" id="fgbfw-tier-template">
								<?php $this->render_tier_row( '__INDEX__' ); ?>
							</script>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Gift stacking', 'free-gift-bar-for-woocommerce' ); ?></th>
						<td>
							<fieldset>
								<label>
									<input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[gift_stacking]" value="cumulative" <?php checked( 'cumulative', $stacking ); ?>>
									<?php esc_html_e( 'Cumulative — give every gift the customer has unlocked across all passed tiers.', 'free-gift-bar-for-woocommerce' ); ?>
								</label>
								<br>
								<label>
									<input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[gift_stacking]" value="highest" <?php checked( 'highest', $stacking ); ?>>
									<?php esc_html_e( 'Highest only — give just the single best tier the customer qualifies for.', 'free-gift-bar-for-woocommerce' ); ?>
								</label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fgbfw_bar_color"><?php esc_html_e( 'Progress bar color', 'free-gift-bar-for-woocommerce' ); ?></label></th>
						<td>
							<input type="color" id="fgbfw_bar_color" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[bar_color]" value="<?php echo esc_attr( $settings['bar_color'] ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="fgbfw_success_bar_color"><?php esc_html_e( 'Success bar color', 'free-gift-bar-for-woocommerce' ); ?></label></th>
						<td>
							<input type="color" id="fgbfw_success_bar_color" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[success_bar_color]" value="<?php echo esc_attr( $settings['success_bar_color'] ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Display locations', 'free-gift-bar-for-woocommerce' ); ?></th>
						<td>
							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[display_cart]" value="1" <?php checked( 'yes', $settings['display_cart'] ); ?>>
									<?php esc_html_e( 'Display on cart', 'free-gift-bar-for-woocommerce' ); ?>
								</label>
							</p>
							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[display_checkout]" value="1" <?php checked( 'yes', $settings['display_checkout'] ); ?>>
									<?php esc_html_e( 'Display on checkout', 'free-gift-bar-for-woocommerce' ); ?>
								</label>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}

<?php
use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WC_Gateway_Inspire_Blocks class.
 */
final class WC_Gateway_Inspire_Blocks extends AbstractPaymentMethodType {

	/**
	 * Payment method name.
	 *
	 * @var string
	 */
	protected $name = 'inspire';

	/**
	 * Load the gateway settings.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->settings = get_option( 'woocommerce_inspire_settings', array() );
		add_action( 'woocommerce_blocks_enqueue_checkout_block_scripts_after', array( $this, 'enqueue_style' ) );
	}

	/**
	 * Enqueue the block card form layout style.
	 *
	 * @return void
	 */
	public function enqueue_style() {
		wp_enqueue_style( 'wc-inspire-blocks', WC_INSPIRE_PLUGIN_DIR . 'css/inspire-blocks.css', array(), WC_INSPIRE_VERSION );
	}

	/**
	 * Check whether the gateway is enabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return 'yes' === $this->get_setting( 'enabled' );
	}

	/**
	 * Register the block card form script.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'wc-inspire-blocks',
			WC_INSPIRE_PLUGIN_DIR . 'js/blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
			WC_INSPIRE_VERSION,
			true
		);
		return array( 'wc-inspire-blocks' );
	}

	/**
	 * Get the features the registered gateway supports.
	 *
	 * @return string[]
	 */
	public function get_supported_features() {
		$gateway = $this->get_gateway();

		return $gateway ? $gateway->supports : array();
	}

	/**
	 * Get the data the block card form needs.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$cart_has_subscription = class_exists( 'WC_Subscriptions_Cart' ) && WC_Subscriptions_Cart::cart_contains_subscription();

		return array(
			'title'       => $this->get_setting( 'title' ),
			'icon'        => $this->get_gateway() ? $this->get_gateway()->icon : '',
			'description' => $this->get_setting( 'description' ),
			'cardTypes'   => array_values( (array) $this->get_setting( 'cardtypes', array() ) ),
			'cvv'         => 'yes' === $this->get_setting( 'cvv' ),
			'saveInfo'    => 'yes' === $this->get_setting( 'saveinfo' ) && ! $cart_has_subscription,
			'storedCards' => $this->get_stored_cards(),
			'supports'    => $this->get_supported_features(),
		);
	}

	/**
	 * Get the registered Inspire gateway instance.
	 *
	 * @return WC_Gateway_Inspire|null
	 */
	private function get_gateway() {
		return WC()->payment_gateways()->payment_gateways()['inspire'] ?? null;
	}

	/**
	 * Get the current user's masked stored cards from the Customer Vault.
	 *
	 * @return array
	 */
	private function get_stored_cards() {
		$user_id     = get_current_user_id();
		$gateway     = $this->get_gateway();
		$on_checkout = doing_action( 'woocommerce_blocks_checkout_enqueue_data' ) || has_block( 'woocommerce/checkout' );

		if ( ! $user_id || ! $gateway || ! $on_checkout || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return array();
		}

		WC_Gateway_Inspire::update_customer_vault_ids_removing_empty_vault_ids( $user_id );

		if ( ! get_user_meta( $user_id, 'customer_vault_ids', true ) ) {
			return array();
		}

		$cards  = array();
		$i      = 0;
		$method = $gateway->get_payment_method( $i );

		while ( $method ) {
			$exp     = (string) $method->cc_exp;
			$cards[] = array(
				'id'    => $i,
				'label' => $method->cc_number . ' (' . substr( $exp, 0, 2 ) . '/' . substr( $exp, -2 ) . ')',
			);
			$method  = $gateway->get_payment_method( ++$i );
		}

		return $cards;
	}
}

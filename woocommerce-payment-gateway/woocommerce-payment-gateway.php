<?php
/**
 * Plugin Name: Inspire Commerce Gateway for WooCommerce
 * Plugin URI: http://www.inspirecommerce.com/woocommerce/
 * Description: Accept all major credit cards directly on your WooCommerce site in a seamless and secure checkout environment with Inspire Commerce.
 * Version: 2.3.0
 * Author: innerfire
 * Author URI: http://www.inspirecommerce.com/
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: woocommerce-payment-gateway
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 *
 * WC requires at least: 8.0
 * WC tested up to: 11.3.1
 *
 * @package WordPress
 * @author  innerfire
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspire Commerce Class
 */
class WC_Inspire {

	/**s
	 * Constructor
	 */
	public function __construct() {
		define( 'WC_INSPIRE_VERSION', '2.3.0' );
		define( 'WC_INSPIRE_TEMPLATE_PATH', untrailingslashit( plugin_dir_path( __FILE__ ) ) . '/templates/' );
		define( 'WC_INSPIRE_PLUGIN_URL', untrailingslashit( plugins_url( basename( plugin_dir_path( __FILE__ ) ), basename( __FILE__ ) ) ) );
		define( 'WC_INSPIRE_PLUGIN_DIR', plugins_url( basename( plugin_dir_path( __FILE__ ) ), basename( __FILE__ ) ) . '/' );
		define( 'WC_INSPIRE_MAIN_FILE', __FILE__ );
		define( 'WC_INSPIRE_GATEWAY_URL', 'https://secure.inspiregateway.net/api/transact.php' );
		define( 'WC_INSPIRE_QUERY_URL', 'https://secure.inspiregateway.net/api/query.php' );

		// Actions
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'plugin_action_links' ) );
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_hpos_compatibility' ) );
		add_action( 'woocommerce_blocks_payment_method_type_registration', array( __CLASS__, 'register_blocks_payment_method' ) );
		add_action( 'plugins_loaded', array( $this, 'init' ), 0 );
		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_gateway' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'add_inspire_scripts' ) );
		add_filter( 'load_textdomain_mofile', array( $this, 'load_legacy_textdomain' ), 10, 2 );

	}

	/**
	 * Declare compatibility with WooCommerce HPOS and the Cart and Checkout blocks.
	 *
	 * @return void
	 */
	public static function declare_hpos_compatibility() {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}

	/**
	 * Register the Inspire payment method with the Cart and Checkout blocks.
	 *
	 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $registry Payment method registry.
	 *
	 * @return void
	 */
	public static function register_blocks_payment_method( $registry ) {
		if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}

		include_once 'includes/class-wc-gateway-inspire-blocks.php';
		$registry->register( new WC_Gateway_Inspire_Blocks() );
	}

	/**
	 * Fall back to translations stored under the legacy text domain.
	 *
	 * @param string $mofile Path to the .mo file being loaded.
	 * @param string $domain Text domain being requested.
	 *
	 * @return string
	 */
	public function load_legacy_textdomain( $mofile, $domain ) {
		if ( 'woocommerce-payment-gateway' !== $domain || file_exists( $mofile ) ) {
			return $mofile;
		}
		$legacy = dirname( $mofile ) . '/' . str_replace( 'woocommerce-payment-gateway-', 'woocommerce-gateway-inspire-', basename( $mofile ) );
		return file_exists( $legacy ) ? $legacy : $mofile;
	}

	/**
	 * Add links to plugins page for settings and documentation
	 * @param  array $links
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$subscriptions = ( class_exists( 'WC_Subscriptions_Order' ) ) ? '_subscriptions' : '';
		if ( class_exists( 'WC_Subscriptions_Order' ) && ! function_exists( 'wcs_create_renewal_order' ) ) {
			$subscriptions = '_subscriptions_deprecated';
		}
		$plugin_links = array(
			'<a href="' . admin_url( 'admin.php?page=wc-settings&tab=checkout&section=wc_gateway_inspire' . $subscriptions ) . '">' . __( 'Settings', 'woocommerce-payment-gateway' ) . '</a>',
			'<a href="https://www.inspirecommerce.com/woocommerce/">' . __( 'Support', 'woocommerce-payment-gateway' ) . '</a>',
			'<a href="https://www.inspirecommerce.com/woocommerce/">' . __( 'Docs', 'woocommerce-payment-gateway' ) . '</a>',
		);
		return array_merge( $plugin_links, $links );
	}

	/**
	 * Init localisations and files
	 */
	public function init() {

		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		// Includes
		include_once( 'includes/class-wc-gateway-inspire.php' );

		if ( class_exists( 'WC_Subscriptions_Order' ) ) {

			include_once( 'includes/class-wc-gateway-inspire-subscriptions.php' );

		}

	}

	/**
	 * Register the gateway for use
	 */
	public function register_gateway( $methods ) {

		if ( class_exists( 'WC_Subscriptions_Order' ) ) {

			$methods[] = 'WC_Gateway_Inspire_Subscriptions';

		} else {
			$methods[] = 'WC_Gateway_Inspire';
		}

		return $methods;

	}

	/**
	 * Include jQuery and our scripts
	 */
	function add_inspire_scripts() {

		wp_enqueue_script( 'check_cvv', WC_INSPIRE_PLUGIN_DIR . 'js/check_cvv.js', array( 'jquery' ), WC_INSPIRE_VERSION, true );

		if ( ( is_checkout() && ! ( has_block( 'woocommerce/checkout' ) && ! is_wc_endpoint_url() ) ) || is_add_payment_method_page() ) {
			wp_enqueue_style( 'inspire-checkout', WC_INSPIRE_PLUGIN_DIR . 'css/inspire-checkout.css', array(), WC_INSPIRE_VERSION );
		}

		if ( ! $this->user_has_stored_data( wp_get_current_user()->ID ) ) {
			return;
		}

		wp_enqueue_script( 'edit_billing_details', WC_INSPIRE_PLUGIN_DIR . 'js/edit_billing_details.js', array( 'jquery' ), WC_INSPIRE_VERSION, true );
	}

	/**
	 * Check if the user has any billing records in the Customer Vault
	 *
	 * @param $user_id
	 *
	 * @return bool
	 */
	function user_has_stored_data( $user_id ) {
		return get_user_meta( $user_id, 'customer_vault_ids', true ) != null;
	}

}

new WC_Inspire();

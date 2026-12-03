<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WC_Gateway_Inspire class.
 *
 * @since 2.0.0
 * @extends WC_Payment_Gateway
 */
class WC_Gateway_Inspire extends WC_Payment_Gateway {

	/** @var string user name */
	var $username;

	/** @var string password */
	var $password;

	/** @var string require CVV at checkout */
	var $cvv;

	/** @var string sale method */
	var $salemethod;

	/** @var  string save debug information */
	var $debug;

	/** @var array accepted card types */
	var $cardtypes;

	/** @var string allow customers to save billing information */
	var $saveinfo;

	/**
	 * Constructor
	 */
	public function __construct() {
		// Register plugin information
		$this->id         = 'inspire';
		$this->has_fields = true;
		$this->supports   = array(
			'products',
			'subscriptions',
			'subscription_cancellation',
			'subscription_suspension',
			'subscription_reactivation',
			'subscription_amount_changes',
			'subscription_date_changes',
			'subscription_payment_method_change',
			'subscription_payment_method_change_customer',
			'subscription_payment_method_change_admin',
			'refunds',
		);

		// Create plugin fields and settings
		$this->init_form_fields();
		$this->init_settings();

		// Get setting values
		foreach ( $this->settings as $key => $val ) {
			$this->$key = $val;
		}

		// Load plugin checkout icon
		$this->icon = WC_INSPIRE_PLUGIN_URL . '/images/cards.png';

		// Add hooks
		add_action( 'admin_notices', array( $this, 'inspire_commerce_ssl_check' ) );
		add_action( 'woocommerce_before_my_account', array( $this, 'add_payment_method_options' ) );
		add_action( 'woocommerce_receipt_inspire', array( $this, 'receipt_page' ) );
		add_action( 'woocommerce_update_options_payment_gateways', array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Process a refund if supported
	 *
	 * @param  int $order_id
	 * @param  float $amount
	 * @param  string $reason
	 * @return  bool|wp_error True or false based on success, or a WP_Error object
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {

		$order          = wc_get_order( $order_id );
		$transaction_id = $order ? $order->get_meta( 'transactionid', true ) : '';

		if ( $order && ! $transaction_id ) {

			$order_id = $order->get_id();
			// pre 2.0.0 order, so get transaction id from the order notes
			$args = array(
				'post_id' => $order_id,
				'approve' => 'approve',
				'type'    => '',
			);

			remove_filter( 'comments_clauses', array( 'WC_Comments', 'exclude_order_comments' ) );

			$comments = get_comments( $args );

			foreach ( $comments as $comment ) {
				if ( strpos( $comment->comment_content, 'Transaction ID: ' ) !== false ) {
					$exploded_comment = explode( ': ', $comment->comment_content );
					$transaction_id   = $exploded_comment[1];
				}
			}

			add_filter( 'comments_clauses', array( 'WC_Comments', 'exclude_order_comments' ) );

		}

		if ( ! $order || ! $transaction_id ) {
			return false;
		}

		// Add transaction-specific details to the request
		$transaction_details = array(
			'username'      => $this->username,
			'password'      => $this->password,
			'type'          => 'refund',
			'transactionid' => $transaction_id,
			'ipaddress'     => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
		);

		if ( ! is_null( $amount ) ) {
			$transaction_details['amount'] = number_format( $amount, 2, '.', '' );
		}

		// Send request and get response from server
		$response = $this->post_and_get_response( $transaction_details );

		// Check response
		if ( 1 == $response['response'] ) {
			// Success
			$order->add_order_note( __( 'Inspire Commerce refund completed. Refund Transaction ID: ', 'woocommerce-payment-gateway' ) . $response['transactionid'] );
			return true;
		} else {
			// Failure
			$order->add_order_note( __( 'Inspire Commerce refund error. Response data: ', 'woocommerce-payment-gateway' ) . http_build_query( $response ) );
			return false;
		}
	}


	/**
	 * Check if SSL is enabled and notify the user.
	 */
	function inspire_commerce_ssl_check() {
		if ( 'no' == get_option( 'woocommerce_force_ssl_checkout' ) && 'yes' == $this->enabled ) {
			$admin_url = admin_url( 'admin.php?page=wc-settings&tab=checkout' );
			// translators: %s: URL to the WooCommerce checkout settings page.
			$message = sprintf( __( 'Inspire Commerce is enabled and the <a href="%s">force SSL option</a> is disabled; your checkout is not secure! Please enable SSL and ensure your server has a valid SSL certificate.', 'woocommerce-payment-gateway' ), esc_url( $admin_url ) );
			echo '<div class="error"><p>' . wp_kses_post( $message ) . '</p></div>';
		}
	}

	/**
	 * Initialize Gateway Settings Form Fields.
	 */
	function init_form_fields() {

		$this->form_fields = array(
			'enabled'     => array(
				'title'       => __( 'Enable/Disable', 'woocommerce-payment-gateway' ),
				'label'       => __( 'Enable Inspire Commerce', 'woocommerce-payment-gateway' ),
				'type'        => 'checkbox',
				'description' => '',
				'default'     => 'no',
			),
			'title'       => array(
				'title'       => __( 'Title', 'woocommerce-payment-gateway' ),
				'type'        => 'text',
				'description' => __( 'This controls the title which the user sees during checkout.', 'woocommerce-payment-gateway' ),
				'default'     => __( 'Credit Card (Inspire Commerce)', 'woocommerce-payment-gateway' ),
			),
			'description' => array(
				'title'       => __( 'Description', 'woocommerce-payment-gateway' ),
				'type'        => 'textarea',
				'description' => __( 'This controls the description which the user sees during checkout.', 'woocommerce-payment-gateway' ),
				'default'     => 'Pay with your credit card via Inspire Commerce.',
			),
			'username'    => array(
				'title'       => __( 'Username', 'woocommerce-payment-gateway' ),
				'type'        => 'text',
				'description' => __( 'This is the API username generated within the Inspire Commerce gateway.', 'woocommerce-payment-gateway' ),
				'default'     => '',
			),
			'password'    => array(
				'title'       => __( 'Password', 'woocommerce-payment-gateway' ),
				'type'        => 'text',
				'description' => __( 'This is the API user password generated within the Inspire Commerce gateway.', 'woocommerce-payment-gateway' ),
				'default'     => '',
			),
			'salemethod'  => array(
				'title'       => __( 'Sale Method', 'woocommerce-payment-gateway' ),
				'type'        => 'select',
				'description' => __( 'Select which sale method to use. Authorize Only will authorize the customers card for the purchase amount only.  Authorize &amp; Capture will authorize the customer\'s card and collect funds.', 'woocommerce-payment-gateway' ),
				'options'     => array(
					'sale' => 'Authorize &amp; Capture',
					'auth' => 'Authorize Only',
				),
				'default'     => 'Authorize &amp; Capture',
			),
			'cardtypes'   => array(
				'title'       => __( 'Accepted Cards', 'woocommerce-payment-gateway' ),
				'type'        => 'multiselect',
				'class'       => 'wc-enhanced-select',
				'description' => __( 'Select which card types to accept.', 'woocommerce-payment-gateway' ),
				'default'     => 'all',
				'options'     => array(
					'MasterCard'       => 'MasterCard',
					'Visa'             => 'Visa',
					'Discover'         => 'Discover',
					'American Express' => 'American Express',
				),
			),
			'cvv'         => array(
				'title'       => __( 'CVV', 'woocommerce-payment-gateway' ),
				'type'        => 'checkbox',
				'label'       => __( 'Require customer to enter credit card CVV code', 'woocommerce-payment-gateway' ),
				'description' => '',
				'default'     => 'yes',
			),
			'saveinfo'    => array(
				'title'       => __( 'Billing Information Storage', 'woocommerce-payment-gateway' ),
				'type'        => 'checkbox',
				'label'       => __( 'Allow customers to save billing information for future use (requires Inspire Commerce Customer Vault)', 'woocommerce-payment-gateway' ),
				'description' => '',
				'default'     => 'no',
			),
			'debug'       => array(
				'title'       => __( 'Debug', 'woocommerce-payment-gateway' ),
				'type'        => 'checkbox',
				'label'       => __( 'Write information to a debug log.', 'woocommerce-payment-gateway' ),
				'description' => __( 'The log will be available via WooCommerce > System Status on the Logs tab with a name starting with \'inspire\'', 'woocommerce-payment-gateway' ),
				'default'     => 'no',
			),

		);
	}


	/**
	 * UI - Admin Panel Options
	 */
	function admin_options() {
		?>
		<h3><?php esc_html_e( 'Inspire Commerce', 'woocommerce-payment-gateway' ); ?></h3>
		<p><?php echo wp_kses_post( __( 'The Inspire Commerce Gateway is simple and powerful.  The plugin works by adding credit card fields on the checkout page, and then sending the details to Inspire Commerce for verification.  <a href="http://www.inspirecommerce.com/woocommerce/">Click here to get paid like the pros</a>.', 'woocommerce-payment-gateway' ) ); ?></p>
		<table class="form-table">
			<?php $this->generate_settings_html(); ?>
		</table>
		<?php
	}

	/**
	 * UI - Payment page fields for Inspire Commerce.
	 */
	function payment_fields() {
		// Description of payment method from settings
		if ( $this->description ) {
			?>
			<p><?php echo wp_kses_post( $this->description ); ?></p>
		<?php } ?>
		<?php
		$user = wp_get_current_user();
		self::update_customer_vault_ids_removing_empty_vault_ids( $user->ID );
		$this->check_payment_method_conversion( $user->user_login, $user->ID );
		$has_stored = $this->user_has_stored_data( $user->ID );
		?>
		<fieldset id="wc-inspire-cc-form" class="wc-credit-card-form wc-payment-form">
			<?php if ( $has_stored ) { ?>
				<p class="form-row form-row-wide inspire-choice">
					<label>
						<input type="radio" class="input-radio" name="inspire-use-stored-payment-info" id="inspire-use-stored-payment-info-yes" value="yes" checked="checked" onclick="document.getElementById('inspire-new-info').style.display='none'; document.getElementById('inspire-stored-info').style.display='block';" />
						<span><?php esc_html_e( 'Use a stored credit card', 'woocommerce-payment-gateway' ); ?></span>
					</label>
				</p>
				<div id="inspire-stored-info">
					<?php
					$i      = 0;
					$method = $this->get_payment_method( $i );
					while ( null != $method ) {
						$exp = $method->cc_exp;
						?>
						<p class="form-row form-row-wide inspire-choice">
							<label>
								<input type="radio" class="input-radio" name="inspire-payment-method" id="inspire-payment-method-<?php echo esc_attr( $i ); ?>" value="<?php echo esc_attr( $i ); ?>" <?php checked( 0, $i ); ?> />
								<span><?php echo esc_html( $method->cc_number . ' (' . substr( $exp, 0, 2 ) . '/' . substr( $exp, -2 ) . ')' ); ?></span>
							</label>
						</p>
						<?php
						$method = $this->get_payment_method( ++$i );
					}
					?>
				</div>
				<p class="form-row form-row-wide inspire-choice">
					<label>
						<input type="radio" class="input-radio" name="inspire-use-stored-payment-info" id="inspire-use-stored-payment-info-no" value="no" onclick="document.getElementById('inspire-stored-info').style.display='none'; document.getElementById('inspire-new-info').style.display='block';" />
						<span><?php esc_html_e( 'Use a new payment method', 'woocommerce-payment-gateway' ); ?></span>
					</label>
				</p>
			<?php } ?>
			<div id="inspire-new-info"<?php echo $has_stored ? ' style="display:none"' : ''; ?>>
				<p class="form-row form-row-wide">
					<label for="ccnum"><?php esc_html_e( 'Credit Card number', 'woocommerce-payment-gateway' ); ?> <span class="required">*</span></label>
					<input type="text" class="input-text" id="ccnum" name="ccnum" maxlength="16" inputmode="numeric" autocomplete="cc-number" placeholder="&bull;&bull;&bull;&bull; &bull;&bull;&bull;&bull; &bull;&bull;&bull;&bull; &bull;&bull;&bull;&bull;" />
				</p>
				<p class="form-row form-row-wide">
					<label for="cardtype"><?php esc_html_e( 'Card type', 'woocommerce-payment-gateway' ); ?> <span class="required">*</span></label>
					<select name="cardtype" id="cardtype" class="woocommerce-select">
						<?php foreach ( (array) $this->cardtypes as $type ) { ?>
							<option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $type ); ?></option>
						<?php } ?>
					</select>
				</p>
				<p class="form-row <?php echo 'yes' == $this->cvv ? 'form-row-first' : 'form-row-wide'; ?>">
					<label for="expmonth"><?php esc_html_e( 'Expiration date', 'woocommerce-payment-gateway' ); ?> <span class="required">*</span></label>
					<span class="inspire-expiry">
						<select name="expmonth" id="expmonth" class="woocommerce-select woocommerce-cc-month" autocomplete="cc-exp-month">
							<option value=""><?php esc_html_e( 'Month', 'woocommerce-payment-gateway' ); ?></option>
							<?php
							for ( $i = 1; $i <= 12; $i++ ) {
								printf( '<option value="%u">%s</option>', esc_attr( $i ), esc_html( gmdate( 'F', mktime( 0, 0, 0, $i, 1 ) ) ) );
							}
							?>
						</select>
						<select name="expyear" id="expyear" class="woocommerce-select woocommerce-cc-year" autocomplete="cc-exp-year">
							<option value=""><?php esc_html_e( 'Year', 'woocommerce-payment-gateway' ); ?></option>
							<?php
							for ( $i = gmdate( 'y' ); $i <= gmdate( 'y' ) + 15; $i++ ) {
								printf( '<option value="20%u">20%u</option>', esc_attr( $i ), esc_html( $i ) );
							}
							?>
						</select>
					</span>
				</p>
				<?php if ( 'yes' == $this->cvv ) { ?>
					<p class="form-row form-row-last">
						<label for="cvv"><?php esc_html_e( 'Card security code', 'woocommerce-payment-gateway' ); ?> <span class="required">*</span></label>
						<input oninput="validate_cvv(this.value)" type="text" class="input-text" id="cvv" name="cvv" maxlength="4" inputmode="numeric" autocomplete="cc-csc" placeholder="<?php esc_attr_e( 'CVC', 'woocommerce-payment-gateway' ); ?>" />
						<span class="help"><?php esc_html_e( '3 or 4 digits usually found on the signature strip.', 'woocommerce-payment-gateway' ); ?></span>
					</p>
				<?php } ?>
				<div class="clear"></div>
				<?php if ( 'yes' == $this->saveinfo && ! ( class_exists( 'WC_Subscriptions_Cart' ) && WC_Subscriptions_Cart::cart_contains_subscription() ) ) { ?>
					<p class="form-row form-row-wide">
						<label for="saveinfo" class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
							<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" id="saveinfo" name="saveinfo" />
							<span><?php esc_html_e( 'Save this billing method?', 'woocommerce-payment-gateway' ); ?></span>
						</label>
						<span class="help"><?php esc_html_e( 'Select to store your billing information for future use.', 'woocommerce-payment-gateway' ); ?></span>
					</p>
				<?php } ?>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Process the payment and return the result.
	 *
	 * @param int @order_id
	 * @return array
	 */
	function process_payment( $order_id ) {

		$new_customer_vault_id = '';
		$order                 = new WC_Order( $order_id );
		$user                  = new WP_User( $order->get_user_id() );
		$this->check_payment_method_conversion( $user->user_login, $user->ID );

		// Convert CC expiration date from (M)M-YYYY to MMYY
		$expmonth = $this->get_post( 'expmonth' );
		$expyear  = '';
		if ( $expmonth < 10 ) {
			$expmonth = '0' . $expmonth;
		}
		if ( $this->get_post( 'expyear' ) != null ) {
			$expyear = substr( $this->get_post( 'expyear' ), -2 );
		}

		// Create server request using stored or new payment details
		if ( $this->get_post( 'inspire-use-stored-payment-info' ) == 'yes' ) {

			// Short request, use stored billing details
			$customer_vault_ids = get_user_meta( $user->ID, 'customer_vault_ids', true );
			$id                 = $customer_vault_ids[ $this->get_post( 'inspire-payment-method' ) ];
			if ( substr( $id, 0, 1 ) !== '_' ) {
				$base_request['customer_vault_id'] = $id;
			} else {
				$base_request['customer_vault_id'] = $user->user_login;
				$base_request['billing_id']        = substr( $id, 1 );
				$base_request['ver']               = 2;
			}
		} else {

			// Full request, new customer or new information
			$base_request = array(
				'ccnumber'  => $this->get_post( 'ccnum' ),
				'cvv'       => $this->get_post( 'cvv' ),
				'ccexp'     => $expmonth . $expyear,
				'firstname' => $order->get_billing_first_name(),
				'lastname'  => $order->get_billing_last_name(),
				'address1'  => $order->get_billing_address_1(),
				'city'      => $order->get_billing_city(),
				'state'     => $order->get_billing_state(),
				'zip'       => $order->get_billing_postcode(),
				'country'   => $order->get_billing_country(),
				'phone'     => $order->get_billing_phone(),
				'email'     => $order->get_billing_email(),
			);

			// If "save billing data" box is checked or order is a subscription, also request storage of customer payment information.
			if ( $this->get_post( 'saveinfo' ) ) {

				$base_request['customer_vault'] = 'add_customer';

				// Generate a new customer vault id for the payment method
				$new_customer_vault_id = $this->random_key();

				// Set customer ID for new record
				$base_request['customer_vault_id'] = $new_customer_vault_id;

			}
		}

		// Add transaction-specific details to the request
		$transaction_details = array(
			'username'  => $this->username,
			'password'  => $this->password,
			'amount'    => $order->get_total(),
			'type'      => $this->salemethod,
			'payment'   => 'creditcard',
			'orderid'   => $order->get_order_number(),
			'ipaddress' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
		);

		// Send request and get response from server
		$response = $this->post_and_get_response( array_merge( $base_request, $transaction_details ) );

		// Check response
		if ( 1 == $response['response'] ) {
			// Success
			$order->add_order_note( __( 'Inspire Commerce payment completed. Transaction ID: ', 'woocommerce-payment-gateway' ) . $response['transactionid'] );
			$order->payment_complete();

			$order->update_meta_data( 'transactionid', $response['transactionid'] );
			$order->save();

			if ( $this->get_post( 'saveinfo' ) ) {

				// Store the payment method number/customer vault ID translation table in the user's metadata
				$customer_vault_ids         = array();
				$customer_vault_ids_content = get_user_meta( $user->ID, 'customer_vault_ids', true );

				if ( $customer_vault_ids_content ) {
					$customer_vault_ids = $customer_vault_ids_content;
				}

				if ( ! empty( $new_customer_vault_id ) ) {
					$customer_vault_ids[] = $new_customer_vault_id;
				}

				if ( ! empty( $customer_vault_ids ) ) {
					update_user_meta( $user->ID, 'customer_vault_ids', $customer_vault_ids );
				}
			}

			// Return thank you redirect
			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);

		} elseif ( 2 == $response['response'] ) {
			// Decline
			$order->add_order_note( __( 'Inspire Commerce payment failed. Payment declined.', 'woocommerce-payment-gateway' ) );
			wc_add_notice( __( 'Sorry, the transaction was declined.', 'woocommerce-payment-gateway' ), $notice_type = 'error' );

		} elseif ( 3 == $response['response'] ) {
			// Other transaction error
			$order->add_order_note( __( 'Inspire Commerce payment failed. Error: ', 'woocommerce-payment-gateway' ) . $response['responsetext'] );
			wc_add_notice( __( 'Sorry, there was an error: ', 'woocommerce-payment-gateway' ) . $response['responsetext'], $notice_type = 'error' );

		} else {
			// No response or unexpected response
			$order->add_order_note( __( "Inspire Commerce payment failed. Couldn't connect to gateway server.", 'woocommerce-payment-gateway' ) );
			wc_add_notice( __( 'No response from payment gateway server. Try again later or contact the site administrator.', 'woocommerce-payment-gateway' ), $notice_type = 'error' );

		}

		return array( 'result' => 'failure' );
	}



	/**
	 * Get details of a payment method for the current user from the Customer Vault
	 *
	 * @param $payment_method_number
	 *
	 * @return null
	 */
	function get_payment_method( $payment_method_number ) {

		if ( $payment_method_number < 0 ) {
			die( esc_html( 'Invalid payment method: ' . $payment_method_number ) );
		}

		$user               = wp_get_current_user();
		$customer_vault_ids = get_user_meta( $user->ID, 'customer_vault_ids', true );
		if ( $payment_method_number >= count( $customer_vault_ids ) ) {
			return null;
		}

		$query = array(
			'username'    => $this->username,
			'password'    => $this->password,
			'report_type' => 'customer_vault',
		);

		$id = $customer_vault_ids[ $payment_method_number ];
		if ( substr( $id, 0, 1 ) !== '_' ) {
			$query['customer_vault_id'] = $id;
		} else {
			$query['customer_vault_id'] = $user->user_login;
			$query['billing_id']        = substr( $id, 1 );
			$query['ver']               = 2;
		}
		$response = wp_remote_post(
			WC_INSPIRE_QUERY_URL,
			array(
				'body'        => $query,
				'timeout'     => 45,
				'redirection' => 5,
				'httpversion' => '1.0',
				'blocking'    => true,
				'headers'     => array(),
				'cookies'     => array(),
				'ssl_verify'  => true,
			)
		);

		//Do we have an error?
		if ( is_wp_error( $response ) ) {
			return null;
		}

		// Check for empty response, which means method does not exist
		if ( trim( wp_strip_all_tags( $response['body'] ) ) == '' ) {
			return null;
		}

		// Format result
		$content = simplexml_load_string( $response['body'] )->customer_vault->customer;
		if ( substr( $id, 0, 1 ) === '_' ) {
			$content = $content->billing;
		}

		return $content;
	}

	/**
	 * Check if a user's stored billing records have been converted to Single Billing. If not, do it now.
	 *
	 * @param $user_login
	 * @param $user_id
	 */
	function check_payment_method_conversion( $user_login, $user_id ) {
		if ( ! $this->user_has_stored_data( $user_id ) && $this->get_mb_payment_methods( $user_login ) != null ) {
			$this->convert_mb_payment_methods( $user_login, $user_id );
		}
	}

	/**
	 * Convert any Multiple Billing records stored by the user into Single Billing records
	 *
	 * @param $user_login
	 * @param $user_id
	 */
	function convert_mb_payment_methods( $user_login, $user_id ) {

		$mb_methods = $this->get_mb_payment_methods( $user_login );

		foreach ( $mb_methods->billing as $method ) {
			$customer_vault_ids[] = '_' . ( (string) $method['id'] );
		}
		// Store the payment method number/customer vault ID translation table in the user's metadata
		update_user_meta( $user_id, 'customer_vault_ids', $customer_vault_ids );

		// Update subscriptions to reference the new records
		if ( function_exists( 'wcs_get_users_subscriptions' ) ) {
			$payment_method_numbers = array_flip( $customer_vault_ids );
			foreach ( wcs_get_users_subscriptions( $user_id ) as $subscription ) {
				$parent_order = $subscription->get_parent();
				if ( ! $parent_order ) {
					continue;
				}
				$billing_key = '_' . $parent_order->get_meta( 'billing_id', true );
				if ( isset( $payment_method_numbers[ $billing_key ] ) ) {
					$parent_order->update_meta_data( 'payment_method_number', $payment_method_numbers[ $billing_key ] );
				}
				$parent_order->delete_meta_data( 'billing_id' );
				$parent_order->save();
			}
		}
	}

	/**
	 * Get the user's Multiple Billing records from the Customer Vault
	 *
	 * @param $user_login
	 *
	 * @return null
	 */
	function get_mb_payment_methods( $user_login ) {

		if ( null == $user_login ) {
			return null;
		}

		$query   = array(
			'username'          => $this->username,
			'password'          => $this->password,
			'report_type'       => 'customer_vault',
			'customer_vault_id' => $user_login,
			'ver'               => '2',
		);
		$content = wp_remote_post(
			WC_INSPIRE_QUERY_URL,
			array(
				'body'        => $query,
				'timeout'     => 45,
				'redirection' => 5,
				'httpversion' => '1.0',
				'blocking'    => true,
				'headers'     => array(),
				'cookies'     => array(),
				'ssl_verify'  => true,
			)
		);

		
		if ( is_wp_error( $content ) || trim( wp_strip_all_tags( $content['body'] ) ) == '' ) {
			return null;
		}
		return simplexml_load_string( $content['body'] )->customer_vault->customer;
	}

	/**
	 * Check payment details for valid format
	 *
	 * @return bool
	 */
	function validate_fields() {

		if ( $this->get_post( 'inspire-use-stored-payment-info' ) == 'yes' ) {
			return true;
		}

		global $woocommerce;

		// Check for saving payment info without having or creating an account
		if ( $this->get_post( 'saveinfo' ) && ! is_user_logged_in() && ! $this->get_post( 'createaccount' ) ) {
			wc_add_notice( __( 'Sorry, you need to create an account in order for us to save your payment information.', 'woocommerce-payment-gateway' ), $notice_type = 'error' );
			return false;
		}

		$card_type             = $this->get_post( 'cardtype' );
		$card_number           = $this->get_post( 'ccnum' );
		$card_csc              = $this->get_post( 'cvv' );
		$card_expiration_month = $this->get_post( 'expmonth' );
		$card_expiration_year  = $this->get_post( 'expyear' );

		// Check card number
		if ( empty( $card_number ) || ! ctype_digit( $card_number ) ) {
			wc_add_notice( __( 'Card number is invalid.', 'woocommerce-payment-gateway' ), $notice_type = 'error' );
			return false;
		}

		if ( 'yes' == $this->cvv ) {
			// Check security code
			if ( ! ctype_digit( $card_csc ) ) {
				wc_add_notice( __( 'Card security code is invalid (only digits are allowed).', 'woocommerce-payment-gateway' ), $notice_type = 'error' );
				return false;
			}
			if ( ( strlen( $card_csc ) != 3 && in_array( $card_type, array( 'Visa', 'MasterCard', 'Discover' ) ) ) || ( 4 != strlen( $card_csc ) && 'American Express' == $card_type ) ) {
				wc_add_notice( __( 'Card security code is invalid (wrong length).', 'woocommerce-payment-gateway' ), $notice_type = 'error' );
				return false;
			}
		}

		// Check expiration data
		$current_year = gmdate( 'Y' );

		if ( ! ctype_digit( $card_expiration_month ) || ! ctype_digit( $card_expiration_year ) ||
			$card_expiration_month > 12 ||
			$card_expiration_month < 1 ||
			$card_expiration_year < $current_year ||
			$card_expiration_year > $current_year + 20
		) {
			wc_add_notice( __( 'Card expiration date is invalid', 'woocommerce-payment-gateway' ), $notice_type = 'error' );
			return false;
		}

		// Strip spaces and dashes
		$card_number = str_replace( array( ' ', '-' ), '', $card_number );

		return true;
	}

	/**
	 * Send the payment data to the gateway server and return the response.
	 *
	 * @param $request
	 *
	 * @return null
	 */
	protected function post_and_get_response( $request ) {

		// Encode request
		$post = http_build_query( $request, '', '&' );

		if ( 'yes' == $this->debug ) {
			$log = new WC_Logger();
			if ( isset( $request['ccnumber'] ) ) {
				$request['ccnumber'] = 'xxxx' . substr( $request['ccnumber'], - 4 );
			}
			$log->add( 'inspire', 'Request: ' . wp_json_encode( $request ) );
		}

		// Send request
		$content = wp_remote_post(
			WC_INSPIRE_GATEWAY_URL,
			array(
				'body'        => $post,
				'timeout'     => 45,
				'redirection' => 5,
				'httpversion' => '1.0',
				'blocking'    => true,
				'headers'     => array(),
				'cookies'     => array(),
				'ssl_verify'  => true,
			)
		);
		if ( 'yes' == $this->debug ) {
			$log = new WC_Logger();
			$log->add( 'inspire', 'Response: ' . wp_json_encode( $content ) );
		}

		// Quit if it didn't work
		if ( is_wp_error( $content ) ) {
			wc_add_notice( __( 'Problem connecting to server at ', 'woocommerce-payment-gateway' ) . WC_INSPIRE_GATEWAY_URL . ' ( ' . $content->get_error_message() . ' )', $notice_type = 'error' );
			return null;
		}

		// Convert response string to array
		$vars = explode( '&', $content['body'] );
		foreach ( (array) $vars as $key => $val ) {
			$var             = explode( '=', $val );
			$data[ $var[0] ] = $var[1];
		}

		// Return response array
		return $data;
	}

	/**
	 * Add ability to view and edit payment details on the My Account page.(The WooCommerce 'force ssl' option also secures the My Account
	 * page, so we don't need to do that.)
	 */
	function add_payment_method_options() {

		$user = wp_get_current_user();
		$this->check_payment_method_conversion( $user->user_login, $user->ID );
		$method_to_update = '';
		$method_to_delete = '';

		if ( ! $this->user_has_stored_data( $user->ID ) ) {
			return;
		}

		self::update_customer_vault_ids_removing_empty_vault_ids( $user->ID );

		$is_manage_request = ( null !== $this->get_post( 'delete' ) || null !== $this->get_post( 'update' ) );

		if ( $is_manage_request && ! wp_verify_nonce( $this->get_post( 'inspire_payment_method_nonce' ), 'inspire_manage_payment_method' ) ) {

			wc_add_notice( __( 'Your request could not be verified. Please refresh the page and try again.', 'woocommerce-payment-gateway' ), 'error' );

		} elseif ( $this->get_post( 'delete' ) != null ) {

			$method_to_delete = $this->get_post( 'delete' );
			$response         = $this->delete_payment_method( $method_to_delete );

		} elseif ( $this->get_post( 'update' ) != null ) {

			$method_to_update = $this->get_post( 'update' );
			$ccnumber         = $this->get_post( 'edit-cc-number-' . $method_to_update );

			if ( empty( $ccnumber ) || ! ctype_digit( $ccnumber ) ) {

				global $woocommerce;
				wc_add_notice( __( 'Card number is invalid.', 'woocommerce-payment-gateway' ), $notice_type = 'error' );

			} else {

				$ccexp        = $this->get_post( 'edit-cc-exp-' . $method_to_update );
				$expmonth     = substr( $ccexp, 0, 2 );
				$expyear      = substr( $ccexp, -2 );
				$current_year = substr( gmdate( 'Y' ), -2 );

				if ( empty( $ccexp ) || ! ctype_digit( str_replace( '/', '', $ccexp ) ) ||
					$expmonth > 12 || $expmonth < 1 ||
					$expyear < $current_year || $expyear > $current_year + 20 ) {

					global $woocommerce;
					wc_add_notice( __( 'Card expiration date is invalid', 'woocommerce-payment-gateway' ), $notice_type = 'error' );

				} else {

					$response = $this->update_payment_method( $method_to_update, $ccnumber, $ccexp );

				}
			}
		}

		?>

		<h2><?php esc_html_e( 'Saved Payment Methods', 'woocommerce-payment-gateway' ); ?></h2>
		<p><?php esc_html_e( 'This information is stored to save time at the checkout and to pay for subscriptions.', 'woocommerce-payment-gateway' ); ?></p>

		<?php
		$i              = 0;
		$current_method = $this->get_payment_method( $i );

		while ( null != $current_method ) {

			if ( $method_to_delete === $i && 1 == $response['response'] ) {
				$method_to_delete = null;
				continue; 
			} // Skip over a deleted entry

			?>

			<header class="title">

			<h3><?php esc_html_e( 'Payment Method', 'woocommerce-payment-gateway' ); ?> <?php echo esc_html( $i + 1 ); ?></h3>
			<p>

				<button style="float:right" class="button" id="unlock-delete-button-<?php echo esc_attr( $i ); ?>"><?php esc_html_e( 'Delete', 'woocommerce-payment-gateway' ); ?></button>

				<button style="float:right; display:none" class="button" id="cancel-delete-button-<?php echo esc_attr( $i ); ?>"><?php esc_html_e( 'No', 'woocommerce-payment-gateway' ); ?></button>
				<form action="<?php echo esc_url( get_permalink( wc_get_page_id( 'myaccount' ) ) ); ?>" method="post" style="float:right" >
					<?php wp_nonce_field( 'inspire_manage_payment_method', 'inspire_payment_method_nonce' ); ?>
					<input type="submit" value="<?php esc_attr_e( 'Yes', 'woocommerce-payment-gateway' ); ?>" class="button alt" id="delete-button-<?php echo esc_attr( $i ); ?>" style="display:none">
					<input type="hidden" name="delete" value="<?php echo esc_attr( $i ); ?>">
				</form>
				<span id="delete-confirm-msg-<?php echo esc_attr( $i ); ?>" style="float:left; display:none"><?php esc_html_e( 'Are you sure? (Subscriptions renewing with this card will need a new payment method.)', 'woocommerce-payment-gateway' ); ?>&nbsp;</span>

				<button style="float:right" class="button" id="edit-button-<?php echo esc_attr( $i ); ?>" ><?php esc_html_e( 'Edit', 'woocommerce-payment-gateway' ); ?></button>
				<button style="float:right; display:none" class="button" id="cancel-button-<?php echo esc_attr( $i ); ?>" ><?php esc_html_e( 'Cancel', 'woocommerce-payment-gateway' ); ?></button>

				<form action="<?php echo esc_url( get_permalink( wc_get_page_id( 'myaccount' ) ) ); ?>" method="post" >

					<?php wp_nonce_field( 'inspire_manage_payment_method', 'inspire_payment_method_nonce' ); ?>

					<input type="submit" value="<?php esc_attr_e( 'Save', 'woocommerce-payment-gateway' ); ?>" class="button alt" id="save-button-<?php echo esc_attr( $i ); ?>" style="float:right; display:none" >

					<span style="float:left"><?php esc_html_e( 'Credit card:', 'woocommerce-payment-gateway' ); ?>&nbsp;</span>
					<input type="text" style="display:none" id="edit-cc-number-<?php echo esc_attr( $i ); ?>" name="edit-cc-number-<?php echo esc_attr( $i ); ?>" maxlength="16" />
					<span id="cc-number-<?php echo esc_attr( $i ); ?>">
						<?php echo wp_kses( ( $method_to_update === $i && 1 == $response['response'] ) ? ( '<b>' . $ccnumber . '</b>' ) : $current_method->cc_number, array( 'b' => array() ) ); ?>
					</span>
					<br />

					<span style="float:left"><?php __( 'Expiration:', 'woocommerce-payment-gateway' ); ?>&nbsp;</span>
					<input type="text" style="float:left; display:none" id="edit-cc-exp-<?php echo esc_attr( $i ); ?>" name="edit-cc-exp-<?php echo esc_attr( $i ); ?>" maxlength="5" value="MM/YY" />
					<span id="cc-exp-<?php echo esc_attr( $i ); ?>">
					<?php echo wp_kses( ( $method_to_update === $i && 1 == $response['response'] ) ? ( '<b>' . $ccexp . '</b>' ) : substr( $current_method->cc_exp, 0, 2 ) . '/' . substr( $current_method->cc_exp, -2 ), array( 'b' => array() ) ); ?>
					</span>

					<input type="hidden" name="update" value="<?php echo esc_attr( $i ); ?>">

				</form>

			</p>

			</header>
			<?php

			$current_method = $this->get_payment_method( ++$i );

		}
	}

	/**
	 * Display information on the Thank You page
	 *
	 * @param $order
	 */
	function receipt_page( $order ) {
		echo '<p>' . esc_html__( 'Thank you for your order.', 'woocommerce-payment-gateway' ) . '</p>';
	}

	/**
	 * Update a stored billing record with new CC number and expiration
	 *
	 * @param $payment_method
	 * @param $ccnumber
	 * @param $ccexp
	 */
	function update_payment_method( $payment_method, $ccnumber, $ccexp ) {

		global $woocommerce;
		$user                  = wp_get_current_user();
		$customer_vault_ids    = get_user_meta( $user->ID, 'customer_vault_ids', true );
		$new_customer_vault_id = '';

		$id = $customer_vault_ids[ $payment_method ];
		if ( substr( $id, 0, 1 ) == '_' ) {
			// Copy all fields from the Multiple Billing record
			$mb_method       = $this->get_payment_method( $payment_method );
			$inspire_request = (array) $mb_method[0];
			// Make sure values are strings
			foreach ( $inspire_request as $key => $val ) {
				$inspire_request[ $key ] = "$val";
			}
			// Add a new record with the updated details
			$inspire_request['customer_vault']    = 'add_customer';
			$new_customer_vault_id                = $this->random_key();
			$inspire_request['customer_vault_id'] = $new_customer_vault_id;
		} else {
			// Update existing record
			$inspire_request['customer_vault']    = 'update_customer';
			$inspire_request['customer_vault_id'] = $id;
		}

		$inspire_request['username'] = $this->username;
		$inspire_request['password'] = $this->password;
		// Overwrite updated fields
		$inspire_request['cc_number'] = $ccnumber;
		$inspire_request['cc_exp']    = $ccexp;

		$response = $this->post_and_get_response( $inspire_request );

		if ( 1 == $response ['response'] ) {
			if ( substr( $id, 0, 1 ) === '_' ) {
				// Update references
				$customer_vault_ids[ $payment_method ] = $new_customer_vault_id;
				update_user_meta( $user->ID, 'customer_vault_ids', $customer_vault_ids );
			}
			wc_add_notice( __( 'Successfully updated your information!', 'woocommerce-payment-gateway' ), $notice_type = 'success' );
		} else {
			wc_add_notice( __( 'Sorry, there was an error: ', 'woocommerce-payment-gateway' ) . $response['responsetext'], $notice_type = 'error' );
		}
	}

	/**
	 * Delete a stored billing method
	 *
	 * @param $payment_method
	 */
	function delete_payment_method( $payment_method ) {

		global $woocommerce;
		$user               = wp_get_current_user();
		$customer_vault_ids = get_user_meta( $user->ID, 'customer_vault_ids', true );

		$id = $customer_vault_ids[ $payment_method ];
		// If method is Single Billing, actually delete the record
		if ( substr( $id, 0, 1 ) !== '_' ) {

			$inspire_request = array(
				'username'          => $this->username,
				'password'          => $this->password,
				'customer_vault'    => 'delete_customer',
				'customer_vault_id' => $id,
			);
			$response        = $this->post_and_get_response( $inspire_request );
			if ( 1 != $response['response'] ) {
				wc_add_notice( __( 'Sorry, there was an error: ', 'woocommerce-payment-gateway' ) . $response['responsetext'], $notice_type = 'error' );
				return;
			}
		}

		$last_method = count( $customer_vault_ids ) - 1;

		// Update subscription references
		if ( function_exists( 'wcs_get_users_subscriptions' ) ) {
			foreach ( wcs_get_users_subscriptions( $user->ID ) as $subscription ) {
				if ( $this->id !== $subscription->get_payment_method() ) {
					continue;
				}

				$subscription_payment_method = self::get_subscription_payment_method_number( $subscription );

				if ( (string) $subscription_payment_method === (string) $payment_method ) {
					$subscription->update_meta_data( 'payment_method_number', -1 );
					$subscription->save();
				} elseif ( (string) $subscription_payment_method === (string) $last_method ) {
					$subscription->update_meta_data( 'payment_method_number', $payment_method );
					$subscription->save();
				}
			}
		}

		// Delete the reference by replacing it with the last method in the array
		if ( $payment_method < $last_method ) {
			$customer_vault_ids[ $payment_method ] = $customer_vault_ids[ $last_method ];
		}
		unset( $customer_vault_ids[ $last_method ] );
		update_user_meta( $user->ID, 'customer_vault_ids', $customer_vault_ids );

		wc_add_notice( __( 'Successfully deleted your information!', 'woocommerce-payment-gateway' ), $notice_type = 'success' );
	}

	/**
	 * Get the stored card index a subscription renews with.
	 *
	 * @param WC_Subscription $subscription Subscription.
	 *
	 * @return string
	 */
	public static function get_subscription_payment_method_number( $subscription ) {
		$payment_method_number = (string) $subscription->get_meta( 'payment_method_number', true );
		if ( '' !== $payment_method_number ) {
			return $payment_method_number;
		}
		$parent_order = $subscription->get_parent();
		return $parent_order ? (string) $parent_order->get_meta( 'payment_method_number', true ) : '';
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

	/**
	 * Get post data if set
	 *
	 * @param string $name
	 * @return string|null
	 */
	protected function get_post( $name ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Callers verify a nonce first (WooCommerce checkout nonce, or the My Account management nonce in add_payment_method_options()).
		if ( isset( $_POST[ $name ] ) ) {
			return sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return null;
	}

	/**
	 * Generate a string of 36 alphanumeric characters to associate with each saved billing method.
	 *
	 * @return string
	 */
	function random_key() {

		$valid_chars = array( 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'q', 'r', 's', 't', 'u', 'v', 'w', 'x', 'y', 'z', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		$key         = '';
		for ( $i = 0; $i < 36; $i++ ) {
			$key .= $valid_chars[ wp_rand( 0, 61 ) ];
		}
		return $key;
	}

	/**
	 * Update 'customer_vault_ids' meta, removing empty vault ids (cards ending with '1111').
	 * update_customer_vault_ids_removing_empty_vault_ids function.
	 *
	 * @access public
	 * @param int   $user_id User ID
	 * @param array $customer_vault_ids Original array containing Vault IDs.
	 */
	public static function update_customer_vault_ids_removing_empty_vault_ids( $user_id ) {
		
		// Get 'customer_vault_ids' meta saved for this user.
		$customer_vault_ids = get_user_meta( $user_id, 'customer_vault_ids', true );

		if ( is_array( $customer_vault_ids ) ) {

			// Only updates array if there are any empty values.
			if ( in_array( '', $customer_vault_ids ) ) {

				// Create array that will hold the payment method selected (that's closely related to 'customer_vault_ids' meta).
				// This will allow to select the correct payment method after updating 'customer_vault_ids' meta.
				// $payment_method_number_backup = array( 'order_id', 'customer_vault_id' );
				$payment_method_number_backup = array();

				$parent_orders = array();
				if ( function_exists( 'wcs_get_users_subscriptions' ) ) {
					foreach ( wcs_get_users_subscriptions( $user_id ) as $subscription ) {
						$parent_order = $subscription->get_parent();
						if ( $parent_order && 'inspire' === $subscription->get_payment_method() && '' !== (string) $parent_order->get_meta( 'payment_method_number', true ) ) {
							$parent_orders[ $parent_order->get_id() ] = $parent_order;
						}
					}
				}

				// Get the saved customer vault id for each order and save it to the $payment_method_number_backup array
				foreach ( $parent_orders as $order_id => $parent_order ) {
					$payment_method_number                     = $parent_order->get_meta( 'payment_method_number', true );
					$payment_method_number_backup[ $order_id ] = $customer_vault_ids[ $payment_method_number ] ?? '';
				}

				$delete_those_keys = array();
				foreach ( $customer_vault_ids as $key => $value ) {
					if ( empty( $value ) ) {
						$delete_those_keys[] = $key;
					}
				}

				for ( $i = count( $delete_those_keys ) - 1; $i >= 0; $i-- ) {
					array_splice( $customer_vault_ids, $delete_those_keys[ $i ], 1 );
				}

				update_user_meta( $user_id, 'customer_vault_ids', $customer_vault_ids );

				// Update subscriptions to reference the new records
				foreach ( $parent_orders as $order_id => $parent_order ) {

					// If previous payment method was using an empty vault id, set as payment method the first card.
					$vault_id       = $payment_method_number_backup[ $order_id ];
					$vault_id_index = 0;
					if ( '' !== $vault_id ) {
						$vault_id_index = array_search( $vault_id, $customer_vault_ids );
					}

					$parent_order->update_meta_data( 'payment_method_number', $vault_id_index );
					$parent_order->save();
				}
			}
		}
	}
}

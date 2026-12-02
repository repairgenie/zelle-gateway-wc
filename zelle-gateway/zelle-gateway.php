<?php
/**
 * Plugin Name:          Zelle for WooCommerce
 * Description:          Accept Zelle payments that you confirm manually. Customers see your Zelle recipient and the exact total to send; you check your bank and move the order to processing.
 * Version:              1.0.0
 * Requires at least:    6.4
 * Requires PHP:         8.3
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.0
 * Author:               Zelle for WooCommerce
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          zelle-gateway
 * Domain Path:          /languages
 *
 * @package Zelle_Gateway
 */

defined( 'ABSPATH' ) || exit;

define( 'ZELLE_GATEWAY_VERSION', '1.0.0' );
define( 'ZELLE_GATEWAY_FILE', __FILE__ );
define( 'ZELLE_GATEWAY_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare compatibility with WooCommerce features.
 *
 * HPOS (custom order tables) and the Cart/Checkout blocks are both supported.
 *
 * @return void
 */
function zelle_gateway_declare_compatibility() {
	if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		return;
	}

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ZELLE_GATEWAY_FILE, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', ZELLE_GATEWAY_FILE, true );
}
add_action( 'before_woocommerce_init', 'zelle_gateway_declare_compatibility' );

/**
 * Load the plugin text domain.
 *
 * The plugin is distributed as a zip rather than through the WordPress.org
 * plugin directory, so WordPress does not provide language packs for it and
 * the bundled /languages folder (the Domain Path) is loaded here.
 *
 * @return void
 */
function zelle_gateway_load_textdomain() {
	load_plugin_textdomain( 'zelle-gateway', false, dirname( plugin_basename( ZELLE_GATEWAY_FILE ) ) . '/languages' );
}
add_action( 'init', 'zelle_gateway_load_textdomain' );

/**
 * Admin notice shown when WooCommerce is not active.
 *
 * @return void
 */
function zelle_gateway_missing_woocommerce_notice() {
	if ( class_exists( 'WooCommerce' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'Zelle for WooCommerce requires WooCommerce to be installed and active. The Zelle payment method is not available until WooCommerce is active.', 'zelle-gateway' )
	);
}

/**
 * Define the payment gateway class.
 *
 * The class is declared inside this function so that it is only declared once
 * WooCommerce (and its gateway base class) is available.
 *
 * @return void
 */
function zelle_gateway_define_classes() {
	if ( class_exists( 'WC_Gateway_Zelle' ) ) {
		return;
	}

	/**
	 * Zelle payment gateway.
	 *
	 * Manual / offline gateway modelled on the built in "Direct bank transfer"
	 * gateway: the order is placed on hold, the customer is shown the store's
	 * Zelle recipient and instructions, and the store owner confirms the payment
	 * manually before moving the order to processing.
	 */
	class WC_Gateway_Zelle extends WC_Payment_Gateway {

		/**
		 * Gateway id.
		 *
		 * @var string
		 */
		const ID = 'zelle';

		/**
		 * Instructions shown on the thank you page and in emails.
		 *
		 * @var string
		 */
		public $instructions = '';

		/**
		 * Zelle recipient configured for this store.
		 *
		 * @var string
		 */
		public $recipient = '';

		/**
		 * Optional Zelle account name.
		 *
		 * @var string
		 */
		public $account_name = '';

		/**
		 * Optional Zelle email.
		 *
		 * @var string
		 */
		public $zelle_email = '';

		/**
		 * Optional Zelle phone number.
		 *
		 * @var string
		 */
		public $zelle_phone = '';

		/**
		 * Whether the shared front end and admin hooks were registered.
		 *
		 * @var bool
		 */
		protected static $shared_hooks_registered = false;

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->id                 = self::ID;
			$this->has_fields         = false;
			$this->method_title       = __( 'Zelle', 'zelle-gateway' );
			$this->method_description = __( 'Accept Zelle payments that you confirm manually. Orders go on hold, and the customer is shown your Zelle recipient and the exact total to send.', 'zelle-gateway' );
			$this->supports           = array( 'products' );

			$this->init_form_fields();
			$this->init_settings();

			$this->title        = $this->get_option( 'title' );
			$this->description  = $this->get_option( 'description' );
			$this->recipient    = trim( (string) $this->get_option( 'recipient' ) );
			$this->account_name = (string) $this->get_option( 'account_name' );
			$this->zelle_email  = (string) $this->get_option( 'zelle_email' );
			$this->zelle_phone  = (string) $this->get_option( 'zelle_phone' );
			$this->instructions = (string) $this->get_option( 'instructions' );

			self::register_shared_hooks();
		}

		/**
		 * Register the thank you page, email, settings and notice hooks once.
		 *
		 * WooCommerce can create more than one instance of a gateway during a
		 * request, so the hooks are registered a single time and resolve the
		 * current gateway instance when they run.
		 *
		 * @return void
		 */
		protected static function register_shared_hooks() {
			if ( self::$shared_hooks_registered ) {
				return;
			}

			self::$shared_hooks_registered = true;

			add_action( 'woocommerce_update_options_payment_gateways_' . self::ID, array( __CLASS__, 'save_settings' ) );
			add_action( 'woocommerce_thankyou_' . self::ID, array( __CLASS__, 'output_thankyou_page' ) );
			add_action( 'woocommerce_email_before_order_table', array( __CLASS__, 'output_email_instructions' ), 10, 4 );
			add_action( 'admin_notices', array( __CLASS__, 'output_missing_recipient_notice' ) );
		}

		/**
		 * Get the gateway instance WooCommerce is using right now.
		 *
		 * @return WC_Gateway_Zelle
		 */
		public static function get_gateway() {
			if ( function_exists( 'WC' ) ) {
				$woocommerce = WC();

				if ( $woocommerce && ! empty( $woocommerce->payment_gateways ) ) {
					$gateways = $woocommerce->payment_gateways->payment_gateways();

					if ( isset( $gateways[ self::ID ] ) && $gateways[ self::ID ] instanceof self ) {
						return $gateways[ self::ID ];
					}
				}
			}

			return new self();
		}

		/**
		 * Save the gateway settings.
		 *
		 * @return void
		 */
		public static function save_settings() {
			self::get_gateway()->process_admin_options();
		}

		/**
		 * Output the instructions on the order received page.
		 *
		 * @param int $order_id Order id.
		 * @return void
		 */
		public static function output_thankyou_page( $order_id ) {
			self::get_gateway()->thankyou_page( $order_id );
		}

		/**
		 * Output the instructions in order emails.
		 *
		 * @param WC_Order $order         Order object.
		 * @param bool     $sent_to_admin Whether the email is sent to the admin.
		 * @param bool     $plain_text    Whether the email is plain text.
		 * @param WC_Email $email         Email object.
		 * @return void
		 */
		public static function output_email_instructions( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
			self::get_gateway()->email_instructions( $order, $sent_to_admin, $plain_text, $email );
		}

		/**
		 * Output the missing recipient admin notice.
		 *
		 * @return void
		 */
		public static function output_missing_recipient_notice() {
			self::get_gateway()->maybe_show_missing_recipient_notice();
		}

		/**
		 * Register the gateway settings.
		 *
		 * @return void
		 */
		public function init_form_fields() {
			$this->form_fields = array(
				'enabled'      => array(
					'title'   => __( 'Enable/Disable', 'zelle-gateway' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable Zelle', 'zelle-gateway' ),
					'default' => 'no',
				),
				'title'        => array(
					'title'       => __( 'Title', 'zelle-gateway' ),
					'type'        => 'text',
					'description' => __( 'This controls the title which the customer sees during checkout.', 'zelle-gateway' ),
					'default'     => __( 'Zelle', 'zelle-gateway' ),
					'desc_tip'    => true,
				),
				'description'  => array(
					'title'       => __( 'Description', 'zelle-gateway' ),
					'type'        => 'textarea',
					'description' => __( 'Payment method description that the customer sees at checkout.', 'zelle-gateway' ),
					'default'     => __( 'Send payment with Zelle after placing your order. The order is processed once the payment arrives.', 'zelle-gateway' ),
					'desc_tip'    => true,
				),
				'recipient'    => array(
					'title'       => __( 'Zelle recipient (username, email, or phone customers send to)', 'zelle-gateway' ),
					'type'        => 'text',
					'description' => __( 'Required. Enter the Zelle recipient exactly as the account is enrolled with Zelle: a username/tag, an email address, or a phone number. Payments go there and are confirmed manually. Leave it empty and the gateway is hidden at checkout.', 'zelle-gateway' ),
					'default'     => '',
					'desc_tip'    => true,
				),
				'account_name' => array(
					'title'       => __( 'Zelle account name', 'zelle-gateway' ),
					'type'        => 'text',
					'description' => __( 'Optional. Shown in the payment instructions when filled in.', 'zelle-gateway' ),
					'default'     => '',
					'desc_tip'    => true,
				),
				'zelle_email'  => array(
					'title'       => __( 'Zelle email', 'zelle-gateway' ),
					'type'        => 'text',
					'description' => __( 'Optional. Shown in the payment instructions when filled in.', 'zelle-gateway' ),
					'default'     => '',
					'desc_tip'    => true,
				),
				'zelle_phone'  => array(
					'title'       => __( 'Zelle phone', 'zelle-gateway' ),
					'type'        => 'text',
					'description' => __( 'Optional. Shown in the payment instructions when filled in.', 'zelle-gateway' ),
					'default'     => '',
					'desc_tip'    => true,
				),
				'instructions' => array(
					'title'       => __( 'Instructions', 'zelle-gateway' ),
					'type'        => 'textarea',
					'description' => __( 'Full instructions shown on the thank you page and in the on hold and new order emails. Available placeholders: {recipient}, {account_name}, {zelle_email}, {zelle_phone}, {order_number}, {order_total}. A line is left out completely when a placeholder on it has no value.', 'zelle-gateway' ),
					'default'     => __( "Send exactly {order_total} with Zelle to {recipient}.\nAccount name: {account_name}\nZelle email: {zelle_email}\nZelle phone: {zelle_phone}\nPut your order number {order_number} in the Zelle memo/note.\nYour order stays on hold until the payment is received and confirmed.", 'zelle-gateway' ),
					'desc_tip'    => false,
				),
			);
		}

		/**
		 * Render the gateway settings, with a warning when the recipient is missing.
		 *
		 * @return void
		 */
		public function admin_options() {
			if ( ! $this->has_recipient() ) {
				echo '<div class="notice notice-warning inline wc-zelle-settings-warning"><p>';
				echo esc_html__( 'No Zelle recipient is configured. Zelle stays hidden at checkout until you enter the username, email address, or phone number customers should pay.', 'zelle-gateway' );
				echo '</p></div>';
			}

			parent::admin_options();
		}

		/**
		 * Whether a Zelle recipient is configured for this store.
		 *
		 * @return bool
		 */
		public function has_recipient() {
			return '' !== trim( (string) $this->get_option( 'recipient' ) );
		}

		/**
		 * Whether the gateway can be offered at checkout.
		 *
		 * @return bool
		 */
		public function is_available() {
			if ( ! parent::is_available() ) {
				return false;
			}

			return $this->has_recipient();
		}

		/**
		 * Checkout fields: the description plus the recipient the customer sends to.
		 *
		 * @return void
		 */
		public function payment_fields() {
			if ( '' !== trim( (string) $this->description ) ) {
				echo wp_kses_post( wpautop( wptexturize( $this->description ) ) );
			}

			if ( $this->has_recipient() ) {
				echo '<p class="wc-zelle-checkout-recipient">';
				printf(
					/* translators: %s: Zelle recipient (username, email address or phone number). */
					esc_html( __( 'Send to Zelle: %s', 'zelle-gateway' ) ),
					esc_html( $this->recipient )
				);
				echo '</p>';
			}
		}

		/**
		 * Process the payment: put the order on hold and send the customer to the thank you page.
		 *
		 * @param int $order_id Order id.
		 * @return array
		 */
		public function process_payment( $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order instanceof WC_Order ) {
				return array(
					'result'   => 'failure',
					'redirect' => '',
				);
			}

			// Store the recipient used for this order so later settings changes do not rewrite history.
			$order->update_meta_data( '_zelle_recipient', $this->recipient );
			$order->save();

			$order->update_status( 'on-hold', __( 'Awaiting Zelle payment.', 'zelle-gateway' ) );

			wc_reduce_stock_levels( $order_id );

			if ( WC()->cart ) {
				WC()->cart->empty_cart();
			}

			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);
		}

		/**
		 * Instructions shown on the order received (thank you) page.
		 *
		 * @param int $order_id Order id.
		 * @return void
		 */
		public function thankyou_page( $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order instanceof WC_Order ) {
				return;
			}

			$text = $this->get_formatted_instructions( $order );

			if ( '' === trim( $text ) ) {
				return;
			}

			echo '<div class="wc-zelle-instructions" style="border:1px solid #dcdcde;background:#f7f7f7;padding:1em 1.25em;margin:0 0 2em;">';
			echo '<h3 style="margin-top:0;">' . esc_html__( 'Zelle payment instructions', 'zelle-gateway' ) . '</h3>';
			echo wp_kses_post( wpautop( wptexturize( $text ) ) );
			echo '</div>';
		}

		/**
		 * Add the instructions to the customer on hold email and the admin new order email.
		 *
		 * @param WC_Order $order         Order object.
		 * @param bool     $sent_to_admin Whether the email is sent to the admin.
		 * @param bool     $plain_text    Whether the email is plain text.
		 * @param WC_Email $email         Email object.
		 * @return void
		 */
		public function email_instructions( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
			if ( ! $order instanceof WC_Order ) {
				return;
			}

			if ( self::ID !== $order->get_payment_method() ) {
				return;
			}

			$email_id = ( is_object( $email ) && isset( $email->id ) ) ? (string) $email->id : '';
			$allowed  = array( 'customer_on_hold_order', 'new_order' );

			if ( '' !== $email_id && ! in_array( $email_id, $allowed, true ) ) {
				return;
			}

			if ( ! $order->has_status( 'on-hold' ) && 'new_order' !== $email_id ) {
				return;
			}

			$text = $this->get_formatted_instructions( $order, ! $plain_text );

			if ( '' === trim( $text ) ) {
				return;
			}

			if ( $plain_text ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text email body; settings are sanitized on save.
				echo "\n" . wp_strip_all_tags( __( 'Zelle payment instructions', 'zelle-gateway' ) ) . "\n\n";
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text email body; settings are sanitized on save.
				echo wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) . "\n\n";
				return;
			}

			echo '<div class="wc-zelle-email-instructions" style="margin-bottom:2em;">';
			echo '<h2>' . esc_html__( 'Zelle payment instructions', 'zelle-gateway' ) . '</h2>';
			echo wp_kses_post( wpautop( wptexturize( $text ) ) );
			echo '</div>';
		}

		/**
		 * Fill in the instruction placeholders and drop lines with empty values.
		 *
		 * @param WC_Order $order       Order object.
		 * @param bool     $escape_html Whether replacement values should be escaped for HTML output.
		 * @return string
		 */
		public function get_formatted_instructions( $order, $escape_html = true ) {
			$order_number = '';
			$order_total  = '';
			$recipient    = (string) $this->recipient;

			if ( $order instanceof WC_Order ) {
				$order_number = (string) $order->get_order_number();
				$order_total  = html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' );

				// Use the recipient stored on the order so later settings changes do not rewrite history.
				$stored    = (string) $order->get_meta( '_zelle_recipient', true );
				$recipient = '' !== trim( $stored ) ? $stored : $recipient;
			}

			$values = array(
				'{recipient}'    => $recipient,
				'{account_name}' => (string) $this->account_name,
				'{zelle_email}'  => (string) $this->zelle_email,
				'{zelle_phone}'  => (string) $this->zelle_phone,
				'{order_number}' => $order_number,
				'{order_total}'  => $order_total,
			);

			$replacements = array();

			foreach ( $values as $placeholder => $value ) {
				$replacements[ $placeholder ] = $escape_html ? esc_html( $value ) : $value;
			}

			$lines = preg_split( '/\r\n|\r|\n/', (string) $this->instructions );
			$lines = is_array( $lines ) ? $lines : array();
			$kept  = array();

			foreach ( $lines as $line ) {
				$omit = false;

				foreach ( $values as $placeholder => $value ) {
					if ( '' === trim( $value ) && false !== strpos( $line, $placeholder ) ) {
						$omit = true;
						break;
					}
				}

				if ( $omit ) {
					continue;
				}

				$kept[] = strtr( $line, $replacements );
			}

			$text = implode( "\n", $kept );
			$text = preg_replace( '/\n{3,}/', "\n\n", $text );

			return trim( (string) $text );
		}

		/**
		 * Warn the store owner when Zelle is enabled without a recipient.
		 *
		 * @return void
		 */
		public function maybe_show_missing_recipient_notice() {
			if ( ! is_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}

			if ( 'yes' !== $this->enabled || $this->has_recipient() ) {
				return;
			}

			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			if ( ! $screen || 'woocommerce_page_wc-settings' !== $screen->id ) {
				return;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only check of the current settings tab and section.
			$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'checkout';

			if ( 'checkout' !== $tab ) {
				return;
			}

			// The gateway's own settings screen shows an inline warning instead.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only check of the current section.
			if ( ! empty( $_GET['section'] ) ) {
				return;
			}

			echo '<div class="notice notice-warning"><p>';
			echo esc_html__( 'Zelle is enabled but has no recipient. It will not be offered at checkout until you enter the username, email address, or phone number customers should pay.', 'zelle-gateway' );
			echo '</p></div>';
		}
	}
}

/**
 * Define the Cart and Checkout blocks payment method class.
 *
 * Declared separately from the gateway so an installation without the blocks
 * payment API never loads it.
 *
 * @return void
 */
function zelle_gateway_define_blocks_class() {
	if ( class_exists( 'Zelle_Gateway_Blocks_Payment_Method' ) ) {
		return;
	}

	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}

	/**
	 * Zelle integration for the Cart and Checkout blocks.
	 */
	class Zelle_Gateway_Blocks_Payment_Method extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {

		/**
		 * Payment method name, matching the gateway id.
		 *
		 * @var string
		 */
		protected $name = 'zelle';

		/**
		 * Load the saved settings.
		 *
		 * @return void
		 */
		public function initialize() {
			$this->settings = get_option( 'woocommerce_zelle_settings', array() );
		}

		/**
		 * Whether the payment method should be available in the blocks checkout.
		 *
		 * @return bool
		 */
		public function is_active() {
			if ( ! filter_var( $this->get_setting( 'enabled', false ), FILTER_VALIDATE_BOOLEAN ) ) {
				return false;
			}

			return '' !== trim( (string) $this->get_setting( 'recipient', '' ) );
		}

		/**
		 * Register (once) and return the payment method script handle.
		 *
		 * @return array
		 */
		public function get_payment_method_script_handles() {
			$handle = 'zelle-gateway-blocks';

			if ( ! wp_script_is( $handle, 'registered' ) ) {
				wp_register_script(
					$handle,
					ZELLE_GATEWAY_URL . 'assets/js/zelle-blocks.js',
					array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-i18n', 'wp-html-entities' ),
					ZELLE_GATEWAY_VERSION,
					true
				);
			}

			return array( $handle );
		}

		/**
		 * Data passed to the blocks checkout script.
		 *
		 * @return array
		 */
		public function get_payment_method_data() {
			$recipient = trim( (string) $this->get_setting( 'recipient', '' ) );
			$title     = (string) $this->get_setting( 'title', __( 'Zelle', 'zelle-gateway' ) );
			$title     = '' !== trim( $title ) ? $title : __( 'Zelle', 'zelle-gateway' );

			return array(
				'title'         => $title,
				'description'   => (string) $this->get_setting( 'description', '' ),
				'recipientLine' => '' !== $recipient
					/* translators: %s: Zelle recipient (username, email address or phone number). */
					? sprintf( __( 'Send to Zelle: %s', 'zelle-gateway' ), $recipient )
					: '',
			);
		}
	}
}

/**
 * Register the gateway with WooCommerce.
 *
 * @param array $gateways Available gateways.
 * @return array
 */
function zelle_gateway_add_gateway( $gateways ) {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return $gateways;
	}

	zelle_gateway_define_classes();

	$gateways[] = 'WC_Gateway_Zelle';

	return $gateways;
}

/**
 * Register the payment method with the Cart and Checkout blocks.
 *
 * @param object $registry Payment method registry.
 * @return void
 */
function zelle_gateway_register_block_payment_method( $registry ) {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}

	zelle_gateway_define_blocks_class();

	if ( ! class_exists( 'Zelle_Gateway_Blocks_Payment_Method' ) ) {
		return;
	}

	$registry->register( new Zelle_Gateway_Blocks_Payment_Method() );
}

add_filter( 'woocommerce_payment_gateways', 'zelle_gateway_add_gateway' );
add_action( 'woocommerce_blocks_payment_method_type_registration', 'zelle_gateway_register_block_payment_method' );
add_action( 'admin_notices', 'zelle_gateway_missing_woocommerce_notice' );

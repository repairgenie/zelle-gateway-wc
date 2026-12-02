<?php
/**
 * Uninstall routine for Zelle for WooCommerce.
 *
 * Removes the plugin's own settings option and nothing else.
 *
 * @package Zelle_Gateway
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_zelle_settings' );

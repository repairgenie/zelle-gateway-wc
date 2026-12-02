/**
 * Zelle payment method for the WooCommerce Cart and Checkout blocks.
 *
 * Written without a build step: it uses the WordPress and WooCommerce packages
 * that the blocks checkout already loads.
 */
( function () {
	'use strict';

	var registry = window.wc && window.wc.wcBlocksRegistry;
	var settings = window.wc && window.wc.wcSettings;
	var element = window.wp && window.wp.element;

	if ( ! registry || ! settings || ! element ) {
		return;
	}

	var __ = window.wp.i18n && window.wp.i18n.__ ? window.wp.i18n.__ : function ( text ) {
		return text;
	};
	var decodeEntities = window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities
		? window.wp.htmlEntities.decodeEntities
		: function ( text ) {
			return text;
		};

	var getData = function () {
		try {
			if ( typeof settings.getPaymentMethodData === 'function' ) {
				return settings.getPaymentMethodData( 'zelle', {} ) || {};
			}

			if ( typeof settings.getSetting === 'function' ) {
				return settings.getSetting( 'zelle_data', {} ) || {};
			}
		} catch ( error ) {
			return {};
		}

		return {};
	};

	var data = getData();
	var title = decodeEntities( data.title || '' ) || __( 'Zelle', 'zelle-gateway' );

	var Content = function () {
		var children = [];

		if ( data.description ) {
			children.push(
				element.createElement(
					'p',
					{ key: 'description', className: 'wc-zelle-block-description' },
					decodeEntities( data.description )
				)
			);
		}

		if ( data.recipientLine ) {
			children.push(
				element.createElement(
					'p',
					{ key: 'recipient', className: 'wc-zelle-checkout-recipient' },
					decodeEntities( data.recipientLine )
				)
			);
		}

		return element.createElement( 'div', { className: 'wc-zelle-block-payment-fields' }, children );
	};

	var Label = function ( props ) {
		var PaymentMethodLabel = props.components.PaymentMethodLabel;

		return element.createElement( PaymentMethodLabel, { text: title } );
	};

	registry.registerPaymentMethod( {
		name: 'zelle',
		label: element.createElement( Label, {} ),
		content: element.createElement( Content, {} ),
		edit: element.createElement( Content, {} ),
		canMakePayment: function () {
			return true;
		},
		ariaLabel: title,
		supports: {
			features: [ 'products' ],
		},
	} );
}() );

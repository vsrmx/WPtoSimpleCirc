(function() {
	'use strict';

	var registerPlugin          = window.wp && window.wp.plugins && window.wp.plugins.registerPlugin;
	var extensionsRegistry      = window.wc && window.wc.blocksCheckout;

	if ( ! registerPlugin || ! extensionsRegistry ) {
		return;
	}

	var ExperimentalOrderMeta   = extensionsRegistry.ExperimentalOrderMeta;
	var useExtensionCartUpdate  = extensionsRegistry.useExtensionCartUpdate;

	if ( ! ExperimentalOrderMeta ) {
		return;
	}

	var useState   = window.wp.element.useState;
	var useEffect  = window.wp.element.useEffect;

	function SimpleCircAutoRenew( _ref ) {
		var cart        = _ref.cart;
		var extensions  = _ref.extensions;

		var stored = extensions &&
			extensions['wc-simplecirc'] &&
			extensions['wc-simplecirc']['auto_renew'];

		var initial = ( stored === undefined || stored === null ) ? true : ( stored === 1 || stored === true );

		var stateArr   = useState( initial );
		var autoRenew  = stateArr[0];
		var setAutoRenew = stateArr[1];

		// useExtensionCartUpdate pushes the value to the server on every change
		var updateExtensionData;
		try {
			updateExtensionData = useExtensionCartUpdate( {
				namespace : 'wc-simplecirc',
				data      : { auto_renew: autoRenew ? 1 : 0 }
			} );
		} catch(e) {
			// Hook may not be available in all WC versions
		}

		useEffect( function() {
			if ( typeof updateExtensionData === 'function' ) {
				updateExtensionData( { auto_renew: autoRenew ? 1 : 0 } );
			}
		}, [ autoRenew ] );

		return window.wp.element.createElement(
			'div',
			{
				style: {
					marginBottom : '16px',
					padding      : '12px',
					background   : '#f8f8f8',
					borderRadius : '4px'
				}
			},
			window.wp.element.createElement(
				'label',
				{
					style: {
						display    : 'flex',
						alignItems : 'flex-start',
						gap        : '8px',
						cursor     : 'pointer'
					}
				},
				window.wp.element.createElement( 'input', {
					type     : 'checkbox',
					checked  : autoRenew,
					onChange : function( e ) { setAutoRenew( e.target.checked ); },
					style    : { marginTop: '3px', flexShrink: 0 }
				} ),
				window.wp.element.createElement(
					'span',
					null,
					window.wp.element.createElement(
						'strong',
						null,
						'Automatically renew my subscription'
					),
					window.wp.element.createElement( 'br' ),
					window.wp.element.createElement(
						'span',
						{ style: { fontSize: '0.85em', color: '#666' } },
						'Your subscription will be renewed automatically when it expires. You can cancel at any time.'
					)
				)
			)
		);
	}

	registerPlugin( 'wc-simplecirc-auto-renew', {
		render: function() {
			return window.wp.element.createElement(
				ExperimentalOrderMeta,
				{ cart: null, extensions: null },
				window.wp.element.createElement( SimpleCircAutoRenew, null )
			);
		},
		scope: 'woocommerce-checkout'
	} );

})();

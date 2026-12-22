/**
 * Adds the Hum test payment to WooCommerce's block checkout.
 * Plain JavaScript, no build step.
 */
( function () {
	const registry = window.wc && window.wc.wcBlocksRegistry;
	const settingsApi = window.wc && window.wc.wcSettings;
	const element = window.wp && window.wp.element;
	if ( ! registry || ! settingsApi || ! element ) {
		return;
	}

	const decode = ( window.wp.htmlEntities && window.wp.htmlEntities.decodeEntities ) || ( ( text ) => text );
	const settings = settingsApi.getSetting( 'hum_test_payment_data', {} );
	const title = decode( settings.title || 'Hum test payment' );
	const description = decode( settings.description || '' );

	const Content = () => element.createElement( 'p', null, description );

	registry.registerPaymentMethod( {
		name: 'hum_test_payment',
		label: element.createElement( 'span', null, title ),
		ariaLabel: title,
		content: element.createElement( Content ),
		edit: element.createElement( Content ),
		canMakePayment: () => true,
		supports: { features: settings.supports || [ 'products' ] },
	} );
} )();

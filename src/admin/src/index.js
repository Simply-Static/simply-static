import { createRoot } from '@wordpress/element';

import Settings from './settings/Settings';

if ( window.options && window.options.screen === 'simplystatic-settings' ) {
	const container = document.getElementById( 'simplystatic-settings' );
	if ( container ) {
		// wp_localize_script serializes top-level booleans as "1" and "".
		for ( const key of [
			'can_generate',
			'can_manage_settings',
			'can_view_diagnostics',
			'can_view_activity_log',
		] ) {
			const value = window.options[ key ];
			window.options[ key ] =
				value === true || value === 1 || value === '1';
		}
		const settings = createRoot( container );
		settings.render( <Settings /> );
	}
}

export function routeFromHash( hash = window.location.hash ) {
	try {
		const name = decodeURIComponent(
			hash.replace( /^#\/?/, '' ).split( '?' )[ 0 ]
		).trim();
		if ( ! name ) {
			return null;
		}
		if (
			[ 'dashboard', 'overview', 'activity-log', 'generate' ].includes(
				name
			)
		) {
			return '/';
		}
		if (
			name === 'debug' &&
			new URLSearchParams( hash.split( '?' )[ 1 ] ).get( 'section' ) ===
				'Basic Auth'
		) {
			return '/basic-auth';
		}
		return name === 'deploy' ? '/deployment' : '/' + name;
	} catch {
		return null;
	}
}

export function hrefFor( path ) {
	return path === '/' ? '#dashboard' : '#' + path.slice( 1 );
}

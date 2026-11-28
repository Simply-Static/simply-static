const fs = require( 'fs' );
const path = require( 'path' );
const { parse } = require( '@babel/parser' );

// Index translated field labels and their enclosing panels without mounting admin screens.
const screens = {
	general: 'GeneralSettings',
	deployment: 'DeploymentSettings',
	forms: 'FormSettings',
	search: 'SearchSettings',
	optimize: 'Optimize',
	'hide-wp': 'HideWP',
	workflow: 'Workflow',
	'basic-auth': 'BasicAuthSettings',
	debug: 'DebugSettings',
	utilities: 'Utilities',
	uam: 'UAMSettings',
};
const files = Object.values( screens ).map( ( name ) =>
	path.resolve( __dirname, '../src/settings/pages', name + '.jsx' )
);

function text( node ) {
	if ( node?.type === 'JSXExpressionContainer' ) {
		return text( node.expression );
	}
	if ( node?.type === 'StringLiteral' ) {
		return node.value;
	}
	if ( node?.type === 'CallExpression' && node.callee.name === '__' ) {
		return text( node.arguments[ 0 ] );
	}
	return '';
}

function findTitle( node ) {
	if ( node.openingElement?.name.name === 'b' ) {
		return ( node.children || [] ).map( text ).join( '' );
	}
	for ( const child of node.children || [] ) {
		const title = findTitle( child );
		if ( title ) {
			return title;
		}
	}
	return '';
}

function indexScreen( filename ) {
	const ast = parse( fs.readFileSync( filename, 'utf8' ), {
		sourceType: 'module',
		plugins: [ 'jsx' ],
	} );
	const sections = new Map();
	function visit( node, section = '' ) {
		if ( ! node || typeof node !== 'object' ) {
			return;
		}
		if ( Array.isArray( node ) ) {
			node.forEach( ( child ) => visit( child, section ) );
			return;
		}
		const tag = node.openingElement?.name.name;
		const attribute = ( name ) =>
			text(
				node.openingElement.attributes.find(
					( attr ) => attr.name?.name === name
				)?.value
			);
		if ( tag === 'Card' ) {
			section = findTitle(
				node.children.find(
					( child ) =>
						child.openingElement?.name.name === 'CardHeader'
				) || {}
			);
		}
		if ( tag === 'SettingsSection' ) {
			section = attribute( 'title' );
		}
		if ( tag ) {
			let label = '';
			if ( tag === 'legend' ) {
				label = node.children.map( text ).join( '' );
			} else if ( /(?:Control|Field|ClipboardButton)$/.test( tag ) ) {
				label = attribute( 'label' );
			}
			if ( section || label ) {
				if ( ! sections.has( section ) ) {
					sections.set( section, new Set() );
				}
				if ( label && label !== section ) {
					sections.get( section ).add( label );
				}
			}
			node.children.forEach( ( child ) => visit( child, section ) );
		} else {
			for ( const key of Object.keys( node ) ) {
				if ( key !== 'loc' && typeof node[ key ] === 'object' ) {
					visit( node[ key ], section );
				}
			}
		}
	}
	visit( ast.program );
	return Array.from( sections, ( [ title, labels ] ) => [
		title,
		...labels,
	] );
}

module.exports = {
	files,
	build: () =>
		Object.fromEntries(
			Object.keys( screens ).map( ( route, i ) => [
				'/' + route,
				indexScreen( files[ i ] ),
			] )
		),
};

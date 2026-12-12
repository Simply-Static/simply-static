( () => {
	function settings( widget ) {
		try {
			return JSON.parse( widget.dataset.settings );
		} catch {
			return null;
		}
	}

	const filters = Array.from( document.querySelectorAll( '.elementor-widget-taxonomy-filter' ) ).map(
		widget => ( { ...settings( widget ), widget } )
	);
	const grids = Array.from( document.querySelectorAll( '.elementor-widget-loop-grid' ) );

	for ( const filter of filters ) {
		const { widget, selected_element: id, taxonomy, multiple_selection: multiple } = filter;
		if ( ! id || ! taxonomy || ( multiple && multiple !== 'no' ) || filters.some( other => other !== filter && other.selected_element === id ) ) {
			continue;
		}

		const matches = grids.filter( grid => grid.dataset.id === id );
		if ( matches.length !== 1 ) {
			continue;
		}
		const grid = matches[ 0 ];
		const gridSettings = settings( grid );
		if ( ! gridSettings || ( gridSettings.pagination_type && gridSettings.pagination_type !== 'none' ) || grid.querySelector( '.elementor-pagination, .e-load-more-anchor, .e-loop-nothing-found-message' ) ) {
			continue;
		}

		const list = grid.querySelector( '.elementor-loop-container' );
		const items = list && Array.from( list.querySelectorAll( ':scope > .e-loop-item' ) );
		const buttons = Array.from( widget.querySelectorAll( '.e-filter-item[data-filter]' ) );
		const terms = buttons.map( button => button.dataset.filter ).filter( term => term !== '__all' );
		const prefix = taxonomy === 'post_tag' ? 'tag' : taxonomy;
		const hasTerm = ( item, term ) => item.classList.contains( prefix + '-' + term );
		if ( ! items?.length || ! terms.length || terms.some( term => ! items.some( item => hasTerm( item, term ) ) ) ) {
			continue;
		}

		const key = `e-filter-${ id }-${ taxonomy }`;
		const display = items.map( item => item.style.display );
		function render( value ) {
			const selected = terms.includes( value ) ? value : '__all';
			buttons.forEach( button => button.setAttribute( 'aria-pressed', String( button.dataset.filter === selected ) ) );
			items.forEach( ( item, index ) => {
				item.style.display = selected === '__all' || hasTerm( item, selected ) ? display[ index ] : 'none';
			} );
		}

		widget.addEventListener( 'click', event => {
			const button = event.target.closest( '.e-filter-item' );
			if ( ! buttons.includes( button ) ) {
				return;
			}
			event.preventDefault();
			event.stopImmediatePropagation();
			const url = new URL( location.href );
			const term = button.dataset.filter;
			if ( term === '__all' || button.getAttribute( 'aria-pressed' ) === 'true' ) {
				url.searchParams.delete( key );
			} else {
				url.searchParams.set( key, term );
			}
			if ( url.href !== location.href && url.protocol !== 'file:' ) {
				history.pushState( history.state, '', url );
			}
			render( url.searchParams.get( key ) );
		}, true );
		const restore = () => render( new URL( location.href ).searchParams.get( key ) );
		window.addEventListener( 'popstate', restore );
		restore();
	}
} )();

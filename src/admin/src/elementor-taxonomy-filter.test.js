function mount( { grid = {}, filter = {}, term = 'news' } = {} ) {
	document.body.innerHTML = `
		<div class="elementor-widget-taxonomy-filter">
			<button class="e-filter-item" data-filter="news"><span>News</span></button>
			<button class="e-filter-item" data-filter="__all">All</button>
		</div>
		<div class="elementor-widget-loop-grid" data-id="posts">
			<div class="elementor-loop-container">
				<div class="e-loop-item category-${ term }"></div>
				<div class="e-loop-item category-other" style="display:flex"></div>
			</div>
		</div>`;
	const widget = document.querySelector(
		'.elementor-widget-taxonomy-filter'
	);
	widget.dataset.settings = JSON.stringify( {
		selected_element: 'posts',
		taxonomy: 'category',
		...filter,
	} );
	document.querySelector( '.elementor-widget-loop-grid' ).dataset.settings =
		grid === null ? '{' : JSON.stringify( grid );
	const native = jest.fn();
	widget.addEventListener( 'click', native );
	jest.isolateModules( () =>
		require( '../../integrations/elementor/taxonomy-filter' )
	);
	return {
		native,
		news: widget.querySelector( '[data-filter="news"]' ),
		all: widget.querySelector( '[data-filter="__all"]' ),
		other: document.querySelector( '.category-other' ),
	};
}

beforeEach( () =>
	window.history.replaceState( null, '', '/news/?keep=1#posts' )
);

it( 'filters locally, preserves other URL data and restores the initial layout', () => {
	const { native, news, other, all } = mount();
	news.querySelector( 'span' ).click();
	expect( native ).not.toHaveBeenCalled();
	expect( other.style.display ).toBe( 'none' );
	expect( news.getAttribute( 'aria-pressed' ) ).toBe( 'true' );
	expect( window.location.search ).toBe(
		'?keep=1&e-filter-posts-category=news'
	);
	all.click();
	expect( other.style.display ).toBe( 'flex' );
	expect( window.location.search ).toBe( '?keep=1' );
	expect( window.location.hash ).toBe( '#posts' );
} );

it( 'restores shared links and follows browser history', () => {
	window.history.replaceState( null, '', '?e-filter-posts-category=news' );
	const { other, all } = mount();
	expect( other.style.display ).toBe( 'none' );
	window.history.replaceState( null, '', '/news/' );
	window.dispatchEvent( new window.PopStateEvent( 'popstate' ) );
	expect( other.style.display ).toBe( 'flex' );
	expect( all.getAttribute( 'aria-pressed' ) ).toBe( 'true' );
} );

it.each( [
	{ grid: null },
	{ grid: { pagination_type: 'numbers' } },
	{ filter: { multiple_selection: 'yes' } },
	{ filter: { selected_element: 'elsewhere' } },
	{ term: 'missing' },
] )( 'leaves unsupported grids to Elementor: %j', ( options ) => {
	const { native, news, other } = mount( options );
	news.click();
	expect( native ).toHaveBeenCalledTimes( 1 );
	expect( other.style.display ).toBe( 'flex' );
} );

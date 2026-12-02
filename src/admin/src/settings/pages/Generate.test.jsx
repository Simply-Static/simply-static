global.wp = { i18n: {
    __: text => text,
    _n: ( one, many, count ) => count === 1 ? one : many,
    sprintf: ( text, ...args ) => text.replace( /%([12])\$s|%[ds]/g, ( _, slot ) => args[ slot ? Number( slot ) - 1 : 0 ] ),
} };

jest.mock( '../components/Sites', () => () => <p>Network sites</p> );
jest.mock( '../components/OperationsMode', () => () => null );
jest.mock( '../components/ActivityLog', () => () => <p>Setting up</p> );
jest.mock( '../components/ExportLog', () => ( { filters, setFilters, onCounts } ) => {
    const { useEffect } = require( '@wordpress/element' );
    useEffect( () => { onCounts( { total: 32, errors: 2, matching: filters.status ? 2 : 32 } ); }, [ filters, onCounts ] );
    return <div>
        <input aria-label="Search URLs" value={ filters.search } onChange={ event => setFilters( { ...filters, search: event.target.value } ) } />
        <span>{ filters.status === 'errors' ? 'Error URLs' : 'All URLs' }</span>
    </div>;
} );

const { render, screen, fireEvent } = require( '@testing-library/react' );
const { SettingsContext } = require( '../context/SettingsContext' );
const Generate = require( './Generate' ).default;

function renderOverview( reviewChanges = jest.fn() ) {
    return render( <SettingsContext.Provider value={ {
        statusAvailability: 'ready', isRunning: false, lastPush: { result: 'done' },
        lastExportEnd: '2026-11-28 09:00:00', settings: { delivery_method: 'zip' },
    } }>
        <Generate changes={ { state: 'ready', total: 1, refreshIfStale: jest.fn() } } reviewChanges={ reviewChanges } />
    </SettingsContext.Provider> );
}

beforeEach( () => {
    global.options = { can_generate: true, can_manage_settings: true, can_view_activity_log: true };
} );

it( 'opens both logs and connects the summary cards to the changes and error views', () => {
    const reviewChanges = jest.fn();
    renderOverview( reviewChanges );
    expect( screen.getByRole( 'region', { name: 'Activity Log' } ).textContent ).toContain( 'Setting up' );
    expect( screen.getByRole( 'region', { name: 'Export Log' } ).textContent ).toContain( 'All URLs' );
    expect( screen.getByRole( 'status' ).textContent ).toBe( 'Push completed' );
    fireEvent.click( screen.getByRole( 'button', { name: 'Review Changes' } ) );
    expect( reviewChanges ).toHaveBeenCalledTimes( 1 );
    const search = screen.getByRole( 'textbox', { name: 'Search URLs' } );
    fireEvent.change( search, { target: { value: 'old search' } } );
    fireEvent.click( screen.getByRole( 'button', { name: 'Review 2 HTTP errors' } ) );
    expect( search.value ).toBe( '' );
    expect( screen.getByText( 'Error URLs' ) ).not.toBeNull();
    expect( screen.getByText( '2 of 32 URLs' ) ).not.toBeNull();
    expect( document.activeElement ).toBe( screen.getByRole( 'heading', { name: 'Export Log' } ) );
    fireEvent.click( screen.getByRole( 'button', { name: 'Clear filters' } ) );
    expect( screen.getByText( '32 URLs' ) ).not.toBeNull();
} );

it( 'shows logs to a log-only role and hides push and settings data', () => {
    Object.assign( options, { can_generate: false, can_manage_settings: false } );
    renderOverview();
    expect( screen.getByRole( 'region', { name: 'Export Log' } ) ).not.toBeNull();
    expect( screen.queryByText( 'Latest push' ) ).toBeNull();
    expect( screen.queryByText( 'Unpushed changes' ) ).toBeNull();
} );

it( 'shows push status without the log when the role only has publishing access', () => {
    Object.assign( options, { can_view_activity_log: false, can_manage_settings: false } );
    renderOverview();
    expect( screen.getByText( 'Push status' ) ).not.toBeNull();
    expect( screen.queryByRole( 'region', { name: 'Activity Log' } ) ).toBeNull();
    expect( screen.queryByText( 'URLs in export' ) ).toBeNull();
} );

it( 'uses the site list on the network dashboard', () => {
    options.is_network = true;
    renderOverview();
    expect( screen.getByText( 'Network sites' ) ).not.toBeNull();
    expect( screen.queryByRole( 'region', { name: 'Export Log' } ) ).toBeNull();
} );

it( 'links failed diagnostics to the filtered results and respects route access', () => {
    Object.assign( options, { can_view_activity_log: false, can_generate: false, can_manage_settings: false, can_view_diagnostics: true, allowed_pages: [ '/', '/diagnostics' ] } );
    const dashboard = <SettingsContext.Provider value={ { passedChecks: 'no', configs: { Server: {
        Permalinks: { test: true }, Loopback: { test: false },
    } } } }><Generate /></SettingsContext.Provider>;
    const view = render( dashboard );
    expect( screen.getByText( 'Loopback' ) ).not.toBeNull();
    expect( screen.getByRole( 'link', { name: 'Review issues' } ).getAttribute( 'href' ) ).toBe( '#diagnostics?filter=issues' );
    options.allowed_pages = [ '/' ];
    view.unmount();
    render( dashboard );
    expect( screen.queryByText( 'Loopback' ) ).toBeNull();
} );

global.wp = { i18n: { __: text => text, sprintf: ( text, a, b ) => text.replace( '%s', a ).replace( '%1$d', a ).replace( '%2$d', b ) } };

jest.mock( '@wordpress/api-fetch', () => ( { __esModule: true, default: jest.fn() } ) );
jest.mock( '@wordpress/components', () => ( {
    Button: ( { label, children, disabled, onClick } ) => <button disabled={ disabled } onClick={ onClick } aria-label={ label }>{ children }</button>,
    Dashicon: () => null,
    Modal: ( { title, children, onRequestClose } ) => <div role="dialog" aria-label={ title }><button onClick={ onRequestClose }>Close</button>{ children }</div>,
    Notice: ( { children } ) => <p role="alert">{ children }</p>,
    TextControl: () => null,
    ToggleControl: () => null,
    SelectControl: ( { label, value, onChange, disabled, children } ) => <label>{ label }<select value={ value } disabled={ disabled }
        onChange={ event => onChange( event.target.value ) }>{ children }</select></label>,
} ) );
jest.mock( '../../hooks/usePendingChanges', () => () => ( { state: 'ready', total: 0 } ) );
jest.mock( './PublishingControls', () => () => <button>Push</button> );
jest.mock( '../pages/Generate', () => () => null );
jest.mock( '../pages/GeneralSettings', () => () => null );
jest.mock( '../pages/DeploymentSettings', () => () => null );
jest.mock( '../pages/FormSettings', () => () => null );
jest.mock( '../pages/SearchSettings', () => () => null );
jest.mock( '../pages/Optimize', () => () => null );
jest.mock( '../pages/HideWP', () => () => null );
jest.mock( '../pages/Workflow', () => () => null );
jest.mock( '../pages/Diagnostics', () => () => null );
jest.mock( '../pages/Utilities', () => () => null );
jest.mock( '../pages/DebugSettings', () => () => null );
jest.mock( '../pages/UAMSettings', () => () => null );

const { act, fireEvent, render, screen, within } = require( '@testing-library/react' );
const { SettingsContext } = require( '../context/SettingsContext' );
const SettingsPage = require( './SettingsPage' ).default;
const apiFetch = require( '@wordpress/api-fetch' ).default;
const { addFilter, removeFilter } = require( '@wordpress/hooks' );

function renderDashboard( context = {} ) {
    return render( <SettingsContext.Provider value={ { isPro: () => false, isStudio: () => false, ...context } }>
        <SettingsPage />
    </SettingsContext.Provider> );
}

beforeEach( () => {
    global.options = { initial: '/', plan: 'free', can_manage_settings: true, logo: 'logo.svg', integrations: {} };
    window.history.replaceState( null, '', '/' );
    window.localStorage.clear();
    window.matchMedia = jest.fn( () => ( { addEventListener: jest.fn(), removeEventListener: jest.fn() } ) );
    apiFetch.mockReset().mockResolvedValue( { status: 200, data: { total: 0 } } );
} );

describe( 'add-on settings screens', () => {
    beforeEach( () => {
        addFilter( 'ss.dashboard.settingsScreens', 'test/catalog', ( pages, { SettingsSection } ) => [ ...pages, {
            path: '/catalog', title: 'Store catalog', screen: () =>
                <SettingsSection title="Products" initiallyOpen><label>Catalog content</label></SettingsSection>,
        } ] );
        options.allowed_pages = [ '/', '/general', '/catalog' ];
        window.history.replaceState( null, '', '#catalog' );
    } );
    afterEach( () => removeFilter( 'ss.dashboard.settingsScreens', 'test/catalog' ) );

    it( 'opens add-on boxes directly and lists the screen in Settings, mobile navigation and search', () => {
        renderDashboard();
        expect( screen.getByRole( 'heading', { level: 1 } ).textContent ).toBe( 'Store catalog' );
        expect( screen.getByText( 'Catalog content' ).closest( 'details' ).open ).toBe( true );
        expect( within( screen.getByRole( 'navigation', { name: 'Settings' } ) ).getByText( 'Store catalog' ).hash ).toBe( '#catalog' );
        fireEvent.click( screen.getByRole( 'button', { name: 'Dashboard navigation' } ) );
        const menu = screen.getByRole( 'dialog', { name: 'Dashboard navigation' } );
        expect( within( menu ).getByRole( 'link', { name: 'Store catalog' } ).hash ).toBe( '#catalog' );
        fireEvent.click( within( menu ).getByRole( 'button', { name: 'Close' } ) );
        fireEvent.click( screen.getByRole( 'button', { name: 'Search settings' } ) );
        fireEvent.change( screen.getByRole( 'combobox' ), { target: { value: 'catalog' } } );
        expect( screen.getByRole( 'option', { name: /Store catalog/ } ).hash ).toBe( '#catalog' );
    } );

    it.each( [ { allowed_pages: [ '/', '/general' ] }, { can_manage_settings: false }, { is_network: true } ] )(
        'keeps an unauthorized add-on screen out of direct navigation', restrictions => {
            Object.assign( options, restrictions );
            renderDashboard();
            expect( screen.queryByText( 'Store catalog' ) ).toBeNull();
            expect( screen.queryByText( 'Catalog content' ) ).toBeNull();
        }
    );
} );

it( 'docks the original WordPress screen tabs and restores their position on unmount', () => {
    const original = document.createElement( 'div' );
    const tabs = document.createElement( 'div' );
    tabs.id = 'screen-meta-links';
    const next = document.createElement( 'div' );
    original.append( tabs, next );
    document.body.appendChild( original );
    const onClick = jest.fn();
    const buttons = [ 'Screen Options', 'Help' ].map( label => {
        const button = document.createElement( 'button' );
        button.textContent = label;
        button.addEventListener( 'click', onClick );
        tabs.appendChild( button );
        return button;
    } );
    const { unmount } = renderDashboard();
    try {
        const header = within( screen.getByRole( 'banner' ) );
        for ( const button of buttons ) {
            expect( header.getByRole( 'button', { name: button.textContent } ) ).toBe( button );
            fireEvent.click( button );
        }
        expect( onClick ).toHaveBeenCalledTimes( 2 );
        unmount();
        expect( original.firstChild ).toBe( tabs );
        expect( tabs.nextSibling ).toBe( next );
    } finally {
        original.remove();
    }
} );

it( 'uses the native close action when an open Help panel loses its mobile trigger', () => {
    const fixture = document.createElement( 'div' );
    fixture.innerHTML = '<div id="contextual-help-wrap" tabindex="-1"></div><div id="screen-meta-links">' +
        '<button id="contextual-help-link" aria-controls="contextual-help-wrap" aria-expanded="true">Help</button></div>';
    document.body.appendChild( fixture );
    const help = fixture.querySelector( 'button' );
    const close = jest.fn();
    help.addEventListener( 'click', close );
    const media = Object.assign( new EventTarget(), { matches: false } );
    window.matchMedia = () => media;
    const { unmount } = renderDashboard();
    try {
        expect( close ).not.toHaveBeenCalled();
        fixture.querySelector( '#contextual-help-wrap' ).focus();
        media.matches = true;
        act( () => media.dispatchEvent( new Event( 'change' ) ) );
        expect( close ).toHaveBeenCalledTimes( 1 );
        expect( document.activeElement ).toBe( screen.getByRole( 'button', { name: 'Search settings' } ) );
    } finally {
        unmount();
        fixture.remove();
    }
} );

it( 'links an administrator with an older Pro installation to WordPress updates', () => {
    options.pro_dashboard_update_url = '/wp-admin/update-core.php';
    renderDashboard();
    expect( screen.getByRole( 'link', { name: 'View plugin updates' } ).getAttribute( 'href' ) ).toBe( options.pro_dashboard_update_url );
} );

it( 'opens General for an old Studio deployment link and omits Deployment from navigation and search', () => {
    window.history.replaceState( null, '', '#deploy' );
    renderDashboard( { isStudio: () => true } );
    expect( screen.getByRole( 'heading', { level: 1 } ).textContent ).toBe( 'General' );
    expect( window.location.hash ).toBe( '#general' );
    expect( screen.queryByRole( 'link', { name: 'Deployment' } ) ).toBeNull();
    fireEvent.click( screen.getByRole( 'button', { name: 'Search settings' } ) );
    fireEvent.change( screen.getByRole( 'combobox' ), { target: { value: 'Deployment' } } );
    expect( screen.queryByRole( 'option', { name: /Deployment/ } ) ).toBeNull();
} );

it( 'keeps Deployment available for Studio sites with an explicit override', () => {
    options.allow_studio_deployment_settings = true;
    window.history.replaceState( null, '', '#deployment' );
    renderDashboard( { isStudio: () => true } );
    expect( screen.getByRole( 'heading', { level: 1 } ).textContent ).toBe( 'Deployment' );
} );

it( 'resolves an existing deployment link and follows browser hash navigation', () => {
    window.history.replaceState( null, '', '#deploy' );
    Object.assign( options, { site_name: 'ACME', static_site_url: 'https://static.example.org' } );
    renderDashboard();
    expect( screen.getByRole( 'heading', { level: 1 } ).textContent ).toBe( 'Deployment' );
    const breadcrumb = screen.getByRole( 'navigation', { name: 'Breadcrumb' } );
    expect( breadcrumb.textContent ).toBe( 'SettingsDeployment' );
    expect( within( breadcrumb ).getByRole( 'link', { name: 'Settings' } ).getAttribute( 'href' ) ).toBe( '#general' );
    expect( breadcrumb.contains( screen.getByRole( 'link', { name: 'View static site' } ) ) ).toBe( false );
    expect( screen.getByRole( 'link', { name: 'View static site' } ).getAttribute( 'href' ) ).toBe( options.static_site_url );
    const docs = screen.getByRole( 'link', { name: 'Documentation' } );
    expect( new URL( docs.href ).searchParams.get( 'utm_content' ) ).toBe( 'deployment-footer-documentation' );
    const home = screen.getByRole( 'link', { name: 'Simply Static dashboard' } );
    expect( home.getAttribute( 'href' ) ).toBe( '#dashboard' );
    expect( home.querySelector( 'img' ).getAttribute( 'src' ) ).toBe( options.logo );
    act( () => {
        window.history.replaceState( null, '', '#/activity-log' );
        window.dispatchEvent( new HashChangeEvent( 'hashchange' ) );
    } );
    expect( screen.getByRole( 'heading', { level: 1 } ).textContent ).toBe( 'Dashboard' );
    expect( breadcrumb.textContent ).toBe( 'Dashboard' );
    expect( docs.href ).toBe( 'https://docs.simplystatic.com/?utm_source=plugin&utm_medium=settings&utm_campaign=resources&utm_content=dashboard-footer-documentation' );
    expect( screen.getByRole( 'link', { name: 'Tutorials' } ).href ).toBe( 'https://simplystatic.com/tutorials/?utm_source=plugin&utm_medium=settings&utm_campaign=resources&utm_content=dashboard-footer-tutorials' );
} );

it( 'attributes each product link to its integration card or feature setting', () => {
    options.integrations = {
        github: { id: 'github', name: 'GitHub', pro: true, products: 'pro' },
        wpforms: { id: 'wpforms', name: 'WPForms', category: 'forms', pro: true },
        snapshot: { id: 'static-snapshot', name: 'Static Snapshots' },
    };
    window.history.replaceState( null, '', '#integrations' );
    renderDashboard( { settings: {} } );
    function productLink( name, product ) {
        const card = within( screen.getByRole( 'heading', { name } ).closest( 'article' ) );
        return new URL( card.getByRole( 'link', { name: 'Included with Simply Static ' + product } ).href );
    }
    for ( const [ product, path ] of [ [ 'Pro', '/plugin/' ], [ 'Studio', '/studio/' ] ] ) {
        const link = productLink( 'WPForms', product );
        expect( link.origin + link.pathname ).toBe( 'https://simplystatic.com' + path );
        expect( Object.fromEntries( link.searchParams ) ).toEqual( {
            utm_source: 'plugin', utm_medium: 'settings', utm_campaign: product.toLowerCase(), utm_content: 'integrations-wpforms',
        } );
    }
    expect( productLink( 'GitHub', 'Pro' ).searchParams.get( 'utm_content' ) ).toBe( 'integrations-github' );
    expect( productLink( 'Static Snapshots', 'Studio' ).searchParams.get( 'utm_content' ) ).toBe( 'integrations-static-snapshot' );

    act( () => {
        window.history.replaceState( null, '', '#basic-auth' );
        window.dispatchEvent( new HashChangeEvent( 'hashchange' ) );
    } );
    const link = screen.getByRole( 'link', { name: 'Included with Simply Static Pro' } );
    expect( new URL( link.href ).searchParams.get( 'utm_content' ) ).toBe( 'basic-auth-enable-basic-auth' );
} );

it.each( [ '#dashboard', '#overview', '#generate' ] )( 'opens the dashboard from a settings bookmark with %s', hash => {
    options.initial = '/general';
    window.history.replaceState( null, '', hash );
    renderDashboard();
    expect( screen.getByRole( 'heading', { level: 1 } ).textContent ).toBe( 'Dashboard' );
} );

it( 'finds the dashboard by its current and former names', () => {
    renderDashboard();
    fireEvent.click( screen.getByRole( 'button', { name: 'Search settings' } ) );
    for ( const value of [ 'Dashboard', 'overview' ] ) {
        fireEvent.change( screen.getByRole( 'combobox' ), { target: { value } } );
        expect( screen.getByRole( 'option', { name: 'Dashboard' } ).getAttribute( 'href' ) ).toBe( '#dashboard' );
    }
} );

it( 'restores an allowed saved route on reload', () => {
    window.localStorage.setItem( 'ss-initial-page', '/integrations' );
    renderDashboard();
    expect( screen.getByRole( 'heading', { level: 1 } ).textContent ).toBe( 'Integrations' );
    expect( window.location.hash ).toBe( '#integrations' );
    expect( window.localStorage.getItem( 'ss-initial-page' ) ).toBeNull();
} );

it.each( [
    [ 'yes', { Server: { Permalinks: { test: true } } }, '1/1', '1 of 1 passed', '#diagnostics' ],
    [ 'no', { Server: { Permalinks: { test: true }, Loopback: { test: false } } }, '1/2', 'Needs attention', '#diagnostics?filter=issues' ],
    [ 'unavailable', {}, '', 'Diagnostics are unavailable.', '#diagnostics' ],
    [ 'empty', {}, '', 'No checks were returned.', '#diagnostics' ],
    [ null, {}, '', 'Loading checks…', '#diagnostics' ],
] )( 'shows the %s diagnostic state once in the toolbar', ( passedChecks, configs, score, description, href ) => {
    options.can_view_diagnostics = true;
    renderDashboard( { configs, passedChecks } );
    const header = screen.getByRole( 'banner' );
    const link = within( header ).getByRole( 'link', { name: /Diagnostics/ } );
    expect( link.textContent ).toBe( score );
    expect( link.getAttribute( 'aria-label' ) ).toContain( description );
    expect( link.getAttribute( 'href' ) ).toBe( href );
    expect( within( header ).queryByRole( 'option', { name: 'Diagnostics' } ) ).toBeNull();
} );

it( 'limits both navigation menus to allowed screens and hides publishing for a settings-only role', () => {
    Object.assign( options, { initial: '/general', allowed_pages: [ '/general', '/integrations', '/uam' ], uam_enabled: false, can_generate: false } );
    window.history.replaceState( null, '', '#uam' );
    renderDashboard();
    expect( screen.getByRole( 'heading', { level: 1 } ).textContent ).toBe( 'General' );
    fireEvent.click( screen.getByRole( 'button', { name: 'Dashboard navigation' } ) );
    const menu = screen.getByRole( 'dialog', { name: 'Dashboard navigation' } );
    expect( within( menu ).getAllByRole( 'link' ).map( link => link.hash ) ).toEqual( [ '#general', '#integrations' ] );
    expect( screen.queryByRole( 'link', { name: 'Diagnostics' } ) ).toBeNull();
    expect( screen.queryByRole( 'link', { name: 'Simply Static dashboard' } ) ).toBeNull();
    expect( screen.queryByRole( 'button', { name: 'Push' } ) ).toBeNull();
} );

it( 'shows network management without site-specific publishing or environment controls', () => {
    options.is_network = true;
    renderDashboard();
    expect( screen.getByRole( 'heading', { level: 1 } ).textContent ).toBe( 'Network dashboard' );
    expect( screen.queryByRole( 'combobox' ) ).toBeNull();
    expect( screen.queryByRole( 'button', { name: 'Push' } ) ).toBeNull();
} );

function renderEnvironments( context = {} ) {
    Object.assign( options, {
        plan: 'pro',
        environments: { live: 'Production', qa: 'Staging' },
        current_environment: 'live',
    } );
    const view = renderDashboard( { isPro: () => true, canRunIntegration: () => true, ...context } );
    fireEvent.click( screen.getByTitle( 'Switch environment' ) );
    return view;
}

it( 'locks the settings during a switch and restores them after a failed request', async () => {
    let reject;
    apiFetch.mockImplementation( () => new Promise( ( resolve, rejectRequest ) => { reject = rejectRequest; } ) );
    renderEnvironments();
    fireEvent.change( screen.getByLabelText( 'Environment', { selector: 'select' } ), { target: { value: 'qa' } } );
    expect( apiFetch ).toHaveBeenCalledWith( { path: '/simplystatic/v1/environment', method: 'PUT', data: { version: 'qa' } } );
    expect( document.querySelector( 'main fieldset' ).disabled ).toBe( true );
    await act( async () => reject( { message: 'Switch failed' } ) );
    expect( screen.getByRole( 'alert' ).textContent ).toBe( 'Switch failed' );
    expect( document.querySelector( 'main fieldset' ).disabled ).toBe( false );
    expect( screen.getByTitle( 'Switch environment' ).textContent ).toBe( 'Production' );
} );

it( 'updates the header after a Pro rename and locks changes on a paused Studio export', () => {
    const { container } = renderEnvironments( { isPaused: true, isStudio: () => true } );
    expect( screen.getByLabelText( 'Environment', { selector: 'select' } ).disabled ).toBe( true );
    expect( screen.queryByRole( 'button', { name: 'Create an environment' } ) ).toBeNull();
    expect( container.querySelector( '[data-ss-environment-sidebar-slot]' ) ).not.toBeNull();
    act( () => document.dispatchEvent( new CustomEvent( 'ssp:environments-updated', {
        detail: { current_environment: 'live', environments: { live: 'Public site', qa: 'Staging' } },
    } ) ) );
    expect( screen.getByTitle( 'Switch environment' ).textContent ).toBe( 'Public site' );
} );

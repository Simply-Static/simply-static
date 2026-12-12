jest.mock( '@wordpress/components', () => ( {
    ToggleControl: () => <input type="checkbox" />,
    Popover: ( { children } ) => children,
} ) );
jest.mock( '../components/SaveSettingsButton', () => () => null );
jest.mock( '../context/SettingsContext', () => ( { SettingsContext: require( 'react' ).createContext( {} ) } ) );

global.wp = { i18n: { __: label => label } };
const { render, screen, within } = require( '@testing-library/react' );
const { SettingsContext } = require( '../context/SettingsContext' );
const { searchWorkspace } = require( '../components/WorkspaceSearch' );
const IntegrationsSettings = require( './IntegrationsSettings' ).default;

it( 'shows the JetSmartFilters logo even when the plugin is missing', () => {
    global.options = { plan: 'pro', integration_logos_url: '/logos', integrations: {
        jet: { id: 'jet-smart-filters', name: 'JetSmartFilters', can_run: false, category: 'headless' },
    } };
    render( <SettingsContext.Provider value={ { settings: { integrations: [] } } }>
        <IntegrationsSettings />
    </SettingsContext.Provider> );
    const card = screen.getByText( 'JetSmartFilters' ).closest( 'article' );
    expect( card.querySelector( 'img' ).getAttribute( 'src' ) ).toBe( '/logos/jet-smart-filters.png' );
} );

it( 'offers Pro or Studio for Borlabs Cookie without a Free toggle', () => {
    global.options = { plan: 'free', integrations: {
        borlabs: { id: 'borlabs-cookie', name: 'Borlabs Cookie', pro: true, products: 'both', can_run: true, site_mode: 'headless' },
    } };
    render( <SettingsContext.Provider value={ { settings: { integrations: [] } } }>
        <IntegrationsSettings />
    </SettingsContext.Provider> );
    const card = screen.getByText( 'Borlabs Cookie' ).closest( 'article' );
    expect( within( card ).getAllByRole( 'link' ).map( link => link.textContent ) ).toEqual( [ 'Pro', 'Studio' ] );
    expect( within( card ).getByText( 'or' ) ).toBeTruthy();
    expect( within( card ).getByRole( 'button', { name: 'Headless' } ) ).toBeTruthy();
    expect( within( card ).queryByRole( 'checkbox' ) ).toBeNull();
} );

it( 'lists searchable automatic builders and shows their status independently of saved toggles', () => {
    const builder = { id: 'beaver-builder', name: 'Beaver Builder', always_active: true, hidden: false, can_run: true, active: true };
    global.options = { plan: 'free', integrations: {
        beaver: builder,
        oxygen: { ...builder, id: 'oxygen-builder', name: 'Oxygen Builder', active: false, can_run: false },
        internal: { ...builder, id: 'internal', name: 'Internal Builder', hidden: true },
    } };
    render( <SettingsContext.Provider value={ { settings: { integrations: [] } } }>
        <IntegrationsSettings integrationName="Builder" />
    </SettingsContext.Provider> );

    const beaver = screen.getByRole( 'heading', { name: 'Beaver Builder' } ).closest( 'article' );
    expect( within( beaver ).getByText( 'Active automatically' ) ).toBeTruthy();
    expect( screen.getByText( 'Not detected' ) ).toBeTruthy();
    expect( screen.queryByRole( 'checkbox' ) ).toBeNull();
    expect( screen.queryByText( 'Internal Builder' ) ).toBeNull();

    const groups = [ { label: 'Settings', pages: [ { path: '/integrations', title: 'Integrations' } ] } ];
    expect( searchWorkspace( groups, 'builder' ).map( result => result.href ) ).toEqual( [
        '#integrations?integration=beaver-builder', '#integrations?integration=oxygen-builder',
    ] );
} );

it( 'groups cards by category, flags only headless-only non-form integrations and uses the shared Forms setting', () => {
    const { fireEvent } = require( '@testing-library/react' );
    const form = { category: 'forms', pro: true };
    global.options = { plan: 'pro', allowed_pages: [ '/forms' ], integration_logos_url: '/logos', integrations: {
        sureforms: { ...form, id: 'sureforms', name: 'SureForms', site_mode: 'headless', can_run: false },
        wpforms: { ...form, id: 'wpforms', name: 'WPForms', description: 'Delivers submissions to your webhook.', site_mode: 'both', can_run: true },
        yoast: { id: 'yoast', name: 'Yoast', category: 'static' },
        builder: { id: 'elementor', name: 'Elementor', category: 'static' },
        consent: { id: 'termageddon-usercentrics', name: 'Termageddon', category: 'static' },
        borlabs: { id: 'borlabs-cookie', name: 'Borlabs Cookie', category: 'headless' },
        analytics: { id: 'koko-analytics', name: 'Koko Analytics', category: 'headless' },
        extension: { id: 'custom', name: 'Custom extension', category: 'third-party', site_mode: 'headless' },
    } };
    const catalog = useForms => <SettingsContext.Provider value={ { settings: { use_forms: useForms, integrations: [] } } }>
        <IntegrationsSettings />
    </SettingsContext.Provider>;
    const { rerender } = render( catalog( false ) );
    const headings = () => screen.getAllByRole( 'heading', { level: 3 } ).map( h => h.textContent );
    expect( headings() ).toEqual( [ 'WPForms', 'SureForms', 'Elementor', 'Yoast', 'Borlabs Cookie', 'Koko Analytics', 'Termageddon', 'Custom extension' ] );
    expect( screen.getByText( 'Borlabs Cookie' ).closest( 'article' ).querySelector( 'img' ).getAttribute( 'src' ) )
        .toBe( '/logos/borlabs-cookie.png' );
    for ( const label of [ 'Static', 'Headless' ] ) {
        expect( within( screen.getByRole( 'group', { name: 'Integration category' } ) ).queryByRole( 'button', { name: label } ) ).toBeNull();
        expect( screen.queryByRole( 'heading', { name: label } ) ).toBeNull();
    }
    expect( screen.queryByRole( 'combobox' ) ).toBeNull();
    const flaggedNames = () => screen.queryAllByText( 'Headless', { exact: true } ).map( badge =>
        within( badge.closest( 'article' ) ).getByRole( 'heading' ).textContent );
    expect( flaggedNames() ).toEqual( [ 'Borlabs Cookie', 'Koko Analytics', 'Custom extension' ] );
    const badge = within( screen.getByText( 'Koko Analytics' ).closest( 'article' ) ).getByRole( 'button', { name: 'Headless' } );
    fireEvent.click( badge );
    const help = screen.getByRole( 'tooltip' );
    expect( help.textContent ).toContain( 'WordPress must stay online and reachable' );
    expect( badge.getAttribute( 'aria-describedby' ) ).toBe( help.id );
    fireEvent.keyDown( document, { key: 'Escape' } );
    expect( screen.queryByRole( 'tooltip' ) ).toBeNull();
    expect( screen.queryByText( 'Static', { exact: true } ) ).toBeNull();
    expect( screen.queryByText( 'Static + Headless', { exact: true } ) ).toBeNull();
    expect( screen.getByText( 'Termageddon' ).closest( 'article' ).querySelector( 'img' ).getAttribute( 'src' ) )
        .toBe( '/logos/termageddon-usercentrics.png' );
    fireEvent.click( screen.getByRole( 'button', { name: 'Forms' } ) );
    expect( headings() ).toEqual( [ 'WPForms', 'SureForms' ] );
    expect( flaggedNames() ).toEqual( [] );
    expect( screen.getByText( 'Forms disabled' ) ).toBeTruthy();
    expect( screen.getByText( 'Delivers submissions to your webhook.' ) ).toBeTruthy();
    expect( screen.getByText( 'Not detected' ) ).toBeTruthy();
    expect( screen.getByRole( 'link', { name: 'Forms settings' } ).getAttribute( 'href' ) ).toBe( '#forms' );
    expect( screen.queryByRole( 'checkbox' ) ).toBeNull();
    rerender( catalog( true ) );
    expect( screen.getByText( 'Forms enabled' ) ).toBeTruthy();
    global.options.plan = 'free';
    rerender( catalog( true ) );
    expect( screen.getByText( 'Detected' ) ).toBeTruthy();
    expect( screen.queryByText( 'Forms enabled' ) ).toBeNull();
    for ( const [ filter, expected ] of [
        [ 'SEO', [ 'Yoast' ] ], [ 'Page Builders', [ 'Elementor' ] ],
        [ 'Analytics & Consent', [ 'Borlabs Cookie', 'Koko Analytics', 'Termageddon' ] ], [ 'Utilities', [ 'Custom extension' ] ],
    ] ) {
        fireEvent.click( screen.getByRole( 'button', { name: filter } ) );
        expect( headings() ).toEqual( expected );
    }
    fireEvent.change( screen.getByRole( 'searchbox' ), { target: { value: 'no match' } } );
    expect( screen.getByText( 'No integrations found.' ) ).toBeTruthy();
} );

it.each( [ undefined, '' ] )( 'keeps third-party WooCommerce cards in Utilities when the add-on flag is %p', active => {
    global.options = { woocommerce_addon_active: active, integrations: {
        thirdParty: { id: 'third-party', name: 'Third-party integration', category: 'woocommerce' },
    } };
    render( <SettingsContext.Provider value={ { settings: {} } }><IntegrationsSettings /></SettingsContext.Provider> );
    expect( screen.queryByRole( 'button', { name: 'WooCommerce' } ) ).toBeNull();
    expect( screen.queryByRole( 'heading', { name: 'WooCommerce' } ) ).toBeNull();
    const utilities = screen.getByRole( 'heading', { name: 'Utilities' } ).closest( 'section' );
    expect( within( utilities ).getByRole( 'heading', { name: 'Third-party integration' } ) ).toBeTruthy();
} );

it( 'shows the WooCommerce filter when the add-on is active and has visible integrations', () => {
    const { fireEvent } = require( '@testing-library/react' );
    const feed = { id: 'sswc-product-feeds', name: 'Google Product Feed', category: 'woocommerce', always_active: true, hidden: true };
    global.options = { woocommerce_addon_active: '1', integrations: { feed, seo: { id: 'yoast', name: 'Yoast' } } };
    const catalog = () => <SettingsContext.Provider value={ { settings: {} } }><IntegrationsSettings /></SettingsContext.Provider>;
    const { rerender } = render( catalog() );
    expect( screen.queryByRole( 'button', { name: 'WooCommerce' } ) ).toBeNull();
    options.integrations.feed = { ...feed, hidden: false, can_run: true, active: true };
    rerender( catalog() );
    fireEvent.click( screen.getByRole( 'button', { name: 'WooCommerce' } ) );
    expect( screen.getByRole( 'heading', { name: 'Google Product Feed' } ) ).toBeTruthy();
    expect( screen.getByText( 'Active automatically' ) ).toBeTruthy();
    expect( screen.queryByRole( 'heading', { name: 'Yoast' } ) ).toBeNull();
} );

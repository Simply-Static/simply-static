jest.mock( '@wordpress/components', () => ( {
    ToggleControl: () => <input type="checkbox" />,
    Popover: ( { children } ) => children,
} ) );
jest.mock( '../components/SaveSettingsButton', () => () => null );
jest.mock( '../context/SettingsContext', () => ( { SettingsContext: require( 'react' ).createContext( {} ) } ) );

global.wp = { i18n: require( '@wordpress/i18n' ) };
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

// Simply_Static_WooCommerce\Integrations::cards() at 35d594f.
const wooCards = [
    [ 'advanced-product-fields', 'Studio Wombat' ],
    [ 'woocommerce-product-tables', 'Studio Wombat', 'studio-wombat' ],
    [ 'product-search-woocommerce-pro', 'Studio Wombat', 'studio-wombat' ],
    [ 'product-addons', 'Woo · Woo Marketplace' ],
    [ 'subscriptions', 'Woo · Woo Marketplace' ],
    [ 'product-bundles', 'Woo · Woo Marketplace' ],
    [ 'bookings', 'Woo · Woo Marketplace' ],
    [ 'extra-product-options', 'ThemeComplete · CodeCanyon' ],
    [ 'request-a-quote', 'YITH' ],
    [ 'woocommerce-discount-pricing', 'Studio Wombat', 'studio-wombat' ],
    [ 'woocommerce-quantity-manager-pro', 'Studio Wombat', 'studio-wombat' ],
    [ 'dynamic-pricing', 'YITH' ],
    [ 'multi-currency', 'VillaTheme · CodeCanyon' ],
    [ 'smart-coupons', 'StoreApps · Woo Marketplace' ],
    [ 'conditional-shipping-payments', 'Woo · Woo Marketplace' ],
    [ 'table-rate-shipping', 'Woo · Woo Marketplace' ],
    [ 'woopayments', 'Woo · Woo Marketplace' ],
    [ 'stripe', 'Stripe · Woo Marketplace' ],
    [ 'measurement-price', 'SkyVerge · Woo Marketplace' ],
    [ 'product-feeds', 'Ademti Software · Woo Marketplace' ],
];

it.each( wooCards )( 'ships a local decorative mark and credits the publisher of %s', ( slug, byline, logo = 'sswc-' + slug ) => {
    const id = 'sswc-' + slug;
    const card = { id, name: slug, category: 'woocommerce', always_active: true, hidden: false, can_run: false };
    global.options = { woocommerce_addon_active: '1', integration_logos_url: '/logos', integrations: { card } };
    render( <SettingsContext.Provider value={ { settings: {} } }><IntegrationsSettings /></SettingsContext.Provider> );
    const article = screen.getByRole( 'article' );
    const filename = logo + '.png';
    const img = article.querySelector( 'img' );
    expect( img.getAttribute( 'src' ) ).toBe( '/logos/' + filename );
    expect( img.alt ).toBe( '' );
    expect( img.closest( '[aria-hidden="true"]' ) ).toBeTruthy();
    expect( within( article ).getByRole( 'heading', { name: slug } ) ).toBeTruthy();
    expect( within( article ).getByText( 'By ' + byline ) ).toBeTruthy();
    expect( within( article ).getByText( 'Not detected' ) ).toBeTruthy();
    expect( within( article ).queryByRole( 'checkbox' ) ).toBeNull();

    const file = require( 'path' ).resolve( __dirname, '../../../../../assets/integrations', filename );
    const png = require( 'fs' ).readFileSync( file );
    expect( png.toString( 'hex', 0, 8 ) ).toBe( '89504e470d0a1a0a' );
    expect( png.readUInt32BE( 16 ) ).toBeGreaterThanOrEqual( 64 );
    expect( png.readUInt32BE( 20 ) ).toBeGreaterThanOrEqual( 64 );
} );

it.each( [
    [ 'sswc-unknown', 'woocommerce', '1' ],
    [ 'sswc-../../other', 'woocommerce', '1' ],
    [ 'studio-wombat', 'woocommerce', '1' ],
    [ 'sswc-stripe', 'utilities', '1' ],
    [ 'sswc-stripe', 'woocommerce', '' ],
] )( 'does not infer branding for %s in %s with add-on flag %p', ( id, category, active ) => {
    const card = { id, category, name: 'WooCommerce Stripe Gateway', site_mode: 'headless' };
    global.options = { woocommerce_addon_active: active, integration_logos_url: '/logos', integrations: { card } };
    render( <SettingsContext.Provider value={ { settings: {} } }><IntegrationsSettings /></SettingsContext.Provider> );
    const article = screen.getByRole( 'article' );
    expect( article.querySelector( 'img, .ss-integration-source' ) ).toBeNull();
    expect( article.querySelector( '.ss-icon-settings' ) ).toBeTruthy();
    expect( within( article ).getByRole( 'button', { name: 'Headless' } ) ).toBeTruthy();
} );

it( 'preserves publisher and active status when the logo is unavailable or fails', () => {
    const { fireEvent } = require( '@testing-library/react' );
    const card = { id: 'sswc-bookings', category: 'woocommerce', always_active: true, hidden: false, active: true, can_run: true };
    global.options = { woocommerce_addon_active: '1', whitelabel: {}, integrations: { card } };
    const catalog = () => <SettingsContext.Provider value={ { settings: { integrations: [] } } }><IntegrationsSettings /></SettingsContext.Provider>;
    const { rerender } = render( catalog() );
    const article = screen.getByRole( 'article' );
    expect( article.querySelector( 'img' ) ).toBeNull();
    options.integration_logos_url = '/logos';
    rerender( catalog() );
    fireEvent.error( article.querySelector( 'img' ) );
    expect( article.querySelector( 'img' ) ).toBeNull();
    expect( article.querySelector( '.ss-icon-settings' ) ).toBeTruthy();
    expect( within( article ).getByText( 'By Woo · Woo Marketplace' ) ).toBeTruthy();
    expect( within( article ).getByText( 'Active automatically' ) ).toBeTruthy();
} );

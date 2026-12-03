jest.mock( '@wordpress/components', () => ( { ToggleControl: () => <input type="checkbox" /> } ) );
jest.mock( '../components/SaveSettingsButton', () => () => null );
jest.mock( '../context/SettingsContext', () => ( { SettingsContext: require( 'react' ).createContext( {} ) } ) );

global.wp = { i18n: { __: label => label } };
const { render, screen, within } = require( '@testing-library/react' );
const { SettingsContext } = require( '../context/SettingsContext' );
const { searchWorkspace } = require( '../components/WorkspaceSearch' );
const IntegrationsSettings = require( './IntegrationsSettings' ).default;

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

it( 'groups cards by topic, preserves technical filters and uses the shared Forms setting', () => {
    const { fireEvent } = require( '@testing-library/react' );
    const form = { category: 'forms', pro: true };
    global.options = { plan: 'pro', allowed_pages: [ '/forms' ], integration_logos_url: '/logos', integrations: {
        sureforms: { ...form, id: 'sureforms', name: 'SureForms', can_run: false },
        wpforms: { ...form, id: 'wpforms', name: 'WPForms', can_run: true },
        yoast: { id: 'yoast', name: 'Yoast', category: 'static' },
        builder: { id: 'elementor', name: 'Elementor', category: 'static' },
        consent: { id: 'termageddon-usercentrics', name: 'Termageddon', category: 'static' },
    } };
    const catalog = useForms => <SettingsContext.Provider value={ { settings: { use_forms: useForms, integrations: [] } } }>
        <IntegrationsSettings />
    </SettingsContext.Provider>;
    const { rerender } = render( catalog( false ) );
    const headings = () => screen.getAllByRole( 'heading', { level: 3 } ).map( h => h.textContent );
    expect( headings() ).toEqual( [ 'WPForms', 'SureForms', 'Elementor', 'Yoast', 'Termageddon' ] );
    expect( screen.getByText( 'Termageddon' ).closest( 'article' ).querySelector( 'img' ).getAttribute( 'src' ) )
        .toBe( '/logos/termageddon-usercentrics.png' );
    fireEvent.click( screen.getByRole( 'button', { name: 'Forms' } ) );
    expect( headings() ).toEqual( [ 'WPForms', 'SureForms' ] );
    expect( screen.getByText( 'Forms disabled' ) ).toBeTruthy();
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
        [ 'SEO', [ 'Yoast' ] ], [ 'Page Builders', [ 'Elementor' ] ], [ 'Static', [ 'Elementor', 'Yoast', 'Termageddon' ] ],
    ] ) {
        fireEvent.click( screen.getByRole( 'button', { name: filter } ) );
        expect( headings() ).toEqual( expected );
    }
    fireEvent.change( screen.getByRole( 'searchbox' ), { target: { value: 'no match' } } );
    expect( screen.getByText( 'No integrations found.' ) ).toBeTruthy();
} );

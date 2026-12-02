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

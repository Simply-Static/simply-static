jest.mock( "@wordpress/components", () => ( {} ) );

global.wp = { i18n: { __: label => label } };
const { searchWorkspace, revealSetting } = require( './WorkspaceSearch' );
const { build } = require( '../../../scripts/settings-search-index' );
const groups = [ { label: 'Settings', pages: [ { path: '/general', title: 'General' } ] } ];

it( 'indexes real labels and returns deep links only to allowed screens', () => {
    const matches = searchWorkspace( groups, 'additional urls', build() );
    expect( matches[0] ).toMatchObject( { label: 'Additional URLs', href: '#general?section=Include&field=Additional+URLs' } );
    expect( searchWorkspace( groups, 'basic auth password', build() ) ).toEqual( [] );
    expect( searchWorkspace( groups, 'link format', build() )[0] ).toMatchObject( { label: 'Link format' } );
} );

it( 'opens nested panels and finds a field when its section has a descriptive hint', () => {
    document.body.innerHTML = '<main><details><summary><strong data-ss-section-title>Provider</strong><span>Choose a destination</span></summary><details><summary>Advanced</summary><label for="limit">Limit</label><input id="limit"></details></details></main>';
    expect( revealSetting( document.querySelector( 'main' ), 'Provider', 'Limit' ).found ).toBe( true );
    expect( document.querySelectorAll( 'details[open]' ) ).toHaveLength( 2 );
    expect( document.activeElement.id ).toBe( 'limit' );
} );

it( 'reveals the exact control within its section, also when labels repeat', () => {
    document.body.innerHTML = '<main><details><summary>Include</summary><label for="included">URLs</label><input id="included"></details><details><summary>Exclude</summary><label for="excluded">URLs</label><input id="excluded"></details></main>';
    const result = revealSetting( document.querySelector( 'main' ), 'Exclude', 'URLs' );
    expect( result.found ).toBe( true );
    expect( document.activeElement.id ).toBe( 'excluded' );
    expect( document.querySelectorAll( 'details[open]' ) ).toHaveLength( 1 );
    result.clear();
    expect( document.querySelector( '.ss-found-setting' ) ).toBeNull();
} );

import SaveSettingsButton from "../components/SaveSettingsButton";
import { useContext, useEffect, useState } from '@wordpress/element';
import { SettingsContext } from '../context/SettingsContext';
import Integration from '../components/Integration';

const { __ } = wp.i18n;

const categories = [
    [ 'core', __( 'Core', 'simply-static' ) ],
    [ 'forms', __( 'Forms', 'simply-static' ) ],
    [ 'page-builders', __( 'Page Builders', 'simply-static' ) ],
    [ 'seo', __( 'SEO', 'simply-static' ) ],
    [ 'headless', __( 'Headless', 'simply-static' ) ],
    [ 'static', __( 'Static', 'simply-static' ) ],
];
const pageBuilders = new Set( [ 'beaver-builder', 'bricks-builder', 'bricks', 'divi', 'elementor', 'oxygen-builder' ] );
const seo = new Set( [ 'aio-seo', 'nsg-seo-generator', 'rank-math', 'seopress', 'yoast' ] );

function sectionFor( item ) {
    if ( pageBuilders.has( item.id ) ) return 'page-builders';
    if ( seo.has( item.id ) ) return 'seo';
    if ( categories.some( ( [ key ] ) => key === item.category ) ) return item.category;
    return 'other';
}

export default function IntegrationsSettings( { integrationName = '' } ) {
    const { settings, updateSetting, maybeQueueIntegration } = useContext( SettingsContext );
    const [ search, setSearch ] = useState( integrationName );
    const [ category, setCategory ] = useState( 'all' );
    useEffect( () => { setSearch( integrationName ); setCategory( 'all' ); }, [ integrationName ] );
    const query = search.trim().toLocaleLowerCase();
    const groups = new Map( [ ...categories, [ 'other', __( 'Other integrations', 'simply-static' ) ] ]
        .map( ( [ id, title ] ) => [ id, { id, title, items: [] } ] ) );
    for ( const item of Object.values( options.integrations ) ) {
        if ( item.hidden ?? item.always_active ) continue;
        const section = sectionFor( item );
        if ( category !== 'all' && category !== section && category !== item.category ) continue;
        if ( ![ item.name, item.id, item.description ].some( text => text?.toLocaleLowerCase().includes( query ) ) ) continue;
        groups.get( section ).items.push( item );
    }
    const visibleGroups = Array.from( groups.values() ).filter( group => group.items.length );
    for ( const { items } of visibleGroups ) {
        items.sort( ( a, b ) => Number( !!b.can_run ) - Number( !!a.can_run ) || ( a.name || a.id ).localeCompare( b.name || b.id ) );
    }

    function toggleIntegration( id, enable ) {
        const selected = Array.isArray( settings.integrations ) ? settings.integrations : [];
        updateSetting( 'integrations', enable ? [ ...new Set( [ ...selected, id ] ) ] : selected.filter( item => item !== id ) );
        maybeQueueIntegration( id );
    }

    return <div className="inner-settings">
        <div className="ss-integration-filters">
            <label className="screen-reader-text" htmlFor="ss-integration-search">{ __( 'Find an integration', 'simply-static' ) }</label>
            <input id="ss-integration-search" type="search" value={ search } placeholder={ __( 'Find an integration…', 'simply-static' ) }
                onChange={ event => setSearch( event.target.value ) } />
            <div className="ss-segmented" role="group" aria-label={ __( 'Integration type', 'simply-static' ) }>
                { [ [ 'all', __( 'All', 'simply-static' ) ], ...categories ].map( ([ key, label ]) => <button type="button" key={ key } aria-pressed={ category === key }
                    onClick={ () => setCategory( key ) }>{ label }</button> ) }
            </div>
        </div>
        { category === 'headless' && <p className="ss-filter-hint">{ __( 'These integrations need WordPress to stay online to handle requests from visitors.', 'simply-static' ) }</p> }
        { visibleGroups.map( group => <section className="ss-workspace-group ss-integration-group" key={ group.id }>
            <div>
                <h2>{ group.title }</h2>
                { group.id === 'forms' && options.allowed_pages?.includes( '/forms' ) &&
                    <a href="#forms">{ __( 'Forms settings', 'simply-static' ) }</a> }
            </div>
            <div className="ss-workspace-rows">
                { group.items.map( item => <Integration key={ item.id } integration={ item } settings={ settings } toggleIntegration={ toggleIntegration } /> ) }
            </div>
        </section> ) }
        { !visibleGroups.length && <p role="status">{ __( 'No integrations found.', 'simply-static' ) }</p> }
        <div className="save-settings">
            <SaveSettingsButton onSaved={ ( { shouldReload } ) => {
                if ( shouldReload ) {
                    window.location.hash = 'integrations';
                    window.location.reload();
                }
            } } />
        </div>
    </div>;
}

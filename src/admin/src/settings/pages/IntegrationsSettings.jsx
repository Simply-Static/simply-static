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
    [ 'analytics-consent', __( 'Analytics & Consent', 'simply-static' ) ],
    [ 'woocommerce', __( 'WooCommerce', 'simply-static' ) ],
    [ 'utilities', __( 'Utilities', 'simply-static' ) ],
];
const pageBuilders = new Set( [ 'beaver-builder', 'bricks-builder', 'bricks', 'divi', 'elementor', 'oxygen-builder' ] );
const seo = new Set( [ 'aio-seo', 'nsg-seo-generator', 'rank-math', 'seopress', 'yoast' ] );
const analyticsAndConsent = new Set( [ 'borlabs-cookie', 'burst-statistics', 'complianz', 'cookieyes', 'independent-analytics', 'koko-analytics', 'termageddon-usercentrics' ] );

function sectionFor( item, groups ) {
    if ( pageBuilders.has( item.id ) ) return 'page-builders';
    if ( seo.has( item.id ) ) return 'seo';
    if ( analyticsAndConsent.has( item.id ) ) return 'analytics-consent';
    if ( groups.has( item.category ) ) return item.category;
    return 'utilities';
}

export default function IntegrationsSettings( { integrationName = '' } ) {
    const { settings, updateSetting, maybeQueueIntegration } = useContext( SettingsContext );
    const [ search, setSearch ] = useState( integrationName );
    const [ category, setCategory ] = useState( 'all' );
    useEffect( () => { setSearch( integrationName ); setCategory( 'all' ); }, [ integrationName ] );
    const query = search.trim().toLocaleLowerCase();
    const integrations = Object.values( options.integrations ).filter( item => !( item.hidden ?? item.always_active ) );
    const visibleCategories = categories.filter( ( [ id ] ) =>
        id !== 'woocommerce' || ( options.woocommerce_addon_active && integrations.some( item => item.category === 'woocommerce' ) ) );
    const groups = new Map( visibleCategories.map( ( [ id, title ] ) => [ id, { id, title, items: [] } ] ) );
    for ( const item of integrations ) {
        const section = sectionFor( item, groups );
        if ( category !== 'all' && category !== section ) continue;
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
            <div className="ss-segmented" role="group" aria-label={ __( 'Integration category', 'simply-static' ) }>
                { [ [ 'all', __( 'All', 'simply-static' ) ], ...visibleCategories ].map( ([ key, label ]) => <button type="button" key={ key } aria-pressed={ category === key }
                    onClick={ () => setCategory( key ) }>{ label }</button> ) }
            </div>
        </div>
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
